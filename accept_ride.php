<?php
session_start();
require 'dbconnect.php';

$ride_id   = $_POST['ride_id'] ?? 0;
$driver_id = $_POST['driver_id'] ?? ($_SESSION['driver_id'] ?? 0);

if (!$ride_id || !$driver_id) {
    echo "error: missing parameters";
    exit;
}

$stmt = $conn->prepare("UPDATE ride_requests 
                        SET driver_id=?, status='accepted', payment_status='unpaid' 
                        WHERE id=? AND status='pending'");
$stmt->bind_param("ii", $driver_id, $ride_id);

if ($stmt->execute()) {
    echo "success";
} else {
    echo "error: ".$conn->error;
}
