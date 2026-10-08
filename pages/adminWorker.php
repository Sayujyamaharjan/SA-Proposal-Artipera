<?php
include '../components/Navbar.php';
include '../php/authGuard.php';
include '../components/fetchWorkers.php';

if (isset($_POST['approve_worker'])) {
    $worker_id = (int) $_POST['worker_id'];
    $stmt = mysqli_prepare($conn, "UPDATE worker SET validation_status='approved' WHERE Worker_id=?");
    mysqli_stmt_bind_param($stmt, "i", $worker_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    header("Location: adminWorker.php");
    exit;
}

if (isset($_POST['reject_worker'])) {
    $worker_id = (int) $_POST['worker_id'];
    $stmt = mysqli_prepare($conn, "UPDATE worker SET validation_status='rejected' WHERE Worker_id=?");
    mysqli_stmt_bind_param($stmt, "i", $worker_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    header("Location: adminWorker.php");
    exit;
}

if (isset($_POST['delete_user'])) {
    $user_id = (int) $_POST['user_id'];
    $worker_id = (int) $_POST['worker_id'];

    mysqli_begin_transaction($conn);
    try {
        $stmt = mysqli_prepare($conn, "DELETE FROM review WHERE Worker_id = ? OR Booking_id IN (SELECT Booking_id FROM booking WHERE Worker_id = ? OR user_id = ?)");
        mysqli_stmt_bind_param($stmt, "iii", $worker_id, $worker_id, $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM booking WHERE Worker_id = ? OR user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $worker_id, $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM saved_workers WHERE worker_id = ? OR user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $worker_id, $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM worker_service WHERE worker_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $worker_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM worker WHERE Worker_id = ? OR user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $worker_id, $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        header("Location: adminWorker.php?status=deleted");
        exit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        header("Location: adminWorker.php?error=delete_failed");
        exit;
    }
}

if (isset($_POST['send_message'])) {
    $user_id = (int) $_POST['user_id'];
    $messageText = trim($_POST['message'] ?? '');

    if ($messageText === '') {
        header("Location: adminWorker.php?error=empty_message");
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT name, email FROM users WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $userRow = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$userRow || empty($userRow['email'])) {
        header("Location: adminWorker.php?error=send_failed");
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
        header("Location: adminWorker.php?status=sent");
    } else {
        header("Location: adminWorker.php?error=send_failed");
    }
    exit;
}

$workers = fetchWorkers($conn, null, true);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Workers</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link href="https://cdn.datatables.net/v/dt/dt-3.1.2/datatables.min.css" rel="stylesheet">
</head>

<body>
    <?php Navbar("adminWorker") ?>
    <div class="dashboard_right">
        <div class="booking_container">
            <div class="booking_header">
                <h2>Workers</h2>
                <p>Manage and verify all registered workers</p>
            </div>
            <?php if (isset($_GET['status']) && $_GET['status'] === 'deleted') { ?>
                <div class="admin_alert success">User has been deleted successfully.</div>
            <?php } elseif (isset($_GET['status']) && $_GET['status'] === 'sent') { ?>
                <div class="admin_alert success">Message sent to the worker successfully.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'empty_message') { ?>
                <div class="admin_alert error">Please enter a message before sending.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'send_failed') { ?>
                <div class="admin_alert error">Failed to send message. Please check mail settings.</div>
            <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'delete_failed') { ?>
                <div class="admin_alert error">Failed to delete the user.</div>
            <?php } ?>
            <table id="workersTable" class="display">
                <thead>
                    <tr>
                        <th class="book">USER ID</th>
                        <th>WORKER ID</th>
                        <th>NAME</th>
                        <th>SKILL</th>
                        <th>LOCATION</th>
                        <th>RATING</th>
                        <th>STATUS</th>
                        <th class="book_left">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workers as $worker) { ?>
                        <?php
                        $workerName = trim($worker['name']);
                        $workerParts = explode(' ', $workerName);
                        $initials = strtoupper(
                            substr($workerParts[0], 0, 1) .
                            (
                                count($workerParts) > 1
                                ? substr($workerParts[count($workerParts) - 1], 0, 1)
                                : ''
                            )
                        );
                        ?>
                        <tr>
                            <td>
                                <?php echo (int) $worker['user_id']; ?>
                            </td>
                            <td>
                                <?php echo (int) $worker['Worker_id']; ?>
                            </td>
                            <td data-order="<?php echo htmlspecialchars($workerName); ?>">
                                <div class="user_info">
                                    <div class="user_avatar">
                                        <?php echo renderProfileAvatar($workerName, $worker['profile_image'] ?? '', ''); ?>
                                    </div>
                                    <span class="user_name">
                                        <?php echo htmlspecialchars($workerName); ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($worker['category_name']); ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($worker['address']); ?>
                            </td>
                            <td data-order="<?php echo $worker['rating']; ?>">
                                <span class="rating">
                                    <img src="../assets/logo/star.png" alt="" class="rate">
                                    <?php echo htmlspecialchars($worker['rating']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status_badge <?php echo strtolower($worker['validation_status']); ?>">
                                    <?php echo ucfirst($worker['validation_status']); ?>
                                </span>
                            </td>
                            <td>
                                <button type="button" class="view_btn"
                                    onclick="document.getElementById('documentDialog<?php echo (int) $worker['user_id']; ?>').showModal();">
                                    View
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php foreach ($workers as $worker) { ?>
        <?php $isApproved = strtolower($worker['validation_status']) === 'approved'; ?>
        <dialog class="document_dialog" id="documentDialog<?php echo (int) $worker['user_id']; ?>">
            <div class="document_popup">
                <h2><?php echo $isApproved ? 'Manage Worker' : 'Worker Documents'; ?></h2>
                <p class="document_worker_name">
                    <?php echo htmlspecialchars(trim($worker['name'])); ?>
                    (User ID: <?php echo (int) $worker['user_id']; ?> | Worker ID:
                    <?php echo (int) $worker['Worker_id']; ?>)
                </p>
                <div class="document_item">
                    <span>ID Front</span>
                    <?php if (!empty($worker['id_front_photo'])) { ?>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <?php if (is_file('../' . $worker['id_front_photo'])) { ?>
                                <img src="../<?php echo htmlspecialchars($worker['id_front_photo']); ?>" alt="ID Front"
                                    style="width:48px;height:36px;object-fit:cover;border-radius:4px;border:1px solid #e2e8f0;">
                            <?php } ?>
                            <a href="../<?php echo htmlspecialchars($worker['id_front_photo']); ?>" target="_blank"
                                class="view_btn">
                                View
                            </a>
                        </div>
                    <?php } else { ?>
                        <span class="no_documents">Not uploaded</span>
                    <?php } ?>
                </div>
                <div class="document_item">
                    <span>ID Back</span>
                    <?php if (!empty($worker['id_back_photo'])) { ?>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <?php if (is_file('../' . $worker['id_back_photo'])) { ?>
                                <img src="../<?php echo htmlspecialchars($worker['id_back_photo']); ?>" alt="ID Back"
                                    style="width:48px;height:36px;object-fit:cover;border-radius:4px;border:1px solid #e2e8f0;">
                            <?php } ?>
                            <a href="../<?php echo htmlspecialchars($worker['id_back_photo']); ?>" target="_blank"
                                class="view_btn">
                                View
                            </a>
                        </div>
                    <?php } else { ?>
                        <span class="no_documents">Not uploaded</span>
                    <?php } ?>
                </div>
                <div class="document_item">
                    <span>Past Work</span>
                    <?php if (!empty($worker['past_work_photo'])) { ?>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <?php if (is_file('../' . $worker['past_work_photo'])) { ?>
                                <img src="../<?php echo htmlspecialchars($worker['past_work_photo']); ?>" alt="Past Work"
                                    style="width:48px;height:36px;object-fit:cover;border-radius:4px;border:1px solid #e2e8f0;">
                            <?php } ?>
                            <a href="../<?php echo htmlspecialchars($worker['past_work_photo']); ?>" target="_blank"
                                class="view_btn">
                                View
                            </a>
                        </div>
                    <?php } else { ?>
                        <span class="no_documents">Not uploaded</span>
                    <?php } ?>
                </div>

                <?php if ($isApproved) { ?>
                    <form method="POST" class="message_form">
                        <input type="hidden" name="user_id" value="<?php echo (int) $worker['user_id']; ?>">
                        <label for="message_<?php echo (int) $worker['user_id']; ?>">Send a Message</label>
                        <textarea id="message_<?php echo (int) $worker['user_id']; ?>" name="message" class="message_textarea"
                            placeholder="Write a message to <?php echo htmlspecialchars(trim($worker['name'])); ?>..."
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
                        <input type="hidden" name="worker_id" value="<?php echo (int) $worker['Worker_id']; ?>">
                    </form>
                <?php } else { ?>
                    <div class="document_buttons">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="worker_id" value="<?php echo (int) $worker['Worker_id']; ?>">
                            <button type="submit" name="approve_worker" class="document_accept">
                                Accept
                            </button>
                        </form>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="worker_id" value="<?php echo (int) $worker['Worker_id']; ?>">
                            <button type="submit" name="reject_worker" class="document_reject">
                                Reject
                            </button>
                        </form>
                    </div>
                    <form method="POST" class="message_form" style="margin-top:16px;">
                        <input type="hidden" name="user_id" value="<?php echo (int) $worker['user_id']; ?>">
                        <label for="message_pending_<?php echo (int) $worker['user_id']; ?>">Send a Message</label>
                        <textarea id="message_pending_<?php echo (int) $worker['user_id']; ?>" name="message"
                            class="message_textarea"
                            placeholder="Write a message to <?php echo htmlspecialchars(trim($worker['name'])); ?>..."
                            required></textarea>
                        <div class="approved_actions">
                            <button type="submit" name="send_message" class="btn_send_message">
                                Send Message
                            </button>
                        </div>
                    </form>
                <?php } ?>

                <button type="button" class="document_close"
                    onclick="document.getElementById('documentDialog<?php echo (int) $worker['user_id']; ?>').close();">
                    &times;
                </button>
            </div>
        </dialog>
    <?php } ?>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.4/js/dataTables.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#workersTable').DataTable({
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]],
                order: [[0, 'desc']],
                columnDefs: [{ targets: [7], orderable: false, searchable: false }]
            });
        });
    </script>
</body>

</html>