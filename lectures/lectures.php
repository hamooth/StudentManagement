<?php
require_once '../include/config.php';

// --- SECURITY & SETUP ---
if (!function_exists('isAdmin') || !isAdmin()) {
    $_SESSION['error'] = "You do not have permission to access this page.";
    header("Location: " . ($path ?? '') . "/index.php");
    exit();
}

$currentUserId = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// --- ACTION HANDLING (POST REQUESTS) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if (isset($_POST['add_lecture']) || isset($_POST['edit_lecture'])) {
            // Get form data
            $lectureTitle = trim($_POST['lecture_title']);
            $lectureName = trim($_POST['lecture_name']);
            $address = trim($_POST['address']);
            $city = trim($_POST['city']);
            $slncAvailable = isset($_POST['slnc_available']) ? 1 : 0;
            $slncNumber = $slncAvailable ? trim($_POST['slnc_number']) : null;
            $date = $_POST['date'];
            $status = $_POST['status'];

            // Get selected departments and branches
            $selectedDepartments = isset($_POST['departments']) ? $_POST['departments'] : [];
            $selectedBranches = isset($_POST['branches']) ? $_POST['branches'] : [];

            // Validate required fields
            if (empty($lectureTitle) || empty($lectureName) || empty($date) || 
                empty($status) || empty($selectedDepartments) || empty($selectedBranches)) {
                $_SESSION['error'] = "Please fill in all required fields.";
                header("Location: lectures.php" . (isset($_POST['lecture_id']) ? "?edit=" . $_POST['lecture_id'] : "?action=add"));
                exit();
            }

            if (isset($_POST['add_lecture'])) {
                // Add new lecture
                $stmt = $conn->prepare("INSERT INTO lectures (lecture_title, lecture_name, address, city, slnc_available, slnc_number, lecture_date, status, created_by) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$lectureTitle, $lectureName, $address, $city, $slncAvailable, $slncNumber, $date, $status, $currentUserId]);

                $lectureId = $conn->lastInsertId();
                
                // Insert department associations
                foreach ($selectedDepartments as $deptId) {
                    $stmt = $conn->prepare("INSERT INTO lecture_departments (lecture_id, department_id) VALUES (?, ?)");
                    $stmt->execute([$lectureId, $deptId]);
                }
                
                // Insert branch associations
                foreach ($selectedBranches as $branchId) {
                    $stmt = $conn->prepare("INSERT INTO lecture_branches (lecture_id, branch_id) VALUES (?, ?)");
                    $stmt->execute([$lectureId, $branchId]);
                }
                
                $_SESSION['success'] = "Lecture added successfully!";
            } else {
                // Update existing lecture
                $lectureId = $_POST['lecture_id'];
                
                $stmt = $conn->prepare("UPDATE lectures SET lecture_title = ?, lecture_name = ?, address = ?, city = ?, slnc_available = ?, slnc_number = ?, lecture_date = ?, status = ?, updated_at = NOW() WHERE lecture_id = ?");
                $stmt->execute([$lectureTitle, $lectureName, $address, $city, $slncAvailable, $slncNumber, $date, $status, $lectureId]);
                
                // Update department associations
                // First remove existing associations
                $stmt = $conn->prepare("DELETE FROM lecture_departments WHERE lecture_id = ?");
                $stmt->execute([$lectureId]);
                
                // Add new associations
                foreach ($selectedDepartments as $deptId) {
                    $stmt = $conn->prepare("INSERT INTO lecture_departments (lecture_id, department_id) VALUES (?, ?)");
                    $stmt->execute([$lectureId, $deptId]);
                }
                
                // Update branch associations
                // First remove existing associations
                $stmt = $conn->prepare("DELETE FROM lecture_branches WHERE lecture_id = ?");
                $stmt->execute([$lectureId]);
                
                // Add new associations
                foreach ($selectedBranches as $branchId) {
                    $stmt = $conn->prepare("INSERT INTO lecture_branches (lecture_id, branch_id) VALUES (?, ?)");
                    $stmt->execute([$lectureId, $branchId]);
                }
                
                $_SESSION['success'] = "Lecture updated successfully!";
            }
        }
        // Handle bulk actions
        elseif (isset($_POST['bulk_action_submit']) && isset($_POST['bulk_action']) && !empty($_POST['lecture_ids'])) {
            $lectureIds = $_POST['lecture_ids'];
            $action = $_POST['bulk_action'];
            
            $placeholders = implode(',', array_fill(0, count($lectureIds), '?'));
            
            switch ($action) {
                case 'activate':
                    $stmt = $conn->prepare("UPDATE lectures SET status = 'active' WHERE lecture_id IN ($placeholders)");
                    $stmt->execute($lectureIds);
                    $_SESSION['success'] = "Selected lectures activated successfully!";
                    break;
                    
                case 'deactivate':
                    $stmt = $conn->prepare("UPDATE lectures SET status = 'inactive' WHERE lecture_id IN ($placeholders)");
                    $stmt->execute($lectureIds);
                    $_SESSION['success'] = "Selected lectures deactivated successfully!";
                    break;
                    
                case 'delete':
                    // Check if any lectures have attendance records
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM attendance WHERE lecture_id IN ($placeholders)");
                    $stmt->execute($lectureIds);
                    $hasAttendance = $stmt->fetchColumn();
                    
                    if ($hasAttendance > 0) {
                        $_SESSION['error'] = "Cannot delete lectures with attendance records.";
                    } else {
                        // First delete department and branch associations
                        $stmt = $conn->prepare("DELETE FROM lecture_departments WHERE lecture_id IN ($placeholders)");
                        $stmt->execute($lectureIds);
                        
                        $stmt = $conn->prepare("DELETE FROM lecture_branches WHERE lecture_id IN ($placeholders)");
                        $stmt->execute($lectureIds);
                        
                        // Then delete the lectures
                        $stmt = $conn->prepare("DELETE FROM lectures WHERE lecture_id IN ($placeholders)");
                        $stmt->execute($lectureIds);
                        $_SESSION['success'] = "Selected lectures deleted successfully!";
                    }
                    break;
            }
        }
        // Handle status toggle
        elseif (isset($_POST['toggle_status'])) {
            $lectureId = $_POST['lecture_id'];
            $status = $_POST['status'];
            
            $stmt = $conn->prepare("UPDATE lectures SET status = ? WHERE lecture_id = ?");
            if ($stmt->execute([$status, $lectureId])) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status']);
            }
            exit();
        }
    } catch (PDOException $e) {
        error_log("Database Error in lectures.php: " . $e->getMessage());
        $_SESSION['error'] = "A database error occurred. Please try again later. Error: " . $e->getMessage();
    }
    header("Location: lectures.php");
    exit();
}

