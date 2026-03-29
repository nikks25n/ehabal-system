<?php
session_start();
require 'dbconnect.php';
$driver_id = $_SESSION['driver_id'];

$stmt=$conn->prepare("
    SELECT r.id, r.pickup_location, r.dropoff_location, r.fare, DATE_FORMAT(r.request_time,'%Y-%m-%d %H:%i') AS ride_date,
    p.fullname AS passenger_name
    FROM ride_requests r
    JOIN passengers p ON r.passenger_id=p.id
    WHERE r.driver_id=? AND r.status='completed'
    ORDER BY r.request_time DESC
");
$stmt->bind_param("i",$driver_id);
$stmt->execute();
$res=$stmt->get_result();
$rides=[];
while($row=$res->fetch_assoc()) $rides[]=$row;
echo json_encode($rides);
?>
