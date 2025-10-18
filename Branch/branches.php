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

// Get user info for display
$userStmt = $conn->prepare("SELECT full_name, user_type FROM users WHERE user_id = ?");
$userStmt->execute([$currentUserId]);
$userInfo = $userStmt->fetch(PDO::FETCH_ASSOC);
$fullName = $userInfo['full_name'] ?? 'User';
$userType = $userInfo['user_type'] ?? 'unknown';

// File upload configuration - use absolute path
$uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/branch_logos/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Allowed file types for logo
$allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$maxFileSize = 2 * 1024 * 1024; // 2MB

// Fetch departments for dropdown
$deptStmt = $conn->query("SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name");
$departments = $deptStmt->fetchAll(PDO::FETCH_ASSOC);

// --- ACTION HANDLING (POST REQUESTS) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // --- AJAX: TOGGLE STATUS ---
        if (isset($_POST['toggle_status'])) {
            header('Content-Type: application/json');
            $branchId = $_POST['branch_id'];
            $newStatus = $_POST['status'];
            if (!in_array($newStatus, ['active', 'inactive'])) {
                echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
                exit();
            }
            $stmt = $conn->prepare("UPDATE branches SET status = ? WHERE branch_id = ?");
            $stmt->execute([$newStatus, $branchId]);
            echo json_encode(['success' => true, 'message' => 'Status updated successfully.']);
            exit();
        }

        // --- ADD/EDIT BRANCH ---
        if (isset($_POST['add_branch']) || isset($_POST['edit_branch'])) {
            $logoPath = null;
            
            // Handle file upload
            if (!empty($_FILES['logo']['name'])) {
                $fileName = $_FILES['logo']['name'];
                $fileTmp = $_FILES['logo']['tmp_name'];
                $fileSize = $_FILES['logo']['size'];
                $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                
                // Validate file
                if (!in_array($fileExt, $allowedTypes)) {
                    $_SESSION['error'] = "Invalid file type. Only JPG, JPEG, PNG, GIF, and WEBP are allowed.";
                    header("Location: branches.php" . (isset($_POST['edit_branch']) ? "?edit=" . $_POST['branch_id'] : "?action=add"));
                    exit();
                }
                
                if ($fileSize > $maxFileSize) {
                    $_SESSION['error'] = "File size exceeds the 2MB limit.";
                    header("Location: branches.php" . (isset($_POST['edit_branch']) ? "?edit=" . $_POST['branch_id'] : "?action=add"));
                    exit();
                }
                
                // Generate unique filename
                $newFileName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9\.]/', '_', $fileName);
                $logoPath = '/uploads/branch_logos/' . $newFileName;
                $absolutePath = $uploadDir . $newFileName;
                
                // Move uploaded file
                if (!move_uploaded_file($fileTmp, $absolutePath)) {
                    $_SESSION['error'] = "Failed to upload file.";
                    header("Location: branches.php" . (isset($_POST['edit_branch']) ? "?edit=" . $_POST['branch_id'] : "?action=add"));
                    exit();
                }
                
                // For edit, remove old logo if exists
                if (isset($_POST['edit_branch']) && !empty($_POST['current_logo']) && file_exists($_SERVER['DOCUMENT_ROOT'] . $_POST['current_logo'])) {
                    unlink($_SERVER['DOCUMENT_ROOT'] . $_POST['current_logo']);
                }
            } elseif (isset($_POST['edit_branch']) && isset($_POST['current_logo'])) {
                $logoPath = $_POST['current_logo'];
            }
            
            // Prepare data for database
            $data = [
                $_POST['branch_name'], 
                $logoPath,
                $_POST['branch_address'], 
                $_POST['contact_person'], 
                $_POST['contact_phone'], 
                $_POST['email'], 
                empty($_POST['established_date']) ? null : $_POST['established_date'], 
                $_POST['department'], // This should be department_id
                $_POST['status']
            ];
            
            if (isset($_POST['add_branch'])) {
                // Add branch
                $data[] = $currentUserId;
                $stmt = $conn->prepare("INSERT INTO branches (branch_name, logo, branch_address, contact_person, contact_phone, email, established_date, department_id, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute($data);
                $_SESSION['success'] = "Branch '{$_POST['branch_name']}' added successfully!";
            } else {
                // Edit branch
                $data[] = $_POST['branch_id'];
                $stmt = $conn->prepare("UPDATE branches SET branch_name = ?, logo = ?, branch_address = ?, contact_person = ?, contact_phone = ?, email = ?, established_date = ?, department_id = ?, status = ? WHERE branch_id = ?");
                $stmt->execute($data);
                $_SESSION['success'] = "Branch '{$_POST['branch_name']}' updated successfully!";
            }
        }
        // --- BULK ACTIONS ---
        elseif (isset($_POST['bulk_action_submit'])) {
            $branchIds = $_POST['branch_ids'] ?? [];
            $bulkAction = $_POST['bulk_action'];
            $processedCount = 0;

            if (!empty($branchIds) && in_array($bulkAction, ['activate', 'deactivate', 'delete'])) {
                if ($bulkAction === 'delete') {
                    $deletableIds = [];
                    $logosToDelete = [];
                    
                    foreach ($branchIds as $id) {
                        // Check if the branch has any students
                        $checkStmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE branch_id = ?");
                        $checkStmt->execute([$id]);
                        
                        if ($checkStmt->fetchColumn() == 0) {
                            // Get logo path for deletion
                            $logoStmt = $conn->prepare("SELECT logo FROM branches WHERE branch_id = ?");
                            $logoStmt->execute([$id]);
                            $logoPath = $logoStmt->fetchColumn();
                            
                            if ($logoPath && file_exists($_SERVER['DOCUMENT_ROOT'] . $logoPath)) {
                                $logosToDelete[] = $_SERVER['DOCUMENT_ROOT'] . $logoPath;
                            }
                            
                            $deletableIds[] = $id;
                        }
                    }
                    
                    if (count($deletableIds) < count($branchIds)) {
                        $_SESSION['error'] = "Some branches could not be deleted because they have students assigned. Others were processed.";
                    }
                    
                    if (!empty($deletableIds)) {
                        $placeholders = implode(',', array_fill(0, count($deletableIds), '?'));
                        $stmt = $conn->prepare("DELETE FROM branches WHERE branch_id IN ($placeholders)");
                        $stmt->execute($deletableIds);
                        $processedCount = $stmt->rowCount();
                        
                        // Delete logo files
                        foreach ($logosToDelete as $logoPath) {
                            if (file_exists($logoPath)) {
                                unlink($logoPath);
                            }
                        }
                    }
                } else { // Activate or Deactivate
                    $status = ($bulkAction === 'activate') ? 'active' : 'inactive';
                    $placeholders = implode(',', array_fill(0, count($branchIds), '?'));
                    $stmt = $conn->prepare("UPDATE branches SET status = ? WHERE branch_id IN ($placeholders)");
                    $params = array_merge([$status], $branchIds);
                    $stmt->execute($params);
                    $processedCount = $stmt->rowCount();
                }
                
                if ($processedCount > 0) {
                     $_SESSION['success'] = "Successfully processed $processedCount branches.";
                } elseif (!isset($_SESSION['error'])) {
                     $_SESSION['info'] = "No branches were affected by the action.";
                }
            } else {
                 $_SESSION['error'] = "No branches selected or invalid action.";
            }
        }
    } catch (PDOException $e) {
        // Use a more generic error for production to avoid leaking info
        error_log("Database Error in branches.php: " . $e->getMessage());
        $_SESSION['error'] = "A database error occurred. Please try again later.";
    }
    header("Location: branches.php");
    exit();
}

