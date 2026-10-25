<?php
include '../components/Navbar.php';
include '../php/authGuard.php';

if (isset($_POST['delete_user'])) {
    $user_id = (int) $_POST['user_id'];

    mysqli_begin_transaction($conn);
    try {
        $stmt = mysqli_prepare($conn, "DELETE FROM review WHERE Booking_id IN (SELECT Booking_id FROM booking WHERE user_id = ?)");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM booking WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM saved_workers WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE user_id = ? AND role = 'customer'");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        header("Location: adminCustomer.php?status=deleted");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        header("Location: adminCustomer.php?error=delete_failed");
        exit;
    }
}

if (isset($_POST['send_message'])) {
    $user_id = (int) $_POST['user_id'];
    $messageText = trim($_POST['message'] ?? '');

    if ($messageText === '') {
        header("Location: adminCustomer.php?error=empty_message");
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT name, email FROM users WHERE user_id = ? AND role = 'customer'");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $userRow = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$userRow || empty($userRow['email'])) {
        header("Location: adminCustomer.php?error=send_failed");
        exit;
    }

    require_once '../php/emailHandler.php';
    $mailer = new EmailHandler();
    $htmlBody = '<p>Hello ' . htmlspecialchars($userRow['name']) . ',</p><p>' . nl2br(htmlspecialchars($messageText)) . '</p>';
    $sent = $mailer->send(
        $userRow['email'],
        $userRow['name'],
        'Message from Artipera Admin',
        $htmlBody,
        $messageText
    );

    if ($sent) {
        header("Location: adminCustomer.php?status=sent");
    } else {
        header("Location: adminCustomer.php?error=send_failed");
    }
    exit;
}

$customers = [];

$sql = "SELECT 
            u.user_id,
            u.name,
            u.email,
            u.address,
            u.phone,
            u.profile_image,
            COUNT(b.Booking_id) AS booking_count
        FROM users u
        LEFT JOIN booking b ON u.user_id = b.user_id
        WHERE u.role = 'customer'
        GROUP BY u.user_id, u.name, u.email, u.address, u.phone, u.profile_image
        ORDER BY u.user_id DESC";

$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $customers[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Customers</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link href="https://cdn.datatables.net/v/dt/dt-3.1.2/datatables.min.css" rel="stylesheet">
</head>

<body>
    <?php Navbar("adminCustomer") ?>
    <div class="dashboard_right">
        <div class="booking_container">
            <div class="booking_header">
                <h2>Customers</h2>
                <p>Manage and view all registered customers</p>
            </div>
            <?php if (isset($_GET['status']) && $_GET['status'] === 'deleted') { ?>
                <div class="admin_alert success">User has been deleted successfully.</div>
            <?php } elseif (isset($_GET['status']) && $_GET['status'] === 'sent') { ?>
                <div class="admin_alert success">Message sent to the customer successfully.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'empty_message') { ?>
                <div class="admin_alert error">Please enter a message before sending.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'send_failed') { ?>
                <div class="admin_alert error">Failed to send message. Please check mail settings.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'delete_failed') { ?>
                <div class="admin_alert error">Failed to delete the user.</div>
            <?php } ?>
            <table id="customersTable" class="display">
                <thead>
                    <tr>
                        <th class="book">USER ID</th>
                        <th>NAME</th>
                        <th>EMAIL</th>
                        <th>LOCATION</th>
                        <th>BOOKINGS</th>
                        <th class="book_left">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $customer) { ?>
                        <tr>
                            <td>
                                <?php echo (int) $customer['user_id']; ?>
                            </td>
                            <td>
                                <div class="user_info">
                                    <div class="user_avatar">
                                        <?php echo renderProfileAvatar($customer['name'], $customer['profile_image'] ?? '', ''); ?>
                                    </div>
                                    <span class="user_name">
                                        <?php echo htmlspecialchars(trim($customer['name'])); ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($customer['email']); ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($customer['address']); ?>
                            </td>
                            <td>
                                <?php echo (int) $customer['booking_count']; ?>
                            </td>
                            <td>
                                <button type="button" class="view_btn" onclick="openCustomer(
                                        '<?php echo (int) $customer['user_id']; ?>',
                                        '<?php echo htmlspecialchars($customer['name'] ?? '', ENT_QUOTES); ?>',
                                        '<?php echo htmlspecialchars($customer['email'] ?? '', ENT_QUOTES); ?>',
                                        '<?php echo htmlspecialchars($customer['phone'] ?? '', ENT_QUOTES); ?>',
                                        '<?php echo htmlspecialchars($customer['address'] ?? '', ENT_QUOTES); ?>',
                                        '<?php echo (int) $customer['booking_count']; ?>'
                                    )">
                                    View
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <dialog id="customerDialog" class="booking_dialog">
        <div class="booking_popup">
            <button type="button" class="booking_close" onclick="closeCustomer()">
                &times;
            </button>
            <h2>Customer Details</h2>
            <p class="booking_subtitle">Complete information about this customer</p>
            <div class="booking_details">
                <div class="detail_item">
                    <span>User ID</span>
                    <strong id="detail_user_id"></strong>
                </div>
                <div class="detail_item">
                    <span>Name</span>
                    <strong id="detail_name"></strong>
                </div>
                <div class="detail_item">
                    <span>Email</span>
                    <strong id="detail_email"></strong>
                </div>
                <div class="detail_item">
                    <span>Phone</span>
                    <strong id="detail_phone"></strong>
                </div>
                <div class="detail_item">
                    <span>Location</span>
                    <strong id="detail_location"></strong>
                </div>
                <div class="detail_item">
                    <span>Total Bookings</span>
                    <strong id="detail_bookings"></strong>
                </div>
            </div>
            <form method="POST" class="message_form">
                <input type="hidden" name="user_id" id="modal_user_id">
                <label for="customer_message">Send a Message</label>
                <textarea id="customer_message" name="message" class="message_textarea" placeholder="Write a message..."
                    required></textarea>
                <div class="approved_actions">
                    <button type="submit" name="send_message" class="btn_send_message">
                        Send Message
                    </button>
                    <button type="submit" name="delete_user" formnovalidate class="btn_delete_user"
                        onclick="return confirm('Are you sure you want to delete this user? This will remove all their data.');">
                        Delete User
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.4/js/dataTables.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#customersTable').DataTable({
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]],
                order: [[0, 'desc']],
                columnDefs: [{ targets: [5], orderable: false, searchable: false }]
            });
        });

        function openCustomer(userId, name, email, phone, location, bookings) {
            document.getElementById('detail_user_id').textContent = userId;
            document.getElementById('detail_name').textContent = name;
            document.getElementById('detail_email').textContent = email;
            document.getElementById('detail_phone').textContent = phone;
            document.getElementById('detail_location').textContent = location;
            document.getElementById('detail_bookings').textContent = bookings;
            document.getElementById('modal_user_id').value = userId;
            document.getElementById('customer_message').value = '';
            document.getElementById('customer_message').placeholder = 'Write a message to ' + name + '...';
            document.getElementById('customerDialog').showModal();
        }

        function closeCustomer() {
            document.getElementById('customerDialog').close();
        }
    </script>
</body>

</html>