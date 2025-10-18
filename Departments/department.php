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
        // --- AJAX: TOGGLE STATUS ---
        if (isset($_POST['toggle_status'])) {
            header('Content-Type: application/json');
            $departmentId = filter_var($_POST['department_id'], FILTER_SANITIZE_NUMBER_INT);
            $newStatus = $_POST['status'];
            if (!in_array($newStatus, ['active', 'inactive'])) {
                echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
                exit();
            }
            $stmt = $conn->prepare("UPDATE departments SET status = ? WHERE department_id = ?");
            $stmt->execute([$newStatus, $departmentId]);
            echo json_encode(['success' => true, 'message' => 'Status updated successfully.']);
            exit();
        }

        // --- ADD DEPARTMENT ---
        if (isset($_POST['add_department'])) {
            // Sanitize inputs
            $department_name = filter_var($_POST['department_name'], FILTER_SANITIZE_STRING);
            $location = filter_var($_POST['location'], FILTER_SANITIZE_STRING);
            $contact_person = filter_var($_POST['contact_person'], FILTER_SANITIZE_STRING);
            $contact_phone = filter_var($_POST['contact_phone'], FILTER_SANITIZE_STRING);
            $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
            $established_date = !empty($_POST['established_date']) ? $_POST['established_date'] : null;
            $status = filter_var($_POST['status'], FILTER_SANITIZE_STRING);
            
            $stmt = $conn->prepare("INSERT INTO departments (department_name, location, contact_person, contact_phone, email, established_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$department_name, $location, $contact_person, $contact_phone, $email, $established_date, $status, $currentUserId]);
            $_SESSION['success'] = "Department '$department_name' added successfully!";
        }
        // --- EDIT DEPARTMENT ---
        elseif (isset($_POST['edit_department'])) {
            // Sanitize inputs
            $department_id = filter_var($_POST['department_id'], FILTER_SANITIZE_NUMBER_INT);
            $department_name = filter_var($_POST['department_name'], FILTER_SANITIZE_STRING);
            $location = filter_var($_POST['location'], FILTER_SANITIZE_STRING);
            $contact_person = filter_var($_POST['contact_person'], FILTER_SANITIZE_STRING);
            $contact_phone = filter_var($_POST['contact_phone'], FILTER_SANITIZE_STRING);
            $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
            $established_date = !empty($_POST['established_date']) ? $_POST['established_date'] : null;
            $status = filter_var($_POST['status'], FILTER_SANITIZE_STRING);
            
            $stmt = $conn->prepare("UPDATE departments SET department_name = ?, location = ?, contact_person = ?, contact_phone = ?, email = ?, established_date = ?, status = ? WHERE department_id = ?");
            $stmt->execute([$department_name, $location, $contact_person, $contact_phone, $email, $established_date, $status, $department_id]);
            $_SESSION['success'] = "Department '$department_name' updated successfully!";
        }
        // --- BULK ACTIONS ---
        elseif (isset($_POST['bulk_action_submit'])) {
            $departmentIds = $_POST['department_ids'] ?? [];
            // Sanitize department IDs
            $departmentIds = array_map(function($id) {
                return filter_var($id, FILTER_SANITIZE_NUMBER_INT);
            }, $departmentIds);
            
            $bulkAction = $_POST['bulk_action'];
            $processedCount = 0;

            if (!empty($departmentIds) && in_array($bulkAction, ['activate', 'deactivate', 'delete'])) {
                if ($bulkAction === 'delete') {
                    $deletableIds = [];
                    foreach ($departmentIds as $id) {
                        // Check if department has users assigned
                        $checkStmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE department_id = ?");
                        $checkStmt->execute([$id]);
                        if ($checkStmt->fetchColumn() == 0) {
                            $deletableIds[] = $id;
                        }
                    }
                    if (count($deletableIds) < count($departmentIds)) {
                        $_SESSION['error'] = "Some Faculty could not be deleted because they have users assigned. Others were processed.";
                    }
                    if (!empty($deletableIds)) {
                        $placeholders = implode(',', array_fill(0, count($deletableIds), '?'));
                        $stmt = $conn->prepare("DELETE FROM departments WHERE department_id IN ($placeholders)");
                        $stmt->execute($deletableIds);
                        $processedCount = $stmt->rowCount();
                    }
                } else { // Activate or Deactivate
                    $status = ($bulkAction === 'activate') ? 'active' : 'inactive';
                    $placeholders = implode(',', array_fill(0, count($departmentIds), '?'));
                    $stmt = $conn->prepare("UPDATE departments SET status = ? WHERE department_id IN ($placeholders)");
                    $params = array_merge([$status], $departmentIds);
                    $stmt->execute($params);
                    $processedCount = $stmt->rowCount();
                }
                if ($processedCount > 0) {
                     $_SESSION['success'] = "Successfully processed $processedCount Faculty.";
                } elseif (!isset($_SESSION['error'])) {
                     $_SESSION['info'] = "No Faculty were affected by the action.";
                }
            } else {
                 $_SESSION['error'] = "No Faculty selected or invalid action.";
            }
        }
    } catch (PDOException $e) {
        // Use a more generic error for production to avoid leaking info
        error_log("Database Error in department.php: " . $e->getMessage());
        $_SESSION['error'] = "A database error occurred. Please try again later.";
    }
    header("Location: department.php");
    exit();
}

