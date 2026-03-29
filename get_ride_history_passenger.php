<?php
session_start();
require 'dbconnect.php';

if (!isset($_SESSION['passenger_id'])) {
    echo json_encode([]);
    exit;
}

$passenger_id = $_SESSION['passenger_id'];

$sql = "SELECT rr.pickup_location, rr.destination, rr.fare, rr.status, rr.request_time, d.full_name AS driver_name
        FROM ride_requests rr
        LEFT JOIN drivers d ON rr.driver_id = d.driver_id
        WHERE rr.passenger_id = ?
        ORDER BY rr.request_time DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $passenger_id);
$stmt->execute();
$result = $stmt->get_result();

$rides = [];
while ($row = $result->fetch_assoc()) {
    $rides[] = $row;
}

echo json_encode($rides);

$stmt->close();
$conn->close();
?>
