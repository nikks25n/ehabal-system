<?php
// driver_profile.php
session_start();
require 'dbconnect.php';

if (!isset($_SESSION['driver_id'])) {
    header("Location: driver_login.php");
    exit;
}

$driver_id = $_SESSION['driver_id'];
$msg = '';

// fetch current driver info
$stmt = $conn->prepare("SELECT username, full_name, contact, vehicle, gcash_qr, gcash_link FROM drivers WHERE driver_id = ?");
$stmt->bind_param("i", $driver_id);
$stmt->execute();
$driver = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // handle uploaded QR image (optional) and/or gcash_link
    $gcash_link = trim($_POST['gcash_link'] ?? '');
    $uploaded = false;
    $uploaded_filename = $driver['gcash_qr'];

    if (!empty($_FILES['gcash_qr']['name'])) {
        $u = $_FILES['gcash_qr'];
        if ($u['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($u['name'], PATHINFO_EXTENSION);
            $allowed = ['png','jpg','jpeg','webp'];
            if (!in_array(strtolower($ext), $allowed)) {
                $msg = "Only PNG/JPG/WEBP allowed for QR.";
            } else {
                $targetDir = __DIR__ . '/uploads/drivers/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
                $safeName = 'driver_' . $driver_id . '_gcash.' . $ext;
                $target = $targetDir . $safeName;
                if (move_uploaded_file($u['tmp_name'], $target)) {
                    $uploaded = true;
                    $uploaded_filename = 'uploads/drivers/' . $safeName;
                } else {
                    $msg = "Unable to save uploaded QR.";
                }
            }
        } else {
            $msg = "Upload error code: {$u['error']}";
        }
    }

    if ($msg === '') {
        // update DB
        $stmt = $conn->prepare("UPDATE drivers SET gcash_qr = ?, gcash_link = ? WHERE driver_id = ?");
        $stmt->bind_param("ssi", $uploaded_filename, $gcash_link, $driver_id);
        if ($stmt->execute()) {
            $msg = "Profile updated.";
            // refresh driver data
            $driver['gcash_qr'] = $uploaded_filename;
            $driver['gcash_link'] = $gcash_link;
        } else {
            $msg = "DB error: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Driver Profile — GCash</title>
  <link rel="stylesheet" href="driver_profile.css"> <!-- keep your styles -->
  <style>
    /* small styles to fit into your design */
    .gcash-block { margin-top:12px; padding:12px; border:1px solid #e6eefc; background:#fbfdff; border-radius:8px; }
    .gcash-preview { max-width:200px; display:block; margin-top:8px; border:1px solid #e3e8f5; border-radius:6px; }
    .info { color: #1e293b; font-weight:600; }
    .msg { margin-top:8px; color: #0f5132; background:#d1e7dd; padding:8px; border-radius:6px; }
  </style>
</head>
<body>
  <?php include 'driver_header.php'; /* keep your header */ ?>

  <main>
    <section class="profile-area">
      <h2>Profile</h2>
      <p class="info"><?= htmlspecialchars($driver['username'] . ' — ' . ($driver['full_name'] ?: '')) ?></p>

      <form method="post" enctype="multipart/form-data" style="max-width:720px;">
        <div class="gcash-block">
          <label><strong>GCash QR (image)</strong></label><br>
          <input type="file" name="gcash_qr" accept="image/*">
          <?php if (!empty($driver['gcash_qr'])): ?>
            <img src="<?= htmlspecialchars($driver['gcash_qr']) ?>" alt="GCash QR" class="gcash-preview">
          <?php else: ?>
            <div class="small">No QR uploaded yet.</div>
          <?php endif; ?>

          <label style="display:block; margin-top:10px;"><strong>Or paste GCash deep link</strong></label>
          <input type="text" name="gcash_link" placeholder="gcash://pay?pa=..." value="<?= htmlspecialchars($driver['gcash_link']) ?>" style="width:100%; padding:8px; margin-top:6px;">
          <div style="margin-top:10px;">
            <button type="submit" class="btn-save">Save GCash Info</button>
          </div>
          <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        </div>
      </form>
    </section>
  </main>

  <?php include 'footer.php'; ?>
</body>
</html>
