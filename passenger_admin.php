<?php
// passenger_admin.php
session_start();
require 'dbconnect.php';

// optional admin check
// if (!isset($_SESSION['admin_id'])) { header('Location: login.php'); exit; }

$passengers = [];
$stmt = $conn->prepare("SELECT id, username, fullname, contact, email, address, profile_pic FROM passenger ORDER BY fullname ASC");
$stmt->execute(); $res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $passengers[] = $row;
$stmt->close();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Passengers - Admin</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
<style>
body{font-family:Inter,Arial,sans-serif;background:#f5f7fb;margin:0;color:#111}
.wrap{max-width:1140px;margin:28px auto;padding:0 18px}
header h1{margin:0 0 12px;font-size:26px}
.small{color:#6b7280}
.searchbar{display:flex;gap:12px;align-items:center;margin-bottom:16px}
.searchbar input{flex:1;padding:12px;border-radius:8px;border:1px solid #e4e7eb}
.btn-add{background:#2a4365;color:#fff;padding:10px 14px;border-radius:8px;border:0;cursor:pointer}
.list{background:#fff;border-radius:8px;padding:6px}
.row{display:flex;align-items:center;gap:12px;padding:12px 8px;border-bottom:1px solid #f0f0f0}
.avatar{width:48px;height:48px;border-radius:50%;background:#e6eefc;flex:0 0 48px;display:flex;align-items:center;justify-content:center;color:#2a4365;font-weight:700}
.meta{flex:1}
.meta .name{font-weight:700}
.meta .sub{color:#6b7280;font-size:13px}
.col{min-width:110px;text-align:right}
@media (max-width:880px){ .col{display:none} }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <h1>Passenger Management</h1>
    <p class="small">Search and view passengers</p>
  </header>

  <div class="searchbar">
    <input id="searchInput" placeholder="Search passengers by name or email..." />
    <button class="btn-add" onclick="window.location='add_passenger.php'">+ Add Passenger</button>
  </div>

  <div class="list" id="passengerList">
    <?php if (count($passengers) === 0): ?>
      <div style="padding:18px" class="small">No passengers yet.</div>
    <?php else: foreach ($passengers as $p):
        $totalRides = 0; $lastRide = '';
        $q = $conn->prepare("SELECT COUNT(*) as cnt, MAX(request_time) as last_time FROM ride_requests WHERE passenger_id = ?");
        $q->bind_param("i",$p['id']); $q->execute(); $rr = $q->get_result()->fetch_assoc(); $totalRides = $rr['cnt'] ?? 0; $lastRide = $rr['last_time'] ?? ''; $q->close();
    ?>
      <div class="row" data-name="<?= htmlspecialchars(strtolower($p['fullname'] . ' ' . $p['username'] . ' ' . ($p['email'] ?? ''))) ?>">
        <div class="avatar"><?= htmlspecialchars(substr($p['fullname'] ?: $p['username'],0,1)) ?></div>
        <div class="meta">
          <div class="name"><?= htmlspecialchars($p['fullname'] ?: $p['username']) ?></div>
          <div class="sub">ID: passenger-<?= htmlspecialchars($p['id']) ?> • <?= htmlspecialchars($p['email'] ?? '-') ?></div>
        </div>
        <div class="col"><?= $totalRides ?></div>
        <div class="col small"><?= $lastRide ? date('Y-m-d', strtotime($lastRide)) : '-' ?></div>
        <div class="col" style="text-align:center;"><button onclick="window.location='edit_passenger.php?id=<?= $p['id'] ?>'">•••</button></div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<script>
const input = document.getElementById('searchInput');
input.addEventListener('input', function() {
  const q = this.value.trim().toLowerCase();
  document.querySelectorAll('#passengerList .row').forEach(row=>{
    const name = row.getAttribute('data-name') || '';
    row.style.display = q === '' || name.indexOf(q) !== -1 ? '' : 'none';
  });
});
</script>
</body>
</html>