// --- DATA FETCHING (GET REQUESTS) ---
$lectures = [];
$editLecture = null;
$departments = [];
$branches = [];
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'upcoming' => 0];

// For edit mode, get associated departments and branches
$lectureDepartments = [];
$lectureBranches = [];

try {
    // Fetch departments for dropdown
    $deptStmt = $conn->query("SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name");
    $departments = $deptStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Fetch branches for dropdown
    $branchStmt = $conn->query("SELECT branch_id, branch_name FROM branches WHERE status = 'active' ORDER BY branch_name");
    $branches = $branchStmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['edit'])) {
        $action = 'edit';
        // Fetch lecture data
        $stmt = $conn->prepare("SELECT * FROM lectures WHERE lecture_id = ?");
        $stmt->execute([$_GET['edit']]);
        $editLecture = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$editLecture) {
            $_SESSION['error'] = "Lecture not found.";
            header("Location: lectures.php");
            exit();
        }
        
        // Fetch associated departments
        $stmt = $conn->prepare("SELECT department_id FROM lecture_departments WHERE lecture_id = ?");
        $stmt->execute([$_GET['edit']]);
        $lectureDepartments = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Fetch associated branches
        $stmt = $conn->prepare("SELECT branch_id FROM lecture_branches WHERE lecture_id = ?");
        $stmt->execute([$_GET['edit']]);
        $lectureBranches = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
    } else {
        // Fetch all lectures with department and branch names
        $query = "SELECT l.*, 
                         GROUP_CONCAT(DISTINCT d.department_name SEPARATOR ', ') as department_names,
                         GROUP_CONCAT(DISTINCT b.branch_name SEPARATOR ', ') as branch_names,
                         u.full_name as created_by_name
                  FROM lectures l
                  LEFT JOIN lecture_departments ld ON l.lecture_id = ld.lecture_id
                  LEFT JOIN departments d ON ld.department_id = d.department_id
                  LEFT JOIN lecture_branches lb ON l.lecture_id = lb.lecture_id
                  LEFT JOIN branches b ON lb.branch_id = b.branch_id
                  LEFT JOIN users u ON l.created_by = u.user_id
                  GROUP BY l.lecture_id
                  ORDER BY l.lecture_date DESC";
        
        $stmt = $conn->query($query);
        $lectures = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch dashboard stats
        $stats['total'] = count($lectures);
        $today = date('Y-m-d');
        foreach ($lectures as $lecture) {
            if (strtolower($lecture['status']) == 'active') {
                $stats['active']++;
            } else {
                $stats['inactive']++;
            }
            
            // Count upcoming lectures (today or future)
            if ($lecture['lecture_date'] >= $today) {
                $stats['upcoming']++;
            }
        }
    }
} catch (PDOException $e) {
    error_log("Database Error in lectures.php: " . $e->getMessage());
    $_SESSION['error'] = "A database error occurred while fetching data: " . $e->getMessage();
}
$pageTitle = "Lectures Management";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> | EduSys</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <?php include '../include/head.php'; ?>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css">
    <style>
        .main-content { transition: margin-left .3s; }
        .sidebar.collapsed + .main-content { margin-left: 80px; }
        .stat-card { text-align: center; border-left: 5px solid; }
        .stat-card-primary { border-color: var(--bs-primary); }
        .stat-card-success { border-color: var(--bs-success); }
        .stat-card-warning { border-color: var(--bs-warning); }
        .stat-card-info { border-color: var(--bs-info); }
        .lecture-card { transition: all 0.3s ease; display: flex; flex-direction: column; }
        .lecture-card:hover { transform: translateY(-5px); box-shadow: 0 12px 20px rgba(0,0,0,0.1); }
        .form-section-divider { display: flex; align-items: center; text-align: center; color: #6c757d; margin: 2rem 0 1.5rem; }
        .form-section-divider::before, .form-section-divider::after { content: ''; flex: 1; border-bottom: 1px solid #dee2e6; }
        .form-section-divider:not(:empty)::before { margin-right: .5em; }
        .form-section-divider:not(:empty)::after { margin-left: .5em; }
        .empty-state { padding: 4rem 2rem; border: 2px dashed #dee2e6; }
        .view-toggle .btn.active { background-color: var(--bs-primary); color: white; }
        #tableView { display: none; }
        .btn-loading { position: relative; pointer-events: none; color: transparent !important; }
        .btn-loading::after { content: ''; position: absolute; top: 50%; left: 50%; width: 1rem; height: 1rem; margin-top: -0.5rem; margin-left: -0.5rem; border: 2px solid #fff; border-top-color: transparent; border-radius: 50%; animation: spinner-border .75s linear infinite; }
        .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .form-control:focus, .form-select:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }
        .card {
            border: 1px solid rgba(0,0,0,.125);
            border-radius: 0.5rem;
        }
        .btn-primary {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        .btn-primary:hover {
            background-color: #0b5ed7;
            border-color: #0a58ca;
        }
        .lecture-date-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 1;
        }
        .lecture-time {
            font-size: 0.9rem;
            color: #6c757d;
        }
        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        .select2-container--bootstrap-5 .select2-selection {
            min-height: 38px;
        }
        #slncNumberField {
            display: <?= (isset($editLecture) && $editLecture['slnc_available'] == 1) ? 'block' : 'none' ?>;
        }
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
    </style>
</head>
<body>
<div class="d-flex flex-column flex-lg-row h-100">
    <?php include '../include/sidebar.php'; ?>
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Lecture Management </span>
        <div class="d-flex align-items-center">
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar me-2"><?php echo strtoupper(substr($fullName, 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($fullName); ?> (<?php echo ucfirst($userType); ?>)</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby='dropdownUser'>
                    <li><a class='dropdown-item' href='../Profile.php'><i class='fas fa-user me-2'></i> Profile</a></li>
                    <li><hr class='dropdown-divider'></li>
                    <li><a class='dropdown-item' href='../Login/logout.php'><i class='fas fa-sign-out-alt me-2'></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="main-content flex-grow-1">
    
        <main class="container-fluid p-4">
            <div id="alert-container">
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i> <?= $_SESSION['error'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> <?= $_SESSION['success'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['info'])): ?>
                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                        <i class="fas fa-info-circle me-2"></i> <?= $_SESSION['info'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['info']); ?>
                <?php endif; ?>
            </div>
            
            <?php if ($action !== 'add' && $action !== 'edit'): ?>
            <!-- DASHBOARD STATS -->
            <div class="row g-4 mb-4">
                <div class="col-lg-3 col-md-6"><div class="card stat-card stat-card-primary h-100"><div class="card-body"><h5 class="card-title text-primary">Total Lectures</h5><p class="card-text fs-2 fw-bold"><?= $stats['total'] ?></p></div></div></div>
                <div class="col-lg-3 col-md-6"><div class="card stat-card stat-card-success h-100"><div class="card-body"><h5 class="card-title text-success">Active</h5><p class="card-text fs-2 fw-bold"><?= $stats['active'] ?></p></div></div></div>
                <div class="col-lg-3 col-md-6"><div class="card stat-card stat-card-warning h-100"><div class="card-body"><h5 class="card-title text-warning">Inactive</h5><p class="card-text fs-2 fw-bold"><?= $stats['inactive'] ?></p></div></div></div>
                <div class="col-lg-3 col-md-6"><div class="card stat-card stat-card-info h-100"><div class="card-body"><h5 class="card-title text-info">Upcoming</h5><p class="card-text fs-2 fw-bold"><?= $stats['upcoming'] ?></p></div></div></div>
            </div>
            <?php endif; ?>

            <?php if ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT FORM VIEW -->
                <div class="card shadow-sm animate__animated animate__fadeIn">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-chalkboard-teacher me-2"></i><?= $action === 'edit' ? 'Edit Lecture' : 'Create New Lecture'; ?></h5>
                        <a href="lectures.php" class="btn-close" aria-label="Close"></a>
                    </div>
                    <div class="card-body p-4">
                        <form id="lectureForm" method="POST" action="lectures.php" class="needs-validation" novalidate enctype="multipart/form-data">
                            <input type="hidden" name="lecture_id" value="<?= htmlspecialchars($editLecture['lecture_id'] ?? ''); ?>">
                            
                            <div class="form-section-divider">Lecture Details</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="lecture_title" class="form-label required-field">Lecture Title</label>
                                    <input type="text" class="form-control" id="lecture_title" name="lecture_title" value="<?= htmlspecialchars($editLecture['lecture_title'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a lecture title.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="lecture_name" class="form-label required-field">Lecture Name</label>
                                    <input type="text" class="form-control" id="lecture_name" name="lecture_name" value="<?= htmlspecialchars($editLecture['lecture_name'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a lecture name.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="address" class="form-label">Address</label>
                                    <input type="text" class="form-control" id="address" name="address" value="<?= htmlspecialchars($editLecture['address'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="city" class="form-label">City</label>
                                    <input type="text" class="form-control" id="city" name="city" value="<?= htmlspecialchars($editLecture['city'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check mt-4">
                                        <input class="form-check-input" type="checkbox" name="slnc_available" id="slncAvailable" value="1" <?= (isset($editLecture) && $editLecture['slnc_available'] == 1) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="slncAvailable">SLNC Number Available</label>
                                    </div>
                                </div>
                                <div class="col-md-6" id="slncNumberField">
                                    <label for="slnc_number" class="form-label">SLNC Number</label>
                                    <input type="text" class="form-control" id="slnc_number" name="slnc_number" value="<?= htmlspecialchars($editLecture['slnc_number'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="departments" class="form-label required-field">Departments</label>
                                    <select class="form-select select2-multiple" id="departments" name="departments[]" multiple="multiple" required>
                                        <?php foreach ($departments as $department): ?>
                                            <option value="<?= $department['department_id'] ?>" <?= (in_array($department['department_id'], $lectureDepartments)) ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($department['department_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Please select at least one department.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="branches" class="form-label required-field">Branches</label>
                                    <select class="form-select select2-multiple" id="branches" name="branches[]" multiple="multiple" required>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?= $branch['branch_id'] ?>" <?= (in_array($branch['branch_id'], $lectureBranches)) ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($branch['branch_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Please select at least one branch.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="date" class="form-label required-field">Date</label>
                                    <input type="date" class="form-control" id="date" name="date" value="<?= htmlspecialchars($editLecture['lecture_date'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please select a date.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="status" class="form-label required-field">Status</label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="active" <?= (isset($editLecture) && strtolower($editLecture['status']) == 'active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?= (isset($editLecture) && strtolower($editLecture['status']) == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a status.</div>
                                </div>
                            </div>
                            
                            <div class="mt-4 pt-4 border-top">
                                <button type="submit" name="<?= $action === 'edit' ? 'edit_lecture' : 'add_lecture'; ?>" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i><?= $action === 'edit' ? 'Save Changes' : 'Create Lecture'; ?></button>
                                <a href="lectures.php" class="btn btn-outline-secondary btn-lg"><i class="fas fa-times me-2"></i>Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <!-- LECTURES LISTING & MANAGEMENT VIEW -->
                <div class="card shadow-sm">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-chalkboard-teacher me-2"></i>Lectures List</h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                             <div class="btn-group view-toggle" role="group">
                                <button type="button" class="btn btn-sm btn-outline-secondary active" id="showGridView" title="Grid View"><i class="fas fa-th-large"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="showListView" title="List View"><i class="fas fa-list"></i></button>
                            </div>
                            <a href="lectures.php?action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus fa-sm me-2"></i>Add Lecture</a>
                        </div>
                    </div>
                    <div class="card-body p-4">
                         <?php if (empty($lectures)): ?>
                            <div class="text-center empty-state animate__animated animate__fadeIn"><i class="fas fa-chalkboard-teacher fa-4x text-muted mb-4"></i><h3 class="text-muted">No Lectures Found</h3><p class="text-muted">Get started by creating your first lecture.</p><a href="lectures.php?action=add" class="btn btn-primary mt-3"><i class="fas fa-plus me-2"></i>Add Lecture</a></div>
                        <?php else: ?>
                            <!-- GRID VIEW -->
                            <div id="gridView" class="row g-4 animate__animated animate__fadeInUp">
                                <?php foreach ($lectures as $lecture): 
                                    $lectureDate = new DateTime($lecture['lecture_date']);
                                    $today = new DateTime();
                                    $isPast = $lectureDate < $today;
                                    $isToday = $lectureDate->format('Y-m-d') === $today->format('Y-m-d');
                                ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card lecture-card h-100 position-relative">
                                        <span class="badge lecture-date-badge bg-<?= $isPast ? 'secondary' : ($isToday ? 'success' : 'primary') ?>">
                                            <?= date('M d, Y', strtotime($lecture['lecture_date'])) ?>
                                        </span>
                                        <div class="card-header bg-light">
                                            <h5 class="card-title mb-0"><?= htmlspecialchars($lecture['lecture_title']); ?></h5>
                                            <p class="card-subtitle text-muted mb-0"><?= htmlspecialchars($lecture['lecture_name']); ?></p>
                                        </div>
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <i class="fas fa-map-marker-alt me-2 text-muted"></i>
                                                <span class="text-muted"><?= htmlspecialchars($lecture['address'] ?: 'N/A'); ?></span>
                                            </div>
                                            <div class="d-flex align-items-center mb-2">
                                                <i class="fas fa-city me-2 text-muted"></i>
                                                <span class="text-muted"><?= htmlspecialchars($lecture['city'] ?: 'N/A'); ?></span>
                                            </div>
                                            <?php if (isset($lecture['department_names'])): ?>
                                            <div class="d-flex align-items-center mb-2">
                                                <i class="fas fa-building me-2 text-muted"></i>
                                                <span class="text-muted"><?= htmlspecialchars($lecture['department_names'] ?: 'No departments'); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (isset($lecture['branch_names'])): ?>
                                            <div class="d-flex align-items-center mb-2">
                                                <i class="fas fa-code-branch me-2 text-muted"></i>
                                                <span class="text-muted"><?= htmlspecialchars($lecture['branch_names'] ?: 'No branches'); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($lecture['slnc_number'])): ?>
                                                <div class="mt-2">
                                                    <span class="badge bg-info text-dark">
                                                        <i class="fas fa-hashtag me-1"></i>SLNC: <?= htmlspecialchars($lecture['slnc_number']); ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="card-footer d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge rounded-pill bg-<?= strtolower($lecture['status']) == 'active' ? 'success' : 'danger'; ?>-soft text-<?= strtolower($lecture['status']) == 'active' ? 'success' : 'danger'; ?>"><?= ucfirst(htmlspecialchars($lecture['status'])); ?></span>
                                            </div>
                                            <div class="actions">
                                                <a href="?edit=<?= $lecture['lecture_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a>
                                                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $lecture['lecture_id'] ?>)" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- LIST VIEW -->
                            <div id="tableView" style="display: none;">
                                <form method="POST" id="bulkActionForm">
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <div class="input-group">
                                                <select class="form-select" name="bulk_action" id="bulkActionSelect"><option selected disabled>Bulk Actions...</option><option value="activate">Activate</option><option value="deactivate">Deactivate</option><option value="delete">Delete</option></select>
                                                <button class="btn btn-outline-secondary" type="button" id="applyBulkAction">Apply</button>
                                            </div>
                                        </div>
                                    </div>
                                    <table id="lecturesTable" class="table table-hover table-striped" style="width:100%">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="text-center"><input type="checkbox" id="selectAll"></th>
                                                <th>Title</th>
                                                <th>Name</th>
                                                <th>Date</th>
                                                <th>Address</th>
                                                <th>City</th>
                                                <th>Departments</th>
                                                <th>Branches</th>
                                                <th>Status</th>
                                                <th class="text-center">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($lectures as $lecture): ?>
                                            <tr>
                                                <td class="text-center"><input type="checkbox" name="lecture_ids[]" value="<?= $lecture['lecture_id'] ?>" class="lecture-checkbox"></td>
                                                <td><strong><?= htmlspecialchars($lecture['lecture_title']) ?></strong></td>
                                                <td><?= htmlspecialchars($lecture['lecture_name']) ?></td>
                                                <td><?= date('M d, Y', strtotime($lecture['lecture_date'])) ?></td>
                                                <td><?= htmlspecialchars($lecture['address'] ?: 'N/A') ?></td>
                                                <td><?= htmlspecialchars($lecture['city'] ?: 'N/A') ?></td>
                                                <td><?= htmlspecialchars($lecture['department_names'] ?: 'No departments') ?></td>
                                                <td><?= htmlspecialchars($lecture['branch_names'] ?: 'No branches') ?></td>
                                                <td>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input status-toggle" type="checkbox" role="switch" data-id="<?= $lecture['lecture_id'] ?>" <?= strtolower($lecture['status']) == 'active' ? 'checked' : '' ?>>
                                                        <label class="form-check-label"><?= ucfirst(htmlspecialchars($lecture['status'])) ?></label>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <a href="?edit=<?= $lecture['lecture_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a> 
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $lecture['lecture_id'] ?>)" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <input type="hidden" name="bulk_action_submit" value="1">
                                </form>
                            </div>
                         <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php require("../include/footer.php"); ?>

<?php include '../include/bottom.php'; ?>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    // --- Initialize DataTables ---
    const table = $('#lecturesTable').DataTable({
        responsive: true,
        columnDefs: [{ orderable: false, targets: [0, 9] }],
        language: { search: "_INPUT_", searchPlaceholder: "Search lectures..." },
        pageLength: 10,
        lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]],
        order: [[3, 'desc']] // Default sort by date (column 3)
    });

    // --- Initialize Select2 for multi-select fields ---
    $('.select2-multiple').select2({
        theme: 'bootstrap-5',
        placeholder: 'Select options',
        closeOnSelect: false
    });

    // --- Toggle SLNC Number field based on checkbox ---
    $('#slncAvailable').on('change', function() {
        if (this.checked) {
            $('#slncNumberField').show();
            $('#slnc_number').prop('required', true);
        } else {
            $('#slncNumberField').hide();
            $('#slnc_number').prop('required', false);
            $('#slnc_number').val('');
        }
    });

    // --- Sidebar Toggle ---
    $('#sidebarToggler').on('click', function() { $('.sidebar').toggleClass('collapsed'); });

    // --- Display Session Toasts ---
    <?php if (isset($_SESSION['success'])): ?>Swal.fire({toast:true, position:'top-end', icon:'success', title:'<?= addslashes($_SESSION['success']) ?>', showConfirmButton:false, timer:3500, timerProgressBar:true}); <?php unset($_SESSION['success']); endif; ?>
    <?php if (isset($_SESSION['error'])): ?>Swal.fire({toast:true, position:'top-end', icon:'error', title:'<?= addslashes($_SESSION['error']) ?>', showConfirmButton:false, timer:5000, timerProgressBar:true}); <?php unset($_SESSION['error']); endif; ?>
    <?php if (isset($_SESSION['info'])): ?>Swal.fire({toast:true, position:'top-end', icon:'info', title:'<?= addslashes($_SESSION['info']) ?>', showConfirmButton:false, timer:3500, timerProgressBar:true}); <?php unset($_SESSION['info']); endif; ?>

    // --- View Toggle Logic ---
    $('#showGridView').on('click', function() { 
        $(this).addClass('active').siblings().removeClass('active'); 
        $('#gridView').show(); 
        $('#tableView').hide(); 
    });
    
    $('#showListView').on('click', function() { 
        $(this).addClass('active').siblings().removeClass('active'); 
        $('#tableView').show(); 
        $('#gridView').hide(); 
        table.responsive.recalc(); 
    });

    // --- AJAX Status Toggle ---
    $(document).on('change', '.status-toggle', function() {
        const checkbox = $(this);
        const lectureId = checkbox.data('id');
        const newStatus = checkbox.is(':checked') ? 'active' : 'inactive';
        checkbox.next('label').text('Updating...');
        
        $.post('lectures.php', { toggle_status: 1, lecture_id: lectureId, status: newStatus }, function(response) {
            if (response.success) {
                checkbox.next('label').text(newStatus.charAt(0).toUpperCase() + newStatus.slice(1));
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Status updated!', showConfirmButton: false, timer: 2000 });
            } else {
                Swal.fire('Error', response.message, 'error');
                checkbox.prop('checked', !checkbox.prop('checked')); // Revert
                checkbox.next('label').text(checkbox.is(':checked') ? 'Active' : 'Inactive');
            }
        }, 'json').fail(() => {
            Swal.fire('Error', 'Could not connect to server.', 'error');
            checkbox.prop('checked', !checkbox.prop('checked')); // Revert
            checkbox.next('label').text(checkbox.is(':checked') ? 'Active' : 'Inactive');
        });
    });
    
    // --- Bulk Actions Logic ---
    $('#selectAll').on('click', function() { 
        $('.lecture-checkbox').prop('checked', this.checked); 
    });
    
    $('#applyBulkAction').on('click', function() {
        const action = $('#bulkActionSelect').val();
        if (!action) { 
            Swal.fire('Oops...', 'Please select an action to apply.', 'warning'); 
            return; 
        }
        
        if ($('.lecture-checkbox:checked').length === 0) { 
            Swal.fire('Oops...', 'Please select at least one lecture.', 'warning'); 
            return; 
        }
        
        Swal.fire({
            title: 'Are you sure?',
            text: `You are about to ${action} the selected lectures. This could be irreversible!`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, proceed!'
        }).then((result) => {
            if (result.isConfirmed) { 
                $('#bulkActionForm').submit(); 
            }
        });
    });

    // --- Form Validation & Submission ---
    (function () { 
        'use strict';
        var forms = document.querySelectorAll('.needs-validation');
        Array.prototype.slice.call(forms).forEach(function (form) {
            form.addEventListener('submit', function (event) {
                // Validate multi-select fields
                const departments = document.getElementById('departments');
                const branches = document.getElementById('branches');
                
                if (departments && departments.selectedOptions.length === 0) {
                    event.preventDefault();
                    event.stopPropagation();
                    departments.setCustomValidity('Please select at least one department');
                    departments.reportValidity();
                } else {
                    departments.setCustomValidity('');
                }
                
                if (branches && branches.selectedOptions.length === 0) {
                    event.preventDefault();
                    event.stopPropagation();
                    branches.setCustomValidity('Please select at least one branch');
                    branches.reportValidity();
                } else {
                    branches.setCustomValidity('');
                }
                
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                } else {
                    $(form).find('button[type="submit"]').addClass('btn-loading');
                }
                form.classList.add('was-validated');
            }, false);
        });
    })();
});

// --- SweetAlert Delete Confirmation ---
function confirmDelete(lectureId) {
    Swal.fire({
        title: 'Confirm Deletion',
        text: "Are you sure you want to delete this lecture? It can only be deleted if no attendance records exist.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
        if (result.isConfirmed) {
            // Create a form on the fly and submit it for the delete action
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'lectures.php';
            form.innerHTML = `<input type="hidden" name="lecture_ids[]" value="${lectureId}">
                              <input type="hidden" name="bulk_action" value="delete">
                              <input type="hidden" name="bulk_action_submit" value="1">`;
            document.body.appendChild(form);
            form.submit();
        }
    });
}
</script>
</body>
</html>