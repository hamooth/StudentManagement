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
  <title>H & D Nursing School - Admission Form</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    @page {
      size: A4;
      margin: 15mm;
    }
    body {
      background: #f8f9fa;
      padding: 20px;
    }
    .page {
      width: 210mm;
      min-height: 297mm;
      background: #fff;
      margin: 0 auto;
      padding: 20px;
      box-shadow: 0 0 8px rgba(0,0,0,0.15);
      display: flex;
      flex-direction: column;
      justify-content: space-between; /* pushes signature section to bottom */
    }
    .table td, .table th {
      vertical-align: middle;
      padding: 2px;
      font-size: 13px;
    }
    .header {
      text-align: center;
      margin-bottom: 15px;
    }
    .passport-box {
      border: 1px solid #000;
      height: 120px;
      width: 100px;
      text-align: center;
      font-size: 12px;
    }
    .signature-section {
      margin-top: 40px;
    }
    .signature-line {
      border-top: 1px solid #000;
      width: 200px;
      margin-top: 40px;
      text-align: center;
      padding-top: 4px;
      font-size: 14px;
    }
    @media print {
      body { background: #fff; padding: 0; }
      .page { box-shadow: none; margin: 0; padding: 0; }
    }
  </style>
</head>
<body>
  <div class="page">

    <div>
      <!-- Header -->
      <div class="header">
        <h4 class="fw-bold mb-0">H & D NURSING SCHOOL</h4>
        <p class="mb-0">HOT LINE: 070 7400012</p>
        <p class="mb-0">E-Mail: <u>hdnursingschool@gmail.com</u></p>
        <p class="mb-1">Website: hdnurs.lk</p>
        <hr style="margin:1px;">
        <hr style="margin:1px;">
        
      </div>

      <!-- Office Use + Photo -->
      <div class="row mb-3">
        <div class="col-4">
          <div class="passport-box d-flex align-items-center justify-content-center">
            Passport size photo
          </div>
        </div>
        <div class="col-3"><h5 class="fw-bold">Admission Form</h5></div>
        <div class="col-5">
          <table class="table table-bordered mb-0">
            <tr><th>Admission No.</th><td><?php echo displayValue($student['student_code']); ?></td></tr>
            <tr><th>Course</th><td><?php echo displayValue($student['course_name']); ?></td></tr>
            <tr><th>Result Sheet Copy</th><td><?php if(displayValue($student['result_sheet_copy'])=='1') { echo "Yes"; } else { echo "No"; } ?></td></tr>
            <tr><th>N.I.C Copy</th><td><?php if(displayValue($student['nic_copy'])=='1') { echo "Yes"; } else { echo "No"; } ?></td></tr>
            <tr><th>B.C Copy</th><td><?php if(displayValue($student['birth_cert_copy'])=='1') { echo "Yes"; } else { echo "No"; } ?></td></tr>
          </table>
        </div>
      </div>

      <!-- Student Details -->
      <table class="table table-bordered">
        <tr><th style="width:30%">Name in Full</th><td colspan="3"><?php echo displayValue($student['full_name']); ?></td></tr>
        <tr><th>Address</th><td colspan="3"><?php echo displayValue($student['address']); ?></td></tr>
        <tr><th>N.I.C No</th><td><?php echo displayValue($student['nic_no']); ?></td><th>E-Mail ID</th><td><?php echo displayValue($student['email']); ?></td></tr>
        <tr><th>Occupation</th><td><?php echo displayValue($student['occupation']); ?></td><th>Mobile Number</th><td><?php echo displayValue($student['phone']); ?></td></tr>
        <tr><th>Home Number</th><td><?php echo displayValue($student['home_phone']); ?></td><th>Date of Birth (Y/M/D)</th><td><?php echo displayValue($student['date_of_birth']); ?></td></tr>
        <tr><th>Gender</th><td><?php echo displayValue($student['gender']); ?></td><th>Marital Status</th><td><?php echo displayValue($student['marital_status']); ?></td></tr>
        <tr><th>Parent / Guardian’s Name</th><td><?php echo displayValue($student['guardian_name']); ?></td><th>Contact Number</th><td><?php echo displayValue($student['guardian_phone']); ?></td></tr>
        <tr><th>Grama Niladary Division</th><td><?php echo displayValue($student['grama_niladari_div']); ?></td><th>District</th><td><?php echo displayValue($student['district']); ?></td></tr>
      </table>

      <!-- Education Qualification -->
      <h6 class="fw-bold">Education Qualification</h6>
      <p class="fw-semibold mb-1">G.C.E O/L Examination</p>
      <table class="table table-bordered">
        <thead>

        <?php if (!empty($olQualifications['index_no']) || !empty($olQualifications['year'])): ?>
        <tr>
            <th colspan="2">Index No</th>
            <th class="text-center"><?php echo displayValue($olQualifications['index_no'] ?? null); ?></th>
            <th colspan="2">Year</th>
            <th class="text-center"><?php echo displayValue($olQualifications['year'] ?? null); ?></th>
        </tr>
        <?php endif; ?>
        
        <tr>
          <th>NO</th>
          <th>Subject</th>
          <th>Grade</th>
          <th>NO</th>
          <th>Subject</th>
          <th>Grade</th>
        </tr>
          
        </thead>
        <tbody>
          <?php
          for ($i = 1; $i <= 10; $i++) {
              $subject = $olQualifications['subject' . $i] ?? '';
              $grade = $olQualifications['grade' . $i] ?? '';
              echo "<tr>";

              echo "<td>{$i}</td>
                      <td>" . displayValue($subject) . "</td>
                      <td>" . displayValue($grade) . "</td>";
              
                    $i++;
              $subject = $olQualifications['subject' . $i] ?? '';
              $grade = $olQualifications['grade' . $i] ?? '';
              echo "<td>{$i}</td>
                      <td>" . displayValue($subject) . "</td>
                      <td>" . displayValue($grade) . "</td>";

              echo "</tr>";
          }
          ?>
          
        </tbody>
      </table>



      <p class="fw-semibold mb-1">G.C.E A/L Examination</p>
      


      <table class="table table-bordered">
        <thead>

        <?php if (!empty($alQualifications['index_no']) || !empty($alQualifications['year'])): ?>
        <tr>
            <th colspan="2">Index No</th>
            <th class="text-center"><?php echo displayValue($alQualifications['index_no'] ?? null); ?></th>
            <th colspan="2">Year</th>
            <th class="text-center"><?php echo displayValue($alQualifications['year'] ?? null); ?></th>
        </tr>
        <?php endif; ?>
        
        <tr>
          <th>NO</th>
          <th>Subject</th>
          <th>Grade</th>
          <th>NO</th>
          <th>Subject</th>
          <th>Grade</th>
        </tr>
          
        </thead>
        <tbody>
          <?php
          for ($i = 1; $i <= 4; $i++) {
              $subject = $alQualifications['subject' . $i] ?? '';
              $grade = $alQualifications['grade' . $i] ?? '';
              echo "<tr>";

              echo "<td>{$i}</td>
                      <td>" . displayValue($subject) . "</td>
                      <td>" . displayValue($grade) . "</td>";
              
                    $i++;
                    $subject = $alQualifications['subject' . $i] ?? '';
              $grade = $alQualifications['grade' . $i] ?? '';

              echo "<td>{$i}</td>
                      <td>" . displayValue($subject) . "</td>
                      <td>" . displayValue($grade) . "</td>";

              echo "</tr>";
          }
          ?>
          
        </tbody>
      </table>
    </div>

    <!-- Signature Section -->
    <div class="signature-section row">
      <div class="col text-start">
        <div class="signature-line">Date</div>
      </div>
      <div class="col text-end">
        <div class="signature-line">Applicant’s Signature</div>
      </div>
    </div>

  </div>
</body>
</html>