// --- DATA FETCHING (GET REQUESTS) ---
$branches = [];
$editBranch = null;
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0];

try {
    if (isset($_GET['edit'])) {
        $action = 'edit';
        $stmt = $conn->prepare("SELECT * FROM branches WHERE branch_id = ?");
        $stmt->execute([$_GET['edit']]);
        $editBranch = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$editBranch) {
            $_SESSION['error'] = "Branch not found.";
            header("Location: branches.php");
            exit();
        }
    } else {
        // Fetch list of all branches for grid/list view
        $query = "SELECT b.*, u_created.full_name as created_by_name, d.department_name
                  FROM branches b
                  LEFT JOIN users u_created ON b.created_by = u_created.user_id
                  LEFT JOIN departments d ON b.department_id = d.department_id
                  ORDER BY b.branch_name ASC";
        $stmt = $conn->query($query);
        if ($stmt) {
            $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Fetch dashboard stats
            $stats['total'] = count($branches);
            foreach ($branches as $branch) {
                if (strtolower($branch['status']) == 'active') {
                    $stats['active']++;
                } else {
                    $stats['inactive']++;
                }
            }
        } else {
            throw new Exception("Failed to execute query");
        }
    }
} catch (Exception $e) {
    error_log("Database Error in branches.php: " . $e->getMessage());
    $_SESSION['error'] = "A database error occurred while fetching data.";
}
$pageTitle = "Branches Management";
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
    <style>
        .main-content { transition: margin-left .3s; }
        .sidebar.collapsed + .main-content { margin-left: 80px; }
        .stat-card { text-align: center; border-left: 5px solid; }
        .stat-card-primary { border-color: var(--bs-primary); }
        .stat-card-success { border-color: var(--bs-success); }
        .stat-card-warning { border-color: var(--bs-warning); }
        .branch-card { transition: all 0.3s ease; display: flex; flex-direction: column; }
        .branch-card:hover { transform: translateY(-5px); box-shadow: 0 12px 20px rgba(0,0,0,0.1); }
        .form-section-divider { display: flex; align-items: center; text-align: center; color: #6c757d; margin: 2rem 0 1.5rem; }
        .form-section-divider::before, .form-section-divider::after { content: ''; flex: 1; border-bottom: 1px solid #dee2e6; }
        .form-section-divider:not(:empty)::before { margin-right: .5em; }
        .form-section-divider:not(:empty)::after { margin-left: .5em; }
        .empty-state { padding: 4rem 2rem; border: 2px dashed #dee2e6; }
        .view-toggle .btn.active { background-color: var(--bs-primary); color: white; }
        #tableView { display: none; } /* Hidden by default */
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
        .logo-preview {
            max-width: 200px;
            max-height: 150px;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 5px;
            margin-top: 10px;
        }
        .branch-logo {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 5px;
        }
        .branch-logo-grid {
            width: 100%;
            height: 120px;
            object-fit: cover;
            border-top-left-radius: 0.5rem;
            border-top-right-radius: 0.5rem;
        }
        .department-badge {
            font-size: 0.75rem;
            margin-right: 0.25rem;
            margin-bottom: 0.25rem;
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
                <span class="navbar-brand mb-0 h1">Branch Management </span>
                <div class="d-flex align-items-center">
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="user-avatar me-2"><?php echo strtoupper(substr($fullName, 0, 1)); ?></div>
                            <span><?php echo htmlspecialchars($fullName); ?> (<?php echo ucfirst($userType); ?>)</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                            <li><a class="dropdown-item" href="../Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../Login/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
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
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-primary h-100"><div class="card-body"><h5 class="card-title text-primary">Total Branches</h5><p class="card-text fs-2 fw-bold"><?= $stats['total'] ?></p></div></div></div>
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-success h-100"><div class="card-body"><h5 class="card-title text-success">Active</h5><p class="card-text fs-2 fw-bold"><?= $stats['active'] ?></p></div></div></div>
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-warning h-100"><div class="card-body"><h5 class="card-title text-warning">Inactive</h5><p class="card-text fs-2 fw-bold"><?= $stats['inactive'] ?></p></div></div></div>
            </div>
            <?php endif; ?>


            <?php if ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT FORM VIEW -->
                <div class="card shadow-sm animate__animated animate__fadeIn">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-edit me-2"></i><?= $action === 'edit' ? 'Edit Branch' : 'Create New Branch'; ?></h5>
                        <a href="branches.php" class="btn-close" aria-label="Close"></a>
                    </div>
                    <div class="card-body p-4">
                        <form id="branchForm" method="POST" action="branches.php" class="needs-validation" novalidate enctype="multipart/form-data">
                            <input type="hidden" name="branch_id" value="<?= htmlspecialchars($editBranch['branch_id'] ?? ''); ?>">
                            <?php if (isset($editBranch['logo'])): ?>
                                <input type="hidden" name="current_logo" value="<?= htmlspecialchars($editBranch['logo'] ?? ''); ?>">
                            <?php endif; ?>
                            
                            <div class="form-section-divider">Branch Details</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="branch_name" class="form-label">Branch Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="branch_name" name="branch_name" value="<?= htmlspecialchars($editBranch['branch_name'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a branch name.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="logo" class="form-label">Branch Logo</label>
                                    <input type="file" class="form-control" id="logo" name="logo" accept=".jpg,.jpeg,.png,.gif,.webp">
                                    <small class="form-text text-muted">Allowed formats: JPG, PNG, GIF, WEBP. Max size: 2MB</small>
                                    <?php if (isset($editBranch['logo']) && !empty($editBranch['logo'])): ?>
                                        <div class="mt-2">
                                            <img src="<?= htmlspecialchars($editBranch['logo']); ?>" alt="Current Logo" class="logo-preview" id="currentLogoPreview">
                                            <div class="form-check mt-2">
                                                <input class="form-check-input" type="checkbox" name="remove_logo" id="removeLogo" value="1">
                                                <label class="form-check-label" for="removeLogo">Remove current logo</label>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <div id="logoPreview" class="mt-2"></div>
                                </div>
                                <div class="col-md-6">
                                    <label for="branch_address" class="form-label">Branch Address <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="branch_address" name="branch_address" value="<?= htmlspecialchars($editBranch['branch_address'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a branch address.</div>
                                </div>
                                 <div class="col-md-6">
                                    <label for="department" class="form-label required-field">Department <span class="text-danger">*</span></label>
                                    <select class="form-select" id="department" name="department" required>
                                        <option value="">Select Department</option>
                                        <?php foreach ($departments as $department): ?>
                                            <option value="<?= $department['department_id'] ?>" <?= (isset($editBranch['department_id']) && $editBranch['department_id'] == $department['department_id']) ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($department['department_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Please select a department.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="established_date" class="form-label">Established Date</label>
                                    <input type="date" class="form-control" id="established_date" name="established_date" value="<?= htmlspecialchars($editBranch['established_date'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="active" <?= (isset($editBranch) && strtolower($editBranch['status']) == 'active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?= (isset($editBranch) && strtolower($editBranch['status']) == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a status.</div>
                                </div>
                            </div>

                            <div class="form-section-divider">Contact Information</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="contact_person" class="form-label">Contact Person</label>
                                    <input type="text" class="form-control" id="contact_person" name="contact_person" value="<?= htmlspecialchars($editBranch['contact_person'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="contact_phone" class="form-label">Contact Phone</label>
                                    <input type="tel" class="form-control" id="contact_phone" name="contact_phone" value="<?= htmlspecialchars($editBranch['contact_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-12">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($editBranch['email'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="mt-4 pt-4 border-top">
                                <button type="submit" name="<?= $action === 'edit' ? 'edit_branch' : 'add_branch'; ?>" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i><?= $action === 'edit' ? 'Save Changes' : 'Create Branch'; ?></button>
                                <a href="branches.php" class="btn btn-outline-secondary btn-lg"><i class="fas fa-times me-2"></i>Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <!-- BRANCHES LISTING & MANAGEMENT VIEW -->
                <div class="card shadow-sm">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-building me-2"></i>Branches List</h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                             <div class="btn-group view-toggle" role="group">
                                <button type="button" class="btn btn-sm btn-outline-secondary active" id="showGridView" title="Grid View"><i class="fas fa-th-large"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="showListView" title="List View"><i class="fas fa-list"></i></button>
                            </div>
                            <a href="branches.php?action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus fa-sm me-2"></i>Add Branch</a>
                        </div>
                    </div>
                    <div class="card-body p-4">
                         <?php if (empty($branches)): ?>
                            <div class="text-center empty-state animate__animated animate__fadeIn"><i class="fas fa-building fa-4x text-muted mb-4"></i><h3 class="text-muted">No Branches Found</h3><p class="text-muted">Get started by creating your first branch.</p><a href="branches.php?action=add" class="btn btn-primary mt-3"><i class="fas fa-plus me-2"></i>Add Branch</a></div>
                        <?php else: ?>
                            <!-- GRID VIEW -->
                            <div id="gridView" class="row g-4 animate__animated animate__fadeInUp">
                                <?php foreach ($branches as $branch): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card branch-card h-100">
                                        <?php if (!empty($branch['logo'])): ?>
                                            <img src="<?= htmlspecialchars($path . $branch['logo']); ?>" alt="<?= htmlspecialchars($branch['branch_name']); ?>" class="branch-logo-grid">
                                        <?php else: ?>
                                            <div class="bg-light d-flex align-items-center justify-content-center" style="height: 120px; border-top-left-radius: 0.5rem; border-top-right-radius: 0.5rem;">
                                                <i class="fas fa-building fa-3x text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="card-header bg-light">
                                            <h5 class="card-title mb-0"><?= htmlspecialchars($branch['branch_name']); ?></h5>
                                            <p class="card-subtitle text-muted mb-0"><i class="fas fa-map-marker-alt fa-xs"></i> <?= htmlspecialchars($branch['branch_address']); ?></p>
                                        </div>
                                        <ul class="list-group list-group-flush flex-grow-1">
                                            <?php if (!empty($branch['department_name'])): ?>
                                                <li class="list-group-item">
                                                    <i class="fas fa-graduation-cap fa-fw me-2"></i>
                                                    <span class="badge bg-primary department-badge"><?= htmlspecialchars($branch['department_name']); ?></span>
                                                </li>
                                            <?php endif; ?>
                                            <li class="list-group-item"><i class="fas fa-user-tie fa-fw me-2"></i><?= htmlspecialchars($branch['contact_person'] ?: 'N/A'); ?></li>
                                            <li class="list-group-item"><i class="fas fa-phone fa-fw me-2"></i><?= htmlspecialchars($branch['contact_phone'] ?: 'N/A'); ?></li>
                                            <li class="list-group-item"><i class="fas fa-calendar-alt fa-fw me-2"></i><?= $branch['created_at'] ? date('M d, Y', strtotime($branch['created_at'])) : 'N/A'; ?></li>
                                        </ul>
                                        <div class="card-footer d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge rounded-pill bg-<?= strtolower($branch['status']) == 'active' ? 'success' : 'danger'; ?>-soft text-<?= strtolower($branch['status']) == 'active' ? 'success' : 'danger'; ?>"><?= ucfirst(htmlspecialchars($branch['status'])); ?></span>
                                            </div>
                                            <div class="actions">
                                                <a href="?edit=<?= $branch['branch_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a>
                                                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $branch['branch_id'] ?>)" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- LIST VIEW -->
                            <div id="tableView"     class="animate__animated animate__fadeInUp">
                                <form method="POST" id="bulkActionForm">
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <div class="input-group">
                                                <select class="form-select" name="bulk_action" id="bulkActionSelect"><option selected disabled>Bulk Actions...</option><option value="activate">Activate</option><option value="deactivate">Deactivate</option><option value="delete">Delete</option></select>
                                                <button class="btn btn-outline-secondary" type="button" id="applyBulkAction">Apply</button>
                                            </div>
                                        </div>
                                    </div>
                                    <table id="branchesTable" class="table table-hover table-striped" style="width:100%">
                                        <thead class="table-light"><tr><th class="text-center"><input type="checkbox" id="selectAll"></th><th>Logo</th><th>Branch Name</th><th>Department</th><th>Address</th><th>Status</th><th>Established</th><th class="text-center">Actions</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($branches as $branch): ?>
                                            <tr>
                                                <td class="text-center"><input type="checkbox" name="branch_ids[]" value="<?= $branch['branch_id'] ?>" class="branch-checkbox"></td>
                                                <td>
                                                    <?php if (!empty($branch['logo'])): ?>
                                                        <img src="<?= htmlspecialchars($path . $branch['logo']); ?>" alt="Logo" class="branch-logo">
                                                    <?php else: ?>
                                                        <div class="bg-light d-flex align-items-center justify-content-center branch-logo">
                                                            <i class="fas fa-building text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td><strong><?= htmlspecialchars($branch['branch_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($branch['contact_person'] ?: 'No contact') ?></small></td>
                                                <td><?= htmlspecialchars($branch['department_name'] ?? 'N/A') ?></td>
                                                <td><?= htmlspecialchars($branch['branch_address']) ?></td>
                                                <td>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input status-toggle" type="checkbox" role="switch" data-id="<?= $branch['branch_id'] ?>" <?= strtolower($branch['status']) == 'active' ? 'checked' : '' ?>>
                                                        <label class="form-check-label"><?= ucfirst(htmlspecialchars($branch['status'])) ?></label>
                                                    </div>
                                                </td>
                                                <td><?= $branch['established_date'] ? date('Y-m-d', strtotime($branch['established_date'])) : 'N/A' ?></td>
                                                <td class="text-center">
                                                    <a href="?edit=<?= $branch['branch_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a> 
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $branch['branch_id'] ?>)" title="Delete"><i class="fas fa-trash-alt"></i></button>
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
<script>
$(document).ready(function() {
    // --- Initialize DataTables ---
    const table = $('#branchesTable').DataTable({
        responsive: true,
        columnDefs: [{ orderable: false, targets: [0, 1, 7] }],
        language: { search: "_INPUT_", searchPlaceholder: "Search branches..." },
        pageLength: 10,
        lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]]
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

    // --- Logo Preview ---
    $('#logo').on('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#logoPreview').html('<img src="' + e.target.result + '" class="logo-preview" alt="Logo Preview">');
            }
            reader.readAsDataURL(file);
        } else {
            $('#logoPreview').html('');
        }
    });

    // --- Remove Logo Checkbox Logic ---
    $('#removeLogo').on('change', function() {
        if (this.checked) {
            $('#currentLogoPreview').css('opacity', '0.3');
        } else {
            $('#currentLogoPreview').css('opacity', '1');
        }
    });

    // --- AJAX Status Toggle ---
    $(document).on('change', '.status-toggle', function() {
        const checkbox = $(this);
        const branchId = checkbox.data('id');
        const newStatus = checkbox.is(':checked') ? 'active' : 'inactive';
        checkbox.next('label').text('Updating...');
        
        $.post('branches.php', { toggle_status: 1, branch_id: branchId, status: newStatus }, function(response) {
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
        $('.branch-checkbox').prop('checked', this.checked); 
    });
    
    $('#applyBulkAction').on('click', function() {
        const action = $('#bulkActionSelect').val();
        if (!action) { 
            Swal.fire('Oops...', 'Please select an action to apply.', 'warning'); 
            return; 
        }
        
        if ($('.branch-checkbox:checked').length === 0) { 
            Swal.fire('Oops...', 'Please select at least one branch.', 'warning'); 
            return; 
        }
        
        Swal.fire({
            title: 'Are you sure?',
            text: `You are about to ${action} the selected branches. This could be irreversible!`,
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
function confirmDelete(branchId) {
    Swal.fire({
        title: 'Confirm Deletion',
        text: "Are you sure you want to delete this branch? It can only be deleted if no students are assigned.",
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
            form.action = 'branches.php';
            form.innerHTML = `<input type="hidden" name="branch_ids[]" value="${branchId}">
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