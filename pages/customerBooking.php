<?php

include '../php/authGuard.php';
include '../components/Navbar.php';
include '../components/fetchWorkers.php';

$user_id = (int) $_SESSION['user_id'];
syncBookingStatuses($conn);
$checkRejectionCol = mysqli_query($conn, "SHOW COLUMNS FROM booking LIKE 'rejection_reason'");
if ($checkRejectionCol && mysqli_num_rows($checkRejectionCol) === 0) {
    mysqli_query($conn, "ALTER TABLE booking ADD COLUMN rejection_reason TEXT NULL DEFAULT NULL");
}
$message = "";
$messageType = "error";

if (isset($_SESSION['review_flash'])) {
    $message = $_SESSION['review_flash']['message'] ?? '';
    $messageType = $_SESSION['review_flash']['type'] ?? 'error';
    unset($_SESSION['review_flash']);
}

if (isset($_POST['cancel_booking'])) {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);

    $cStmt = $conn->prepare("SELECT Booking_date, status FROM booking WHERE Booking_id = ? AND user_id = ? LIMIT 1");
    $cStmt->bind_param("ii", $booking_id, $user_id);
    $cStmt->execute();
    $cRes = $cStmt->get_result();
    $cRow = $cRes->fetch_assoc();
    $cStmt->close();

    if (!$cRow) {
        $_SESSION['review_flash'] = [
            'message' => 'Booking not found.',
            'type' => 'error'
        ];
        header("Location: customerBooking.php");
        exit;
    }

    if ($cRow['status'] !== 'approved') {
        $_SESSION['review_flash'] = [
            'message' => 'Only approved bookings can be cancelled.',
            'type' => 'error'
        ];
        header("Location: customerBooking.php");
        exit;
    }

    $todayStart = strtotime(date('Y-m-d'));
    $bookingDayStart = strtotime(date('Y-m-d', strtotime($cRow['Booking_date'])));
    $daysUntilBooking = ($bookingDayStart - $todayStart) / 86400;

    if ($daysUntilBooking < 2) {
        $_SESSION['review_flash'] = [
            'message' => 'You can only cancel an approved booking that is 2 or more days away.',
            'type' => 'error'
        ];
        header("Location: customerBooking.php");
        exit;
    }

    $uStmt = $conn->prepare("UPDATE booking SET status = 'cancelled' WHERE Booking_id = ? AND user_id = ?");
    $uStmt->bind_param("ii", $booking_id, $user_id);
    $uStmt->execute();
    $uStmt->close();

    $_SESSION['review_flash'] = [
        'message' => 'Booking cancelled successfully.',
        'type' => 'success'
    ];
    header("Location: customerBooking.php");
    exit;
}

if (isset($_POST['submit_review'])) {

    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    if ($booking_id <= 0 || $rating < 1 || $rating > 5 || $comment === '') {
        $_SESSION['review_flash'] = [
            'message' => 'Please select a star rating and write your review.',
            'type' => 'error'
        ];
        header("Location: customerBooking.php");
        exit;
    }

    $sql = "SELECT Worker_id
            FROM booking
            WHERE Booking_id = ?
            AND user_id = ?
            AND status = 'completed'";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $booking_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $booking = $result->fetch_assoc();
        $worker_id = (int) $booking['Worker_id'];
        $stmt->close();

        $sql = "SELECT Review_id
                FROM review
                WHERE Booking_id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $stmt->close();
            $_SESSION['review_flash'] = [
                'message' => 'You have already reviewed this booking.',
                'type' => 'error'
            ];
            header("Location: customerBooking.php");
            exit;
        } else {
            $stmt->close();

            $sql = "INSERT INTO review
                    (Rating, Comment, Booking_id, Worker_id)
                    VALUES (?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "isii",
                $rating,
                $comment,
                $booking_id,
                $worker_id
            );

            if ($stmt->execute()) {
                $stmt->close();
                $_SESSION['review_flash'] = [
                    'message' => 'Review submitted successfully.',
                    'type' => 'success'
                ];
                header("Location: customerBooking.php");
                exit;
            } else {
                $stmt->close();
                $_SESSION['review_flash'] = [
                    'message' => 'Failed to submit review. Please try again.',
                    'type' => 'error'
                ];
                header("Location: customerBooking.php");
                exit;
            }
        }
    } else {
        $stmt->close();
        $_SESSION['review_flash'] = [
            'message' => 'Completed booking not found.',
            'type' => 'error'
        ];
        header("Location: customerBooking.php");
        exit;
    }
}

