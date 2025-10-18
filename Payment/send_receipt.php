<?php
require_once '../include/config.php';
// IMPORTANT: You must install PHPMailer. Run `composer require phpmailer/phpmailer`
// Or download it and include the autoloader.
require_once '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

header('Content-Type: application/json');

if (!isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isset($_POST['payment_id'])) {
    echo json_encode(['success' => false, 'message' => 'Payment ID is missing.']);
    exit();
}

$paymentId = $_POST['payment_id'];

// Fetch payment and student data
$stmt = $conn->prepare("SELECT p.*, s.first_name, s.last_name, s.email as student_email, u.full_name as receiver_name 
                       FROM fee_payments p
                       JOIN students s ON p.student_id = s.student_id
                       JOIN users u ON p.received_by = u.user_id
                       WHERE p.payment_id = ?");
$stmt->execute([$paymentId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment || empty($payment['student_email'])) {
    echo json_encode(['success' => false, 'message' => 'Could not find payment or student has no email address.']);
    exit();
}

// Generate receipt content (can be made more complex)
$additionalFees = json_decode($payment['additional_fees'], true);
$feeComponents = [
    'course_fee' => 'Course Fee', 'admission_fee' => 'Admission Fee', 't_shirt' => 'T-shirt',
    'id_card' => 'ID Card', 'record_book' => 'Record Book', 'batch' => 'Batch Fee',
    'uniform' => 'Uniform', 'certificate' => 'Certificate', 'capping' => 'Capping', 'watch' => 'Watch'
];

$receiptBody = "<h1>Payment Receipt</h1>";
$receiptBody .= "<p>Dear " . htmlspecialchars($payment['first_name']) . ",</p>";
$receiptBody .= "<p>Thank you for your payment. Here are the details:</p>";
$receiptBody .= "<ul>";
$receiptBody .= "<li><strong>Receipt No:</strong> " . htmlspecialchars($payment['payment_code']) . "</li>";
$receiptBody .= "<li><strong>Payment Date:</strong> " . date('F j, Y', strtotime($payment['payment_date'])) . "</li>";
$receiptBody .= "</ul>";
$receiptBody .= "<h3>Fee Breakdown:</h3><table border='1' cellpadding='5' cellspacing='0' style='width:100%; border-collapse: collapse;'><thead><tr><th>Item</th><th>Amount</th></tr></thead><tbody>";

foreach ($feeComponents as $key => $label) {
    if (isset($additionalFees[$key]) && $additionalFees[$key] > 0) {
        $receiptBody .= "<tr><td>" . $label . "</td><td style='text-align:right;'>Rs. " . number_format($additionalFees[$key], 2) . "</td></tr>";
    }
}

$receiptBody .= "</tbody><tfoot><tr style='font-weight:bold;'><td>Total Paid</td><td style='text-align:right;'>Rs. " . number_format($payment['amount'], 2) . "</td></tr></tfoot></table>";
$receiptBody .= "<p>Thank you,<br>EduSys Administration</p>";


// Send email using PHPMailer
$mail = new PHPMailer(true);

try {
    // --- SERVER SETTINGS ---
    // IMPORTANT: Configure your SMTP settings here
    $mail->isSMTP();
    $mail->Host       = 'smtp.example.com'; // Your SMTP server
    $mail->SMTPAuth   = true;
    $mail->Username   = 'user@example.com'; // Your SMTP username
    $mail->Password   = 'your_smtp_password'; // Your SMTP password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // --- RECIPIENTS ---
    $mail->setFrom('no-reply@edusys.com', 'EduSys Payments');
    $mail->addAddress($payment['student_email'], $payment['first_name'] . ' ' . $payment['last_name']);
    $mail->addReplyTo('info@edusys.com', 'Information');

    // --- CONTENT ---
    $mail->isHTML(true);
    $mail->Subject = 'Payment Receipt from EduSys - ' . $payment['payment_code'];
    $mail->Body    = $receiptBody;
    $mail->AltBody = strip_tags($receiptBody); // Plain text version

    $mail->send();
    echo json_encode(['success' => true, 'message' => 'Receipt sent successfully to ' . htmlspecialchars($payment['student_email'])]);
} catch (Exception $e) {
    error_log("Mailer Error: " . $mail->ErrorInfo);
    echo json_encode(['success' => false, 'message' => 'Failed to send email. Please check server configuration.']);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <title>Send Receipt</title>
</head>
<body>
    <?php require("../include/footer.php"); ?>
</body>
</html>