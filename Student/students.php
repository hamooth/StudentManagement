<?php
require_once '../include/config.php';

// Enhanced session and permission check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../Login/login.php");
    exit();
}

// Get user details from session
$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

// =================================================================
// ==              HANDLE POST REQUEST (SOFT DELETE)              ==
// =================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_student'])) {
    if ($userType !== 'admin') {
        $_SESSION['error'] = "You do not have permission to perform this action.";
        header("Location: students.php");
        exit();
    }

    $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
    if ($studentId) {
        try {
            // Soft delete with additional audit info
            $stmt = $conn->prepare("UPDATE students SET status = 'deleted', deleted_by = :user_id, deleted_at = NOW() WHERE student_id = :student_id");
            $stmt->bindParam(':student_id', $studentId, PDO::PARAM_INT);
            $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Student has been successfully deleted.";
                // Log the deletion
               // logAction($conn, "Student Deleted", "Student ID: $studentId was deleted by {$_SESSION['user_id']}");
            } else {
                $_SESSION['error'] = "Error updating the student record.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "A database error occurred: " . $e->getMessage();
            error_log("Database error: " . $e->getMessage());
        }
    } else {
        $_SESSION['error'] = "Invalid student ID provided.";
    }
    header("Location: students.php");
    exit();
}

// =================================================================
// ==                  HANDLE GET REQUEST (VIEW)                  ==
// =================================================================
$viewStudent = null;
$searchTerm = '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 15; // Number of items per page

