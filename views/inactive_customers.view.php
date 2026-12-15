<?php
require 'model/Database.php';
require 'partials/security.php';
require 'partials/header.php';
?>

<!-- Page Wrapper -->
<div id="wrapper">
    <!-- Sidebar -->
    <?php require 'partials/sidebar.php' ?>
    <!-- End of Sidebar -->

    <!-- Content Wrapper -->
    <div id="content-wrapper" class="d-flex flex-column">

        <!-- Main Content -->
        <div id="content">

            <!-- Topbar -->
            <?php require 'partials/nav.php'; ?>
            <!-- End of Topbar -->

            <!-- Begin Page Content -->
            <div class="container-fluid">

                <!-- Page Heading -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">Inactive Customers</h1>
                    <a href="/manage-customers" class="btn btn-secondary"><strong>Back to Active Customers</strong></a>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped" id="inactiveTable" style="width: 100%;">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Fullname</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Address</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>

            </div>
            <!-- /.container-fluid -->

        </div>
        <!-- End of Main Content -->

<?php require 'partials/footer.php'; ?>

<script>
$(document).ready(function() {

    var Toast = Swal.mixin({
        toast: true,
        position: "top-end",
        showConfirmButton: false,
        timer: 1500,
        timerProgressBar: true
    });

    var table = $('#inactiveTable').DataTable({
        pageLength: 100,
        ajax: {
            url: "model/customer_actions.php",
            type: "POST",
            data: { action: "fetch_inactive" },
            dataSrc: "data"
        },
        columns: [
            {
                data: null,
                render: function(data, type, row, meta) {
                    return meta.row + 1;
                }
            },
            { data: "fullname" },
            { data: "email" },
            { data: "phone" },
            { data: "address" },
            {
                data: null,
                orderable: false,
                render: function(data, type, row) {
                    return `<button class="btn btn-sm btn-success activate-btn"
                                data-id="${row.id}"
                                data-fullname="${row.fullname ?? ''}">
                                Activate
                            </button>`;
                }
            }
        ]
    });

    $(document).on('click', '.activate-btn', function() {
        var id = $(this).data('id');
        var name = $(this).data('fullname');

        Swal.fire({
            title: 'Activate customer?',
            text: name + ' will appear again in the customer list and dropdowns.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            confirmButtonText: 'Yes, activate'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            $.ajax({
                url: 'model/customer_actions.php',
                type: 'POST',
                dataType: 'json',
                data: { action: 'activate', id: id },
                success: function(response) {
                    if (response.status === 'success') {
                        Toast.fire({ icon: 'success', title: response.message });
                        table.ajax.reload(null, false);
                    } else {
                        Swal.fire({ icon: 'error', title: 'Failed', text: response.message });
                    }
                },
                error: function(xhr) {
                    console.log(xhr.responseText);
                    Swal.fire({ icon: 'error', title: 'Server Error', text: 'Please try again.' });
                }
            });
        });
    });

});
</script>