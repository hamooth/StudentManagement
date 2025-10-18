<?php
require_once '../include/config.php';

// Check if student ID is provided
if (!isset($_GET['id'])) {
    $_SESSION['error'] = "No student ID provided.";
    header("Location: students.php");
    exit();
}elseif (!is_numeric($_GET['id'])) {
    $_SESSION['error'] = "Invalid student ID.";
    header("Location: students.php");
    exit();
}elseif ($_GET['id'] <= 0) {
    $_SESSION['error'] = "Student ID must be a positive number.";
    header("Location: students.php");
    exit();
}elseif ($_GET['id'] > 999999) {
    $_SESSION['error'] = "Student ID is too large.";
    header("Location: students.php");
    exit();
}elseif (strlen($_GET['id']) > 6) {
    $_SESSION['error'] = "Student ID cannot exceed 6 digits.";
    header("Location: students.php");
    exit();
}

$studentId = $_GET['id'];

try {
    // Get student details
    $stmt = $conn->prepare("SELECT s.*, c.course_name 
                           FROM students s 
                           LEFT JOIN courses c ON s.course_id = c.course_id 
                           WHERE s.student_id = :student_id");
    $stmt->bindParam(':student_id', $studentId);
    $stmt->execute();
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        $_SESSION['error'] = "Student not found.";
        header("Location: students.php");
        exit();
    }

    // Get qualifications and other related data
    $olStmt = $conn->prepare("SELECT * FROM student_ol_qualifications WHERE student_id = :student_id");
    $olStmt->bindParam(':student_id', $studentId);
    $olStmt->execute();
    $olQualifications = $olStmt->fetch(PDO::FETCH_ASSOC);

    $alStmt = $conn->prepare("SELECT * FROM student_al_qualifications WHERE student_id = :student_id");
    $alStmt->bindParam(':student_id', $studentId);
    $alStmt->execute();
    $alQualifications = $alStmt->fetch(PDO::FETCH_ASSOC);

    $profQualStmt = $conn->prepare("SELECT qualification FROM student_professional_quals WHERE student_id = :student_id");
    $profQualStmt->bindParam(':student_id', $studentId);
    $profQualStmt->execute();
    $professionalQuals = $profQualStmt->fetchAll(PDO::FETCH_COLUMN, 0);

    $otherQualStmt = $conn->prepare("SELECT qualification FROM student_other_quals WHERE student_id = :student_id");
    $otherQualStmt->bindParam(':student_id', $studentId);
    $otherQualStmt->execute();
    $otherQuals = $otherQualStmt->fetchAll(PDO::FETCH_COLUMN, 0);

    $refereeStmt = $conn->prepare("SELECT * FROM student_referees WHERE student_id = :student_id");
    $refereeStmt->bindParam(':student_id', $studentId);
    $refereeStmt->execute();
    $referees = $refereeStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: students.php");
    exit();
}

// Helper function to display a value or a placeholder
function displayValue($value, $placeholder = 'N/A') {
    return htmlspecialchars(!empty($value) ? $value : $placeholder);
}

// Format date of birth
$dob = '';
if (!empty($student['dob_day']) && !empty($student['dob_month']) && !empty($student['dob_year'])) {
    $monthName = date('F', mktime(0, 0, 0, $student['dob_month'], 1));
    $dob = $student['dob_day'] . ' / ' . $monthName . ' / ' . $student['dob_year'];
}

// Format created date
$createdDate = date('Y-m-d', strtotime($student['created_at'] ?? 'now'));
?>








<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>A4 Print Page with Bootstrap</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    @page {
      size: A4;
      margin: 20mm; /* adjust margins as you like */
    }

    body {
      background: #f8f9fa; /* Bootstrap light gray */
      margin: 0;
      padding: 20px;
    }

    .page {
      width: 210mm;
      min-height: 297mm;
      margin: 0 auto 20px;
      background: #fff;
      padding: 20px;
      box-sizing: border-box;
      box-shadow: 0 0 10px rgba(0,0,0,.15);
    }

    @media print {
      body {
        background: #fff;
        padding: 0;
      }
      .page {
        margin: 0;
        box-shadow: none;
        page-break-after: always;
      }
      .page:last-child {
        page-break-after: auto;
      }
    }
  </style>
</head>
<body>

  <!-- First Page -->
  <div class="page">
    <div class="container text-center">

        <h2>H & D NURSING SCHOOL</h2>
        <h5 style="margin: 0;">HOTLINE: 070 7400 012</h5>
        <p style="margin: 0; font-style: italic;">Email: fingnursingschool@gmail.com</p>
        <p style="margin: 0; font-style: italic;">Website: hndnts.lk</p>
        <hr style="margin:1px;">
        <hr style="margin:1px;">

      <h1 class="text-center">First A4 Page</h1>
      <p class="lead">This is where your dynamic Bootstrap-styled content goes.</p>
      <table class="table table-bordered">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Item</th>
            <th>Qty</th>
          </tr>
        </thead>
        <tbody>
          <tr><td>1</td><td>Example Item</td><td>10</td></tr>
          <tr><td>2</td><td>Another Item</td><td>5</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Second Page -->
  <div class="page">
    <div class="container">
      <h2 class="text-center">Second A4 Page</h2>
      <p>You can add more content here, Bootstrap grid, cards, forms, etc.</p>
    </div>
  </div>

  <!-- Bootstrap JS (optional, for components) -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
