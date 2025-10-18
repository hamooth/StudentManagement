<?php
// --- SETUP & DEPENDENCIES ---
require_once '../include/config.php';


// Use statements
use Mpdf\Mpdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelLow;
use Picqer\Barcode\BarcodeGeneratorPNG;

// --- SECURITY & INITIALIZATION ---
if (!isLoggedIn()) {
    header("Location: " . $path . "/index.php");
    exit();
}

if (!isset($_GET['payment_id'])) {
    header("Location: payments.php");
    exit();
}

$paymentId = $_GET['payment_id'];

// --- DATA FETCHING ---
$stmt = $conn->prepare("
    SELECT p.*, s.first_name, s.last_name, s.student_code, s.nic_no, s.address, s.phone, s.email, s.course_id,
           c.course_name, c.course_code, c.total_fee, u.full_name as received_by_name,
           (SELECT COALESCE(SUM(amount), 0) FROM fee_payments WHERE student_id = s.student_id AND payment_id < p.payment_id) as previous_payments
    FROM fee_payments p
    JOIN students s ON p.student_id = s.student_id
    LEFT JOIN courses c ON s.course_id = c.course_id
    JOIN users u ON p.received_by = u.user_id
    WHERE p.payment_id = :payment_id
");
$stmt->bindParam(':payment_id', $paymentId);
$stmt->execute();
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    $_SESSION['error'] = "Payment not found!";
    header("Location: payments.php");
    exit();
}

// --- DATA PROCESSING & CALCULATIONS ---
$additionalFees = json_decode($payment['additional_fees'] ?? '[]', true);
$feeComponents = [
    'course_fee' => 'Course Fee', 'admission_fee' => 'Admission Fee', 't_shirt' => 'T-shirt', 'id_card' => 'ID Card',
    'record_book' => 'Record Book', 'batch' => 'Batch Fee', 'uniform' => 'Uniform', 'certificate' => 'Certificate',
    'capping' => 'Capping', 'watch' => 'Watch', 'registration_fee' => 'Registration Fee', 'exam_fee' => 'Examination Fee',
    'library_fee' => 'Library Fee', 'lab_fee' => 'Laboratory Fee', 'late_fee' => 'Late Payment Fee', 'other_fee' => 'Other Charges'
];
$breakdownItems = [];
if (is_array($additionalFees) && !empty($additionalFees)) {
    foreach ($feeComponents as $key => $label) {
        if (isset($additionalFees[$key]) && is_numeric($additionalFees[$key]) && $additionalFees[$key] > 0) {
            $breakdownItems[$label] = $additionalFees[$key];
        }
    }
}
if (empty($breakdownItems)) {
    $breakdownItems['Payment Received'] = $payment['amount'];
}

$totalCourseFee = floatval($payment['total_fee'] ?? 0);
$previousBalance = $totalCourseFee - floatval($payment['previous_payments']);
$currentPaid = floatval($payment['amount']);
$newBalance = $previousBalance - $currentPaid;

// --- DYNAMIC CONTENT GENERATION ---
$qrCodeUrl = $path . "/Payment/view_payment.php?payment_id=" . $paymentId;

// --- FIXED QR CODE GENERATION (v4+ compatible) ---
$qrCodeResult = Builder::create()
    ->writer(new PngWriter())
    ->data($qrCodeUrl)
    ->encoding(new Encoding('UTF-8'))
    ->errorCorrectionLevel(new ErrorCorrectionLevelLow())
    ->size(120)
    ->margin(10)
    ->build();

$qrCodePng = $qrCodeResult->getDataUri();

// --- BARCODE GENERATION ---
$barcodeGenerator = new BarcodeGeneratorPNG();
$barcodePng = 'data:image/png;base64,' . base64_encode(
    $barcodeGenerator->getBarcode($payment['payment_code'], $barcodeGenerator::TYPE_CODE_128, 1, 40)
);

// --- PDF GENERATION (optional) ---
if (isset($_GET['download']) && $_GET['download'] == '1') {
    ob_start();
    include 'receipt_template.php'; // this should use $qrCodePng and $barcodePng
    $html = ob_get_clean();

    try {
        $mpdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4']);
        $mpdf->SetTitle('Receipt - ' . $payment['payment_code']);
        $mpdf->WriteHTML($html);
        $mpdf->Output('Receipt-' . $payment['payment_code'] . '.pdf', 'D');
    } catch (\Mpdf\MpdfException $e) {
        die('MPDF Error: ' . $e->getMessage());
    }
    exit();
}

// --- HELPER FUNCTION (Add your numberToWords implementation if needed) ---
function numberToWords($num) {
    // Your number-to-words conversion logic here
    return $num;
}

// --- RENDER HTML VIEW ---
include 'receipt_template.php';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    
    <title>Receipt</title>
</head>
<body>
    <?php require("../include/footer.php"); ?>
</body>
</html>