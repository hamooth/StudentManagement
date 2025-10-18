<?php

$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

?>


<div class="sidebar" id="sidebar">
<?php

// Get current user details for the sidebar
$userId = $_SESSION['user_id'];
$userType = $_SESSION['user_type'];



// --- Smarter Active Page Logic ---
$currentPage = basename($_SERVER['PHP_SELF']);

// Define which pages belong to which dropdown menu
$studentPages = ['students.php', 'student_form.php', 'attendance.php', 'student_profile.php'];
$coursePages = ['courses.php', 'course_form.php', 'course_enrollment.php'];

// Determine if the current page is in one of the dropdown groups
$isStudentPageActive = in_array($currentPage, $studentPages);
$isCoursePageActive = in_array($currentPage, $coursePages);

// --- Fetch User Profile Picture ---
$profilePicture = null;
try {
    $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = :user_id");
    $stmt->execute([':user_id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && !empty($user['profile_picture'])) {
        $profilePicture = $user['profile_picture'];
    }
} catch (PDOException $e) {
    //
}



try {
    $branchId = (int)$_SESSION['branch_id'];

    $branches_stmt = $conn->query("
        SELECT branch_id, branch_name, logo 
        FROM branches 
        WHERE branch_id = {$branchId}
        ORDER BY branch_name ASC
    ");
    $Branch = $branches_stmt->fetch(PDO::FETCH_ASSOC); // fetch single row
} catch (PDOException $e) {
    $_SESSION['error'] = "Database Error: Could not fetch Branch. " . $e->getMessage();
    $Branch = null;
}



$DepartmentName = "Unknown Department";
$DepartmentDetails = [];
try {
    if (isset($_SESSION['department_id'])) {
        $stmt = $conn->prepare("SELECT department_name, location, contact_person, contact_phone, email, 
                               DATE_FORMAT(established_date, '%Y-%m-%d') as established_date, status 
                               FROM departments WHERE department_id = ?");
        $stmt->execute([$_SESSION['department_id']]);
        $departmentDetails = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($departmentDetails && !empty($departmentDetails['department_name'])) {
            $DepartmentName = $departmentDetails['department_name'];
        }   
    }
} catch (PDOException $e) {
    error_log("Faculty info error: " . $e->getMessage());
}









// Define paths for convenience
$indexpage =  $path . "/index.php";
$branchpage = $path . "/Branch/branches.php";
$allstudentspage = $path . "/Student/students.php";
$lecturepage = $path . "/lectures/lectures.php";
$attendancepage = $path . "/Attendance/attendance.php";
$coursespage = $path . "/Course/courses.php";
$course_enrollmentpage = $path . "/Course/course_enrollment.php";
$paymentspage = $path . "/Payment/payments.php";
$departmentspage = $path . "/Departments/department.php";
$staffpage = $path . "/Staff/staff.php";
$reports = $path . "/Reports/reports.php";
$profilepage = $path . "/profile.php";
$logoutpage = $path . "/Login/logout.php";

?>





<style>
    /* === Responsive Sidebar & Main Content === */
:root {
    --sidebar-width: 260px;
    --sidebar-bg: #713d9bff; /* Dark blue-gray */
    --sidebar-text-color: #ecf0f1;
    --sidebar-active-bg: #713d9bff;
    --sidebar-active-link: #ffffff;
    --sidebar-hover-bg: #713d9bff;
}

body {
    background-color: #f4f7f6;
    transition: margin-left 0.3s ease;
}

.sidebar {
    width: var(--sidebar-width);
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    z-index: 1100;
    background-color: var(--sidebar-bg);
    color: var(--sidebar-text-color);
    display: flex;
    flex-direction: column;
    transition: transform 0.3s ease-in-out;
}

.sidebar-content {
    padding: 1rem;
    overflow-y: auto;
    flex-grow: 1;
}

.sidebar-header {
    margin-bottom: 1rem;
}

.sidebar-logo-link {
    display: flex;
    align-items: center;
    text-decoration: none;
    color: var(--sidebar-text-color);
}

.sidebar-logo {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    margin-right: 1rem;
}

.sidebar-title h4 {
    font-weight: 600;
    margin-bottom: 0;
}

.sidebar-title small {
    font-size: smaller;
    color: rgba(255, 255, 255, 0.6);
}

.sidebar-divider {
    border-top: 1px solid rgba(255, 255, 255, 0.15);
}

/* User Profile Section */
.user-profile {
    display: flex;
    align-items: center;
    padding: 0.5rem 0;
}

.user-avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background-color: var(--sidebar-active-bg);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1.2rem;
    margin-right: 1rem;
    color: var(--sidebar-text-color);
}

.user-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
}

.user-info h6 {
    max-width: 150px;
}

/* Navigation Links */
.sidebar .nav-link {
    color: var(--sidebar-text-color);
    padding: 0.75rem 1rem;
    display: flex;
    align-items: center;
    border-radius: 0.375rem;
    margin-bottom: 0.25rem;
    transition: background-color 0.2s, color 0.2s;
}

.sidebar .nav-link i.fa-fw {
    width: 1.25em;
    margin-right: 0.75rem;
    font-size: 1rem;
}

.sidebar .nav-link:hover {
    background-color: var(--sidebar-hover-bg);
    color: #fff;
}

.sidebar .nav-link.active {
    background-color: var(--sidebar-active-bg);
    color: var(--sidebar-active-link);
    font-weight: 600;
}

.sidebar .collapse .nav-link {
    padding-left: 3rem; /* Indent sub-menu items */
    font-size: 0.9em;
}

.sidebar .collapse .nav-link.active {
    background-color: transparent;
    color: #fff;
    font-weight: bold;
}

.sidebar-footer {
    padding: 1rem;
    flex-shrink: 0;
}

/* Main Content and Toggler */
.main-content {
    transition: margin-left 0.3s ease;
}

.sidebar-toggler {
    display: none; /* Hidden by default on large screens */
    background: none;
    border: none;
    font-size: 1.5rem;
    color: #333;
    padding: 0.5rem 1rem;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    z-index: 1099;
}

/* --- Responsive Breakpoints --- */

/* Desktop view */
@media (min-width: 992px) {
    .main-content {
        margin-left: var(--sidebar-width);
    }
}

/* Tablet and Mobile view */
@media (max-width: 991.98px) {
    .sidebar {
        transform: translateX(-100%);
    }

    .sidebar.active {
        transform: translateX(0);
        box-shadow: 0 0 20px rgba(0, 0, 0, 0.3);
    }
    
    .sidebar-overlay.active {
        display: block;
    }

    .main-content {
        margin-left: 0;
    }

    .sidebar-toggler {
        display: block; /* Show the button on small screens */
    }
}
</style>


<!-- Responsive Sidebar -->
<div class="sidebar" id="sidebar">
    <div class="sidebar-content">     
         <!-- Header -->
        <div class="sidebar-header">
            <!-- NEED TO BE CHANGED ON SERVER -->
            <div class="sidebar-logo mb-4">

                <a href="<?php echo $indexpage; ?>" class="sidebar-logo-link">
                <?php if (!empty($Branch['logo'])): ?>
                    <img src="<?php echo $path . $Branch['logo']; ?>" alt="Logo" class="sidebar-logo">
                <?php else: ?>
                    <p>No logo available</p>
                <?php endif; ?>

                <div class="sidebar-title">
                    <h3 class="mb-0"><?php echo $Branch["branch_name"]; ?></h3>
                    <small>Student Management</small>
                </div>
            </a>
            </div>
        </div>
        <hr>
        <!-- User Profile -->
        <div class="user-profile">
            <div class="user-avatar">
                <?php if ($profilePicture && file_exists('uploads/' . $profilePicture)) : ?>
                    <img src="<?php echo $path . '/uploads/' . htmlspecialchars($profilePicture); ?>" alt="User" class="user-avatar-img">
                <?php else : ?>
                    <span><?php echo strtoupper(substr($fullName, 0, 1)); ?></span>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <h6 class="mb-0 text-truncate"><?php echo htmlspecialchars($fullName); ?></h6>
                <small class="text-white-50"><?php echo ucfirst($userType); ?> - <?php echo htmlspecialchars($DepartmentName); ?></small>
               
            </div>
        </div>
        <hr>

        <!-- Navigation -->
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'index.php') ? 'active' : ''; ?>" href="<?php echo $indexpage; ?>">
                    <i class="fas fa-tachometer-alt fa-fw"></i> <span>Dashboard</span>
                </a>
            </li>
            <?php if (isAdmin()): ?> 
            
            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'department.php') ? 'active' : ''; ?>" href="<?php echo $departmentspage; ?>">
                    <i class="fas fa-building fa-fw"></i> <span>Faculty</span>
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'branches.php') ? 'active' : ''; ?>" href="<?php echo $branchpage; ?>">
                    <i class="fas fa-sitemap fa-fw"></i> <span>Branches</span>
                </a>
            </li>
            
            <?php endif; ?>

            <li class="nav-item">
                <a class="nav-link <?php echo in_array($currentPage, ['students.php', 'student_form.php', 'student_profile.php']) ? 'active' : ''; ?>" href="<?php echo $allstudentspage; ?>">
                    <i class="fas fa-users fa-fw"></i><span>Students</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'lectures.php') ? 'active' : ''; ?>" href="<?php echo $lecturepage; ?>">
                    <i class="fas fa-chalkboard-teacher fa-fw"></i><span>Lectures</span>
                </a>
            </li>


            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'attendance.php') ? 'active' : ''; ?>" href="<?php echo $attendancepage; ?>">
                    <i class="fas fa-calendar-check fa-fw"></i><span>Attendance</span>
                </a>
            </li>


            <!-- Courses Dropdown -->
            <li class="nav-item">
                <a class="nav-link <?php echo in_array($currentPage, ['courses.php', 'course_form.php']) ? 'active' : ''; ?>" href="<?php echo $coursespage; ?>">
                    <i class="fas fa-book fa-fw"></i><span>Courses</span>
                </a>
            </li>

            <!-- Other Links -->
            <li class="nav-item"><a class="nav-link <?php echo ($currentPage == 'payments.php') ? 'active' : ''; ?>" href="<?php echo $paymentspage; ?>"><i class="fas fa-money-bill-wave fa-fw"></i> <span>Fee Payments</span></a></li>
            <?php if (isAdmin()): ?>

            <li class="nav-item"><a class="nav-link <?php echo in_array($currentPage, ['staff.php', 'staff_form.php']) ? 'active' : ''; ?>" href="<?php echo $staffpage; ?>"><i class="fas fa-user-tie fa-fw"></i> <span>Staff Management</span></a></li>
            
            <li class="nav-item"><a class="nav-link <?php echo ($currentPage == 'reports.php') ? 'active' : ''; ?>" href="<?php echo $reports; ?>"><i class="fas fa-chart-bar fa-fw"></i> <span>Reports</span></a></li>
            <?php endif; ?>
        </ul>
    </div>

    <!-- Sidebar Footer -->
