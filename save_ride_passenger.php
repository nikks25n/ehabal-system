<?php
// Creates a pending ride request using passenger session (no JWT needed)
session_start();
header('Content-Type: text/plain');
require_once 'dbconnect.php';

if (!isset($_SESSION['passenger_id']) || !is_numeric($_SESSION['passenger_id'])) {
  http_response_code(401);
  echo 'ERROR: Passenger not logged in';
  exit;
}
$passenger_id = (int)$_SESSION['passenger_id'];

// Accept form-urlencoded or fallback to POST array
$pickup      = trim($_POST['pickup'] ?? '');
$destination = trim($_POST['destination'] ?? '');
$fareRaw     = trim($_POST['fare'] ?? '');
$fare        = is_numeric($fareRaw) ? (float)$fareRaw : 0.0;

if ($pickup === '' || $destination === '') {
  http_response_code(400);
  echo 'ERROR: pickup and destination required';
  exit;
}

// Optional simple fare fallback if not provided
if ($fare <= 0) {
  $destLower = strtolower($destination);
  if (in_array($destLower, ['linaban','guintas'])) $fare = 30;
  elseif ($destLower === 'pili') $fare = 50;
  else $fare = 40; // default
}

$stmt = $conn->prepare("INSERT INTO ride_requests (passenger_id, pickup_location, destination, fare, status, request_time, payment_status) VALUES (?, ?, ?, ?, 'pending', NOW(), 'unpaid')");
if (!$stmt) {
  http_response_code(500);
  echo 'ERROR: prepare failed';
  exit;
}
$stmt->bind_param('issd', $passenger_id, $pickup, $destination, $fare);
if ($stmt->execute()) {
  echo 'success';
} else {
  http_response_code(500);
  echo 'ERROR: insert failed';
}
$stmt->close();
$conn->close();

