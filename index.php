<?php
require_once 'include/config.php';

// Get counts for dashboard cards
$studentCount = $conn->query("SELECT COUNT(*) FROM students")->fetchColumn();
$paymentCount = $conn->query("SELECT COUNT(*) FROM fee_payments")->fetchColumn();
$courseCount = $conn->query("SELECT COUNT(*) FROM courses")->fetchColumn();
$branchCount = $conn->query("SELECT COUNT(*) FROM branches")->fetchColumn();
$staffCount = $conn->query("SELECT COUNT(*) FROM users WHERE user_type = 'staff'")->fetchColumn();
$departmentCount = $conn->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$lectureCount = $conn->query("SELECT COUNT(*) FROM lectures")->fetchColumn();

$stats['total_payments'] = $conn->query("SELECT COUNT(*) FROM fee_payments")->fetchColumn();




// FIX 1: Set the timezone to ensure the greeting is correct for your region.
date_default_timezone_set('Asia/Colombo');

// Dynamic Greeting based on local time
$hour = date('H');
$greeting = ($hour < 12) ? "Good Morning" : (($hour < 18) ? "Good Afternoon" : "Good Evening");
?>
<!DOCTYPE html>
<html lang="en">
   

<head>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <title>Dashboard | Student Management System</title>
    <?php require("include/head.php"); ?>
    <style>
        /* Navigation Styles */
        .navbar-mobile {
            position: sticky;
            top: 0;
            z-index: 1020;
            padding: 0.75rem 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .sidebar-toggler {
            background: transparent;
            border: none;
            font-size: 1.25rem;
            color: #495057;
        }
        
        /* Welcome Card */
        .welcome-card {
            background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
            border: none;
            border-radius: 12px;
            overflow: hidden;
        }
        
        /* Stat Cards */
        .stat-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
            border-radius: 10px;
            overflow: hidden;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .stat-card .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            opacity: 0.8;
        }

        .stat-card:nth-child(1) .card-icon {
            background-color: rgba(110, 142, 251, 0.1);
          
        }

        .stat-card:nth-child(2) .card-icon {
            background-color: rgba(39, 174, 96, 0.1);
            color: #27ae60;
        }

        .stat-card:nth-child(3) .card-icon {
            background-color: rgba(242, 153, 74, 0.1);
            color: #f2994a;
        }

        .stat-card:nth-child(4) .card-icon {
            background-color: rgba(235, 87, 87, 0.1);
            color: #eb5757;
        }

        .stat-card:nth-child(5) .card-icon {
            background-color: rgba(155, 81, 224, 0.1);
            color: #9b51e0;
        }

        .stat-card:nth-child(6) .card-icon {
            background-color: rgba(47, 128, 237, 0.1);
            color: #2f80ed;
        }

        /* Activity Cards */
        .activity-card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            height: 100%;
        }

        .activity-card .card-header {
            background-color: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
            padding: 1rem 1.5rem;
        }

        .badge-date {
            background-color: #f8f9fa;
            color: #6c757d;
            font-weight: normal;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
        }

        /* Empty State */
        .empty-state {
            padding: 2rem;
            text-align: center;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        /* Floating Button */
        .floating-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 4px 20px rgba(67, 97, 238, 0.3);
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 1000;
            border: none;
        }

        .floating-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 25px rgba(67, 97, 238, 0.4);
        }

        /* Animations */
        .animate-slide-up {
            animation: slideUp 0.5s ease forwards;
            opacity: 0;
            transform: translateY(20px);
        }

        .animate-slide-up.delay-1 {
            animation-delay: 0.1s;
        }

        .animate-slide-up.delay-2 {
            animation-delay: 0.2s;
        }

        .animate-slide-up.delay-3 {
            animation-delay: 0.3s;
        }

        .animate-slide-up.delay-4 {
            animation-delay: 0.4s;
        }

        @keyframes slideUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .currency {
            font-family: 'Courier New', monospace;
            font-weight: bold;
        }
        
        /* Responsive Adjustments */
        @media (max-width: 992px) {
            .stat-card .card-icon {
                width: 40px;
                height: 40px;
                font-size: 1.25rem;
            }
            
            .activity-card .card-header {
                padding: 0.75rem 1rem;
            }
        }
        
        @media (max-width: 768px) {
            .welcome-card .col-md-8 {
                margin-bottom: 1rem;
            }
            
            .welcome-card .col-md-4 {
                text-align: center !important;
            }
            
            .stat-card {
                margin-bottom: 1rem;
            }
        }
        
        @media (max-width: 576px) {
            .navbar-brand {
                font-size: 1rem;
            }
            
            .welcome-card h3 {
                font-size: 1.25rem;
            }
            
            .stat-card .card-icon {
                width: 36px;
                height: 36px;
                font-size: 1rem;
            }
        }
    </style>
</head>

