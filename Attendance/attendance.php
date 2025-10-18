<?php

require_once '../include/config.php';

// Enhanced session and permission check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../Login/login.php");
    exit();
}

$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

// Initialize messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Get current date for default filter
$currentDate = date('Y-m-d');

// Determine active tab from URL or default to 'student'
$activeTab = $_GET['tab'] ?? 'student';

// Get filter parameters
$filterDate = $_GET['date'] ?? $currentDate;
$filterBranch = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : null;
$filterCourse = isset($_GET['course_id']) ? (int)$_GET['course_id'] : null;

// --- Handle Form Submissions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Student Attendance Submission ---
    if (isset($_POST['mark_student_attendance'])) {
        try {
            $date = $_POST['attendance_date'];
            $branchId = isset($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;
            $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : null;

            foreach ($_POST['attendance'] as $studentId => $status) {
                $studentId = (int)$studentId;
                $attendanceStatus = isset($status) && $status === 'on' ? 'present' : 'absent';

                // Check if attendance already exists
                $stmt = $conn->prepare("SELECT id FROM attendance WHERE student_id = ? AND attendance_date = ?");
                $stmt->execute([$studentId, $date]);

                if ($stmt->rowCount() > 0) {
                    $update = $conn->prepare("UPDATE attendance SET status = ?, marked_by = ?, updated_at = NOW() WHERE student_id = ? AND attendance_date = ?");
                    $update->execute([$attendanceStatus, $_SESSION['user_id'], $studentId, $date]);
                } else {
                    $insert = $conn->prepare("INSERT INTO attendance (student_id, attendance_date, status, marked_by, created_at) VALUES (?, ?, ?, ?, NOW())");
                    $insert->execute([$studentId, $date, $attendanceStatus, $_SESSION['user_id']]);
                }
            }
            $_SESSION['success_message'] = "Student attendance marked successfully!";
            header("Location: attendance.php?tab=student&date=$date" . ($branchId ? "&branch_id=$branchId" : "") . ($courseId ? "&course_id=$courseId" : ""));
            exit();
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error saving student attendance: " . $e->getMessage();
            header("Location: attendance.php?tab=student");
            exit();
        }
    }

    // --- Lecture Attendance Submission ---
    if (isset($_POST['save_lecture_attendance'])) {
        try {
            $lectureId = (int)$_POST['lecture_id'];
            $lectureDate = $_POST['lecture_date'];

            foreach ($_POST['lecture_attendance'] as $studentId => $status) {
                $studentId = (int)$studentId;
                $attendanceStatus = isset($status) && $status === 'on' ? 'present' : 'absent';

                // Check if attendance already exists
                $stmt = $conn->prepare("SELECT id FROM lecture_attendance WHERE lecture_id = ? AND student_id = ? AND DATE(marked_at) = ?");
                $stmt->execute([$lectureId, $studentId, $lectureDate]);

                if ($stmt->rowCount() > 0) {
                    $update = $conn->prepare("UPDATE lecture_attendance SET status = ?, marked_by = ?, marked_at = NOW() WHERE lecture_id = ? AND student_id = ? AND DATE(marked_at) = ?");
                    $update->execute([$attendanceStatus, $_SESSION['user_id'], $lectureId, $studentId, $lectureDate]);
                } else {
                    $insert = $conn->prepare("INSERT INTO lecture_attendance (lecture_id, student_id, status, marked_by, marked_at) VALUES (?, ?, ?, ?, NOW())");
                    $insert->execute([$lectureId, $studentId, $attendanceStatus, $_SESSION['user_id']]);
                }
            }
            $_SESSION['success_message'] = "Lecture attendance marked successfully!";
            header("Location: attendance.php?tab=lecture&date=$lectureDate");
            exit();
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error saving lecture attendance: " . $e->getMessage();
            header("Location: attendance.php?tab=lecture");
            exit();
        }
    }

    // --- Staff Attendance Submission ---
    if (isset($_POST['save_staff_attendance'])) {
        try {
            $staffAttendanceDate = $_POST['staff_attendance_date'];

            foreach ($_POST['staff_attendance'] as $staffId => $status) {
                $staffId = (int)$staffId;
                $attendanceStatus = $status; // Value comes directly from select dropdown

                $stmt = $conn->prepare("SELECT id FROM staff_attendance WHERE staff_id = ? AND attendance_date = ?");
                $stmt->execute([$staffId, $staffAttendanceDate]);

                if ($stmt->rowCount() > 0) {
                    $update = $conn->prepare("UPDATE staff_attendance SET status = ?, marked_by = ?, marked_at = NOW() WHERE staff_id = ? AND attendance_date = ?");
                    $update->execute([$attendanceStatus, $_SESSION['user_id'], $staffId, $staffAttendanceDate]);
                } else {
                    $insert = $conn->prepare("INSERT INTO staff_attendance (staff_id, attendance_date, status, marked_by, marked_at) VALUES (?, ?, ?, ?, NOW())");
                    $insert->execute([$staffId, $staffAttendanceDate, $attendanceStatus, $_SESSION['user_id']]);
                }
            }
            $_SESSION['success_message'] = "Staff attendance marked successfully!";
            header("Location: attendance.php?tab=staff&date=$staffAttendanceDate");
            exit();
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error saving staff attendance: " . $e->getMessage();
            header("Location: attendance.php?tab=staff");
            exit();
        }
    }
}

