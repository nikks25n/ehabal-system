<?php
session_start();
require 'dbconnect.php';

if (!isset($_SESSION['passenger_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$ride_id = $_POST['ride_id'] ?? 0;
$method = $_POST['method'] ?? '';

$ride_id = is_numeric($ride_id) ? (int)$ride_id : 0;

if (!$ride_id || !in_array($method, ['cash', 'gcash'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid data']);
    exit;
}

// Mark as paid from passenger side so dashboard shows steady waiting text
$status = 'paid';

$stmt = $conn->prepare("
    UPDATE ride_requests 
    SET payment_method = ?, payment_status = ? 
    WHERE id = ? AND passenger_id = ?
");
$stmt->bind_param("ssii", $method, $status, $ride_id, $_SESSION['passenger_id']);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'payment_method' => $method, 'payment_status' => $status]);
} else {
    echo json_encode(['status' => 'error', 'message' => $conn->error]);
}

$stmt->close();
$conn->close();
?>
