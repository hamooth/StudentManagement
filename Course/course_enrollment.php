<?php
require_once '../include/config.php';

// --- Form Submission Handling ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'unenroll':
                $studentId = $_POST['student_id'];
                $stmt = $conn->prepare("UPDATE students SET course_id = NULL, branch_id = NULL, enrollment_date = NULL, updated_at = NOW() WHERE student_id = ?");
                $stmt->execute([$studentId]);
                $_SESSION['success'] = "Student unenrolled successfully!";
                break;

            case 'edit':
                $studentId = $_POST['student_id'];
                $stmt = $conn->prepare("UPDATE students SET course_id = ?, branch_id = ?, enrollment_date = ?, updated_at = NOW() WHERE student_id = ?");
                $stmt->execute([$_POST['course_id'], $_POST['branch_id'], $_POST['enrollment_date'], $studentId]);
                $_SESSION['success'] = "Enrollment updated successfully!";
                break;

            case 'enroll':
                $studentId = $_POST['student_id'];
                $checkStmt = $conn->prepare("SELECT course_id FROM students WHERE student_id = ?");
                $checkStmt->execute([$studentId]);
                $student = $checkStmt->fetch(PDO::FETCH_ASSOC);

                if ($student && $student['course_id'] !== NULL) {
                    $_SESSION['error'] = "Student is already enrolled. Please edit their enrollment instead.";
                } else {
                    $stmt = $conn->prepare("UPDATE students SET course_id = ?, branch_id = ?, enrollment_date = ?, status = 'active', updated_at = NOW() WHERE student_id = ?");
                    $stmt->execute([$_POST['course_id'], $_POST['branch_id'], $_POST['enrollment_date'], $studentId]);
                    $_SESSION['success'] = "Student enrolled successfully!";
                }
                break;
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
    }
    header("Location: course_enrollment.php");
    exit();
}

// --- Data Fetching & Stats ---
$currentDate = date('Y-m-d');

