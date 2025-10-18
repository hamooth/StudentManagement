<?php
require_once '../include/config.php';

// --- SECURITY & SETUP ---
if (!isLoggedIn()) { 
    header("Location: ../Login/login.php"); 
    exit(); 
}
$userType = $_SESSION['user_type'];
$currentUserId = $_SESSION['user_id'];
$fullName = $_SESSION['full_name'];

// --- STATIC DATA ---
$banks = ['Sampath Bank', 'Commercial Bank', 'Hatton National Bank (HNB)', 'Bank of Ceylon (BOC)', 'Peoples Bank', 'Nations Trust Bank (NTB)', 'DFCC Bank', 'Other'];
$feeComponents = [
    'course_fee' => 'Course Fee', 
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

// --- HELPER FUNCTIONS ---
function generatePaymentCode(PDO $conn): string {
    $prefix = 'PMT-' . date('Ymd') . '-';
    do { 
        $code = $prefix . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)); 
        $stmt = $conn->prepare("SELECT 1 FROM fee_payments WHERE payment_code = ?"); 
        $stmt->execute([$code]); 
    } while ($stmt->fetch());
    return $code;
}

function getFeeDataFromPost(array $postData, array $feeComponents): array {
    $additionalFees = []; 
    $totalAmount = 0;
    foreach ($feeComponents as $key => $label) { 
        if (isset($postData[$key])) { 
            $value = floatval($postData[$key]); 
            $additionalFees[$key] = $value; 
            $totalAmount += $value; 
        } 
    }
    return [
        'additional_fees_json' => json_encode($additionalFees), 
        'total_amount' => $totalAmount
    ];
}

// --- AJAX ACTIONS ---
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['action']) && $_GET['action'] == 'search_students') {
        header('Content-Type: application/json');
        $searchTerm = isset($_GET['q']) ? '%' . $_GET['q'] . '%' : '%';
        $stmt = $conn->prepare("SELECT student_id as id, CONCAT(first_name, ' ', last_name, ' (', student_code, ')') as text FROM students WHERE student_code LIKE :term OR nic_no LIKE :term OR CONCAT(first_name, ' ', last_name) LIKE :term LIMIT 10");
        $stmt->bindParam(':term', $searchTerm); 
        $stmt->execute();
        echo json_encode(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit();
    }
    if (isset($_POST['action']) && $_POST['action'] == 'bulk_delete' && $userType == 'admin') {
        header('Content-Type: application/json');
        $ids = $_POST['ids'] ?? [];
        if (empty($ids)) { 
            echo json_encode(['success' => false, 'message' => 'No payments selected.']); 
            exit(); 
        }
        try {
            $conn->beginTransaction();
            
            // First delete from payment_history
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $conn->prepare("DELETE FROM payment_history WHERE payment_id IN ($placeholders)");
            $stmt->execute($ids);
            
            // Then delete from fee_payments
            $stmt = $conn->prepare("DELETE FROM fee_payments WHERE payment_id IN ($placeholders)");
            $stmt->execute($ids);
            
            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Selected payments deleted successfully.']);
        } catch (PDOException $e) { 
            $conn->rollBack();
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]); 
        }
        exit();
    }
}

