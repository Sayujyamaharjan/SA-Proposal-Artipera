<?php
session_start();
require_once __DIR__ . '/caller.php';

function addDocument($post, $files, $conn)
{
    if (empty($_SESSION['user_id'])) {
        respondJson(401, "Unauthorized. Please log in again.");
    }

    $userId = (int) $_SESSION['user_id'];
    $userName = $_SESSION['name'] ?? 'worker';
    $documentPaths = [];

    mysqli_begin_transaction($conn);

    try {
        $fieldNames = [
            "id_front_photo",
            "id_back_photo",
            "past_work_photo"
        ];

        $documentPaths = uploadImages("worker_documents", $userId, $userName, $fieldNames);

        updateImages(
            $conn,
            "worker",
            $fieldNames,
            $userId,
            $documentPaths
        );

        $statusStmt = mysqli_prepare($conn, "UPDATE worker SET id_status = 'uploaded', work_status = 'uploaded' WHERE user_id = ?");
        mysqli_stmt_bind_param($statusStmt, "i", $userId);
        mysqli_stmt_execute($statusStmt);
        mysqli_stmt_close($statusStmt);

        mysqli_commit($conn);
        respondJson(201, "Documents submitted successfully.", [
            "success" => true,
            "documents" => $documentPaths
        ]);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        deleteUploadedFiles($documentPaths);

        respondJson(400, $e->getMessage(), [
            "success" => false
        ]);
    }
}
?>