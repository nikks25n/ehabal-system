<?php
// edit_passenger.php
session_start();
require 'dbconnect.php';
$id = (int)($_GET['id'] ?? 0);
if (!$id) { header("Location: passenger_admin.php"); exit; }

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = $_POST['fullname'] ?? '';
    $email = $_POST['email'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $address = $_POST['address'] ?? '';

    // handle profile pic upload (optional)
    $profile_pic = null;
    if (!empty($_FILES['profile_pic']['name'])) {
        $f = $_FILES['profile_pic'];
        $ext = pathinfo($f['name'], PATHINFO_EXTENSION);
        $fn = 'passenger_' . $id . '_' . time() . '.' . $ext;
        $dest = __DIR__ . '/uploads/passengers/';
        if (!is_dir($dest)) mkdir($dest,0755,true);
        if (move_uploaded_file($f['tmp_name'], $dest . $fn)) {
            $profile_pic = $fn;
        }
    }

    if ($profile_pic) {
        $stmt = $conn->prepare("UPDATE passenger SET fullname=?, email=?, contact=?, address=?, profile_pic=? WHERE id=?");
        $stmt->bind_param("sssssi", $fullname, $email, $contact, $address, $profile_pic, $id);
    } else {
        $stmt = $conn->prepare("UPDATE passenger SET fullname=?, email=?, contact=?, address=? WHERE id=?");
        $stmt->bind_param("ssssi", $fullname, $email, $contact, $address, $id);
    }
    if ($stmt->execute()) {
        $msg = "Saved.";
    } else $msg = "Error: " . $stmt->error;
    $stmt->close();
}

// fetch current
$stmt = $conn->prepare("SELECT username, fullname, email, contact, address, profile_pic FROM passenger WHERE id=?");
$stmt->bind_param("i",$id); $stmt->execute(); $data = $stmt->get_result()->fetch_assoc(); $stmt->close();
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Edit Passenger</title>
<style>
body{font-family:Arial,Helvetica,sans-serif;background:#f6f8fb;padding:18px}
.form{max-width:640px;background:#fff;padding:18px;border-radius:8px;margin:18px auto}
.input{display:block;margin:8px 0;padding:10px;width:100%;border:1px solid #ddd;border-radius:6px}
.btn{padding:10px 14px;border:0;background:#2a4365;color:#fff;border-radius:6px;cursor:pointer}
.small{color:#666}
.avatar{width:84px;height:84px;border-radius:8px;object-fit:cover;border:1px solid #eee}
</style>
</head>
<body>
<div class="form">
  <h3>Edit Passenger: <?= htmlspecialchars($data['username']) ?></h3>
  <?php if ($msg): ?><div style="color:green"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <label>Full name</label>
    <input name="fullname" class="input" value="<?= htmlspecialchars($data['fullname']) ?>">
    <label>Email</label>
    <input name="email" class="input" value="<?= htmlspecialchars($data['email']) ?>">
    <label>Contact</label>
    <input name="contact" class="input" value="<?= htmlspecialchars($data['contact']) ?>">
    <label>Address</label>
    <input name="address" class="input" value="<?= htmlspecialchars($data['address']) ?>">
    <label>Profile picture</label>
    <?php if (!empty($data['profile_pic'])): ?>
      <div><img src="uploads/passengers/<?= htmlspecialchars($data['profile_pic']) ?>" class="avatar" alt="pic"></div>
    <?php endif; ?>
    <input type="file" name="profile_pic" class="input">
    <div style="margin-top:10px"><button class="btn" type="submit">Save</button></div>
  </form>
</div>
</body>
</html>
