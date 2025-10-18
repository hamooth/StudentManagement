<?php
require_once '../include/config.php';

$userType = $_SESSION['user_type'];
$fullName = $_SESSION['full_name'];

// Get report type or default to student summary
$reportType = isset($_GET['type']) ? $_GET['type'] : 'students';

// Date range filtering with validation
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');

// Validate date range
if (!strtotime($startDate) || !strtotime($endDate) || $startDate > $endDate) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-t');
}

// Function to safely execute queries
function executeQuery($conn, $sql, $params = []) {
    try {
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            throw new Exception("Failed to prepare statement: " . implode(" ", $conn->errorInfo()));
        }
        
        $success = $stmt->execute($params);
        if ($success === false) {
            throw new Exception("Failed to execute statement: " . implode(" ", $stmt->errorInfo()));
        }
        
        return $stmt;
    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

// Get summary data based on report type
switch ($reportType) {
    case 'payments':
        // Payment summary report
        $stmt = executeQuery($conn, "
            SELECT 
                DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
                COUNT(p.payment_id) AS payment_count,
                SUM(p.amount) AS total_amount,
                c.course_name,
                b.branch_name
            FROM fee_payments p
            JOIN students s ON p.student_id = s.student_id
            LEFT JOIN courses c ON s.course_id = c.course_id
            LEFT JOIN branches b ON s.branch_id = b.branch_id
            WHERE p.payment_date BETWEEN :start_date AND :end_date
            GROUP BY month, c.course_name, b.branch_name
            ORDER BY month DESC, c.course_name
        ", [':start_date' => $startDate, ':end_date' => $endDate]);
        
        $reportData = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $reportTitle = "Fee Payments Summary";
        break;

    case 'students':
        // Student summary report with more details
        $stmt = executeQuery($conn, "
            SELECT 
                c.course_name,
                b.branch_name,
                COUNT(s.student_id) AS student_count,
                SUM(CASE WHEN s.gender = 'Male' THEN 1 ELSE 0 END) AS male_count,
                SUM(CASE WHEN s.gender = 'Female' THEN 1 ELSE 0 END) AS female_count,
                SUM(CASE WHEN s.status = 'Active' THEN 1 ELSE 0 END) AS active_count,
                MIN(s.enrollment_date) AS first_enrollment,
                MAX(s.enrollment_date) AS last_enrollment
            FROM students s
            LEFT JOIN courses c ON s.course_id = c.course_id
            LEFT JOIN branches b ON s.branch_id = b.branch_id
            WHERE s.enrollment_date BETWEEN :start_date AND :end_date
            GROUP BY c.course_name, b.branch_name
            ORDER BY student_count DESC
        ", [':start_date' => $startDate, ':end_date' => $endDate]);
        
        $reportData = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $reportTitle = "Students Summary";
        break;

    case 'staff':
        // Staff summary report with more details
        $stmt = executeQuery($conn, "
            SELECT 
                u.user_type,
                b.branch_name,
                COUNT(u.user_id) AS staff_count,
                SUM(CASE WHEN u.is_active = 1 THEN 1 ELSE 0 END) AS active_count,
                MIN(u.created_at) AS first_joined,
                MAX(u.last_login) AS last_login
            FROM users u
            LEFT JOIN branches b ON u.branch_id = b.branch_id
            WHERE u.created_at BETWEEN :start_date AND :end_date
            GROUP BY u.user_type, b.branch_name
            ORDER BY staff_count DESC
        ", [':start_date' => $startDate, ':end_date' => $endDate]);
        
        $reportData = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $reportTitle = "Staff Summary";
        break;

    default:
        $reportData = [];
        $reportTitle = "Reports Dashboard";
        break;
}

// Get total counts for dashboard cards with current month filter
$currentMonthStart = date('Y-m-01');
$currentMonthEnd = date('Y-m-t');

// Function to safely get count
function getCount($conn, $sql, $params = []) {
    $stmt = executeQuery($conn, $sql, $params);
    return $stmt ? $stmt->fetchColumn() : 0;
}

// Get all counts
$totalStudents = getCount($conn, "SELECT COUNT(*) FROM students");
$newStudentsThisMonth = getCount($conn, 
    "SELECT COUNT(*) FROM students WHERE enrollment_date BETWEEN :start AND :end",
    [':start' => $currentMonthStart, ':end' => $currentMonthEnd]
);

$totalPayments = getCount($conn, "SELECT COUNT(*) FROM fee_payments");
$paymentsThisMonth = getCount($conn, 
    "SELECT COUNT(*) FROM fee_payments WHERE payment_date BETWEEN :start AND :end",
    [':start' => $currentMonthStart, ':end' => $currentMonthEnd]
);

$totalStaff = getCount($conn, "SELECT COUNT(*) FROM users");
$activeStaff = getCount($conn, "SELECT COUNT(*) FROM users WHERE is_active = 1");

$revenueThisMonth = getCount($conn, 
    "SELECT SUM(amount) FROM fee_payments WHERE payment_date BETWEEN :start AND :end",
    [':start' => $currentMonthStart, ':end' => $currentMonthEnd]
);

$revenueTotal = getCount($conn, "SELECT SUM(amount) FROM fee_payments");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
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

        /* Main content styles */
        .main-content {
            transition: margin-left 0.3s;
        }
        
        /* Dashboard styles */
        .summary-card {
            border-left: 4px solid #4e73df;
            transition: all 0.3s;
            height: 100%;
        }

        .summary-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        /* Improved table styles */
        .dataTables_wrapper {
            padding: 0;
        }
        
        .dataTables_scroll {
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }
        
        .report-table {
            width: 100% !important;
            margin: 0;
        }
        
        .report-table th {
            background-color: #4e73df;
            color: white;
            position: sticky;
            top: 0;
            vertical-align: middle;
            padding: 12px 15px;
        }
        
        .report-table td {
            vertical-align: middle;
            padding: 10px 15px;
        }
        
        .report-table tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        .report-table tbody tr:hover {
            background-color: #e9ecef;
        }
        
        .report-table .text-right {
            text-align: right;
        }
        
        .report-table .text-center {
            text-align: center;
        }
        
        .table-responsive {
            border-radius: 4px;
            overflow: hidden;
        }

        .nav-pills .nav-link.active {
            background-color: #4e73df;
        }

        .nav-pills .nav-link {
            color: #4e73df;
        }

        @media (max-width: 768px) {
            .date-filter {
                flex-direction: column;
            }
            
            .summary-card {
                margin-bottom: 15px;
            }
            
            .report-table th, 
            .report-table td {
                padding: 8px 10px;
                font-size: 0.9rem;
            }
            
            .dataTables_info,
            .dataTables_length,
            .dataTables_filter {
                padding: 0 10px;
            }
        }

    </style>
</head>

<body>
    <!-- Mobile Navbar -->
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Report</span>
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
    
    <!-- Sidebar Backdrop -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    
    <?php include '../include/sidebar.php'; ?>

    <div class="main-content" id="mainContent">
        <div class="container-fluid py-4">
            <!-- Summary Cards -->
            <div class="row g-4 mb-4">
                <div class="col-lg-3 col-md-6">
                    <div class="card summary-card students-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6 class="text-muted mb-1">Total Students</h6>
                                    <h3 class="mb-0"><?php echo $totalStudents; ?></h3>
                                    <small class="text-success"><?php echo $newStudentsThisMonth; ?> new this month</small>
                                </div>
                                <div class="summary-icon text-primary">
                                    <i class="fas fa-users"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6">
                    <div class="card summary-card payments-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6 class="text-muted mb-1">Total Payments</h6>
                                    <h3 class="mb-0"><?php echo $totalPayments; ?></h3>
                                    <small class="text-success"><?php echo $paymentsThisMonth; ?> this month</small>
                                </div>
                                <div class="summary-icon text-success">
                                    <i class="fas fa-receipt"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6">
                    <div class="card summary-card staff-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6 class="text-muted mb-1">Active Staff</h6>
                                    <h3 class="mb-0"><?php echo $activeStaff; ?></h3>
                                    <small class="text-muted">out of <?php echo $totalStaff; ?> total</small>
                                </div>
                                <div class="summary-icon text-warning">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6">
                    <div class="card summary-card revenue-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6 class="mb-1">Revenue (This Month)</h6>
                                    <h3 class="mb-0">LKR <?php echo number_format($revenueThisMonth ?? 0, 2); ?></h3>
                                    <small>LKR <?php echo number_format($revenueTotal ?? 0, 2); ?> total</small>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Report Navigation and Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-7">
                            <ul class="nav nav-pills">
                                <li class="nav-item">
                                    <a class="nav-link <?php echo $reportType === 'students' ? 'active' : ''; ?>" 
                                       href="?type=students&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>">
                                        <i class="fas fa-users me-1"></i> Students
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?php echo $reportType === 'payments' ? 'active' : ''; ?>" 
                                       href="?type=payments&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>">
                                        <i class="fas fa-receipt me-1"></i> Payments
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?php echo $reportType === 'staff' ? 'active' : ''; ?>" 
                                       href="?type=staff&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>">
                                        <i class="fas fa-user-tie me-1"></i> Staff
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="col-lg-5">
                            <form method="GET" class="d-flex align-items-center gap-2">
                                <input type="hidden" name="type" value="<?php echo htmlspecialchars($reportType); ?>">
                                <input type="date" class="form-control form-control-sm" name="start_date" 
                                       value="<?php echo htmlspecialchars($startDate); ?>">
                                <span>to</span>
                                <input type="date" class="form-control form-control-sm" name="end_date" 
                                       value="<?php echo htmlspecialchars($endDate); ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-filter"></i> Go
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Report Content -->
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><?php echo htmlspecialchars($reportTitle); ?></h5>
                    <span class="badge bg-light text-dark">
                        Date Range: <?php echo date('M d, Y', strtotime($startDate)); ?> to <?php echo date('M d, Y', strtotime($endDate)); ?>
                    </span>
                </div>
                <div class="card-body">
                    <?php if (!empty($reportData)): ?>
                        <!-- Chart Area -->
                        <div class="mb-4" style="height: 300px; position: relative;">
                            <canvas id="reportChart"></canvas>
                        </div>
                        
                        <!-- Interactive Table Area -->
                        <div class="table-responsive">
                            <table id="reportTable" class="table table-striped table-bordered report-table" style="width:100%">
                                <thead>
                                    <tr>
                                        <?php if ($reportType === 'payments'): ?>
                                            <th>Month</th>
                                            <th>Course</th>
                                            <th>Branch</th>
                                            <th class="text-center">Payments</th>
                                            <th class="text-right">Total Amount (LKR)</th>
                                        <?php elseif ($reportType === 'students'): ?>
                                            <th>Course</th>
                                            <th>Branch</th>
                                            <th class="text-center">Total</th>
                                            <th class="text-center">Male</th>
                                            <th class="text-center">Female</th>
                                            <th class="text-center">Active</th>
                                        <?php elseif ($reportType === 'staff'): ?>
                                            <th>Role</th>
                                            <th>Branch</th>
                                            <th class="text-center">Total</th>
                                            <th class="text-center">Active</th>
                                            <th>Last Login</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reportData as $row): ?>
                                        <tr>
                                            <?php if ($reportType === 'payments'): ?>
                                                <td><?php echo date('F Y', strtotime($row['month'] . '-01')); ?></td>
                                                <td><?php echo htmlspecialchars($row['course_name'] ?? 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($row['branch_name'] ?? 'N/A'); ?></td>
                                                <td class="text-center"><?php echo $row['payment_count']; ?></td>
                                                <td class="text-right"><?php echo number_format($row['total_amount'], 2); ?></td>
                                            <?php elseif ($reportType === 'students'): ?>
                                                <td><?php echo htmlspecialchars($row['course_name'] ?? 'Not Enrolled'); ?></td>
                                                <td><?php echo htmlspecialchars($row['branch_name'] ?? 'N/A'); ?></td>
                                                <td class="text-center"><?php echo $row['student_count']; ?></td>
                                                <td class="text-center"><?php echo $row['male_count']; ?></td>
                                                <td class="text-center"><?php echo $row['female_count']; ?></td>
                                                <td class="text-center"><?php echo $row['active_count']; ?></td>
                                            <?php elseif ($reportType === 'staff'): ?>
                                                <td><?php echo ucfirst(htmlspecialchars($row['user_type'])); ?></td>
                                                <td><?php echo htmlspecialchars($row['branch_name'] ?? 'N/A'); ?></td>
                                                <td class="text-center"><?php echo $row['staff_count']; ?></td>
                                                <td class="text-center"><?php echo $row['active_count']; ?></td>
                                                <td><?php echo $row['last_login'] ? date('M d, Y, g:i a', strtotime($row['last_login'])) : 'Never'; ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <?php if ($reportType === 'payments'): ?>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3" class="text-right">Total:</th>
                                            <th class="text-center"><?php echo array_sum(array_column($reportData, 'payment_count')); ?></th>
                                            <th class="text-right"><?php echo number_format(array_sum(array_column($reportData, 'total_amount')), 2); ?></th>
                                        </tr>
                                    </tfoot>
                                <?php endif; ?>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-chart-pie fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No Data Available</h5>
                            <p class="text-muted">There is no data to display for the selected report and date range.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php require("../include/footer.php"); ?>

    <!-- JavaScript Libraries -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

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

        // Initialize DataTable with export buttons
        $('#reportTable').DataTable({
            dom: "<'row'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>>" +
                 "<'row'<'col-sm-12'tr>>" +
                 "<'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>" +
                 "<'row'<'col-sm-12 mt-3'B>>",
            buttons: [
                {
                    extend: 'copy',
                    className: 'btn btn-sm btn-outline-secondary',
                    text: '<i class="fas fa-copy"></i> Copy'
                },
                {
                    extend: 'csv',
                    className: 'btn btn-sm btn-outline-primary',
                    text: '<i class="fas fa-file-csv"></i> CSV'
                },
                {
                    extend: 'excel',
                    className: 'btn btn-sm btn-outline-success',
                    text: '<i class="fas fa-file-excel"></i> Excel'
                },
                {
                    extend: 'pdf',
                    className: 'btn btn-sm btn-outline-danger',
                    text: '<i class="fas fa-file-pdf"></i> PDF'
                },
                {
                    extend: 'print',
                    className: 'btn btn-sm btn-outline-info',
                    text: '<i class="fas fa-print"></i> Print'
                }
            ],
            responsive: true,
            order: [],
            language: {
                search: "_INPUT_",
                searchPlaceholder: "Search...",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ entries",
                infoEmpty: "Showing 0 to 0 of 0 entries",
                infoFiltered: "(filtered from _MAX_ total entries)",
                zeroRecords: "No matching records found",
                paginate: {
                    first: "First",
                    last: "Last",
                    next: "Next",
                    previous: "Previous"
                }
            },
            initComplete: function() {
                $('.dataTables_filter input').addClass('form-control form-control-sm');
                $('.dataTables_length select').addClass('form-select form-select-sm');
            }
        });

        // Initialize Chart
        const ctx = document.getElementById('reportChart');
        if (ctx) {
            const reportType = '<?php echo $reportType; ?>';
            let chartConfig = {
                type: 'bar',
                data: { labels: [], datasets: [{ label: 'Data', data: [], backgroundColor: [], borderColor: [], borderWidth: 1 }] },
                options: { 
                    responsive: true, 
                    maintainAspectRatio: false, 
                    scales: { 
                        y: { 
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return reportType === 'payments' ? 'LKR ' + value.toLocaleString() : value;
                                }
                            }
                        } 
                    }, 
                    plugins: { 
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    if (label) {
                                        label += ': ';
                                    }
                                    if (reportType === 'payments') {
                                        label += 'LKR ' + context.raw.toLocaleString();
                                    } else {
                                        label += context.raw;
                                    }
                                    return label;
                                }
                            }
                        }
                    } 
                }
            };

            <?php if ($reportType === 'payments' && !empty($reportData)): ?>
                chartConfig.data.labels = <?php echo json_encode(array_column($reportData, 'month')); ?>;
                chartConfig.data.datasets[0].label = 'Total Revenue';
                chartConfig.data.datasets[0].data = <?php echo json_encode(array_column($reportData, 'total_amount')); ?>;
                chartConfig.data.datasets[0].backgroundColor = 'rgba(13, 110, 253, 0.6)';
                chartConfig.data.datasets[0].borderColor = 'rgba(13, 110, 253, 1)';
            <?php elseif ($reportType === 'students' && !empty($reportData)): ?>
                chartConfig.type = 'doughnut';
                chartConfig.options.plugins.legend.display = true;
                chartConfig.data.labels = ['Male', 'Female'];
                chartConfig.data.datasets[0].data = [<?php echo array_sum(array_column($reportData, 'male_count')); ?>, <?php echo array_sum(array_column($reportData, 'female_count')); ?>];
                chartConfig.data.datasets[0].backgroundColor = ['rgba(13, 110, 253, 0.7)', 'rgba(214, 51, 132, 0.7)'];
                chartConfig.data.datasets[0].borderColor = ['#ffffff'];
            <?php elseif ($reportType === 'staff' && !empty($reportData)): ?>
                chartConfig.type = 'pie';
                chartConfig.options.plugins.legend.display = true;
                chartConfig.data.labels = <?php echo json_encode(array_column($reportData, 'user_type')); ?>;
                chartConfig.data.datasets[0].data = <?php echo json_encode(array_column($reportData, 'staff_count')); ?>;
                chartConfig.data.datasets[0].backgroundColor = ['rgba(25, 135, 84, 0.7)', 'rgba(255, 193, 7, 0.7)', 'rgba(108, 117, 125, 0.7)'];
                chartConfig.data.datasets[0].borderColor = ['#ffffff'];
            <?php endif; ?>

            new Chart(ctx, chartConfig);
        }

        // Date validation
        const startDateInput = document.querySelector('input[name="start_date"]');
        const endDateInput = document.querySelector('input[name="end_date"]');
        const today = new Date().toISOString().split('T')[0];
        
        startDateInput.max = today;
        endDateInput.max = today;

        [startDateInput, endDateInput].forEach(input => {
            input.addEventListener('change', function() {
                if (startDateInput.value && endDateInput.value && startDateInput.value > endDateInput.value) {
                    alert('Start date cannot be after end date');
                    this.value = '';
                }
            });
        });
    });
    </script>
</body>
</html>