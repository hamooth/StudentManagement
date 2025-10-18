<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const toggler = document.getElementById('sidebarToggler');
    const overlay = document.getElementById('sidebarOverlay');

    if (toggler) {
        toggler.addEventListener('click', function() {
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        });
    }
    
    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });
    }
});
</script>
<script>
(function($) {
    'use strict';

    /**
     * Main application object to encapsulate all scripts.
     * This follows best practices to avoid polluting the global namespace
     * and organizes code into logical, manageable modules.
     */
    const App = {
        // Main initialization function, called when the DOM is ready.
        init: function() {
            this.initSidebar();
            this.initFormValidation();
            this.initPasswordChangeValidation();
            this.initAdmissionNumberGenerator();
            this.initDynamicCourseLoading();
            
            // Page-specific initializations
            this.initStudentsPage();
            this.initCoursesPage();
            this.initStaffPage();
            this.initAttendancePage();
        },

        // ---------------------------------------
        // 1. GLOBAL & REUSABLE MODULES
        // ---------------------------------------

        /**
         * Sidebar Toggle Functionality
         */
        initSidebar: function() {
            const $sidebar = $('#sidebar');
            const $overlay = $('#sidebarOverlay');
            
            if (!$sidebar.length) return;

            const openSidebar = () => {
                $sidebar.addClass('active');
                $overlay.show();
                $('body').addClass('sidebar-open');
            };

            const closeSidebar = () => {
                $sidebar.removeClass('active');
                $overlay.hide();
                $('body').removeClass('sidebar-open');
            };

            // Use event delegation for dynamically added or standard elements
            $(document)
                .on('click', '#sidebarToggle, #sidebarClose', e => {
                    e.stopPropagation();
                    $sidebar.hasClass('active') ? closeSidebar() : openSidebar();
                })
                .on('click', '#sidebarOverlay', closeSidebar)
                .on('click', '.sidebar .nav-link', () => {
                    if ($(window).width() < 992) {
                        closeSidebar();
                    }
                });

            $(window).on('resize', () => {
                if ($(window).width() >= 992) {
                    closeSidebar();
                }
            });
        },

        /**
         * Standard Bootstrap Form Validation
         */
        initFormValidation: function() {
            $('.needs-validation').on('submit', function(event) {
                if (this.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                $(this).addClass('was-validated');
            });
        },

        /**
         * Custom Validation for Password Change Form
         */
        initPasswordChangeValidation: function() {
            const $passwordForm = $('form#passwordChangeForm'); // Use a specific ID for this form
            if (!$passwordForm.length) return;

            $passwordForm.on('submit', function() {
                const $newPass = $('#new_password');
                const $confirmPass = $('#confirm_password');
                const $currentPass = $('#current_password');

                if ($newPass.val() !== '') {
                    $currentPass.prop('required', true);
                    if ($newPass.val() !== $confirmPass.val()) {
                        $confirmPass[0].setCustomValidity('Passwords do not match.');
                    } else {
                        $confirmPass[0].setCustomValidity('');
                    }
                } else {
                    $currentPass.prop('required', false);
                    $confirmPass[0].setCustomValidity('');
                }
            });
        },
        
        /**
         * Auto-generates admission number on student add/edit form
         */
        initAdmissionNumberGenerator: function() {
            const $form = $('#studentForm'); // Target a specific form ID
            if (!$form.length) return;

            const generate = () => {
                const fullName = $form.find('input[name="full_name"]').val().trim();
                const courseSelect = $form.find('select[name="course_id"]');
                const batchNumber = $form.find('input[name="batch_number"]').val().trim();
                
                if (fullName && courseSelect.val() && batchNumber) {
                    const nameInitial = fullName.charAt(0).toUpperCase();
                    const courseName = courseSelect.find('option:selected').text();
                    const courseInitial = courseName.charAt(0).toUpperCase();
                    const sequence = '001'; // This should ideally be fetched or calculated server-side
                    const admissionNo = `${nameInitial}${courseInitial}${batchNumber}-${sequence}`;
                    $form.find('input[name="admission_no"]').val(admissionNo);
                }
            };

            $form.find('input[name="full_name"], input[name="batch_number"], select[name="course_id"]').on('input change', generate);
        },
        
        /**
         * Dynamically loads courses based on selected branch.
         */
        initDynamicCourseLoading: function() {
            const $branchSelect = $('#branch_id');
            if (!$branchSelect.length) return;

            $branchSelect.on('change', function() {
                const branchId = $(this).val();
                const $courseSelect = $('#course_id');
                
                $courseSelect.prop('disabled', true).html('<option value="">Loading...</option>');

                if (!branchId) {
                    $courseSelect.prop('disabled', false).html('<option value="">Select Branch First</option>');
                    return;
                }
                
                // Assumes an endpoint `get_courses.php` exists
                $.ajax({
                    url: 'get_courses.php',
                    type: 'GET',
                    data: { branch_id: branchId },
                    dataType: 'json',
                    success: function(courses) {
                        let options = '<option value="">Select Course</option>';
                        if (courses && courses.length > 0) {
                            $.each(courses, function(index, course) {
                                options += `<option value="${course.course_id}">${course.course_name}</option>`;
                            });
                        }
                        $courseSelect.html(options).prop('disabled', false);
                    },
                    error: function() {
                        alert('Failed to load courses. Please try again.');
                        $courseSelect.html('<option value="">Error loading courses</option>').prop('disabled', true);
                    }
                });
            });
        },


        // ---------------------------------------
        // 2. PAGE-SPECIFIC MODULES
        // ---------------------------------------

        /**
         * All functionality for the Students List page (students.php)
         */
        initStudentsPage: function() {
            const $table = $('#studentsTable');
            if (!$table.length) return;

            // A. Enhanced Search Functionality
            const $searchContainer = $('<div class="d-flex flex-column flex-md-row gap-3 mb-3"></div>');
            const $idSearch = $('<input type="text" placeholder="Search by ID..." class="form-control" style="max-width: 200px;">');
            const $nameSearch = $('<input type="text" placeholder="Search by name..." class="form-control" style="max-width: 300px;">');
            
            $searchContainer.append($idSearch, $nameSearch).insertBefore($table);

            const performSearch = () => {
                const idTerm = $idSearch.val().toLowerCase();
                const nameTerm = $nameSearch.val().toLowerCase();

                $table.find('tbody tr').each(function() {
                    const $row = $(this);
                    const studentId = $row.find('td:nth-child(1)').text().toLowerCase();
                    const studentName = $row.find('td:nth-child(2)').text().toLowerCase();
                    const isMatch = studentId.includes(idTerm) && studentName.includes(nameTerm);
                    $row.toggle(isMatch);
                });
            };

            $idSearch.add($nameSearch).on('input', performSearch);
            
            // B. Responsive Table Headers
            const headers = ['ID', 'Student', 'Admission No', 'Contact', 'Course', 'Enrolled', 'Actions'];
            $table.find('tbody tr').each(function() {
                $(this).find('td').each(function(index) {
                    $(this).attr('data-label', headers[index]);
                });
            });

            // C. Delete Student Modal (using event delegation)
            $(document).on('click', '.delete-student', function() {
                const studentId = $(this).data('id');
                $('#deleteStudentId').val(studentId);
                const deleteModal = new bootstrap.Modal($('#deleteModal'));
                deleteModal.show();
            });
        },
        
        /**
         * All functionality for the Courses List page (courses.php)
         */
        initCoursesPage: function() {
            const $container = $('#courses-list-container');
            if (!$container.length || !$container.find('.course-card').length) return;

            // A. Search Functionality
            const $searchInput = $('<input type="text" placeholder="Search courses..." class="form-control mb-3">');
            $container.parent().prepend($searchInput);

            $searchInput.on('input', function() {
                const searchTerm = $(this).val().toLowerCase().trim();
                $container.find('.course-card').each(function() {
                    const $card = $(this);
                    const cardText = $card.text().toLowerCase();
                    const isMatch = cardText.includes(searchTerm);
                    $card.parent().toggle(isMatch); // Toggle the parent column div
                });
            });

            // B. Delete Course Modal (using event delegation)
            $(document).on('click', '.delete-course', function() {
                const courseId = $(this).data('id');
                $('#deleteCourseId').val(courseId);
                const deleteModal = new bootstrap.Modal($('#deleteModal'));
                deleteModal.show();
            });
        },

        /**
         * All functionality for the Staff List page (staff.php)
         */
        initStaffPage: function() {
            const $table = $('#staffTable');
            if (!$table.length) return;

            // A. Search Functionality
            const $searchInput = $('<input type="text" placeholder="Search staff..." class="form-control mb-3" style="max-width: 300px;">');
            $table.before($searchInput);

            $searchInput.on('input', function() {
                const searchTerm = $(this).val().toLowerCase();
                $table.find('tbody tr').each(function() {
                    const $row = $(this);
                    const rowText = $row.text().toLowerCase();
                    const isMatch = rowText.includes(searchTerm);
                    $row.toggle(isMatch);
                });
            });

            // B. Delete & Reset Modals (using event delegation)
            $(document).on('click', '.delete-staff', function() {
                $('#deleteUserId').val($(this).data('id'));
                new bootstrap.Modal($('#deleteModal')).show();
            });

            $(document).on('click', '.reset-password', function() {
                $('#resetUserId').val($(this).data('id'));
                new bootstrap.Modal($('#resetPasswordModal')).show();
            });
        },
        
        /**
         * Functionality for the Attendance page
         */
        initAttendancePage: function() {
             // This logic was minimal and already part of the DOM loading sequence,
             // so it can be integrated directly if needed, but it's good to keep it organized.
             // The original code tried to sync filter values; this is often better handled server-side
             // by re-rendering the form with the correct values selected.
        }
    };

    // Initialize the App when the DOM is fully loaded.
    $(function() {
        App.init();
    });

})(jQuery);
</script>