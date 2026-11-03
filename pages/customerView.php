<?php
include '../components/Navbar.php';
include "../php/connect.php";
include "../php/authGuard.php";
include "../components/fetchWorkers.php";

$workerDetails = fetchWorkers($conn);

$userIdUrl = $_GET['user_id'] ?? NULL;

$worker = null;
if ($workerDetails) {
    foreach ($workerDetails as $item) {
        if ((int) $item['user_id'] === (int) $userIdUrl) {
            $worker = $item;
            break;
        }
    }
}

$minDate = date('Y-m-d', strtotime('+1 day'));
$maxDate = date('Y-m-d', strtotime('+7 days'));
$bookedSlots = [];

$customerAddress = '';
if (!empty($_SESSION['user_id'])) {
    $addrStmt = mysqli_prepare($conn, "SELECT address FROM users WHERE user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($addrStmt, "i", $_SESSION['user_id']);
    mysqli_stmt_execute($addrStmt);
    $addrRes = mysqli_stmt_get_result($addrStmt);
    if ($addrRow = mysqli_fetch_assoc($addrRes)) {
        $customerAddress = $addrRow['address'] ?? '';
    }
    mysqli_stmt_close($addrStmt);
}

if ($worker) {
    $workerId = (int) $worker['Worker_id'];

    $bookedSlotStmt = mysqli_prepare(
        $conn,
        "SELECT DATE_FORMAT(Booking_date, '%Y-%m-%d %H:%i') AS booked_slot
         FROM booking
         WHERE Worker_id = ?
         AND status IN ('pending', 'approved')"
    );
    mysqli_stmt_bind_param($bookedSlotStmt, "i", $workerId);
    mysqli_stmt_execute($bookedSlotStmt);
    $bookedSlotResult = mysqli_stmt_get_result($bookedSlotStmt);

    while ($row = mysqli_fetch_assoc($bookedSlotResult)) {
        $bookedSlots[] = $row['booked_slot'];
    }
    mysqli_stmt_close($bookedSlotStmt);
}

$reviews = [];

if ($worker) {
    $workerId = $worker['Worker_id'];

    $reviewSql = "
        SELECT
            r.Rating,
            r.Comment,
            b.Booking_date,
            u.name AS reviewer_name,
            u.profile_image AS reviewer_profile
        FROM review r
        JOIN booking b ON r.Booking_id = b.Booking_id
        JOIN users u ON b.user_id = u.user_id
        WHERE r.Worker_id = '$workerId'
        ORDER BY b.Booking_date DESC
    ";

    $reviewResult = mysqli_query($conn, $reviewSql);

    while ($row = mysqli_fetch_assoc($reviewResult)) {
        $reviews[] = $row;
    }
}

if (isset($_POST['save_worker'])) {
    $user_id = (int) $_SESSION['user_id'];
    $worker_id = (int) $_POST['worker_id'];

    $check_stmt = mysqli_prepare($conn, "SELECT saved_id FROM saved_workers WHERE user_id = ? AND worker_id = ?");
    mysqli_stmt_bind_param($check_stmt, "ii", $user_id, $worker_id);
    mysqli_stmt_execute($check_stmt);
    mysqli_stmt_store_result($check_stmt);

    if (mysqli_stmt_num_rows($check_stmt) == 0) {
        $ins_stmt = mysqli_prepare($conn, "INSERT INTO saved_workers(user_id, worker_id) VALUES(?, ?)");
        mysqli_stmt_bind_param($ins_stmt, "ii", $user_id, $worker_id);
        mysqli_stmt_execute($ins_stmt);
        mysqli_stmt_close($ins_stmt);
    }
    mysqli_stmt_close($check_stmt);
}

if (isset($_POST['confirm_booking'])) {

    $user_id = (int) $_SESSION['user_id'];
    $worker_id = (int) $worker['Worker_id'];
    $pricing = (int) $worker['base_rate'] + 50;

    $address = trim($_POST['address']);
    $booking_date = trim($_POST['booking_date'] ?? '');
    $booking_time = trim($_POST['booking_time'] ?? '');
    $description = trim($_POST['description']);

    $selectedDt = DateTime::createFromFormat('Y-m-d H:i', $booking_date . ' ' . $booking_time);
    $nowDt = new DateTime('now');

    if (!$selectedDt) {
        echo "<script>
    window.addEventListener('load', function() {
        Swal.fire({
            text: 'Please select a valid booking date and time.',
            confirmButtonText: 'OK'
        }).then(() => {
            window.history.back();
        });
    });
</script>";
    } elseif ($booking_date < $minDate || $booking_date > $maxDate) {
        echo "<script>
    window.addEventListener('load', function() {
        Swal.fire({
            text: 'You can only book a worker from tomorrow up to 7 days in advance.',
            confirmButtonText: 'OK'
        }).then(() => {
            window.history.back();
        });
    });
</script>";
    } elseif ($selectedDt < $nowDt) {
        echo "<script>
    window.addEventListener('load', function() {
        Swal.fire({
            text: 'You cannot book a date and time in the past. Please select a future date and time.',
            confirmButtonText: 'OK'
        }).then(() => {
            window.history.back();
        });
    });
</script>";
    } else {
        $booking_datetime = $selectedDt->format('Y-m-d H:i:s');
        $booking_slot = $selectedDt->format('Y-m-d H:i');

        // Check if worker is already booked on this exact date and time
        $chk_stmt = mysqli_prepare($conn, "SELECT Booking_id FROM booking WHERE Worker_id = ? AND DATE_FORMAT(Booking_date, '%Y-%m-%d %H:%i') = ? AND status IN ('pending', 'approved') LIMIT 1");
        mysqli_stmt_bind_param($chk_stmt, "is", $worker_id, $booking_slot);
        mysqli_stmt_execute($chk_stmt);
        mysqli_stmt_store_result($chk_stmt);

        if (mysqli_stmt_num_rows($chk_stmt) > 0) {
            echo "<script>
    window.addEventListener('load', function() {
        Swal.fire({
            text: 'This worker is already booked on this date and time. Please select another date or time.',
            confirmButtonText: 'OK'
        }).then(() => {
            window.history.back();
        });
    });
</script>";
        } else {
            $ins_stmt = mysqli_prepare($conn, "INSERT INTO booking (user_id, Worker_id, address, pricing, Booking_date, Booking_detail, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
            mysqli_stmt_bind_param($ins_stmt, "iisiss", $user_id, $worker_id, $address, $pricing, $booking_datetime, $description);
            mysqli_stmt_execute($ins_stmt);
            mysqli_stmt_close($ins_stmt);

            echo "<script>
    window.addEventListener('load', function() {
        Swal.fire({
            text: 'Booking confirmed successfully!',
            confirmButtonText: 'OK'
        }).then(() => {
            window.location.href = window.location.href;
        });
    });
</script>";
        }
        mysqli_stmt_close($chk_stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="../css/choose.css">
    <script src="../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
</head>

<body>
    <?php Navbar("view") ?>
    <div class="dashboard_right">
        <div class="profile_info">
            <div class="profile_logo_view">
                <?php echo renderProfileAvatar($worker['name'], $worker['profile_image'] ?? ''); ?>
            </div>
            <div class="profile_view_text">
                <p class="profile_view_name"><?php echo $worker['name'] ?></p>
                <div class="verify_manage">
                    <p class="profile_view_category"><?php echo $worker['category_name'] ?></p>
                </div>
                <div class="details">
                    <div class="rating_data">
                        <div class="rating_number">
                            <img src="../assets/logo/star.png" alt="" class="view_rate">
                            <span class="rating_view"><?php echo htmlspecialchars($worker['rating'] ?? '0.0'); ?></span>
                        </div>
                        <span class="rating_txt">Rating</span>
                    </div>
                    <div class="experience_data">
                        <p class="rating_view"><?php echo $worker['year_of_experience'] ?> years</p>
                        <p class="rating_txt">Experience</p>
                    </div>
                    <?php $isVerified = strtolower($worker['validation_status'] ?? '') === 'approved'; ?>
                    <div class="view_status <?php echo $isVerified ? '' : 'unverified'; ?>">
                        <p class="status_detail">
                            <?php echo $isVerified ? '✓ Verified' : 'Unverified'; ?>
                        </p>
                    </div>
                </div>
                <div class="worker_services_view">
                    <?php foreach ($worker['services'] as $service) { ?>
                        <div class="service">
                            <?php echo $service['name'] ?? "sam" ?>
                        </div>
                    <?php } ?>
                </div>
            </div>
            <div class="view_buttons">
                <p class="view_price">NPR <?php echo $worker['base_rate'] ?>/hr</p>
                <div class="btns">
                    <?php if ($isVerified) { ?>
                        <button type="button" class="book_btn button" popovertarget="popupbox"
                            popovertargetaction="show">Book now</button>
                    <?php } else { ?>
                        <button type="button" class="book_btn button" onclick="confirmUnverifiedBooking()">Book now</button>
                    <?php } ?>
                    <form action="" method="POST">
                        <input type="hidden" name="worker_id" value="<?php echo $worker['Worker_id']; ?>">
                        <button type="submit" name="save_worker" class="save_btn button">
                            <span class="love">♥&nbsp;</span>Save
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="view_bottom">
            <div class="left_section">
                <div class="view_container">
                    <p class="head">About</p>
                    <p class="paragraph">
                        <?php
                        echo $worker['bio'];
                        ?>
                    </p>
                </div>
                <div class="view_container">
                    <p class="head">Customer Reviews</p>
                    <?php if (!empty($reviews)) { ?>

                        <?php foreach ($reviews as $review) { ?>

                            <div class="review_container">
                                <div class="review_header">

                                    <div class="view_profile_logo">
                                        <?php echo renderProfileAvatar($review['reviewer_name'], $review['reviewer_profile'] ?? ''); ?>
                                    </div>

                                    <div class="view_profile_text">
                                        <p class="view_profile_name">
                                            <?php echo $review['reviewer_name']; ?>
                                        </p>

                                        <span class="review_date">
                                            <?php echo date('M d, Y', strtotime($review['Booking_date'])); ?>
                                        </span>
                                    </div>
                                </div>
                                <p class="review_text">
                                    <?php echo $review['Comment']; ?>
                                </p>
                            </div>
                        <?php } ?>
                    <?php } else { ?>
                        <p class="paragraph">
                            No reviews available yet.
                        </p>

                    <?php } ?>
                </div>

            </div>
        </div>
    </div>

    <dialog class="popup-container" popover id="popupbox">
        <div class="popup">
            <div class="booking_modal">
                <h1 class="worker_name">
                    <?php echo $worker['name'] ?? "Ram" ?>
                </h1>
                <p class="worker_info">
                    <?php echo $worker['category_name'] ?? "electrician" ?> · NPR
                    <?php echo $worker['base_rate'] ?? 100 ?>/hr
                </p>
                <form method="POST" id="bookingForm">
                    <input type="hidden" name="worker_id" value="<?php echo $worker['Worker_id']; ?>">
                    <input type="hidden" name="pricing" value="<?php echo $worker['base_rate'] + 50; ?>">
                    <div class="form_group">
                        <label>Service Needed</label>
                        <select name="service_name">

                            <?php foreach ($worker['services'] as $service) { ?>
                                <option value="<?php echo htmlspecialchars($service['name']); ?>">
                                    <?php echo $service['name'] ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="form_group">
                            <label>Date</label>
                            <input type="date" name="booking_date" id="booking_date" min="<?php echo $minDate; ?>"
                                max="<?php echo $maxDate; ?>" value="<?php echo $minDate; ?>" required>
                        </div>
                        <div class="form_group">
                            <label>Time</label>
                            <input type="time" name="booking_time" id="booking_time" value="10:00" min="08:00"
                                max="18:00" step="1800" required>
                        </div>
                    </div>
                    <div class="form_group">
                        <label>Address</label>
                        <input type="text" name="address" value="<?php echo htmlspecialchars($customerAddress); ?>"
                            placeholder="Your full address" required>
                    </div>
                    <div class="form_group">
                        <label>Description of Problem</label>
                        <textarea name="description" rows="5"
                            placeholder="Describe what needs to be done..."></textarea>
                    </div>
                    <div class="price_box">
                        <div class="price_row">
                            <span>Hourly Rate</span>
                            <span>NPR <?php echo $worker['base_rate'] ?></span>
                        </div>

                        <div class="price_row total">
                            <span>Estimated Total</span>
                            <span>NPR <?php echo $worker['base_rate'] ?></span>
                        </div>
                    </div>
                    <button class="confirm_btn" type="submit" name="confirm_booking" id="confirmBtn">Confirm
                        Booking</button>
                    <button class="cancel_btn" type="button" popovertarget="popupbox" popovertargetaction="hide">Cancel
                    </button>
                </form>
            </div>
        </div>
    </dialog>
    <script>
        const bookedSlots = <?php echo json_encode($bookedSlots); ?>;
        const minBookingDate = <?php echo json_encode($minDate); ?>;
        const maxBookingDate = <?php echo json_encode($maxDate); ?>;
        const dateInput = document.getElementById("booking_date");
        const timeInput = document.getElementById("booking_time");
        const bookingForm = document.getElementById("bookingForm");
        const confirmBtn = document.getElementById("confirmBtn");
        const popupbox = document.getElementById("popupbox");

        function validateBookingDateTime(showAlert) {
            const dateVal = dateInput.value;
            const timeVal = timeInput.value;

            if (!dateVal || !timeVal) {
                confirmBtn.disabled = false;
                return true;
            }

            if (dateVal < minBookingDate || dateVal > maxBookingDate) {
                confirmBtn.disabled = true;
                if (showAlert) {
                    Swal.fire({
                        text: 'You can only book a worker from tomorrow up to 7 days in advance.',
                        confirmButtonText: 'OK',
                        target: popupbox
                    });
                }
                return false;
            }

            const selectedDateTime = new Date(`${dateVal}T${timeVal}`);
            const now = new Date();

            if (selectedDateTime < now) {
                confirmBtn.disabled = true;
                if (showAlert) {
                    Swal.fire({
                        text: 'You cannot book a date and time in the past. Please select a future date and time.',
                        confirmButtonText: 'OK',
                        target: popupbox
                    });
                }
                return false;
            }

            const slotKey = `${dateVal} ${timeVal}`;
            if (bookedSlots.includes(slotKey)) {
                confirmBtn.disabled = true;
                if (showAlert) {
                    Swal.fire({
                        text: 'This worker is already booked on this date and time. Please select another date or time.',
                        confirmButtonText: 'OK',
                        target: popupbox
                    });
                }
                return false;
            }

            confirmBtn.disabled = false;
            return true;
        }

        dateInput.addEventListener("change", function () {
            validateBookingDateTime(true);
        });

        timeInput.addEventListener("change", function () {
            validateBookingDateTime(true);
        });

        bookingForm.addEventListener("submit", function (e) {
            if (!validateBookingDateTime(true)) {
                e.preventDefault();
            }
        });

        validateBookingDateTime(false);

        function confirmUnverifiedBooking() {
            Swal.fire({
                icon: 'warning',
                title: 'Unverified Worker',
                text: 'This worker is unverified, so booking this worker will be at your own risk.',
                showCancelButton: true,
                confirmButtonText: 'Book Anyway',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    popupbox.showPopover();
                }
            });
        }
    </script>
</body>

</html>