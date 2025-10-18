<?php
require_once '../include/config.php';

// Set default timezone
date_default_timezone_set('Asia/Colombo');

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->beginTransaction();

        // Get form type and student ID
        $formType = $_POST['form_type'] ?? '';
        $studentId = !empty($_POST['student_id']) ? (int)$_POST['student_id'] : null;
        $isEditMode = ($formType === 'edit_student');

        // Validate required fields
        $requiredFields = [
            'first_name' => 'First Name',
            'last_name' => 'Last Name',
            'course_id' => 'Course',
            'nic_no' => 'NIC Number',
            'email' => 'Email',
            'occupation' => 'Occupation',
            'mobile' => 'Mobile Number',
            'dob_year' => 'Date of Birth (Year)',
            'dob_month' => 'Date of Birth (Month)',
            'dob_day' => 'Date of Birth (Day)',
            'gender' => 'Gender',
            'marital_status' => 'Marital Status',
            'address' => 'Address',
            'guardian_name' => 'Guardian Name',
            'guardian_contact' => 'Guardian Contact'
        ];

        $errors = [];
        foreach ($requiredFields as $field => $name) {
            if (empty(trim($_POST[$field] ?? ''))) {
                $errors[] = "The field $name is required.";
            }
        }

        // Validate date
        if (!checkdate((int)$_POST['dob_month'], (int)$_POST['dob_day'], (int)$_POST['dob_year'])) {
            $errors[] = "Invalid date of birth.";
        }

        // Validate email format
        if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format.";
        }

        // Validate NIC format (9 digits with V/X or 12 digits)
        $nic_no = strtoupper(trim($_POST['nic_no']));
        if (!preg_match('/^([0-9]{9}[VX]|[0-9]{12})$/', $nic_no)) {
            $errors[] = "Invalid NIC format. Please use 9 digits with V/X or 12 digits.";
        }

        // If there are errors, redirect back
        if (!empty($errors)) {
            $_SESSION['form_data'] = $_POST;
            $_SESSION['error'] = implode('<br>', $errors);
            header("Location: student_form.php" . ($isEditMode ? "?edit=$studentId" : ""));
            exit();
        }

        // Combine date parts into a single date string
        $dateOfBirth = sprintf('%04d-%02d-%02d', 
            (int)$_POST['dob_year'], 
            (int)$_POST['dob_month'], 
            (int)$_POST['dob_day']
        );

        // Prepare student data
        $studentData = [
            'first_name' => htmlspecialchars(trim($_POST['first_name'])),
            'last_name' => htmlspecialchars(trim($_POST['last_name'])),
            'course_id' => (int)$_POST['course_id'],
            'email' => filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL),
            'phone' => preg_replace('/[^0-9]/', '', $_POST['mobile']),
            'address' => htmlspecialchars(trim($_POST['address'])),
            'date_of_birth' => $dateOfBirth,
            'gender' => htmlspecialchars(trim($_POST['gender'])),
            'guardian_name' => htmlspecialchars(trim($_POST['guardian_name'])),
            'guardian_phone' => preg_replace('/[^0-9]/', '', $_POST['guardian_contact']),
            'guardian_relation' => 'Parent/Guardian',
            'status' => 'active',
            'nic_no' => $nic_no,
            'occupation' => htmlspecialchars(trim($_POST['occupation'])),
            'marital_status' => htmlspecialchars(trim($_POST['marital_status'])),
            'city' => isset($_POST['city']) ? htmlspecialchars(trim($_POST['city'])) : '',
            'district' => isset($_POST['district']) ? htmlspecialchars(trim($_POST['district'])) : '',
            'grama_niladari_div' => isset($_POST['grama_niladari_div']) ? htmlspecialchars(trim($_POST['grama_niladari_div'])) : '',
            'signature_data' => $_POST['signature_data'] ?? '',
            'batch_number' => isset($_POST['batch_number']) ? (int)$_POST['batch_number'] : 0,
            'result_sheet_copy' => isset($_POST['result_sheet_copy']) ? 1 : 0,
            'nic_copy' => isset($_POST['nic_copy']) ? 1 : 0,
            'birth_cert_copy' => isset($_POST['birth_cert_copy']) ? 1 : 0,
            'home_phone' => isset($_POST['home_phone']) ? preg_replace('/[^0-9]/', '', $_POST['home_phone']) : '',
            'updated_at' => date('Y-m-d H:i:s'),
            'created_by' => $_SESSION['user_id'],
            'full_name' => htmlspecialchars(trim($_POST['first_name'] . ' ' . $_POST['last_name']))
        ];

        if ($formType === 'add_student_advanced') {
            // Add enrollment date only for new students
            $studentData['enrollment_date'] = date('Y-m-d');
            
            // Insert student data without student_code first
            $columns = implode(', ', array_keys($studentData));
            $placeholders = ':' . implode(', :', array_keys($studentData));
            
            $stmt = $conn->prepare("INSERT INTO students ($columns) VALUES ($placeholders)");
            $stmt->execute($studentData);
            
            $studentId = $conn->lastInsertId();
            
            // Generate admission number
            $admissionNo = generateAdmissionNo($conn, $studentData['last_name'], $studentData['course_id'], $studentData['batch_number'], $studentId);
            
            // Update with generated admission number
            $stmt = $conn->prepare("UPDATE students SET student_code = :student_code WHERE student_id = :student_id");
            $stmt->execute([
                'student_code' => $admissionNo,
                'student_id' => $studentId
            ]);

            $_SESSION['success'] = "Student added successfully!";
        } elseif ($formType === 'edit_student' && $studentId) {
            // Update existing student
            $studentData['student_code'] = $_POST['admission_no'] ?? '';
            
            $setParts = [];
            foreach ($studentData as $key => $value) {
                $setParts[] = "$key = :$key";
            }
            $setClause = implode(', ', $setParts);

            $studentData['student_id'] = $studentId;

            $stmt = $conn->prepare("UPDATE students SET $setClause WHERE student_id = :student_id");
            $stmt->execute($studentData);

            $_SESSION['success'] = "Student updated successfully!";
        }

        // Handle qualifications if we have a student ID
        if ($studentId) {
            // Handle O/L qualifications
            handleQualifications($conn, $studentId, 'student_ol_qualifications', [
                'index_no' => $_POST['ol_index_no'] ?? '',
                'year' => $_POST['ol_year'] ?? ''
            ], 'ol_', 10);

            // Handle A/L qualifications
            handleQualifications($conn, $studentId, 'student_al_qualifications', [
                'index_no' => $_POST['al_index_no'] ?? '',
                'year' => $_POST['al_year'] ?? ''
            ], 'al_', 4);

            // Handle professional qualifications
            handleDynamicFields($conn, $studentId, 'student_professional_quals', $_POST['professional_qual'] ?? [], 'qualification');

            // Handle other qualifications
            handleDynamicFields($conn, $studentId, 'student_other_quals', $_POST['other_qual'] ?? [], 'qualification');

            // Handle referees
            handleReferees($conn, $studentId, $_POST['referee_name'] ?? [], $_POST['referee_phone'] ?? [], $_POST['referee_position'] ?? []);
        }

        $conn->commit();
        header("Location: students.php");
        exit();
    } catch (PDOException $e) {
        $conn->rollBack();
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error'] = "A database error occurred. Please try again." . $e->getMessage();
        $_SESSION['form_data'] = $_POST;
        // header("Location: student_form.php" . ($isEditMode ? "?edit=$studentId" : ""));
        exit();
    } catch (Exception $e) {
        $conn->rollBack();
        error_log("Error: " . $e->getMessage());
        $_SESSION['error'] = $e->getMessage();
        $_SESSION['form_data'] = $_POST;
        // header("Location: student_form.php" . ($isEditMode ? "?edit=$studentId" : ""));
        exit();
    }
} else {
    $_SESSION['error'] = "Invalid request method.";
    header("Location: students.php");
    exit();

}

