<?php
include "../components/Navbar.php";
include "../php/authGuard.php";
include "../components/fetchWorkers.php";
include "../php/caller.php";

if (isset($_SESSION['showOtpPopup'])) {
    $showOtpPopup = $_SESSION['showOtpPopup'];
    unset($_SESSION['showOtpPopup']);
}
$userId = $_SESSION['user_id'];
syncBookingStatuses($conn);

$sql = "SELECT Worker_id
        FROM worker
        WHERE user_id = '$userId'";

$result = mysqli_query($conn, $sql);
$worker = mysqli_fetch_assoc($result);

$workerId = $worker['Worker_id'];

$checkRejectionCol = mysqli_query($conn, "SHOW COLUMNS FROM booking LIKE 'rejection_reason'");
if ($checkRejectionCol && mysqli_num_rows($checkRejectionCol) === 0) {
    mysqli_query($conn, "ALTER TABLE booking ADD COLUMN rejection_reason TEXT NULL DEFAULT NULL");
}

$bookingFlash = '';
$bookingFlashType = 'success';
if (isset($_SESSION['worker_booking_flash'])) {
    $bookingFlash = $_SESSION['worker_booking_flash']['message'] ?? '';
    $bookingFlashType = $_SESSION['worker_booking_flash']['type'] ?? 'success';
    unset($_SESSION['worker_booking_flash']);
}

if (isset($_POST['approve_booking'])) {

    $bookingId = (int) $_POST['booking_id'];

    mysqli_query(
        $conn,
        "UPDATE booking
         SET status='approved'
         WHERE Booking_id='$bookingId' AND Worker_id='$workerId'"
    );
    $_SESSION['worker_booking_flash'] = [
        'message' => 'Booking approved successfully.',
        'type' => 'success'
    ];
    header("Location: workerBooking.php");
    exit;
}

if (isset($_POST['reject_booking'])) {

    $bookingId = (int) $_POST['booking_id'];
    $rejectionReason = trim($_POST['rejection_reason'] ?? '');

    $bStmt = mysqli_prepare($conn, "SELECT Booking_date, status FROM booking WHERE Booking_id = ? AND Worker_id = ? LIMIT 1");
    mysqli_stmt_bind_param($bStmt, "ii", $bookingId, $workerId);
    mysqli_stmt_execute($bStmt);
    $bRes = mysqli_stmt_get_result($bStmt);
    $bRow = mysqli_fetch_assoc($bRes);
    mysqli_stmt_close($bStmt);

    if (!$bRow) {
        $_SESSION['worker_booking_flash'] = [
            'message' => 'Booking not found.',
            'type' => 'error'
        ];
        header("Location: workerBooking.php");
        exit;
    }

    if ($bRow['status'] !== 'pending') {
        $_SESSION['worker_booking_flash'] = [
            'message' => 'Approved bookings cannot be rejected.',
            'type' => 'error'
        ];
        header("Location: workerBooking.php");
        exit;
    }

    $todayStart = strtotime(date('Y-m-d'));
    $bookingDayStart = strtotime(date('Y-m-d', strtotime($bRow['Booking_date'])));
    $daysUntilBooking = ($bookingDayStart - $todayStart) / 86400;

    if ($daysUntilBooking < 2) {
        $_SESSION['worker_booking_flash'] = [
            'message' => 'You can only reject a booking that is 2 or more days away.',
            'type' => 'error'
        ];
        header("Location: workerBooking.php");
        exit;
    }

    if ($rejectionReason === '') {
        $_SESSION['worker_booking_flash'] = [
            'message' => 'Please provide a reason for rejecting the booking.',
            'type' => 'error'
        ];
        header("Location: workerBooking.php");
        exit;
    }

    $rStmt = mysqli_prepare(
        $conn,
        "UPDATE booking
         SET status='rejected', rejection_reason=?
         WHERE Booking_id=? AND Worker_id=?"
    );
    mysqli_stmt_bind_param($rStmt, "sii", $rejectionReason, $bookingId, $workerId);
    mysqli_stmt_execute($rStmt);
    mysqli_stmt_close($rStmt);

    $_SESSION['worker_booking_flash'] = [
        'message' => 'Booking rejected.',
        'type' => 'success'
    ];
    header("Location: workerBooking.php");
    exit;
}

