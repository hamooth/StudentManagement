<?php
require_once '../include/config.php';

// Enhanced Security Check
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = "Please login to access this page";
    header("Location: ../Login/login.php");
    exit();
}

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Flash Message Handling
$flash_success = $_SESSION['success'] ?? null;
$flash_error = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);


// Initialize student data with default values
$editStudent = [
    'student_id' => null, 'first_name' => '', 'last_name' => '', 'course_id' => '', 
    'batch_number' => '', 'result_sheet_copy' => 0, 'nic_copy' => 0, 'birth_cert_copy' => 0,
    'nic_no' => '', 'email' => '', 'occupation' => '', 'mobile' => '', 'phone' => '', 'home_phone' => '',
    'dob_year' => '', 'dob_month' => '', 'dob_day' => '', 'gender' => '', 'marital_status' => '',
    'address' => '', 'city' => '', 'district' => '', 'guardian_name' => '', 'guardian_phone' => '',
    'grama_niladari_div' => '', 'signature_data' => '', 'student_code' => ''
];

// Initialize qualifications
$olQualifications = ['index_no' => '', 'year' => ''] + array_fill_keys(
    array_merge(
        array_map(fn($i) => 'subject_'.$i, range(1,10)),
        array_map(fn($i) => 'grade_'.$i, range(1,10))
    ), ''
);

$alQualifications = ['index_no' => '', 'year' => ''] + array_fill_keys(
    array_merge(
        array_map(fn($i) => 'subject_'.$i, range(1,4)),
        array_map(fn($i) => 'grade_'.$i, range(1,4))
    ), ''
);

$professionalQuals = $otherQuals = $referees = [];

$isEditMode = isset($_GET['edit']) && is_numeric($_GET['edit']);

// Fetch existing student data if in edit mode
if ($isEditMode) {
    if ($_SESSION['user_type'] !== 'admin') {
        $_SESSION['error'] = "You don't have permission to edit records";
        header("Location: students.php");
        exit();
    }

    $studentId = (int)$_GET['edit'];
    try {
        $conn->beginTransaction();
        
        // Fetch basic info
        $stmt = $conn->prepare("SELECT * FROM students WHERE student_id = ?");
        $stmt->execute([$studentId]);
        if ($studentData = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $editStudent = array_merge($editStudent, $studentData);
            
            // Fetch one-to-one data
            $tables = [
                'student_ol_qualifications' => &$olQualifications,
                'student_al_qualifications' => &$alQualifications
            ];
            
            foreach ($tables as $table => &$data) {
                $stmt = $conn->prepare("SELECT * FROM $table WHERE student_id = ?");
                $stmt->execute([$studentId]);
                if ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $data = array_merge($data, $result);
                }
            }
            
            // Fetch one-to-many data
            $stmt = $conn->prepare("SELECT * FROM student_professional_quals WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $professionalQuals = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $stmt = $conn->prepare("SELECT * FROM student_other_quals WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $otherQuals = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $stmt = $conn->prepare("SELECT * FROM student_referees WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $referees = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $conn->commit();
        } else {
            $conn->rollBack();
            $_SESSION['error'] = "Student not found";
            header("Location: students.php");
            exit();
        }
    } catch (PDOException $e) {
        $conn->rollBack();
        $_SESSION['error'] = "Database error: " . $e->getMessage();
        header("Location: students.php");
        exit();
    }
}

// Get courses
try {
    $courses = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $flash_error = "Failed to load courses: " . $e->getMessage();
    $courses = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($isEditMode ? 'Edit' : 'Add') ?> Student | Student Management System</title>
    <link rel="icon" href="https://sms.esanwin.com/image/Logo.jpg" type="image/x-icon">
    
    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <?php include '../include/head.php'; ?>
    
    <style>
        .signature-container {
            position: relative;
            width: 100%;
            height: 150px;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            background-color: #fff;
            cursor: crosshair;
        }
        #signature-pad {
            width: 100%;
            height: 100%;
        }
        .signature-clear-btn {
            position: absolute;
            top: 5px;
            right: 5px;
        }
        .form-label.required::after {
            content: " *";
            color: red;
        }
        .section-title {
            background-color: #f8f9fa;
            padding: 0.5rem 1rem;
            border-left: 4px solid #0d6efd;
            margin-top: 2rem;
            margin-bottom: 1.5rem;
            font-weight: 600;
            color: #212529;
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
            background-color: #f8f9fa;
        }
        .is-invalid {
            border-color: #dc3545;
        }
        .invalid-feedback {
            display: none;
            width: 100%;
            margin-top: 0.25rem;
            font-size: 0.875em;
            color: #dc3545;
        }
        .is-invalid ~ .invalid-feedback {
            display: block;
        }
        .nic-format-hint {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.25rem;
        }
        .header {
            background-color: #f8f9fa;
            padding: 1.5rem;
            border-radius: 0.5rem;
            margin-bottom: 2rem;
            border: 1px solid #dee2e6;
        }
        .header h1 {
            color: #0d6efd;
            font-weight: 700;
        }
        .form-container {
            background-color: #fff;
            padding: 2rem;
            border-radius: 0.5rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.05);
        }
        .dynamic-field-row {
            transition: all 0.3s ease;
        }
        .dynamic-field-row:hover {
            background-color: #f8f9fa;
        }
        .subject-grade-row {
            margin-bottom: 10px;
        }
    </style>
