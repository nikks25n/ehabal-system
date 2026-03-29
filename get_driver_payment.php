<?php
require 'dbconnect.php';

$driver_id = $_GET['driver_id'] ?? null;

if (!$driver_id) {
    echo json_encode(['error' => 'No driver ID provided']);
    exit;
}

$stmt = $conn->prepare("SELECT gcash_qr, gcash_link FROM drivers WHERE driver_id = ?");
$stmt->bind_param("i", $driver_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();

echo json_encode($result ?: []);
