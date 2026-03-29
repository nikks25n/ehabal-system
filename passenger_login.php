<?php
session_start();
require 'dbconnect.php';
require_once __DIR__ . '/api/jwt_helper.php';

header('Content-Type: application/json');
ini_set('display_errors', 1);
error_reporting(E_ALL);

file_put_contents('log.txt', "--- Start: " . date('c') . " ---\n", FILE_APPEND);

// Log POST data
file_put_contents('log.txt', "POST: " . var_export($_POST, true) . "\n", FILE_APPEND);

$username = isset($_POST['username']) ? trim($_POST['username']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

if ($username === '' || $password === '') {
    file_put_contents('log.txt', "Empty username or password\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'Please enter both username and password.']);
    exit;
}

if (!$conn) {
    file_put_contents('log.txt', 'Database connection failed: ' . mysqli_connect_error() . "\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}

$stmt = $conn->prepare("SELECT id, password, fullname FROM passenger WHERE username = ?");
if (!$stmt) {
    file_put_contents('log.txt', "Query preparation failed: " . $conn->error . "\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'Query preparation failed: ' . $conn->error]);
    exit;
}

$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    // Verify hashed password
    if (password_verify($password, $row['password'])) {
        $_SESSION['passenger_id'] = $row['id'];
        $_SESSION['passenger_name'] = $row['fullname'];
        $token = create_jwt([
            'sub' => $row['id'],
            'role' => 'passenger',
            'name' => $row['fullname'],
            'exp' => time() + 86400
        ]);
        file_put_contents('log.txt', "Login success for user: $username\n", FILE_APPEND);
        echo json_encode(['success' => true, 'token' => $token, 'name' => $row['fullname']]);
    } else {
        file_put_contents('log.txt', "Invalid password for user: $username\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Invalid password.']);
    }
} else {
    file_put_contents('log.txt', "User not found: $username\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'User not found.']);
}

$stmt->close();
$conn->close();
?>
