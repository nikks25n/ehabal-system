<?php
session_start();
require 'dbconnect.php';
$driver_id = $_SESSION['driver_id'] ?? 0;

$stmt=$conn->prepare("SELECT IFNULL(SUM(fare),0) AS total_earnings FROM ride_requests WHERE driver_id=? AND status='completed'");
$stmt->bind_param("i",$driver_id);
$stmt->execute();
$res=$stmt->get_result();
$row=$res->fetch_assoc();
echo json_encode(['total_earnings'=>$row['total_earnings']]);
?>
