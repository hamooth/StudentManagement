<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile | Student Management System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<style>
    /* --- COMBINED STYLESHEET --- */

    /* ------------------------------------------------------------------- Sidebar Styles------------------------------------------------------------------------------------------ */
    :root {
        --primary-color: #667eea;
        --secondary-color: #764ba2;
        --sidebar-width: 250px;
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background-color: #f8f9fa;
    }

    .sidebar-toggle {
        display: none;
        position: fixed;
        top: 15px;
        left: 15px;
        z-index: 1100;
        background: var(--primary-color);
        color: #fff;
        border: none;
        border-radius: 5px;
        padding: 8px 12px;
        font-size: 1.5rem;
        cursor: pointer;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }

    .main-content {
        margin-left: var(--sidebar-width);
        padding: 20px;
        transition: margin-left 0.3s;
    }

    .sidebar {
        background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
        color: white;
        height: 100vh;
        position: fixed;
        top: 0;
        left: 0;
        width: var(--sidebar-width);
        box-shadow: 5px 0 15px rgba(0, 0, 0, 0.1);
        z-index: 1000;
        transition: left 0.3s;
        display: flex;
        flex-direction: column;
    }

    .sidebar-content {
        overflow-y: auto;
        flex-grow: 1;
    }

    .sidebar-footer {
        flex-shrink: 0;
    }

    .sidebar-overlay {
        display: none;
    }

    @media (max-width: 991.98px) {
        .main-content {
            margin-left: 0;
        }

        .sidebar {
            left: calc(-1 * var(--sidebar-width));
            z-index: 1051;
        }

        .sidebar.active {
            left: 0;
        }

        .sidebar-toggle {
            display: block;
        }

        .sidebar-overlay {
            display: block;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(0, 0, 0, 0.4);
            z-index: 1050;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s, visibility 0.3s;
        }

        .sidebar.active~.sidebar-overlay {
            opacity: 1;
            visibility: visible;
        }
    }

    .user-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: rgba(255, 255, 255, 0.3);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }

    .sidebar .nav-link {
        color: rgba(255, 255, 255, 0.8);
        border-radius: 5px;
        transition: all 0.3s;
        padding: 10px 15px;
        display: flex;
        align-items: center;
        margin-bottom: 5px;
    }

    .sidebar .nav-link:hover,
    .sidebar .nav-link.active {
        background-color: rgba(255, 255, 255, 0.2);
        color: white;
        transform: translateX(5px);
    }

    .sidebar .nav-link i.fa-fw {
        margin-right: 12px;
        width: 20px;
        text-align: center;
    }

    .sidebar .nav-link[data-bs-toggle="collapse"] .fa-angle-down {
        transition: transform 0.3s;
        margin-left: auto;
    }

    .sidebar .nav-link[data-bs-toggle="collapse"][aria-expanded="true"] .fa-angle-down {
        transform: rotate(180deg);
    }

    .sidebar .collapse .nav-link {
        background: rgba(0, 0, 0, 0.1);
        padding-left: 30px;
        font-size: 0.9rem;
    }

    /* --------------------------------------------------------------- Profile Page Specific Styles ----------------------------------------------------------------------------*/
    .profile-header {
        background-color: #ffffff;
        border-radius: 10px;
        padding: 2rem;
        margin-bottom: 2rem;
        border: 1px solid #dee2e6;
    }

    .profile-avatar {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        background-color: var(--primary-color);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3rem;
        font-weight: bold;
        margin: 0 auto;
    }

    .password-section {
        background-color: #f1f5f9;
        border: 1px solid #dee2e6;
        border-radius: 10px;
        padding: 1.5rem;
        margin-top: 2rem;
    }

    /* --------------------------------------------------------------------- Welcome Card Styles ----------------------------------------------------------------- */
    .welcome-card {
        /* Use the same gradient as the sidebar for thematic consistency */
        background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
        border: none;
        /* Remove the default card border */
        border-radius: 10px;
        /* Match the border-radius of other elements */
        color: white;
        /* Set the default text color for all child elements to white */
        box-shadow: 0 6px 20px rgba(102, 126, 234, 0.35);
        /* A soft shadow using the primary color */
        overflow: hidden;
        /* Ensures content/icons don't spill out */
        position: relative;
        /* Needed for positioning the large icon effectively */
    }

    /* Style the title to be slightly bolder */
    .welcome-card .card-title {
        font-weight: 600;
    }

    /* Style the large icon to act as a background watermark */
    .welcome-card .fa-graduation-cap {
        position: relative;
        /* Allows slight adjustments */
        top: -5px;
        /* Minor vertical adjustment for better alignment */
    }

    /* --- Responsive Adjustments for Mobile --- */
    @media (max-width: 767.98px) {
        .welcome-card .row {
            /* Center all content on mobile screens */
            text-align: center;
        }

        .welcome-card .col-md-4.text-end {
            /* Override the desktop text-end alignment */
            text-align: center !important;
            margin-top: 1rem;
            /* Add some space between the text and the icon */
        }

        .welcome-card .fa-graduation-cap {
            font-size: 3.5rem;
            /* Make the icon slightly smaller on mobile */
            top: 0;
            /* Reset position adjustment */
        }
    }




    /* ----------------------------------------------- Dashboard Statistics & Activity Styles -------------------------------------------------------------------------- */

    /* --- Stat Card Styles (Total Students, etc.) --- */
    .stat-card {
        border: 1px solid #dee2e6;
        border-radius: 10px;
        /* Consistent with other cards */
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        background-color: #ffffff;
        height: 100%;
        /* Ensures cards in a row are the same height */
    }

    .stat-card:hover {
        transform: translateY(-5px);
        /* Lifts the card on hover */
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
    }

    .stat-card .card-body {
        padding: 1.25rem;
    }

    /* The number (e.g., total student count) */
    .stat-card h3 {
        font-weight: 700;
        color: var(--primary-color);
        /* Use theme color for emphasis */
    }

    /* The circular icon on the right */
    .stat-card .card-icon {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        background-color: var(--primary-color);
        background-image: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.75rem;
        box-shadow: 0 4px 10px rgba(102, 126, 234, 0.4);
    }


    /* --- Activity Card Styles (Recent Students, Payments, etc.) --- */
    .activity-card {
        border-radius: 10px;
        border: 1px solid #dee2e6;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        overflow: hidden;
        /* Important for table border radius */
        background-color: #ffffff;
        height: 100%;
    }

    .activity-card .card-header {
        background-color: #f8f9fa;
        /* A very light grey for the header */
        border-bottom: 1px solid #dee2e6;
        font-weight: 600;
        color: #495057;
    }

    .activity-card .btn-outline-primary {
        --bs-btn-border-color: var(--primary-color);
        --bs-btn-color: var(--primary-color);
        --bs-btn-hover-bg: var(--primary-color);
        --bs-btn-hover-border-color: var(--primary-color);
        --bs-btn-active-bg: var(--secondary-color);
        --bs-btn-active-border-color: var(--secondary-color);
        font-weight: 600;
        padding: 0.25rem 0.75rem;
        font-size: 0.8rem;
    }

    .activity-card .table {
        margin-bottom: 0;
        /* Remove default table margin */
    }

    .activity-card .table thead th {
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background-color: #f8f9fa;
        border-bottom-width: 1px;
        color: #6c757d;
    }

    .activity-card .table tbody tr:last-child td {
        border-bottom: none;
        /* Remove border from the last row */
    }

    .activity-card .table td {
        vertical-align: middle;
        padding: 0.9rem 1rem;
    }

    /* Custom badge style for dates */
    .badge-date {
        background-color: #e9ecef;
        color: #495057;
        font-weight: 500;
        padding: 0.4em 0.8em;
        border-radius: 20px;
        font-size: 0.75rem;
    }

    /* Style for currency amounts */
    .currency {
        font-weight: 600;
        color: #198754;
        /* A nice green for financial values */
    }


    /* --- Empty State (When no data is in a table) --- */
    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
        color: #adb5bd;
    }

    .empty-state i {
        font-size: 3rem;
        display: block;
        margin-bottom: 1rem;
    }

    /* --- Animation Styles --- */

    /* Keyframe for the slide-up effect */
    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Keyframe for the fade-in effect (used on table rows) */
    @keyframes fadeIn {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }

    /* Class to apply the slide-up animation */
    .animate-slide-up {
        animation: slideUp 0.6s ease-out forwards;
        opacity: 0;
        /* Start hidden */
    }

    /* Class to apply the fade-in animation */
    .animate-fade-in {
        animation: fadeIn 0.5s ease-out forwards;
        opacity: 0;
        /* Start hidden */
    }

    /* Staggered animation delays */
    .delay-1 {
        animation-delay: 0.1s;
    }

    .delay-2 {
        animation-delay: 0.2s;
    }

    .delay-3 {
        animation-delay: 0.3s;
    }

    .delay-4 {
        animation-delay: 0.4s;
    }

    /* Stagger the animation for each row in the recent activity tables */
    .activity-card tbody tr:nth-child(1) {
        animation-delay: 0.1s;
    }

    .activity-card tbody tr:nth-child(2) {
        animation-delay: 0.2s;
    }

    .activity-card tbody tr:nth-child(3) {
        animation-delay: 0.3s;
    }

    .activity-card tbody tr:nth-child(4) {
        animation-delay: 0.4s;
    }

    .activity-card tbody tr:nth-child(5) {
        animation-delay: 0.5s;
    }

    .activity-card tbody tr:nth-child(6) {
        animation-delay: 0.6s;
    }

    .activity-card tbody tr:nth-child(7) {
        animation-delay: 0.7s;
    }



    /* ========================================= */
    /*  Floating Action Button (FAB) with Options */
    /* ========================================= */

    /* Container for the entire FAB component */
    .fab-container {
        position: fixed;
        bottom: 2rem;
        right: 2rem;
        z-index: 1050;
        display: flex;
        flex-direction: column-reverse;
        align-items: center;
    }

    /* The main button that is always visible */
    .fab-main-button {
        width: 60px;
        height: 60px;
        background-color: var(--bs-primary);
        /* Use your theme's primary color */
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        cursor: pointer;
        transition: transform 0.3s ease-in-out, background-color 0.3s ease;
        z-index: 2;
        /* Ensure it's above the options */
    }

    .fab-main-button:hover {
        background-color: #0b5ed7;
        /* A slightly darker shade on hover */
        transform: scale(1.05);
    }

    .fab-main-button i {
        font-size: 1.5rem;
        transition: transform 0.3s ease-in-out;
    }

    /* The hidden option buttons */
    .fab-options {
        display: flex;
        flex-direction: column;
        align-items: center;
        margin-bottom: 1rem;
        list-style: none;
        padding: 0;
    }

    .fab-option {
        width: 50px;
        height: 50px;
        margin-bottom: 1rem;
        border-radius: 50%;
        background-color: var(--bs-secondary);
        /* Use your theme's secondary color */
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        text-decoration: none;
        position: relative;
        cursor: pointer;

        /* Initially hidden */
        transform: scale(0);
        opacity: 0;
        transition: transform 0.2s ease-out, opacity 0.2s ease-out;
    }

    .fab-option:hover {
        background-color: #5c636a;
        /* Darker secondary color */
    }

    /* The text label for each option */
    .fab-option::before {
        content: attr(data-label);
        position: absolute;
        right: 65px;
        /* Position label to the left of the button */
        padding: 5px 10px;
        background-color: #343a40;
        color: white;
        border-radius: 5px;
        font-size: 0.85rem;
        white-space: nowrap;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.2);

        /* Initially hidden */
        transform: translateX(10px);
        opacity: 0;
        visibility: hidden;
        transition: transform 0.2s ease, opacity 0.2s ease;
    }

    .fab-option:hover::before {
        transform: translateX(0);
        opacity: 1;
        visibility: visible;
    }


    /* --- Active State (when FAB is clicked) --- */

    /* Rotate the plus icon into a close icon */
    .fab-container.active .fab-main-button i {
        transform: rotate(45deg);
    }

    /* Show the option buttons when active */
    .fab-container.active .fab-option {
        transform: scale(1);
        opacity: 1;
    }

    /* Staggered animation for options appearing */
    .fab-container.active .fab-option:nth-child(1) {
        transition-delay: 0.2s;
    }

    .fab-container.active .fab-option:nth-child(2) {
        transition-delay: 0.15s;
    }

    .fab-container.active .fab-option:nth-child(3) {
        transition-delay: 0.1s;
    }

    .fab-container.active .fab-option:nth-child(4) {
        transition-delay: 0.05s;
    }



