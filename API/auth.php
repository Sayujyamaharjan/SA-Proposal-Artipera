<?php
header("Content-Type: application/json");
require_once __DIR__ . '/../php/connect.php';
require_once __DIR__ . '/../php/authFunction.php';

$action = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === "POST") {

    switch ($action) {
        case "otp_verification":
            handleOtpVerification($_POST, $conn);
            break;

        default:
            echo json_encode([
                "status" => 400,
                "message" => "Invalid action.",
                "error" => true
            ]);
            break;
    }
} else {
    echo json_encode([
        "status" => 405,
        "message" => "Method not allowed.",
        "error" => true
    ]);
}