// --- DATA FETCHING (GET REQUESTS) ---
$departments = [];
$editDepartment = null;
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0];

try {
    if (isset($_GET['edit'])) {
        $action = 'edit';
        $editId = filter_var($_GET['edit'], FILTER_SANITIZE_NUMBER_INT);
        $stmt = $conn->prepare("SELECT * FROM departments WHERE department_id = ?");
        $stmt->execute([$editId]);
        $editDepartment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$editDepartment) {
            $_SESSION['error'] = "Department not found.";
            header("Location: department.php");
            exit();
        }
    } else {
        // Fetch list of all departments for grid/list view
        $query = "SELECT d.*, 
                        u_created.full_name as created_by_name, 
                        COUNT(u.user_id) as user_count
                FROM departments d
                LEFT JOIN users u_created ON d.created_by = u_created.user_id
                LEFT JOIN users u ON d.department_id = u.department_id
                GROUP BY d.department_id
                ORDER BY d.department_name ASC";
        $stmt = $conn->query($query);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch dashboard stats
        $stats['total'] = count($departments);
        foreach ($departments as $department) {
            if (strtolower($department['status']) == 'active') {
                $stats['active']++;
            } else {
                $stats['inactive']++;
            }
        }
    }
} catch (PDOException $e) {
    error_log("Database Error in department.php: " . $e->getMessage());
    $_SESSION['error'] = "A database error occurred while fetching data.";
}
$pageTitle = "Faculty Management";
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
        .department-card { transition: all 0.3s ease; display: flex; flex-direction: column; }
        .department-card:hover { transform: translateY(-5px); box-shadow: 0 12px 20px rgba(0,0,0,0.1); }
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
        .table-responsive { overflow-x: auto; }
        #gridView { display: block; }
    </style>
