<?php
session_start();
require 'dbconnect.php';

$driver_id = $_SESSION['driver_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gcash_link = $_POST['gcash_link'] ?? null;
    $gcash_qr = null;

    if (!empty($_FILES['gcash_qr']['name'])) {
        $targetDir = "uploads/gcash_qr/";
        if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);

        $fileName = $driver_id . "_" . basename($_FILES["gcash_qr"]["name"]);
        $targetFilePath = $targetDir . $fileName;

        if (move_uploaded_file($_FILES["gcash_qr"]["tmp_name"], $targetFilePath)) {
            $gcash_qr = $targetFilePath;
        }
    }

    $stmt = $conn->prepare("UPDATE drivers SET gcash_qr = ?, gcash_link = ? WHERE driver_id = ?");
    $stmt->bind_param("ssi", $gcash_qr, $gcash_link, $driver_id);

    if ($stmt->execute()) {
        echo "<script>alert('Payment info saved successfully!'); window.location='driver_dashboard.php';</script>";
    } else {
        echo "<script>alert('Error saving payment info.'); window.location='driver_dashboard.php';</script>";
    }
}
