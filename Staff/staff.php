<?php
require_once '../include/config.php';
// IMPORTANT: Assumes your login script is updated to set $_SESSION['user_id'] and the `last_login` timestamp in the database.


$currentUserId = $_SESSION['user_id'] ?? 0;
if (!function_exists('isAdmin') || !isAdmin()) {
    // Assuming isAdmin() is defined in config.php and checks user role.
    header("Location: " . ($path ?? '') . "/index.php");
    exit();
}

// --- Fetch Data for Forms ---

try {
    $department_stmt = $conn->query("SELECT dp_id, department_name FROM departments ORDER BY department_name ASC");
    $departments = $department_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['error'] = "Database Error: Could not fetch department list.";
    $departments = []; 
}




try {
    $branches_stmt = $conn->query("SELECT branch_id, branch_name FROM branches ORDER BY branch_name ASC");
    $branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['error'] = "Database Error: Could not fetch branch list.";
    $branches = []; 
}

// --- Form Submission Handling ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // --- ADD USER ---
    if (isset($_POST['add_user'])) {
        $username = trim($_POST['username']);
        $password = password_hash(trim($_POST['password']), PASSWORD_DEFAULT);
        $email = trim($_POST['email']);
        $fullName = trim($_POST['full_name']);
        $branchId = trim($_POST['branch_id']);
        $newUserType = trim($_POST['user_type']);
        $status = trim($_POST['status']);

        if (empty($username) || empty($_POST['password']) || empty($email) || empty($fullName) || empty($branchId) || empty($newUserType) || empty($status)) {
            $_SESSION['error'] = "All fields are required.";
        } elseif (strlen(trim($_POST['password'])) < 8) {
            $_SESSION['error'] = "Password must be at least 8 characters long.";
        } else {
            try {
                $check = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username OR email = :email");
                $check->execute([':username' => $username, ':email' => $email]);
                if ($check->fetchColumn() > 0) {
                    $_SESSION['error'] = "Username or Email already exists.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO users (username, password, email, user_type, full_name, branch_id, status) VALUES (:username, :password, :email, :user_type, :full_name, :branch_id, :status)");
                    $stmt->execute([
                        ':username' => $username,
                        ':password' => $password,
                        ':email' => $email,
                        ':user_type' => $newUserType,
                        ':full_name' => $fullName,
                        ':branch_id' => $branchId,
                        ':status' => $status
                    ]);
                    $_SESSION['success'] = "User '{$fullName}' added successfully!";
                }
            } catch (PDOException $e) {
                $_SESSION['error'] = "Database Error: " . $e->getMessage();
            }
        }
        header("Location: staff.php" . (isset($_SESSION['error']) ? "?action=add" : ""));
        exit();
    }
    // --- EDIT USER ---
    elseif (isset($_POST['edit_user'])) {
        $userId = $_POST['user_id'];
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $fullName = trim($_POST['full_name']);
        $branchId = trim($_POST['branch_id']);
        $newUserType = trim($_POST['user_type']);
        $status = trim($_POST['status']);
        $newPassword = trim($_POST['new_password'] ?? '');

        if (empty($username) || empty($email) || empty($fullName) || empty($branchId) || empty($newUserType) || empty($status)) {
            $_SESSION['error'] = "All fields except New Password are required.";
        } else {
            try {
                // Check for duplicate username/email
                $check = $conn->prepare("SELECT COUNT(*) FROM users WHERE (username = :username OR email = :email) AND user_id != :user_id");
                $check->execute([':username' => $username, ':email' => $email, ':user_id' => $userId]);
                if ($check->fetchColumn() > 0) {
                    $_SESSION['error'] = "Username or Email is already taken by another user.";
                } else {
                    // Build the query
                    $sql = "UPDATE users SET username = :username, email = :email, full_name = :full_name, branch_id = :branch_id, user_type = :user_type, status = :status";
                    $params = [
                        ':username' => $username,
                        ':email' => $email,
                        ':full_name' => $fullName,
                        ':branch_id' => $branchId,
                        ':user_type' => $newUserType,
                        ':status' => $status,
                        ':user_id' => $userId
                    ];
                    
                    // Handle password change
                    if (!empty($newPassword)) {
                        if (strlen($newPassword) < 8) {
                            $_SESSION['error'] = "New password must be at least 8 characters.";
                        } else {
                            $sql .= ", password = :password";
                            $params[':password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                        }
                    }

                    if (!isset($_SESSION['error'])) {
                         $sql .= " WHERE user_id = :user_id";
                         $stmt = $conn->prepare($sql);
                         $stmt->execute($params);
                         $_SESSION['success'] = "User '{$fullName}' updated successfully!";
                    }
                }
            } catch (PDOException $e) {
                $_SESSION['error'] = "Database Error: " . $e->getMessage();
            }
        }
        // FIX: Redirect back to the correct edit page on error
        header("Location: staff.php" . (isset($_SESSION['error']) ? "?edit=$userId" : ""));
        exit();
    }
    // --- TOGGLE USER STATUS (AJAX) ---
    elseif (isset($_POST['toggle_status'])) {
        header('Content-Type: application/json');
        $userId = $_POST['user_id'];
        $newStatus = $_POST['status'];
        
        if ($userId == $currentUserId) {
            echo json_encode(['success' => false, 'message' => 'You cannot change your own status.']);
            exit();
        }
        if (!in_array($newStatus, ['active', 'inactive'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
            exit();
        }

        try {
            $stmt = $conn->prepare("UPDATE users SET status = :status WHERE user_id = :user_id");
            $stmt->execute([':status' => $newStatus, ':user_id' => $userId]);
            if ($stmt->rowCount() > 0) {
                 echo json_encode(['success' => true, 'message' => 'User status updated.']);
            } else {
                 echo json_encode(['success' => false, 'message' => 'User not found or status is already set.']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }
    // --- BULK ACTIONS ---
    elseif (isset($_POST['bulk_action'])) {
        $action = $_POST['bulk_action_type'];
        $userIds = $_POST['user_ids'] ?? [];
        $userIds = array_filter($userIds, fn($id) => $id != $currentUserId); // Cannot perform bulk actions on self

        if (empty($userIds) || empty($action)) {
            $_SESSION['error'] = "No users were selected or no action was chosen.";
        } else {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $successCount = 0;
            
            try {
                if ($action === 'delete') {
                    // Delete users directly without checking for dependencies
                    $stmt = $conn->prepare("DELETE FROM users WHERE user_id IN ($placeholders)");
                    $stmt->execute($userIds);
                    $successCount = $stmt->rowCount();
                } elseif ($action === 'activate' || $action === 'deactivate') {
                    $status = ($action === 'activate') ? 'active' : 'inactive';
                    $stmt = $conn->prepare("UPDATE users SET status = ? WHERE user_id IN ($placeholders)");
                    array_unshift($userIds, $status); // Prepend status to the parameters array
                    $stmt->execute($userIds);
                    $successCount = $stmt->rowCount();
                }
                if ($successCount > 0) {
                    $_SESSION['success'] = "Successfully processed {$successCount} users.";
                } elseif (!isset($_SESSION['error'])) {
                     $_SESSION['error'] = "No users were affected. They may have already been in the desired state.";
                }
            } catch (PDOException $e) {
                 $_SESSION['error'] = "Database Error: " . $e->getMessage();
            }
        }
        header("Location: staff.php");
        exit();
    }
}


// --- Page Display Logic ---
$action = isset($_GET['action']) ? $_GET['action'] : '';
$editUser = null;

if (isset($_GET['edit'])) {
    $action = 'edit';
    $userId = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = :user_id");
    $stmt->execute([':user_id' => $userId]);
    $editUser = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$editUser) {
        $_SESSION['error'] = "User not found.";
        header("Location: staff.php");
        exit();
    }
} else {
    // Fetch all staff and admin users for the list view
    $stmt = $conn->prepare("
        SELECT u.*, b.branch_name 
        FROM users u
        LEFT JOIN branches b ON u.branch_id = b.branch_id 
        WHERE u.user_type IN ('staff', 'admin') 
        ORDER BY u.created_at DESC
    ");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = "Staff Management";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    
    <?php include '../include/head.php'; // Standard CSS, includes Bootstrap ?>
    
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <style>
        .main-content { transition: margin-left .3s; }
        .sidebar.collapsed + .main-content { margin-left: 80px; }
        .sidebar-toggler {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #333;
        }
        .user-avatar {
            width: 40px; height: 40px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-weight: bold; color: white;
            flex-shrink: 0;
        }
        .bg-avatar-blue { background-color: #0d6efd; }
        .bg-avatar-green { background-color: #198754; }
        .bg-avatar-orange { background-color: #fd7e14; }
        .card { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); border-radius: 12px; }
        .form-control, .form-select { border-radius: 8px; }
        .password-toggle { cursor: pointer; border-radius: 0 8px 8px 0; }
        div.dataTables_wrapper div.dataTables_filter input { border-radius: 8px; }
        .form-check-input:checked { background-color: #0d6efd; border-color: #0d6efd; }
        #password-strength-bar { height: 5px; background-color: #e9ecef; transition: width 0.3s ease-in-out; }
        .progress { border-radius: 10px; }
        .btn-loading {
            position: relative;
            pointer-events: none;
            color: transparent !important;
        }
        .btn-loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 1rem;
            height: 1rem;
            margin-top: -0.5rem;
            margin-left: -0.5rem;
            border: 2px solid #fff;
            border-top-color: transparent;
            border-radius: 50%;
            animation: spinner-border .75s linear infinite;
        }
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
                <span class="navbar-brand mb-0 h1">Students Management </span>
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
                <div class="card animate__animated animate__fadeIn">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas <?php echo ($action == 'add' || $action == 'edit') ? 'fa-user-edit' : 'fa-users-cog'; ?> me-2"></i>
                            <?php echo ($action == 'add' || $action == 'edit') ? 'Manage User Details' : 'System Users'; ?>
                        </h5>
                        <?php if ($action !== 'add' && $action !== 'edit'): ?>
                            <a href="staff.php?action=add" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i> Add New User
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="card-body p-4">
                        <?php if ($action === 'add' || $action === 'edit'): ?>
                            <!-- Add/Edit User Form -->
                            <form method="POST" id="userForm" class="needs-validation" novalidate>
                                <div class="row g-4">
                                    <h6 class="text-muted">Basic Information</h6>
                                    <div class="col-md-6">
                                        <label for="full_name" class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($editUser['full_name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="username" class="form-label">Username</label>
                                        <input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($editUser['username'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="email" class="form-label">Email Address</label>
                                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($editUser['email'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="branch_id" class="form-label">Assigned Branch</label>
                                        <select class="form-select" id="branch_id" name="branch_id" required>
                                            <option value="" disabled selected>Select a Branch...</option>
                                            <?php foreach ($branches as $branch): ?>
                                                <option value="<?php echo $branch['branch_id']; ?>" <?php echo (isset($editUser) && $editUser['branch_id'] == $branch['branch_id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($branch['branch_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="department_id" class="form-label">Departments</label>
                                        <select class="form-select" id="department_id" name="department_id" required>
                                            <option value="" disabled selected>Select a Department...</option>
                                            <?php foreach ($departments as $department): ?>
                                                <option value="<?php echo $department['dp_id']; ?>" <?php echo (isset($editUser) && $editUser['dp_id'] == $department['department_id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($department['department_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="user_type" class="form-label">User Role</label>
                                        <select class="form-select" id="user_type" name="user_type" required>
                                            <option value="" disabled selected>Select a Role...</option>
                                            <option value="staff" <?php echo (isset($editUser) && $editUser['user_type'] == 'staff') ? 'selected' : ''; ?>>Staff</option>
                                            <option value="admin" <?php echo (isset($editUser) && $editUser['user_type'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="status" class="form-label">Account Status</label>
                                        <select class="form-select" id="status" name="status" required>
                                            <option value="active" <?php echo (!isset($editUser) || $editUser['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                                            <option value="inactive" <?php echo (isset($editUser) && $editUser['status'] == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>

                                    <div class="col-12 mt-4 pt-3 border-top">
                                         <h6 class="text-muted">Authentication</h6>
                                    </div>
                                    <?php if ($action == 'add'): ?>
                                    <div class="col-md-6">
                                        <label for="password" class="form-label">Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="password" name="password" required minlength="8">
                                            <span class="input-group-text password-toggle"><i class="fas fa-eye"></i></span>
                                        </div>
                                        <div class="progress mt-2" style="height: 5px;">
                                            <div id="password-strength-bar" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                                        </div>
                                        <div id="password-strength-text" class="form-text"></div>
                                    </div>
                                    <?php else: // Edit mode password section ?>
                                        <div class="col-12">
                                            <div class="accordion" id="passwordAccordion">
                                                <div class="accordion-item">
                                                    <h2 class="accordion-header" id="headingOne">
                                                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePassword" aria-expanded="false" aria-controls="collapsePassword">
                                                            Change Password (Optional)
                                                        </button>
                                                    </h2>
                                                    <div id="collapsePassword" class="accordion-collapse collapse" aria-labelledby="headingOne" data-bs-parent="#passwordAccordion">
                                                        <div class="accordion-body">
                                                            <label for="new_password" class="form-label">New Password</label>
                                                            <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" placeholder="Leave blank to keep current password">
                                                            <div class="form-text">Minimum 8 characters.</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="mt-4 pt-3 border-top">
                                    <?php if ($action == 'edit'): ?>
                                        <input type="hidden" name="user_id" value="<?php echo $editUser['user_id']; ?>">
                                        <button type="submit" name="edit_user" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update User</button>
                                    <?php else: ?>
                                        <button type="submit" name="add_user" class="btn btn-primary"><i class="fas fa-plus-circle me-2"></i>Add User</button>
                                    <?php endif; ?>
                                    <a href="staff.php" class="btn btn-outline-secondary"><i class="fas fa-times me-2"></i>Cancel</a>
                                </div>
                            </form>
                        <?php else: ?>
                            <!-- User List with DataTables -->
                            <form method="POST" id="bulkActionForm">
                                <div class="d-flex mb-3">
                                    <div class="input-group" style="max-width: 300px;">
                                        <label class="input-group-text" for="bulk_action_type">Bulk Actions</label>
                                        <select class="form-select" id="bulk_action_type" name="bulk_action_type">
                                            <option selected disabled>Select an action...</option>
                                            <option value="activate">Activate</option>
                                            <option value="deactivate">Deactivate</option>
                                            <option value="delete">Delete</option>
                                        </select>
                                        <button class="btn btn-outline-secondary" type="button" id="applyBulkAction">Apply</button>
                                    </div>
                                </div>
                                <table class="table table-hover align-middle nowrap" id="usersTable" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center"><input type="checkbox" id="selectAll"></th>
                                            <th>User</th>
                                            <th>Role</th>
                                            <th>Branch</th>
                                            <th>Status</th>
                                            <th>Last Login</th>
                                            <th>Joined</th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $user): ?>
                                            <tr id="user-row-<?php echo $user['user_id']; ?>">
                                                <td class="text-center">
                                                    <?php if ($user['user_id'] != $currentUserId): ?>
                                                        <input type="checkbox" name="user_ids[]" value="<?php echo $user['user_id']; ?>" class="user-checkbox">
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="user-avatar me-3 bg-avatar-<?php echo $user['user_type'] == 'admin' ? 'green' : 'blue'; ?>">
                                                            <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($user['full_name']); ?></strong><br>
                                                            <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge rounded-pill bg-<?php echo $user['user_type'] == 'admin' ? 'success' : 'info'; ?>-light text-<?php echo $user['user_type'] == 'admin' ? 'success' : 'info'; ?>">
                                                        <i class="fas <?php echo $user['user_type'] == 'admin' ? 'fa-user-shield' : 'fa-user-tie'; ?> me-1"></i>
                                                        <?php echo ucfirst(htmlspecialchars($user['user_type'])); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($user['branch_name'] ?? 'N/A'); ?></td>
                                                <td>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input status-toggle" type="checkbox" role="switch" id="statusSwitch<?php echo $user['user_id']; ?>"
                                                            data-user-id="<?php echo $user['user_id']; ?>"
                                                            <?php echo $user['status'] === 'active' ? 'checked' : ''; ?>
                                                            <?php echo $user['user_id'] == $currentUserId ? 'disabled' : ''; ?>>
                                                        <label class="form-check-label status-label" for="statusSwitch<?php echo $user['user_id']; ?>"><?php echo ucfirst($user['status']); ?></label>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php echo $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : '<span class="text-muted">Never</span>'; ?>
                                                </td>
                                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                                <td class="text-center">
                                                    <?php if ($user['user_id'] != $currentUserId): ?>
                                                        <div class="dropdown">
                                                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                                <i class="fas fa-ellipsis-h"></i>
                                                            </button>
                                                            <ul class="dropdown-menu dropdown-menu-end">
                                                                <li><a class="dropdown-item" href="staff.php?edit=<?php echo $user['user_id']; ?>"><i class="fas fa-edit me-2"></i>Edit</a></li>
                                                                <li><hr class="dropdown-divider"></li>
                                                                <li>
                                                                    <button type="button" onclick="confirmBulkDelete(<?php echo $user['user_id']; ?>)" class="dropdown-item text-danger"><i class="fas fa-trash-alt me-2"></i>Delete</button>
                                                                </li>
                                                            </ul>
                                                        </div>
                                                    <?php else: ?>
                                                         <span class="badge bg-secondary-light text-secondary">Current User</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <?php require("../include/footer.php"); ?>
    <?php include '../include/bottom.php'; // Core JS ?>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
    $(document).ready(function() {
        // --- Initialize DataTables ---
        $('#usersTable').DataTable({
            responsive: true,
            autoWidth: false,
            order: [[6, "desc"]], // Default sort by "Joined" date
            columnDefs: [
                { orderable: false, targets: [0, 7] }, // Disable sorting on checkbox and actions
                { responsivePriority: 1, targets: 1 }, // User
                { responsivePriority: 2, targets: 7 }, // Actions
                { responsivePriority: 3, targets: 2 }, // Role
                { responsivePriority: 4, targets: 4 }  // Status
            ],
            language: {
                search: "_INPUT_",
                searchPlaceholder: "Search users..."
            }
        });

        // --- Initialize Bootstrap Tooltips ---
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // --- Display Session Messages as Toasts ---
        <?php if (isset($_SESSION['success'])): ?>
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: '<?php echo addslashes($_SESSION['success']); ?>', showConfirmButton: false, timer: 3500, timerProgressBar: true });
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
             Swal.fire({ toast: true, position: 'top-end', icon: 'error', title: '<?php echo addslashes($_SESSION['error']); ?>', showConfirmButton: false, timer: 5000, timerProgressBar: true });
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        // --- Password Visibility Toggle ---
        $('.password-toggle').on('click', function() {
            const passwordField = $(this).prev('input');
            const type = passwordField.attr('type') === 'password' ? 'text' : 'password';
            passwordField.attr('type', type);
            $(this).find('i').toggleClass('fa-eye fa-eye-slash');
        });

        // --- Responsive Sidebar Toggle ---
        $('#sidebarToggler').on('click', function() {
            $('.sidebar').toggleClass('collapsed');
        });

        // --- Password Strength Meter ---
        $('#password').on('keyup', function() {
            let pass = $(this).val();
            let strength = 0;
            if (pass.length >= 8) strength++;
            if (pass.match(/[A-Z]/)) strength++;
            if (pass.match(/[a-z]/)) strength++;
            if (pass.match(/[0-9]/)) strength++;
            if (pass.match(/[^a-zA-Z0-9]/)) strength++;
            
            let bar = $('#password-strength-bar');
            let text = $('#password-strength-text');
            bar.removeClass('bg-danger bg-warning bg-success');
            
            switch (strength) {
                case 1: case 2: bar.css('width', '25%').addClass('bg-danger'); text.text('Weak').css('color', '#dc3545'); break;
                case 3: bar.css('width', '50%').addClass('bg-warning'); text.text('Medium').css('color', '#ffc107'); break;
                case 4: bar.css('width', '75%').addClass('bg-success'); text.text('Strong').css('color', '#198754'); break;
                case 5: bar.css('width', '100%').addClass('bg-success'); text.text('Very Strong').css('color', '#198754'); break;
                default: bar.css('width', '0%'); text.text('');
            }
        });
        
        // --- Form Submission Loading State ---
        $('#userForm').on('submit', function() {
            if (this.checkValidity()) {
                $(this).find('button[type="submit"]').addClass('btn-loading');
            }
        });
        
        // --- AJAX Status Toggle ---
        $('.status-toggle').on('change', function() {
            const checkbox = $(this);
            const userId = checkbox.data('user-id');
            const newStatus = checkbox.is(':checked') ? 'active' : 'inactive';
            const label = checkbox.next('.status-label');

            // Optimistically update UI
            label.text(newStatus.charAt(0).toUpperCase() + newStatus.slice(1));
            
            $.post('staff.php', { toggle_status: 1, user_id: userId, status: newStatus }, function(response) {
                if (!response.success) {
                    // Revert UI on failure
                    checkbox.prop('checked', !checkbox.prop('checked'));
                    label.text(checkbox.is(':checked') ? 'Active' : 'Inactive');
                    Swal.fire('Error', response.message, 'error');
                }
            }, 'json').fail(function() {
                // Revert UI on AJAX error
                checkbox.prop('checked', !checkbox.prop('checked'));
                label.text(checkbox.is(':checked') ? 'Active' : 'Inactive');
                Swal.fire('Error', 'Could not connect to the server.', 'error');
            });
        });

        // --- Bulk Actions ---
        $('#selectAll').on('click', function() {
            $('.user-checkbox').prop('checked', this.checked);
        });

        $('#applyBulkAction').on('click', function() {
            const action = $('#bulk_action_type').val();
            const selectedUsers = $('.user-checkbox:checked').length;

            if (!action) {
                Swal.fire('No Action', 'Please select a bulk action to perform.', 'warning');
                return;
            }
            if (selectedUsers === 0) {
                Swal.fire('No Users', 'Please select at least one user.', 'warning');
                return;
            }

            let confirmText = `You are about to ${action} ${selectedUsers} user(s). Are you sure?`;
            if (action === 'delete') {
                confirmText = "This will permanently delete the selected users. This action cannot be undone!";
            }
            
            Swal.fire({
                title: 'Confirm Bulk Action',
                text: confirmText,
                icon: action === 'delete' ? 'warning' : 'info',
                showCancelButton: true,
                confirmButtonColor: action === 'delete' ? '#d33' : '#3085d6',
                confirmButtonText: 'Yes, proceed!',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#bulkActionForm').submit();
                }
            });
        });
    });

    // --- Special confirmation for single delete via dropdown ---
    function confirmBulkDelete(userId) {
        Swal.fire({
            title: 'Are you sure?',
            text: "This user will be permanently deleted. This action cannot be undone!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                // Use the bulk action form to delete a single user
                $('.user-checkbox').prop('checked', false); // Uncheck all
                $(`input.user-checkbox[value='${userId}']`).prop('checked', true); // Check just this one
                $('#bulk_action_type').val('delete');
                $('#bulkActionForm').submit();
            }
        });
    }
    </script>
</body>
</html>