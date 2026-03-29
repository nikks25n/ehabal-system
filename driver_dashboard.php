<?php
session_start();
require_once 'dbconnect.php'; // must set $conn (mysqli)

// --- FIX: allow JSON POST bodies ---
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && empty($_POST)
    && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
) {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $_POST = $json;
    }
}

error_log("SESSION driver_id: " . (isset($_SESSION['driver_id']) ? $_SESSION['driver_id'] : 'MISSING'));

$driverId = isset($_SESSION['driver_id']) ? (int)$_SESSION['driver_id'] : 0;
$driverProfile = ['full_name'=>'','contact'=>'','address'=>'','gcash_qr'=>''];

if ($conn && $driverId) {
    $stmt = $conn->prepare("SELECT full_name, contact, address, gcash_qr FROM drivers WHERE driver_id = ? LIMIT 1");
    $stmt->bind_param("i", $driverId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && ($row = $res->fetch_assoc())) {
        $driverProfile['full_name'] = $row['full_name'] ?? '';
        $driverProfile['contact']   = $row['contact'] ?? '';
        $driverProfile['address']   = $row['address'] ?? '';
        $driverProfile['gcash_qr']  = $row['gcash_qr'] ?? '';
    }
    $stmt->close();
}



/* --- Ride actions --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] !== 'update_profile') {
  header('Content-Type: application/json; charset=utf-8');
  if (!$conn || !$driverId) {
      echo json_encode(['success' => false, 'message' => 'Not authenticated or DB unavailable.']);
      exit;
  }
  $action = strtolower(trim($_POST['action'] ?? ''));
  $rideId = 0;
  foreach (['ride_request_id','ride_id','id'] as $k) {
      if (isset($_POST[$k]) && is_numeric($_POST[$k])) { $rideId = (int)$_POST[$k]; break; }
  }
  if ($rideId <= 0) {
      echo json_encode(['success' => false, 'message' => 'Missing ride id.']);
      exit;
  }
  // --- DRIVER START RIDE ---
  if ($action === 'driver_start_ride') {
    $stmt = $conn->prepare("
        UPDATE ride_requests
        SET status = 'in_progress',
            start_time = NOW()
        WHERE id = ?
          AND driver_id = ?
          AND status = 'accepted'
        LIMIT 1
    ");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database prepare failed.']);
        exit;
    }
    $stmt->bind_param("ii", $rideId, $driverId);
    $stmt->execute();
    if ($stmt->affected_rows === 0) {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Ride not found, already started, or invalid state.']);
        exit;
    }
    $stmt->close();
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'driver_complete_ride') {
  $stmt = $conn->prepare("
      UPDATE ride_requests
      SET status = 'completed',
          completed_time = NOW()
      WHERE id = ?
        AND driver_id = ?
        AND status = 'in_progress'
      LIMIT 1
  ");
  if (!$stmt) {
      echo json_encode(['success' => false, 'message' => 'Database prepare failed.']);
      exit;
  }
  $stmt->bind_param("ii", $rideId, $driverId);
  $stmt->execute();
  if ($stmt->affected_rows === 0) {
      $stmt->close();
      echo json_encode([
          'success' => false,
          'message' => 'Ride not in progress or already completed.'
      ]);
      exit;
  }
  $stmt->close();
  echo json_encode(['success' => true]);
  exit;
}

    // … keep your driver_confirm_payment, driver_start_ride, driver_complete_ride blocks here unchanged …
}

/* --- DEBUG Profile update handler (temporary) --- */
/* --- Profile update handler (final safe) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_profile')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn || !$driverId) { echo json_encode(['success'=>false,'message'=>'Not authenticated']); exit; }

    $allowed = ['full_name'=>100,'contact'=>50,'address'=>255];
    $updates = []; $params = []; $types = '';

    foreach ($allowed as $field => $maxLen) {
        if (array_key_exists($field, $_POST)) {
            $val = trim((string)$_POST[$field]);
            if ($val === '') continue; // skip empty to avoid accidental deletion
            $val = mb_substr($val, 0, $maxLen);
            $updates[] = "$field = ?";
            $params[] = $val;
            $types .= 's';
        }
    }

    $handleQr = (isset($_FILES['gcash_qr']) && $_FILES['gcash_qr']['error'] === UPLOAD_ERR_OK);

    if (count($updates) === 0 && !$handleQr) {
        echo json_encode(['success'=>false,'message'=>'No changes submitted.']); exit;
    }

    if (count($updates) > 0) {
        $sql = "UPDATE drivers SET " . implode(', ', $updates) . " WHERE driver_id = ? LIMIT 1";
        $params[] = $driverId;
        $types .= 'i';

        $stmt = $conn->prepare($sql);
        if (!$stmt) { echo json_encode(['success'=>false,'message'=>'DB prepare failed']); exit; }

        $bindParams = [];
        $bindParams[] = $types;
        for ($i=0;$i<count($params);$i++) $bindParams[] = & $params[$i];

        if (!call_user_func_array([$stmt,'bind_param'],$bindParams)) {
            $stmt->close();
            echo json_encode(['success'=>false,'message'=>'Bind failed']); exit;
        }

        if (!$stmt->execute()) {
            $stmt->close();
            echo json_encode(['success'=>false,'message'=>'Execute failed']); exit;
        }
        $stmt->close();
    }

    if ($handleQr) {
        $uploadDir = __DIR__ . '/uploads/gcash_qr/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        $ext = strtolower(pathinfo($_FILES['gcash_qr']['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg','jpeg','png','webp'];
        if (in_array($ext,$allowedExt,true)) {
            $newName = 'driver_' . $driverId . '_gcash.' . $ext;
            if (move_uploaded_file($_FILES['gcash_qr']['tmp_name'], $uploadDir . $newName)) {
                $up = $conn->prepare("UPDATE drivers SET gcash_qr = ? WHERE driver_id = ?");
                if ($up) { $up->bind_param('si',$newName,$driverId); $up->execute(); $up->close(); }
            }
        }
    }

    echo json_encode(['success'=>true,'message'=>'Profile updated.']);
    exit;
  }
  $DRIVER_RIDE_HISTORY = [];
  $DRIVER_HISTORY_PAGE = max(1,(int)$_GET['history_page'] ?? 1);
  $DRIVER_HISTORY_LIMIT = 10;
  $DRIVER_HISTORY_OFFSET = ($DRIVER_HISTORY_PAGE-1)*$DRIVER_HISTORY_LIMIT;
  $DRIVER_HISTORY_TOTAL = 0;
  $DRIVER_HISTORY_PAGES = 1;
  if ($conn && $driverId) {
      // Count rides
      $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM ride_requests WHERE driver_id = ? AND status IN ('completed','cancelled')");
      $stmt->bind_param('i', $driverId);
      $stmt->execute();
      $DRIVER_HISTORY_TOTAL = (int)($stmt->get_result()->fetch_assoc()['total']??0);
      $stmt->close();
      $DRIVER_HISTORY_PAGES = max(1,ceil($DRIVER_HISTORY_TOTAL/$DRIVER_HISTORY_LIMIT));
      // Fetch paged data with passenger name - matching passenger dashboard format
      $sql = "SELECT rr.id, rr.passenger_id, rr.driver_id, p.fullname AS passenger_name, rr.pickup_location, rr.destination, rr.fare,
                     rr.status, rr.payment_status, rr.payment_method, rr.request_time, rr.accepted_time,
                     rr.completed_time, rr.cancelled_time, rr.start_time, rr.gcash_receipt
              FROM ride_requests rr
              LEFT JOIN passenger p ON rr.passenger_id = p.id
              WHERE rr.driver_id = ?
                AND rr.status IN ('completed','cancelled')
              ORDER BY
                  CASE WHEN rr.completed_time IS NOT NULL THEN rr.completed_time ELSE rr.cancelled_time END DESC,
                  rr.id ASC
              LIMIT ? OFFSET ?";
      $stmt = $conn->prepare($sql);
      $stmt->bind_param('iii', $driverId, $DRIVER_HISTORY_LIMIT, $DRIVER_HISTORY_OFFSET);
      $stmt->execute();
      $result = $stmt->get_result();
      while ($row = $result->fetch_assoc()) {
          $DRIVER_RIDE_HISTORY[] = [
              'id'             => (int)$row['id'],
              'passenger_id'   => (int)$row['passenger_id'],
              'driver_id'      => (int)$row['driver_id'],
              'passenger_name' => $row['passenger_name'] ?? 'Unknown',
              'pickup_location'=> $row['pickup_location'] ?? '',
              'destination'    => $row['destination'] ?? '',
              'fare'           => number_format((float)$row['fare'], 2),
              'status'         => $row['status'] ?? '',
              'payment_status' => $row['payment_status'] ?? '',
              'payment_method' => $row['payment_method'] ?? '',
              'request_time'   => $row['request_time'] ?? '',
              'accepted_time'  => $row['accepted_time'] ?? '',
              'completed_time' => $row['completed_time'] ?? '',
              'cancelled_time' => $row['cancelled_time'] ?? '',
              'start_time'     => $row['start_time'] ?? '',
              'gcash_receipt'  => $row['gcash_receipt'] ?? ''
          ];
      }
      $stmt->close();
  }

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Driver Dashboard | E-Habal-Habal</title>
  <link rel="stylesheet" href="passenger_dashboard.css" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <!-- Match passenger dashboard: include LRM CSS and hide its container -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.css" />
  <style>
    /* =========================
       BASE STYLES
    ========================= */
    body { margin: 0; font-family: Arial, sans-serif; background: #f4f6fa; color: #333; }
    header { background: #0d6efd; color: #fff; padding: 8px 0; position: sticky; top: 0; z-index: 40000 !important; }
    .header-content { display: flex; align-items: center; justify-content: space-between; padding: 0 16px; position: relative; overflow: visible !important; }
    .header-logo { height: 30px; }
    nav { display: flex; gap: 12px; position: relative; overflow: visible !important; }
    nav a { color: #fff; text-decoration: none; font-size: 14px; }
    nav a:hover { text-decoration: underline; }
    #profileToggle { cursor: pointer !important; display: flex !important; z-index: 40001 !important; pointer-events: auto !important; padding: 5px; }

    /* =========================
       MAIN CONTENT
    ========================= */
    .driver-main { padding: 12px; }
    .driver-top-row { display: flex; flex-direction: column; gap: 8px; margin-bottom: 12px; }

    /* =========================
       MODALS
    ========================= */
    .module {
      display: none;
      margin-top: 20px;
      justify-content: center;
      flex-direction: column;
      position: relative;
      z-index: 5;
    }

    .module .modal {
      width: 100%;
      max-width: 320px;   /* mobile friendly */
      padding: 16px;
      background: #fff;
      border-radius: 10px;
      box-shadow: 0 6px 24px rgba(0,0,0,0.12);
      transition: all 0.2s;
    }

    @media (max-width: 480px) {
      .module .modal {
        max-width: 90vw;
        padding: 14px;
      }
    }

    /* =========================
       DRIVER STATS CARDS
    ========================= */
    .driver-stats-card { background: #fff; border-radius: 8px; padding: 10px 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.06); margin-bottom: 10px; }
    .driver-stats-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    @media (max-width: 300px) { .driver-stats-grid { grid-template-columns: 1fr; } }
    .driver-stat-label { font-size: 11px; color: #6c757d; }
    .driver-stat-value { font-size: 18px; font-weight: 700; }

    /* =========================
       PROFILE SECTION
    ========================= */
    .profile-section { background: #fff; border-radius: 8px; padding: 10px 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.06); margin-top: 12px; }
    .profile-section h2 { margin: 0 0 8px 0; font-size: 16px; }
    .info { font-size: 14px; margin: 4px 0; }
    .edit-icon { cursor: pointer; color: #0d6efd; }
    .edit-icon:hover { text-decoration: underline; }

    /* =========================
       SERVICE AREA MAP (match passenger) 
    ========================= */
    .service-area-map {
      max-width: 300px;
      margin: 12px auto 0;
    }

    #map {
      width: 100%;
      height: 380px;
      border-radius: 12px;
      background: #eef2f7;
      position: relative;
      z-index: 1 !important;
    }

    /* Hide LRM's default container like passenger */
    .leaflet-routing-container { display: none !important; }

    /* =========================
       DRIVER ACTION BUTTONS
    ========================= */
    .driver-action-buttons { display: flex; gap: 10px; margin: 12px 0; justify-content: center; flex-wrap: wrap; }
    .driver-action-buttons button {
      padding: 10px 18px;
      border: none;
      border-radius: 5px;
      background: #0d6efd;
      color: #fff;
      font-size: 15px;
      cursor: pointer;
      box-shadow: 0 1px 3px rgba(0,0,0,0.07);
      transition: background 0.2s;
      position: relative;
      z-index: 10;
    }
    .driver-action-buttons button:hover { background: #0b5ed7; }

    .main-action-btn {
      font-size: 17px;
      font-weight: 600;
      letter-spacing: 0.5px;
      padding: 10px 20px;
      border: none;
      border-radius: 4px;
      background: #0d6efd;
      color: #fff;
      cursor: pointer;
      box-shadow: 0 1px 3px rgba(0,0,0,0.07);
      transition: background 0.2s;
      position: relative;
      z-index: 10;
    }
    .main-action-btn:hover { background: #0b5ed7; }

    .dashboard-buttons {
      display: flex;
      justify-content: center;
      gap: 18px;
      margin-bottom: 24px;
      flex-wrap: wrap;
    }

    /* =========================

    /* =========================
       PROFILE SIDEBAR
    ========================= */
    .profile-sidebar {
      position: fixed !important;
      top: 56px !important;
      right: 0 !important;
      left: auto !important;
      z-index: 20000;
      display: none;
      width: 280px;           /* smaller width */
      max-width: 90vw;
      background: #fff;
      color: #333;
      box-shadow: 0 4px 24px rgba(0,0,0,0.18);
      border-radius: 10px 0 0 10px;
      padding: 12px 14px 12px 14px;
      height: auto;
      border: 2px solid #0d6efd;
    }

    .profile-sidebar .profile-section { margin-bottom: 12px; }
    .profile-sidebar h2 { font-size: 16px; margin: 0 0 10px 0; color: #0d6efd; }
    .profile-sidebar .info { font-size: 13px; margin: 4px 0; }
    .profile-sidebar a { display: block; color: #0d6efd; text-decoration: none; margin: 4px 0; transition: color 0.2s; }
    .profile-sidebar a:hover { color: #0056b3; }

    /* =========================
       MISC MESSAGES & CARDS
    ========================= */
    .loader, .empty-message, .error-message { text-align: center; padding: 16px 0; font-size: 16px; }
    .loader { color: #0d6efd; }
    .empty-message { color: #888; }
    .error-message { color: #d32f2f; }

    .ride-card {
      border: 1px solid #e3e6ee;
      border-radius: 8px;
      margin-bottom: 16px;
      box-shadow: 0 2px 8px rgba(13,110,253,0.04);
      background: #fff;
      transition: box-shadow 0.2s;
    }

    .ride-card:hover { box-shadow: 0 4px 16px rgba(13,110,253,0.10); }

    .ride-card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-bottom: 6px;
      border-bottom: 1px solid #e3e6ee;
      margin-bottom: 8px;
    }

    .ride-card-title { font-size: 16px; font-weight: 600; color: #0d6efd; }
    .ride-card-status { font-size: 13px; font-weight: 500; padding: 2px 10px; border-radius: 12px; background: #e3e6ee; color: #333; text-transform: capitalize; }
    .status-accepted { background: #e0f7fa; color: #00796b; }
    .status-completed { background: #e8f5e9; color: #388e3c; }
    .status-cancelled { background: #ffebee; color: #c62828; }

    .ride-card-body { padding: 8px 0 0 0; font-size: 15px; }
    .fare { color: #0d6efd; font-weight: 600; }

    /* =========================
       MOBILE ADJUSTMENTS
    ========================= */
    @media (max-width: 480px) {
      .dashboard-buttons { gap: 6px; }
      .dashboard-buttons button,
      .driver-action-buttons button { padding: 8px 10px; font-size: 13px; border-radius: 6px; }
    }
/* =========================
   CENTER MODULES & REDUCE MAP SIZE
========================= */

/* Center Ride Request & Current/History modules in their container */
#rideRequestModule,
#currentRideModule,
#rideHistoryModule {
  display: flex;                /* ensure flex alignment */
  justify-content: center;      /* horizontal centering */
  margin: 20px auto;            /* margin above and below */
  max-width: 360px;             /* fit on phone */
  width: 90%;                   /* responsive width */
  padding: 16px;
  background: #fff;
  border-radius: 12px;
  box-shadow: 0 6px 24px rgba(0,0,0,0.18);
  flex-direction: column;
}

/* Small phones */
@media (max-width: 480px) {
  #rideRequestModule,
  #currentRideModule,
  #rideHistoryModule {
    max-width: 90vw;
    padding: 14px;
    margin: 15px auto;
  }
}

/* FINAL Ride History Table Fix */
#rideHistoryModule {
  display: flex;
  justify-content: center;
  margin: 20px auto;
  width: 100%;
  max-width: 320px;
}

#rideHistoryModule .modal {
  background: #f8fafc;
  border: 1px solid #e3e6ee;
  border-radius: 12px;
  padding: 16px;
  width: 100%;
  max-width: 320px;
  margin: 0 auto;
  box-sizing: border-box;
}

/* Ride History Table Container */
.ride-history-table {
      width: 100%;
      font-size: 13px;
      border-collapse: collapse;
      table-layout: fixed;
      overflow-x: auto;
    }


.ride-history-table th,
.ride-history-table td {
      padding: 6px 8px;
      border-bottom: 1px solid #e3e6ee;
      text-align: left;
      word-wrap: break-word;
      white-space: normal;
    }
.ride-history-table th {
      background: #e3e6ee;
      color: #0d6efd;
    }

#ride-history-pagination-driver {
      display: flex !important;
      justify-content: center;
      align-items: center;
      gap: 10px;
      margin: 12px auto 0 auto;
      width: 100%;
      max-width: 300px;
    }

.paging-btn {
      padding: 6px 12px;
      font-size: 12px;
      border-radius: 4px;
      background: transparent;
      border: 1px solid #0d6efd;
      color: #0d6efd;
      transition: background 0.2s, color 0.2s;
    }

.paging-btn:disabled {
      border-color: #ccc;
      color: #ccc;
      cursor: not-allowed;
    }
.paging-btn:hover:not(:disabled) {
      background: #0d6efd;
      color: #fff;
    }
    =======================
   CENTER CURRENT RIDE & RIDE HISTORY MODULES
========================= */

/* Current Ride module */
#currentRideModule, /* check your div id */
#currentRideCard {   /* if your card has a separate id */
  display: flex;
  justify-content: center;  /* horizontal center */
  margin: 20px auto;        /* spacing above/below */
  width: 90%;               /* responsive width */
  max-width: 360px;         /* smaller on mobile */
}



/* Small phones */
@media (max-width: 480px) {
  #currentRideModule,
  #rideHistoryModule,
  .ride-history-table {
    width: 95%;
    max-width: 95vw;
    margin: 15px auto;
  }
}


  </style>
<script>
  setTimeout(() => {
      if (window.map && typeof window.map.invalidateSize === "function") {
          window.map.invalidateSize();
      }
  }, 300);

</script>

</head>
<body>
<header>
  <div class="header-content">
    <img src="motor_logo.png" alt="E-Habal-Habal" class="header-logo">
    <nav>
      <a href="javascript:void(0)" id="profileToggle" style="display:flex;align-items:center;padding:0 8px;">

        <!-- Hamburger icon SVG -->
        <svg id="hamburgerIcon" width="28" height="28" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:block;cursor:pointer;">
          <rect y="6" width="28" height="3.5" rx="1.75" fill="#fff"/>
          <rect y="12" width="28" height="3.5" rx="1.75" fill="#fff"/>
          <rect y="18" width="28" height="3.5" rx="1.75" fill="#fff"/>
        </svg>
      </a>
    </nav>
  </div>
</header>
<aside id="profileDropdown" style="position: fixed; display: none; right: 12px; top: 60px; background: #fff; border: 1px solid #e3e6ee; border-radius: 10px; box-shadow: 0 10px 28px rgba(0,0,0,0.18); z-index: 4600; min-width: 300px; padding:16px;">
  <h3 style="margin:0 0 10px 0; color:#0d6efd;">Driver Profile</h3>

  <!-- Inside profileDropdown aside -->

 <!-- Full Name -->
 <div class="info-group">
   <label>Full Name</label>
   <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
     <div id="val-full_name" style="font-weight:600;">
       <?php echo !empty($driverProfile['full_name']) ? htmlspecialchars($driverProfile['full_name'], ENT_QUOTES) : '<span style="color:#aaa;">Not set</span>'; ?>
     </div>
     <button onclick="beginEdit('full_name')" style="background:none;border:none;color:#0d6efd;cursor:pointer;">✎</button>
   </div>
 </div>

 <!-- Contact -->
 <div class="info-group">
   <label>Contact</label>
   <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
     <div id="val-contact" style="font-weight:600;">
       <?php echo !empty($driverProfile['contact']) ? htmlspecialchars($driverProfile['contact'], ENT_QUOTES) : '<span style="color:#aaa;">Not set</span>'; ?>
     </div>
     <button onclick="beginEdit('contact')" style="background:none;border:none;color:#0d6efd;cursor:pointer;">✎</button>
   </div>
 </div>

 <!-- Address -->
 <div class="info-group">
   <label>Address</label>
   <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
     <div id="val-address" style="font-weight:600;">
       <?php echo !empty($driverProfile['address']) ? htmlspecialchars($driverProfile['address'], ENT_QUOTES) : '<span style="color:#aaa;">Not set</span>'; ?>
     </div>
     <button onclick="beginEdit('address')" style="background:none;border:none;color:#0d6efd;cursor:pointer;">✎</button>
   </div>
 </div>



  <div class="info-group" style="margin-top:10px;">
    <label style="color:#666; font-size:11px;">GCASH QR CODE</label>
    <input type="file" id="gcash_file_input" accept="image/*" style="font-size:12px; display:block; margin-top:5px;">
    <div id="qr_preview" style="text-align:center; margin-top:10px;">
      <?php if (!empty($driverProfile['gcash_qr'])): ?>
        <img src="uploads/gcash_qr/<?php echo htmlspecialchars($driverProfile['gcash_qr'], ENT_QUOTES); ?>?t=<?php echo time(); ?>" style="max-width:120px; border:1px solid #ddd; border-radius:8px;">
      <?php else: ?>
        <p style="font-size:11px; color:#aaa;">No QR uploaded</p>
      <?php endif; ?>
    </div>


  </div>

  <div id="profileActions" style="display:none; justify-content:flex-end; gap:8px; margin-top:15px; border-top:1px solid #eee; padding-top:10px;">
    <button id="saveProfileBtn" onclick="saveDriverProfile()" style="background:#0d6efd; color:#fff; border:none; padding:7px 14px; border-radius:5px; cursor:pointer; font-weight:600; font-size:13px;">Save changes</button>
    <button onclick="location.reload()" style="background:#f4f6fa; color:#333; border:1px solid #ccc; padding:7px 14px; border-radius:5px; cursor:pointer; font-size:13px;">Cancel</button>
  </div>
 <div class="link-list">
      <a href="help_driver.html">Help</a>
      <a href="contact_driver.html">Contact</a>
      <a href="about_driver.html">About</a>

    </div>
  <div style="border-top:1px solid #eee; margin-top:15px; padding-top:10px;">
    <a href="logout.php" style="color:#d32f2f; text-decoration:none; font-size:13px; font-weight:600;">LOGOUT</a>
  </div>
</aside>

<div class="driver-main">
  <div class="driver-top-row"></div>
  <div class="dashboard-buttons">
    <button id="rideRequestBtn" class="main-action-btn">Ride Request</button>
    <button id="currentRideBtn" class="main-action-btn">Current Ride</button>
    <button id="rideHistoryBtn" class="main-action-btn">Ride History</button>
  </div>
  <div id="rideRequestModule" class="module" style="display:none;">
    <div class="modal">
      <h2>Ride Request</h2>
      <button id="refreshRideRequestBtn" class="refresh-btn" type="button">Refresh</button>
      <div id="ride-request-list"></div>
      <button id="acceptSelectedBtn" class="main-action-btn" style="margin-top:12px;">Accept Selected</button>
    </div>
  </div>

  <div id="currentRideModule" class="module" style="display:none;">
    <div class="modal">
      <h2>Current Ride</h2>
      <div id="current-ride-info"></div>
      <button id="refreshCurrentRideBtn">Refresh</button>
    </div>
  </div>

  <div id="rideHistoryModule" class="module" style="display:none;">
    <div class="modal">
      <h3>Ride History</h3>
      <div class="modal-buttons" style="margin-bottom:8px;">
        <button id="refreshRideHistoryBtn" type="button">Refresh History</button>
      </div>
      <div id="ride-history-list" class="ride-history-table">
        <?php if (!empty($DRIVER_RIDE_HISTORY)): ?>
          <table class="ride-history-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Pickup</th>
                <th>Destination</th>
                <th>Fare</th>
                <th>Status</th>
                <th>Date</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($DRIVER_RIDE_HISTORY as $ride): ?>
                <tr>
                  <td><?= htmlspecialchars($ride['id'] ?? '') ?></td>
                  <td><?= htmlspecialchars($ride['pickup_location']) ?></td>
                  <td><?= htmlspecialchars($ride['destination']) ?></td>
                  <td>₱<?= $ride['fare'] ?></td>
                  <td><?= htmlspecialchars($ride['status']) ?></td>
                  <td>
                    <?php 
                      $dateStr = '';
                      if (!empty($ride['completed_time'])) {
                        $dateStr = date('Y-m-d H:i', strtotime($ride['completed_time']));
                      } elseif (!empty($ride['cancelled_time'])) {
                        $dateStr = date('Y-m-d H:i', strtotime($ride['cancelled_time']));
                      } elseif (!empty($ride['request_time'])) {
                        $dateStr = date('Y-m-d H:i', strtotime($ride['request_time']));
                      }
                      echo $dateStr;
                    ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <div class="empty-message">No completed rides yet.</div>
        <?php endif; ?>
      </div>
      <div id="ride-history-pagination-driver">
        <?php if ($DRIVER_HISTORY_PAGES > 1): ?>
          <button class="paging-btn" id="history-prev-driver" <?= $DRIVER_HISTORY_PAGE <= 1 ? 'disabled' : '' ?>>Prev</button>
          <span id="history-page-info-driver">Page <?= $DRIVER_HISTORY_PAGE ?> of <?= $DRIVER_HISTORY_PAGES ?></span>
          <button class="paging-btn" id="history-next-driver" <?= $DRIVER_HISTORY_PAGE >= $DRIVER_HISTORY_PAGES ? 'disabled' : '' ?>>Next</button>
        <?php endif; ?>
      </div>
    </div>
  </div>


    <div class="service-area-map">
    <div id="map" class="modal"></div>
    <div class="hint">Core zones: Pili, Linaban, Guintas</div>
    <div class="hint">Driver activity (live when the ride is in progress)</div>
  </div>
</div>
<footer style="background:#f4f6fa;border-top:1px solid #e3e6ee;margin-top:32px;padding:18px 0 10px 0;text-align:center;font-size:15px;color:#888;">
  <div style="font-size:13px;color:#aaa;">© 2026 E-Habal-Habal. All rights reserved.</div>
</footer>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.min.js"></script>
<script>
// Globals
window.DRIVER_ID = <?php echo json_encode($driverId); ?>;

// Dialog helper
function showDialog(message, buttons) {
  document.querySelectorAll('.custom-dialog-overlay').forEach(e => e.remove());
  const overlay = document.createElement('div');
  overlay.className = 'custom-dialog-overlay';
  overlay.style = 'position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,0.25);z-index:9999;';
  const dialog = document.createElement('div');
  dialog.className = 'modal custom-dialog-box';
  dialog.style = 'max-width:360px;margin:120px auto;';
  dialog.innerHTML = `<div style='margin-bottom:16px;font-size:16px;text-align:center;'>${message}</div>`;
  const btnRow = document.createElement('div');
  btnRow.className = 'modal-buttons';
  btnRow.style.display = 'flex';
  btnRow.style.justifyContent = 'center';
  btnRow.style.alignItems = 'center';
  btnRow.style.gap = '10px';
  btnRow.style.flexWrap = 'wrap';
  btnRow.style.marginTop = '6px';
  (buttons || [{ text:'OK', onClick:function(){} }]).forEach(btn => {
    const b = document.createElement('button');
    b.textContent = btn.text;

    // Better-looking dialog buttons (safe defaults; doesn't affect other buttons)
    const variant = String(btn.variant || '').toLowerCase() ||
      (String(btn.text || '').toLowerCase().includes('accept') ? 'primary' :
       String(btn.text || '').toLowerCase().includes('confirm') ? 'primary' :
       String(btn.text || '').toLowerCase().includes('ok') ? 'primary' :
       String(btn.text || '').toLowerCase().includes('cancel') ? 'secondary' : '');

    b.style.padding = '9px 14px';
    b.style.borderRadius = '8px';
    b.style.fontWeight = '700';
    b.style.fontSize = '14px';
    b.style.border = '1px solid transparent';
    b.style.cursor = 'pointer';
    b.style.minWidth = '92px';
    b.style.boxShadow = '0 1px 3px rgba(0,0,0,0.08)';
    b.style.transition = 'transform 0.06s ease, filter 0.15s ease, background 0.15s ease';

    if (variant === 'secondary') {
      b.style.background = '#f4f6fa';
      b.style.color = '#333';
      b.style.borderColor = '#d0d7e2';
    } else if (variant === 'danger') {
      b.style.background = '#d32f2f';
      b.style.color = '#fff';
    } else {
      // primary
      b.style.background = '#0d6efd';
      b.style.color = '#fff';
    }

    b.onmouseenter = () => { b.style.filter = 'brightness(0.95)'; };
    b.onmouseleave = () => { b.style.filter = 'none'; b.style.transform = 'none'; };
    b.onmousedown = () => { b.style.transform = 'translateY(1px)'; };
    b.onmouseup = () => { b.style.transform = 'none'; };

    b.onclick = () => { try { document.body.removeChild(overlay); } catch{}; try { btn.onClick(); } catch{} };
    btnRow.appendChild(b);
  });
  dialog.appendChild(btnRow);
  overlay.appendChild(dialog);
  document.body.appendChild(overlay);
}

// -- PATCH for file input: show Save/Cancel as soon as a QR image is selected --
document.getElementById('gcash_file_input')?.addEventListener('change', function() {
  const fileInput = this;
  if (fileInput.files && fileInput.files.length > 0) {
    document.getElementById('profileActions').style.display = 'flex';
    // Optional: preview selected image
    const preview = document.getElementById('qr_preview');
    if (preview) {
      const reader = new FileReader();
      reader.onload = function(e) {
        preview.innerHTML = '<img src="'+e.target.result+'" style="max-width:120px;border:1px solid #ddd;border-radius:8px;">';
      };
      reader.readAsDataURL(fileInput.files[0]);
    }
  }
});

// Notify passenger (best-effort)
async function notifyPassenger(payload) {
  try {
    let res = await fetch('/habal/api/notify_passenger.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'include',
      body: JSON.stringify(payload)
    });
    if (!res.ok) {
      await fetch('/habal/api/pax_notify.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'include',
        body: JSON.stringify(payload)
      });
    }
  } catch {}
}

/* Payment gating (UI only; backend is handled via inline actions above) */
function getDriverConfirmedSet() {
  try { const raw = localStorage.getItem('driver_confirmed_rides'); const arr = raw ? JSON.parse(raw) : []; return new Set(arr.map(Number).filter(Number.isFinite)); } catch { return new Set(); }
}
function markDriverConfirmed(rideId) { try { const set = getDriverConfirmedSet(); set.add(Number(rideId)); localStorage.setItem('driver_confirmed_rides', JSON.stringify(Array.from(set))); } catch {} }
function clearDriverConfirmed(rideId) { try { const set = getDriverConfirmedSet(); set.delete(Number(rideId)); localStorage.setItem('driver_confirmed_rides', JSON.stringify(Array.from(set))); } catch {} }

function computeDriverConfirmGate(ride) {
  const rideId = Number(ride.ride_request_id || ride.id || 0);
  const method = String(ride.payment_method || '').toLowerCase();
  const pstatus = String(ride.payment_status || '').toLowerCase();

  const backendConfirmed =
    ['confirmed_by_driver','driver_confirmed','paid','payment_confirmed','confirmed','verified'].includes(pstatus);

  const localConfirmed = getDriverConfirmedSet().has(rideId);
  const driverConfirmed = backendConfirmed || localConfirmed;

  const showConfirm = (ride.status === 'accepted') && !!method && !driverConfirmed;
  const showStart   = (ride.status === 'accepted') && driverConfirmed;

  return { rideId, method, pstatus, driverConfirmed, showConfirm, showStart };
}

/* Ride Requests */
function renderRideRequests(requests) {
  const list = document.getElementById('ride-request-list');
  if (!list) return;
  if (!Array.isArray(requests) || requests.length === 0) { list.innerHTML = '<div>No new ride requests.</div>'; return; }
  const frag = document.createDocumentFragment();
  requests.forEach(r => {
    const row = document.createElement('div'); row.className = 'list-row';
    const cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'rr-checkbox'; cb.value = encodeURIComponent(JSON.stringify(r));
    const cbCol = document.createElement('div'); cbCol.className = 'checkbox-col'; cbCol.appendChild(cb);
    const col = document.createElement('div'); col.className = 'list-col';
    col.innerHTML = `<b>${r.passenger_name || 'Passenger'}</b> — ₱${r.fare || ''}<br>${r.pickup_location || ''} → ${r.destination || ''}`;
    row.appendChild(cbCol); row.appendChild(col); frag.appendChild(row);
  });
  list.innerHTML = ''; list.appendChild(frag);
}
async function loadRideRequests() {
  const list = document.getElementById('ride-request-list'); if (!list) return;
  list.innerHTML = '<div>Loading...</div>';
  try {
    let res = await fetch('/habal/api/get_ride_requests_driver.php?t=' + Date.now(), { credentials: 'include', cache:'no-store' });
    let data; const ct = res.headers.get('content-type') || '';
    if (ct.includes('application/json')) data = await res.json(); else { const t = await res.text(); try { data = JSON.parse(t); } catch { data = { success:false }; } }
    if (data && data.success && Array.isArray(data.requests)) { renderRideRequests(data.requests); } else { list.innerHTML = '<div style="color:#c62828;">Error loading ride requests.</div>'; }
  } catch { list.innerHTML = '<div style="color:#c62828;">Error loading ride requests.</div>'; }
}
document.getElementById('acceptSelectedBtn')?.addEventListener('click', async function() {
  try {
    const cbs = Array.from(document.querySelectorAll('.rr-checkbox:checked'));
    if (cbs.length === 0) return showDialog('Select at least one ride request to accept.');
    if (cbs.length > 3) return showDialog('You can accept up to 3 ride requests only.');
    const rides = cbs.map(cb => JSON.parse(decodeURIComponent(cb.value)));

    // Enforce: 1–3 rides only, and they must match BOTH pickup and destination (normalized)
    const norm = (v) => String(v || '').replace(/\s+/g, ' ').trim().toLowerCase();
    const p0 = norm(rides[0].pickup_location);
    const d0 = norm(rides[0].destination);
    if (!p0 || !d0) return showDialog('Pickup/Destination is missing on the selected ride.');
    if (!rides.every(r => norm(r.pickup_location) === p0 && norm(r.destination) === d0)) {
      return showDialog('All selected rides must have the SAME pickup and the SAME destination.');
    }

    showDialog(`Accept ${rides.length} selected request(s)?`, [
      { text:'Cancel', variant:'secondary', onClick:function(){} },
      { text:'Accept', variant:'primary', onClick: async function() {
        try {
          const rideIds = rides.map(r => (r.ride_request_id || r.id));
          const form = new URLSearchParams();
          rideIds.forEach(id => form.append('ride_requests[]', id));
          // driver_id can come from session; sending is just a fallback
          if (window.DRIVER_ID) form.append('driver_id', String(window.DRIVER_ID));

          const res = await fetch('/habal/api/driver_accept_ride.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            credentials: 'include',
            body: form.toString()
          });

          const text = await res.text();
          let payload = null;
          try { payload = JSON.parse(text); } catch { payload = null; }

          if (payload && payload.success) {
  // Immediately refresh ride requests
  if (payload && payload.success) {
  loadRideRequests();
  showModule('currentRideModule');
  setTimeout(() => { loadCurrentRide(); }, 400);
  setTimeout(() => { loadCurrentRide(); }, 900);
  setTimeout(() => { loadCurrentRide(); }, 1800);
  showDialog('Ride request(s) accepted.', [
    { text:'OK', onClick:function(){
      setTimeout(() => {
        showModule('currentRideModule');
        loadCurrentRide();
      }, 200);
    } }
  ]);
}
          } else {
            const msg = (payload && (payload.message || payload.error)) || text || 'Failed to accept ride(s).';
            showDialog(msg);
          }
        } catch (e) {
          console.error('Accept rides error:', e);
          showDialog('Network error while accepting ride(s).');
        }
      }}
    ]);
  } catch { showDialog('Unexpected error.'); }
});
document.getElementById('refreshRideRequestBtn')?.addEventListener('click', loadRideRequests);

/* Current Ride */
let updateTimer = null;
function stopLocationUpdates() { if (updateTimer) { clearInterval(updateTimer); updateTimer = null; } }

// Strict confirm via external (JSON+FORM). Treat "already confirmed" as success.
async function confirmPaymentStrict(rideId) {
  const payload = { ride_request_id: rideId, ride_id: rideId, id: rideId, driver_id: window.DRIVER_ID };
  try {
    const res = await fetch('/habal/api/driver_confirm_payment.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials:'include', body: JSON.stringify(payload) });
    const ct = res.headers.get('content-type') || ''; let data = ct.includes('application/json') ? await res.json() : null;
    if (!data) { const t = await res.text(); data = { success: ['ok','success','true'].includes(t.trim().toLowerCase()), message: t }; }
    const msg = String((data.message||data.error||'')).toLowerCase();
    if (data.success || msg.includes('already confirmed') || msg.includes('invalid state')) return { success:true };
  } catch {}
  try {
    const form = new URLSearchParams(); form.append('ride_request_id', String(rideId)); form.append('ride_id', String(rideId)); form.append('id', String(rideId)); form.append('driver_id', String(window.DRIVER_ID||''));
    const res = await fetch('/habal/api/driver_confirm_payment.php', { method:'POST', headers:{ 'Content-Type':'application/x-www-form-urlencoded' }, credentials:'include', body: form.toString() });
    const ct = res.headers.get('content-type') || ''; let data = ct.includes('application/json') ? await res.json() : null;
    if (!data) { const t = await res.text(); data = { success: ['ok','success','true'].includes(t.trim().toLowerCase()), message: t }; }
    const msg = String((data.message||data.error||'')).toLowerCase();
    if (data.success || msg.includes('already confirmed') || msg.includes('invalid state')) return { success:true };
  } catch {}
  return { success:false, message:'Unable to confirm payment.' };
}

// FORCE start ride inline first (so UI goes in_progress), then ping external (ignore failures)
async function startRideForce(rideId) {
  try {
    const res = await fetch('driver_dashboard.php', {
      method: 'POST',
      credentials: 'include',
      body: new URLSearchParams({
        action: 'driver_start_ride',
        ride_request_id: String(rideId)
      })
    });
    const raw = await res.text();
    if (res.ok) {
      let data = null;
      try { data = JSON.parse(raw);} catch {};
      if (data && data.success) {
        // Immediate UI refresh: reload current ride info
        if (typeof loadCurrentRide === 'function') loadCurrentRide();
        return { success: true };
      } else {
        return { success: false, message: data?.message || 'Failed to start ride.' };
      }
    }
    return { success: false, message: 'Server error while starting ride.' };
  } catch (err) {
    return { success: false, message: 'Network error.' };
  }
}
function computeGateAndRenderRide(ride, container) {
  window.DRIVER_RIDE_ID = gate.rideId || null;
  const gate = computeDriverConfirmGate(ride);
  window.RIDE_ID = Number(gate.rideId || ride.id || 0) || null;
  const methodLabel = gate.method === 'gcash' ? 'GCash' : (gate.method === 'cash' ? 'Cash' : (ride.payment_method || ''));
  const card = document.createElement('div');
  card.className = 'driver-stats-card';
  card.innerHTML = `<b>${ride.passenger_name}</b> (${ride.pickup_location} → ${ride.destination})<br>
                    Fare: ₱${ride.fare}<br>
                    Status: <span class="ride-status-label">${ride.status}</span>
                    ${gate.driverConfirmed ? '<span class="pill pill-ok">Payment confirmed</span>' : (gate.method ? '<span class="pill pill-warn">Awaiting your confirmation</span>' : '')}
                    <br>${methodLabel ? `Payment Method: ${methodLabel}<br>` : ''}
                    ${gate.pstatus ? `Payment Status: ${gate.pstatus}<br>` : ''}`;

  // Confirm first
  if (gate.showConfirm) {
    const confirmBtn = document.createElement('button');
    confirmBtn.textContent = methodLabel ? `Confirm ${methodLabel} Payment` : 'Confirm Payment';
    confirmBtn.onclick = async function() {
      showDialog(methodLabel ? `Confirm ${methodLabel} payment for this ride?` : 'Confirm payment for this ride?', [
        { text:'Cancel', onClick:function(){} },
        { text:'Confirm', onClick: async function() {
          const result = await confirmPaymentStrict(gate.rideId);
          if (result.success) {
            markDriverConfirmed(gate.rideId);
            await notifyPassenger({ ride_request_id: gate.rideId, type: 'payment_confirmed', message: `Your ${gate.method || 'payment'} has been confirmed. Driver will start the ride.` });
            showDialog('Payment confirmed. You can now start the ride.', [{ text:'OK', onClick: loadCurrentRide }]);
          } else {
            showDialog(result.message || 'Failed to confirm payment.');
          }
        }}
      ]);
    };
    card.appendChild(confirmBtn);
  }

  // Start ride when confirmed: INLINE FIRST so status flips immediately
  if (gate.showStart) {
    const startBtn = document.createElement('button');
    startBtn.textContent = 'Start Ride';
    startBtn.onclick = function() {
      showDialog('Start this ride? Please enable location to allow passenger tracking.', [
        { text:'Cancel', onClick:function(){} },
        { text:'Enable Location & Start', onClick:function(){
          if (!navigator.geolocation) return showDialog('Geolocation not supported.');
          navigator.geolocation.getCurrentPosition(async function(pos) {
            // Best-effort: Send driver location instantly
            try {
              await fetch('/habal/api/driver_update_location.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ ride_request_id: gate.rideId, lat: pos.coords.latitude, lng: pos.coords.longitude, driver_id: window.DRIVER_ID })
              });
            } catch {}
            // Mark ride as in progress immediately
            const result = await startRideForce(gate.rideId);
            if (result.success) {
              // Update UI status instantly
              const s = card.querySelector('.ride-status-label'); if (s) s.textContent = 'in_progress';
              // Inform passenger
              await notifyPassenger({ ride_request_id: gate.rideId, type: 'ride_started', message: 'Your ride has started. You can now track the driver.' });
              
              // Periodic location updates
              stopLocationUpdates();
              updateTimer = setInterval(() => {
                navigator.geolocation.getCurrentPosition(p => {
                  fetch('/habal/api/driver_update_location.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'include',
                    body: JSON.stringify({ ride_request_id: gate.rideId, lat: p.coords.latitude, lng: p.coords.longitude, driver_id: window.DRIVER_ID })
                  });
                });
              }, 5000);

              // Tracking on map
              if (typeof startDriverTracking === 'function') {
                startDriverTracking(gate.rideId);
              }

              // Refresh current ride UI, FORCING the in_progress view
              setTimeout(() => { loadCurrentRide(); }, 400);
              // Give instant feedback
              showDialog('Ride started! Passenger can track you now.', [{
                text:'OK',
                onClick: function() {
                  loadCurrentRide(); // always ensure in_progress is shown
                }
              }]);
            } else {
              showDialog(result.message || 'Failed to start ride.');
            }
          }, function() {
            showDialog('Location access denied. Please enable location to start the ride.');
          }, { enableHighAccuracy:true, timeout:10000 });
        }}
      ]);
    };
    card.appendChild(startBtn);
  }

  // Complete when in_progress
  if (String(ride.status).toLowerCase() === 'in_progress') {
    const completeBtn = document.createElement('button');
    completeBtn.textContent = 'Complete Ride';
    completeBtn.onclick = function() {
      showDialog('Complete this ride?', [
        { text:'Cancel', onClick:function(){} },
        { text:'Complete', onClick: async function() {
          const result = await completeRideFlow(gate.rideId);
          if (result.success) {
            clearDriverConfirmed(gate.rideId);
            stopLocationUpdates();
            await notifyPassenger({ ride_request_id: gate.rideId, type: 'ride_completed', message: 'Your ride has been completed. Thank you!' });
            showDialog('Ride completed and moved to history.', [{ text:'OK', onClick:function(){ loadCurrentRide(); loadRideHistory(); }}]);
          } else {
            showDialog(result.message || 'Failed to complete ride.');
          }
        }}
      ]);
    };
    card.appendChild(completeBtn);
  }

  container.appendChild(card);
}




// Place this EXACTLY where your loadCurrentRide function is defined.
async function loadCurrentRide() {
  const info = document.getElementById('current-ride-info');
  if (!info) return;

  info.innerHTML = '<div>Loading...</div>';

  try {
    let res = await fetch('/habal/api/get_current_ride_driver.php?t=' + Date.now(), { credentials: 'include', cache: 'no-store' });
    let data = await res.json();

    // Defensive: fallback parse if not proper JSON
    if (!data || typeof data !== "object") {
      try { data = JSON.parse(await res.text()); } catch { data = {}; }
    }

    // --- Always extract first in_progress or accepted ride
    let ride = null;
    if (data && Array.isArray(data.rides) && data.rides.length > 0) {
      ride = data.rides.find(r => String(r.status).toLowerCase() === 'in_progress')
          || data.rides.find(r => String(r.status).toLowerCase() === 'accepted')
          || data.rides[0];
    }

    if (!ride) {
      info.innerHTML = '<div>No active rides.</div>';
      stopLocationUpdates();
      if (typeof stopDriverTracking === 'function') stopDriverTracking();
      return;
    }

    // --- Build the card no matter if "accepted" or "in_progress"
    info.innerHTML = '';
    const rideDiv = document.createElement('div');
    rideDiv.className = 'driver-stats-card';

    const passengerName = ride.passenger_name || 'Passenger';
    const pickup        = ride.pickup_location || '';
    const destination   = ride.destination || '';
    const fare          = ride.fare != null ? Number(ride.fare).toFixed(2) : '0.00';
    const status        = ride.status || 'unknown';
    const paymentMethod = ride.payment_method || '';
    const paymentStatus = ride.payment_status || '';
    const message       = ride.message || '';

    // Card innerHTML
    rideDiv.innerHTML = `
      <b>${passengerName}</b> (${pickup} → ${destination})<br>
      Fare: ₱${fare}<br>
      Status: <span class="ride-status-label">${status}</span><br>
      ${message ? `<div style="color:#0d6efd;font-size:13px;">${message}</div>` : ''}
      ${paymentMethod ? `Payment Method: ${paymentMethod}<br>` : ''}
      ${paymentStatus ? `Payment Status: ${paymentStatus}<br>` : ''}
    `;

    // Compute gating for actions
    const gate = computeDriverConfirmGate(ride);

    // Expose current ride id for location streaming
    window.DRIVER_RIDE_ID = gate.rideId || null;

    // Start tracking map immediately for accepted or in_progress (mirrors passenger)
    if (status === 'accepted' || status === 'in_progress') {
      if (typeof startDriverTracking === 'function') startDriverTracking(gate.rideId);
    }

    // Payment confirmation button (when needed)
    if (gate.showConfirm) {
      const confirmBtn = document.createElement('button');
      confirmBtn.textContent = gate.method ? `Confirm ${gate.method} Payment` : 'Confirm Payment';
      confirmBtn.onclick = async function () {
        showDialog('Confirm payment for this ride?', [
          { text: 'Cancel', onClick: function () {} },
          { text: 'Confirm', onClick: async function () {
            const result = await confirmPaymentStrict(gate.rideId);
            if (result.success) {
              markDriverConfirmed(gate.rideId);
              await notifyPassenger({ ride_request_id: gate.rideId, type: 'payment_confirmed', message: `${gate.method||'Payment'} confirmed.` });
              showDialog('Payment confirmed. You can now start the ride.', [{ text: 'OK', onClick: loadCurrentRide }]);
            } else {
              showDialog(result.message || 'Failed to confirm payment.');
            }
          } }
        ]);
      };
      rideDiv.appendChild(confirmBtn);
    }

    // Start ride button
    if (gate.showStart) {
      const startBtn = document.createElement('button');
      startBtn.textContent = 'Start Ride';
      startBtn.onclick = function () {
        showDialog('Start this ride? Please enable location to allow passenger tracking.', [
          { text: 'Cancel', onClick: function () {} },
          { text: 'Enable Location & Start', onClick: function () {
            if (!navigator.geolocation) return showDialog('Geolocation not supported.');
            navigator.geolocation.getCurrentPosition(async function(pos) {
              try {
                await fetch('/habal/api/driver_update_location.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  credentials: 'include',
                  body: JSON.stringify({ ride_request_id: gate.rideId, lat: pos.coords.latitude, lng: pos.coords.longitude, driver_id: window.DRIVER_ID })
                });
              } catch {}
              const result = await startRideForce(gate.rideId);
              if (result.success) {
                if (typeof startDriverTracking === 'function') startDriverTracking(gate.rideId);
                setTimeout(() => { loadCurrentRide(); }, 400);
                await notifyPassenger({ ride_request_id: gate.rideId, type: 'ride_started', message: 'Your ride has started.' });
                showDialog('Ride started. Passenger can now track you.', [{ text: 'OK', onClick: function(){} }]);
              } else {
                showDialog(result.message || 'Failed to start ride.');
              }
            }, function() {
              showDialog('Location access denied. Please enable location to start the ride.');
            }, { enableHighAccuracy:true, timeout:10000 });
          } }
        ]);
      };
      rideDiv.appendChild(startBtn);
    }

    // Complete ride button
    if (String(ride.status).toLowerCase() === 'in_progress') {
      const completeBtn = document.createElement('button');
      completeBtn.textContent = 'Complete Ride';
      completeBtn.style.background = '#28a745';
      completeBtn.style.color = '#fff';
      completeBtn.onclick = function () {
        showDialog('Complete this ride?', [
          { text: 'Cancel', onClick: function () {} },
          { text: 'Complete', onClick: async function () {
            const result = await completeRideFlow(gate.rideId);
            if (result.success) {
              clearDriverConfirmed(gate.rideId);
              stopLocationUpdates();
              if (typeof stopDriverTracking === 'function') stopDriverTracking();
              await notifyPassenger({ ride_request_id: gate.rideId, type: 'ride_completed', message: 'Your ride has been completed. Thank you!' });
              showDialog('Ride completed! The ride has been moved to ride history.', [{
                text: 'OK', onClick: function () {
                  loadCurrentRide();
                  loadRideHistory(1);
                  showModule('rideHistoryModule');
                }
              }]);
            } else {
              showDialog(result.message || 'Failed to complete ride.');
            }
          } }
        ]);
      };
      rideDiv.appendChild(completeBtn);
    }

    // Attach the card to the UI
    info.appendChild(rideDiv);

  } catch (err) {
    info.innerHTML = "<div style='color:#c62828;'>Error loading current ride. Please refresh.</div>";
  }
}


/* Complete Ride (robust) */
async function resolveRideIdForComplete(primaryId) {
  let rid = Number(primaryId || 0); if (rid && Number.isFinite(rid)) return rid;
  try {
    const res = await fetch('/habal/api/get_current_ride_driver.php?t=' + Date.now(), { credentials:'include', cache:'no-store' });
    const payload = await res.json().catch(() => null);
    if (payload && Array.isArray(payload.rides)) {
      const inprog = payload.rides.find(r => String(r.status).toLowerCase() === 'in_progress');
      if (inprog) rid = Number(inprog.ride_request_id || inprog.id || 0);
    }
  } catch {}
  return rid || 0;
}
async function callCompleteRideAPI(rid) {
  const driverId = Number(window.DRIVER_ID || 0); if (!driverId || !rid) return { success:false, message:'Missing driver or ride id.' };
  const url = '/habal/api/driver_complete_ride.php';
  try {
    const res = await fetch(url, { method:'POST', headers:{ 'Content-Type':'application/json' }, credentials:'include', body: JSON.stringify({ ride_request_id:String(rid), ride_id:String(rid), id:String(rid), driver_id:String(driverId) }) });
    const ct = res.headers.get('content-type') || '';
    let data = ct.includes('application/json') ? await res.json() : null;
    if (!data) { const txt = await res.text(); data = { success: ['ok','success'].includes(txt.trim().toLowerCase()) }; }
    if (data && (data.success || String(data.status).toLowerCase()==='ok')) return { success:true };
  } catch {}
  try {
    const form = new URLSearchParams(); form.append('ride_request_id', String(rid)); form.append('ride_id', String(rid)); form.append('id', String(rid)); form.append('driver_id', String(driverId));
    const res = await fetch(url, { method:'POST', headers:{ 'Content-Type':'application/x-www-form-urlencoded' }, credentials:'include', body: form.toString() });
    const ct = res.headers.get('content-type') || '';
    let data = ct.includes('application/json') ? await res.json() : null;
    if (!data) { const txt = await res.text(); data = { success: ['ok','success'].includes(txt.trim().toLowerCase()), message: txt }; }
    if (data && (data.success || String(data.status).toLowerCase()==='ok')) return { success:true };
    return { success:false, message:(data && (data.message||data.error)) || 'Failed to complete ride.' };
  } catch { return { success:false, message:'Network or server error.' }; }
}
async function completeRideFlow(primaryId) { const rid = await resolveRideIdForComplete(primaryId); if (!rid) return { success:false, message:'Missing driver or ride id.' }; return await callCompleteRideAPI(rid); }

let currentHistoryPage = 1;

async function loadRideHistory(page = 1) {
  const container = document.getElementById('ride-history-list');
  const paging = document.getElementById('ride-history-paging');

  if (!container) return;

  container.innerHTML = '<div class="loader">Loading ride history...</div>';

  if (paging) {
      paging.style.display = 'none';
  }


  try {
    // Fetch ride history with cache buster
    let res = await fetch(`/habal/api/get_ride_history_driver.php?page=${page}&t=${Date.now()}`, { credentials: 'include', cache: 'no-store' });
    let data;
    const ct = res.headers.get('content-type') || '';
    if (ct.includes('application/json')) data = await res.json();
    else { const t = await res.text(); try { data = JSON.parse(t); } catch { data = { success:false }; } }

    if (!data || !data.success || !Array.isArray(data.history)) {
      container.innerHTML = '<div class="empty-message">No ride history available.</div>';
      return;
    }

    if (data.history.length === 0) {
      container.innerHTML = '<div class="empty-message">No completed rides yet.</div>';
      return;
    }

    // Render table matching passenger dashboard format
    let html = `<table class="ride-history-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Pickup</th>
          <th>Destination</th>
          <th>Fare</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>`;

    data.history.forEach(r => {
      // Use completed_time, cancelled_time, or request_time for date
      const dateStr = r.completed_time || r.cancelled_time || r.request_time || '';
      const displayDate = dateStr ? new Date(dateStr).toLocaleString() : '';
      
      html += `<tr>
        <td>${r.id || ''}</td>
        <td>${r.pickup_location || ''}</td>
        <td>${r.destination || ''}</td>
        <td>₱${r.fare || '0.00'}</td>
        <td>${r.status || ''}</td>
        <td>${displayDate}</td>
      </tr>`;
    });

    html += `</tbody></table>`;
    container.innerHTML = html;

    // Paging
  if (paging && data.total_pages && data.total_pages > 1) {
      paging.style.display = 'block';
      currentHistoryPage = page;

      const pageInfo = document.getElementById('history-page-info');
      const prevBtn  = document.getElementById('history-prev');
      const nextBtn  = document.getElementById('history-next');

      if (pageInfo) pageInfo.textContent = `Page ${page} of ${data.total_pages}`;
      if (prevBtn)  prevBtn.disabled = page <= 1;
      if (nextBtn)  nextBtn.disabled = page >= data.total_pages;

  } else if (paging) {
      paging.style.display = 'none';
  }


  } catch (err) {
    console.error(err);
    container.innerHTML = '<div class="error-message">Failed to load ride history.</div>';
  }
}

// Paging buttons
document.getElementById('history-prev-driver')?.addEventListener('click', function(e){
  e.preventDefault();
  var p = <?php echo json_encode($DRIVER_HISTORY_PAGE); ?>;
  if (p>1) window.location.href='driver_dashboard.php?history_page='+(p-1)+'#rideHistoryModule';
});
document.getElementById('history-next-driver')?.addEventListener('click', function(e){
  e.preventDefault();
  var p = <?php echo json_encode($DRIVER_HISTORY_PAGE); ?>, tp = <?php echo json_encode($DRIVER_HISTORY_PAGES); ?>;
  if (p<tp) window.location.href='driver_dashboard.php?history_page='+(p+1)+'#rideHistoryModule';
});

// Refresh button
document.getElementById('refreshHistoryBtn')?.addEventListener('click', () => loadRideHistory(currentHistoryPage));

document.getElementById('history-prev-driver')?.addEventListener('click', function(e){
  e.preventDefault();
  var p = <?php echo json_encode($DRIVER_HISTORY_PAGE); ?>;
  if (p>1) window.location.href='driver_dashboard.php?history_page='+(p-1)+'#rideHistoryModule';
});
document.getElementById('history-next-driver')?.addEventListener('click', function(e){
  e.preventDefault();
  var p = <?php echo json_encode($DRIVER_HISTORY_PAGE); ?>, tp = <?php echo json_encode($DRIVER_HISTORY_PAGES); ?>;
  if (p<tp) window.location.href='driver_dashboard.php?history_page='+(p+1)+'#rideHistoryModule';
});


// --- UNIFIED DASHBOARD MASTER CONTROLLER ---

// Single authoritative function to handle section switching
function showModule(moduleId) {
    const modules = ['rideRequestModule', 'currentRideModule', 'rideHistoryModule'];
    modules.forEach(function(id) {
        const el = document.getElementById(id);
        if (el) {
            // Use flex as per your CSS layout rules
            el.style.display = (id === moduleId) ? 'flex' : 'none';
        }
    });

    // Auto-refresh data when a module becomes visible
    if (moduleId === 'rideRequestModule' && typeof loadRideRequests === 'function') {
      loadRideRequests();
    }
    if (moduleId === 'currentRideModule' && typeof loadCurrentRide === 'function') {
      // Small delay to ensure module is visible before loading
      setTimeout(() => {
        loadCurrentRide();
      }, 100);
    }
    if (moduleId === 'rideHistoryModule' && typeof loadRideHistory === 'function') {
      loadRideHistory();
    }
}

function initDashboardMaster() {
    // 1. Navigation Button Binders
    const mainBtns = {
        'rideRequestBtn': 'rideRequestModule',
        'currentRideBtn': 'currentRideModule',
        'rideHistoryBtn': 'rideHistoryModule'
    };

    Object.entries(mainBtns).forEach(([btnId, modId]) => {
        const btn = document.getElementById(btnId);
        if (btn) btn.onclick = () => showModule(modId);
    });

    const refreshCurrent = document.getElementById('refreshCurrentRideBtn');
    if (refreshCurrent) refreshCurrent.onclick = () => { if (typeof loadCurrentRide === 'function') loadCurrentRide(); };

    // 2. Sidebar / Hamburger Icon Logic (Fixed Click Event)
    const sidebar = document.getElementById('profileSidebar');
    const toggle = document.getElementById('profileToggle');
    
    if (toggle && sidebar) {
        toggle.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation(); // Stops document click from firing instantly
            sidebar.style.display = (sidebar.style.display === 'block') ? 'none' : 'block';
        };

        // Close sidebar when clicking anywhere else on page
        document.addEventListener('click', function(event) {
            if (sidebar.style.display === 'block' && !sidebar.contains(event.target) && !toggle.contains(event.target)) {
                sidebar.style.display = 'none';
            }
        });

        sidebar.onclick = (e) => e.stopPropagation(); // Allow clicks inside sidebar
    }

    // 3. Map Initialization
    


    // 4. Profile Edit Inline UI
    // Profile Edit Inline UI (use val-<field> wrappers so saveDriverProfile compares correctly)
    document.querySelectorAll('.edit-icon').forEach(icon => {
      icon.onclick = function() {
        const field = icon.dataset.field; // expected: 'full_name' | 'contact' | 'address'
        const wrapper = document.getElementById('val-' + field);
        if (!wrapper) return;

        // If already editing, focus the input
        if (wrapper.querySelector('input, textarea')) {
          wrapper.querySelector('input, textarea').focus();
          return;
        }

        const currentVal = wrapper.textContent.trim();
        let input;
        if (field === 'address') {
          input = document.createElement('textarea');
          input.rows = 2;
          input.style.resize = 'vertical';
        } else {
          input = document.createElement('input');
          input.type = 'text';
        }
        input.value = (currentVal === 'Not set' || currentVal === 'Not Set') ? '' : currentVal;
        input.id = 'input-' + field;
        input.style.width = '100%';

        wrapper.innerHTML = '';
        wrapper.appendChild(input);
        icon.style.display = 'none';

        // show save row
        const profileActions = document.getElementById('profileActions') || document.getElementById('saveProfileBtnRow');
        if (profileActions) profileActions.style.display = 'flex';

        input.focus();
      };
    });

 // Ensure the Save button calls the single correct save function
 const saveBtn = document.getElementById('saveProfileBtn');
 if (saveBtn) saveBtn.onclick = function(e){ e.preventDefault(); saveDriverProfile(); };

}

// Master init ensures everything binds regardless of DOM timing
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardMaster);
} else {
    initDashboardMaster();
}

// Toggle Sidebar
document.getElementById('profileToggle').addEventListener('click', (e) => {
    e.preventDefault(); e.stopPropagation();
    const dd = document.getElementById('profileDropdown');
    dd.style.display = (dd.style.display === 'block') ? 'none' : 'block';
});

// Start Editing: Swaps label for input
// Switches labels to Inputs
function beginEdit(field) {
    const container = document.getElementById('val-' + field);
    if (!container || container.querySelector('input')) return;
    
    const currentVal = container.innerText;
    // Clear "Not Set" if editing for the first time
    const cleanValue = currentVal === "Not Set" ? "" : currentVal;
    
    container.innerHTML = `<input type="text" id="input-${field}" value="${cleanValue}" style="width:100%; border:1px solid #0d6efd; padding:4px;">`;
    document.getElementById('profileActions').style.display = 'flex';
}

function saveDriverProfile() {
  // Gather edited text fields
  const fields = ['full_name','contact','address'];
  let changed = false, formData = new FormData();
  fields.forEach(f=>{
    const valEl = document.getElementById('val-'+f);
    const edit = valEl && valEl.querySelector('input,textarea');
    if (edit) {
      formData.append(f, edit.value.trim());
      changed = true;
    }
  });

  // Detect file input
  const fileInput = document.getElementById('gcash_file_input');
  if (fileInput && fileInput.files && fileInput.files.length > 0) {
    formData.append('gcash_qr', fileInput.files[0]);
    changed = true;
  }

  if (!changed) {
    alert('No changes to save.');
    return;
  }

  formData.append('action', 'update_profile');

  fetch('driver_dashboard.php', {
    method: 'POST',
    credentials: 'include',
    body: formData
  }).then(r => r.json()).then(data => {
    if (data && data.success) {
      alert('Profile updated.');
      location.reload();
    } else {
      alert(data && data.message ? data.message : 'Update failed');
    }
  }).catch(() => alert('Network error while saving.'));
}

    
// Safe helpers to get the active ride id
function getActiveRideIdSync() {
  return (window.RIDE_ID && Number.isFinite(+window.RIDE_ID)) ? +window.RIDE_ID : 0;
}

async function getActiveRideId() {
  const rid = getActiveRideIdSync();
  if (rid) return rid;

  // Fallback: ask backend for current driver ride and cache it
  try {
    const res = await fetch('/habal/api/get_current_ride_driver.php?t=' + Date.now(), {
      credentials: 'include', cache: 'no-store'
    });
    const ct = res.headers.get('content-type') || '';
    const data = ct.includes('application/json') ? await res.json() : JSON.parse(await res.text());

    if (data && Array.isArray(data.rides) && data.rides.length) {
      const r = data.rides.find(x => String(x.status).toLowerCase() === 'in_progress')
            || data.rides.find(x => String(x.status).toLowerCase() === 'accepted')
            || data.rides[0];
      const newId = Number(r?.ride_request_id || r?.id || 0);
      if (newId) {
        window.RIDE_ID = newId;
        return newId;
      }
    }
  } catch {}
  return 0;
}
    
    
document.getElementById('saveProfileBtn')?.addEventListener('click', function(e){ e.preventDefault(); saveDriverProfile(); });



// store originals on load for reliable comparisons
document.addEventListener('DOMContentLoaded', function() {
  /* ------------------------------------------------
   *  ROBUST MAP + LIVE TRACKING FOR DRIVER DASHBOARD
   * ------------------------------------------------ */

  let MAP = null;
  let ROUTER = null;

  let driverMarker   = null;
  let passengerMarker= null;
  let routeLine      = null;
  let connectLine    = null;

  let lastDriverLL   = null;
  let lastPassengerLL= null;
  let lastRouteAt    = 0;

  let geoWatchId     = null;    // browser geolocation watch
  let pollTimer      = null;    // polling passenger/driver location
  let trackingRideId = null;    // current ride being tracked

  const DRIVER_ICON_URL    = 'assets/motor.svg';
  const PASSENGER_ICON_URL = 'assets/pin.svg';

  const DRIVER_MOVE_THRESHOLD_M   = 3;    // ignore tiny jitter
  const PASSENGER_MOVE_THRESHOLD_M= 3;
  const ROUTE_MIN_INTERVAL_MS     = 4000; // do not recalc route too often
  const POLL_INTERVAL_MS          = 2000; // 2s polling for backend locations

  /* ------------------------
   *  BASIC MAP INITIALIZER
   * ------------------------ */
  function ensureMap() {
    if (MAP) return MAP;

    const mapDiv = document.getElementById('map');
    if (!mapDiv) return null;

    MAP = L.map(mapDiv, {
      center: [10.699, 121.996],   // Hamtic area default
      zoom: 13
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '© OpenStreetMap'
    }).addTo(MAP);

    ROUTER = L.Routing.osrmv1({
      serviceUrl: 'https://router.project-osrm.org/route/v1'
    });

    // Make sure map is visible even when container changed size
    setTimeout(() => {
      try { MAP.invalidateSize(); } catch(e) {}
    }, 300);

    return MAP;
  }

  function makeIcon(url, size, anchor) {
    return L.icon({
      iconUrl   : url,
      iconSize  : size,
      iconAnchor: anchor || [size[0] / 2, size[1] / 2]
    });
  }

  /* ------------------------
   *  SMALL GEO HELPERS
   * ------------------------ */
  function haversine(a, b) {
    if (!a || !b) return Infinity;
    const toRad = d => d * Math.PI / 180;
    const R = 6371000;
    const dLat = toRad(b.lat - a.lat);
    const dLng = toRad(b.lng - a.lng);
    const A = Math.sin(dLat/2)**2 +
              Math.cos(toRad(a.lat)) * Math.cos(toRad(b.lat)) *
              Math.sin(dLng/2)**2;
    return 2 * R * Math.asin(Math.sqrt(A));
  }

  function clearMapLayers() {
    if (!MAP) return;
    try {
      if (driverMarker)    MAP.removeLayer(driverMarker);
      if (passengerMarker) MAP.removeLayer(passengerMarker);
      if (routeLine)       MAP.removeLayer(routeLine);
      if (connectLine)     MAP.removeLayer(connectLine);
    } catch(e) {}

    driverMarker    = null;
    passengerMarker = null;
    routeLine       = null;
    connectLine     = null;
    lastDriverLL    = null;
    lastPassengerLL = null;
  }

  /* ------------------------
   *  DRAW ROAD / ROUTE
   * ------------------------ */
  async function drawRouteBetween(driverLL, passengerLL) {
    if (!MAP || !ROUTER || !driverLL || !passengerLL) return;

    const now = Date.now();
    const tooSoon = (now - lastRouteAt) < ROUTE_MIN_INTERVAL_MS && routeLine;
    if (tooSoon) {
      // just a simple connecting line update
      try {
        const pts = [L.latLng(driverLL.lat, driverLL.lng),
                     L.latLng(passengerLL.lat, passengerLL.lng)];
        if (!connectLine) {
          connectLine = L.polyline(pts, {
            color: 'green', weight: 2,
            dashArray: '4,6', opacity: 0.25
          }).addTo(MAP);
        } else {
          connectLine.setLatLngs(pts);
        }
      } catch(e) {}
      return;
    }

    return new Promise(resolve => {
      ROUTER.route(
        [
          L.Routing.waypoint(L.latLng(driverLL.lat, driverLL.lng)),
        L.Routing.waypoint(L.latLng(passengerLL.lat, passengerLL.lng))
        ],
        (err, routes) => {
          if (err || !routes || !routes[0]) {
            // fallback straight line
            try {
              const pts = [L.latLng(driverLL.lat, driverLL.lng),
                           L.latLng(passengerLL.lat, passengerLL.lng)];
              if (routeLine) { MAP.removeLayer(routeLine); routeLine = null; }
              if (!connectLine) {
                connectLine = L.polyline(pts, {
                  color: 'green', weight: 3,
                  dashArray: '6,8', opacity: 0.8
                }).addTo(MAP);
              } else {
                connectLine.setLatLngs(pts);
              }
            } catch(e) {}
            return resolve(false);
          }

          const latlngs = routes[0].coordinates.map(c => L.latLng(c.lat, c.lng));
          try {
            if (!routeLine) {
              routeLine = L.polyline(latlngs, {
                color: 'green', weight: 4, opacity: 0.95
              }).addTo(MAP);
            } else {
              routeLine.setLatLngs(latlngs);
            }

            const pts = [L.latLng(driverLL.lat, driverLL.lng),
                         L.latLng(passengerLL.lat, passengerLL.lng)];
            if (!connectLine) {
              connectLine = L.polyline(pts, {
                color: 'green', weight: 2,
                dashArray: '4,6', opacity: 0.25
              }).addTo(MAP);
            } else {
              connectLine.setLatLngs(pts);
            }
          } catch(e) {}

          lastRouteAt = Date.now();
          resolve(true);
        }
      );
    });
  }

  /* ---------------------------------------
   *  BROWSER GEO – DRIVER OWN POSITION
   * --------------------------------------- */
  function startDriverGeolocationWatch() {
    if (!('geolocation' in navigator)) return;
    if (geoWatchId !== null) return;

    ensureMap();
    const icon = makeIcon(DRIVER_ICON_URL, [40, 40], [20, 20]);

    geoWatchId = navigator.geolocation.watchPosition(
      pos => {
        const acc = typeof pos.coords.accuracy === 'number'
          ? pos.coords.accuracy : 0;
        if (acc && acc > 60) return; // ignore very inaccurate fixes

        const ll = {
          lat: pos.coords.latitude,
          lng: pos.coords.longitude
        };

        // ignore tiny jitter
        if (lastDriverLL && haversine(lastDriverLL, ll) < DRIVER_MOVE_THRESHOLD_M) {
          return;
        }

        ensureMap();
        if (!driverMarker) {
          driverMarker = L.marker([ll.lat, ll.lng], { icon })
            .addTo(MAP)
            .bindTooltip("You (Driver)", {
              permanent: true, direction: 'top', offset: [0, -8]
            });
          try {
            MAP.setView([ll.lat, ll.lng], Math.max(15, MAP.getZoom()));
          } catch(e) {}
        } else {
          driverMarker.setLatLng([ll.lat, ll.lng]);
        }

        lastDriverLL = ll;

        // Send location to backend so passenger & admin can see it
        if (trackingRideId) {
          fetch('/habal/api/driver_update_location.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({
              ride_request_id: trackingRideId,
              lat: ll.lat,
              lng: ll.lng
            })
          }).catch(() => {});
        }
      },
      err => {
        console.warn('Geolocation error for driver:', err);
      },
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 3000 }
    );
  }

  function stopDriverGeolocationWatch() {
    if (geoWatchId !== null) {
      try { navigator.geolocation.clearWatch(geoWatchId); } catch(e) {}
      geoWatchId = null;
    }
  }

  /* ---------------------------------------
   *  BACKEND LOCATION POLLING (driver+passenger)
   * --------------------------------------- */

  async function fetchPassengerLocation(rideId) {
    try {
      const url = `/habal/api/get_passenger_location.php?ride_id=${encodeURIComponent(rideId)}&t=${Date.now()}`;
      const res = await fetch(url, { cache: 'no-store', credentials: 'include' });
      const data = await res.json();
      if (data && data.success && data.passenger &&
          Number.isFinite(data.passenger.lat) && Number.isFinite(data.passenger.lng)) {
        return { lat: data.passenger.lat, lng: data.passenger.lng };
      }
    } catch(e) {}
    return null;
  }

  async function fetchDriverLocationForMap(rideId) {
    try {
      const url = `/habal/api/get_driver_location.php?ride_request_id=${encodeURIComponent(rideId)}&t=${Date.now()}`;
      const res = await fetch(url, { cache: 'no-store', credentials: 'include' });
      const data = await res.json();
      if (!data || !data.success) return null;

      const lat = typeof data.lat === 'number'
        ? data.lat
        : (data.location?.lat ?? data.driver_lat);
      const lng = typeof data.lng === 'number'
        ? data.lng
        : (data.location?.lng ?? data.driver_lng);
      if (Number.isFinite(lat) && Number.isFinite(lng)) {
        return { lat, lng };
      }
    } catch(e) {}
    return null;
  }

  async function pollAndUpdateMap() {
    if (!trackingRideId) return;

    ensureMap();

    const [drvLL, paxLL] = await Promise.all([
      fetchDriverLocationForMap(trackingRideId),
      fetchPassengerLocation(trackingRideId)
    ]);

    // Update driver marker from backend (in case geolocation is off)
    if (drvLL) {
      const icon = makeIcon(DRIVER_ICON_URL, [40, 40], [20, 20]);
      if (!driverMarker) {
        driverMarker = L.marker([drvLL.lat, drvLL.lng], { icon })
          .addTo(MAP)
          .bindTooltip("You (Driver)", {
            permanent: true, direction: 'top', offset: [0, -8]
          });
      } else {
        const moved = lastDriverLL ? haversine(lastDriverLL, drvLL) : Infinity;
        if (moved >= DRIVER_MOVE_THRESHOLD_M) {
          driverMarker.setLatLng([drvLL.lat, drvLL.lng]);
        }
      }
      lastDriverLL = drvLL;
    }

    // Update passenger marker
    if (paxLL) {
      const iconP = makeIcon(PASSENGER_ICON_URL, [36, 36], [18, 36]);
      if (!passengerMarker) {
        passengerMarker = L.marker([paxLL.lat, paxLL.lng], { icon: iconP })
          .addTo(MAP)
          .bindTooltip("Passenger", {
            permanent: true, direction: 'top', offset: [0, -8]
          });
      } else {
        const moved = lastPassengerLL ? haversine(lastPassengerLL, paxLL) : Infinity;
        if (moved >= PASSENGER_MOVE_THRESHOLD_M) {
          passengerMarker.setLatLng([paxLL.lat, paxLL.lng]);
        }
      }
      lastPassengerLL = paxLL;
    }

    // Fit bounds + draw route when we have both locations
    if (driverMarker && passengerMarker) {
      try {
        const group = L.featureGroup([driverMarker, passengerMarker]);
        MAP.fitBounds(group.getBounds().pad(0.25), { animate: true, duration: 0.4 });
      } catch(e) {}

      await drawRouteBetween(
        { lat: driverMarker.getLatLng().lat,    lng: driverMarker.getLatLng().lng },
        { lat: passengerMarker.getLatLng().lat, lng: passengerMarker.getLatLng().lng }
      );
    }
  }

  function startTrackingForRide(rideId) {
    trackingRideId = Number(rideId) || 0;
    if (!trackingRideId) return;

    ensureMap();
    clearMapLayers();
    startDriverGeolocationWatch();

    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(pollAndUpdateMap, POLL_INTERVAL_MS);

    // initial immediate poll
    pollAndUpdateMap();
  }

  function stopAllTracking() {
    trackingRideId = 0;
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
    stopDriverGeolocationWatch();
    clearMapLayers();
  }

  /* ------------------------------------------------
   *  INTEGRATE WITH YOUR EXISTING CURRENT RIDE LOGIC
   * ------------------------------------------------ */

  // Expose helpers so your other JS (already in this file)
  // can call them without any change of layout or buttons.
  window.startDriverTracking = function(rideId) {
    startTrackingForRide(rideId);
  };
  window.stopDriverTracking = function() {
    stopAllTracking();
  };

  // Always bring map up on load, even if no active ride yet
  ensureMap();

  // If your PHP injected a current ride id, hook it:
  if (window.DRIVER_RIDE_ID) {
    startTrackingForRide(window.DRIVER_RIDE_ID);
  }
  // Also ensure map resizes correctly after everything is laid out
  setTimeout(() => {
    if (MAP && typeof MAP.invalidateSize === 'function') {
      MAP.invalidateSize();
    }
  }, 600);
});
</script>

</body>

</html>