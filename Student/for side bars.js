for side bars

after </html>
<script>
    $(document).ready(function () {
        // --- Sidebar toggle functionality ---
        $('#sidebarToggler').on('click', function () {
            $('.sidebar').toggleClass('show');
            if ($('.sidebar').hasClass('show')) {
                $('#sidebarBackdrop').show();
            } else {
                $('#sidebarBackdrop').hide();
            }
        });

        $('#sidebarBackdrop').on('click', function () {
            $('.sidebar').removeClass('show');
            $(this).hide();
        });

        // --- Delete confirmation modal logic ---
        if ($('#deleteModal').length) {
            const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));

            $('.delete-btn').on('click', function () {
                const studentId = $(this).data('id');
                const studentName = $(this).data('name');

                $('#deleteStudentId').val(studentId);
                $('#studentNameToDelete').text(studentName);
                deleteModal.show();
            });
        }


        // Hide sidebar when clicking outside
$(document).on('click', function (e) {
    const $sidebar = $('.sidebar');
    const $backdrop = $('#sidebarBackdrop');
    const $toggler = $('#sidebarToggler');

    // If sidebar is open, and the click target is NOT inside the sidebar or the toggler
    if ($sidebar.hasClass('show') &&
        !$sidebar.is(e.target) &&
        $sidebar.has(e.target).length === 0 &&
        !$toggler.is(e.target) &&
        $toggler.has(e.target).length === 0) {
        
        $sidebar.removeClass('show');
        $backdrop.hide();
    }
});

    });
</script>


//before 
</body>
 <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>


 //before 
 </head>
 <style>
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            color: white;
            z-index: 1050;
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
    </style>