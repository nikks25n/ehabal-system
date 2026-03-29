<?php
// add_passenger.php
session_start();
require 'dbconnect.php';

// Simple POST handler
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $fullname = $_POST['fullname'] ?? '';
    $email = $_POST['email'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $address = $_POST['address'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!$username || !$password) { $message = "Username & password required."; }
    else {
        // hash password
        $pw = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO passenger (username, fullname, email, contact, address, password) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $username, $fullname, $email, $contact, $address, $pw);
        if ($stmt->execute()) {
            header("Location: passenger_admin.php");
            exit;
        } else {
            $message = "DB error: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Add Passenger</title>
<style>
body{font-family:Arial,Helvetica,sans-serif;padding:18px;background:#f6f8fb}
.form{background:#fff;padding:18px;border-radius:8px;max-width:520px;margin:18px auto}
.input{display:block;margin:8px 0;padding:10px;width:100%;border:1px solid #ddd;border-radius:6px}
.btn{padding:10px 14px;border:0;background:#2a4365;color:#fff;border-radius:6px;cursor:pointer}
.small{color:#666}
</style>
</head>
<body>
<div class="form">
  <h3>Add Passenger</h3>
  <?php if ($message): ?><div style="color:red"><?= htmlspecialchars($message) ?></div><?php endif; ?>
  <form method="post">
    <input name="username" class="input" placeholder="Username" required>
    <input name="password" class="input" placeholder="Password" required type="password">
    <input name="fullname" class="input" placeholder="Full name">
    <input name="email" class="input" placeholder="Email">
    <input name="contact" class="input" placeholder="Contact">
    <input name="address" class="input" placeholder="Address">
    <div style="margin-top:10px;"><button class="btn" type="submit">Add Passenger</button></div>
  </form>
</div>
</body>
</html>
