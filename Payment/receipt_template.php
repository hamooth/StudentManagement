<?php
require_once '../include/config.php';

// Check if user is logged in
if (!isLoggedIn()) { 
    header("Location: " . $path . "/index.php"); 
    exit(); 
}

// Check if payment ID is provided
if (!isset($_GET['payment_id']) || empty($_GET['payment_id'])) { 
    header("Location: payments.php"); 
    exit(); 
}

$paymentId = $_GET['payment_id'];

try {
    // Fetch payment details
    $stmt = $conn->prepare("
        SELECT 
            p.*, 
            s.first_name, s.last_name, s.student_code, s.phone, s.email, s.address,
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

    // Prepare fee breakdown items
    $breakdownItems = [];
    $feeComponents = [
        'admission_fee' => 'Admission Fee',
        't_shirt' => 'T-Shirt',
        'id_card' => 'ID Card',
        'record_book' => 'Record Book',
        'batch' => 'Batch Fee',
        'uniform' => 'Uniform',
        'certificate' => 'Certificate',
        'capping' => 'Capping',
        'watch' => 'Watch'
    ];

    foreach ($feeComponents as $field => $label) {
        if (!empty($payment[$field]) && $payment[$field] > 0) {
            $breakdownItems[$label] = $payment[$field];
        }
    }

    // Add additional fees if any
    if (!empty($payment['additional_fees'])) {
        $additionalFees = json_decode($payment['additional_fees'], true);
        if (is_array($additionalFees)) {
            foreach ($additionalFees as $key => $value) {
                if ($value > 0) {
                    $label = ucwords(str_replace('_', ' ', $key));
                    $breakdownItems[$label] = $value;
                }
            }
        }
    }

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $_SESSION['error'] = "Error fetching payment data";
    header("Location: payments.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt - <?= htmlspecialchars($payment['payment_code'] ?? '') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="icon" type="image/x-icon" href="../image/Logo.jpg">
    <style>
        body { 
            background-color: #f0f2f5; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
        }
        .receipt-container { 
            max-width: 850px; 
            margin: 2rem auto; 
            background: #fff; 
            box-shadow: 0 6px 20px rgba(0,0,0,0.08); 
            border-top: 5px solid #0d6efd; 
            position: relative;
        }
        .receipt-header { 
            padding: 2rem; 
            border-bottom: 2px solid #f0f2f5; 
        }
        .receipt-body { 
            padding: 2rem; 
            position: relative; 
        }
        .receipt-footer { 
            padding: 1.5rem 2rem; 
            background-color: #f8f9fa; 
            text-align: center; 
            color: #6c757d; 
            font-size: 0.85rem; 
            border-top: 1px solid #dee2e6; 
        }
        .watermark { 
            position: absolute; 
            top: 50%; 
            left: 50%; 
            transform: translate(-50%, -50%) rotate(-40deg); 
            font-size: 6rem; 
            font-weight: 800; 
            color: #dc3545; 
            opacity: 0.07; 
            text-transform: uppercase; 
            z-index: 0; 
            pointer-events: none;
        }
        .btn-controls { 
            position: sticky; 
            top: 1rem; 
            z-index: 10; 
            background: rgba(255,255,255,0.95); 
            padding: 10px; 
            border-radius: 8px; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.1); 
            margin-bottom: 1rem;
        }
        .receipt-title { 
            color: #343a40; 
            font-weight: 700; 
        }
        .info-box { 
            background-color: #f8f9fa; 
            border: 1px solid #e9ecef; 
            border-radius: 8px; 
            padding: 1.25rem; 
            height: 100%; 
        }
        .receipt-number {
            font-size: 1.1rem;
            font-weight: 600;
            color: #495057;
        }
        .signature-area {
            margin-top: 3rem;
            padding-top: 1rem;
            border-top: 1px dashed #ccc;
        }
        .signature-line {
            border-top: 1px solid #000;
            width: 200px;
            display: inline-block;
            margin-top: 50px;
        }
        @media print {
            @page { 
                size: A4; 
                margin: 10mm; 
            }
            body { 
                background-color: #fff; 
                -webkit-print-color-adjust: exact; 
                color-adjust: exact; 
            }
            .no-print { 
                display: none !important; 
            }
            .receipt-container { 
                box-shadow: none; 
                border: 1px solid #ccc; 
                margin: 0; 
                max-width: 100%; 
                border-top-width: 5px; 
            }
            .receipt-header, .receipt-body, .receipt-footer { 
                padding: 1.5rem; 
            }
            .info-box { 
                background-color: #f8f9fa !important; 
            }
            .watermark { 
                opacity: 0.06; 
            }
            .btn-controls {
                display: none;
            }
        }
        @media (max-width: 768px) {
            .receipt-header .row > div {
                text-align: center !important;
                margin-bottom: 1rem;
            }
            .receipt-header .row > div:last-child {
                margin-bottom: 0;
            }
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="text-center no-print btn-controls">
            <a href="payments.php?student_id=<?= $payment['student_id'] ?>" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-2"></i> Back</a>
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print me-2"></i> Print</button>
            <a href="?payment_id=<?= $paymentId ?>&copy=1" class="btn btn-outline-warning"><i class="fas fa-copy me-2"></i> Duplicate Copy</a>
        </div>
        
        <div class="receipt-container" id="receipt">
            <div class="receipt-header">
                <div class="row align-items-center">
                    <div class="col-md-3 d-flex align-items-center justify-content-center mb-3 mb-md-0">
                        <img src="<?= defined('INSTITUTE_LOGO_PATH') ? INSTITUTE_LOGO_PATH : '../image/logo.jpg'; ?>" alt="Logo" style="max-height: 80px; max-width: 100%;">
                    </div>
                    <div class="col-md-6 text-center">
                        <h3 class="receipt-title mb-1">H&D Associative</h3>
                        <p class="mb-0 small text-muted">
                            123 Education Lane, Colombo, Sri Lanka<br>
                            Phone: +94 70 7400012 | Email: hudursingscheele@gmail.com
                        </p>
                    </div>
                    <div class="col-md-3 text-md-end">
                        <h4 class="receipt-title mb-1">PAYMENT RECEIPT</h4>
                        <p class="mb-0 receipt-number">
                            <?php if(isset($_GET['copy'])): ?>
                                <span class="badge bg-warning text-dark">DUPLICATE</span>
                            <?php endif; ?>
                        </p>
                        <?php if(!empty($payment['receipt_number'])): ?>
                            <p class="mb-0 small text-muted">Receipt No: <?= htmlspecialchars($payment['receipt_number']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="receipt-body">
                <div class="watermark"><?= isset($_GET['copy']) ? 'DUPLICATE COPY' : 'PAID' ?></div>
                
                <div class="row mb-4" style="position: relative; z-index: 1;">
                    <div class="col-md-7 mb-3 mb-md-0">
                        <div class="info-box">
                            <h6 class="border-bottom pb-2 mb-3">BILL TO</h6>
                            <strong><?= htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']) ?></strong><br>
                            Student ID: <?= htmlspecialchars($payment['student_code']) ?><br>
                            <?= !empty($payment['address']) ? htmlspecialchars($payment['address']) . '<br>' : '' ?>
                            Phone: <?= htmlspecialchars($payment['phone'] ?? 'N/A') ?><br>
                            Email: <?= htmlspecialchars($payment['email'] ?? 'N/A') ?>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="info-box">
                            <h6 class="border-bottom pb-2 mb-3">PAYMENT DETAILS</h6>
                            <strong>Date:</strong> <?= date('F j, Y', strtotime($payment['payment_date'])) ?><br>
                            <strong>Method:</strong> <?= htmlspecialchars($payment['payment_method']) ?><br>
                            <?php if ($payment['payment_method'] === 'Bank Transfer' && !empty($payment['bank_name'])): ?>
                                <strong>Bank:</strong> <?= htmlspecialchars($payment['bank_name']) ?><br>
                                <strong>Reference:</strong> <?= htmlspecialchars($payment['bank_reference'] ?? 'N/A') ?><br>
                            <?php endif; ?>
                            <strong>Received by:</strong> <?= htmlspecialchars($payment['received_by_name']) ?>
                        </div>
                    </div>
                </div>

                <h6 class="mb-3">PAYMENT BREAKDOWN</h6>
                <div class="table-responsive">
                    <table class="table table-bordered mb-4">
                        <thead class="table-light">
                            <tr>
                                <th width="5%">#</th>
                                <th>Description</th>
                                <th width="20%" class="text-end">Amount (LKR)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; foreach ($breakdownItems as $description => $amount): ?>
                                <tr>
                                    <td><?= $counter++; ?></td>
                                    <td><?= htmlspecialchars($description) ?></td>
                                    <td class="text-end"><?= number_format($amount, 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="2" class="text-end fw-bold">TOTAL PAID:</td>
                                <td class="text-end fw-bold">LKR <?= number_format($payment['amount'], 2) ?></td>
                            </tr>
                            <?php if(!empty($payment['notes'])): ?>
                            <tr>
                                <td colspan="3" class="small text-muted">
                                    <strong>Notes:</strong> <?= htmlspecialchars($payment['notes']) ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tfoot>
                    </table>
                </div>

                <div class="row">
                    <div class="col-md-8">
                        <div class="small text-muted">
                            <strong>Total Amount:</strong><br>
                            <em><?= number_format($payment['amount'], 2) ?></em>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="signature-area text-center">
                            <div class="signature-line"></div>
                            <div class="small mt-1">Authorized Signature</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="receipt-footer">
                <div class="row">
                    <div class="col-md-6 text-md-start mb-2 mb-md-0">
                        Generated on: <?= date('F j, Y, h:i A') ?>
                    </div>
                    <div class="col-md-6 text-md-end">
                        Thank you for your payment. This is a computer generated receipt.
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php require("../include/footer.php"); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-print if print parameter is set
        <?php if(isset($_GET['print'])): ?>
            window.addEventListener('load', function() {
                window.print();
            });
        <?php endif; ?>
    </script>
</body>
</html>