if (isset($_POST['mark_completed'])) {

    $bookingId = (int) $_POST['booking_id'];
    $completionDescription = $_POST['completion_description'];

    $otp = random_int(100000, 999999);
    $otpExpires = time() + (2 * 60);

    $_SESSION['completion_otp'] = $otp;
    $_SESSION['completion_otp_expires'] = $otpExpires;
    $_SESSION['completion_booking_id'] = $bookingId;
    $_SESSION['completion_description'] = $completionDescription;

    $sql = "SELECT u.email, u.name
            FROM booking b
            JOIN users u ON b.user_id = u.user_id
            WHERE b.Booking_id = '$bookingId'";

    $result = mysqli_query($conn, $sql);
    $customer = mysqli_fetch_assoc($result);

    $emailHandler = new EmailHandler();
    $emailHandler->sendCompletionOTP(
        $customer['email'],
        $customer['name'],
        $otp
    );
    $_SESSION['showOtpPopup'] = $bookingId;

    header("Location: workerBooking.php");
    exit;
}
if (isset($_POST['verify_completion_otp'])) {

    $bookingId = (int) $_POST['booking_id'];
    $enteredOtp = $_POST['completion_otp'];

    $sessionOtp = $_SESSION['completion_otp'] ?? null;
    $otpExpires = $_SESSION['completion_otp_expires'] ?? null;

    if ($sessionOtp === null || $otpExpires === null) {

        $otpError = "OTP not found or session expired.";
        $showOtpPopup = $bookingId;

    } elseif (time() > $otpExpires) {

        unset(
            $_SESSION['completion_otp'],
            $_SESSION['completion_otp_expires']
        );

        $otpError = "OTP expired.";
        $showOtpPopup = $bookingId;

    } elseif ((string) $enteredOtp !== (string) $sessionOtp) {

        $otpError = "Invalid OTP.";
        $showOtpPopup = $bookingId;

    } else {

        $completionDescription = $_SESSION['completion_description'];

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE booking
             SET status='completed',
                 completion_description=?
             WHERE Booking_id=?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "si",
            $completionDescription,
            $bookingId
        );

        mysqli_stmt_execute($stmt);

        unset(
            $_SESSION['completion_otp'],
            $_SESSION['completion_otp_expires'],
            $_SESSION['completion_booking_id'],
            $_SESSION['completion_description']
        );

        header("Location: workerBooking.php");
        exit;
    }
}

mysqli_query(
    $conn,
    "UPDATE booking
     SET status='rejected'
     WHERE Worker_id='$workerId'
     AND Booking_date < CURDATE()
     AND status='pending'"
);

$bookings = fetchWorkerBookings($conn, $workerId);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="stylesheet" href="../css/worker.css">
    <script src="../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
</head>