/**
 * Generate admission number based on student details
 */
function generateAdmissionNo($conn, $lastName, $courseId, $batchNumber, $studentId) {
    // Get course details
    $stmt = $conn->prepare("SELECT course_name FROM courses WHERE course_id = ?");
    $stmt->execute([$courseId]);
    $course = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get branch details
    $stmt = $conn->prepare("SELECT branch_name FROM branches WHERE branch_id = ?");
    $stmt->execute([$_SESSION['branch_id']]);
    $branch = $stmt->fetch(PDO::FETCH_ASSOC);

    $courseInitial = 'C';
    if ($course && !empty($course['course_name'])) {
        $courseInitial = strtoupper(substr($course['course_name'], 0, 1));
    }
    
    $branchInitial = 'B';
    if ($branch && !empty($branch['branch_name'])) {
        $branchInitial = strtoupper(substr($branch['branch_name'], 0, 1));
    }

    $batchNumber = str_pad($batchNumber, 2, '0', STR_PAD_LEFT); 
    $prefix = $branchInitial . $courseInitial . "/" . $batchNumber . "/";

    // Get the last admission number with this prefix
    $stmt = $conn->prepare("SELECT student_code FROM students WHERE student_code LIKE ? ORDER BY student_id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    
    $lastNumber = 0;
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $lastCode = $row['student_code'];
        $lastNumber = (int)substr($lastCode, strlen($prefix));
    }

    $newNumber = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
    return $prefix . $newNumber;
}

