<?php
header('Content-Type: application/json');
$conn = new mysqli("localhost", "root", "", "habal");

$username = $_GET['username'];
$query = "SELECT rides.status, rides.driver_name 
          FROM rides 
          JOIN passenger ON rides.passenger_id = passenger.id 
          WHERE passenger.username = ? 
          ORDER BY rides.created_at DESC LIMIT 1";

$stmt = $conn->prepare($query);
$stmt->bind_param("s", $username);
$stmt->execute();

$result = $stmt->get_result();
$data = $result->fetch_assoc();

echo json_encode($data ?: []);
?>
