<?php include '../components/Navbar.php';
include '../php/authGuard.php';
include '../components/fetchWorkers.php';
$customer = fetchCustomer($conn); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link href="https://cdn.datatables.net/v/dt/dt-3.1.2/datatables.min.css" rel="stylesheet">
</head>

<body> <?php Navbar("adminCustomer") ?>
    <div class="dashboard_right">
        <div class="workers_table">
            <h2>Customers</h2>
            <table id="customerTable" class="display">
                <thead>
                    <tr>
                        <th class="book">CUSTOMER</th>
                        <th>EMAIL</th>
                        <th>LOCATION</th>
                        <th>BOOKINGS</th>
                        <th class="book_left">ACTIONS</th>
                    </tr>
                </thead>
                <tbody> <?php foreach ($customer as $customers) { ?>
                        <tr>
                            <td>
                                <div class="worker_profile"> <?php $name = explode(' ', $customers['name']);
                                $initials = strtoupper($name[0][0] . $name[count($name) - 1][0]); ?>
                                    <div class="avatar navy"> <?php echo $initials; ?> </div>
                                    <div> <?php echo htmlspecialchars($customers['name']); ?> </div>
                                </div>
                            </td>
                            <td> <?php echo htmlspecialchars($customers['email']); ?> </td>
                            <td> <?php echo htmlspecialchars($customers['address']); ?> </td>
                            <td><?php echo $customers['booking_count']; ?></td>
                            <td> <button type="button" class="btn_view"> View </button> </td>
                        </tr> <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.4/js/dataTables.min.js"></script>
    <script> $(document).ready(function () {
            $('#customerTable').DataTable({
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]],
                order: [[0, 'asc']],
                columnDefs: [{ targets: [4], orderable: false, searchable: false }]
            });
        });
    </script>
</body>

</html>