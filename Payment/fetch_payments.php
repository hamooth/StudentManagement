<?php
// fetch_payments.php
require_once '../include/config.php';

// Server-side processing script for DataTables
header('Content-Type: application/json');

// Base query
$baseQuery = "SELECT p.payment_id, p.payment_code, p.amount, p.payment_date, p.payment_method, 
                     s.student_id, s.first_name, s.last_name, s.student_code, 
                     u.full_name as receiver_name
              FROM fee_payments p
              JOIN students s ON p.student_id = s.student_id
              JOIN users u ON p.received_by = u.user_id";

// Filtering
$whereClauses = [];
$params = [];

// Date range filter
if (!empty($_POST['start_date']) && !empty($_POST['end_date'])) {
    $whereClauses[] = "p.payment_date BETWEEN ? AND ?";
    $params[] = $_POST['start_date'];
    $params[] = $_POST['end_date'];
}

// Payment method filter
if (!empty($_POST['payment_method'])) {
    $whereClauses[] = "p.payment_method = ?";
    $params[] = $_POST['payment_method'];
}

// DataTables search
if (!empty($_POST['search']['value'])) {
    $searchTerm = '%' . $_POST['search']['value'] . '%';
    $searchClause = "(p.payment_code LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.student_code LIKE ? OR u.full_name LIKE ?)";
    $whereClauses[] = $searchClause;
    array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}

if (count($whereClauses) > 0) {
    $baseQuery .= " WHERE " . implode(' AND ', $whereClauses);
}

// Get total records count (before filtering)
$totalRecords = $conn->query("SELECT COUNT(*) FROM fee_payments")->fetchColumn();

// Get total filtered records count
$stmtFiltered = $conn->prepare($baseQuery);
$stmtFiltered->execute($params);
$totalFiltered = $stmtFiltered->rowCount();


// Ordering
$columns = ['p.payment_code', 's.first_name', 'p.amount', 'p.payment_date', 'p.payment_method', 'u.full_name'];
if (isset($_POST['order'])) {
    $orderColumnIndex = intval($_POST['order'][0]['column']);
    $orderDir = $_POST['order'][0]['dir'] === 'asc' ? 'ASC' : 'DESC';
    if(isset($columns[$orderColumnIndex])) {
        $baseQuery .= " ORDER BY " . $columns[$orderColumnIndex] . " " . $orderDir;
    }
} else {
    $baseQuery .= " ORDER BY p.payment_id DESC";
}

// Pagination
if (isset($_POST['length']) && $_POST['length'] != -1) {
    $baseQuery .= " LIMIT " . intval($_POST['start']) . ", " . intval($_POST['length']);
}

$stmt = $conn->prepare($baseQuery);
$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
$data = [];

$userType = $_SESSION['user_type'] ?? 'staff';

foreach ($payments as $payment) {
    $actions = '<a href="view_payment.php?payment_id='.$payment['payment_id'].'" class="btn btn-sm btn-outline-info" title="View Details"><i class="fas fa-eye"></i></a>
                <a href="receipt.php?payment_id='.$payment['payment_id'].'" target="_blank" class="btn btn-sm btn-outline-primary" title="Print Receipt"><i class="fas fa-receipt"></i></a>';
    if ($userType == 'admin') {
        $actions .= ' <a href="payments.php?edit='.$payment['payment_id'].'" class="btn btn-sm btn-outline-warning" title="Edit"><i class="fas fa-edit"></i></a>
                      <button class="btn btn-sm btn-outline-danger delete-payment" data-id="'.$payment['payment_id'].'" title="Delete"><i class="fas fa-trash-alt"></i></button>';
    }

    $data[] = [
        "payment_id" => $payment['payment_id'],
        "payment_code" => '<a href="view_payment.php?payment_id='.$payment['payment_id'].'" class="fw-bold text-decoration-none text-primary">'.htmlspecialchars($payment['payment_code']).'</a>',
        "student" => '<a href="payments.php?student_id='.$payment['student_id'].'" class="text-decoration-none fw-bold">'.htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']).'</a><div class="small text-muted">ID: '.htmlspecialchars($payment['student_code']).'</div>',
        "amount" => '<span class="fw-bold text-success">Rs. '.number_format($payment['amount'], 2).'</span>',
        "payment_date" => date('d M, Y', strtotime($payment['payment_date'])),
        "payment_method" => '<span class="badge bg-secondary bg-opacity-25 text-dark">'.htmlspecialchars($payment['payment_method']).'</span>',
        "received_by" => htmlspecialchars($payment['receiver_name']),
        "actions" => $actions
    ];
}

echo json_encode([
    "draw"            => intval($_POST['draw']),
    "recordsTotal"    => intval($totalRecords),
    "recordsFiltered" => intval($totalFiltered),
    "data"            => $data
]);
?>