$sql = "SELECT  b.Booking_id,  b.address, b.pricing,
            b.Booking_date, b.Booking_detail,b.status, b.rejection_reason,
            b.Worker_id, b.user_id,
            u.user_id AS worker_user_id,
            u.name AS worker_name,
            u.profile_image AS worker_profile,
            r.Review_id,
            r.Rating AS review_rating,
            r.Comment AS review_comment
        FROM booking b
        INNER JOIN worker w 
            ON b.Worker_id = w.Worker_id
        INNER JOIN users u 
            ON w.user_id = u.user_id
        LEFT JOIN review r
            ON b.Booking_id = r.Booking_id
        WHERE b.user_id = ?
        ORDER BY b.Booking_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$bookings = [];

while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="stylesheet" href="../css/dashboard.css">
    <script src="../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
</head>

<body>
    <?php Navbar("bookings") ?>
    <div class="dashboard_right">
        <p class="greetings">My Bookings</p>
        <div class="booking_filters"
            style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;background:#fff;border:2px solid #e2e8f0;border-radius:15px;padding:16px 20px;margin-bottom:20px;">
            <input type="text" id="bookingSearchInput" placeholder="Search worker, service, or location..."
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
            <?php
            foreach ($bookings as $book) {
                $bookStatus = ($book['status'] === "pending" ? "warn" : ($book['status'] === "approved" ? "approve" : ($book['status'] === "completed" ? "success" : "danger")));
                $bookMonthYear = date('Y-m', strtotime($book['Booking_date']));
                $bookStatusVal = strtolower(trim((string) $book['status']));
                $bookSearchText = strtolower(trim(($book['worker_name'] ?? '') . ' ' . ($book['Booking_detail'] ?? '') . ' ' . ($book['address'] ?? '')));
                ?>

                <div class="workerin_customer" data-month-year="<?php echo htmlspecialchars($bookMonthYear); ?>"
                    data-status="<?php echo htmlspecialchars($bookStatusVal); ?>"
                    data-search="<?php echo htmlspecialchars($bookSearchText); ?>">
                    <div class="workerprof">
                        <div class="worker_profile_logo">
                            <?php echo renderProfileAvatar($book['worker_name'], $book['worker_profile'] ?? ''); ?>
                        </div>
                        <div class="bookings_contents">
                            <div class="worker_profile_text">
                                <p class="job">
                                    <a href="customerView.php?user_id=<?php echo (int) $book['worker_user_id']; ?>">
                                        <?php echo htmlspecialchars($book['worker_name']); ?>
                                    </a>
                                </p>
                                <p class="worker_profile_name">
                                    <?php echo htmlspecialchars($book['Booking_detail']); ?>
                                </p>
                            </div>
                            <div class="booking_date">
                                <div>
                                    <span>Date</span>
                                    <strong>
                                        <?php echo date('M d', strtotime($book['Booking_date'])); ?>
                                    </strong>
                                </div>
                            </div>
                            <div class="<?php echo $bookStatus ?>"><?php echo htmlspecialchars($book['status']); ?></div>
                            <div class="my_status">

                                <div class="my_status_buttons">
                                    <button type="button" class="button_reponse"
                                        popovertarget="booking_<?php echo (int) $book['Booking_id']; ?>"
                                        popovertargetaction="show">
                                        View Details
                                    </button>

                                    <?php
                                    $todayStart = strtotime(date('Y-m-d'));
                                    $bookingDayStart = strtotime(date('Y-m-d', strtotime($book['Booking_date'])));
                                    $daysUntilBooking = ($bookingDayStart - $todayStart) / 86400;
                                    $canCancel = $book['status'] === 'approved' && $daysUntilBooking >= 2;
                                    ?>

                                    <?php if ($canCancel) { ?>
                                        <form method="POST" style="display:inline;"
                                            onsubmit="return confirm('Are you sure you want to cancel this booking?');">
                                            <input type="hidden" name="booking_id"
                                                value="<?php echo (int) $book['Booking_id']; ?>">
                                            <button type="submit" name="cancel_booking" class="button_reponse"
                                                style="background:#fee2e2;color:#991b1b;border-color:#fca5a5;">
                                                Cancel
                                            </button>
                                        </form>
                                    <?php } ?>

                                    <?php if ($book['status'] === "completed" && empty($book['Review_id'])) { ?>
                                        <button type="button" class="leave" popovertarget="popupbox_review"
                                            popovertargetaction="show"
                                            onclick="setReviewBooking(<?php echo (int) $book['Booking_id']; ?>)">
                                            Leave Review
                                        </button>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <dialog class="popup-container" popover id="booking_<?php echo (int) $book['Booking_id']; ?>">
                    <div class="popup">
                        <h2>Booking Details</h2>
                        <p>
                            <strong>Worker:</strong>
                            <?php echo htmlspecialchars($book['worker_name']); ?>
                        </p>
                        <p>
                            <strong>Location:</strong>
                            <?php echo htmlspecialchars($book['address']); ?>
                        </p>
                        <div class="time">
                            <p>
                                <strong>Date:</strong>
                                <?php echo date('d M Y', strtotime($book['Booking_date'])); ?>
                            </p>
                            <p>
                                <strong>Time:</strong>
                                <?php echo date('g:i A', strtotime($book['Booking_date'])); ?>
                            </p>
                        </div>
                        <p>
                            <strong>Description:</strong><br>
                            <?php echo htmlspecialchars($book['Booking_detail']); ?>
                        </p>
                        <?php if ($book['status'] === 'rejected') { ?>
                            <p>
                                <strong>Rejection Reason:</strong><br>
                                <?php echo !empty($book['rejection_reason']) ? nl2br(htmlspecialchars($book['rejection_reason'])) : 'No reason provided.'; ?>
                            </p>
                        <?php } ?>
                        <?php if ($canCancel) { ?>
                            <form method="POST" style="margin-top:12px;"
                                onsubmit="return confirm('Are you sure you want to cancel this booking?');">
                                <input type="hidden" name="booking_id" value="<?php echo (int) $book['Booking_id']; ?>">
                                <button type="submit" name="cancel_booking" class="reject_btn"
                                    style="padding:10px 18px;border:none;border-radius:8px;background:#dc2626;color:#fff;cursor:pointer;">
                                    Cancel Booking
                                </button>
                            </form>
                        <?php } ?>
                        <?php if ($book['status'] === 'completed' && !empty($book['Review_id'])) { ?>
                            <p>
                                <strong>Your Rating:</strong>
                                <?php echo str_repeat('★', (int) $book['review_rating']) . str_repeat('☆', max(0, 5 - (int) $book['review_rating'])); ?>
                                (<?php echo (int) $book['review_rating']; ?> / 5)
                            </p>
                            <p>
                                <strong>Your Review:</strong><br>
                                <?php echo nl2br(htmlspecialchars($book['review_comment'])); ?>
                            </p>
                        <?php } ?>
                    </div>
                </dialog>
                <?php

            }
            ?>
            <p id="noFilteredBookingsMsg"
                style="display:none;text-align:center;color:#64748b;padding:30px;background:#fff;border:2px solid #e2e8f0;border-radius:15px;">
                No bookings match the selected filters.
            </p>
        </div>
    </div>

    <dialog class="popup-container-review" popover id="popupbox_review">
        <div class="review_box">
            <h1>Leave a Review</h1>
            <p class="subtitle">
                How was your experience?
            </p>
            <form method="POST" id="reviewForm">
                <input type="hidden" name="booking_id" id="review_booking_id">
                <div class="star-rating">
                    <input type="radio" name="rating" id="star5" value="5">
                    <label for="star5">★</label>
                    <input type="radio" name="rating" id="star4" value="4">
                    <label for="star4">★</label>
                    <input type="radio" name="rating" id="star3" value="3">
                    <label for="star3">★</label>
                    <input type="radio" name="rating" id="star2" value="2">
                    <label for="star2">★</label>
                    <input type="radio" name="rating" id="star1" value="1">
                    <label for="star1">★</label>
                </div>
                <label class="review_label">
                    Your Review
                </label>
                <textarea name="comment" id="review_comment" placeholder="Share your experience with this worker..."
                    required></textarea>
                <div class="btns_review">
                    <button type="submit" name="submit_review" class="submit_btn">
                        Submit Review
                    </button>
                    <button type="button" class="cancel_btn" popovertarget="popupbox_review" popovertargetaction="hide">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </dialog>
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

        function setReviewBooking(bookingId) {
            document.getElementById("reviewForm").reset();
            document.getElementById("review_booking_id").value = bookingId;
        }

        document.getElementById("reviewForm").addEventListener("submit", function (e) {
            const selectedStar = document.querySelector('input[name="rating"]:checked');
            const comment = document.getElementById("review_comment").value.trim();

            if (!selectedStar) {
                e.preventDefault();
                Swal.fire({
                    text: "Please select a star rating.",
                    icon: "warning",
                    confirmButtonText: "OK",
                    target: document.getElementById("popupbox_review")
                });
                return;
            }

            if (!comment) {
                e.preventDefault();
                Swal.fire({
                    text: "Please write your review.",
                    icon: "warning",
                    confirmButtonText: "OK",
                    target: document.getElementById("popupbox_review")
                });
            }
        });
    </script>
    <?php if ($message !== "") { ?>
        <script>
            Swal.fire({
                text: <?php echo json_encode($message); ?>,
                icon: <?php echo json_encode($messageType); ?>,
                confirmButtonText: "OK"
            });
        </script>
    <?php } ?>
</body>

</html>