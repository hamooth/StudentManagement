<?php
require_once '../include/config.php';

// Check if student ID is provided
if (!isset($_GET['id'])) {
    $_SESSION['error'] = "No student ID provided.";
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Admission Form - <?php echo displayValue($student['full_name']); ?></title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Reset styles for printing */
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body {
            font-family: Arial, sans-serif;
            font-size: 12pt;
            line-height: 1.4;
            color: #000;
            background-color: #fff !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        
        /* Print-specific styles */
        @page {
            size: A4;
            margin: 1cm;
        }
        
        .form-wrapper {
            width: 100%;
            max-width: 21cm;
            margin: 0 auto;
            padding: 1cm;
            background: #fff;
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #333;
        }
        
        .form-header h1 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .form-header h3 {
            font-size: 1.2rem;
            margin-top: 0.5rem;
        }
        
        .section-title {
            background-color: #e9ecef;
            color: #212529;
            padding: 6px 12px;
            margin: 1.5rem 0 1rem;
            font-weight: 600;
            font-size: 1rem;
            border-radius: 4px;
            page-break-after: avoid;
        }
        
        .office-use-box {
            border: 2px solid #adb5bd;
            padding: 12px;
            border-radius: 5px;
            background-color: #f8f9fa;
            margin-bottom: 1rem;
        }
        
        .field-group {
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        
        .field-label {
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            margin-bottom: 2px;
        }
        
        .field-value {
            border-bottom: 1px dotted #adb5bd;
            padding: 2px 0;
            min-height: 24px;
            word-wrap: break-word;
        }
        
        .check-box {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 1.2em;
            vertical-align: middle;
        }
        
        .qualification-table {
            width: 100%;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        
        .qualification-table th, 
        .qualification-table td {
            border: 1px solid #dee2e6;
            padding: 6px;
            vertical-align: middle;
        }
        
        .qualification-table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        
        .signature-area {
            margin-top: 2rem;
            page-break-inside: avoid;
        }
        
        .signature-box {
            border-bottom: 1px solid #000;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 5px;
        }
        
        .signature-box img {
            max-width: 80%;
            max-height: 45px;
        }
        
        ul {
            margin-bottom: 1rem;
            padding-left: 1.5rem;
        }
        
        li {
            margin-bottom: 0.25rem;
        }
        
        /* Ensure background colors print */
        .section-title, .office-use-box, .qualification-table th {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        /* Hide print actions when printing */
        @media print {
            .print-actions {
                display: none !important;
            }
            
            .form-wrapper {
                padding: 0 !important;
            }
            
            /* Prevent page breaks inside important elements */
            .section-title, .office-use-box, 
            .qualification-table, .signature-area {
                page-break-inside: avoid;
            }
            
            /* Add page break after the form */
            .form-wrapper {
                page-break-after: always;
            }
        }
        
        /* Screen-specific styles */
        @media screen {
            body {
                background-color: #f0f2f5;
                padding: 20px;
            }
            
            .print-actions {
                max-width: 21cm;
                margin: 0 auto 20px;
                padding: 0;
                text-align: right;
            }
            
            .form-wrapper {
                box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
                border: 1px solid #dee2e6;
            }
        }
    </style>
</head>
<body>
    <div class="print-actions">
        <button onclick="window.print()" class="btn btn-primary btn-sm">
            <i class="fas fa-print me-1"></i> Print
        </button>
        <a href="students.php" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to List
        </a>
    </div>

    <div class="form-wrapper" id="admissionForm">
        <div class="form-header">
            <h1>H & D NURSING SCHOOL</h1>
            <p class="mb-1"><strong>HOT LINE:</strong> 070 7400012 | <strong>E-Mail:</strong> hudursingscheele@gmail.com | <strong>Website:</strong> hndnts.lk</p>
            <h3>ADMISSION FORM</h3>
        </div>

        <!-- Office Use Section -->
        <div class="office-use-box">
            <div class="row">
                <div class="col-md-6">
                    <div class="field-label">Name in Full</div>
                    <div class="field-value fw-bold"><?php echo displayValue($student['full_name']); ?></div>
                </div>
                <div class="col-md-6">
                    <div class="row">
                        <div class="col-4 field-group">
                            <div class="field-label">Admission No.</div>
                            <div class="field-value"><?php echo displayValue($student['student_code']); ?></div>
                        </div>
                        <div class="col-4 field-group">
                            <div class="field-label">Course</div>
                            <div class="field-value"><?php echo displayValue($student['course_name']); ?></div>
                        </div>
                        <div class="col-4 field-group">
                            <div class="field-label">Batch</div>
                            <div class="field-value"><?php echo displayValue($student['batch_number']); ?></div>
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="col-4"><span class="check-box"><?php echo $student['result_sheet_copy'] ? '☑' : '☐'; ?></span> Result Sheet</div>
                        <div class="col-4"><span class="check-box"><?php echo $student['nic_copy'] ? '☑' : '☐'; ?></span> N.I.C Copy</div>
                        <div class="col-4"><span class="check-box"><?php echo $student['birth_cert_copy'] ? '☑' : '☐'; ?></span> B.C Copy</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="section-title">PERSONAL INFORMATION</div>
        <div class="row">
            <div class="col-md-6 field-group">
                <div class="field-label">N.I.C No</div>
                <div class="field-value"><?php echo displayValue($student['nic_no']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">E-Mail ID</div>
                <div class="field-value"><?php echo displayValue($student['email']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Occupation</div>
                <div class="field-value"><?php echo displayValue($student['occupation']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Mobile Number</div>
                <div class="field-value"><?php echo displayValue($student['phone']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Home Number</div>
                <div class="field-value"><?php echo displayValue($student['home_phone']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Date of Birth</div>
                <div class="field-value"><?php echo displayValue($dob); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Gender</div>
                <div class="field-value"><?php echo displayValue($student['gender']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Marital Status</div>
                <div class="field-value"><?php echo displayValue($student['marital_status']); ?></div>
            </div>
            <div class="col-12 field-group">
                <div class="field-label">Address</div>
                <div class="field-value"><?php echo displayValue($student['address']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">City</div>
                <div class="field-value"><?php echo displayValue($student['city']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">District</div>
                <div class="field-value"><?php echo displayValue($student['district']); ?></div>
            </div>
        </div>

        <div class="section-title">PARENT/GUARDIAN INFORMATION</div>
        <div class="row">
            <div class="col-md-6 field-group">
                <div class="field-label">Parent/Guardian's Name</div>
                <div class="field-value"><?php echo displayValue($student['guardian_name']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Contact Number</div>
                <div class="field-value"><?php echo displayValue($student['guardian_phone']); ?></div>
            </div>
            <div class="col-md-6 field-group">
                <div class="field-label">Grama Niladary Division</div>
                <div class="field-value"><?php echo displayValue($student['grama_niladari_div']); ?></div>
            </div>
        </div>

        <div class="section-title">EDUCATION QUALIFICATION</div>
        <strong>G.C.E O/L Examination</strong>
        <table class="qualification-table">
            <thead>
                <tr>
                    <th>Index No</th>
                    <th>Year</th>
                    <th style="width:60%;">Subject</th>
                    <th>Grade</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td rowspan="10" class="text-center align-middle"><?php echo displayValue($olQualifications['index_no'] ?? null); ?></td>
                    <td rowspan="10" class="text-center align-middle"><?php echo displayValue($olQualifications['year'] ?? null); ?></td>
                    <td><?php echo displayValue($olQualifications['subject1'] ?? null, ''); ?></td>
                    <td class="text-center"><?php echo displayValue($olQualifications['grade1'] ?? null, ''); ?></td>
                </tr>
                <?php for ($i = 2; $i <= 10; $i++): ?>
                <tr>
                    <td><?php echo displayValue($olQualifications['subject'.$i] ?? null, ''); ?></td>
                    <td class="text-center"><?php echo displayValue($olQualifications['grade'.$i] ?? null, ''); ?></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <strong>G.C.E A/L Examination</strong>
        <table class="qualification-table">
            <thead>
                <tr>
                    <th>Index No</th>
                    <th>Year</th>
                    <th style="width:60%;">Subject</th>
                    <th>Grade</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td rowspan="4" class="text-center align-middle"><?php echo displayValue($alQualifications['index_no'] ?? null); ?></td>
                    <td rowspan="4" class="text-center align-middle"><?php echo displayValue($alQualifications['year'] ?? null); ?></td>
                    <td><?php echo displayValue($alQualifications['subject1'] ?? null, ''); ?></td>
                    <td class="text-center"><?php echo displayValue($alQualifications['grade1'] ?? null, ''); ?></td>
                </tr>
                <?php for ($i = 2; $i <= 4; $i++): ?>
                <tr>
                    <td><?php echo displayValue($alQualifications['subject'.$i] ?? null, ''); ?></td>
                    <td class="text-center"><?php echo displayValue($alQualifications['grade'.$i] ?? null, ''); ?></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <?php if (!empty($professionalQuals)): ?>
            <div class="section-title">PROFESSIONAL QUALIFICATION</div>
            <ul>
                <?php foreach ($professionalQuals as $qual): ?>
                    <li><?php echo displayValue($qual); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($otherQuals)): ?>
            <div class="section-title">OTHER QUALIFICATIONS</div>
            <ul>
                <?php foreach ($otherQuals as $qual): ?>
                    <li><?php echo displayValue($qual); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($referees)): ?>
            <div class="section-title">NON-RELATED REFEREES</div>
            <table class="qualification-table">
                <thead>
                    <tr>
                        <th>Name & Address</th>
                        <th>Phone Number</th>
                        <th>Position</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($referees as $referee): ?>
                        <tr>
                            <td><?php echo displayValue($referee['name']); ?></td>
                            <td><?php echo displayValue($referee['phone']); ?></td>
                            <td><?php echo displayValue($referee['position']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="section-title">DECLARATION OF THE APPLICANT</div>
        <p style="font-size: 0.9rem; margin-bottom: 1.5rem;">
            (a) I respectfully declare that the particulars furnished by me in this application are true and correct to the best of my knowledge. I agree to bear the loss which may occur due to incomplete and or incorrect completion of any part of this application. Further, I state that, all sections of this application completed are true and correct to the best of my knowledge.<br><br>
            (b) I shall not subsequently change any information stated above.
        </p>

        <div class="row signature-area">
            <div class="col-md-4">
                <div class="field-label">Date</div>
                <div class="field-value"><?php echo $createdDate; ?></div>
            </div>
            <div class="col-md-4 text-center">
                <div class="signature-box">
                    <?php if (!empty($student['signature_data'])): ?>
                        <img src="<?php echo $student['signature_data']; ?>" alt="Student Signature">
                    <?php endif; ?>
                </div>
                <div class="field-label mt-1">Student Signature</div>
            </div>
            <div class="col-md-4 text-center">
                <div class="signature-box"></div>
                <div class="field-label mt-1">Authorized Signature</div>
            </div>
        </div>
    </div>

    <script>
        // Redirect back to students list after print
        window.onafterprint = function() {
            // Only redirect if we're not in print preview
            if (!window.matchMedia || !window.matchMedia('print').matches) {
                setTimeout(function() {
                    window.location.href = 'students.php';
                }, 500);
            }
        };

        // Automatically trigger print dialog when page loads
        document.addEventListener('DOMContentLoaded', function() {
            // Check if we're coming from a form submission or directly loading
            if (window.location.search.includes('print=true')) {
                setTimeout(function() {
                    window.print();
                }, 300);
            }
        });
    </script>
</body>
</html>