/**
 * Handle qualifications (O/L and A/L)
 */
// handleQualifications($conn, $studentId, 'student_ol_qualifications', ['index_no' => $_POST['ol_index_no'] ?? '', 'year' => $_POST['ol_year'] ?? ''], 'ol_', 10);

function handleQualifications($conn, $studentId, $table, $baseData, $prefix, $subjectCount) {
    // Delete existing records
    $stmt = $conn->prepare("DELETE FROM $table WHERE student_id = ?");
    $stmt->execute([$studentId]);

    // Only insert if we have at least index_no or year
    if (!empty($baseData['index_no']) || !empty($baseData['year'])) {
        $qualData = [
            'student_id' => $studentId,
            'index_no' => htmlspecialchars(trim($baseData['index_no'])),
            'year' => htmlspecialchars(trim($baseData['year']))
        ];

        // Add subjects and grades
        for ($i = 1; $i <= $subjectCount; $i++) {
            $subjectKey = $prefix . 'subject_' . $i; //ol_subject_1
            $gradeKey = $prefix . 'grade_' . $i; //ol_grade_1
            
            if (isset($_POST[$subjectKey])) {
                $qualData['subject' . $i] = htmlspecialchars(trim($_POST[$subjectKey]));
            }
            if (isset($_POST[$gradeKey])) {
                $qualData['grade' . $i] = htmlspecialchars(trim($_POST[$gradeKey]));
            }
        }

        $columns = implode(', ', array_keys($qualData));
        $placeholders = ':' . implode(', :', array_keys($qualData));

        // echo "INSERT INTO $table ($columns) VALUES ($placeholders)";
        // exit();
        $stmt = $conn->prepare("INSERT INTO $table ($columns) VALUES ($placeholders)");
        $stmt->execute($qualData);
    }
}

/**
 * Handle dynamic fields (professional and other qualifications)
 */
function handleDynamicFields($conn, $studentId, $table, $items, $fieldName) {
    // Delete existing records
    $stmt = $conn->prepare("DELETE FROM $table WHERE student_id = ?");
    $stmt->execute([$studentId]);

    if (!empty($items)) {
        $stmt = $conn->prepare("INSERT INTO $table (student_id, $fieldName) VALUES (?, ?)");

        foreach ($items as $item) {
            $item = trim($item);
            if (!empty($item)) {
                $stmt->execute([
                    $studentId,
                    htmlspecialchars($item)
                ]);
            }
        }
    }
}

/**
 * Handle referees
 */
function handleReferees($conn, $studentId, $names, $phones, $positions) {
    // Delete existing records
    $stmt = $conn->prepare("DELETE FROM student_referees WHERE student_id = ?");
    $stmt->execute([$studentId]);

    if (!empty($names)) {
        $stmt = $conn->prepare("INSERT INTO student_referees (student_id, name, phone, position) VALUES (?, ?, ?, ?)");

        for ($i = 0; $i < count($names); $i++) {
            $name = trim($names[$i] ?? '');
            if (!empty($name)) {
                $stmt->execute([
                    $studentId,
                    htmlspecialchars($name),
                    preg_replace('/[^0-9]/', '', $phones[$i] ?? ''),
                    htmlspecialchars(trim($positions[$i] ?? ''))
                ]);
            }
        }
    }
}