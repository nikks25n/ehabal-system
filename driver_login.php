<?php
session_start();
require 'dbconnect.php';

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    echo "Please enter both username and password.";
    exit;
}

// Query for driver
$stmt = $conn->prepare("SELECT driver_id, password, full_name FROM drivers WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows === 1) {
    $row = $result->fetch_assoc();

    // In production, use password_verify
    if (password_verify($password, $row['password'])) {
        $_SESSION['driver_id'] = $row['driver_id'];
        $_SESSION['driver_name'] = $row['full_name'];
        echo "success";
    } else {
        echo "Invalid password.";
    }
} else {
    echo "User not found.";
}

$stmt->close();
$conn->close();
?>
