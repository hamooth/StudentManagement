<?php

// In config.php or at the top of receipt.php
require_once __DIR__ . '/../Payment/vendor/autoload.php'; // Ensure the autoload file is included

// If user is already logged in, send them to the dashboard
if (isLoggedIn()) {
    header("Location: /Login/login.php");
    exit();
}

 // Start output buffering
session_start();

// Display all PHP errors for development
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);



// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'student_management_system'); // CHANGE this to your database name

$server = $_SERVER['HTTP_HOST'];
$path = "/StudentManagement"; ## CHANGE


$indexpage =  $path . "/index.php";
$allstudentspage = $path . "/Student/students.php";
$studentFormpage = $path . "/Student/student_form.php";
$attendancepage = $path . "/Student/attendance.php";
$coursespage = $path . "/Course/courses.php";
$course_enrollmentpage = $path . "/Course/course_enrollment.php";
$paymentspage = $path . "/Payment/payments.php";
$branchpage = $path . "/branch/branches.php";
$staffpage = $path . "/staff/staff.php";    
$reports = $path . "/Reports/reports.php";
$profilepage = $path . "/Profile.php";
$logoutpage = $path . "/Login/logout.php";
$loginpage = $path . "/Login/login.php";



if($_SERVER['REQUEST_URI'] == "/StudentManagement/Login/login.php"){  ### CHANGE
    if(isset($_SESSION['user_id'])){
        header("Location: $indexpage");
    }
}else{
    if(!isset($_SESSION['user_id'])){
        header("Location: $loginpage");
    }
}

// Create connection
try {
    $conn = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}


// Check if user is logged in
function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}



// Get user data
function getUserData()
{
    if (isLoggedIn()) {
        return $_SESSION;
    }
    return null;
}

// Check if user is admin
function isAdmin()
{
    return isLoggedIn() && $_SESSION['user_type'] == 'admin';
}

// Check if user is staff
function isStaff()
{
    return isLoggedIn() && $_SESSION['user_type'] == 'staff';
}

