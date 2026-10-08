<?php
include '../php/connect.php';
function fetchWorkers($conn, $limit = null, $includeIncomplete = false)
{

    $sql = "SELECT u.*, w.*, c.category_name
            FROM users u
            JOIN worker w ON w.user_id = u.user_id
            LEFT JOIN category c ON c.category_id = w.category_id
            WHERE u.role = 'worker'";

    if (!$includeIncomplete) {
        $sql .= "
            AND EXISTS (
                SELECT 1
                FROM worker_service ws
                WHERE ws.worker_id = w.Worker_id
            )";
    }

    if ($limit !== null) {
        $limit = (int) $limit;
        $sql .= " LIMIT $limit";
    }
    $result = mysqli_query($conn, $sql);
    $workers = [];

    while ($row = mysqli_fetch_assoc($result)) {

        $row['category_name'] = trim($row['category_name'] ?? '') ?: 'Not selected';
        $workerId = (int) $row['Worker_id'];

        $serviceSql = "
            SELECT service_name
            FROM worker_service
            WHERE worker_id = $workerId
        ";

        $serviceResult = mysqli_query($conn, $serviceSql);

        $row['services'] = [];

        while ($service = mysqli_fetch_assoc($serviceResult)) {

            $row['services'][] = [
                'name' => $service['service_name'],
            ];
        }
        $ratingSql = "
        SELECT ROUND(AVG(rating),1) AS rating, COUNT(*) AS review_count
        FROM review
        WHERE Worker_id = $workerId
    ";

        $ratingResult = mysqli_query($conn, $ratingSql);
        $rating = mysqli_fetch_assoc($ratingResult);

        $row['rating'] = ((int) ($rating['review_count'] ?? 0) > 0 && $rating['rating'] !== null)
            ? number_format((float) $rating['rating'], 1)
            : "0.0";
        $workers[] = $row;
    }

    return $workers;
}

function fetchBookings($conn)
{
    $sql = "SELECT b.*, customer.name AS customer_name, worker_user.name AS worker_name
            FROM booking b
            JOIN users customer ON b.user_id = customer.user_id
            JOIN worker w ON b.Worker_id = w.Worker_id
            JOIN users worker_user ON w.user_id = worker_user.user_id";

    $result = mysqli_query($conn, $sql);

    $bookings = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $bookings[] = $row;
    }

    return $bookings;
}

function fetchSavedWorkers($conn, $user_id, $limit)
{
    $user_id = (int) $user_id;
    $limit = (int) $limit;
    $sql = "SELECT u.*, w.*, c.*
            FROM saved_workers s
            JOIN worker w ON s.worker_id = w.Worker_id
            JOIN users u ON w.user_id = u.user_id
            JOIN category c ON w.category_id = c.category_id
            WHERE s.user_id = '$user_id'
                 LIMIT $limit";

    $result = mysqli_query($conn, $sql);

    $workers = [];

    while ($row = mysqli_fetch_assoc($result)) {

        $worker_id = (int) $row['Worker_id'];

        $service_sql = "SELECT service_name
                        FROM worker_service
                        WHERE worker_id = '$worker_id'";

        $service_result = mysqli_query($conn, $service_sql);

        $row['services'] = [];

        while ($service = mysqli_fetch_assoc($service_result)) {
            $row['services'][] = [
                'name' => $service['service_name'],
            ];
        }
        $ratingSql = "
    SELECT ROUND(AVG(rating),1) AS rating, COUNT(*) AS review_count
    FROM review
    WHERE Worker_id = $worker_id
";

        $ratingResult = mysqli_query($conn, $ratingSql);
        $rating = mysqli_fetch_assoc($ratingResult);

        $row['rating'] = ((int) ($rating['review_count'] ?? 0) > 0 && $rating['rating'] !== null)
            ? number_format((float) $rating['rating'], 1)
            : "0.0";
        $workers[] = $row;
    }

    return $workers;
}

function fetchCustomer($conn)
{

    $sql = "SELECT * FROM users WHERE role = 'customer'";

    $result = mysqli_query($conn, $sql);

    $customers = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $customers[] = $row;
        }
    }

    return $customers;
}

function fetchWorkerBookings($conn, $workerId)
{
    $workerId = (int) $workerId;
    $sql = "SELECT b.*, customer.name AS customer_name, customer.phone AS customer_phone, customer.profile_image AS customer_profile,
                   r.Review_id, r.Rating AS review_rating, r.Comment AS review_comment
            FROM booking b
            JOIN users customer
            ON b.user_id = customer.user_id
            LEFT JOIN review r
            ON b.Booking_id = r.Booking_id
            WHERE b.Worker_id = '$workerId'
            ORDER BY b.Booking_id DESC";

    $result = mysqli_query($conn, $sql);

    $bookings = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $bookings[] = $row;
    }

    return $bookings;
}