</head>
<body>
<div class="d-flex flex-column flex-lg-row h-100">
    <?php include '../include/sidebar.php'; ?>
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Department Management </span>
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
            <div id="alert-container"></div>
            
            <?php if ($action !== 'add' && $action !== 'edit'): ?>
            <!-- DASHBOARD STATS -->
            <div class="row g-4 mb-4">
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-primary h-100"><div class="card-body"><h5 class="card-title text-primary">Total Faculty</h5><p class="card-text fs-2 fw-bold"><?= $stats['total'] ?></p></div></div></div>
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-success h-100"><div class="card-body"><h5 class="card-title text-success">Active</h5><p class="card-text fs-2 fw-bold"><?= $stats['active'] ?></p></div></div></div>
                <div class="col-lg-4 col-md-6"><div class="card stat-card stat-card-warning h-100"><div class="card-body"><h5 class="card-title text-warning">Inactive</h5><p class="card-text fs-2 fw-bold"><?= $stats['inactive'] ?></p></div></div></div>
            </div>
            <?php endif; ?>


            <?php if ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT FORM VIEW -->
                <div class="card shadow-sm animate__animated animate__fadeIn">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-edit me-2"></i><?= $action === 'edit' ? 'Edit Faculty' : 'Create New Faculty'; ?></h5>
                        <a href="department.php" class="btn-close" aria-label="Close"></a>
                    </div>
                    <div class="card-body p-4">
                        <form id="departmentForm" method="POST" action="department.php" class="needs-validation" novalidate>
                            <input type="hidden" name="department_id" value="<?= htmlspecialchars($editDepartment['department_id'] ?? ''); ?>">
                            
                            <div class="form-section-divider">Faculty Details</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="department_name" class="form-label">Faculty Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="department_name" name="department_name" value="<?= htmlspecialchars($editDepartment['department_name'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a faculty name.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="location" class="form-label">Location / City <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="location" name="location" value="<?= htmlspecialchars($editDepartment['location'] ?? ''); ?>" required>
                                    <div class="invalid-feedback">Please provide a location.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="established_date" class="form-label">Established Date</label>
                                    <input type="date" class="form-control" id="established_date" name="established_date" value="<?= htmlspecialchars($editDepartment['established_date'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="active" <?= (isset($editDepartment) && strtolower($editDepartment['status']) == 'active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?= (isset($editDepartment) && strtolower($editDepartment['status']) == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a status.</div>
                                </div>
                            </div>

                            <div class="form-section-divider">Contact Information</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="contact_person" class="form-label">Contact Person</label>
                                    <input type="text" class="form-control" id="contact_person" name="contact_person" value="<?= htmlspecialchars($editDepartment['contact_person'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="contact_phone" class="form-label">Contact Phone</label>
                                    <input type="tel" class="form-control" id="contact_phone" name="contact_phone" value="<?= htmlspecialchars($editDepartment['contact_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-12">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($editDepartment['email'] ?? ''); ?>">
                                    <div class="invalid-feedback">Please provide a valid email address.</div>
                                </div>
                            </div>
                            
                            <div class="mt-4 pt-4 border-top">
                                <button type="submit极", name="<?= $action === 'edit' ? 'edit_department' : 'add_department'; ?>" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i><?= $action === 'edit' ? 'Save Changes' : 'Create Department'; ?></button>
                                <a href="department.php" class="btn btn-outline-secondary btn-lg"><i class="fas fa-times me-2"></i>Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <!-- Faculty LISTING & MANAGEMENT VIEW -->
                <div class="card shadow-sm">
                    <div class="card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-building me-2"></i>Faculty List</h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">

                            <a href="department.php?action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus fa-sm me-2"></i>Add Faculty</a>
                        </div>
                    </div>
                    <div class="card-body p-4">
                         <?php if (empty($departments)): ?>
                            <div class="text-center empty-state animate__animated animate__fadeIn"><i class="fas fa-building fa-4x text-muted mb-4"></i><h3 class="text-muted">No Faculty Found</h3><p class="text-muted">Get started by creating your first Faculty.</p><a href="department.php?action=add" class="btn btn-primary mt-3"><i class="fas fa-plus me-2"></i>Add Faculty</a></div>
                        <?php else: ?>
                            <!-- GRID VIEW -->
                            <div class="row g-4 animate__animated animate__fadeInUp">
                                <?php foreach ($departments as $department): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card department-card h-100">
                                        <div class="card-header bg-light">
                                            <h5 class="card-title mb-0"><?= htmlspecialchars($department['department_name']); ?></h5>
                                            <p class="card-subtitle text-muted mb-0"><i class="fas fa-map-marker-alt fa-xs"></i> <?= htmlspecialchars($department['location']); ?></p>
                                        </div>
                                        <ul class="list-group list-group-flush flex-grow-1">
                                            <li class="list-group-item"><i class="fas fa-user-tie fa-fw me-2"></i><?= htmlspecialchars($department['contact_person'] ?: 'N/A'); ?></li>
                                            <li class="list-group-item"><i class="fas fa-phone fa-fw me-2"></i><?= htmlspecialchars($department['contact_phone'] ?: 'N/A'); ?></li>
                                            <li class="list-group-item"><i class="fas fa-users fa-fw me-2"></i><?= htmlspecialchars($department['user_count']); ?> Users</li>
                                            <li class="list-group-item"><i class="fas fa-calendar-alt fa-fw me-2"></i><?= $department['created_at'] ? date('M d, Y', strtotime($department['created_at'])) : 'N/A'; ?></li>
                                        </ul>
                                        <div class="card-footer d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge rounded-pill bg-<?= strtolower($department['status']) == 'active' ? 'success' : 'danger'; ?>-soft text-<?= strtolower($department['status']) == 'active' ? 'success' : 'danger'; ?>"><?= ucfirst(htmlspecialchars($department['status'])); ?></span>
                                            </div>
                                            <div class="actions">
                                                <a href="?edit=<?= $department['department_id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-edit"></i></a>
                                                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $department['department_id'] ?>)" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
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
    const table = $('#departmentsTable').DataTable({
        responsive: true,
        columnDefs: [{ orderable: false, targets: [0, 6] }],
        language: { search: "_INPUT_", searchPlaceholder: "Search Faculty..." },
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
        table.columns.adjust().responsive.recalc(); 
    });

    // --- AJAX Status Toggle ---
    $(document).on('change', '.status-toggle', function() {
        const checkbox = $(this);
        const departmentId = checkbox.data('id');
        const newStatus = checkbox.is(':checked') ? 'active' : 'inactive';
        checkbox.next('label').text('Updating...');
        
        $.post('department.php', { 
            toggle_status: 1, 
            department_id: departmentId, 
            status: newStatus 
        }, function(response) {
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
            checkbox.prop('checked', !checkbox.prop('checked')); // Revert on failure
            checkbox.next('label').text(checkbox.is(':checked') ? 'Active' : 'Inactive');
        });
    });
    
    // --- Bulk Actions Logic ---
    $('#selectAll').on('click', function() { 
        $('.department-checkbox').prop('checked', this.checked); 
    });
    
    $('#applyBulkAction').on('click', function() {
        const action = $('#bulkActionSelect').val();
        if (!action) { 
            Swal.fire('Oops...', 'Please select an action to apply.', 'warning'); 
            return; 
        }
        
        if ($('.department-checkbox:checked').length === 0) { 
            Swal.fire('Oops...', 'Please select at least one department.', 'warning'); 
            return; 
        }
        
        Swal.fire({
            title: 'Are you sure?',
            text: `You are about to ${action} the selected Faculty. This could be irreversible!`,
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
        window.addEventListener('load', function () { 
            var forms = document.getElementsByClassName('needs-validation'); 
            Array.prototype.filter.call极 forms, function (form) { 
                form.addEventListener('submit', function (event) { 
                    if (form.checkValidity() === false) { 
                        event.preventDefault(); 
                        event.stopPropagation(); 
                    } else {
                        // Show loading state
                        $(form).find('button[type="submit"]').addClass('btn-loading');
                    } 
                    form.classList.add('was-validated'); 
                }, false); 
            }); 
        }, false); 
    })();
});

// --- SweetAlert Delete Confirmation ---
function confirmDelete(departmentId) {
    Swal.fire({
        title: 'Confirm Deletion',
        text: "Are you sure you want to delete this department? It can only be deleted if no users are assigned.",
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
            form.action = 'department.php';
            form.innerHTML = `<input type="hidden" name="department_ids[]" value="${departmentId}">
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