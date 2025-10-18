<?php
require_once '../include/config.php';

$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_attendance'])) {
        $date = $_POST['attendance_date'];
        $branchId = $_POST['branch_id'];
        $courseId = $_POST['course_id'];

        // Mark attendance for each student
        foreach ($_POST['attendance'] as $studentId => $status) {
            // Default to 'absent' if not checked
            $attendanceStatus = isset($status) ? 'present' : 'absent';
            
            // Check if attendance already exists for this student on this date
            $stmt = $conn->prepare("SELECT id FROM attendance 
                                  WHERE student_id = ? AND attendance_date = ?");
            $stmt->execute([$studentId, $date]);

            if ($stmt->rowCount() > 0) {
                // Update existing record
                $update = $conn->prepare("UPDATE attendance SET status = ? 
                                        WHERE student_id = ? AND attendance_date = ?");
                $update->execute([$attendanceStatus, $studentId, $date]);
            } else {
                // Insert new record
                $insert = $conn->prepare("INSERT INTO attendance 
                                         (student_id, attendance_date, status, marked_by) 
                                         VALUES (?, ?, ?, ?)");
                $insert->execute([$studentId, $date, $attendanceStatus, $_SESSION['user_id']]);
            }
        }

        $_SESSION['success_message'] = "Attendance marked successfully!";
        header("Location: attendance.php?date=$date&branch_id=$branchId&course_id=$courseId");
        exit();
    }
}

// Get current date for default
$currentDate = date('Y-m-d');

// Get branches for filter
$branches = $conn->query("SELECT * FROM branches")->fetchAll(PDO::FETCH_ASSOC);

// Get courses for filter
$courses = $conn->query("SELECT * FROM courses")->fetchAll(PDO::FETCH_ASSOC);

// Get attendance records based on filters
$filterDate = isset($_GET['date']) ? $_GET['date'] : $currentDate;
$filterBranch = isset($_GET['branch_id']) ? $_GET['branch_id'] : null;
$filterCourse = isset($_GET['course_id']) ? $_GET['course_id'] : null;

// Build query for attendance records
$attendanceQuery = "SELECT a.*, s.first_name, s.last_name, 
                   c.course_name, b.branch_name, u.full_name as marked_by_name
                   FROM attendance a
                   JOIN students s ON a.student_id = s.student_id
                   JOIN courses c ON s.course_id = c.course_id
                   JOIN branches b ON s.branch_id = b.branch_id
                   JOIN users u ON a.marked_by = u.user_id
                   WHERE a.attendance_date = ?";
$params = [$filterDate];

if ($filterBranch) {
    $attendanceQuery .= " AND s.branch_id = ?";
    $params[] = $filterBranch;
}

if ($filterCourse) {
    $attendanceQuery .= " AND s.course_id = ?";
    $params[] = $filterCourse;
}

$attendanceQuery .= " ORDER BY s.first_name, s.last_name";

$attendanceStmt = $conn->prepare($attendanceQuery);
$attendanceStmt->execute($params);
$attendanceRecords = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

// Get students for marking attendance
$studentsQuery = "SELECT s.student_id, s.first_name, s.last_name, c.course_name, b.branch_name 
                 FROM students s
                 JOIN courses c ON s.course_id = c.course_id
                 JOIN branches b ON s.branch_id = b.branch_id
                 WHERE s.status = 'active'";
$studentsParams = [];

if ($filterBranch) {
    $studentsQuery .= " AND s.branch_id = ?";
    $studentsParams[] = $filterBranch;
}

if ($filterCourse) {
    $studentsQuery .= " AND s.course_id = ?";
    $studentsParams[] = $filterCourse;
}

$studentsQuery .= " ORDER BY s.first_name, s.last_name";

$studentsStmt = $conn->prepare($studentsQuery);
$studentsStmt->execute($studentsParams);
$students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

// Create a map of student attendance for the selected date
$attendanceMap = [];
foreach ($attendanceRecords as $record) {
    $attendanceMap[$record['student_id']] = $record['status'];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Attendance | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php include '../include/head.php'; ?>
    <style>
        /* Improved navbar styles */
         .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        @media (max-width: 991.98px) {
            .navbar-mobile {
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                position: fixed;
                top: 0;
                bottom: 0;
                z-index: 1040;
                width: 280px;
            }
            .sidebar.show {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
            .sidebar-toggler {
                background: none;
                border: none;
                font-size: 1.25rem;
                padding: 0.5rem;
            }
        }
        
        .sidebar-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0,0,0,0.5);
            z-index: 1039;
            display: none;
        }

        /* Attendance specific styles */
        .attendance-card {
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .attendance-card .card-header {
            background-color: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
            border-radius: 10px 10px 0 0 !important;
        }
        
        .attendance-present {
            background-color: #d4edda;
        }
        
        .attendance-absent {
            background-color: #f8d7da;
        }
        
        .badge-present {
            background-color: #28a745;
            color: white;
        }
        
        .badge-absent {
            background-color: #dc3545;
            color: white;
        }
        
        .table-responsive {
            max-height: 500px;
            overflow-y: auto;
        }
        
        .table th {
            position: sticky;
            top: 0;
            background-color: white;
            z-index: 10;
        }
        
        .filter-section {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .student-name {
            font-weight: 500;
        }
        
        .attendance-checkbox {
            transform: scale(1.5);
            cursor: pointer;
        }
        
        .attendance-label {
            margin-left: 10px;
            cursor: pointer;
        }
        
        .form-check-input:checked {
            background-color: #28a745;
            border-color: #28a745;
        }
        
        /* Responsive adjustments */
        @media (max-width: 767.98px) {
            .col-md-6 {
                width: 100%;
            }
            
            .attendance-checkbox {
                transform: scale(1.2);
            }
            
            .table-responsive {
                max-height: 300px;
            }
        }
    </style>
</head>

<body>
  
    <?php include '../include/sidebar.php'; ?>

    <!-- Mobile Navigation -->
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Student Attendance </span>
         <div class="d-flex align-items-center">
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar me-2"><?php echo strtoupper(substr($fullName, 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($fullName); ?> (<?php echo ucfirst($userType); ?>)</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                    <li><a class="dropdown-item" href="./Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="./Login/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="main-content" id="mainContent">
        <div class="container-fluid py-4">
            <div class="row mb-4">
                <div class="col-md-12">
                    <h2 class="mb-0">Student Attendance</h2>
                </div>
            </div>

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['success_message'];
                    unset($_SESSION['success_message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-12">
                    <div class="filter-section mb-4">
                        <form method="get" action="attendance.php">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="date" name="date"
                                        value="<?php echo htmlspecialchars($filterDate); ?>" onchange="this.form.submit()">
                                </div>
                                <div class="col-md-3">
                                    <label for="branch_id" class="form-label">Branch</label>
                                    <select class="form-select" id="branch_id" name="branch_id" onchange="this.form.submit()">
                                        <option value="">All Branches</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['branch_id']; ?>"
                                                <?php echo $filterBranch == $branch['branch_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($branch['branch_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="course_id" class="form-label">Course</label>
                                    <select class="form-select" id="course_id" name="course_id">
                                        <option value="">All Courses</option>
                                        <?php 
                                       echo $brid = $_GET['branch_id'];
                                        if($brid != 0 || $brid != null){
                                           echo $newcourses = $conn->query("SELECT * FROM courses where branch_id='$brid'")->fetchAll(PDO::FETCH_ASSOC);
                                        }else{
                                            echo $newcourses = $conn->query("SELECT * FROM courses")->fetchAll(PDO::FETCH_ASSOC);
                                        }
                                        foreach ($newcourses as $course): ?>
                                            <option value="<?php echo $course['course_id']; ?>"
                                                <?php echo $filterCourse == $course['course_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                                    <a href="attendance.php" class="btn btn-outline-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Mark Attendance Section -->
                <div class="col-md-6">
                    <div class="card attendance-card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Mark Attendance</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" action="attendance.php">
                                <div class="mb-3">
                                    <label for="attendance_date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="attendance_date"
                                        name="attendance_date" value="<?php echo $filterDate; ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="branch_id" class="form-label">Branch</label>
                                    <select class="form-select" id="branch_id" name="branch_id" required>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['branch_id']; ?>"
                                                <?php echo $filterBranch == $branch['branch_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($branch['branch_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="course_id" class="form-label">Course</label>
                                    <select class="form-select" id="course_id" name="course_id" required>
                                        <option value="">Select Course</option>
                                        <?php foreach ($courses as $course): ?>
                                            <option value="<?php echo $course['course_id']; ?>"
                                                <?php echo $filterCourse == $course['course_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Student</th>
                                                <th class="text-center">Present</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($students as $student): 
                                                $isPresent = isset($attendanceMap[$student['student_id']]) && 
                                                             $attendanceMap[$student['student_id']] === 'present';
                                            ?>
                                                <tr>
                                                    <td>
                                                        <span class="student-name">
                                                            <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                                                        </span>
                                                        <br>
                                                        <small class="text-muted">
                                                            <?php echo htmlspecialchars($student['course_name']); ?> | 
                                                            <?php echo htmlspecialchars($student['branch_name']); ?>
                                                        </small>
                                                    </td>
                                                    <td class="text-center align-middle">
                                                        <div class="form-check form-switch d-flex justify-content-center">
                                                            <input class="form-check-input attendance-checkbox" 
                                                                   type="checkbox" 
                                                                   name="attendance[<?php echo $student['student_id']; ?>]"
                                                                   <?php echo $isPresent ? 'checked' : ''; ?>>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <?php if (count($students) === 0): ?>
                                                <tr>
                                                    <td colspan="2" class="text-center py-4">No students found matching the criteria</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <?php if (count($students) > 0): ?>
                                    <div class="d-grid">
                                        <button type="submit" name="mark_attendance" class="btn btn-primary">
                                            <i class="fas fa-save me-2"></i>Save Attendance
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Attendance Records Section -->
                <div class="col-md-6">
                    <div class="card attendance-card">
                        <div class="card-header">
                            <h5 class="mb-0">Attendance Records</h5>
                            <small class="text-muted">Showing records for <?php echo date('F j, Y', strtotime($filterDate)); ?></small>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Course</th>
                                            <th>Branch</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($attendanceRecords as $record): ?>
                                            <tr class="attendance-<?php echo $record['status']; ?>">
                                                <td>
                                                    <span class="student-name">
                                                        <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($record['course_name']); ?></td>
                                                <td><?php echo htmlspecialchars($record['branch_name']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $record['status']; ?>">
                                                        <?php echo ucfirst($record['status']); ?>
                                                    </span>
                                                    <small class="text-muted d-block">
                                                        by <?php echo htmlspecialchars($record['marked_by_name']); ?>
                                                    </small>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>

                                        <?php if (count($attendanceRecords) === 0): ?>
                                            <tr>
                                                <td colspan="4" class="text-center py-4">No attendance records found for selected date</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php require("../include/footer.php"); ?>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Sidebar toggle functionality
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggler = document.getElementById('sidebarToggler');
            const sidebar = document.querySelector('.sidebar');
            const sidebarBackdrop = document.getElementById('sidebarBackdrop');
            
            if (sidebarToggler) {
                sidebarToggler.addEventListener('click', function() {
                    sidebar.classList.toggle('show');
                    sidebarBackdrop.style.display = sidebar.classList.contains('show') ? 'block' : 'none';
                });
            }
            
            if (sidebarBackdrop) {
                sidebarBackdrop.addEventListener('click', function() {
                    sidebar.classList.remove('show');
                    this.style.display = 'none';
                });
            }

            // Automatically update branch and course in the form when filtered
            const urlParams = new URLSearchParams(window.location.search);
            const branchId = urlParams.get('branch_id');
            const courseId = urlParams.get('course_id');
            
            if (branchId) {
                document.querySelector('form[method="post"] select[name="branch_id"]').value = branchId;
            }
            
            if (courseId) {
                document.querySelector('form[method="post"] select[name="course_id"]').value = courseId;
            }
        });

        // Course filtering based on branch selection
        $(document).ready(function(){
            $("#branch_id").on("change", function(){
                var branch_id = $(this).val();
                // You can add AJAX call here if you want to dynamically load courses
            });
        });
    </script>
</body>
</html>