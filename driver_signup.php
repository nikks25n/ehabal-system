<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$host = "sql100.infinityfree.com";
$user = "if0_40965665";
$password = "2nicanica5";
$database = "if0_40965665_habal";

$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$driverUsername = trim($_POST['username'] ?? '');
$driverPassword = trim($_POST['password'] ?? '');
$driverAddress  = trim($_POST['address']  ?? '');
$driverFullName = trim($_POST['full_name'] ?? '');
$driverContact  = trim($_POST['contact'] ?? '');

// Debug log for troubleshooting
file_put_contents('driver_signup_debug.log', date('Y-m-d H:i:s') . "\nPOST: " . json_encode($_POST) . "\nValues: username=$driverUsername, full_name=$driverFullName, contact=$driverContact, address=$driverAddress\n", FILE_APPEND);

// Output POST data and values for browser debug
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  echo '<pre style="color:#333;background:#ffe;padding:8px;">DEBUG POST: ' . htmlspecialchars(json_encode($_POST)) . "\nValues: username=$driverUsername, full_name=$driverFullName, contact=$driverContact, address=$driverAddress</pre>";
}

// Basic required checks
if ($driverUsername === '' || $driverPassword === '' || $driverFullName === '' || $driverContact === '') {
  echo "Username, password, full name, and contact are required";
  exit();
}

// Check if username already exists
$stmt = $conn->prepare("SELECT driver_id FROM drivers WHERE username = ?"); // uses driver_id
$stmt->bind_param("s", $driverUsername);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
  echo "Username already exists";
  exit();
}
$stmt->close();

// Hash the password
$hashedPassword = password_hash($driverPassword, PASSWORD_DEFAULT);

// Insert new driver, including address, full_name, contact
$stmt = $conn->prepare("INSERT INTO drivers (username, password, address, full_name, contact) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("sssss", $driverUsername, $hashedPassword, $driverAddress, $driverFullName, $driverContact);

if ($stmt->execute()) {
  echo "success";
} else {
  echo "Signup failed. Please try again.";
}

$stmt->close();
$conn->close();
?>
