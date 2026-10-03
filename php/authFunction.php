<?php
include 'caller.php';
session_start();

function handleOtpVerification($data, $conn)
{
    $submittedOtp = $data['otp_code'] ?? '';
    $sessionOtp = $_SESSION['otp'] ?? null;
    $expiresAt = $_SESSION['otp_expires'] ?? null;
    // Check whether OTP exists
    if ($sessionOtp === null || $expiresAt === null) {
        http_response_code(400);
        echo json_encode([
            "status" => 400,
            "message" => "OTP not found or session expired",
            "error" => true
        ]);
        return;
    }
    // Check expiry
    if (time() > $expiresAt) {
        unset($_SESSION['otp'], $_SESSION['otp_expires']);
        http_response_code(400);
        echo json_encode([
            "status" => 400,
            "message" => "OTP expired",
            "error" => true
        ]);
        return;
    }
    // Check OTP
    if ((string) trim($submittedOtp) !== (string) trim($sessionOtp)) {
        http_response_code(400);
        echo json_encode([
            "status" => 400,
            "message" => "Invalid OTP",
            "error" => true
        ]);
        return;
    }
    // OTP is correct
    $signup = $_SESSION['pending_signup'] ?? null;

    if (!$signup) {
        http_response_code(400);
        echo json_encode([
            "status" => 400,
            "message" => "Pending signup details not found. Please sign up again.",
            "error" => true
        ]);
        return;
    }

    $status = process_pending_user($conn, $signup);

    unset($_SESSION['otp'], $_SESSION['otp_expires']);
    respondJson($status['status'], $status['message']);


}
function process_pending_user($conn, $signup)
{
    $pending_signup = $signup;

    $full_name = $pending_signup['full_name'];
    $email = $pending_signup['email'];
    $phone = $pending_signup['phone'];
    $address = $pending_signup['address'];
    $hashed_password = $pending_signup['password'];
    $role = $pending_signup['role'];
    $profile_image = $pending_signup['profile_image'];

    $sql = "INSERT INTO users
        (name, email, password, phone, address, role, profile_image)
        VALUES (?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [
            "error" => true,
            "message" => "Database error: " . mysqli_error($conn),
            "status" => 500
        ];
    }
    mysqli_stmt_bind_param(
        $stmt,
        "sssssss",
        $full_name,
        $email,
        $hashed_password,
        $phone,
        $address,
        $role,
        $profile_image
    );

    $res = mysqli_stmt_execute($stmt);

    if ($res) {

        $user_id = mysqli_insert_id($conn);

        if ($role == 'worker') {
            $workerSql = "INSERT INTO worker (user_id) VALUES (?)";
            $workerStmt = mysqli_prepare($conn, $workerSql);

            if ($workerStmt) {
                mysqli_stmt_bind_param($workerStmt, "i", $user_id);
                mysqli_stmt_execute($workerStmt);
            }
        }

        unset($_SESSION['pending_signup']);

        return [
            "error" => false,
            "message" => "Account Created successfully",
            "status" => 200
        ];
    } else {
        return [
            "error" => true,
            "message" => "Failed to create user account: " . mysqli_stmt_error($stmt),
            "status" => 500
        ];
    }
}
?>