<body>
    <?php include 'include/sidebar.php'; ?>

    <!-- Mobile Navigation -->
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Dashboard</span>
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
        <div class="container-fluid py-3">
            <!-- Welcome Card -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card welcome-card animate__animated animate__fadeIn">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h3 class="card-title text-white"><?php echo $greeting; ?>, <?php echo $fullName; ?>!</h3>
                                    <p class="card-text text-white-50">Here's what's happening with your institution today.</p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <i class="fas fa-graduation-cap fa-4x opacity-25"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <!-- <pre>
                <?php var_dump($_SESSION); ?>
            </pre> -->

            <!-- Stats Cards -->
            <div class="row">
                <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                    <div class="card stat-card animate-slide-up">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-subtitle mb-2 text-muted">Total Students</h6>
                                    <h3 class="mb-0"><?php echo $studentCount; ?></h3>
                                    <small class="text-muted"><?php echo date('M Y'); ?></small>
                                </div>
                                <div class="card-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                    <div class="card stat-card animate-slide-up">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-subtitle mb-2 text-muted">Total Lectures</h6>
                                    <h3 class="mb-0"><?php echo $lectureCount; ?></h3>
                                    <small class="text-muted"><?php echo date('M Y'); ?></small>
                                </div>
                                <div class="card-icon">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                    <div class="card stat-card animate-slide-up delay-1">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-subtitle mb-2 text-muted">Total Payment Count</h6>
                                    <h3 class="mb-0"> <?php echo number_format($paymentCount); ?></h3>
                                    <small class="text-muted">All time</small>
                                </div>
                                <div class="card-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (isAdmin()) : ?>
                    <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                        <div class="card stat-card animate-slide-up delay-2">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-subtitle mb-2 text-muted">Total Courses</h6>
                                        <h3 class="mb-0"><?php echo $courseCount; ?></h3>
                                        <small class="text-muted">Active programs</small>
                                    </div>
                                    <div class="card-icon">
                                        <i class="fas fa-book"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                        <div class="card stat-card animate-slide-up delay-2">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-subtitle mb-2 text-muted">Total Departments</h6>
                                        <h3 class="mb-0"><?php echo $branchCount; ?></h3>
                                        <small class="text-muted">Active departments</small>
                                    </div>
                                    <div class="card-icon">
                                        <i class="fas fa-cog"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-lg-6 col-md-6 mt-3">
                        <div class="card stat-card animate-slide-up delay-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-subtitle mb-2 text-muted">Total Branches</h6>
                                        <h3 class="mb-0"><?php echo $departmentCount; ?></h3>
                                        <small class="text-muted">Locations</small>
                                    </div>
                                    <div class="card-icon">
                                        <i class="fas fa-building"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Activity Section -->
            <div class="row mt-4">
                <!-- Recent Students -->
                <div class="col-xl-6 col-lg-12 mt-3">
                    <div class="card activity-card animate-slide-up delay-1">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-users me-2"></i> Recent Students</span>
                            <a href="./Student/students.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <?php
                            $stmt = $conn->query("SELECT s.student_id, s.first_name, s.last_name, c.course_name, s.enrollment_date, s.student_code
                                                 FROM students s 
                                                 JOIN courses c ON s.course_id = c.course_id 
                                                 ORDER BY s.enrollment_date DESC LIMIT 5");
                            $recentStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            if (count($recentStudents) > 0) : ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Adm No</th>
                                                <th>Name</th>
                                                <th>Course</th>
                                                <th>Enrolled</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentStudents as $student) : ?>
                                                <tr class="animate-fade-in">
                                                    <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                                                    <td><?php echo htmlspecialchars($student['first_name']) . ' ' . htmlspecialchars($student['last_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($student['course_name']); ?></td>
                                                    <td><span class="badge badge-date"><?php echo date('M d, Y', strtotime($student['enrollment_date'])); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else : ?>
                                <div class="empty-state">
                                    <i class="fas fa-user-graduate"></i>
                                    <p>No students found</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Payments -->
                <div class="col-xl-6 col-lg-12 mt-3">
                    <div class="card activity-card animate-slide-up delay-2">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-money-bill-wave me-2"></i> Recent Payments</span>
                            <a href="./Payment/payments.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <?php
                            $stmt = $conn->query("SELECT p.payment_id, p.amount, p.payment_date, 
                                                 CONCAT(s.first_name, ' ', s.last_name) as student_name,
                                                 s.student_code
                                                 FROM fee_payments p
                                                 JOIN students s ON p.student_id = s.student_id
                                                 ORDER BY p.payment_date DESC LIMIT 5");
                            $recentPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            if (count($recentPayments) > 0) : ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Adm No</th>
                                                <th>Student</th>
                                                <th>Amount</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentPayments as $payment) : ?>
                                                <tr class="animate-fade-in">
                                                    <td><?php echo htmlspecialchars($payment['student_code']); ?></td>
                                                    <td><?php echo htmlspecialchars($payment['student_name']); ?></td>
                                                    <td class="currency">LKR <?php echo number_format($payment['amount'], 2); ?></td>
                                                    <td><span class="badge badge-date"><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else : ?>
                                <div class="empty-state">
                                    <i class="fas fa-money-bill-alt"></i>
                                    <p>No payments found</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (isAdmin()) : ?>
                    <!-- Recent Staff -->
                    <div class="col-xl-6 col-lg-12 mt-3">
                        <div class="card activity-card animate-slide-up delay-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-user-tie me-2"></i> Recent Staff</span>
                                <a href="./Staff/staff.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body p-0">
                                <?php
                                $stmt = $conn->query("SELECT u.user_id, u.full_name, u.user_type, u.created_at,  b.branch_name
                                                     FROM users u
                                                     JOIN branches b ON u.branch_id = b.branch_id
                                                     ORDER BY u.created_at DESC LIMIT 5");
                                $recentStaff = $stmt->fetchAll(PDO::FETCH_ASSOC);

                                if (count($recentStaff) > 0) : ?>
                                    <div class="table-responsive">  
                                        <table class="table table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>User ID</th>
                                                    <th>Name</th>
                                                    <th>Position</th>
                                                    <th>Branch</th>
                                                    <th>Joined</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentStaff as $staff) : ?>
                                                    <tr class="animate-fade-in">
                                                        <td><?php echo htmlspecialchars($staff['user_id']); ?></td>
                                                        <td><?php echo htmlspecialchars($staff['full_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($staff['user_type']); ?></td>
                                                        <td><?php echo htmlspecialchars($staff['branch_name']); ?></td>
                                                        <td><span class="badge badge-date"><?php echo date('M d, Y', strtotime($staff['created_at'])); ?></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else : ?>
                                    <div class="empty-state">
                                        <i class="fas fa-user-tie"></i>
                                        <p>No staff members found</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Departments -->
                    <div class="col-xl-6 col-lg-12 mt-3">
                        <div class="card activity-card animate-slide-up delay-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-building me-2"></i> Recent Departments</span>
                                <a href="./Departments/department.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body p-0">
                                <?php
                                $stmt = $conn->query("SELECT department_id, department_name, location, created_at 
                                                     FROM departments
                                                     ORDER BY created_at DESC LIMIT 5");
                                $recentDepartments = $stmt->fetchAll(PDO::FETCH_ASSOC);

                                if (count($recentDepartments) > 0) : ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Branch Name</th>
                                                    <th>Location</th>
                                                    <th>Added</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentDepartments as $department) : ?>
                                                    <tr class="animate-fade-in">
                                                        <td><?php echo htmlspecialchars($department['department_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($department['location']); ?></td>
                                                        <td><span class="badge badge-date"><?php echo date('M d, Y', strtotime($department['created_at'])); ?></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else : ?>
                                    <div class="empty-state">
                                        <i class="fas fa-building"></i>
                                        <p>No branches found</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        
    </div>
    

    <?php if (isAdmin() || $userType === 'staff') : ?>
        <div class="floating-btn" id="floatingBtn" data-bs-toggle="modal" data-bs-target="#quickActionModal">
            <i class="fas fa-plus"></i>
        </div>

        <!-- Quick Action Modal -->
        <div class="modal fade" id="quickActionModal" tabindex="-1" aria-labelledby="quickActionModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="quickActionModalLabel">Quick Actions</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <a href="./lectures/lectures.php" class="btn btn-primary w-100 py-3">
                                    <i class="fas fa-chalkboard-teacher"></i> Add Lectures
                                </a>
                            </div>
                            <div class="col-md-6 mb-3">
                                <a href="./Student/student_form.php" class="btn btn-primary w-100 py-3">
                                    <i class="fas fa-user-plus me-2"></i> Add Student
                                </a>
                            </div>
                            <div class="col-md-6 mb-3">
                                <a href="./Payment/payments.php" class="btn btn-success w-100 py-3">
                                    <i class="fas fa-money-bill-wave me-2"></i> Record Payment
                                </a>
                            </div>
                            <?php if (isAdmin()) : ?>
                                
                                <div class="col-md-6 mb-3">
                                    <a href="./Departments/department.php" class="btn btn-secondary w-100 py-3">
                                        <i class="fas fa-building me-2"></i> Add Department
                                    </a>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <a href="./Staff/staff.php" class="btn btn-info w-100 py-3">
                                        <i class="fas fa-user-tie me-2"></i> Add Staff
                                    </a>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <a href="./Branch/branches.php" class="btn btn-warning w-100 py-3">
                                        <i class="fas fa-sitemap fa-fw"></i> Add Branch
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>

        <?php require("include/footer.php"); ?>
        
    <?php endif; ?>

    

    <?php require("include/bottom.php"); ?>
    
    <script>
        // Mobile sidebar toggle
        document.getElementById('sidebarToggler').addEventListener('click', function() {
            document.body.classList.toggle('sidebar-toggled');
        });

        // Animation trigger
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.animate-slide-up');
            cards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
            });
        });
    </script>
</body>
</html>