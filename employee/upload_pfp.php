<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pfp'])) {
    $user_id = $_SESSION['user_id'];
    $target_dir = "../assets/uploads/pfp/";
    
    // Create directory if it doesn't exist
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $file_extension = pathinfo($_FILES["pfp"]["name"], PATHINFO_EXTENSION);
    $new_filename = "user_" . $user_id . "_" . time() . "." . $file_extension;
    $target_file = $target_dir . $new_filename;

    // Validate file type
    $allowed_types = ['jpg', 'jpeg', 'png', 'svg'];
    if (in_array(strtolower($file_extension), $allowed_types)) {
        if (move_uploaded_file($_FILES["pfp"]["tmp_name"], $target_file)) {
            // Update database with new image path
            $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
            $stmt->bind_param("si", $new_filename, $user_id);
            $stmt->execute();
            
            echo json_encode(['status' => 'success', 'path' => $new_filename]);
        }
    }
}
?>