// --- Data Fetching for Student Attendance ---
try {
    $branches = $conn->query("SELECT * FROM branches WHERE status = 'active' ORDER BY branch_name")->fetchAll(PDO::FETCH_ASSOC);
    $courses = $conn->query("SELECT * FROM courses WHERE status = 'active' ORDER BY course_name")->fetchAll(PDO::FETCH_ASSOC);

    // Student attendance records
    $studentAttendanceQuery = "SELECT a.*, s.first_name, s.last_name, c.course_name, b.branch_name, u.full_name as marked_by_name
                               FROM attendance a
                               JOIN students s ON a.student_id = s.student_id
                               JOIN courses c ON s.course_id = c.course_id
                               JOIN branches b ON s.branch_id = b.branch_id
                               JOIN users u ON a.marked_by = u.user_id
                               WHERE a.attendance_date = ?";
    $studentParams = [$filterDate];

    if ($filterBranch) {
        $studentAttendanceQuery .= " AND s.branch_id = ?";
        $studentParams[] = $filterBranch;
    }
    if ($filterCourse) {
        $studentAttendanceQuery .= " AND s.course_id = ?";
        $studentParams[] = $filterCourse;
    }
    $studentAttendanceQuery .= " ORDER BY s.first_name, s.last_name";

    $studentAttendanceStmt = $conn->prepare($studentAttendanceQuery);
    $studentAttendanceStmt->execute($studentParams);
    $studentAttendanceRecords = $studentAttendanceStmt->fetchAll(PDO::FETCH_ASSOC);

    // Active students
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

    $studentAttendanceMap = [];
    foreach ($studentAttendanceRecords as $record) {
        $studentAttendanceMap[$record['student_id']] = $record['status'];
    }

} catch (PDOException $e) {
    $error_message .= "Database error fetching student data: " . $e->getMessage();
}

// --- Data Fetching for Lecture Attendance ---
$lectures = [];
$studentsForLecture = [];
$lectureAttendanceMap = [];
$lectureAttendanceRecords = [];
$selectedLectureId = isset($_POST['lecture_id']) ? (int)$_POST['lecture_id'] : (isset($_GET['lecture_id']) ? (int)$_GET['lecture_id'] : null);