// Get Key Statistics
$stats = $conn->query("
    SELECT 
        (SELECT COUNT(*) FROM students WHERE course_id IS NOT NULL AND status = 'active') as enrolled_count,
        (SELECT COUNT(*) FROM students WHERE course_id IS NULL AND status = 'active') as unenrolled_count,
        (SELECT COUNT(*) FROM courses WHERE status = 'active') as active_courses
")->fetch(PDO::FETCH_ASSOC);

$unenrolledStudents = $conn->query("SELECT student_id, first_name, last_name FROM students WHERE course_id IS NULL AND status = 'active' ORDER BY first_name, last_name")->fetchAll(PDO::FETCH_ASSOC);
$enrolledStudents = $conn->query("SELECT s.student_id, s.first_name, s.last_name, s.course_id, s.branch_id, c.course_name, c.course_code, b.branch_name, DATE_FORMAT(s.enrollment_date, '%Y-%m-%d') as enrollment_date FROM students s JOIN courses c ON s.course_id = c.course_id JOIN branches b ON s.branch_id = b.branch_id WHERE s.course_id IS NOT NULL AND s.status = 'active' ORDER BY s.first_name, s.last_name")->fetchAll(PDO::FETCH_ASSOC);
$courses = $conn->query("SELECT * FROM courses WHERE status = 'active' ORDER BY course_name")->fetchAll(PDO::FETCH_ASSOC);
$branches = $conn->query("SELECT * FROM branches WHERE status = 'active' ORDER BY branch_name")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Course Enrollment";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | EduSys</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    
    <?php include '../include/head.php'; ?>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

    <style>
        .stat-card { text-align: center; }
        .stat-card .icon { font-size: 2rem; }
        .stat-card .stat-number { font-size: 2.5rem; font-weight: 600; }
        .select2-container--bootstrap-5 .select2-selection { padding: 0.5rem 1rem; height: auto; }
        #enrollmentTable_filter { display: none; } /* Hide default datatables search */
         .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
<div  class="d-flex flex-column flex-lg-row h-100">
    <?php include '../include/sidebar.php'; ?>

    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
                <button class="sidebar-toggler" id="sidebarToggler">
                    <i class="fas fa-bars"></i>
                </button>
                <span class="navbar-brand mb-0 h1">Course Enrollment</span>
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
    <div class="main-content flex-grow-1">

        <main class="container-fluid p-4">
            
            <div id="alert-container"></div>
            
            <!-- Stats Cards -->
            <div class="row g-4 mb-4">
                <div class="col-md-4"><div class="card stat-card p-3"><div class="d-flex align-items-center"><div class="icon text-success me-3"><i class="fas fa-user-check"></i></div><div><div class="stat-number"><?php echo $stats['enrolled_count']; ?></div><div class="text-muted">Enrolled Students</div></div></div></div></div>
                <div class="col-md-4"><div class="card stat-card p-3"><div class="d-flex align-items-center"><div class="icon text-warning me-3"><i class="fas fa-user-plus"></i></div><div><div class="stat-number"><?php echo $stats['unenrolled_count']; ?></div><div class="text-muted">Unenrolled Students</div></div></div></div></div>
                <div class="col-md-4"><div class="card stat-card p-3"><div class="d-flex align-items-center"><div class="icon text-info me-3"><i class="fas fa-book"></i></div><div><div class="stat-number"><?php echo $stats['active_courses']; ?></div><div class="text-muted">Active Courses</div></div></div></div></div>
            </div>

            <div class="card">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center">
                    <h5 class="mb-0 card-title"><i class="fas fa-clipboard-list me-2"></i>Enrolled Students List</h5>
                    <button type="button" class="btn btn-primary" id="enrollNewBtn"><i class="fas fa-plus me-2"></i> Enroll a Student</button>
                </div>
                <div class="card-body">
                    <!-- Filters -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-4"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input type="text" id="searchInput" class="form-control" placeholder="Search by name, ID..."></div></div>
                        <div class="col-md-3"><select class="form-select" id="courseFilter"><option value="">Filter by Course...</option><?php foreach($courses as $c):?><option value="<?php echo htmlspecialchars($c['course_name']);?>"><?php echo htmlspecialchars($c['course_name']);?></option><?php endforeach;?></select></div>
                        <div class="col-md-3"><select class="form-select" id="branchFilter"><option value="">Filter by Branch...</option><?php foreach($branches as $b):?><option value="<?php echo htmlspecialchars($b['branch_name']);?>"><?php echo htmlspecialchars($b['branch_name']);?></option><?php endforeach;?></select></div>
                        <div class="col-md-2"><button class="btn btn-outline-secondary w-100" id="resetFilters"><i class="fas fa-sync-alt me-2"></i>Reset</button></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle" id="enrollmentTable">
                            <thead class="table-light"><tr><th>Student</th><th>Course</th><th>Branch</th><th>Enrolled On</th><th class="text-center">Actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($enrolledStudents as $s): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?></strong><br><small class="text-muted">ID: <?php echo htmlspecialchars($s['student_id']); ?></small></td>
                                    <td><?php echo htmlspecialchars($s['course_name']); ?><br><small class="text-muted"><?php echo htmlspecialchars($s['course_code']); ?></small></td>
                                    <td><?php echo htmlspecialchars($s['branch_name']); ?></td>
                                    <td><?php echo date("M d, Y", strtotime($s['enrollment_date'])); ?></td>
                                    <td class="text-center">
                                        <div class="dropdown"><button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-ellipsis-h"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><a class="dropdown-item edit-btn" href="#" data-student-id="<?php echo $s['student_id']; ?>" data-student-name="<?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?>" data-course-id="<?php echo $s['course_id']; ?>" data-branch-id="<?php echo $s['branch_id']; ?>" data-enrollment-date="<?php echo $s['enrollment_date']; ?>"><i class="fas fa-edit fa-fw me-2"></i>Edit Enrollment</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><form method="POST" onsubmit="return confirmUnenroll(event)"><input type="hidden" name="action" value="unenroll"><input type="hidden" name="student_id" value="<?php echo $s['student_id']; ?>"><button type="submit" class="dropdown-item text-danger"><i class="fas fa-user-minus fa-fw me-2"></i>Un-enroll</button></form></li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Enrollment Modal -->
<div class="modal fade" id="enrollmentModal" tabindex="-1" aria-labelledby="enrollmentModalLabel" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="post" id="enrollmentForm" class="needs-validation" novalidate>
        <div class="modal-header"><h5 class="modal-title" id="enrollmentModalLabel">Enroll Student</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" name="student_id" id="form_student_id">
            <input type="hidden" name="action" id="form_action">
            <div class="mb-3" id="studentSelectContainer"><label for="student_id_select" class="form-label">Student</label><select class="form-select" id="student_id_select" required><option></option><?php foreach ($unenrolledStudents as $s):?><option value="<?php echo $s['student_id']; ?>"><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name'].' (ID: '.$s['student_id'].')'); ?></option><?php endforeach; ?></select></div>
            <div class="mb-3" id="studentNameDisplay" style="display:none;"><label class="form-label">Student</label><input type="text" class="form-control" id="form_student_name" readonly></div>
            <div class="mb-3"><label for="form_course_id" class="form-label">Course</label><select class="form-select" name="course_id" id="form_course_id" required><option value="" disabled selected>Select Course...</option><?php foreach($courses as $c):?><option value="<?php echo $c['course_id'];?>"><?php echo htmlspecialchars($c['course_name']);?></option><?php endforeach;?></select></div>
            <div class="mb-3"><label for="form_branch_id" class="form-label">Branch</label><select class="form-select" name="branch_id" id="form_branch_id" required><option value="" disabled selected>Select Branch...</option><?php foreach($branches as $b):?><option value="<?php echo $b['branch_id'];?>"><?php echo htmlspecialchars($b['branch_name']);?></option><?php endforeach;?></select></div>
            <div class="mb-3"><label for="form_enrollment_date" class="form-label">Enrollment Date</label><input type="date" class="form-control" name="enrollment_date" id="form_enrollment_date" value="<?php echo $currentDate; ?>" required></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="formSubmitButton">Enroll Student</button></div>
    </form>
</div></div></div>

<?php include '../include/bottom.php'; ?>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    const enrollmentModal = new bootstrap.Modal($('#enrollmentModal'));
    const form = $('#enrollmentForm');
    
    // Initialize DataTables
    const table = $('#enrollmentTable').DataTable({ "order": [[3, "desc"]] });

    // Initialize Select2 for better dropdowns
    $('#student_id_select').select2({ theme: 'bootstrap-5', dropdownParent: $('#enrollmentModal'), placeholder: 'Search for an unenrolled student...' });
    $('#courseFilter, #branchFilter').select2({ theme: 'bootstrap-5', minimumResultsForSearch: Infinity, placeholder: $(this).data('placeholder') });

    // Custom filtering function
    $('#searchInput').on('keyup', function(){ table.search(this.value).draw(); });
    $('#courseFilter').on('change', function(){ table.column(1).search(this.value).draw(); });
    $('#branchFilter').on('change', function(){ table.column(2).search(this.value).draw(); });
    $('#resetFilters').on('click', function(){
        $('#searchInput, #courseFilter, #branchFilter').val('').trigger('change');
        table.search('').columns().search('').draw();
    });

    // Handle 'Enroll New' button
    $('#enrollNewBtn').on('click', function() {
        if (<?php echo count($unenrolledStudents); ?> === 0) {
            Swal.fire('No Students', 'There are no unenrolled students available to enroll.', 'info');
            return;
        }
        form[0].reset();
        $('#student_id_select').val(null).trigger('change');
        $('#enrollmentModalLabel').text('Enroll New Student');
        $('#formSubmitButton').html('<i class="fas fa-plus me-2"></i>Enroll Student').prop('name', 'enroll_student');
        $('#form_action').val('enroll');
        $('#studentSelectContainer').show();
        $('#studentNameDisplay').hide();
        $('#student_id_select').prop('required', true);
        $('#form_enrollment_date').val('<?php echo $currentDate; ?>');
        enrollmentModal.show();
    });

    // Handle 'Edit' button
    $('#enrollmentTable').on('click', '.edit-btn', function() {
        const data = $(this).data();
        form[0].reset();
        $('#enrollmentModalLabel').text('Edit Enrollment for ' + data.studentName);
        $('#formSubmitButton').html('<i class="fas fa-save me-2"></i>Save Changes');
        $('#form_action').val('edit');
        $('#studentSelectContainer').hide();
        $('#studentNameDisplay').show();
        $('#student_id_select').prop('required', false);
        
        $('#form_student_id').val(data.studentId);
        $('#form_student_name').val(data.studentName);
        $('#form_course_id').val(data.courseId);
        $('#form_branch_id').val(data.branchId);
        $('#form_enrollment_date').val(data.enrollmentDate);
        enrollmentModal.show();
    });

    // Handle Select2 student selection
    $('#student_id_select').on('change', function() {
        $('#form_student_id').val($(this).val());
    });

    // SweetAlert2 Toast Notifications
    <?php if (isset($_SESSION['success'])): ?>
    Swal.fire({toast:true, position:'top-end', icon:'success', title:'<?php echo addslashes($_SESSION['success']); ?>', showConfirmButton:false, timer:3500});
    <?php unset($_SESSION['success']); endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
    Swal.fire({toast:true, position:'top-end', icon:'error', title:'<?php echo addslashes($_SESSION['error']); ?>', showConfirmButton:false, timer:5000});
    <?php unset($_SESSION['error']); endif; ?>
});

function confirmUnenroll(event) {
    event.preventDefault();
    const form = event.target;
    Swal.fire({
        title: 'Un-enroll Student?',
        text: "This will remove the student from their course. Are you sure?",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Un-enroll'
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
    return false;
}
</script>
</body>
</html>