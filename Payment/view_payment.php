<?php
require_once '../include/config.php';

// --- SECURITY & SETUP ---
if (!isLoggedIn()) { 
    header("Location: " . $path . "/index.php"); 
    exit(); 
}
if (!isset($_GET['payment_id']) || empty($_GET['payment_id'])) { 
    header("Location: payments.php"); 
    exit(); 
}

$paymentId = $_GET['payment_id'];

// --- DATA FETCHING ---
try {
    // Main payment data
    $stmt = $conn->prepare("
        SELECT 
            p.payment_id, p.payment_code, p.student_id, p.amount, 
            p.payment_date, p.due_date, p.payment_method, p.bank_name, 
            p.bank_reference, p.receipt_number, p.received_by, p.status, 
            p.notes, p.created_at, p.updated_at, p.additional_fees,
            p.admission_fee, p.t_shirt, p.id_card, p.record_book, 
            p.batch, p.uniform, p.certificate, p.capping, p.watch, p.nic_no,
            s.first_name, s.last_name, s.student_code, s.email as student_email,
            u.full_name as received_by_name
        FROM fee_payments p
        JOIN students s ON p.student_id = s.student_id
        JOIN users u ON p.received_by = u.user_id
        WHERE p.payment_id = :payment_id
    ");
    $stmt->bindParam(':payment_id', $paymentId, PDO::PARAM_INT);
    $stmt->execute();
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        $_SESSION['error'] = "Payment not found!";
        header("Location: payments.php");
        exit();
    }

    // Payment history
    $stmt = $conn->prepare("
        SELECT 
            ph.action, ph.old_values, ph.new_values, ph.created_at,
            ph.notes, u.full_name as action_by_name
        FROM payment_history ph
        JOIN users u ON ph.action_by = u.user_id
        WHERE ph.payment_id = :payment_id
        ORDER BY ph.created_at DESC
    ");
    $stmt->bindParam(':payment_id', $paymentId, PDO::PARAM_INT);
    $stmt->execute();
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Safely decode additional fees and history values
    $additionalFees = [];
    if (!empty($payment['additional_fees'])) {
        $decodedFees = json_decode($payment['additional_fees'], true);
        $additionalFees = is_array($decodedFees) ? $decodedFees : [];
    }

    // Format history data
    foreach ($history as &$event) {
        if (!empty($event['old_values'])) {
            $event['old_values'] = json_decode($event['old_values'], true);
        }
        if (!empty($event['new_values'])) {
            $event['new_values'] = json_decode($event['new_values'], true);
        }
    }

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $_SESSION['error'] = "Error fetching payment data";
    header("Location: payments.php");
    exit();
}

$pageTitle = "Payment Details - " . htmlspecialchars($payment['payment_code'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> | EduSys</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <?php include '../include/head.php'; ?>
    <style>
        .card {
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        .card-header {
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #eee;
        }
        .details-table {
            width: 100%;
        }
        .details-table td {
            padding: 8px 0;
            vertical-align: top;
        }
        .details-table td:first-child {
            font-weight: 600;
            color: #495057;
            width: 35%;
        }
        .fee-table {
            width: 100%;
        }
        .fee-table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        .fee-table td, .fee-table th {
            padding: 10px;
            border: 1px solid #eee;
        }
        .fee-table tfoot td {
            font-weight: 600;
            background-color: #f8f9fa;
        }
        .timeline {
            list-style: none;
            padding: 0;
            position: relative;
        }
        .timeline:before {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e9ecef;
            left: 20px;
            margin-left: -1.5px;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 15px;
            padding-left: 40px;
        }
        .timeline-icon {
            position: absolute;
            left: 0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #4e73df;
            color: #4e73df;
        }
        .timeline-item.updated .timeline-icon {
            border-color: #f6c23e;
            color: #f6c23e;
        }
        .history-change {
            background-color: #f8f9fa;
            border-radius: 4px;
            padding: 10px;
            margin-top: 5px;
            font-size: 14px;
        }
        .history-change strong {
            display: inline-block;
            width: 120px;
        }
        .badge {
            padding: 5px 10px;
            font-weight: 600;
        }
        .action-buttons .btn {
            margin-right: 5px;
        }
        @media print {
            .no-print {
                display: none !important;
            }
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

        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease-in-out;
            }
            .sidebar.show {
                transform: translateX(0);
            }
        }

        #sidebarBackdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1040;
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
<div class="d-flex flex-column flex-lg-row h-100">
    <?php include '../include/sidebar.php'; ?>
    <nav class="navbar navbar-light bg-light navbar-mobile d-lg-none">
            
        <button class="sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1">Students Payment</span>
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
            <!-- Alert messages container -->
            <div id="alert-container">
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['success'] ?? '') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['error'] ?? '') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
            </div>
            
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                <h2 class="h3 mb-0 text-gray-800"><i class="fas fa-file-invoice-dollar me-2"></i><?= htmlspecialchars($pageTitle) ?></h2>
                <div class="action-buttons">
                    <a href="payments.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
                    <a href="receipt.php?payment_id=<?= $paymentId ?>" target="_blank" class="btn btn-sm btn-primary"><i class="fas fa-print me-1"></i> Print Receipt</a>
                    <?php if (empty($payment['receipt_number'])): ?>
                        <button id="generateReceiptBtn" class="btn btn-sm btn-success"><i class="fas fa-file-invoice me-1"></i> Generate Receipt No</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row">
                <!-- Payment Details -->
                <div class="col-lg-8">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Payment Information</h6>
                        </div>
                        <div class="card-body">
                            <table class="details-table">
                                <tr>
                                    <td>Payment Code</td>
                                    <td><?= htmlspecialchars($payment['payment_code'] ?? '') ?></td>
                                </tr>
                                <tr>
                                    <td>Receipt Number</td>
                                    <td id="receiptNumberDisplay"><?= htmlspecialchars($payment['receipt_number'] ?? 'Not generated yet') ?></td>
                                </tr>
                                <tr>
                                    <td>Amount</td>
                                    <td>Rs. <?= number_format($payment['amount'] ?? 0, 2) ?></td>
                                </tr>
                                <tr>
                                    <td>Payment Method</td>
                                    <td><?= htmlspecialchars($payment['payment_method'] ?? '') ?></td>
                                </tr>
                                <?php if (($payment['payment_method'] ?? '') === 'Bank Transfer'): ?>
                                <tr>
                                    <td>Bank Name</td>
                                    <td><?= htmlspecialchars($payment['bank_name'] ?? 'N/A') ?></td>
                                </tr>
                                <tr>
                                    <td>Bank Reference No</td>
                                    <td><?= htmlspecialchars($payment['bank_reference'] ?? 'N/A') ?></td>
                                </tr>
                                <?php endif; ?>
                                <tr>
                                    <td>Status</td>
                                    <td>
                                        <span class="badge bg-<?= ($payment['status'] ?? '') === 'paid' ? 'success' : (($payment['status'] ?? '') === 'partial' ? 'warning' : 'danger') ?>">
                                            <?= ucfirst($payment['status'] ?? '') ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td>Payment Date</td>
                                    <td><?= !empty($payment['payment_date']) ? date('F j, Y', strtotime($payment['payment_date'])) : 'N/A' ?></td>
                                </tr>
                                <!-- <tr>
                                    <td>Due Date</td>
                                    <td><?= !empty($payment['due_date']) ? date('F j, Y', strtotime($payment['due_date'])) : 'N/A' ?></td>
                                </tr> -->
                                <tr>
                                    <td>Received By</td>
                                    <td><?= htmlspecialchars($payment['received_by_name'] ?? '') ?></td>
                                </tr>
                                <tr>
                                    <td>Created At</td>
                                    <td><?= !empty($payment['created_at']) ? date('F j, Y, h:i A', strtotime($payment['created_at'])) : 'N/A' ?></td>
                                </tr>
                                <?php if (!empty($payment['updated_at']) && $payment['updated_at'] != $payment['created_at']): ?>
                                <tr>
                                    <td>Updated At</td>
                                    <td><?= date('F j, Y, h:i A', strtotime($payment['updated_at'])) ?></td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($payment['notes'])): ?>
                                <tr>
                                    <td>Notes</td>
                                    <td><?= nl2br(htmlspecialchars($payment['notes'] ?? '')) ?></td>
                                </tr>
                                <?php endif; ?>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Fee Breakdown -->
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0"><i class="fas fa-receipt me-2"></i>Fee Breakdown</h6>
                        </div>
                        <div class="card-body">
                            <table class="table fee-table">
                                <thead>
                                    <tr>
                                        <th>Fee Component</th>
                                        <th class="text-end">Amount (Rs.) Rs. <?= number_format($payment['amount'] ?? 0, 2) ?> </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $feeComponents = [
                                        'admission_fee' => 'Admission Fee',
                                        't_shirt' => 'T-shirt',
                                        'id_card' => 'ID Card',
                                        'record_book' => 'Record Book',
                                        'batch' => 'Batch',
                                        'uniform' => 'Uniform',
                                        'certificate' => 'Certificate',
                                        'capping' => 'Capping',
                                        'watch' => 'Watch'
                                    ];
                                    
                                    foreach ($feeComponents as $field => $label): 
                                        if (!empty($payment[$field]) && $payment[$field] > 0):
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($label) ?></td>
                                        <td class="text-end"><?= number_format($payment[$field] ?? 0, 2) ?></td>
                                    </tr>
                                    <?php 
                                        endif;
                                    endforeach; 
                                    
                                    foreach ($additionalFees as $key => $value): 
                                        if (!in_array($key, array_keys($feeComponents)) && $value > 0): 
                                    ?>
                                    <tr>
                                        <td><?= ucfirst(str_replace('_', ' ', $key)) ?></td>
                                        <td class="text-end"><?= number_format($value, 2) ?></td>
                                    </tr>
                                    <?php 
                                        endif;
                                    endforeach; 
                                    ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th>Total Paid</th>
                                        <th class="text-end"><?= number_format($payment['amount'] ?? 0, 2) ?></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Student Details & History -->
                <div class="col-lg-4">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h6 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Student Details</h6>
                        </div>
                        <div class="card-body">
                            <table class="details-table">
                                <tr>
                                    <td>Name</td>
                                    <td><?= htmlspecialchars(($payment['first_name'] ?? '') . ' ' . ($payment['last_name'] ?? '')) ?></td>
                                </tr>
                                <tr>
                                    <td>Student Code</td>
                                    <td><?= htmlspecialchars($payment['student_code'] ?? '') ?></td>
                                </tr>
        
                                <tr>
                                    <td>Email</td>
                                    <td><?= htmlspecialchars($payment['student_email'] ?? 'N/A') ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Payment History -->
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0"><i class="fas fa-history me-2"></i>Payment History</h6>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($history)): ?>
                            <ul class="timeline">
                                <?php foreach ($history as $event): ?>
                                <li class="timeline-item <?= ($event['action'] ?? '') === 'updated' ? 'updated' : '' ?>">
                                    <div class="timeline-icon">
                                        <i class="fas <?= ($event['action'] ?? '') === 'created' ? 'fa-check' : (($event['action'] ?? '') === 'updated' ? 'fa-pen' : 'fa-trash') ?>"></i>
                                    </div>
                                    <strong><?= ucfirst($event['action'] ?? '') ?></strong>
                                    <p class="small text-muted mb-0">
                                        On <?= !empty($event['created_at']) ? date('M d, Y, h:i A', strtotime($event['created_at'])) : 'N/A' ?><br>
                                        By <?= htmlspecialchars($event['action_by_name'] ?? '') ?>
                                        <?php if (!empty($event['notes'])): ?>
                                            <br><?= htmlspecialchars($event['notes'] ?? '') ?>
                                        <?php endif; ?>
                                    </p>
                                    
                                    <?php if (($event['action'] ?? '') === 'updated' && is_array($event['old_values'] ?? null) && is_array($event['new_values'] ?? null)): ?>
                                    <div class="history-change mt-2">
                                        <?php foreach (($event['new_values'] ?? []) as $field => $newValue): 
                                            $oldValue = ($event['old_values'][$field] ?? '') ?? '';
                                            if ($oldValue != $newValue):
                                        ?>
                                        <div>
                                            <strong><?= ucfirst(str_replace('_', ' ', $field)) ?>:</strong>
                                            <?= htmlspecialchars($oldValue) ?> → <?= htmlspecialchars($newValue) ?>
                                        </div>
                                        <?php 
                                            endif;
                                        endforeach; 
                                        ?>
                                    </div>
                                    <?php endif; ?>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php else: ?>
                            <div class="alert alert-info mb-0">No history found for this payment.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>
<?php require("../include/footer.php"); ?>
<?php include '../include/bottom.php'; ?>
<script>

$(function() {
    'use strict';
    $('#sidebarToggler').on('click', () => $('.sidebar').toggleClass('collapsed'));
    
    // Generate receipt number
    $('#generateReceiptBtn').on('click', function() {
        if (confirm('Are you sure you want to generate a receipt number for this payment?')) {
            $.ajax({
                url: 'generate_receipt.php',
                type: 'POST',
                data: { payment_id: <?= $paymentId ?> },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#receiptNumberDisplay').text(response.receipt_number);
                        $('#generateReceiptBtn').remove();
                        alert('Receipt number generated successfully!');
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function() {
                    alert('Error generating receipt number. Please try again.');
                }
            });
        }
    });
});
</script>
</body>
</html>