// --- A) VIEW A SINGLE STUDENT'S DETAILS ---
if (isset($_GET['view'])) {
    $studentId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);

    if ($studentId) {
        try {
            $stmt = $conn->prepare("SELECT s.*, c.course_name 
                                   FROM students s
                                   LEFT JOIN courses c ON s.course_id = c.course_id
                                   WHERE s.student_id = :student_id AND s.status = 'active'");
            $stmt->bindParam(':student_id', $studentId, PDO::PARAM_INT);
            $stmt->execute();
            $viewStudent = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
            header("Location: students.php");
            exit();
        }
    }

    if ($viewStudent) {
        // Fetch related data with prepared statements
        try {
            $olStmt = $conn->prepare("SELECT * FROM student_ol_qualifications WHERE student_id = :student_id");
            $olStmt->execute([':student_id' => $studentId]);
            $viewOLQualifications = $olStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $alStmt = $conn->prepare("SELECT * FROM student_al_qualifications WHERE student_id = :student_id");
            $alStmt->execute([':student_id' => $studentId]);
            $viewALQualifications = $alStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $profQualStmt = $conn->prepare("SELECT qualification FROM student_professional_quals WHERE student_id = :student_id");
            $profQualStmt->execute([':student_id' => $studentId]);
            $viewProfessionalQuals = $profQualStmt->fetchAll(PDO::FETCH_COLUMN, 0);

            $otherQualStmt = $conn->prepare("SELECT qualification FROM student_other_quals WHERE student_id = :student_id");
            $otherQualStmt->execute([':student_id' => $studentId]);
            $viewOtherQuals = $otherQualStmt->fetchAll(PDO::FETCH_COLUMN, 0);

            $refereeStmt = $conn->prepare("SELECT * FROM student_referees WHERE student_id = :student_id");
            $refereeStmt->execute([':student_id' => $studentId]);
            $viewReferees = $refereeStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error loading student details: " . $e->getMessage();
            header("Location: students.php");
            exit();
        }
    } else {
        $_SESSION['error'] = "Student not found or has been deleted.";
        header("Location: students.php");
        exit();
    }
}
// --- B) LIST ALL STUDENTS (WITH OPTIONAL SEARCH) ---
else {
    $sql = "SELECT SQL_CALC_FOUND_ROWS 
                   s.student_id, s.first_name, s.last_name, s.gender, s.student_code, 
                   s.nic_no, s.email, s.phone, s.enrollment_date, c.course_name
            FROM students s
            LEFT JOIN courses c ON s.course_id = c.course_id
            WHERE s.status = 'active'";
    $params = [];

    if (!empty($_GET['search'])) {
        $searchTerm = trim($_GET['search']);
        $sql .= " AND (s.student_code LIKE :search OR s.nic_no LIKE :search OR CONCAT(s.first_name, ' ', s.last_name) LIKE :search)";
        $params[':search'] = '%' . $searchTerm . '%';
    }
    
    // Add pagination
    $offset = ($page - 1) * $perPage;
    $sql .= " ORDER BY s.student_id DESC LIMIT :offset, :perPage";

    try {
        $stmt = $conn->prepare($sql);
        
        // Bind pagination parameters
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
        
        // Bind search parameter if exists
        if (!empty($searchTerm)) {
            $stmt->bindValue(':search', '%' . $searchTerm . '%', PDO::PARAM_STR);
        }
        
        $stmt->execute();
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get total count for pagination
        $totalStmt = $conn->query("SELECT FOUND_ROWS()");
        $totalStudents = $totalStmt->fetchColumn();
        $totalPages = ceil($totalStudents / $perPage);
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
        $students = [];
        $totalPages = 1;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $viewStudent ? 'Student Details' : 'Students List' ?> | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <?php include '../include/head.php'; ?>
    <style>
        .student-photo, .student-profile-avatar { 
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            background-color: #0d6efd; 
            color: white; 
            font-weight: bold; 
            border-radius: 50%; 
        }
        .student-photo { 
            width: 40px; 
            height: 40px; 
            line-height: 40px;
        }
        .student-profile-avatar { 
            width: 80px; 
            height: 80px; 
            font-size: 2.5rem; 
        }
        .student-profile-header { 
            background-color: #f8f9fa; 
            padding: 1.5rem; 
            border-radius: .5rem; 
            border: 1px solid #dee2e6; 
            margin-bottom: 1.5rem; 
        }
        .tab-content { 
            border: 1px solid #dee2e6; 
            border-top: none; 
            padding: 1.5rem; 
            border-radius: 0 0 .25rem .25rem; 
        }
        .view-data-label { 
            font-weight: bold; 
            color: #495057; 
            font-size: 0.9rem; 
        }
        .section-title-print { 
            background-color: #e9ecef !important; 
            padding: 0.75rem 1.25rem; 
            border-left: 4px solid #0d6efd !important; 
            margin-top: 2rem; 
            margin-bottom: 1.5rem; 
            font-weight: 600; 
            font-size: 1.1rem; 
            -webkit-print-color-adjust: exact; 
        }
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            color: white;
            z-index: 1050;
        }
        .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            background-color: #f8f9fa;
        }
        .pagination .page-item.active .page-link {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(13, 110, 253, 0.05);
        }
        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease-in-out;
            }
            .sidebar.show {
                transform: translateX(0);
            }
        }
        @media print {
            body * { visibility: hidden; }
            .no-print, .no-print * { display: none !important; }
            .print-section, .print-section * { visibility: visible; }
            .print-section { 
                position: absolute; 
                left: 0; 
                top: 0; 
                width: 100%; 
                padding: 20px; 
            }
            .card { border: none !important; box-shadow: none !important; }
            .nav-tabs { display: none; }
            .tab-content { border: none; padding: 0; }
            .tab-pane { display: block !important; opacity: 1 !important; }
            h1, h3 { color: black !important; }
        }
    </style>