try {
    // Fetch all lectures for the dropdown
    $lecturesStmt = $conn->prepare("
        SELECT l.lecture_id, l.lecture_name, c.course_name, u.full_name as staff_name
        FROM lectures l
        JOIN courses c ON l.course_id = c.course_id
        JOIN users u ON l.staff_id = u.user_id
        WHERE l.lecture_date = ? AND l.status = 'active'
        ORDER BY l.lecture_name
    ");
    $lecturesStmt->execute([$filterDate]);
    $lectures = $lecturesStmt->fetchAll(PDO::FETCH_ASSOC);

    // If a lecture is selected to load students
    if ($selectedLectureId) {
        $studentsForLectureStmt = $conn->prepare("
            SELECT s.student_id, s.first_name, s.last_name
            FROM students s
            JOIN lectures l ON s.course_id = l.course_id
            WHERE l.lecture_id = ? AND s.status = 'active'
            ORDER BY s.first_name, s.last_name
        ");
        $studentsForLectureStmt->execute([$selectedLectureId]);
        $studentsForLecture = $studentsForLectureStmt->fetchAll(PDO::FETCH_ASSOC);

        $existingLectureAttendanceStmt = $conn->prepare("
            SELECT student_id, status FROM lecture_attendance
            WHERE lecture_id = ? AND DATE(marked_at) = ?
        ");
        $existingLectureAttendanceStmt->execute([$selectedLectureId, $filterDate]);
        foreach ($existingLectureAttendanceStmt->fetchAll(PDO::FETCH_ASSOC) as $rec) {
            $lectureAttendanceMap[$rec['student_id']] = $rec['status'];
        }
    }

    // Fetch all lecture attendance records for the selected date
    $lectureRecordsStmt = $conn->prepare("
        SELECT la.*, l.lecture_name, s.first_name, s.last_name, u.full_name as marked_by_name
        FROM lecture_attendance la
        JOIN lectures l ON la.lecture_id = l.lecture_id
        JOIN students s ON la.student_id = s.student_id
        JOIN users u ON la.marked_by = u.user_id
        WHERE DATE(la.marked_at) = ?
        ORDER BY l.lecture_name, s.first_name
    ");
    $lectureRecordsStmt->execute([$filterDate]);
    $lectureAttendanceRecords = $lectureRecordsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error_message .= "Database error fetching lecture data: " . $e->getMessage();
}

// --- Data Fetching for Staff Attendance ---
$staffMembers = [];
$staffAttendanceMap = [];
$staffAttendanceRecords = [];

try {
    // Fetch all staff members (users with user_type 'staff' or 'admin')
    $staffStmt = $conn->query("SELECT user_id, full_name, user_type FROM users WHERE user_type IN ('staff', 'admin') AND status = 'active' ORDER BY full_name");
    $staffMembers = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch existing staff attendance for the selected date
    $existingStaffAttendanceStmt = $conn->prepare("
        SELECT staff_id, status FROM staff_attendance
        WHERE attendance_date = ?
    ");
    $existingStaffAttendanceStmt->execute([$filterDate]);
    foreach ($existingStaffAttendanceStmt->fetchAll(PDO::FETCH_ASSOC) as $rec) {
        $staffAttendanceMap[$rec['staff_id']] = $rec['status'];
    }

    // Fetch all staff attendance records for the selected date
    $staffRecordsStmt = $conn->prepare("
        SELECT sa.*, u.full_name as staff_name, mu.full_name as marked_by_name
        FROM staff_attendance sa
        JOIN users u ON sa.staff_id = u.user_id
        JOIN users mu ON sa.marked_by = mu.user_id
        WHERE sa.attendance_date = ?
        ORDER BY u.full_name
    ");
    $staffRecordsStmt->execute([$filterDate]);
    $staffAttendanceRecords = $staffRecordsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error_message .= "Database error fetching staff data: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php include '../include/head.php'; ?>
    <style>
        .badge-present {
            background-color: #198754;
            color: white;
        }
        .badge-absent {
            background-color: #dc3545;
            color: white;
        }
        .badge-leave {
            background-color: #fd7e14;
            color: white;
        }
        .attendance-checkbox {
            transform: scale(1.5);
        }
        .student-name {
            font-weight: 500;
        }
        .navbar-mobile {
            background-color: #f8f9fa;
            padding: 10px 15px;
            border-bottom: 1px solid #dee2e6;
        }
        .user-avatar {
            width: 32px;
            height: 32px;
            background-color: #0d6efd;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <?php include '../include/sidebar.php'; ?>

    <!-- Mobile Navigation -->
    <nav class="navbar navbar-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Attendance Management</span>
        <div class="d-flex align-items-center">
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar me-2"><?php echo strtoupper(substr($fullName, 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($fullName); ?> (<?php echo ucfirst($userType); ?>)</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                    <li><a class="dropdown-item" href="./Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="./logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="main-content" id="mainContent">
        <div class="container-fluid py-4">
            <h2 class="mb-4">Attendance Management</h2>

            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <ul class="nav nav-tabs mb-4" id="attendanceTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $activeTab == 'student' ? 'active' : '' ?>" id="student-tab" data-bs-toggle="tab" data-bs-target="#studentAttendance" type="button" role="tab" aria-controls="studentAttendance" aria-selected="<?= $activeTab == 'student' ? 'true' : 'false' ?>">Student Attendance</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $activeTab == 'lecture' ? 'active' : '' ?>" id="lecture-tab" data-bs-toggle="tab" data-bs-target="#lectureAttendance" type="button" role="tab" aria-controls="lectureAttendance" aria-selected="<?= $activeTab == 'lecture' ? 'true' : 'false' ?>">Lecture Attendance</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $activeTab == 'staff' ? 'active' : '' ?>" id="staff-tab" data-bs-toggle="tab" data-bs-target="#staffAttendance" type="button" role="tab" aria-controls="staffAttendance" aria-selected="<?= $activeTab == 'staff' ? 'true' : 'false' ?>">Staff Attendance</button>
                </li>
            </ul>

            <div class="tab-content" id="attendanceTabContent">
                <!-- Student Attendance Tab Content -->
                <div class="tab-pane fade <?= $activeTab == 'student' ? 'show active' : '' ?>" id="studentAttendance" role="tabpanel" aria-labelledby="student-tab">
                    <div class="filter-section mb-4">
                        <form method="get" action="attendance.php">
                            <input type="hidden" name="tab" value="student">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($filterDate); ?>" onchange="this.form.submit()">
                                </div>
                                <div class="col-md-3">
                                    <label for="branch_id" class="form-label">Branch</label>
                                    <select class="form-select" id="branch_id" name="branch_id" onchange="this.form.submit()">
                                        <option value="">All Branches</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['branch_id']; ?>" <?php echo $filterBranch == $branch['branch_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($branch['branch_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="course_id" class="form-label">Course</label>
                                    <select class="form-select" id="course_id" name="course_id" onchange="this.form.submit()">
                                        <option value="">All Courses</option>
                                        <?php foreach ($courses as $course): ?>
                                            <option value="<?php echo $course['course_id']; ?>" <?php echo $filterCourse == $course['course_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                                    <a href="attendance.php?tab=student" class="btn btn-outline-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Mark Student Attendance</h5>
                                </div>
                                <div class="card-body">
                                    <form method="post" action="attendance.php">
                                        <input type="hidden" name="mark_student_attendance" value="1">
                                        <input type="hidden" name="attendance_date" value="<?php echo $filterDate; ?>">
                                        <input type="hidden" name="branch_id" value="<?php echo $filterBranch; ?>">
                                        <input type="hidden" name="course_id" value="<?php echo $filterCourse; ?>">

                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Student</th>
                                                        <th class="text-center">Present</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (count($students) > 0): ?>
                                                        <?php foreach ($students as $student): ?>
                                                            <tr>
                                                                <td>
                                                                    <span class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
                                                                    <br><small class="text-muted"><?php echo htmlspecialchars($student['course_name']); ?> | <?php echo htmlspecialchars($student['branch_name']); ?></small>
                                                                </td>
                                                                <td class="text-center align-middle">
                                                                    <div class="form-check form-switch d-flex justify-content-center">
                                                                        <input class="form-check-input attendance-checkbox" type="checkbox" name="attendance[<?php echo $student['student_id']; ?>]" <?php echo isset($studentAttendanceMap[$student['student_id']]) && $studentAttendanceMap[$student['student_id']] === 'present' ? 'checked' : ''; ?>>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr><td colspan="2" class="text-center py-4">No students found matching the criteria</td></tr>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <?php if (count($students) > 0): ?>
                                            <div class="d-grid mt-3">
                                                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Student Attendance</button>
                                            </div>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Student Attendance Records</h5>
                                    <small class="text-muted">For <?php echo date('F j, Y', strtotime($filterDate)); ?></small>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Student</th>
                                                    <th>Course</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (count($studentAttendanceRecords) > 0): ?>
                                                    <?php foreach ($studentAttendanceRecords as $record): ?>
                                                        <tr>
                                                            <td><span class="student-name"><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></span></td>
                                                            <td><?php echo htmlspecialchars($record['course_name']); ?></td>
                                                            <td>
                                                                <span class="badge badge-<?php echo $record['status']; ?>"><?php echo ucfirst($record['status']); ?></span>
                                                                <small class="text-muted d-block">by <?php echo htmlspecialchars($record['marked_by_name']); ?></small>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr><td colspan="3" class="text-center py-4">No student attendance records found for selected date</td></tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lecture Attendance Tab Content -->
                <div class="tab-pane fade <?= $activeTab == 'lecture' ? 'show active' : '' ?>" id="lectureAttendance" role="tabpanel" aria-labelledby="lecture-tab">
                    <div class="filter-section mb-4">
                        <form method="get" action="attendance.php">
                            <input type="hidden" name="tab" value="lecture">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="lecture_filter_date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="lecture_filter_date" name="date" value="<?php echo htmlspecialchars($filterDate); ?>" onchange="this.form.submit()">
                                </div>
                                <div class="col-md-8 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                                    <a href="attendance.php?tab=lecture" class="btn btn-outline-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Mark Lecture Attendance</h5>
                                </div>
                                <div class="card-body">
                                    <form method="post" action="attendance.php">
                                        <input type="hidden" name="lecture_date" value="<?php echo $filterDate; ?>">
                                        <input type="hidden" name="tab" value="lecture">

                                        <div class="mb-3">
                                            <label for="lecture_id_select" class="form-label">Select Lecture</label>
                                            <select class="form-select" id="lecture_id_select" name="lecture_id" required>
                                                <option value="">Select a Lecture</option>
                                                <?php foreach ($lectures as $lecture): ?>
                                                    <option value="<?php echo $lecture['lecture_id']; ?>" <?= $selectedLectureId == $lecture['lecture_id'] ? 'selected' : '' ?>>
                                                        <?php echo htmlspecialchars($lecture['lecture_name'] . ' - ' . $lecture['course_name'] . ' (' . $lecture['staff_name'] . ')'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <small class="form-text text-muted">Lectures for <?php echo date('F j, Y', strtotime($filterDate)); ?></small>
                                        </div>

                                        <?php if ($selectedLectureId && count($studentsForLecture) > 0): ?>
                                            <div class="table-responsive">
                                                <table class="table table-hover">
                                                    <thead>
                                                        <tr>
                                                            <th>Student</th>
                                                            <th class="text-center">Present</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($studentsForLecture as $student): ?>
                                                            <tr>
                                                                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                                                <td class="text-center align-middle">
                                                                    <div class="form-check form-switch d-flex justify-content-center">
                                                                        <input class="form-check-input attendance-checkbox" type="checkbox" name="lecture_attendance[<?php echo $student['student_id']; ?>]" <?php echo isset($lectureAttendanceMap[$student['student_id']]) && $lectureAttendanceMap[$student['student_id']] === 'present' ? 'checked' : ''; ?>>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="d-grid mt-3">
                                                <button type="submit" name="save_lecture_attendance" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Lecture Attendance</button>
                                            </div>
                                        <?php elseif ($selectedLectureId): ?>
                                            <p class="text-center py-4">No students found for this lecture.</p>
                                        <?php else: ?>
                                            <p class="text-center py-4">Select a lecture to mark attendance.</p>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Lecture Attendance Records</h5>
                                    <small class="text-muted">For <?php echo date('F j, Y', strtotime($filterDate)); ?></small>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Lecture</th>
                                                    <th>Student</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (count($lectureAttendanceRecords) > 0): ?>
                                                    <?php foreach ($lectureAttendanceRecords as $record): ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($record['lecture_name']); ?></td>
                                                            <td><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></td>
                                                            <td>
                                                                <span class="badge badge-<?php echo $record['status']; ?>"><?php echo ucfirst($record['status']); ?></span>
                                                                <small class="text-muted d-block">by <?php echo htmlspecialchars($record['marked_by_name']); ?></small>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr><td colspan="3" class="text-center py-4">No lecture attendance records found for selected date</td></tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Staff Attendance Tab Content -->
                <div class="tab-pane fade <?= $activeTab == 'staff' ? 'show active' : '' ?>" id="staffAttendance" role="tabpanel" aria-labelledby="staff-tab">
                    <div class="filter-section mb-4">
                        <form method="get" action="attendance.php">
                            <input type="hidden" name="tab" value="staff">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="staff_filter_date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="staff_filter_date" name="date" value="<?php echo htmlspecialchars($filterDate); ?>" onchange="this.form.submit()">
                                </div>
                                <div class="col-md-8 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                                    <a href="attendance.php?tab=staff" class="btn btn-outline-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Mark Staff Attendance</h5>
                                </div>
                                <div class="card-body">
                                    <form method="post" action="attendance.php">
                                        <input type="hidden" name="save_staff_attendance" value="1">
                                        <input type="hidden" name="staff_attendance_date" value="<?php echo $filterDate; ?>">
                                        <input type="hidden" name="tab" value="staff">

                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Staff Member</th>
                                                        <th class="text-center">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (count($staffMembers) > 0): ?>
                                                        <?php foreach ($staffMembers as $staff): ?>
                                                            <tr>
                                                                <td><?php echo htmlspecialchars($staff['full_name']); ?> (<?php echo ucfirst($staff['user_type']); ?>)</td>
                                                                <td class="text-center align-middle">
                                                                    <select class="form-select" name="staff_attendance[<?php echo $staff['user_id']; ?>]">
                                                                        <option value="present" <?php echo isset($staffAttendanceMap[$staff['user_id']]) && $staffAttendanceMap[$staff['user_id']] === 'present' ? 'selected' : ''; ?>>Present</option>
                                                                        <option value="absent" <?php echo isset($staffAttendanceMap[$staff['user_id']]) && $staffAttendanceMap[$staff['user_id']] === 'absent' ? 'selected' : ''; ?>>Absent</option>
                                                                        <option value="leave" <?php echo isset($staffAttendanceMap[$staff['user_id']]) && $staffAttendanceMap[$staff['user_id']] === 'leave' ? 'selected' : ''; ?>>Leave</option>
                                                                    </select>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr><td colspan="2" class="text-center py-4">No staff members found.</td></tr>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <?php if (count($staffMembers) > 0): ?>
                                            <div class="d-grid mt-3">
                                                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Staff Attendance</button>
                                            </div>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Staff Attendance Records</h5>
                                    <small class="text-muted">For <?php echo date('F j, Y', strtotime($filterDate)); ?></small>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Staff Member</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (count($staffAttendanceRecords) > 0): ?>
                                                    <?php foreach ($staffAttendanceRecords as $record): ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($record['staff_name']); ?></td>
                                                            <td>
                                                                <span class="badge badge-<?php echo $record['status']; ?>"><?php echo ucfirst($record['status']); ?></span>
                                                                <small class="text-muted d-block">by <?php echo htmlspecialchars($record['marked_by_name']); ?></small>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr><td colspan="2" class="text-center py-4">No staff attendance records found for selected date</td></tr>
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
        </div>
    </div>
    <?php require("../include/footer.php"); ?>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Sidebar toggle functionality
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

            // Activate tab based on URL parameter
            const urlParams = new URLSearchParams(window.location.search);
            const activeTabId = urlParams.get('tab') || 'student'; // Default to 'student'

            const tabButton = document.getElementById(activeTabId + '-tab');
            if (tabButton) {
                const bsTab = new bootstrap.Tab(tabButton);
                bsTab.show();
            }

            // Update URL parameter when tab is switched
            document.querySelectorAll('#attendanceTabs button').forEach(button => {
                button.addEventListener('shown.bs.tab', function(event) {
                    const newTabId = event.target.id.replace('-tab', '');
                    const currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('tab', newTabId);
                    window.history.pushState({
                        path: currentUrl.href
                    }, '', currentUrl.href);
                });
            });

            // Handle lecture selection - submit form when lecture is selected
            const lectureSelect = document.getElementById('lecture_id_select');
            if (lectureSelect) {
                lectureSelect.addEventListener('change', function() {
                    this.closest('form').submit();
                });
            }
        });
    </script>
</body>

</html>