// --- FORM SUBMISSION (POST) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // ADD PAYMENT
    if (isset($_POST['add_payment'])) {
        $feeData = getFeeDataFromPost($_POST, $feeComponents); 
        $amount = $feeData['total_amount'];
        
        if ($amount > 0 && !empty($_POST['student_id'])) {
            try {
                $conn->beginTransaction();
                
                // Insert payment
                $stmt = $conn->prepare("INSERT INTO fee_payments (payment_code, student_id, amount, payment_date, payment_method, bank_name, bank_reference, received_by, additional_fees, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?)");
                $stmt->execute([
                    generatePaymentCode($conn), 
                    $_POST['student_id'], 
                    $amount, 
                    $_POST['payment_date'], 
                    $_POST['payment_method'], 
                    $_POST['bank_name'] ?? null, 
                    $_POST['bank_reference'] ?? null, 
                    $currentUserId, 
                    $feeData['additional_fees_json'],
                    $_POST['notes'] ?? null
                ]);
                
                $paymentId = $conn->lastInsertId();
                
                // Generate receipt number
                $receiptNumber = 'RCPT-' . date('Ymd') . '-' . str_pad($paymentId, 5, '0', STR_PAD_LEFT);
                $stmt = $conn->prepare("UPDATE fee_payments SET receipt_number = ? WHERE payment_id = ?");
                $stmt->execute([$receiptNumber, $paymentId]);
                
                // Record in history
                $stmt = $conn->prepare("INSERT INTO payment_history (payment_id, action, new_values, action_by, notes) VALUES (?, 'created', ?, ?, ?)");
                $stmt->execute([
                    $paymentId,
                    $feeData['additional_fees_json'],
                    $currentUserId,
                    $_POST['notes'] ?? null
                ]);
                
                $conn->commit();
                $_SESSION['success'] = "Payment recorded successfully!";
                header("Location: view_payment.php?payment_id=" . $paymentId);
                exit();
            } catch (PDOException $e) { 
                $conn->rollBack();
                $_SESSION['error'] = "Error recording payment: " . $e->getMessage(); 
                error_log($e->getMessage()); 
            }
        } else { 
            $_SESSION['error'] = "Student and a non-zero amount are required."; 
        }
        header("Location: payments.php" . ($_POST['student_id'] ? '?student_id=' . $_POST['student_id'] : '')); 
        exit();
    }
    // EDIT PAYMENT (Admin)
    elseif (isset($_POST['edit_payment']) && $userType == 'admin') {
        $paymentId = $_POST['payment_id']; 
        $feeData = getFeeDataFromPost($_POST, $feeComponents); 
        $amount = $feeData['total_amount'];
        
        if ($amount > 0) {
            try {
                $conn->beginTransaction();
                
                // Get old values for history
                $stmt = $conn->prepare("SELECT additional_fees FROM fee_payments WHERE payment_id = ?");
                $stmt->execute([$paymentId]);
                $oldValues = $stmt->fetchColumn();
                
                // Update payment
                $stmt = $conn->prepare("UPDATE fee_payments SET amount=?, payment_date=?, payment_method=?, bank_name=?, bank_reference=?, additional_fees=?, updated_at=NOW(), received_by=?, notes=? WHERE payment_id=?");
                $stmt->execute([
                    $amount, 
                    $_POST['payment_date'], 
                    $_POST['payment_method'], 
                    $_POST['bank_name'] ?? null, 
                    $_POST['bank_reference'] ?? null, 
                    $feeData['additional_fees_json'], 
                    $currentUserId,
                    $_POST['notes'] ?? null,
                    $paymentId
                ]);
                
                // Record in history
                $stmt = $conn->prepare("INSERT INTO payment_history (payment_id, action, old_values, new_values, action_by, notes) VALUES (?, 'updated', ?, ?, ?, ?)");
                $stmt->execute([
                    $paymentId,
                    $oldValues,
                    $feeData['additional_fees_json'],
                    $currentUserId,
                    $_POST['notes'] ?? null
                ]);
                
                $conn->commit();
                $_SESSION['success'] = "Payment updated successfully!";
                header("Location: view_payment.php?payment_id=" . $paymentId); 
                exit();
            } catch (PDOException $e) { 
                $conn->rollBack();
                $_SESSION['error'] = "Error updating payment: " . $e->getMessage(); 
                error_log($e->getMessage()); 
            }
        } else { 
            $_SESSION['error'] = "Amount cannot be zero."; 
        }
        header("Location: payments.php?edit=" . $paymentId); 
        exit();
    }
}

// --- DATA FETCHING for page view (GET) ---
$action = $_GET['action'] ?? '';
$editId = $_GET['edit'] ?? '';
$studentId = $_GET['student_id'] ?? null;
$student = null;
$editPayment = null;