</head>
<body class="bg-light">
    <?php include '../include/sidebar.php'; ?>
    
    <!-- Mobile Navigation -->
    <nav class="navbar navbar-light navbar-mobile d-lg-none">
        <button class="btn btn-outline-secondary sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1"><?= $viewStudent ? 'Student Details' : 'Students' ?></span>
        <div class="d-flex align-items-center">
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar me-2"><?= strtoupper(substr($fullName, 0, 1)) ?></div>
                    <span><?= htmlspecialchars($fullName) ?> (<?= ucfirst($userType) ?>)</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                    <li><a class="dropdown-item" href="../Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../Login/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <div class="container-fluid py-4">
            <!-- Flash Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show no-print" role="alert">
                    <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show no-print" role="alert">
                    <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <?php if (!$viewStudent): ?>
                <!-- STUDENTS LIST VIEW -->
                <div class="card-header d-flex justify-content-between align-items-center no-print">
                    <h5 class="mb-0">Students List</h5>
                    <div class="d-flex align-items-center">
                        <form action="students.php" method="GET" class="me-3">
                            <div class="input-group">
                                <input type="text" name="search" class="form-control form-control-sm" 
                                       placeholder="Search by name, NIC..." value="<?= htmlspecialchars($searchTerm) ?>">
                                <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-search"></i></button>
                                <?php if (!empty($searchTerm)): ?>
                                    <a href="students.php" class="btn btn-outline-secondary btn-sm">Clear</a>
                                <?php endif; ?>
                            </div>
                        </form>
                        <?php if ($userType === 'admin' || $userType === 'staff'): ?>
                            <a href="student_form.php" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Add Student</a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-body">
                    <?php if (!empty($searchTerm)): ?>
                        <div class="alert alert-info d-flex justify-content-between align-items-center no-print">
                            <span>Showing results for: <strong>"<?= htmlspecialchars($searchTerm) ?>"</strong></span>
                            <a href="students.php" class="btn btn-sm btn-light">Clear Search</a>
                        </div>
                    <?php endif; ?>
                    
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Student</th>
                                    <th>Admission No / NIC</th>
                                    <th>Contact</th>
                                    <th>Course</th>
                                    <th>Enrolled</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($students) > 0): ?>
                                    <?php foreach ($students as $student): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="student-photo me-3"><?= strtoupper(substr($student['first_name'], 0, 1)) ?></div>
                                                    <div>
                                                        <strong><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></strong>
                                                        <br><small class="text-muted"><?= htmlspecialchars($student['gender']) ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($student['student_code'] ?? 'N/A') ?>
                                                <br><small class="text-muted">NIC: <?= htmlspecialchars($student['nic_no'] ?? 'N/A') ?></small>
                                            </td>
                                            <td>
                                                <small>
                                                    <?= htmlspecialchars($student['email']) ?>
                                                    <br><?= htmlspecialchars($student['phone']) ?>
                                                </small>
                                            </td>
                                            <td><?= htmlspecialchars($student['course_name'] ?? 'N/A') ?></td>
                                            <td><?= date('M d, Y', strtotime($student['enrollment_date'])) ?></td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <a href="students.php?view=<?= $student['student_id'] ?>" class="btn btn-outline-info" title="View">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($userType == 'admin'): ?>
                                                        <a href="student_form.php?edit=<?= $student['student_id'] ?>" class="btn btn-outline-primary" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <button class="btn btn-outline-danger delete-btn" 
                                                                data-id="<?= $student['student_id'] ?>" 
                                                                data-name="<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>"
                                                                title="Delete">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <a href="../Payment/payments.php?student_id=<?= $student['student_id'] ?>" class="btn btn-outline-success" title="Payments">
                                                        <i class="fas fa-money-bill-wave"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-5">
                                            <h5>No Students Found</h5>
                                            <?php if (!empty($searchTerm)): ?>
                                                <p>No results match your search criteria</p>
                                            <?php else: ?>
                                                <p>No students have been registered yet</p>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation" class="mt-3 no-print">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page-1 ?><?= !empty($searchTerm) ? '&search='.urlencode($searchTerm) : '' ?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?><?= !empty($searchTerm) ? '&search='.urlencode($searchTerm) : '' ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page+1 ?><?= !empty($searchTerm) ? '&search='.urlencode($searchTerm) : '' ?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <!-- STUDENT DETAILS VIEW -->
                <div class="print-section">
                    <div class="d-flex justify-content-between align-items-center no-print mb-3">
                        <a href="students.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back to List</a>
                        <div>
                         <a href="printout.php?id=<?= $viewStudent['student_id'] ?>" target="_blank" class="btn btn-secondary"><i class="fas fa-print me-1"></i> Print
                            </a>

                            <?php if ($userType == 'admin'): ?>
                                <a href="student_form.php?edit=<?= $viewStudent['student_id'] ?>" class="btn btn-primary"><i class="fas fa-edit me-1"></i> Edit</a>
                                <button class="btn btn-danger delete-btn" 
                                        data-id="<?= $viewStudent['student_id'] ?>" 
                                        data-name="<?= htmlspecialchars($viewStudent['first_name'] . ' ' . $viewStudent['last_name']) ?>">
                                    <i class="fas fa-trash-alt me-1"></i> Delete
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="header text-center mb-4 d-none d-print-block">
                        <h1 class="h3">H & D NURSING SCHOOL</h1>
                        <p class="mb-1">STUDENT INFORMATION SHEET</p>
                    </div>

                    <div class="student-profile-header">
                        <div class="row align-items-center">
                            <div class="col-md-8 d-flex align-items-center">
                                <div class="student-profile-avatar me-4"><?= strtoupper(substr($viewStudent['first_name'], 0, 1)) ?></div>
                                <div>
                                    <h2 class="h4 mb-0"><?= htmlspecialchars($viewStudent['first_name'] . ' ' . $viewStudent['last_name']) ?></h2>
                                    <p class="text-muted mb-0">
                                        <i class="fas fa-envelope me-1"></i> <?= htmlspecialchars($viewStudent['email'] ?? 'N/A') ?>
                                        <span class="mx-2">|</span>
                                        <i class="fas fa-phone me-1"></i> <?= htmlspecialchars($viewStudent['phone'] ?? 'N/A') ?>
                                    </p>
                                </div>
                            </div>
                            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                                <div><strong>Admission No:</strong> <?= htmlspecialchars($viewStudent['student_code'] ?? 'N/A') ?></div>
                                <div><strong>Course:</strong> <?= htmlspecialchars($viewStudent['course_name'] ?? 'N/A') ?></div>
                                <div><strong>Batch:</strong> <?= htmlspecialchars($viewStudent['batch_number'] ?? 'N/A') ?></div>
                            </div>
                        </div>
                    </div>

                    <ul class="nav nav-tabs no-print" id="studentTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button">Personal</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="qualifications-tab" data-bs-toggle="tab" data-bs-target="#qualifications" type="button">Qualifications</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="guardian-tab" data-bs-toggle="tab" data-bs-target="#guardian" type="button">Guardian & Referees</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="office-tab" data-bs-toggle="tab" data-bs-target="#office" type="button">Office Info</button>
                        </li>
                    </ul>

                    <div class="tab-content" id="studentTabContent">
                        <!-- Personal Details Tab -->
                        <div class="tab-pane fade show active" id="personal" role="tabpanel">
                            <h5 class="section-title-print d-none d-print-block">Personal Information</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">NIC No</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['nic_no']) ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">Date of Birth</span>
                                    <?= " : "."{$viewStudent['date_of_birth']}" ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">Gender</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['gender']) ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">Marital Status</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['marital_status']) ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">Occupation</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['occupation']) ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <span class="view-data-label">Home Phone</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['phone'] ?? 'N/A') ?>
                                </div>
                                <div class="col-md-12 mb-3">
                                    <span class="view-data-label">Address</span>
                                    <?= nl2br(htmlspecialchars(" : ".$viewStudent['address'])) ?>, 
                                    <?= htmlspecialchars($viewStudent['city']) ?>, 
                                    <?= htmlspecialchars($viewStudent['district']) ?>.
                                </div>
                            </div>
                        </div>

                        <!-- Qualifications Tab -->
                        <div class="tab-pane fade" id="qualifications" role="tabpanel">
                            <h5 class="section-title-print d-none d-print-block">Educational Qualifications</h5>
                            

                                <div class="row">
                                    <div class="col-md-4">
                                        <?php if(!empty($viewOLQualifications['year'])): ?>
                                            <p class="fw-bold">
                                                G.C.E O/L Examination (<?= htmlspecialchars($viewOLQualifications['year']) ?>) - 
                                                Index: <?= htmlspecialchars($viewOLQualifications['index_no'] ?? 'N/A') ?>
                                            </p>
                                            <table class="table table-sm">
                                                <thead>
                                                    <tr>
                                                        <th>Subject</th>
                                                        <th class="text-center">Grade</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php for ($i = 1; $i <= 10; $i++): if(!empty($viewOLQualifications['subject'.$i])): ?>
                                                        <tr>
                                                            <td><?= htmlspecialchars($viewOLQualifications['subject'.$i]) ?></td>
                                                            <td class="text-center"><span class="badge bg-secondary"><?= htmlspecialchars($viewOLQualifications['grade'.$i]) ?></span></td>
                                                        </tr>
                                                    <?php endif; endfor; ?>
                                                </tbody>
                                            </table>
                                        <?php endif; ?>
                                    </div>



                                    <div class="col-md-4">
                                        <?php if(!empty($viewALQualifications['year'])): ?>
                                        <p class="fw-bold">
                                            G.C.E A/L Examination (<?= htmlspecialchars($viewALQualifications['year']) ?>) - 
                                            Index: <?= htmlspecialchars($viewALQualifications['index_no'] ?? 'N/A') ?>
                                        </p>
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Subject</th>
                                                    <th class="text-center">Grade</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php for ($i = 1; $i <= 4; $i++): if(!empty($viewALQualifications['subject'.$i])): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($viewALQualifications['subject'.$i]) ?></td>
                                                        <td class="text-center"><span class="badge bg-secondary"><?= htmlspecialchars($viewALQualifications['grade'.$i]) ?></span></td>
                                                    </tr>
                                                <?php endif; endfor; ?>
                                            </tbody>
                                        </table>
                                        <?php endif; ?>
                                    </div>



                                    <div class="col-md-4">
                                        <?php if (!empty($viewProfessionalQuals)): ?>
                                        <p class="fw-bold">Professional Qualifications</p>
                                        <ul>
                                            <?php foreach($viewProfessionalQuals as $q): ?>
                                                <li><?= htmlspecialchars($q) ?></li>
                                            <?php endforeach; ?>
                                        </ul><hr>
                                        <?php endif; ?>

                                        <?php if (!empty($viewProfessionalQuals)): ?>
                                        <p class="fw-bold">Professional Qualifications</p>
                                        <ul>
                                            <?php foreach($viewProfessionalQuals as $q): ?>
                                                <li><?= htmlspecialchars($q) ?></li>
                                            <?php endforeach; ?>
                                        </ul><hr>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($viewOtherQuals)): ?>
                                        <p class="fw-bold">Other Qualifications</p>
                                        <ul>
                                            <?php foreach($viewOtherQuals as $q): ?>
                                                <li><?= htmlspecialchars($q) ?></li>
                                            <?php endforeach; ?>
                                        </ul><hr>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            
                            
                            

                            
                        </div>

                        <!-- Guardian Tab -->
                        <div class="tab-pane fade" id="guardian" role="tabpanel">
                            <h5 class="section-title-print d-none d-print-block">Guardian & Referee Information</h5>
                            <p class="fw-bold">Guardian Information</p>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <span class="view-data-label">Guardian's Name</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['guardian_name']) ?>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <span class="view-data-label">Guardian's Contact</span>
                                    <?= htmlspecialchars(" : ".$viewStudent['guardian_phone']) ?>
                                </div>
                            </div>
                            <hr>
                            
                            <?php if(!empty($viewReferees)): ?>
                            <p class="fw-bold">Non-Related Referees</p>
                            <table class="table table-sm table-bordered">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Position</th>
                                        <th>Contact</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($viewReferees as $ref): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($ref['name']) ?></td>
                                        <td><?= htmlspecialchars($ref['position']) ?></td>
                                        <td><?= htmlspecialchars($ref['phone']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endif; ?>
                        </div>

                        <!-- Office Info Tab -->
                        <div class="tab-pane fade" id="office" role="tabpanel">
                            <h5 class="section-title-print d-none d-print-block">Office Information</h5>
                            <p><strong>Enrolled on:</strong> <?= date('F j, Y', strtotime($viewStudent['enrollment_date'])) ?></p>
                            <p><strong>Submitted Documents:</strong></p>
                            <div class="d-flex">
                                <div class="form-check me-4">
                                    <input class="form-check-input" type="checkbox" <?= $viewStudent['result_sheet_copy'] ? 'checked' : '' ?> disabled>
                                    <label class="form-check-label">Result Sheet</label>
                                </div>
                                <div class="form-check me-4">
                                    <input class="form-check-input" type="checkbox" <?= $viewStudent['nic_copy'] ? 'checked' : '' ?> disabled>
                                    <label class="form-check-label">NIC Copy</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" <?= $viewStudent['birth_cert_copy'] ? 'checked' : '' ?> disabled>
                                    <label class="form-check-label">Birth Certificate</label>
                                </div>
                            </div>
                            <hr>
                            <p><strong>Student Signature:</strong></p>
                            <?php if (!empty($viewStudent['signature_data'])): ?>
                                <img src="<?= $viewStudent['signature_data'] ?>" alt="Student Signature" style="background: #fff; border: 1px solid #ccc; max-width: 250px;">
                            <?php else: ?>
                                <p class="text-muted">No signature on file.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <?php if ($userType == 'admin'): ?>
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this student?</p>
                    <p class="text-danger">You are about to delete: <strong id="studentNameToDelete"></strong></p>
                    <p class="text-warning small">
                        <strong>Note:</strong> This action will be preserved for records. <br>
                        It can be recovered by an administrator.
                    </p>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="students.php">
                        <input type="hidden" name="student_id" id="deleteStudentId">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_student" class="btn btn-danger">Yes, Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php require("../include/footer.php"); ?>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    // Show success message if exists
    <?php if (isset($_SESSION['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Success',
            text: '<?php echo $_SESSION['success']; ?>',
            timer: 3000,
            showConfirmButton: false
        });
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    // Show error message if exists
    <?php if (isset($_SESSION['error'])): ?>
        Swal.fire({
            icon: 'error',
            title: 'Error',
            html: '<?php echo $_SESSION['error']; ?>'
        });
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Sidebar toggle functionality
        const sidebarToggler = document.getElementById('sidebarToggler');
        const sidebar = document.querySelector('.sidebar');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');
        
        if (sidebarToggler) {
            sidebarToggler.addEventListener('click', () => {
                sidebar.classList.toggle('show');
                sidebarBackdrop.style.display = sidebar.classList.contains('show') ? 'block' : 'none';
            });
        }
        
        if (sidebarBackdrop) {
            sidebarBackdrop.addEventListener('click', () => {
                sidebar.classList.remove('show');
                sidebarBackdrop.style.display = 'none';
            });
        }

        // Delete confirmation modal logic
        const deleteModalEl = document.getElementById('deleteModal');
        if (deleteModalEl) {
            const deleteModal = new bootstrap.Modal(deleteModalEl);
            const deleteStudentIdInput = document.getElementById('deleteStudentId');
            const studentNameToDelete = document.getElementById('studentNameToDelete');
            
            document.querySelectorAll('.delete-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const studentId = this.dataset.id;
                    const studentName = this.dataset.name;
                    deleteStudentIdInput.value = studentId;
                    studentNameToDelete.textContent = studentName;
                    deleteModal.show();
                });
            });
        }

        // Initialize tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
    </script>
</body>
</html>