/* --- Modern Dashboard Theme --- */

/* General Card Styling */
.card {
    border: none;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
}
.card-header.bg-white {
    border-bottom: 1px solid #f0f0f0;
}

/* Statistics Cards */
.stat-card .stat-icon {
    font-size: 1.75rem;
    width: 50px;
    height: 50px;
    display: grid;
    place-items: center;
    border-radius: 50%;
}
.stat-card h3 {
    font-weight: 700;
}

/* Recent Activity Cards */
.activity-card .table {
    margin-bottom: 0;
}
.activity-card .table th {
    font-weight: 600;
    font-size: 0.9rem;
    color: #6c757d;
    background-color: #f8f9fa;
    border-top: none;
}
.activity-card .empty-state {
    text-align: center;
    padding: 2rem;
    color: #6c757d;
}
.activity-card .empty-state i {
    font-size: 3rem;
    margin-bottom: 1rem;
    opacity: 0.5;
}

/* Quick Links Card */
.quick-links .link-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    text-decoration: none;
    color: #495057;
    padding: 1rem;
    border-radius: 8px;
    transition: all 0.2s ease;
    font-size: 0.85rem;
}
.quick-links .link-item:hover {
    background-color: var(--bs-primary-light);
    color: var(--bs-primary);
}
.quick-links .link-item .icon {
    font-size: 1.5rem;
    margin-bottom: 0.5rem;
    width: 50px;
    height: 50px;
    display: grid;
    place-items: center;
    background-color: #e9ecef;
    border-radius: 50%;
    transition: all 0.2s ease;
}
.quick-links .link-item:hover .icon {
    background-color: var(--bs-primary);
    color: #fff;
}






















    /* --------------------------------------------------------------------- STUDENT ADMISSION FORM ------------------------------------------------------------------------------------------ */

    /* --------------- Top Navbar Styles ------------------ */

    .top-navbar {
        background-color: #ffffff;
        /* A clean white background */
        border-bottom: 1px solidrgb(55, 94, 133);
        /* A subtle line to separate from content */
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.04);
        /* A very faint shadow for depth */
        padding: 0.5rem 1rem;
        /* Adjust padding as needed */
        border-radius: 0 0 10px 10px;
        /* Rounded corners at the bottom */
    }

    /* Style for the title (e.g., "Add Student") */
    .top-navbar h5 {
        color: #343a40;
        /* A dark, professional text color */
        font-weight: 600;
    }

    /* --- User Dropdown Styles in Top Navbar --- */

    /* We need to override the sidebar's user-avatar style for the top bar */
    .top-navbar .user-avatar {
        width: 38px;
        height: 38px;
        background-color: var(--primary-color);
        /* Use theme color for the circle */
        color: #ffffff;
        /* The initial letter will be white */
        font-size: 1rem;
        /* Adjust font size for the smaller avatar */
    }

    /* Style the user's name text next to the avatar */
    .top-navbar .dropdown-toggle span {
        color: #495057;
        /* Dark grey for better readability */
        font-weight: 500;
    }

    /* Style the dropdown menu itself for consistency */
    .top-navbar .dropdown-menu {
        border-radius: 8px;
        /* Softer corners */
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        border: 1px solid #e9ecef;
    }

    /* Style the icons inside the dropdown menu */
    .top-navbar .dropdown-item i {
        color: #6c757d;
        transition: color 0.2s ease-in-out;
    }

    /* Change icon color on hover to match the theme */
    .top-navbar .dropdown-item:hover i {
        color: var(--primary-color);
    }


    .form-container {
        background-color: white;
        border-radius: 10px;
        box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        padding: 30px;
        margin-bottom: 30px;
    }

    .section-title {
        background-color: #667eea;
        color: white;
        padding: 8px 15px;
        border-radius: 5px;
        margin-top: 20px;
        margin-bottom: 15px;
    }

    .required:after {
        content: " *";
        color: red;
    }

    .office-use {
        background-color: #f0f0f0;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
    }

    .table-qualification th,
    .table-qualification td {
        padding: 8px;
        vertical-align: middle;
    }

    .signature-container {
        position: relative;
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    #signature-pad {
        display: block;
        background-color: white;
        width: 100%;
        height: 150px;
        touch-action: none;
    }

    @media (max-width: 768px) {
        #signature-pad {
            height: 120px;
        }
    }

    .signature-clear-btn {
        position: absolute;
        top: 5px;
        right: 5px;
    }

    .main-content {
        margin-left: 250px;
        transition: margin-left 0.3s;
    }

    @media (max-width: 992px) {
        .main-content {
            margin-left: 0;
        }
    }

    /* ---------------------Student List Student.php -------------------------------  */

    .student-photo {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: #667eea;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }

    /* Print-specific styles */
    @media print {
        body * {
            visibility: hidden;
        }

        .print-section,
        .print-section * {
            visibility: visible;
        }

        .print-section {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
        }

        .no-print {
            display: none !important;
        }

        .form-container {
            box-shadow: none;
            border: none;
        }

        .section-title {
            background-color: #667eea !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .office-use {
            background-color: #f0f0f0 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .page-break {
            page-break-after: always;
        }
    }



    .floating-btn {
        width: 60px;
        height: 60px;
        transition: all 0.3s ease;
        cursor: pointer;
    }

    .floating-btn:hover {
        transform: scale(1.1);
    }

    /* -------------------------------------------------course.php------------------------------------------------- */

    .course-card {
        border-left: 4px solid var(--primary-color);
        transition: all 0.3s;
        height: 100%;
    }

    .course-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
    }

    .course-icon {
        font-size: 2rem;
        color: var(--primary-color);
        margin-bottom: 15px;
    }

    .duration-badge {
        background-color: var(--secondary-color);
        color: white;
    }

    .action-btns .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.875rem;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .course-info {
            flex-direction: column;
            align-items: flex-start !important;
        }

        .action-btns {
            justify-content: flex-start !important;
            margin-top: 10px;
        }
    }

    .main-content {
            background-color: #f8f9fa;
        }
        .stat-card {
            border-left: 5px solid;
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card.border-primary { border-color: #0d6efd; }
        .stat-card.border-success { border-color: #198754; }
        .stat-card.border-secondary { border-color: #6c757d; }
        .view-toggle .btn.active {
            background-color: #0d6efd;
            color: white;
        }
        .course-card-enhanced {
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .course-card-enhanced:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .form-container {
            background: #fff;
            padding: 2rem;
            border-radius: 0.5rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        #courses-list-view { display: none; }
        .table th { font-weight: 600; }
        .table td { vertical-align: middle; }
        .no-results {
            display: none; /* Hidden by default */
            text-align: center;
            padding: 2rem;
            background-color: #e9ecef;
            border-radius: 0.5rem;
        }


    /* ------------------------------------------------- Payments Page Styles ------------------------------------------------- */

    .payment-card {
        border-left: 4px solid #28a745;
    }

    .payment-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: #667eea;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }

    .action-btns .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.875rem;
    }

    .total-payments {
        font-size: 1.2rem;
        font-weight: bold;
    }

    @media (max-width: 768px) {
        .main-content {
            padding-left: 0 !important;
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        #paymentsTable td::before {
            content: attr(data-label);
            font-weight: bold;
            margin-right: 1rem;
        }
    }

    /* ---------------------------------------- Attendance Page Styles ------------------------------------------------- */
    .attendance-card {
        border-left: 4px solid #17a2b8;
        transition: all 0.3s ease;
        height: 100%;
    }

    .attendance-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }

    .attendance-icon {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background-color: #17a2b8;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    .status-present {
        background-color: #d1e7dd;
        color: #0f5132;
    }

    .status-absent {
        background-color: #f8d7da;
        color: #842029;
    }

    .action-btns .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.875rem;
    }

    @media (max-width: 768px) {
        .main-content {
            padding-left: 0 !important;
        }

        .attendance-card {
            margin-bottom: 1rem;
        }

        .attendance-info {
            flex-direction: column;
        }

        .attendance-actions {
            margin-top: 1rem;
            justify-content: flex-start !important;
        }
    }















    /* ----------------------------------------staff page------------------------------------------------- */

    .staff-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: #667eea;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }


    .staff-card {
        border-left: 4px solid #667eea;
        transition: all 0.3s ease;
        height: 100%;
    }

    .staff-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }

    .staff-icon {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background-color: #667eea;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    .status-active {
        background-color: #d1e7dd;
        color: #0f5132;
    }

    .status-inactive {
        background-color: #f8d7da;
        color: #842029;
    }

    .action-btns .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.875rem;
    }

    @media (max-width: 768px) {
        .main-content {
            padding-left: 0 !important;
        }

        .staff-card {
            margin-bottom: 1rem;
        }

        .staff-info {
            flex-direction: column;
        }

        .staff-actions {
            margin-top: 1rem;
            justify-content: flex-start !important;
        }
    }


    /* ---------------------------------------- Branches page------------------------------------------------- */
</style>