if ($studentId) {
    $studentStmt = $conn->prepare("SELECT * FROM students WHERE student_id = :student_id");
    $studentStmt->execute([':student_id' => $studentId]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);
} elseif ($editId && $userType == 'admin') {
    $editStmt = $conn->prepare("SELECT p.*, s.student_id, s.student_code, s.first_name, s.last_name, s.nic_no, s.email as student_email FROM fee_payments p JOIN students s ON p.student_id = s.student_id WHERE p.payment_id = :payment_id");
    $editStmt->execute([':payment_id' => $editId]);
    $editPayment = $editStmt->fetch(PDO::FETCH_ASSOC);
    if ($editPayment) { 
        $editPayment['additional_fees'] = json_decode($editPayment['additional_fees'], true); 
        $studentId = $editPayment['student_id']; 
        $student = [
            'student_id' => $editPayment['student_id'],
            'student_code' => $editPayment['student_code'],
            'first_name' => $editPayment['first_name'],
            'last_name' => $editPayment['last_name'],
            'nic_no' => $editPayment['nic_no'],
            'email' => $editPayment['student_email']
        ]; 
    }
}

$pageTitle = "Fee Payments";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">

    <?php include '../include/head.php'; ?>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    <style>
        .main-content { transition: margin-left .3s; } 
        .sidebar.collapsed + .main-content { margin-left: 80px; }
        .form-section-divider { 
            display: flex; 
            align-items: center; 
            text-align: center; 
            color: #6c757d; 
            margin: 2rem 0 1.5rem; 
        }
        .form-section-divider::before, 
        .form-section-divider::after { 
            content: ''; 
            flex: 1; 
            border-bottom: 1px solid #dee2e6; 
        }
        .form-section-divider:not(:empty)::before { margin-right: .5em; }
        .form-section-divider:not(:empty)::after { margin-left: .5em; }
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
        .history-change {
            background-color: #f8f9fa;
            border-radius: 4px;
            padding: 10px;
            margin-top: 5px;
        }
        .history-change strong {
            display: inline-block;
            width: 120px;
        }
        .fee-input::-webkit-inner-spin-button,
        .fee-input::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .fee-input {
            -moz-appearance: textfield;
        }
        @media print {
            body { background-color: white; }
            .sidebar, .main-content > .navbar, .page-header-actions, .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
            .container-fluid { padding: 0 !important; }
        }
        .notes-textarea {
            min-height: 100px;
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
            <div id="alert-container">
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['success']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['error']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
            </div>
            
            <?php if ($action == 'add' || $editId): ?>
            <!-- ADD/EDIT PAYMENT FORM -->
            <div class="card shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-cash-register me-2"></i><?= $editId ? 'Edit Payment' : 'Record a New Payment'; ?></h5>
                    <a href="payments.php" class="btn-close" aria-label="Close"></a>
                </div>
                <div class="card-body p-4">
                    <form method="POST" id="paymentForm" class="needs-validation" novalidate>
                        <input type="hidden" name="<?= $editId ? 'edit_payment' : 'add_payment'; ?>" value="1">
                        <?php if ($editId): ?><input type="hidden" name="payment_id" value="<?= htmlspecialchars($editId); ?>"><?php endif; ?>
                        
                        <div class="form-section-divider">Student & Date</div>
                        <div class="row g-4">
                            <div class="col-lg-6">
                                <label for="student_id" class="form-label">Student</label>
                                <select class="form-select" id="student_id" name="student_id" required <?= ($studentId || $editId) ? 'disabled' : ''; ?>></select>
                                <div class="invalid-feedback">Please select a student.</div>
                                <?php if ($studentId || $editId): ?>
                                <input type="hidden" name="student_id" value="<?= htmlspecialchars($studentId); ?>">
                                <?php endif; ?>
                            </div>
                            <div class="col-lg-6">
                                <label for="payment_date" class="form-label">Payment Date</label>
                                <input type="date" class="form-control" id="payment_date" name="payment_date" value="<?= htmlspecialchars($editPayment['payment_date'] ?? date('Y-m-d')); ?>" required>
                            </div>
                        </div>

                        <div class="form-section-divider">Payment Details</div>
                        <div class="row g-4">
                            <div class="col-md-4">
                                <label for="payment_method" class="form-label">Payment Method</label>
                                <select class="form-select" id="payment_method" name="payment_method" required>
                                    <option value="Cash" <?= ($editPayment['payment_method'] ?? 'Cash') == 'Cash' ? 'selected' : ''; ?>>Cash</option>
                                    <option value="Bank Transfer" <?= ($editPayment['payment_method'] ?? '') == 'Bank Transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                                    <option value="Credit Card" <?= ($editPayment['payment_method'] ?? '') == 'Credit Card' ? 'selected' : ''; ?>>Credit Card</option>
                                </select>
                            </div>
                            <div class="col-md-8 d-none" id="bankDetailsWrapper">
                                <div class="row g-3">
                                    <div class="col-sm-6">
                                        <label for="bank_name" class="form-label">Bank Name</label>
                                        <select class="form-select" id="bank_name" name="bank_name">
                                            <option value="" disabled selected>Select a bank...</option>
                                            <?php foreach($banks as $b): ?>
                                            <option value="<?= htmlspecialchars($b); ?>" <?= ($editPayment['bank_name'] ?? '') == $b ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($b); ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="bank_reference" class="form-label">Reference Number</label>
                                        <input type="text" class="form-control" id="bank_reference" name="bank_reference" value="<?= htmlspecialchars($editPayment['bank_reference'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section-divider">Fee Breakdown</div>
                        <div class="row">
                            <?php 
                            $editFees = $editPayment['additional_fees'] ?? []; 
                            foreach ($feeComponents as $key => $label): 
                            ?>
                            <div class="col-md-4 col-lg-3 mb-3">
                                <label for="<?= htmlspecialchars($key); ?>" class="form-label"><?= htmlspecialchars($label); ?></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rs.</span>
                                    <input type="number" step="0.01" min="0" class="form-control fee-input" 
                                           id="<?= htmlspecialchars($key); ?>" name="<?= htmlspecialchars($key); ?>" 
                                           value="<?= isset($editFees[$key]) ? number_format($editFees[$key], 2, '.', '') : '0.00'; ?>" 
                                           placeholder="0.00">
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-section-divider">Additional Information</div>
                        <div class="row g-4">
                            <div class="col-12">
                                <label for="notes" class="form-label">Notes</label>
                                <textarea class="form-control notes-textarea" id="notes" name="notes" placeholder="Any additional notes about this payment"><?= htmlspecialchars($editPayment['notes'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center">
                            <div>
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-save me-2"></i><?= $editId ? 'Update' : 'Record'; ?> Payment
                                </button>
                                <a href="payments.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                            </div>
                            <div class="text-end">
                                <h5 class="me-3 mb-0 d-inline-block">Total Amount:</h5>
                                <div id="total-amount-display" class="d-inline-block fs-4 fw-bold p-2 bg-light rounded">
                                    Rs. <?= isset($editPayment['amount']) ? number_format($editPayment['amount'], 2) : '0.00'; ?>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <!-- PAYMENTS LIST VIEW -->
            <div class="card shadow-sm">
                <div class="card-header bg-light">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h5 class="mb-0">Students Payments</h5>
                        <div class="d-flex align-items-center gap-2">
                            <a href="payments.php?action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Add New Payment</a>
                            <?php if ($userType == 'admin'): ?>
                            <button class="btn btn-danger btn-sm" id="bulkDeleteBtn" disabled><i class="fas fa-trash-alt me-1"></i> Delete Selected</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <hr>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label-sm">Filter by Date Range:</label>
                            <input type="text" id="dateRangeFilter" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Filter by Payment Method:</label>
                            <select id="paymentMethodFilter" class="form-select form-select-sm">
                                <option value="">All Methods</option>
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Credit Card">Credit Card</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-secondary btn-sm" id="filterBtn"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle" id="paymentsTable" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <?php if ($userType == 'admin'): ?>
                                    <th><input type="checkbox" id="selectAll"></th>
                                    <?php endif; ?>
                                    <th>Payment Code</th>
                                    <th>Student</th>
                                    <th>Amount</th>
                                    <th>Date</th>
                                    <th>Method</th>
                                    <th>Received By</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php require("../include/footer.php"); ?>
<?php include '../include/bottom.php'; ?>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<script>
$(function() {
    'use strict';
    // --- General Setup ---
    const userType = '<?= $userType ?>';
    $('#sidebarToggler').on('click', () => $('.sidebar').toggleClass('collapsed'));
    
    // --- DataTables and Filters (List View) ---
    if ($('#paymentsTable').length) {
        const table = $('#paymentsTable').DataTable({
            processing: true, 
            serverSide: true, 
            responsive: true,
            ajax: {
                url: 'fetch_payments.php', 
                type: 'POST',
                data: function(d) {
                    let dateRange = $('#dateRangeFilter').data('daterangepicker');
                    d.start_date = dateRange ? dateRange.startDate.format('YYYY-MM-DD') : '';
                    d.end_date = dateRange ? dateRange.endDate.format('YYYY-MM-DD') : '';
                    d.payment_method = $('#paymentMethodFilter').val();
                    d.user_type = userType;
                }
            },
            columns: [
                <?php if ($userType == 'admin'): ?>
                { 
                    data: 'payment_id', 
                    orderable: false, 
                    searchable: false, 
                    render: (data) => `<input type="checkbox" class="payment-checkbox" value="${data}">` 
                },
                <?php endif; ?>
                { data: 'payment_code' }, 
                { 
                    data: 'student',
                    render: (data, type, row) => {
                        return type === 'display' ? 
                            `<a href="payments.php?student_id=${row.student_id}">${data}</a>` : 
                            data;
                    }
                }, 
                { 
                    data: 'amount', 
                    render: (data) => `Rs. ${parseFloat(data).toFixed(2)}`
                }, 
                { 
                    data: 'payment_date', 
                    render: (data) => moment(data).format('YYYY-MM-DD')
                },
                { data: 'payment_method' }, 
                { data: 'received_by' }, 
                { 
                    data: 'payment_id', 
                    orderable: false, 
                    searchable: false, 
                    className: 'text-center',
                    render: (data, type, row) => {
                        let actions = `
                            <a href="view_payment.php?payment_id=${data}" class="btn btn-sm btn-info" title="View">
                                <i class="fas fa-eye"></i>
                            </a>`;
                        if (userType === 'admin') {
                            actions += `
                            <a href="payments.php?edit=${data}" class="btn btn-sm btn-warning ms-1" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="#" class="btn btn-sm btn-danger ms-1 delete-payment" data-id="${data}" title="Delete">
                                <i class="fas fa-trash-alt"></i>
                            </a>`;
                        }
                        return actions;
                    }
                }
            ],
            order: [[<?= $userType == 'admin' ? 1 : 0 ?>, 'desc']],
            drawCallback: function(settings) {
                $('#selectAll').prop('checked', false);
                $('#bulkDeleteBtn').prop('disabled', true);
            }
        });

        // Date range filter
        $('#dateRangeFilter').daterangepicker({
            autoUpdateInput: false,
            locale: { 
                cancelLabel: 'Clear',
                format: 'YYYY-MM-DD'
            },
            ranges: {
                'Today': [moment(), moment()],
                'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                'This Month': [moment().startOf('month'), moment().endOf('month')],
                'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
            }
        });
        
        $('#dateRangeFilter').on('apply.daterangepicker', function(ev, picker) {
            $(this).val(picker.startDate.format('YYYY-MM-DD') + ' - ' + picker.endDate.format('YYYY-MM-DD'));
            table.ajax.reload();
        });
        
        $('#dateRangeFilter').on('cancel.daterangepicker', function(ev, picker) {
            $(this).val('');
            table.ajax.reload();
        });
        
        $('#paymentMethodFilter').on('change', function() {
            table.ajax.reload();
        });
        
        $('#filterBtn').on('click', function() {
            table.ajax.reload();
        });
        
        <?php if ($userType == 'admin'): ?>
        // Bulk delete logic
        $('#selectAll').on('click', function() { 
            $('.payment-checkbox').prop('checked', this.checked).trigger('change'); 
        });
        
        $('#paymentsTable').on('change', '.payment-checkbox', function() {
            $('#bulkDeleteBtn').prop('disabled', $('.payment-checkbox:checked').length === 0);
        });
        
        $('#bulkDeleteBtn').on('click', function() {
            const ids = $('.payment-checkbox:checked').map((_, el) => $(el).val()).get();
            
            Swal.fire({ 
                title: 'Are you sure?', 
                text: `You are about to delete ${ids.length} payment(s). This cannot be undone!`, 
                icon: 'warning', 
                showCancelButton: true, 
                confirmButtonColor: '#d33', 
                confirmButtonText: 'Yes, delete them!'
            }).then(result => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: 'payments.php',
                        type: 'POST',
                        data: { 
                            action: 'bulk_delete', 
                            ids: ids 
                        },
                        dataType: 'json',
                        success: function(res) {
                            if (res.success) {
                                Swal.fire('Deleted!', res.message, 'success');
                                table.ajax.reload(null, false);
                            } else {
                                Swal.fire('Error!', res.message, 'error');
                            }
                        },
                        error: function(xhr, status, error) {
                            Swal.fire('Error!', 'An error occurred while processing your request.', 'error');
                            console.error(error);
                        }
                    });
                }
            });
        });
        
        // Single delete
        $('#paymentsTable').on('click', '.delete-payment', function(e) {
            e.preventDefault();
            const id = $(this).data('id');
            
            Swal.fire({ 
                title: 'Are you sure?', 
                text: "You won't be able to revert this!", 
                icon: 'warning', 
                showCancelButton: true, 
                confirmButtonColor: '#d33', 
                confirmButtonText: 'Yes, delete it!'
            }).then(result => { 
                if (result.isConfirmed) { 
                    $.ajax({
                        url: 'payments.php',
                        type: 'POST',
                        data: { 
                            action: 'bulk_delete', 
                            ids: [id] 
                        },
                        dataType: 'json',
                        success: function(res) {
                            if (res.success) {
                                Swal.fire('Deleted!', res.message, 'success');
                                table.ajax.reload(null, false);
                            } else {
                                Swal.fire('Error!', res.message, 'error');
                            }
                        },
                        error: function(xhr, status, error) {
                            Swal.fire('Error!', 'An error occurred while processing your request.', 'error');
                            console.error(error);
                        }
                    });
                } 
            });
        });
        <?php endif; ?>
    }

    // --- Form Logic (Add/Edit View) ---
    if ($('#paymentForm').length) {
        // Select2 Student Search
        $('#student_id').select2({
            theme: 'bootstrap-5', 
            placeholder: 'Search by ID, NIC or Name...', 
            allowClear: true,
            ajax: { 
                url: 'payments.php?action=search_students', 
                dataType: 'json', 
                delay: 250, 
                data: params => ({ q: params.term }), 
                processResults: data => ({ results: data.results }), 
                cache: true 
            }
        });
        
        <?php if ($studentId || $editId): ?>
        var studentOption = new Option(
            '<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name'] . ' (' . $student['student_code'] . ')', ENT_QUOTES) ?>', 
            '<?= $studentId ?>', 
            true, 
            true
        );
        $('#student_id').append(studentOption).trigger('change');
        <?php endif; ?>

        // Conditional Bank Details
        const toggleBankDetails = () => {
            const wrapper = $('#bankDetailsWrapper');
            if ($('#payment_method').val() === 'Bank Transfer') {
                wrapper.removeClass('d-none'); 
                wrapper.find('input, select').prop('required', true);
            } else { 
                wrapper.addClass('d-none'); 
                wrapper.find('input, select').prop('required', false).val(''); 
            }
        };
        
        $('#payment_method').on('change', toggleBankDetails);
        toggleBankDetails();

        // Dynamic Total Calculation
        const calculateTotal = () => {
            let total = 0;
            $('.fee-input').each((_, el) => {
                const val = parseFloat($(el).val()) || 0;
                total += val;
            });
            $('#total-amount-display').text('Rs. ' + total.toFixed(2));
        };
        
        $('.fee-input').on('input', calculateTotal);
        calculateTotal();

        // Form Submission
        $('#paymentForm').on('submit', function(e) {
            if (!this.checkValidity()) {
                e.preventDefault(); 
                e.stopPropagation(); 
            } else { 
                $(this).find('button[type=submit]').addClass('btn-loading'); 
            }
            $(this).addClass('was-validated');
        });
    }
});
</script>
</body>
</html>