<div class="sidebar-footer">
        <hr class="sidebar-divider">
        <ul class="nav flex-column">
            <li class="nav-item"><a class="nav-link <?php echo ($currentPage == 'profile.php') ? 'active' : ''; ?>" href="<?php echo $profilepage; ?>"><i class="fas fa-user-circle fa-fw"></i> <span>Profile</span></a></li>
            <li class="nav-item"><a class="nav-link" href="<?php echo $logoutpage; ?>"><i class="fas fa-sign-out-alt fa-fw"></i> <span>Logout</span></a></li>
        </ul>
    </div>
</div>

<!-- Overlay for mobile view -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
    <div class="sidebar-content p-3">
        <div class=" mb-3">
            <!-- Logo Section -->
            <div class="sidebar-logo mb-3">
                <a href="<?php echo $indexpage; ?>" class="sidebar-logo-link">
                <?php if (!empty($Branch['logo'])): ?>
                    <img src="<?php echo $path . $Branch['logo']; ?>" alt="Logo" class="sidebar-logo">
                <?php else: ?>
                    <p>No logo available</p>
                <?php endif; ?>
                <div class="sidebar-title">
                    <h3 class="mb-0"><?php echo ($Branch['branch_name']); ?></h3>
                    <small>Student Management</small>
                </div>
                </a>
            </div>
        </div>
        <hr class="">
         <!-- Header -->
        <div class="d-flex align-items-center my-2">
            <div class="user-avatar me-3">
                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
            </div>
            <div>
                <h6 class="mb-0 text-truncate" style="max-width: 150px;"><?php echo htmlspecialchars($_SESSION['full_name']); ?></h6>
                <small class="text-white-50"><?php echo ucfirst($_SESSION['user_type']); ?> - <?php echo htmlspecialchars($DepartmentName); ?></small>
            </div>
        </div>
        <hr>
        <!------------------------------------ Dashboard Links --------------------->

        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>" href="<?php echo $indexpage; ?>">
                    <i class="fas fa-tachometer-alt fa-fw"></i> <span>Dashboard</span>
                </a>
            </li>
            <?php if (isAdmin()): ?> 
            
            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'department.php') ? 'active' : ''; ?>" href="<?php echo $departmentspage; ?>">
                    <i class="fas fa-building fa-fw"></i> <span>Faculty</span>
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'branches.php') ? 'active' : ''; ?>" href="<?php echo $branchpage; ?>">
                    <i class="fas fa-sitemap fa-fw"></i> <span>Branches</span>
                </a>
            </li>
            
            <?php endif; ?>
        </ul>
        <!------------------------------------ Students Links --------------------->
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo in_array($currentPage, ['students.php', 'student_form.php', 'student_profile.php']) ? 'active' : ''; ?>" href="<?php echo $allstudentspage; ?>">
                    <i class="fas fa-users fa-fw"></i><span>Students</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'lectures.php') ? 'active' : ''; ?>" href="<?php echo $lecturepage; ?>">
                    <i class="fas fa-chalkboard-teacher fa-fw"></i><span>Lectures</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($currentPage == 'attendance.php') ? 'active' : ''; ?>" href="<?php echo $attendancepage; ?>">
                    <i class="fas fa-calendar-check fa-fw"></i><span>Attendance</span>
                </a>
            </li>
        </ul>
        <!------------------------------------ Courses Links --------------------->
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo in_array($currentPage, ['courses.php', 'course_form.php']) ? 'active' : ''; ?>" href="<?php echo $coursespage; ?>">
                    <i class="fas fa-book fa-fw"></i>
                    <span>Courses</span>
                </a>
            </li>
        </ul>
        <!------------------------------------ Payments Links --------------------->
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'payments.php' ? 'active' : ''; ?>" href="<?php echo $paymentspage; ?>">
                    <i class="fas fa-money-bill-wave fa-fw"></i> <span>Fee Payments</span>
                </a>
            </li>
        </ul>
      
         <?php if (isAdmin()): ?>        
           

        <!------------------------------------ Staff Links --------------------->
        <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'staff.php' ? 'active' : ''; ?>" href="<?php echo $staffpage; ?>">
                        <i class="fas fa-user-tie fa-fw"></i> <span>Staff</span>
                    </a>
                </li>
            </ul>
        

        <!------------------------------------ Reports Links --------------------->
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>" href="<?php echo $reports; ?>">
                    <i class="fas fa-chart-bar fa-fw"></i> <span>Reports</span>
                </a>
            </li>
        </ul>
        <?php endif; ?>

    </div>

    <!-- Sidebar footer with profile and logout links -->
    <div class="sidebar-footer p-3">
        <hr class="my-2 bg-light opacity-25">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'profile.php' ? 'active' : ''; ?>" href="<?php echo $profilepage; ?>">
                    <i class="fas fa-user-circle fa-fw"></i> <span>Profile</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?php echo $logoutpage; ?>">
                    <i class="fas fa-sign-out-alt fa-fw"></i> <span>Logout</span>
                </a>
            </li>
        </ul>
    </div>
</div>