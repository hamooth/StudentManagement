<?php
require_once '../include/config.php';

// Ensure user is logged in
if (!isset($_SESSION['user_type'])) {
    header('Location: login.php');
    exit();
}

$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

// Handle form submissions within a transaction for data integrity
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // --- ADD COURSE ---
    if (isset($_POST['add_course'])) {
        $conn->beginTransaction();
        try {
            $courseName = trim($_POST['course_name']);
            $courseCode = trim($_POST['course_code']);
            $description = trim($_POST['description']);
            $duration = $_POST['duration'];
            $fee = $_POST['fee'];
            $status = $_POST['status'];
            $branchIds = isset($_POST['branches']) ? $_POST['branches'] : [];
            $createdBy = $_SESSION['user_id'];

            // 1. Insert into courses table
            $stmt = $conn->prepare("INSERT INTO courses (course_name, course_code, description, duration_months, fee, status, created_by) 
                                  VALUES (:course_name, :course_code, :description, :duration, :fee, :status, :created_by)");
            $stmt->execute([
                ':course_name' => $courseName,
                ':course_code' => $courseCode,
                ':description' => $description,
                ':duration' => $duration,
                ':fee' => $fee,
                ':status' => $status,
                ':created_by' => $createdBy
            ]);
            $courseId = $conn->lastInsertId();

            // 2. Insert into course_branches table
            if (!empty($branchIds) && $courseId) {
                $stmtBranch = $conn->prepare("INSERT INTO course_branches (course_id, branch_id) VALUES (:course_id, :branch_id)");
                foreach ($branchIds as $branchId) {
                    $stmtBranch->execute([':course_id' => $courseId, ':branch_id' => $branchId]);
                }
            }

            $conn->commit();
            $_SESSION['success'] = "Course and its branch associations added successfully!";
            header("Location: courses.php");
            exit();
        } catch (PDOException $e) {
            $conn->rollBack();
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
    } 
    // --- EDIT COURSE ---
    elseif (isset($_POST['edit_course'])) {
        $conn->beginTransaction();
        try {
            $courseId = $_POST['course_id'];
            $courseName = trim($_POST['course_name']);
            $courseCode = trim($_POST['course_code']);
            $description = trim($_POST['description']);
            $duration = $_POST['duration'];
            $fee = $_POST['fee'];
            $status = $_POST['status'];
            $branchIds = isset($_POST['branches']) ? $_POST['branches'] : [];

            // 1. Update the courses table
            $stmt = $conn->prepare("UPDATE courses SET 
                                  course_name = :course_name, course_code = :course_code, description = :description, 
                                  duration_months = :duration, fee = :fee, status = :status, updated_at = NOW()
                                  WHERE course_id = :course_id");
            $stmt->execute([
                ':course_name' => $courseName,
                ':course_code' => $courseCode,
                ':description' => $description,
                ':duration' => $duration,
                ':fee' => $fee,
                ':status' => $status,
                ':course_id' => $courseId
            ]);

            // 2. Sync branch associations (delete old, insert new)
            // 2a. Delete existing associations
            $stmtDeleteBranches = $conn->prepare("DELETE FROM course_branches WHERE course_id = :course_id");
            $stmtDeleteBranches->bindParam(':course_id', $courseId);
            $stmtDeleteBranches->execute();

            // 2b. Insert new associations
            if (!empty($branchIds)) {
                $stmtInsertBranch = $conn->prepare("INSERT INTO course_branches (course_id, branch_id) VALUES (:course_id, :branch_id)");
                foreach ($branchIds as $branchId) {
                    $stmtInsertBranch->execute([':course_id' => $courseId, ':branch_id' => $branchId]);
                }
            }

            $conn->commit();
            $_SESSION['success'] = "Course updated successfully!";
            header("Location: courses.php");
            exit();
        } catch (PDOException $e) {
            $conn->rollBack();
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
    } 
    // --- DELETE COURSE ---
    elseif (isset($_POST['delete_course'])) {
        $courseId = $_POST['course_id'];
        try {
            // Check for enrolled students is still a good safety measure
            $stmtCheck = $conn->prepare("SELECT COUNT(*) FROM students WHERE course_id = :course_id");
            $stmtCheck->bindParam(':course_id', $courseId);
            $stmtCheck->execute();
            if ($stmtCheck->fetchColumn() > 0) {
                $_SESSION['error'] = "Cannot delete course! Students are enrolled in it.";
            } else {
                // Deletion from `course_branches` will happen automatically if using ON DELETE CASCADE in the DB
                $stmtDelete = $conn->prepare("DELETE FROM courses WHERE course_id = :course_id");
                $stmtDelete->bindParam(':course_id', $courseId);
                if ($stmtDelete->execute()) {
                    $_SESSION['success'] = "Course deleted successfully!";
                }
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
        header("Location: courses.php");
        exit();
    }
}

// --- DATA FETCHING ---
// Get all courses with their associated branches
$stmt = $conn->query("
    SELECT 
        c.*, 
        u.full_name as created_by_name,
        GROUP_CONCAT(b.branch_name ORDER BY b.branch_name SEPARATOR ', ') as available_branches
    FROM courses c
    LEFT JOIN users u ON c.created_by = u.user_id
    LEFT JOIN course_branches cb ON c.course_id = cb.course_id
    LEFT JOIN branches b ON cb.branch_id = b.branch_id
    GROUP BY c.course_id
    ORDER BY c.course_name
");
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all branches for the form select
$branchesStmt = $conn->query("SELECT branch_id, branch_name FROM branches ORDER BY branch_name");
$allBranches = $branchesStmt->fetchAll(PDO::FETCH_ASSOC);

// Get stats
$totalCourses = count($courses);
$activeCourses = count(array_filter($courses, fn($c) => $c['status'] == 'Active'));
$inactiveCourses = $totalCourses - $activeCourses;

// Check if showing add/edit form
$showForm = isset($_GET['action']) && $_GET['action'] == 'add';
$editCourse = null;
$selectedBranches = [];

if (isset($_GET['edit'])) {
    $courseId = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM courses WHERE course_id = :course_id");
    $stmt->bindParam(':course_id', $courseId);
    $stmt->execute();
    $editCourse = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($editCourse) {
        $showForm = true;
        // Fetch branches associated with this course
        $stmtSelectedBranches = $conn->prepare("SELECT branch_id FROM course_branches WHERE course_id = :course_id");
        $stmtSelectedBranches->bindParam(':course_id', $courseId);
        $stmtSelectedBranches->execute();
        $selectedBranches = $stmtSelectedBranches->fetchAll(PDO::FETCH_COLUMN);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Management | H & D Nursing School</title>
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
        .course-card { transition: all 0.3s ease; display: flex; flex-direction: column; }
        .course-card:hover { transform: translateY(-5px); box-shadow: 0 12px 20px rgba(0,0,0,0.1); }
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
        .branch-badge {
            font-size: 0.75em;
            margin-right: 4px;
            margin-bottom: 4px;
        }
        .no-results { display: none; text-align: center; }
        
        /* Responsive Sidebar CSS */
        .sidebar {
            transition: transform 0.3s ease-in-out;
        }
        .sidebar-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1040;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease-in-out, visibility 0.3s ease-in-out;
        }
        .sidebar-backdrop.active {
            opacity: 1;
            visibility: visible;
        }
        @media (max-width: 991.98px) {
            .sidebar {
                position: fixed;
                top: 0;
                left: 0;
                bottom: 0;
                z-index: 1050;
                transform: translateX(-100%);
                background-color: #fff;
            }
            .sidebar.active {
                transform: translateX(0);
            }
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
        <span class="navbar-brand mb-0 h1">Course Management</span>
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
            </div>
            
            <?php if ($showForm): ?>
                <!-- ADD/EDIT FORM VIEW -->
                <div class="card shadow-sm animate__animated animate__fadeIn">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-graduation-cap me-2"></i><?= $editCourse ? 'Edit Course' : 'Create New Course'; ?></h5>
                        <a href="courses.php" class="btn-close" aria-label="Close"></a>
                    </div>
                    <div class="card-body p-4">
                        <form id="courseForm" method="POST" class="needs-validation" novalidate>
                            <?php if ($editCourse): ?>
                                <input type="hidden" name="course_id" value="<?= htmlspecialchars($editCourse['course_id']); ?>">
                            <?php endif; ?>
                            
                            <div class="form-section-divider">Course Details</div>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label for="course_name" class="form-label">Course Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="course_name" name="course_name" value="<?= htmlspecialchars($editCourse['course_name'] ?? ''); ?>" placeholder="Course Name" required>
                                    <div class="invalid-feedback">Please provide a course name.</div>
                                </div>
                                <div class="col-md-4">
                                    <label for="course_code" class="form-label">Course Code <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="course_code" name="course_code" value="<?= htmlspecialchars($editCourse['course_code'] ?? ''); ?>" placeholder="Course Code" required>
                                    <div class="invalid-feedback">Please provide a course code.</div>
                                </div>
                                <div class="col-12">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" placeholder="Description" style="height: 100px"><?= htmlspecialchars($editCourse['description'] ?? ''); ?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label for="duration" class="form-label">Duration (months) <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="duration" name="duration" value="<?= htmlspecialchars($editCourse['duration_months'] ?? ''); ?>" placeholder="Duration (months)" required>
                                    <div class="invalid-feedback">Please provide duration.</div>
                                </div>
                                <div class="col-md-4">
                                    <label for="fee" class="form-label">Course Fee (LKR) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="fee" name="fee" value="<?= htmlspecialchars($editCourse['fee'] ?? ''); ?>" placeholder="Course Fee (LKR)" required>
                                    <div class="invalid-feedback">Please provide the fee.</div>
                                </div>
                                <div class="col-md-4">
                                    <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="Active" <?= (isset($editCourse) && $editCourse['status'] == 'Active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="Inactive" <?= (isset($editCourse) && $editCourse['status'] == 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a status.</div>
                                </div>
                                
                                <!-- Branch Selection -->
                                <div class="col-12">
                                    <label for="branches" class="form-label">Available Branches <span class="text-danger">*</span></label>
                                    <select class="form-select" id="branches" name="branches[]" multiple required size="5">
                                        <?php foreach ($allBranches as $branch): ?>
                                            <option value="<?= $branch['branch_id']; ?>" <?= in_array($branch['branch_id'], $selectedBranches) ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($branch['branch_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Hold down the Ctrl (windows) / Command (Mac) button to select multiple options.</div>
                                    <div class="invalid-feedback">Please select at least one branch.</div>
                                </div>
                            </div>
                            
                            <div class="mt-4 pt-4 border-top">
                                <?php if ($editCourse): ?>
                                    <button type="submit" name="edit_course" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i>Save Changes</button>
                                <?php else: ?>
                                    <button type="submit" name="add_course" class="btn btn-primary btn-lg"><i class="fas fa-plus-circle me-2"></i>Create Course</button>
                                <?php endif; ?>
                                <a href="courses.php" class="btn btn-outline-secondary btn-lg"><i class="fas fa-times me-2"></i>Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <!-- DASHBOARD STATS -->
                <div class="row g-4 mb-4">
                    <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-primary h-100"><div class="card-body"><h5 class="card-title text-primary">Total Courses</h5><p class="card-text fs-2 fw-bold"><?= $totalCourses ?></p></div></div></div>
                    <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-success h-100"><div class="card-body"><h5 class="card-title text-success">Active</h5><p class="card-text fs-2 fw-bold"><?= $activeCourses ?></p></div></div></div>
                    <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-warning h-100"><div class="card-body"><h5 class="card-title text-warning">Inactive</h5><p class="card-text fs-2 fw-bold"><?= $inactiveCourses ?></p></div></div></div>
                </div>

                <!-- COURSES LISTING & MANAGEMENT VIEW -->
                <div class="card shadow-sm">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-graduation-cap me-2"></i>Courses List</h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="btn-group view-toggle" role="group">
                                <button type="button" class="btn btn-sm btn-outline-secondary active" id="showGridView" title="Grid View"><i class="fas fa-th-large"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="showListView" title="List View"><i class="fas fa-list"></i></button>
                            </div>
                            <a href="courses.php?action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus fa-sm me-2"></i>Add Course</a>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <?php if (empty($courses)): ?>
                            <div class="text-center empty-state animate__animated animate__fadeIn">
                                <i class="fas fa-book-open fa-4x text-muted mb-4"></i>
                                <h3 class="text-muted">No Courses Found</h3>
                                <p class="text-muted">Get started by creating your first course.</p>
                                <a href="courses.php?action=add" class="btn btn-primary mt-3"><i class="fas fa-plus me-2"></i>Add Course</a>
                            </div>
                        <?php else: ?>
                            <!-- GRID VIEW -->
                            <div id="gridView" class="row g-4 animate__animated animate__fadeInUp">
                                <?php foreach ($courses as $course): ?>
                                <div class="col-md-6 col-lg-4 course-item" data-search-term="<?= strtolower(htmlspecialchars($course['course_name'].' '.$course['course_code'].' '.$course['available_branches'])); ?>">
                                    <div class="card course-card h-100">
                                        <div class="card-header bg-light">
                                            <h5 class="card-title mb-0"><?= htmlspecialchars($course['course_name']); ?></h5>
                                            <p class="card-subtitle text-muted mb-0"><?= htmlspecialchars($course['course_code']); ?></p>
                                        </div>
                                        <div class="card-body flex-grow-1">
                                            <p class="card-text text-muted small"><?= htmlspecialchars(trim($course['description']) ?: 'No description provided'); ?></p>
                                            <div class="mb-3">
                                                <i class="fas fa-map-marker-alt text-muted me-1"></i>
                                                <?php if (!empty($course['available_branches'])): ?>
                                                    <?php foreach(explode(', ', $course['available_branches']) as $branchName): ?>
                                                        <span class="badge bg-light text-dark border branch-badge"><?= htmlspecialchars($branchName); ?></span>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic">No branches assigned</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="card-footer d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge rounded-pill bg-<?= strtolower($course['status']) == 'active' ? 'success' : 'secondary'; ?>-soft text-<?= strtolower($course['status']) == 'active' ? 'success' : 'secondary'; ?>">
                                                    <?= ucfirst(htmlspecialchars($course['status'])); ?>
                                                </span>
                                                <span class="badge bg-light text-dark border">LKR <?= number_format($course['fee']); ?></span>
                                            </div>
                                            <div class="actions">
                                                <a href="?edit=<?= $course['course_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a>
                                                <button class="btn btn-sm btn-outline-danger delete-course-btn" 
                                                        data-id="<?= $course['course_id']; ?>" 
                                                        data-name="<?= htmlspecialchars($course['course_name']); ?>" 
                                                        title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- LIST VIEW -->
                            <div id="tableView" class="animate__animated animate__fadeInUp">
                                <div class="input-group mb-3">
                                    <span class="input-group-text bg-light border-end-0"><i class="fas fa-search"></i></span>
                                    <input type="text" id="searchInput" class="form-control border-start-0" placeholder="Search courses...">
                                </div>
                                <table id="coursesTable" class="table table-hover table-striped" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Course</th>
                                            <th>Code</th>
                                            <th>Duration</th>
                                            <th>Fee</th>
                                            <th>Branches</th>
                                            <th>Status</th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($courses as $course): ?>
                                        <tr class="course-item" data-search-term="<?= strtolower(htmlspecialchars($course['course_name'].' '.$course['course_code'].' '.$course['available_branches'])); ?>">
                                            <td>
                                                <strong><?= htmlspecialchars($course['course_name']); ?></strong>
                                                <div class="text-muted small"><?= htmlspecialchars(trim($course['description']) ?: 'No description'); ?></div>
                                            </td>
                                            <td><?= htmlspecialchars($course['course_code']); ?></td>
                                            <td><?= htmlspecialchars($course['duration_months']); ?> months</td>
                                            <td>LKR <?= number_format($course['fee']); ?></td>
                                            <td>
                                                <?php if (!empty($course['available_branches'])): ?>
                                                    <?php foreach(explode(', ', $course['available_branches']) as $branchName): ?>
                                                        <span class="badge bg-light text-dark border branch-badge"><?= htmlspecialchars($branchName); ?></span>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill bg-<?= strtolower($course['status']) == 'active' ? 'success' : 'secondary'; ?>-soft text-<?= strtolower($course['status']) == 'active' ? 'success' : 'secondary'; ?>">
                                                    <?= ucfirst(htmlspecialchars($course['status'])); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <a href="?edit=<?= $course['course_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a> 
                                                <button type="button" class="btn btn-sm btn-outline-danger delete-course-btn" 
                                                        data-id="<?= $course['course_id']; ?>" 
                                                        data-name="<?= htmlspecialchars($course['course_name']); ?>" 
                                                        title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="no-results mt-4">
                                <i class="fas fa-search fa-3x text-muted mb-3"></i>
                                <h5>No courses match your search.</h5>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle text-danger me-2"></i> Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the course: <br><strong><span id="deleteCourseName"></span></strong>?</p>
                <p class="text-danger small">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <form method="POST" id="deleteForm">
                    <input type="hidden" name="course_id" id="deleteCourseId">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_course" class="btn btn-danger">Delete</button>
                </form>
            </div>
        </div>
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
    const table = $('#coursesTable').DataTable({
        responsive: true,
        columnDefs: [{ orderable: false, targets: [6] }],
        language: { search: "_INPUT_", searchPlaceholder: "Search courses..." },
        pageLength: 10,
        lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]]
    });

    // --- Display Session Toasts ---
    <?php if (isset($_SESSION['success'])): ?>Swal.fire({toast:true, position:'top-end', icon:'success', title:'<?= addslashes($_SESSION['success']) ?>', showConfirmButton:false, timer:3500, timerProgressBar:true}); <?php unset($_SESSION['success']); endif; ?>
    <?php if (isset($_SESSION['error'])): ?>Swal.fire({toast:true, position:'top-end', icon:'error', title:'<?= addslashes($_SESSION['error']) ?>', showConfirmButton:false, timer:5000, timerProgressBar:true}); <?php unset($_SESSION['error']); endif; ?>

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

    // --- Search/Filter Handler ---
    $('#searchInput').on('keyup', function (e) {
        const searchTerm = $(this).val().toLowerCase();
        let visibleCount = 0;
        
        $('.course-item').each(function() {
            const isVisible = $(this).data('search-term').includes(searchTerm);
            $(this).toggle(isVisible);
            if(isVisible) visibleCount++;
        });
        
        if (visibleCount === 0 && $('.course-item').length > 0) {
            $('.no-results').show();
        } else {
            $('.no-results').hide();
        }
    });

    // --- Delete Confirmation Modal ---
    $('.delete-course-btn').on('click', function () {
        const courseId = $(this).data('id');
        const courseName = $(this).data('name');

        $('#deleteCourseId').val(courseId);
        $('#deleteCourseName').text(courseName);
        $('#deleteModal').modal('show');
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
</script>
</body>
</html>