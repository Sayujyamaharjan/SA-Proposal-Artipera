<?php
require_once __DIR__ . '/caller.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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
            "message" => "OTP not found or session expired. Please request a new code.",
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
            "message" => "OTP has expired. Please request a new code.",
            "error" => true
        ]);
        return;
    }

    // Check OTP
    if ((string) trim($submittedOtp) !== (string) trim($sessionOtp)) {
        http_response_code(400);
        echo json_encode([
            "status" => 400,
            "message" => "Invalid OTP. Please check the code and try again.",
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

    if ($status && empty($status['error'])) {
        unset($_SESSION['otp'], $_SESSION['otp_expires']);
        respondJson(200, $status['message'] ?? "Account Created successfully", ["error" => false]);
    } else {
        respondJson($status['status'] ?? 500, $status['message'] ?? "Failed to create account.", ["error" => true]);
    }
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

    mysqli_begin_transaction($conn);
    try {
        $sql = "INSERT INTO users
            (name, email, password, phone, address, role, profile_image)
            VALUES (?, ?, ?, ?, ?, ?, ?)";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            throw new Exception("Database error: " . mysqli_error($conn));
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
        if (!$res) {
            $err = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            throw new Exception("Failed to create user account: " . $err);
        }

        $user_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        if ($role == 'worker') {
            $workerSql = "INSERT INTO worker (user_id, category_id, year_of_experience, base_rate, id_front_photo, id_back_photo, past_work_photo, degree) VALUES (?, 1, 0, 0, '', '', '', '')";
            $workerStmt = mysqli_prepare($conn, $workerSql);
            if (!$workerStmt) {
                throw new Exception("Database error: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($workerStmt, "i", $user_id);
            if (!mysqli_stmt_execute($workerStmt)) {
                $err = mysqli_stmt_error($workerStmt);
                mysqli_stmt_close($workerStmt);
                throw new Exception("Failed to create worker profile: " . $err);
            }
            mysqli_stmt_close($workerStmt);
        }

        mysqli_commit($conn);
        unset($_SESSION['pending_signup']);

        return [
            "error" => false,
            "message" => "Account Created successfully",
            "status" => 200
        ];
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        return [
            "error" => true,
            "message" => $e->getMessage(),
            "status" => 500
        ];
    }
}