<body>
    <?php Navbar("workerBookings") ?>
    <div class="dashboard_right">
        <?php renderWorkerOnboardingNotice($conn); ?>
        <p class="greetings">My Bookings</p>
        <div class="booking_filters"
            style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;background:#fff;border:2px solid #e2e8f0;border-radius:15px;padding:16px 20px;margin-bottom:20px;">
            <input type="text" id="bookingSearchInput" placeholder="Search customer, service, or location..."
                style="flex:1;min-width:200px;padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:14px;outline:none;">
            <input type="month" id="bookingMonthYearFilter" aria-label="Filter by month and year"
                style="padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:14px;background:#fff;cursor:pointer;">
            <select id="bookingStatusFilter"
                style="padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:14px;background:#fff;cursor:pointer;">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="completed">Completed</option>
            </select>
            <button type="button" id="resetBookingFilters"
                style="padding:10px 16px;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc;color:#334155;font-size:14px;font-weight:500;cursor:pointer;">
                Reset
            </button>
        </div>
        <div class="customer_bookings">
            <?php foreach ($bookings as $booking) {
                $bookMonthYear = date('Y-m', strtotime($booking['Booking_date']));
                $bookStatusVal = strtolower(trim((string) $booking['status']));
                $bookSearchText = strtolower(trim(($booking['customer_name'] ?? '') . ' ' . ($booking['Booking_detail'] ?? '') . ' ' . ($booking['address'] ?? '')));
                ?>
                    <div class="workerin_customer" data-month-year="<?php echo htmlspecialchars($bookMonthYear); ?>"
                        data-status="<?php echo htmlspecialchars($bookStatusVal); ?>"
                        data-search="<?php echo htmlspecialchars($bookSearchText); ?>">
                        <div class="workerprof">
                            <div class="worker_profile_logo">
                                <?php echo renderProfileAvatar($booking['customer_name'], $booking['customer_profile'] ?? ''); ?>
                            </div>

                            <div class="bookings_contents">
                                <div class="worker_profile_text">
                                    <p class="job">
                                        <?php echo $booking['customer_name']; ?>
                                    </p>
                                    <p class="worker_profile_name">
                                        <?php echo htmlspecialchars($booking['Booking_detail']); ?>
                                    </p>
                                    <?php if ($booking['status'] === 'completed' && !empty($booking['Review_id'])) { ?>
                                            <!-- <p style="margin-top:4px;font-size:13px;font-weight:600;color:#d97706;">
                                        <?php echo str_repeat('★', (int) $booking['review_rating']) . str_repeat('☆', max(0, 5 - (int) $booking['review_rating'])); ?>
                                        (<?php echo (int) $booking['review_rating']; ?>/5)
                                    </p> -->
                                    <?php } ?>
                                </div>
                                <div class="booking_date">
                                    <div>
                                        <span>Date</span>
                                        <strong><?php echo date('M d', strtotime($booking['Booking_date'])); ?></strong>
                                    </div>
                                </div>
                                <div style="text-transform: capitalize;"
                                    class="<?php echo str_replace(' ', '_', strtolower($booking['status'])); ?>">
                                    <?php echo htmlspecialchars($booking['status']); ?>
                                </div>
                                <div class="worker_buttons">

                                    <div class="worker_status_btns">

                                        <button class="button_reponse"
                                            popovertarget="booking_<?php echo $booking['Booking_id']; ?>"
                                            popovertargetaction="show">
                                            View Details
                                        </button>

                                        <?php if ($booking['status'] == 'approved') { ?>

                                                <button class="button_reponse"
                                                    popovertarget="complete_<?php echo $booking['Booking_id']; ?>"
                                                    popovertargetaction="show">
                                                    Mark Completed
                                                </button>

                                        <?php } ?>

                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <dialog class="popup-container" popover id="booking_<?php echo $booking['Booking_id']; ?>">

                        <div class="popup">

                            <h2>Booking Details</h2>

                            <p>
                                <strong>Booking ID:</strong>
                                #<?php echo (int) $booking['Booking_id']; ?>
                            </p>

                            <p>
                                <strong>Customer:</strong>
                                <?php echo htmlspecialchars($booking['customer_name']); ?>
                            </p>

                            <p>
                                <strong>Phone:</strong>
                                <?php echo htmlspecialchars((string) ($booking['customer_phone'] ?? 'N/A')); ?>
                            </p>

                            <p>
                                <strong>Location:</strong>
                                <?php echo htmlspecialchars($booking['address']); ?>
                            </p>

                            <div class="time">
                                <p>
                                    <strong>Date:</strong>
                                    <?php echo date('d M Y', strtotime($booking['Booking_date'])); ?>
                                </p>

                                <p>
                                    <strong>Time:</strong>
                                    <?php echo date('g:i A', strtotime($booking['Booking_date'])); ?>
                                </p>

                            </div>

                            <p>
                                <strong>Amount:</strong>
                                NPR <?php echo number_format((float) $booking['pricing']); ?>
                            </p>

                            <p style="text-transform: capitalize;">
                                <strong>Status:</strong>
                                <?php echo htmlspecialchars($booking['status']); ?>
                            </p>

                            <p>
                                <strong>Description:</strong><br>
                                <?php echo nl2br(htmlspecialchars($booking['Booking_detail'])); ?>
                            </p>

                            <?php if ($booking['status'] === 'rejected') { ?>
                                    <p>
                                        <strong>Rejection Reason:</strong><br>
                                        <?php echo !empty($booking['rejection_reason']) ? nl2br(htmlspecialchars($booking['rejection_reason'])) : 'No reason provided.'; ?>
                                    </p>
                            <?php } ?>

                            <?php if ($booking['status'] === 'completed') { ?>
                                    <?php if (!empty($booking['Review_id'])) { ?>
                                            <p>
                                                <strong>Customer Rating:</strong>
                                                <span
                                                    style="color:#f59e0b;"><?php echo str_repeat('★', (int) $booking['review_rating']) . str_repeat('☆', max(0, 5 - (int) $booking['review_rating'])); ?></span>
                                                (<?php echo (int) $booking['review_rating']; ?> / 5)
                                            </p>
                                            <?php if (!empty($booking['review_comment'])) { ?>
                                                    <p>
                                                        <strong>Customer Review:</strong><br>
                                                        <?php echo nl2br(htmlspecialchars($booking['review_comment'])); ?>
                                                    </p>
                                            <?php } ?>
                                    <?php } else { ?>
                                            <p>
                                                <strong>Customer Rating:</strong>
                                                Not rated yet
                                            </p>
                                    <?php } ?>
                            <?php } ?>

                            <?php
                            $todayStart = strtotime(date('Y-m-d'));
                            $bookingDayStart = strtotime(date('Y-m-d', strtotime($booking['Booking_date'])));
                            $daysUntilBooking = ($bookingDayStart - $todayStart) / 86400;
                            $canReject = $booking['status'] === 'pending' && $daysUntilBooking >= 2;
                            ?>

                            <?php if ($booking['status'] === 'pending') { ?>
                                    <div class="popup_buttons">
                                        <form method="POST">
                                            <input type="hidden" name="booking_id" value="<?php echo (int) $booking['Booking_id']; ?>">
                                            <button type="submit" name="approve_booking" class="approve_btn">
                                                Approve
                                            </button>
                                        </form>

                                        <?php if ($canReject) { ?>
                                                <button type="button" class="reject_btn"
                                                    popovertarget="reject_<?php echo (int) $booking['Booking_id']; ?>"
                                                    popovertargetaction="show">
                                                    Reject
                                                </button>
                                        <?php } else { ?>
                                                <button type="button" class="reject_btn" disabled style="opacity:0.5;cursor:not-allowed;"
                                                    title="Can only reject bookings 2 or more days away">
                                                    Reject
                                                </button>
                                        <?php } ?>
                                    </div>
                                    <?php if (!$canReject) { ?>
                                            <p style="color:#dc2626;font-size:12px;margin-top:8px;">
                                                Bookings less than 2 days away cannot be rejected.
                                            </p>
                                    <?php } ?>
                            <?php } elseif ($booking['status'] === 'approved') { ?>
                                    <p style="color:#6b7280;font-size:12px;margin-top:8px;">
                                        Approved bookings cannot be rejected.
                                    </p>
                            <?php } ?>
                        </div>
                    </dialog>
                    <?php if ($canReject) { ?>
                            <dialog class="popup-container" popover id="reject_<?php echo (int) $booking['Booking_id']; ?>">
                                <div class="popup">
                                    <h2>Reject Booking</h2>
                                    <p>
                                        <strong>Customer:</strong>
                                        <?php echo htmlspecialchars($booking['customer_name']); ?>
                                    </p>
                                    <form method="POST">
                                        <input type="hidden" name="booking_id" value="<?php echo (int) $booking['Booking_id']; ?>">
                                        <p class="completion-label">
                                            <strong>Reason for rejection:</strong>
                                        </p>
                                        <textarea class="completion-textarea" name="rejection_reason"
                                            placeholder="Please explain why you are rejecting this booking..." required></textarea>
                                        <div class="popup_buttons">
                                            <button type="button" popovertarget="reject_<?php echo (int) $booking['Booking_id']; ?>"
                                                popovertargetaction="hide" class="approve_btn" style="background:#6b7280;">
                                                Cancel
                                            </button>
                                            <button type="submit" name="reject_booking" class="reject_btn">
                                                Confirm Reject
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </dialog>
                    <?php } ?>
                    <dialog class="popup-container" popover id="complete_<?php echo $booking['Booking_id']; ?>">
                        <div class="popup">
                            <h2>Complete Booking</h2>
                            <p>
                                <strong>Customer:</strong>
                                <?php echo $booking['customer_name']; ?>
                            </p>
                            <p class="completion-label">
                                <strong>Describe the work completed:</strong>
                            </p>
                            <form method="POST">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['Booking_id']; ?>">
                                <textarea class="completion-textarea" name="completion_description"
                                    placeholder="Write a description of the work you completed..." required></textarea>
                                <div class="popup_buttons">
                                    <button type="button" popovertarget="complete_<?php echo $booking['Booking_id']; ?>"
                                        popovertargetaction="hide" class="reject_btn">
                                        Cancel
                                    </button>
                                    <button type="submit" name="mark_completed" class="approve_btn">
                                        Complete Booking
                                    </button>
                                </div>
                            </form>
                        </div>
                    </dialog>


                    <dialog class="popup-container" popover id="otp_<?php echo $booking['Booking_id']; ?>">
                        <div class="otp-box">

                            <div class="brand">
                                <div class="brand-logo">A</div>
                                <div class="brand-name">Artipera</div>
                            </div>
                            <h2>Verify Completion</h2>

                            <p class="description">
                                Enter the verification code sent to the customer's email.
                            </p>

                            <?php
                            if (
                                isset($otpError) &&
                                isset($showOtpPopup) &&
                                $showOtpPopup == $booking['Booking_id']
                            ) {
                                ?>
                                    <p class="otp-error">
                                        <?php echo $otpError; ?>
                                    </p>
                            <?php } ?>

                            <div class="otp-title">ENTER CODE</div>

                            <form method="POST" id="otpForm_<?php echo $booking['Booking_id']; ?>">

                                <input type="hidden" name="booking_id" value="<?php echo $booking['Booking_id']; ?>">

                                <div class="passcode-container">

                                    <input type="text" class="passcode-digit" maxlength="1">
                                    <input type="text" class="passcode-digit" maxlength="1">
                                    <input type="text" class="passcode-digit" maxlength="1">
                                    <input type="text" class="passcode-digit" maxlength="1">
                                    <input type="text" class="passcode-digit" maxlength="1">
                                    <input type="text" class="passcode-digit" maxlength="1">

                                </div>

                                <input type="hidden" name="completion_otp"
                                    id="completion_otp_<?php echo $booking['Booking_id']; ?>">

                                <div class="otp-info">
                                    <div>
                                        Expires in <span>2 minutes</span>
                                    </div>
                                </div>

                                <div class="buttons">

                                    <button type="button" popovertarget="otp_<?php echo $booking['Booking_id']; ?>"
                                        popovertargetaction="hide" class="resend-btn">
                                        Cancel
                                    </button>

                                    <button type="submit" name="verify_completion_otp" class="submit-btn">
                                        Verify Code
                                    </button>

                                </div>

                            </form>

                            <div class="security-notice">
                                This verification code can only be used once to confirm
                                the completion of this booking.
                            </div>

                        </div>
                    </dialog>
                    <?php
            } ?>
            <p id="noFilteredBookingsMsg"
                style="display:none;text-align:center;color:#64748b;padding:30px;background:#fff;border:2px solid #e2e8f0;border-radius:15px;">
                No bookings match the selected filters.
            </p>
        </div>
    </div>
    <?php if (isset($showOtpPopup)) { ?>

            <script>
                document.getElementById(
                    "otp_<?php echo $showOtpPopup; ?>"
                ).showPopover();
            </script>

    <?php } ?>
    <script>
        (function () {
            const searchInput = document.getElementById("bookingSearchInput");
            const monthYearInput = document.getElementById("bookingMonthYearFilter");
            const statusSelect = document.getElementById("bookingStatusFilter");
            const resetBtn = document.getElementById("resetBookingFilters");
            const cards = document.querySelectorAll(".customer_bookings .workerin_customer");
            const emptyMsg = document.getElementById("noFilteredBookingsMsg");

            function filterBookings() {
                const q = (searchInput.value || "").trim().toLowerCase();
                const my = monthYearInput.value;
                const s = statusSelect.value;
                let visibleCount = 0;

                cards.forEach(function (card) {
                    const matchesSearch = !q || (card.dataset.search || "").includes(q);
                    const matchesMonthYear = !my || card.dataset.monthYear === my;
                    const matchesStatus = !s || card.dataset.status === s;

                    if (matchesSearch && matchesMonthYear && matchesStatus) {
                        card.style.display = "";
                        visibleCount++;
                    } else {
                        card.style.display = "none";
                    }
                });

                if (emptyMsg) {
                    emptyMsg.style.display = visibleCount === 0 ? "block" : "none";
                }
            }

            if (searchInput) searchInput.addEventListener("input", filterBookings);
            if (monthYearInput) monthYearInput.addEventListener("change", filterBookings);
            if (statusSelect) statusSelect.addEventListener("change", filterBookings);
            if (resetBtn) {
                resetBtn.addEventListener("click", function () {
                    searchInput.value = "";
                    monthYearInput.value = "";
                    statusSelect.value = "";
                    filterBookings();
                });
            }
        })();

        document.querySelectorAll(".passcode-digit").forEach(function (input, index, inputs) {

            input.addEventListener("input", function () {

                this.value = this.value.replace(/[^0-9]/g, "");

                if (this.value && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });

            input.addEventListener("keydown", function (e) {

                if (e.key === "Backspace" && !this.value && index > 0) {
                    inputs[index - 1].focus();
                }
            });
        });

        document.querySelectorAll("form[id^='otpForm_']").forEach(function (form) {

            form.addEventListener("submit", function () {

                let inputs = form.querySelectorAll(".passcode-digit");
                let otp = "";

                inputs.forEach(function (input) {
                    otp += input.value;
                });

                form.querySelector("input[name='completion_otp']").value = otp;
            });

        });
    </script>
    <?php if ($bookingFlash !== '') { ?>
            <script>
                Swal.fire({
                    text: <?php echo json_encode($bookingFlash); ?>,
                    icon: <?php echo json_encode($bookingFlashType); ?>,
                    confirmButtonText: "OK"
                });
            </script>
    <?php } ?>
</body>

</html>