<?php
require 'dbconnect.php';

$fullname = trim($_POST["fullname"]);
$contact = trim($_POST["contact"]);
$address = trim($_POST["address"]);
$username = trim($_POST["username"]);
$password = trim($_POST["password"]);

// Simple check for empty fields
if (empty($fullname) || empty($contact) || empty($address) || empty($username) || empty($password)) {
  echo "Please fill out all fields.";
  exit;
}

// Check if username already taken
$stmt = $conn->prepare("SELECT id FROM passenger WHERE username=?");
$stmt->bind_param("s", $username); $stmt->execute(); $stmt->store_result();
if ($stmt->num_rows > 0) {
  echo "Username already taken.";
  $stmt->close(); $conn->close();
  exit;
}
$stmt->close();

// Hash the password
$hash = password_hash($password, PASSWORD_DEFAULT);

// Save to DB
$stmt = $conn->prepare("INSERT INTO passenger (fullname, contact, address, username, password) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("sssss", $fullname, $contact, $address, $username, $hash);

if ($stmt->execute()) {
  echo "success";
} else {
  echo "Signup failed: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>