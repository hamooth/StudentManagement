<?php
require_once '../include/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Check if payment ID is provided
if (!isset($_POST['payment_id']) || empty($_POST['payment_id'])) {
    echo json_encode(['success' => false, 'message' => 'Payment ID is required']);
    exit();
}

$paymentId = $_POST['payment_id'];

try {
    // Start transaction
    $conn->beginTransaction();
    
    // Get the current year
    $currentYear = date('Y');
    
    // Get the last receipt number for this year
    $stmt = $conn->prepare("
        SELECT receipt_number 
        FROM fee_payments 
        WHERE receipt_number LIKE :year_prefix 
        ORDER BY receipt_number DESC 
        LIMIT 1
    ");
    $yearPrefix = 'R' . $currentYear;
    $stmt->bindParam(':year_prefix', $yearPrefix . '%', PDO::PARAM_STR);
    $stmt->execute();
    $lastReceipt = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Generate new receipt number
    $newNumber = 1;
    if ($lastReceipt && !empty($lastReceipt['receipt_number'])) {
        $lastNumber = substr($lastReceipt['receipt_number'], 5); // Get the numeric part
        $newNumber = intval($lastNumber) + 1;
    }
    
    $receiptNumber = 'R' . $currentYear . str_pad($newNumber, 5, '0', STR_PAD_LEFT);
    
    // Update the payment with the new receipt number
    $stmt = $conn->prepare("
        UPDATE fee_payments 
        SET receipt_number = :receipt_number, 
            updated_at = NOW() 
        WHERE payment_id = :payment_id
    ");
    $stmt->bindParam(':receipt_number', $receiptNumber, PDO::PARAM_STR);
    $stmt->bindParam(':payment_id', $paymentId, PDO::PARAM_INT);
    $stmt->execute();
    
    // Log the change in payment history
    $stmt = $conn->prepare("
        INSERT INTO payment_history (
            payment_id, action, action_by, old_values, new_values, notes
        ) VALUES (
            :payment_id, 'updated', :user_id, :old_values, :new_values, 'Generated receipt number'
        )
    ");
    
    $oldValues = json_encode(['receipt_number' => null]);
    $newValues = json_encode(['receipt_number' => $receiptNumber]);
    
    $stmt->bindParam(':payment_id', $paymentId, PDO::PARAM_INT);
    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->bindParam(':old_values', $oldValues, PDO::PARAM_STR);
    $stmt->bindParam(':new_values', $newValues, PDO::PARAM_STR);
    $stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode(['success' => true, 'receipt_number' => $receiptNumber]);
    
} catch (PDOException $e) {
    $conn->rollBack();
    error_log("Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}