</head>
<body class="bg-light">
    <?php include '../include/sidebar.php'; ?>
    
    <!-- Mobile Navigation -->
    <nav class="navbar navbar-light navbar-mobile d-lg-none">
        <button class="btn btn-outline-secondary sidebar-toggler" id="sidebarToggler">
            <i class="fas fa-bars"></i>
        </button>
        <span class="navbar-brand mb-0 h1"><?= $isEditMode ? 'Edit Student' : 'Add Student' ?></span>
        <div class="d-flex align-items-center">
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" id="dropdownUser" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar me-2"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                    <span><?= htmlspecialchars($_SESSION['full_name']) ?> (<?= ucfirst($_SESSION['user_type']) ?>)</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownUser">
                    <li><a class="dropdown-item" href="./Profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="./logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <div class="container-fluid py-4">
            <?php if ($flash_success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($flash_success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($flash_error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($flash_error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <div class="form-container">
                <form method="POST" id="studentForm" action="process_student.php" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="form_type" value="<?= $isEditMode ? 'edit_student' : 'add_student_advanced' ?>">
                    <?php if ($isEditMode) : ?>
                        <input type="hidden" name="student_id" value="<?= htmlspecialchars($editStudent['student_id']) ?>">
                    <?php endif; ?>

                    <!-- Header and Form fields -->
                    <div class="header text-center mb-4">
                        <h1>H & D NURSING SCHOOL</h1>
                        <p class="mb-1"><strong>HOT LINE:</strong> 070 7400012</p>
                        <p class="mb-1"><strong>E-Mail:</strong> hudursingscheele@gmail.com</p>
                        <p><strong>Website:</strong> hndnts.lk</p>
                        <h3 class="mt-3">ADMISSION FORM</h3>
                    </div>

                    <pre>
                        <?php //var_dump($_SESSION); ?>
                    </pre>
                    <!-- Office Use Section -->
                    <h5 class="section-title">OFFICE USE</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="first_name" class="form-label required">First Name</label>
                                <input type="text" class="form-control" name="first_name" id="first_name" 
                                       value="<?= htmlspecialchars($editStudent['first_name']) ?>" 
                                       style="text-transform: uppercase;" oninput="this.value = this.value.toUpperCase()" required>
                                <div class="invalid-feedback">Please provide first name</div>

                                <label for="last_name" class="form-label required mt-2">Last Name</label>
                                <input type="text" class="form-control" name="last_name" id="last_name" 
                                       value="<?= htmlspecialchars($editStudent['last_name']) ?>" 
                                       style="text-transform: uppercase;" oninput="this.value = this.value.toUpperCase()" required>
                                <div class="invalid-feedback">Please provide last name</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="admission_no" class="form-label">Admission No.</label>
                                    <input type="text" class="form-control" name="admission_no" id="admission_no" 
                                           value="<?= htmlspecialchars($editStudent['student_code']) ?>" readonly>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="course_id" class="form-label required">Course</label>
                                    <select class="form-select" name="course_id" id="course_id" required>
                                        <option value="">Select Course</option>
                                        <?php foreach ($courses as $course) : ?>
                                            <option value="<?= htmlspecialchars($course['course_id']) ?>" 
                                                <?= ($editStudent['course_id'] == $course['course_id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($course['course_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Please select a course</div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="batch_number" class="form-label required">Batch</label>
                                    <input type="text" class="form-control" name="batch_number" id="batch_number" 
                                           value="<?= htmlspecialchars($editStudent['batch_number']) ?>" 
                                           placeholder="e.g., 24" required>
                                    <div class="invalid-feedback">Please provide batch number</div>
                                </div>
                            </div>
                            <div class="row pt-2">
                                <div class="col-md-4 mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="result_sheet_copy" id="result_sheet_copy" value="1" 
                                               <?= $editStudent['result_sheet_copy'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="result_sheet_copy">Result Sheet Copy</label>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="nic_copy" id="nic_copy" value="1" 
                                               <?= $editStudent['nic_copy'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="nic_copy">N.I.C Copy</label>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="birth_cert_copy" id="birth_cert_copy" value="1" 
                                               <?= $editStudent['birth_cert_copy'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="birth_cert_copy">B.C Copy</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Personal Information Section -->
                    <h5 class="section-title">PERSONAL INFORMATION</h5>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nic_no" class="form-label required">N.I.C No</label>
                            <input type="text" class="form-control" name="nic_no" id="nic_no" 
                                   value="<?= htmlspecialchars($editStudent['nic_no']) ?>" 
                                   pattern="^([0-9]{9}[xXvV]|[0-9]{12})$" required>
                            <div class="invalid-feedback">Please provide a valid NIC number (9 digits with X/V or 12 digits)</div>
                            <small class="nic-format-hint">Format: 123456789V or 123456789012</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label required">E-Mail ID</label>
                            <input type="email" class="form-control" name="email" id="email" 
                                   value="<?= htmlspecialchars($editStudent['email']) ?>" required>
                            <div class="invalid-feedback">Please provide a valid email</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="occupation" class="form-label required">Occupation</label>
                            <input type="text" class="form-control" name="occupation" id="occupation" 
                                   value="<?= htmlspecialchars($editStudent['occupation']) ?>" required>
                            <div class="invalid-feedback">Please provide occupation</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="mobile" class="form-label required">Mobile Number</label>
                            <input type="tel" class="form-control" name="mobile" id="mobile" 
                                   value="<?= htmlspecialchars($editStudent['mobile'] ?: $editStudent['phone']) ?>" 
                                   pattern="^[0-9]{10}$" required>
                            <div class="invalid-feedback">Please provide a valid 10-digit mobile number</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="home_phone" class="form-label">Home Number</label>
                            <input type="tel" class="form-control" name="home_phone" id="home_phone" 
                                   value="<?= htmlspecialchars($editStudent['home_phone']) ?>"
                                   pattern="^[0-9]{10}$">
                            <div class="invalid-feedback">Please provide a valid 10-digit phone number</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required">Date of Birth</label>
                            <div class="row g-2">
                                
                            <?php 
                                $dateofbirth = $editStudent['date_of_birth'] ?? '';
                                $dob = $dateofbirth ? explode('-', $dateofbirth) : ['', '', ''];
                                //echo $dob[2];
                                $dobyear = $dob[0];
                                $dobmonth = $dob[1];
                                $dobday = $dob[2];
                            ?>

                                <div class="col-4">
                                    <select class="form-select" name="dob_year" id="dob_year" required>
                                        <option value="">Year</option>
                                        <?php for ($year = date('Y') - 10; $year >= 1950; $year--) : ?>
                                            <option value="<?= $year ?>" <?= ($dobyear == $year) ? 'selected' : '' ?>>
                                                <?= $year ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                    <div class="invalid-feedback">Year required</div>
                                </div>
                                <div class="col-4">
                                    <select class="form-select" name="dob_month" id="dob_month" required>
                                        <option value="">Month</option>
                                        <?php for ($month = 1; $month <= 12; $month++) : ?>
                                            <option value="<?= $month ?>" <?= ($dobmonth == $month) ? 'selected' : '' ?>>
                                                <?= date('F', mktime(0, 0, 0, $month, 1)) ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                    <div class="invalid-feedback">Month required</div>
                                </div>
                                <div class="col-4">
                                    <select class="form-select" name="dob_day" id="dob_day" required>
                                        <option value="">Day</option>
                                        <?php for ($day = 1; $day <= 31; $day++) : ?>
                                            <option value="<?= $day ?>" <?= ($dobday == $day) ? 'selected' : '' ?>>
                                                <?= $day ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                    <div class="invalid-feedback">Day required</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="gender" class="form-label required">Gender</label>
                            <select class="form-select" name="gender" id="gender" required>
                                <option value="">Select Gender</option>
                                <option value="Male" <?= ($editStudent['gender'] == 'Male') ? 'selected' : '' ?>>Male</option>
                                <option value="Female" <?= ($editStudent['gender'] == 'Female') ? 'selected' : '' ?>>Female</option>
                            </select>
                            <div class="invalid-feedback">Please select gender</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="marital_status" class="form-label required">Marital Status</label>
                            <select class="form-select" name="marital_status" id="marital_status" required>
                                <option value="">Select Status</option>
                                <option value="Single" <?= ($editStudent['marital_status'] == 'Single') ? 'selected' : '' ?>>Single</option>
                                <option value="Married" <?= ($editStudent['marital_status'] == 'Married') ? 'selected' : '' ?>>Married</option>
                            </select>
                            <div class="invalid-feedback">Please select marital status</div>
                        </div>
                    </div>

                    <!-- Address Section -->
                    <div class="mb-3">
                        <label for="address" class="form-label required">Address</label>
                        <textarea class="form-control" name="address" id="address" rows="2" required><?= htmlspecialchars($editStudent['address']) ?></textarea>
                        <div class="invalid-feedback">Please provide address</div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="city" class="form-label required">City</label>
                            <input type="text" class="form-control" name="city" id="city" 
                                   value="<?= htmlspecialchars($editStudent['city']) ?>" required>
                            <div class="invalid-feedback">Please provide city</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="district" class="form-label">District</label>
                            <input type="text" class="form-control" name="district" id="district" 
                                   value="<?= htmlspecialchars($editStudent['district']) ?>">
                        </div>
                    </div>

                    <!-- Parent/Guardian Information -->
                    <h5 class="section-title">PARENT/GUARDIAN INFORMATION</h5>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="guardian_name" class="form-label required">Parent/Guardian's Name</label>
                            <input type="text" class="form-control" name="guardian_name" id="guardian_name" 
                                   value="<?= htmlspecialchars($editStudent['guardian_name']) ?>" required>
                            <div class="invalid-feedback">Please provide guardian name</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="guardian_contact" class="form-label required">Contact Number</label>
                            <input type="tel" class="form-control" name="guardian_contact" id="guardian_contact" 
                                value="<?= htmlspecialchars($editStudent['guardian_phone'] ?? '') ?>" 
                                pattern="^[0-9]{10}$" required>
                            <div class="invalid-feedback">Please provide a valid 10-digit contact number</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="grama_niladari_div" class="form-label">Grama Niladary Division</label>
                            <input type="text" class="form-control" name="grama_niladari_div" id="grama_niladari_div" 
                                   value="<?= htmlspecialchars($editStudent['grama_niladari_div']) ?>">
                        </div>
                    </div>

                    <!-- Education Qualifications -->
                    <h5 class="section-title">EDUCATION QUALIFICATION</h5>
                    <?php $grades = ['A', 'B', 'C', 'S', 'W']; ?>
                    <div class="mb-3">
                        <label class="form-label">G.C.E O/L Examination</label>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <input type="text" class="form-control" name="ol_index_no" placeholder="Index No" 
                                       value="<?= htmlspecialchars($olQualifications['index_no']) ?>">
                            </div>
                            <div class="col-md-6">
                                <input type="text" class="form-control" name="ol_year" placeholder="Year" 
                                       value="<?= htmlspecialchars($olQualifications['year']) ?>">
                            </div>
                        </div>
                        <div class="row">
                            <?php for ($i = 1; $i <= 10; $i++) : ?>
                            <div class="col-md-6 mb-2 subject-grade-row">
                                <div class="input-group">
                                    <input type="text" class="form-control" name="ol_subject_<?= $i ?>" placeholder="Subject <?= $i ?>" 
                                           value="<?= htmlspecialchars($olQualifications['subject_'.$i] ?? '') ?>">
                                    <select class="form-select" name="ol_grade_<?= $i ?>" style="max-width: 100px;">
                                        <option value="">Grade</option>
                                        <?php foreach ($grades as $grade) : ?>
                                            <option value="<?= $grade ?>" 
                                                <?= (($olQualifications['grade_'.$i] ?? '') == $grade) ? 'selected' : '' ?>>
                                                <?= $grade ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">G.C.E A/L Examination</label>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <input type="text" class="form-control" name="al_index_no" placeholder="Index No" 
                                       value="<?= htmlspecialchars($alQualifications['index_no']) ?>">
                            </div>
                            <div class="col-md-6">
                                <input type="text" class="form-control" name="al_year" placeholder="Year" 
                                       value="<?= htmlspecialchars($alQualifications['year']) ?>">
                            </div>
                        </div>
                        <div class="row">
                            <?php for ($i = 1; $i <= 4; $i++) : ?>
                            <div class="col-md-6 mb-2 subject-grade-row">
                                <div class="input-group">
                                    <input type="text" class="form-control" name="al_subject_<?= $i ?>" placeholder="Subject <?= $i ?>" 
                                           value="<?= htmlspecialchars($alQualifications['subject_'.$i] ?? '') ?>">
                                    <select class="form-select" name="al_grade_<?= $i ?>" style="max-width: 100px;">
                                        <option value="">Grade</option>
                                        <?php foreach ($grades as $grade) : ?>
                                            <option value="<?= $grade ?>" 
                                                <?= (($alQualifications['grade_'.$i] ?? '') == $grade) ? 'selected' : '' ?>>
                                                <?= $grade ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <!-- Dynamic Sections -->
                    <h5 class="section-title">PROFESSIONAL QUALIFICATION</h5>
                    <div id="professionalQualsContainer">
                        <?php if (!empty($professionalQuals)) : foreach ($professionalQuals as $index => $qual) : ?>
                        <div class="mb-2 dynamic-field-row">
                            <div class="input-group">
                                <input type="hidden" name="professional_qual_id[]" value="<?= htmlspecialchars($qual['id'] ?? '') ?>">
                                <input type="text" class="form-control" name="professional_qual[]" 
                                       value="<?= htmlspecialchars($qual['qualification']) ?>">
                                <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; else : ?>
                        <div class="mb-2 dynamic-field-row">
                            <div class="input-group">
                                <input type="hidden" name="professional_qual_id[]" value="">
                                <input type="text" class="form-control" name="professional_qual[]">
                                <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addProfessionalQualField()">
                        <i class="fas fa-plus"></i> Add Another
                    </button>

                    <h5 class="section-title">OTHER QUALIFICATIONS</h5>
                    <div id="otherQualsContainer">
                        <?php if (!empty($otherQuals)) : foreach ($otherQuals as $index => $qual) : ?>
                        <div class="mb-2 dynamic-field-row">
                            <div class="input-group">
                                <input type="hidden" name="other_qual_id[]" value="<?= htmlspecialchars($qual['id'] ?? '') ?>">
                                <input type="text" class="form-control" name="other_qual[]" 
                                       value="<?= htmlspecialchars($qual['qualification']) ?>">
                                <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; else : ?>
                        <div class="mb-2 dynamic-field-row">
                            <div class="input-group">
                                <input type="hidden" name="other_qual_id[]" value="">
                                <input type="text" class="form-control" name="other_qual[]">
                                <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addOtherQualField()">
                        <i class="fas fa-plus"></i> Add Another
                    </button>

                    <h5 class="section-title">NON-RELATED REFEREES</h5>
                    <div id="refereesContainer">
                        <?php if (!empty($referees)) : foreach ($referees as $index => $referee) : ?>
                        <div class="row g-2 mb-2 dynamic-field-row">
                            <div class="col-md-4">
                                <input type="hidden" name="referee_id[]" value="<?= htmlspecialchars($referee['id'] ?? '') ?>">
                                <input type="text" class="form-control" name="referee_name[]" placeholder="Name" 
                                       value="<?= htmlspecialchars($referee['name']) ?>">
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="referee_phone[]" placeholder="Phone Number" 
                                       value="<?= htmlspecialchars($referee['phone']) ?>">
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="referee_position[]" placeholder="Position" 
                                       value="<?= htmlspecialchars($referee['position']) ?>">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i> Remove
                                </button>
                            </div>
                        </div>
                        <?php endforeach; else : ?>
                        <div class="row g-2 mb-2 dynamic-field-row">
                            <div class="col-md-4">
                                <input type="hidden" name="referee_id[]" value="">
                                <input type="text" class="form-control" name="referee_name[]" placeholder="Name">
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="referee_phone[]" placeholder="Phone Number">
                            </div>
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="referee_position[]" placeholder="Position">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="$(this).closest('.dynamic-field-row').remove()">
                                    <i class="fas fa-times"></i> Remove
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addRefereeField()">
                        <i class="fas fa-plus"></i> Add Referee
                    </button>

                    <!-- Declaration & Signature -->
                    <h5 class="section-title">DECLARATION OF THE APPLICANT</h5>
                    <p>(a) I respectfully declare that the particulars furnished by me in this application are true and correct...<br>(b) I shall not subsequently change any information stated above.</p>
                    <div class="row mt-4">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date</label>
                            <input type="text" class="form-control" value="<?= date('Y-m-d') ?>" readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required">Student Signature</label>
                            <div class="signature-container">
                                <canvas id="signature-pad"></canvas>
                                <div class="signature-clear-btn">
                                    <button type="button" id="clear-signature" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-eraser"></i>
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted d-block mt-1">Sign using your finger or mouse.</small>
                            <input type="hidden" id="signature-data" name="signature_data" value="<?= htmlspecialchars($editStudent['signature_data']) ?>">
                            <div class="invalid-feedback">Please provide your signature</div>
                        </div>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4 border-top pt-3">
                        <a href="students.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i> Cancel
                        </a>
                        <button type="button" class="btn btn-outline-danger" onclick="clearAllFields()">
                            <i class="fas fa-trash me-1"></i> Clear Form
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i> <?= $isEditMode ? 'Update Student' : 'Submit Application' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>

    <script>
    $(document).ready(function() {
        // Sidebar toggle functionality
        $('#sidebarToggler').click(function() {
            $('.sidebar').toggleClass('show');
            $('#sidebarBackdrop').toggle();
        });

        $('#sidebarBackdrop').click(function() {
            $('.sidebar').removeClass('show');
            $(this).hide();
        });

        // Signature Pad Implementation
        let signaturePad;
        const canvas = document.getElementById('signature-pad');
        const isEditMode = <?= $isEditMode ? 'true' : 'false' ?>;

        function initSignaturePad() {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
            canvas.getContext('2d').scale(ratio, ratio);
            
            signaturePad = new SignaturePad(canvas, {
                backgroundColor: 'rgb(255, 255, 255)',
                minWidth: 1,
                maxWidth: 3,
                penColor: "rgb(0, 0, 0)",
                onEnd: function() {
                    $('#signature-data').val(signaturePad.toDataURL());
                    $('#signature-data').removeClass('is-invalid');
                }
            });
            
            <?php if (!empty($editStudent['signature_data'])) : ?>
                signaturePad.fromDataURL('<?= $editStudent['signature_data'] ?>');
                $('#signature-data').val('<?= $editStudent['signature_data'] ?>');
            <?php endif; ?>
        }

        $('#clear-signature').click(function() {
            signaturePad.clear();
            $('#signature-data').val('');
            $('#signature-data').removeClass('is-invalid');
        });

        initSignaturePad();

        // Field Validation Functions
        function validateField($field) {
            const value = $field.val().trim();
            const name = $field.attr('name') || $field.attr('id');
            
            if ($field.prop('required') && !value) {
                $field.addClass('is-invalid');
                return false;
            }
            
            if (name === 'nic_no' && value && !/^([0-9]{9}[vVxX]|[0-9]{12})$/.test(value)) {
                $field.addClass('is-invalid'); return false;
            }
            if (name === 'email' && value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                $field.addClass('is-invalid'); return false;
            }
            if ((name === 'mobile' || name === 'home_phone' || name === 'guardian_contact') && value && !/^[0-9]{10}$/.test(value)) {
                 $field.addClass('is-invalid'); return false;
            }
            
            $field.removeClass('is-invalid');
            return true;
        }

        // Attach validation to fields
        $('[required]').on('blur input', function() {
            validateField($(this));
        });

        $('#dob_year, #dob_month, #dob_day').on('change', function() {
            const year = $('#dob_year').val();
            const month = $('#dob_month').val();
            const day = $('#dob_day').val();
            if (year && month && day) {
                const dateObj = new Date(year, month - 1, day);
                const isValidDate = (dateObj.getFullYear() == year && (dateObj.getMonth() + 1) == month && dateObj.getDate() == day);
                if (!isValidDate) {
                    $('#dob_year, #dob_month, #dob_day').addClass('is-invalid');
                } else {
                    $('#dob_year, #dob_month, #dob_day').removeClass('is-invalid');
                }
            }
        });

        // Form submission handler
        $('#studentForm').submit(function(e) {
            // Update signature data before validation
            if (!signaturePad.isEmpty()) {
                $('#signature-data').val(signaturePad.toDataURL());
            } else {
                $('#signature-data').val('');
            }

            let isValid = true;
            let firstErrorField = null;
            const fieldNames = {
                'first_name': 'First Name', 'last_name': 'Last Name',
                'course_id': 'Course', 'batch_number': 'Batch', 'nic_no': 'NIC Number',
                'email': 'Email', 'occupation': 'Occupation', 'mobile': 'Mobile Number',
                'dob_year': 'Date of Birth (Year)', 'dob_month': 'Date of Birth (Month)',
                'dob_day': 'Date of Birth (Day)', 'gender': 'Gender', 'marital_status': 'Marital Status',
                'address': 'Address', 'city': 'City', 'guardian_name': 'Guardian Name',
                'guardian_contact': 'Guardian Contact', 'signature_data': 'Signature'
            };

            // Validate all required fields
            $('[required]').each(function() {
                if (!validateField($(this))) {
                    isValid = false;
                    if (!firstErrorField) firstErrorField = $(this);
                }
            });

            // Validate signature for new students
            if (!isEditMode && $('#signature-data').val() === '') {
                $('#signature-data').addClass('is-invalid');
                isValid = false;
                if (!firstErrorField) firstErrorField = $('#signature-data');
            } else {
                $('#signature-data').removeClass('is-invalid');
            }

            if (!isValid) {
                e.preventDefault();
                
                let errorFields = [];
                $('.is-invalid').each(function() {
                    const name = $(this).attr('name') || $(this).attr('id');
                    if (fieldNames[name] && !errorFields.includes(fieldNames[name])) {
                        if (name.startsWith('dob_') && !errorFields.includes('Date of Birth')) {
                            errorFields.push('Date of Birth');
                        } else if (!name.startsWith('dob_')) {
                             errorFields.push(fieldNames[name]);
                        }
                    }
                });

                Swal.fire({
                    icon: 'error',
                    title: 'Form Validation Error',
                    html: 'Please complete the following required fields:<br><br>' + 
                          errorFields.map(f => `• ${f}`).join('<br>'),
                    scrollbarPadding: false,
                    confirmButtonText: 'OK',
                });

                if (firstErrorField) {
                    $('html, body').animate({
                        scrollTop: firstErrorField.closest('.mb-3').offset().top - 100
                    }, 500);
                }
                return false;
            }
            
            // Show loading state
            const submitBtn = $('button[type="submit"]');
            submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Processing...');
        });

        // Dynamic Field Functions
        window.addProfessionalQualField = function() {
            const html = `
                <div class="mb-2 dynamic-field-row">
                    <div class="input-group">
                        <input type="hidden" name="professional_qual_id[]" value="">
                        <input type="text" class="form-control" name="professional_qual[]" placeholder="Professional qualification">
                        <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>`;
            $('#professionalQualsContainer').append(html);
        };

        window.addOtherQualField = function() {
            const html = `
                <div class="mb-2 dynamic-field-row">
                    <div class="input-group">
                        <input type="hidden" name="other_qual_id[]" value="">
                        <input type="text" class="form-control" name="other_qual[]" placeholder="Other qualification">
                        <button type="button" class="btn btn-outline-danger" onclick="$(this).closest('.dynamic-field-row').remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>`;
            $('#otherQualsContainer').append(html);
        };

        window.addRefereeField = function() {
            const html = `
                <div class="row g-2 mb-2 dynamic-field-row">
                    <div class="col-md-4">
                        <input type="hidden" name="referee_id[]" value="">
                        <input type="text" class="form-control" name="referee_name[]" placeholder="Name">
                    </div>
                    <div class="col-md-3">
                        <input type="text" class="form-control" name="referee_phone[]" placeholder="Phone Number">
                    </div>
                    <div class="col-md-3">
                        <input type="text" class="form-control" name="referee_position[]" placeholder="Position">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="$(this).closest('.dynamic-field-row').remove()">
                            <i class="fas fa-times"></i> Remove
                        </button>
                    </div>
                </div>`;
            $('#refereesContainer').append(html);
        };

        window.clearAllFields = function() {
            Swal.fire({
                title: 'Clear Form?', 
                text: "This will reset all fields. This cannot be undone.", 
                icon: 'warning',
                showCancelButton: true, 
                confirmButtonColor: '#d33', 
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, clear it!', 
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#studentForm')[0].reset();
                    $('#admission_no').val('');
                    signaturePad.clear();
                    $('#signature-data').val('');
                    $('#professionalQualsContainer, #otherQualsContainer, #refereesContainer').find('.dynamic-field-row:not(:first)').remove();
                    $('#professionalQualsContainer input, #otherQualsContainer input, #refereesContainer input').val('');
                    $('.is-invalid').removeClass('is-invalid');
                    Swal.fire('Cleared!', 'The form has been reset.', 'success');
                }
            });
        };
    });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    // Show success message if exists
    <?php if (isset($_SESSION['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Success',
            text: '<?php echo $_SESSION['success']; ?>',
            timer: 3000,
            showConfirmButton: false
        });
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    // Show error message if exists
    <?php if (isset($_SESSION['error'])): ?>
        Swal.fire({
            icon: 'error',
            title: 'Error',
            html: '<?php echo $_SESSION['error']; ?>'
        });
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    </script>
    
</body>
</html>