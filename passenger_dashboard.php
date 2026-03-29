<?php
session_start();
$dbcPath = __DIR__ . '/dbconnect.php';
if (file_exists($dbcPath)) {
    require_once $dbcPath;
} else {
    $conn = null;
}

/* Helpers */
if (!function_exists('table_exists')) {
    function table_exists(mysqli $conn, $table) {
        $t = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$t}'");
        return $res && $res->num_rows > 0;
    }
}
if (!function_exists('column_exists')) {
    function column_exists(mysqli $conn, $table, $column) {
        $t = $conn->real_escape_string($table);
        $c = $conn->real_escape_string($column);
        $res = $conn->query("SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
        return $res && $res->num_rows > 0;
    }
}
if (!function_exists('has_active_ride')) {
    function has_active_ride(mysqli $conn, int $pid) {
        if (!table_exists($conn, 'ride_requests')) return false;
        $stmt = $conn->prepare("SELECT id FROM ride_requests WHERE passenger_id = ? AND status IN ('pending','accepted','in_progress') LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('i', $pid);
        $stmt->execute();
        $active = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $active;
    }
}

/* AJAX: Update profile (Save changes) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_profile')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'passenger')) { echo json_encode(['success'=>false,'message'=>'Passenger table not found.']); exit; }

    $pid = (int)$_SESSION['passenger_id'];

    $stmt = $conn->prepare("SELECT `fullname`,`contact`,`address` FROM `passenger` WHERE `id` = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (select): '.$conn->error]); exit; }
    $stmt->bind_param('i', $pid);
    $stmt->execute();
    $current = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$current) { echo json_encode(['success'=>false,'message'=>'Passenger record not found.']); exit; }

    $fullnameIn = trim((string)($_POST['full_name'] ?? ''));
    $contactIn  = trim((string)($_POST['contact']   ?? ''));
    $addressIn  = trim((string)($_POST['address']   ?? ''));

    $fullname = mb_substr($fullnameIn !== '' ? $fullnameIn : ($current['fullname'] ?? ''), 0, 255);
    $contact  = mb_substr($contactIn  !== '' ? $contactIn  : ($current['contact']  ?? ''), 0, 255);
    $address  = mb_substr($addressIn  !== '' ? $addressIn  : ($current['address']  ?? ''), 0, 255);

    $stmt = $conn->prepare("UPDATE `passenger` SET `fullname` = ?, `contact` = ?, `address` = ? WHERE `id` = ?");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (update): '.$conn->error]); exit; }
    $stmt->bind_param('sssi', $fullname, $contact, $address, $pid);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Update failed: '.$err]); exit; }

    $_SESSION['fullname'] = $fullname;
    $_SESSION['contact']  = $contact;
    $_SESSION['address']  = $address;

    echo json_encode(['success'=>true,'values'=>[
        'full_name'=>$fullname,'contact'=>$contact,'address'=>$address
    ]]); exit;
}

/* AJAX: Update one field */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'update_profile_field')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'passenger')) { echo json_encode(['success'=>false,'message'=>'Passenger table not found.']); exit; }

    $pid   = (int)$_SESSION['passenger_id'];
    $field = trim((string)($_POST['field'] ?? ''));
    $value = mb_substr(trim((string)($_POST['value'] ?? '')), 0, 255);

    $dbField = $field === 'full_name' ? 'fullname' : ($field === 'contact' ? 'contact' : ($field === 'address' ? 'address' : ''));
    if ($dbField === '' || !column_exists($conn, 'passenger', $dbField)) {
        echo json_encode(['success'=>false,'message'=>'Invalid field.']); exit;
    }

    $stmt = $conn->prepare("SELECT `id` FROM `passenger` WHERE `id` = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (check): '.$conn->error]); exit; }
    $stmt->bind_param('i', $pid);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$exists) { echo json_encode(['success'=>false,'message'=>'Passenger record not found.']); exit; }

    $sql  = "UPDATE `passenger` SET `{$dbField}` = ? WHERE `id` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (update): '.$conn->error]); exit; }
    $stmt->bind_param('si', $value, $pid);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Update failed: '.$err]); exit; }

    $stmt = $conn->prepare("SELECT fullname, contact, address FROM passenger WHERE id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success' => false, 'message' => 'Prepare failed (refetch): ' . $conn->error]); exit; }
    $stmt->bind_param('i', $pid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $_SESSION['fullname'] = $row['fullname'] ?? ($_SESSION['fullname'] ?? '');
    $_SESSION['contact']  = $row['contact']  ?? ($_SESSION['contact']  ?? '');
    $_SESSION['address']  = $row['address']  ?? ($_SESSION['address']  ?? '');

    echo json_encode([
        'success' => true,
        'values'  => [
            'full_name' => $_SESSION['fullname'] ?? '',
            'contact'   => $_SESSION['contact']  ?? '',
            'address'   => $_SESSION['address']  ?? ''
        ]
    ]);
    exit;
}

/* AJAX: Book ride (block if active ride exists) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'book_ride')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'ride_requests')) { echo json_encode(['success'=>false,'message'=>'ride_requests table not found.']); exit; }

    $pid   = (int)$_SESSION['passenger_id'];
    $pickup = mb_substr(trim((string)($_POST['pickup'] ?? '')), 0, 255);
    $destination = mb_substr(trim((string)($_POST['destination'] ?? '')), 0, 255);
    $fare = (float)($_POST['fare'] ?? 0);

    if ($pickup === '' || $destination === '' || $fare <= 0) {
        echo json_encode(['success'=>false,'message'=>'Invalid booking data.']); exit;
    }

    if (has_active_ride($conn, $pid)) {
        echo json_encode(['success'=>false,'message'=>'You already have an active ride. Please complete or cancel it before booking a new one.']); exit;
    }

    $hasPickup = column_exists($conn, 'ride_requests', 'pickup_location');
    $hasDest   = column_exists($conn, 'ride_requests', 'destination');
    $hasFare   = column_exists($conn, 'ride_requests', 'fare');
    $hasStatus = column_exists($conn, 'ride_requests', 'status');
    $hasTime   = column_exists($conn, 'ride_requests', 'request_time');
    $hasPid    = column_exists($conn, 'ride_requests', 'passenger_id');

    if (!($hasPickup && $hasDest && $hasFare && $hasStatus && $hasPid)) {
        echo json_encode(['success'=>false,'message'=>'Required columns missing in ride_requests.']); exit;
    }

    $sql = "INSERT INTO `ride_requests` (`passenger_id`, `pickup_location`, `destination`, `fare`, `status`"
         . ($hasTime ? ", `request_time`" : "")
         . ") VALUES (?, ?, ?, ?, 'pending'"
         . ($hasTime ? ", NOW()" : "")
         . ")";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (insert): '.$conn->error]); exit; }
    $stmt->bind_param('issd', $pid, $pickup, $destination, $fare);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $newId = $ok ? $stmt->insert_id : 0;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Insert failed: '.$err]); exit; }

    echo json_encode(['success'=>true, 'ride_request_id'=>$newId]);
    exit;
}

/* AJAX: Set payment method */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'set_payment')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'ride_requests')) { echo json_encode(['success'=>false,'message'=>'ride_requests table not found.']); exit; }

    $pid     = (int)$_SESSION['passenger_id'];
    $ride_id = (int)($_POST['ride_id'] ?? 0);
    $method  = strtolower(trim((string)($_POST['method'] ?? ''))); // 'cash' or 'gcash'

    if ($ride_id <= 0 || !in_array($method, ['cash','gcash'], true)) {
        echo json_encode(['success'=>false,'message'=>'Invalid payment data.']); exit;
    }

    $stmt = $conn->prepare("SELECT id FROM ride_requests WHERE id = ? AND passenger_id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (check): '.$conn->error]); exit; }
    $stmt->bind_param('ii', $ride_id, $pid);
    $stmt->execute();
    $own = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$own) { echo json_encode(['success'=>false,'message'=>'Ride not found for passenger.']); exit; }

    $hasMethod = column_exists($conn, 'ride_requests', 'payment_method');
    $hasPStatus= column_exists($conn, 'ride_requests', 'payment_status');

    if (!$hasMethod && !$hasPStatus) { echo json_encode(['success'=>true, 'updated'=>false, 'method'=>$method]); exit; }

    $sets = []; $params = []; $types = '';
    if ($hasMethod) { $sets[] = "`payment_method` = ?"; $params[] = $method; $types .= 's'; }
    if ($hasPStatus) {
        $pstatus = ($method === 'gcash') ? 'method_selected_gcash' : 'method_selected_cash';
        $sets[] = "`payment_status` = ?"; $params[] = $pstatus; $types .= 's';
    }

    $sql = "UPDATE `ride_requests` SET ".implode(', ', $sets)." WHERE `id` = ? AND `passenger_id` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (update): '.$conn->error]); exit; }
    $types .= 'ii';
    $params[] = $ride_id; $params[] = $pid;
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Update failed: '.$err]); exit; }

    echo json_encode(['success'=>true, 'updated'=>true, 'method'=>$method]);
    exit;
}

/* AJAX: Mark "I Paid" */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'mark_paid')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'ride_requests')) { echo json_encode(['success'=>false,'message'=>'ride_requests table not found.']); exit; }

    $pid     = (int)$_SESSION['passenger_id'];
    $ride_id = (int)($_POST['ride_id'] ?? 0);

    if ($ride_id <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid ride id.']); exit; }

    $stmt = $conn->prepare("SELECT id FROM ride_requests WHERE id = ? AND passenger_id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (check): '.$conn->error]); exit; }
    $stmt->bind_param('ii', $ride_id, $pid);
    $stmt->execute();
    $own = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$own) { echo json_encode(['success'=>false,'message'=>'Ride not found for passenger.']); exit; }

    $hasPStatus  = column_exists($conn, 'ride_requests', 'payment_status');
    $hasPPaid    = column_exists($conn, 'ride_requests', 'passenger_paid');
    $hasPaidAt   = column_exists($conn, 'ride_requests', 'paid_at');

    $sets = []; $params = []; $types = '';
    if ($hasPStatus) { $sets[] = "`payment_status` = ?"; $params[] = 'paid_pending_confirmation'; $types .= 's'; }
    if ($hasPPaid)   { $sets[] = "`passenger_paid` = ?"; $params[] = 1; $types .= 'i'; }
    if ($hasPaidAt)  { $sets[] = "`paid_at` = NOW()"; }

    if (empty($sets)) { echo json_encode(['success'=>true, 'updated'=>false]); exit; }

    $sql = "UPDATE `ride_requests` SET ".implode(', ', $sets)." WHERE `id` = ? AND `passenger_id` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (update): '.$conn->error]); exit; }
    $types .= 'ii';
    $params[] = $ride_id; $params[] = $pid;
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Update failed: '.$err]); exit; }

    echo json_encode(['success'=>true, 'updated'=>true]);
    exit;
}

/* AJAX: Cancel ride */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'cancel_ride')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'ride_requests')) { echo json_encode(['success'=>false,'message'=>'ride_requests table not found.']); exit; }

    $pid     = (int)$_SESSION['passenger_id'];
    $ride_id = (int)($_POST['ride_id'] ?? 0);

    if ($ride_id <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid ride id.']); exit; }

    $stmt = $conn->prepare("SELECT status FROM ride_requests WHERE id = ? AND passenger_id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (check): '.$conn->error]); exit; }
    $stmt->bind_param('ii', $ride_id, $pid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) { echo json_encode(['success'=>false,'message'=>'Ride not found for passenger.']); exit; }

    $status = strtolower(trim((string)$row['status']));
    if (!in_array($status, ['pending','accepted'], true)) {
        echo json_encode(['success'=>false,'message'=>'Only pending or accepted rides can be cancelled.']); exit;
    }

    $hasCancelledAt = column_exists($conn, 'ride_requests', 'cancelled_at');
    $hasUpdatedAt   = column_exists($conn, 'ride_requests', 'updated_at');

    $sql = "UPDATE `ride_requests` SET `status` = 'cancelled'"
         . ($hasCancelledAt ? ", `cancelled_at` = NOW()" : "")
         . ($hasUpdatedAt ? ", `updated_at` = NOW()" : "")
         . " WHERE `id` = ? AND `passenger_id` = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (cancel): '.$conn->error]); exit; }
    $stmt->bind_param('ii', $ride_id, $pid);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Cancel failed: '.$err]); exit; }

    echo json_encode(['success'=>true, 'cancelled'=>true]);
    exit;
}

/* AJAX: Local ride history fallback */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['action'] ?? '') === 'get_ride_history')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$conn) { echo json_encode(['success'=>false,'message'=>'Database connection not available.']); exit; }
    if (empty($_SESSION['passenger_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated.']); exit; }
    if (!table_exists($conn, 'ride_requests')) { echo json_encode(['success'=>false,'message'=>'ride_requests table not found.']); exit; }

    $pid = (int)$_SESSION['passenger_id'];

    $hasCompleted = column_exists($conn, 'ride_requests', 'completed_at');
    $hasCancelled = column_exists($conn, 'ride_requests', 'cancelled_at');
    $hasReqTime   = column_exists($conn, 'ride_requests', 'request_time');
    $hasUpdated   = column_exists($conn, 'ride_requests', 'updated_at');

    $dateExpr = "COALESCE(".
        ($hasCompleted ? "r.completed_at, " : "").
        ($hasCancelled ? "r.cancelled_at, " : "").
        ($hasReqTime ? "r.request_time, " : "").
        ($hasUpdated ? "r.updated_at, " : "").
        "NOW()) AS last_time";

    $sql = "SELECT r.id AS ride_request_id, r.pickup_location, r.destination, r.fare, r.status, {$dateExpr}
            FROM ride_requests r
            WHERE r.passenger_id = ?
            ORDER BY last_time DESC, r.id DESC
            LIMIT 200";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Prepare failed (history): '.$conn->error]); exit; }
    $stmt->bind_param('i', $pid);
    $stmt->execute();
    $res = $stmt->get_result();
    $rides = [];
    while ($row = $res->fetch_assoc()) {
        $rides[] = [
            'ride_request_id' => (int)$row['ride_request_id'],
            'pickup_location' => $row['pickup_location'] ?? '',
            'destination'     => $row['destination'] ?? '',
            'fare'            => $row['fare'] ?? '',
            'status'          => $row['status'] ?? '',
            'date'            => $row['last_time'] ?? ''
        ];
    }
    $stmt->close();

    echo json_encode(['success'=>true,'rides'=>$rides]); exit;
}

/* Current ride info and active ride flag */
$currentRideId = 0;
$rideFare = 0.0;
$rideStatus = '';
$driverName = null;
$driverGcashQr = '';
$driverId = null;
$paymentMethod = '';
$paymentStatus = '';
$ride = [];
$hasActiveRide = false;

if (isset($_SESSION['passenger_id']) && is_numeric($_SESSION['passenger_id']) && $conn) {
    $pid = (int)$_SESSION['passenger_id'];
    $hasActiveRide = has_active_ride($conn, $pid);

    $hasMethod = column_exists($conn, 'ride_requests', 'payment_method');
    $hasPStatus= column_exists($conn, 'ride_requests', 'payment_status');

    $select = "SELECT r.id, r.fare, r.status, r.driver_id, d.full_name AS driver_name, r.pickup_location, r.destination, d.gcash_qr";
    $select .= $hasMethod ? ", r.payment_method" : ", '' AS payment_method";
    $select .= $hasPStatus ? ", r.payment_status" : ", '' AS payment_status";
    $select .= " FROM ride_requests r LEFT JOIN drivers d ON r.driver_id = d.driver_id
         WHERE r.passenger_id = ?
           AND r.status IN ('pending','accepted','in_progress')
         ORDER BY r.request_time DESC, r.id DESC
         LIMIT 1";

    $stmt = $conn->prepare($select);
    $stmt->bind_param("i", $_SESSION['passenger_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($ride = $result->fetch_assoc()) {
        $currentRideId   = (int)$ride['id'];
        $rideFare        = (float)$ride['fare'];
        $rideStatus      = (string)$ride['status'];
        $driverId        = $ride['driver_id'] ? (int)$ride['driver_id'] : null;
        $driverName      = $ride['driver_name'] ?? null;
        $driverGcashQr   = $ride['gcash_qr'] ?? '';
        $paymentMethod   = $ride['payment_method'] ?? '';
        $paymentStatus   = $ride['payment_status'] ?? '';
    }
    $stmt->close();
}

/* Resolve passenger profile from session or DB */
$passenger = [
    "username"  => $_SESSION['username'] ?? '',
    "full_name" => $_SESSION['fullname'] ?? '',
    "contact"   => $_SESSION['contact'] ?? '',
    "address"   => $_SESSION['address'] ?? ''
];

if ($conn && isset($_SESSION['passenger_id']) && is_numeric($_SESSION['passenger_id'])) {
    $pid = (int)$_SESSION['passenger_id'];

    $stmt = $conn->prepare("SELECT fullname, contact, address FROM passenger WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $pid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $_SESSION['fullname'] = $row['fullname'] ?? $_SESSION['fullname'] ?? '';
            $_SESSION['contact']  = $row['contact']  ?? $_SESSION['contact'] ?? '';
            $_SESSION['address']  = $row['address']  ?? $_SESSION['address'] ?? '';
            $passenger['full_name'] = $_SESSION['fullname'];
            $passenger['contact']   = $_SESSION['contact'];
            $passenger['address']   = $_SESSION['address'];
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Passenger Dashboard | E-Habal-Habal</title>
  <link rel="stylesheet" href="passenger_dashboard.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.css" />
  <style>
    body { margin: 0; font-family: Arial, sans-serif; background: #f4f6fa; color: #333; }
    header { position: sticky; top: 0; z-index: 5000; background: #0d6efd; color: #fff; padding: 6px 0; }
    .header-content { display: flex; align-items: center; justify-content: space-between; padding: 0 10px; }
    .header-logo { height: 26px; }
    nav { display: flex; gap: 8px; align-items: center; }
    .hamburger-btn { cursor: pointer; background: transparent; border: none; padding: 6px; border-radius: 6px; display: inline-flex; align-items: center; }
    .hamburger-btn:hover { background: rgba(255,255,255,0.15); }
#bookRideModule .modal {
  max-width: 640px;   /* unchanged */
  margin: 0 auto;     /* center horizontally */
}


    #profileDropdown {
      position: fixed; display: none; right: 12px; top: var(--dropdown-top, 60px);
      background: #fff; border: 1px solid #e3e6ee; border-radius: 10px;
      box-shadow: 0 10px 28px rgba(0,0,0,0.18); z-index: 4600;
      min-width: 300px; max-width: 92vw; max-height: 60vh; overflow: auto;
    }
    .dropdown-card { padding: 16px; }
    .profile-row { display:flex; align-items:center; justify-content:space-between; gap:10px; margin:8px 0; }
    .profile-label { color:#666; font-size:12px; }
    .profile-value { font-size:15px; color:#222; flex: 1; }
    .edit-btn { background:#fff; border:1px solid #0d6efd; color:#0d6efd; border-radius:6px; padding:4px 8px; font-size:12px; cursor:pointer; }
    .edit-btn:hover { background:#0d6efd; color:#fff; }
    .profile-input { width:100%; padding:7px 9px; border:1px solid #cfd8dc; border-radius:6px; font-size:14px; }
    .profile-actions { display:none; justify-content:flex-end; gap:8px; margin-top:10px; }
    .link-list { margin-top:14px; border-top:1px solid #e3e6ee; padding-top:10px; font-size:14px; }
    .link-list a { display:block; padding:6px 0; color:#0d6efd; text-decoration:none; }
    .link-list a:hover { text-decoration:underline; }

    .dashboard-shell { display: flex; align-items: flex-start; }
    .dashboard-main { flex: 1 1 auto; padding: 12px; }
    .dashboard-buttons { display: flex; gap: 8px; margin-bottom: 12px; position: relative; z-index: 4500; }
    .dashboard-buttons button { flex: 1; padding: 10px; border-radius: 6px; background: #fff; border: 1px solid #0d6efd; color: #0d6efd; cursor: pointer; }
    .dashboard-buttons button:hover { background: #0d6efd; color: #fff; }
    .dashboard-buttons button:disabled { cursor: not-allowed; opacity: 0.6; }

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



    .module { display: none; }
    .modal { margin-top: 12px; padding: 12px; border: 1px solid #ccc; border-radius: 8px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1); position: relative; z-index: 3000; }
    .modal h2 { margin: 0 0 10px; color: #0d6efd; }
    .modal h3 { margin: 0 0 8px; color: #0d6efd; }
    .modal-buttons { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
    .modal-buttons button { padding: 8px 12px; border: none; border-radius: 6px; background: #0d6efd; color: #fff; cursor: pointer; }
    .modal-buttons button:hover { background: #0b5ed7; }
    #currentRideModule .modal { background:#f8fafc; border:1px solid #e3e6ee; border-radius:12px; padding:20px 18px; max-width:480px; margin:0 auto; }
    #rideHistoryModule .modal { 
  background:#f8fafc; 
  border:1px solid #e3e6ee; 
  border-radius:12px; 
  padding:20px 18px; 
  max-width:300px; 
  margin:0 auto; 
}
#ride-history-list {
  overflow-x: auto;
}

#ride-history-list table {
  font-size: 14px;
}

    #rideHistoryModule .modal {
  max-width: 250px;
}

    #ride-history-list table { width:100%; border-collapse: collapse; }
    #ride-history-list th, #ride-history-list td { padding:8px; border-bottom:1px solid #e3e6ee; text-align:left; }
    #ride-history-list th { background:#e3e6ee; color:#0d6efd; }
    .completed-banner { margin-top:8px; padding:10px; border-radius:8px; background:#e8f5e9; color:#2e7d32; font-weight:600; text-align:center; display:none; }

    /* Overlays */
    #bookConfirmOverlay,
    #paymentOverlay,
    #cancelConfirmOverlay {
      position: fixed; inset: 0; background: rgba(0,0,0,0.45);
      display: none; align-items: center; justify-content: center; z-index: 6000;
    }
    .book-confirm-dialog, .payment-dialog, .cancel-confirm-dialog {
      width: 92vw; max-width: 440px; background: #fff; border-radius: 12px;
      box-shadow: 0 16px 40px rgba(0,0,0,0.25); border: 1px solid #e3e6ee;
      padding: 16px;
    }
    .dialog-title { margin: 0 0 8px; color: #0d6efd; }
    .dialog-row { margin: 6px 0; font-size: 14px; color: #333; }
    .dialog-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
    .btn-secondary { background: #fff; color: #0d6efd; border: 1px solid #0d6efd; border-radius: 6px; padding: 8px 12px; cursor: pointer; }
    .btn-primary { background: #0d6efd; color: #fff; border: 1px solid #0d6efd; border-radius: 6px; padding: 8px 12px; cursor: pointer; }
    .btn-primary:hover { background: #0b5ed7; }

    .payment-methods { display:flex; gap:12px; align-items:center; }
    .payment-methods label { display:flex; align-items:center; gap:6px; }
    .qr-wrap { margin-top:10px; text-align:center; }
    .qr-wrap img { max-width: 240px; width: 100%; border:1px solid #e3e6ee; border-radius:10px; }
    .qr-hint { font-size: 12px; color:#555; margin-top:6px; }

    .leaflet-routing-container { display:none !important; }

    /* 📱 Mobile-only button sizing fix */
@media (max-width: 480px) {
  .dashboard-buttons {
    gap: 6px;
  }

  .dashboard-buttons button {
    padding: 8px 6px;      /* smaller height */
    font-size: 13px;       /* smaller text */
    border-radius: 6px;
  }
}

  </style>
</head>
<body>
<header>
  <div class="header-content">
    <img src="motor_logo.png" alt="E-Habal-Habal" class="header-logo">
    <nav>
      <button id="hamburgerBtn" class="hamburger-btn" aria-label="Profile">
        <svg width="24" height="24" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
          <rect y="6" width="28" height="3.5" rx="1.75" fill="#fff"/>
          <rect y="12" width="28" height="3.5" rx="1.75" fill="#fff"/>
          <rect y="18" width="28" height="3.5" rx="1.75" fill="#fff"/>
        </svg>
      </button>
    </nav>
  </div>
</header>

<aside id="profileDropdown">
  <div class="dropdown-card">
    <h3 style="margin:0 0 10px 0; color:#0d6efd;">Profile</h3>

    <div class="profile-label">Full Name</div>
    <div class="profile-row">
      <div class="profile-value" id="val-full_name"><?php echo htmlspecialchars($passenger['full_name']); ?></div>
      <button class="edit-btn" data-field="full_name" title="Edit name">✎</button>
    </div>

    <div class="profile-label">Contact</div>
    <div class="profile-row">
      <div class="profile-value" id="val-contact"><?php echo htmlspecialchars($passenger['contact']); ?></div>
      <button class="edit-btn" data-field="contact" title="Edit contact">✎</button>
    </div>

    <div class="profile-label">Address</div>
    <div class="profile-row">
      <div class="profile-value" id="val-address"><?php echo htmlspecialchars($passenger['address']); ?></div>
      <button class="edit-btn" data-field="address" title="Edit address">✎</button>
    </div>

    <div class="profile-actions" id="profileActions">
      <button id="saveProfileBtn" class="edit-btn" style="background:#0d6efd;color:#fff;border-color:#0d6efd;">Save changes</button>
      <button id="cancelProfileBtn" class="edit-btn">Cancel</button>
    </div>

    <div class="link-list">
      <a href="help.php">Help</a>
      <a href="contact.php">Contact</a>
      <a href="about.php">About</a>
      <a href="logout.php">Logout</a>
    </div>
  </div>
</aside>

<div class="dashboard-shell">
  <div class="dashboard-main">
    <div class="dashboard-buttons">
      <button id="bookRideBtn" type="button" <?php echo $hasActiveRide ? 'disabled' : ''; ?>>Book a Ride</button>
      <button id="currentRideBtn" type="button">Current Ride</button>
      <button id="rideHistoryBtn" type="button">Ride History</button>
    </div>

    <div id="currentRideModule" class="module" style="display:block;">
      <div class="modal">
        <h2>Current Ride</h2>
        <?php if ($currentRideId): ?>
          <div style="margin-bottom:16px;">
            <strong>Ride ID:</strong> <?= $currentRideId ?><br>
            <strong>Pickup:</strong> <?= htmlspecialchars($ride['pickup_location'] ?? '') ?><br>
            <strong>Destination:</strong> <?= htmlspecialchars($ride['destination'] ?? '') ?><br>
            <strong>Fare:</strong> ₱<?= number_format($rideFare,2) ?><br>
            <strong>Status:</strong> <span id="current-ride-status"><?= htmlspecialchars($rideStatus) ?></span><br>
          </div>
          <div id="completedBanner" class="completed-banner">Ride completed. Thank you!</div>
        <?php else: ?>
          <div id="no-current-ride">No current ride.</div>
        <?php endif; ?>
        <div class="modal-buttons">
          <button id="refreshCurrentRideBtn" type="button">Refresh</button>
          <?php if (in_array(strtolower($rideStatus), ['pending','accepted'], true)): ?>
            <button id="cancelRideBtn" type="button">Cancel Ride</button>
          <?php endif; ?>
          <?php
            $alreadyChosenStatuses = ['paid_pending_confirmation','payment_confirmed','method_selected_cash','method_selected_gcash'];
            $shouldShowPayment = (in_array(strtolower($rideStatus), ['accepted','in_progress'], true))
              && (empty($paymentMethod) && !in_array($paymentStatus, $alreadyChosenStatuses, true));
          ?>
          <button id="choosePaymentBtn" type="button" style="<?php echo ($shouldShowPayment ? '' : 'display:none;'); ?>">Choose Payment</button>
        </div>
        <div id="paymentInlineNote" style="margin-top:8px;color:#0d6efd;font-size:13px;">
          <?php if ($paymentStatus === 'paid_pending_confirmation'): ?>
            Payment selected<?= $paymentMethod ? " ({$paymentMethod})" : "" ?> — waiting for driver to confirm payment.
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div id="bookRideModule" class="module" style="display:none;">
      <div class="modal">
        <h2>Book a Ride</h2>
        <?php if ($hasActiveRide): ?>
          <div style="padding:10px; border:1px solid #e3e6ee; border-radius:8px; background:#fff3cd; color:#7a5a00; margin-bottom:10px;">
            You already have an active ride. Please complete or cancel it before booking a new one.
          </div>
        <?php endif; ?>
        <form id="bookRideForm">
          <label for="pickup">Pickup Location:</label>
          <select id="pickup" name="pickup" <?php echo $hasActiveRide ? 'disabled' : ''; ?>>
            <option value="">Select pickup</option>
            <option value="pili">Pili</option>
            <option value="linaban">Linaban</option>
            <option value="guintas">Guintas</option>
          </select>
          <label for="destination">Destination:</label>
          <select id="destination" name="destination" <?php echo $hasActiveRide ? 'disabled' : ''; ?>>
            <option value="">Select destination</option>
            <option value="pili">Pili</option>
            <option value="linaban">Linaban</option>
            <option value="guintas">Guintas</option>
          </select>
          <div class="modal-buttons">
            <button type="button" id="calculateFareBtn" <?php echo $hasActiveRide ? 'disabled' : ''; ?>>Calculate Fare</button>
            <button type="button" id="bookNowBtn" <?php echo $hasActiveRide ? 'disabled' : ''; ?>>Book Now</button>
          </div>
          <div id="fareResult" style="margin-top:6px;color:#0d6efd;font-weight:600;"></div>
        </form>
      </div>
    </div>

    <div id="rideHistoryModule" class="module" style="display:none;">
      <div class="modal">
        <h3>Ride History</h3>
        <div class="modal-buttons" style="margin-bottom:8px;">
          <button id="refreshRideHistoryBtn" type="button">Refresh History</button>
        </div>
        <div id="ride-history-list"></div>
        <div id="ride-history-pagination"></div>
      </div>
    </div>

    <div class="service-area-map">
      <div id="map" class="modal"></div>
      <div class="hint">Core zones: Pili, Linaban, Guintas</div>
      <div class="hint">Driver activity (live when the ride is in progress)</div>
    </div>
  </div>
</div>

<!-- Booking confirmation dialog -->
<div id="bookConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="bookConfirmTitle">
  <div class="book-confirm-dialog">
    <h3 id="bookConfirmTitle" class="dialog-title">Confirm Ride</h3>
    <div class="dialog-row"><strong>Pickup:</strong> <span id="confirmPickup"></span></div>
    <div class="dialog-row"><strong>Destination:</strong> <span id="confirmDestination"></span></div>
    <div class="dialog-row"><strong>Estimated Fare:</strong> <span id="confirmFare"></span></div>
    <div class="dialog-actions">
      <button type="button" class="btn-secondary" id="cancelConfirmBtn">Cancel</button>
      <button type="button" class="btn-primary" id="confirmBookingBtn">Confirm booking</button>
    </div>
  </div>
</div>

<!-- Cancel confirmation dialog -->
<div id="cancelConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="cancelConfirmTitle">
  <div class="cancel-confirm-dialog">
    <h3 id="cancelConfirmTitle" class="dialog-title">Cancel Ride</h3>
    <div class="dialog-row">Are you sure you want to cancel this ride? This action cannot be undone.</div>
    <div class="dialog-actions">
      <button type="button" class="btn-secondary" id="cancelCancelBtn">Keep Ride</button>
      <button type="button" class="btn-primary" id="confirmCancelBtn">Yes, Cancel</button>
    </div>
  </div>
</div>

<!-- Payment option dialog -->
<div id="paymentOverlay" role="dialog" aria-modal="true" aria-labelledby="paymentDialogTitle">
  <div class="payment-dialog">
    <h3 id="paymentDialogTitle" class="dialog-title">Choose Payment Option</h3>
    <div class="payment-row payment-methods">
      <label><input type="radio" name="payMethod" value="cash"> Pay Cash</label>
      <label><input type="radio" name="payMethod" value="gcash"> Pay GCash</label>
    </div>
    <div id="gcashQrBlock" class="qr-wrap" style="display:none;">
      <img id="driverGcashQrImg" alt="Driver GCash QR"/>
      <div class="qr-hint">Scan the QR to pay your driver.</div>
    </div>
    <div class="dialog-actions" style="justify-content: flex-end;">
      <button type="button" class="btn-secondary" id="closePaymentBtn">Close</button>
      <button type="button" class="btn-primary" id="iPaidBtn">I Paid</button>
    </div>
  </div>
</div>

<footer style="text-align:center; padding:12px; background:#fff; border-top:1px solid #ccc; margin-top:16px;">
  &copy; 2026 E-Habal-Habal. All rights reserved.
</footer>

<?php if ($currentRideId && isset($_SESSION['passenger_id'])): ?>
<script>
  window.RIDE_ID = <?= json_encode($currentRideId) ?>;
  window.DRIVER_ID = <?= isset($driverId) ? json_encode($driverId) : 'null' ?>;
</script>
<?php endif; ?>
<script>
  window.PASSENGER_ID    = <?= isset($_SESSION['passenger_id']) ? (int)$_SESSION['passenger_id'] : 'null' ?>;
  window.DRIVER_QR       = <?= json_encode($driverGcashQr) ?>;
  window.PAYMENT_METHOD  = <?= json_encode($paymentMethod) ?>;
  window.PAYMENT_STATUS  = <?= json_encode($paymentStatus) ?>;
  window.HAS_ACTIVE_RIDE = <?= $hasActiveRide ? 'true' : 'false' ?>;
  window.PROFILE = <?= json_encode([
    'full_name' => $passenger['full_name'] ?? '',
    'contact'   => $passenger['contact']   ?? '',
    'address'   => $passenger['address']   ?? '',
  ], JSON_UNESCAPED_UNICODE) ?>;
</script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  /* Dropdown position */
  function setDropdownTop() {
    const header = document.querySelector('header');
    const top = header ? (header.getBoundingClientRect().height + 8) : 60;
    document.documentElement.style.setProperty('--dropdown-top', `${top}px`);
  }
  setDropdownTop();
  window.addEventListener('resize', setDropdownTop);

  /* Hydrate profile */
  function hydrateProfileView() {
    try {
      const p = window.PROFILE || {};
      const map = { 'full_name':'val-full_name', 'contact':'val-contact', 'address':'val-address' };
      for (const k in map) {
        const el = document.getElementById(map[k]);
        if (!el) continue;
        const inp = el.querySelector('input');
        if (!inp) el.textContent = (p[k] ?? '');
      }
    } catch {}
  }

  /* Hamburger -> show profile */
  const hamburgerBtn = document.getElementById('hamburgerBtn');
  hamburgerBtn?.addEventListener('click', (e)=>{
    e.preventDefault(); e.stopPropagation();
    hydrateProfileView();
    const dd = document.getElementById('profileDropdown');
    if (!dd) return;
    dd.style.display = 'block';
  });
  document.addEventListener('mousedown', (ev)=>{
    const dd = document.getElementById('profileDropdown');
    const btn = document.getElementById('hamburgerBtn');
    if (!dd || dd.style.display !== 'block') return;
    if (!dd.contains(ev.target) && !btn.contains(ev.target)) dd.style.display = 'none';
  });

  /* Profile editing */
  const profileActions = document.getElementById('profileActions');
  const editButtons = document.querySelectorAll('.edit-btn[data-field]');
  const saveBtn = document.getElementById('saveProfileBtn');
  const cancelBtn = document.getElementById('cancelProfileBtn');
  let editState = { full_name:null, contact:null, address:null };

  function beginEdit(field) {
    const valSpan = document.getElementById('val-' + field);
    if (!valSpan) return;
    if (valSpan.querySelector('input')) return;
    const current = valSpan.textContent;
    const inp = document.createElement('input');
    inp.type = 'text'; inp.value = current; inp.className = 'profile-input';
    valSpan.innerHTML = ''; valSpan.appendChild(inp);
    editState[field] = current;
    if (profileActions) profileActions.style.display = 'flex';
  }
  function cancelEdits() {
    ['full_name','contact','address'].forEach(field => {
      const valSpan = document.getElementById('val-' + field);
      if (!valSpan) return;
      const inp = valSpan.querySelector('input');
      if (inp) valSpan.textContent = editState[field] !== null ? editState[field] : inp.value;
      editState[field] = null;
    });
    if (profileActions) profileActions.style.display = 'none';
  }
  async function saveEdits() {
    const payload = new URLSearchParams(); payload.append('action','update_profile');
    let changed = false;
    ['full_name','contact','address'].forEach(field => {
      const valSpan = document.getElementById('val-' + field);
      const inp = valSpan?.querySelector('input');
      if (inp) { payload.append(field, inp.value.trim()); changed = true; }
    });
    if (!changed) { if (profileActions) profileActions.style.display = 'none'; return; }

    try {
      const res = await fetch('passenger_dashboard.php', {
        method: 'POST', headers: { 'Content-Type':'application/x-www-form-urlencoded' },
        credentials: 'include', body: payload.toString()
      });
      const data = await res.json().catch(()=>({success:false}));
      if (data && data.success && data.values) {
        Object.entries(data.values).forEach(([k,v]) => {
          const span = document.getElementById('val-' + k);
          if (span) span.textContent = v || '';
          editState[k] = null;
        });
        window.PROFILE = { ...(window.PROFILE||{}), ...data.values };
        if (profileActions) profileActions.style.display = 'none';
      } else {
        alert((data && data.message) || 'Failed to save changes.');
      }
    } catch {
      alert('Network error while saving.');
    }
  }
  editButtons.forEach(btn => btn.addEventListener('click', () => beginEdit(btn.dataset.field)));
  saveBtn?.addEventListener('click', saveEdits);
  cancelBtn?.addEventListener('click', cancelEdits);

  /* Module switching */
  function showModule(moduleId) {
    ['bookRideModule','currentRideModule','rideHistoryModule'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.style.display = (id === moduleId) ? 'block' : 'none';
    });
    const overlays = ['bookConfirmOverlay','paymentOverlay','cancelConfirmOverlay'];
    overlays.forEach(id => { const el = document.getElementById(id); if (el) el.style.display = 'none'; });
    const dd = document.getElementById('profileDropdown'); if (dd) dd.style.display = 'none';
  }
  document.getElementById('bookRideBtn')?.addEventListener('click', (e)=>{ e.preventDefault(); showModule('bookRideModule'); });
  document.getElementById('currentRideBtn')?.addEventListener('click', (e)=>{ e.preventDefault(); showModule('currentRideModule'); });
  document.getElementById('rideHistoryBtn')?.addEventListener('click', async (e)=>{ e.preventDefault(); showModule('rideHistoryModule'); await loadPassengerHistory(); });

  /* Fare calc + booking (disable if active ride) */
  const pickupSel    = document.getElementById('pickup');
  const destSel      = document.getElementById('destination');
  const fareResultEl = document.getElementById('fareResult');
  const calcBtn      = document.getElementById('calculateFareBtn');
  const bookNowBtn   = document.getElementById('bookNowBtn');
  let lastComputedFare = null;

  function computeFare(pickup, destination) {
    const a = (pickup || '').toLowerCase();
    const b = (destination || '').toLowerCase();
    if (!a || !b) return null;
    if (a === b) return 30;
    const fares = {
      'pili-linaban': 30, 'linaban-pili': 30,
      'pili-guintas': 50, 'guintas-pili': 50,
      'linaban-guintas': 40, 'guintas-linaban': 40
    };
    const key = `${a}-${b}`;
    return fares[key] ?? 50;
  }
  function updateBookButtonState() {
    const p = pickupSel?.value || '';
    const d = destSel?.value || '';
    const disabledByActive = !!window.HAS_ACTIVE_RIDE;
    bookNowBtn.disabled = disabledByActive || !(p && d && lastComputedFare !== null);
    calcBtn.disabled = disabledByActive;
  }
  calcBtn?.addEventListener('click', () => {
    if (window.HAS_ACTIVE_RIDE) return;
    const p = pickupSel?.value || '';
    const d = destSel?.value || '';
    const fare = computeFare(p, d);
    if (fare === null) {
      fareResultEl.textContent = 'Please select both pickup and destination.';
      lastComputedFare = null;
    } else {
      fareResultEl.textContent = `Estimated Fare: ₱${fare.toFixed(0)}`;
      lastComputedFare = fare;
    }
    updateBookButtonState();
  });
  pickupSel?.addEventListener('change', () => { lastComputedFare = null; fareResultEl.textContent = ''; updateBookButtonState(); });
  destSel?.addEventListener('change', () => { lastComputedFare = null; fareResultEl.textContent = ''; updateBookButtonState(); });

  const bookOverlay   = document.getElementById('bookConfirmOverlay');
  const confirmPickup = document.getElementById('confirmPickup');
  const confirmDest   = document.getElementById('confirmDestination');
  const confirmFare   = document.getElementById('confirmFare');
  const cancelCfm     = document.getElementById('cancelConfirmBtn');
  const confirmCfm    = document.getElementById('confirmBookingBtn');

  bookNowBtn?.addEventListener('click', (e)=>{
    e.preventDefault();
    if (window.HAS_ACTIVE_RIDE) { alert('You already have an active ride. Please complete or cancel it first.'); return; }
    if (lastComputedFare === null) { alert('Please calculate fare first.'); return; }
    confirmPickup.textContent = pickupSel.value || '-';
    confirmDest.textContent   = destSel.value || '-';
    confirmFare.textContent   = `₱${lastComputedFare.toFixed(0)}`;
    bookOverlay.style.display = 'flex';
  });
  cancelCfm?.addEventListener('click', (e)=>{ e.preventDefault(); bookOverlay.style.display='none'; });

  async function tryCreateRide(payload) {
    try {
      const res = await fetch('passenger_dashboard.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        credentials: 'include',
        body: new URLSearchParams({ action:'book_ride', ...payload }).toString()
      });
      const data = await res.json();
      if (data && data.success) return { success: true, id: data.ride_request_id || null };
      alert(data && data.message ? data.message : 'Unable to create ride.');
    } catch { alert('Network error while creating ride.'); }
    return { success: false };
  }

  /* Payment: visibility and single-choice enforcement */
  function alreadyChosenPayment() {
    const st = (window.PAYMENT_STATUS || '').toLowerCase();
    return !!(window.PAYMENT_METHOD && window.PAYMENT_METHOD.trim() !== '')
      || ['paid_pending_confirmation','payment_confirmed','method_selected_cash','method_selected_gcash'].includes(st);
  }
  function updatePaymentButtonVisibility(statusTextRaw) {
    const statusText = (statusTextRaw || '').toLowerCase().trim();
    const btn = document.getElementById('choosePaymentBtn');
    if (!btn) return;
    const show = ((statusText === 'accepted' || statusText === 'in_progress') && !alreadyChosenPayment());
    btn.style.display = show ? 'inline-block' : 'none';
  }

  function rebuildCurrentRideCardLocal({rideId, pickup, destination, fare}) {
    const module = document.getElementById('currentRideModule');
    const modal  = module?.querySelector('.modal');
    if (!module || !modal) return;

    modal.querySelector('#no-current-ride')?.remove();
    modal.innerHTML = `
      <h2>Current Ride</h2>
      <div style="margin-bottom:16px;">
        <strong>Ride ID:</strong> ${rideId ? String(rideId) : '-'}<br>
        <strong>Pickup:</strong> ${pickup ? pickup : ''}<br>
        <strong>Destination:</strong> ${destination ? destination : ''}<br>
        <strong>Fare:</strong> ₱${fare != null ? Number(fare).toFixed(0) : ''}<br>
        <strong>Status:</strong> <span id="current-ride-status">pending</span><br>
      </div>
      <div id="completedBanner" class="completed-banner" style="display:none;">Ride completed. Thank you!</div>
      <div class="modal-buttons">
        <button id="refreshCurrentRideBtn" type="button">Refresh</button>
        <button id="cancelRideBtn" type="button">Cancel Ride</button>
        <button id="choosePaymentBtn" type="button" style="display:none;">Choose Payment</button>
      </div>
      <div id="paymentInlineNote" style="margin-top:8px;color:#0d6efd;font-size:13px;"></div>
    `;
    document.getElementById('refreshCurrentRideBtn')?.addEventListener('click', refreshCurrentRide);
    bindCancelRide();
    setupPaymentOptionFlow();
  }

  async function proceedToCurrentRide(p, d, fare, createdId) {
    const status = await fetchCurrentRideStatus();
    showModule('currentRideModule');
    if (status && (status.ride_request_id || status.id)) {
      const sEl = document.getElementById('current-ride-status');
      if (sEl && status.status) sEl.textContent = status.status;
      updatePaymentButtonVisibility(status.status || '');
      const rid = status.ride_request_id || status.id;
      window.RIDE_ID = rid;
      if (window.passengerStartTracking) {
        window.passengerStartTracking(rid);
      }
    } else {
      rebuildCurrentRideCardLocal({ rideId: createdId || null, pickup: p, destination: d, fare });
    }
  }

  confirmCfm?.addEventListener('click', async (e)=>{
    e.preventDefault();
    bookOverlay.style.display = 'none';
    const p = pickupSel.value.trim();
    const d = destSel.value.trim();
    const fare = lastComputedFare;

    const payload = { passenger_id: String(window.PASSENGER_ID || ''), pickup: p, destination: d, fare: String(fare) };
    const result = await tryCreateRide(payload);

    await proceedToCurrentRide(p, d, fare, result.success ? result.id : null);

    if (result.success) {
      window.HAS_ACTIVE_RIDE = true;
      setTimeout(()=>{ try { location.reload(); } catch {} }, 600);
    }
  });

  /* Payment flow */
  function setupPaymentOptionFlow() {
    const chooseBtn = document.getElementById('choosePaymentBtn');
    const overlay   = document.getElementById('paymentOverlay');
    const closeBtn  = document.getElementById('closePaymentBtn');
    const iPaidBtn  = document.getElementById('iPaidBtn');
    const qrBlock   = document.getElementById('gcashQrBlock');
    const qrImg     = document.getElementById('driverGcashQrImg');
    const radios    = document.querySelectorAll('input[name="payMethod"]');
    const inlineNote= document.getElementById('paymentInlineNote');

    if (!chooseBtn || !overlay || !closeBtn || !iPaidBtn || !qrBlock || !qrImg) return;

    chooseBtn.addEventListener('click', (e)=>{
      e.preventDefault();
      if (alreadyChosenPayment()) { alert('Payment method already selected.'); return; }
      radios.forEach(r => r.checked = false);
      qrBlock.style.display = 'none';
      overlay.style.display = 'flex';
    });

    closeBtn.addEventListener('click', (e)=>{ e.preventDefault(); overlay.style.display = 'none'; });

    radios.forEach(r => {
      r.addEventListener('change', () => {
        const method = document.querySelector('input[name="payMethod"]:checked')?.value;
        if (method === 'gcash') {
          const src = (window.DRIVER_QR || '').trim();
          console.log('GCash selected, DRIVER_QR =', src);
          if (src) {
            qrImg.src = src;
            qrImg.style.display = 'block';
            qrBlock.style.display = 'block';
          } else {
            // No QR configured for this driver
            qrImg.removeAttribute('src');
            qrImg.style.display = 'none';
            qrBlock.style.display = 'none';
          }
        } else {
          qrBlock.style.display = 'none';
        }
      });
    });

    async function setMethod(method) {
      const rideId = (window.RIDE_ID && Number.isFinite(+window.RIDE_ID)) ? +window.RIDE_ID : null;
      if (!rideId) return false;
      try {
        const res = await fetch('passenger_dashboard.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          credentials: 'include',
          body: new URLSearchParams({ action:'set_payment', ride_id:String(rideId), method }).toString()
        });
        const data = await res.json().catch(()=>null);
        if (data && data.success) {
          window.PAYMENT_METHOD = method;
          window.PAYMENT_STATUS = (method === 'gcash') ? 'method_selected_gcash' : 'method_selected_cash';
          return true;
        }
      } catch {}
      return false;
    }

    async function markPaid() {
      const rideId = (window.RIDE_ID && Number.isFinite(+window.RIDE_ID)) ? +window.RIDE_ID : null;
      if (!rideId) return false;
      try {
        const res = await fetch('passenger_dashboard.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          credentials: 'include',
          body: new URLSearchParams({ action:'mark_paid', ride_id:String(rideId) }).toString()
        });
        const data = await res.json().catch(()=>null);
        if (data && data.success) {
          window.PAYMENT_STATUS = 'paid_pending_confirmation';
          return true;
        }
      } catch {}
      return false;
    }

    iPaidBtn.addEventListener('click', async (e)=>{
      e.preventDefault();
      let method = document.querySelector('input[name="payMethod"]:checked')?.value;
      if (!method) {
        method = (window.PAYMENT_METHOD || '').toLowerCase();
        if (!method) { alert('Please select a payment method first.'); return; }
      }
      const alreadySet = (window.PAYMENT_METHOD || '').toLowerCase() === method && ['method_selected_cash','method_selected_gcash','paid_pending_confirmation','payment_confirmed'].includes((window.PAYMENT_STATUS||'').toLowerCase());
      if (!alreadySet) {
        const okSet = await setMethod(method);
        if (!okSet) { alert('Unable to set payment method.'); return; }
      }
      const okPaid = await markPaid();
      if (!okPaid) { alert('Unable to mark as paid.'); return; }
      overlay.style.display = 'none';
      const choose = document.getElementById('choosePaymentBtn');
      if (choose) choose.style.display = 'none';
      if (inlineNote) inlineNote.textContent = `Payment selected (${method}) — waiting for driver to confirm payment.`;
    });
  }

  /* History loader with local fallback and refresh */
  let RIDE_HISTORY_DATA = [];
  let RIDE_HISTORY_PAGE = 1;
  const RIDE_HISTORY_PAGE_SIZE = 10;

  function renderRideHistoryPage(page) {
    const list  = document.getElementById('ride-history-list');
    const pager = document.getElementById('ride-history-pagination');
    if (!list || !pager) return;

    const total = RIDE_HISTORY_DATA.length;
    const totalPages = Math.max(1, Math.ceil(total / RIDE_HISTORY_PAGE_SIZE));
    RIDE_HISTORY_PAGE = Math.min(Math.max(1, page), totalPages);

    const start = (RIDE_HISTORY_PAGE - 1) * RIDE_HISTORY_PAGE_SIZE;
    const slice = RIDE_HISTORY_DATA.slice(start, start + RIDE_HISTORY_PAGE_SIZE);

    if (!slice.length) {
      list.innerHTML = 'No ride history found.';
      pager.innerHTML = '';
      return;
    }

    const rows = slice.map(r => `<tr>
      <td>${r.ride_request_id || r.id}</td>
      <td>${r.pickup_location || ''}</td>
      <td>${r.destination || ''}</td>
      <td>₱${r.fare || ''}</td>
      <td>${r.status || ''}</td>
      <td>${r.date || r.completed_at || ''}</td>
    </tr>`).join('');

    list.innerHTML = `<table>
      <thead><tr><th>ID</th><th>Pickup</th><th>Destination</th><th>Fare</th><th>Status</th><th>Date</th></tr></thead>
      <tbody>${rows}</tbody>
    </table>`;

    const prevDisabled = RIDE_HISTORY_PAGE <= 1 ? 'disabled' : '';
    const nextDisabled = RIDE_HISTORY_PAGE >= totalPages ? 'disabled' : '';

    pager.innerHTML = `
      <button class="page-btn" ${prevDisabled} id="ride-prev">Prev</button>
      <span class="page-indicator">Page ${RIDE_HISTORY_PAGE} of ${totalPages}</span>
      <button class="page-btn" ${nextDisabled} id="ride-next">Next</button>
    `;
    document.getElementById('ride-prev')?.addEventListener('click', () => renderRideHistoryPage(RIDE_HISTORY_PAGE - 1));
    document.getElementById('ride-next')?.addEventListener('click', () => renderRideHistoryPage(RIDE_HISTORY_PAGE + 1));
  }

  async function loadPassengerHistory() {
    const list  = document.getElementById('ride-history-list');
    const pager = document.getElementById('ride-history-pagination');
    if (!list || !pager) return;
    list.innerHTML = 'Loading...';
    pager.innerHTML = '';

    // Local fallback first
    try {
      const resLocal = await fetch(`passenger_dashboard.php?action=get_ride_history&t=${Date.now()}`, { cache:'no-store', credentials:'include' });
      const dataLocal = await resLocal.json();
      if (dataLocal && dataLocal.success && Array.isArray(dataLocal.rides)) {
        RIDE_HISTORY_DATA = dataLocal.rides;
        renderRideHistoryPage(1);
        return;
      }
    } catch {}

    const pid = window.PASSENGER_ID || 0;
    const urls = [
      `/habal/api/get_ride_history_passenger.php?passenger_id=${encodeURIComponent(pid)}&t=${Date.now()}`,
      `/habal/api/get_ride_history.php?type=passenger&passenger_id=${encodeURIComponent(pid)}&t=${Date.now()}`
    ];
    for (const u of urls) {
      try {
        const res = await fetch(u, { cache:'no-store', credentials:'include' });
        const ct = res.headers.get('content-type') || '';
        const data = ct.includes('application/json') ? await res.json() : JSON.parse(await res.text());
        if (data && data.success && Array.isArray(data.rides)) {
          RIDE_HISTORY_DATA = data.rides;
          renderRideHistoryPage(1);
          return;
        }
      } catch {}
    }
    list.innerHTML = '<span style="color:#c62828;">Unable to load ride history.</span>';
  }

  document.getElementById('refreshRideHistoryBtn')?.addEventListener('click', async (e) => {
    e.preventDefault();
    await loadPassengerHistory();
  });

  /* Live tracking */
  const DRIVER_ICON_URL = 'assets/motor.svg';
  const PASSENGER_ICON_URL = 'assets/pin.svg';

  let MAP, router;
  let driverMarker    = null;
  let passengerMarker = null;
  let routeLine       = null;
  let connectLine     = null;

  let lastDriverLL    = null;
  let lastPassengerLL = null;
  let lastRouteAt     = 0;

  let geoWatchId      = null;   // passenger browser watch
  let trackTimer      = null;   // polling timer
  let trackingRideId  = null;
  let completedTimer  = null;

  const ROUTE_MIN_INTERVAL_MS = 4000;
  const DRIVER_MOVE_THRESHOLD = 5;  // meters
  const PASS_MOVE_THRESHOLD   = 5;  // meters

  function ensureMap() {
  // If a map object already exists, just return it
  if (MAP) return MAP;

  // If Leaflet has already initialized a map on this element, reuse it
  const el = document.getElementById('map');
  if (!el) return null;

  if (el._leaflet_id != null && L && L.DomUtil && L.DomUtil.get) {
    // Try to find an existing map bound to this container
    try {
      // This is a bit defensive: Leaflet stores maps in L.DomUtil._targets or similar
      // but we don’t need to dig – just grab the _leaflet_id marker and skip creating a new map.
      // We assume your original script has already set MAP, so just return MAP here.
      return MAP;
    } catch (e) {
      // fall through to fresh init if anything goes wrong
    }
  }

  // Only here if no map was created yet
  MAP = L.map(el).setView([10.699, 121.996], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© OpenStreetMap'
  }).addTo(MAP);

  ROUTER = L.Routing.osrmv1({ serviceUrl: 'https://router.project-osrm.org/route/v1' });

  setTimeout(() => {
    try { MAP.invalidateSize(); } catch (e) {}
  }, 400);

  return MAP;
}

  function makeIcon(url, size, anchor) {
    return L.icon({
      iconUrl: url,
      iconSize: size,
      iconAnchor: anchor || [size[0] / 2, size[1] / 2]
    });
  }

  async function fetchCurrentRideStatus() {
    try {
      const res = await fetch(`/habal/api/get_current_ride_passenger.php?t=${Date.now()}`, {
        cache: 'no-store',
        credentials: 'include'
      });
      const ct = res.headers.get('content-type') || '';
      return ct.includes('application/json') ? await res.json() : JSON.parse(await res.text());
    } catch {
      return null;
    }
  }

  async function fetchDriverLocation(rid){
    const urls = [
      `/habal/api/get_driver_location.php?ride_request_id=${encodeURIComponent(rid)}&t=${Date.now()}`,
      `/habal/api/driver_location.php?ride_request_id=${encodeURIComponent(rid)}&t=${Date.now()}`
    ];

    for (const u of urls) {
      try {
        const res = await fetch(u, { cache:'no-store', credentials:'include' });
        const ct = res.headers.get('content-type') || '';
        const data = ct.includes('application/json') ? await res.json()
                                                    : JSON.parse(await res.text());
        if (!data || data.success === false) continue;

        let lat = null, lng = null;

        // 1) New get_driver_location.php: {success:true, lat, lng, source:'ride'|'driver'}
        if (typeof data.lat === 'number' && typeof data.lng === 'number') {
          lat = data.lat;
          lng = data.lng;
        }

        // 2) Old/alternate format: {location:{lat,lng}} or {driver_lat, driver_lng}
        if (lat === null || lng === null) {
          if (data.location &&
              typeof data.location.lat === 'number' &&
              typeof data.location.lng === 'number') {
            lat = data.location.lat;
            lng = data.location.lng;
          } else if (typeof data.driver_lat === 'number' &&
                     typeof data.driver_lng === 'number') {
            lat = data.driver_lat;
            lng = data.driver_lng;
          }
        }

        // Passenger location is optional, ignore if not present
        const passenger = (data.passenger &&
                           Number.isFinite(data.passenger.lat) &&
                           Number.isFinite(data.passenger.lng))
          ? data.passenger
          : null;

        if (Number.isFinite(lat) && Number.isFinite(lng)) {
          return { success: true, lat, lng, passenger };
        }
      } catch (e) {
        // ignore and try next URL
      }
    }

    return { success:false };
  }

  async function fetchPassengerLocationFromServer(rid) {
    try {
      const res = await fetch(`/habal/api/get_passenger_location.php?ride_id=${encodeURIComponent(rid)}&t=${Date.now()}`, {
        cache: 'no-store',
        credentials: 'include'
      });
      const ct   = res.headers.get('content-type') || '';
      const data = ct.includes('application/json') ? await res.json() : JSON.parse(await res.text());
      if (data && data.success && data.passenger &&
          Number.isFinite(data.passenger.lat) && Number.isFinite(data.passenger.lng)) {
        return { lat: data.passenger.lat, lng: data.passenger.lng };
      }
    } catch {}
    return null;
  }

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

  function clearLayers() {
    if (!MAP) return;
    try {
      if (driverMarker)    MAP.removeLayer(driverMarker);
      if (passengerMarker) MAP.removeLayer(passengerMarker);
      if (routeLine)       MAP.removeLayer(routeLine);
      if (connectLine)     MAP.removeLayer(connectLine);
    } catch {}
    driverMarker    = null;
    passengerMarker = null;
    routeLine       = null;
    connectLine     = null;
    lastDriverLL    = null;
    lastPassengerLL = null;
  }

  async function drawRoadBetween(driverLL, passengerLL) {
    if (!router || !MAP || !driverLL || !passengerLL) return;

    const now = Date.now();
    if ((now - lastRouteAt) < ROUTE_MIN_INTERVAL_MS && routeLine) {
      // cheap straight line update
      try {
        const pts = [
          L.latLng(driverLL.lat, driverLL.lng),
          L.latLng(passengerLL.lat, passengerLL.lng)
        ];
        if (!connectLine) {
          connectLine = L.polyline(pts, {
            color: 'green', weight: 2, dashArray: '4,6', opacity: 0.25
          }).addTo(MAP);
        } else {
          connectLine.setLatLngs(pts);
        }
      } catch {}
      return;
    }

    return new Promise(resolve => {
      router.route(
        [
          L.Routing.waypoint(L.latLng(driverLL.lat, driverLL.lng)),
          L.Routing.waypoint(L.latLng(passengerLL.lat, passengerLL.lng))
        ],
        (err, routes) => {
          if (err || !routes || !routes[0]) {
            // fallback: straight line
            try {
              const pts = [
                L.latLng(driverLL.lat, driverLL.lng),
                L.latLng(passengerLL.lat, passengerLL.lng)
              ];
              if (routeLine) { MAP.removeLayer(routeLine); routeLine = null; }
              if (!connectLine) {
                connectLine = L.polyline(pts, {
                  color: 'green', weight: 3, dashArray: '6,8', opacity: 0.7
                }).addTo(MAP);
              } else {
                connectLine.setLatLngs(pts);
              }
            } catch {}
            return resolve(false);
          }

          try {
            const latlngs = routes[0].coordinates.map(c => L.latLng(c.lat, c.lng));
            if (!routeLine) {
              routeLine = L.polyline(latlngs, { color: 'green', weight: 4, opacity: 0.9 }).addTo(MAP);
            } else {
              routeLine.setLatLngs(latlngs);
            }

            const pts = [
              L.latLng(driverLL.lat, driverLL.lng),
              L.latLng(passengerLL.lat, passengerLL.lng)
            ];
            if (!connectLine) {
              connectLine = L.polyline(pts, {
                color: 'green', weight: 2, dashArray: '4,6', opacity: 0.2
              }).addTo(MAP);
            } else {
              connectLine.setLatLngs(pts);
            }
          } catch {}
          lastRouteAt = Date.now();
          resolve(true);
        }
      );
    });
  }

  // --------- Passenger geolocation + update to server ----------
  function ensurePassengerWatch() {
    if (!('geolocation' in navigator)) return;
    if (geoWatchId !== null) return;

    ensureMap();
    const icon = makeIcon(PASSENGER_ICON_URL, [36, 36], [18, 36]);

    geoWatchId = navigator.geolocation.watchPosition(
      pos => {
        const ll = { lat: pos.coords.latitude, lng: pos.coords.longitude };

        ensureMap();
        if (!passengerMarker) {
          passengerMarker = L.marker([ll.lat, ll.lng], { icon })
            .addTo(MAP)
            .bindTooltip("You're here", { permanent: true, direction: 'top', offset: [0, -8] });
        } else {
          passengerMarker.setLatLng([ll.lat, ll.lng]);
        }

        if (!lastPassengerLL) {
          try { MAP.setView([ll.lat, ll.lng], Math.max(15, MAP.getZoom())); } catch {}
        }

        // Save passenger location so driver can track
        if (trackingRideId) {
          fetch('/habal/api/passenger_update_location.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({
              ride_id: trackingRideId,
              lat    : ll.lat,
              lng    : ll.lng
            })
          }).catch(() => {});
        }

        // If driver marker exists, maybe update route
        if (driverMarker) {
          const moved = lastPassengerLL ? haversine(lastPassengerLL, ll) : Infinity;
          if (moved > PASS_MOVE_THRESHOLD) {
            drawRoadBetween(
              { lat: driverMarker.getLatLng().lat, lng: driverMarker.getLatLng().lng },
              ll
            );
          }
        }

        lastPassengerLL = ll;
      },
      err => { console.warn('Passenger geolocation error:', err); },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 3000 }
    );
  }

  function stopPassengerWatch() {
    if (geoWatchId !== null) {
      try { navigator.geolocation.clearWatch(geoWatchId); } catch {}
      geoWatchId = null;
    }
  }

  function stopAllTracking() {
    if (trackTimer) {
      clearInterval(trackTimer);
      trackTimer = null;
    }
    stopPassengerWatch();
    clearLayers();
    trackingRideId = null;
  }

  // --------- Master tracking loop ----------
  async function startTracking(rideId) {
    ensureMap();
    trackingRideId = Number(rideId) || 0;
    if (!trackingRideId) return;

    clearLayers();
    ensurePassengerWatch();

    const intervalMs = 2000;

    async function tick() {
      try {
        const status = await fetchCurrentRideStatus();
        const sEl    = document.getElementById('current-ride-status');

        if (status && status.status && sEl) {
          sEl.textContent = status.status;
        }
        if (status && status.status) {
          updatePaymentButtonVisibility(status.status);
        }

        // Only hard-stop tracking when backend explicitly reports completed.
        if (status && status.status === 'completed') {
          stopAllTracking();
          const banner = document.getElementById('completedBanner');
          if (banner) {
            banner.style.display = 'block';
            if (completedTimer) clearTimeout(completedTimer);
            completedTimer = setTimeout(async () => {
              banner.style.display = 'none';
              showModule('rideHistoryModule');
              await loadPassengerHistory();
            }, 30000);
          }
          return;
        }

        // DRIVER location (always attempt while trackingRideId is set,
        // even if status API is flaky)
        const dLoc = await fetchDriverLocation(trackingRideId);
        if (dLoc && dLoc.success) {
          const dLL   = { lat: dLoc.lat, lng: dLoc.lng };
          const dIcon = makeIcon(DRIVER_ICON_URL, [40, 40], [20, 20]);
          ensureMap();

          if (!driverMarker) {
            driverMarker = L.marker([dLL.lat, dLL.lng], { icon: dIcon })
              .addTo(MAP)
              .bindTooltip("Driver", { permanent: false, direction: 'top', offset: [0, -4] });
          } else {
            const moved = lastDriverLL ? haversine(lastDriverLL, dLL) : Infinity;
            if (moved > DRIVER_MOVE_THRESHOLD) {
              driverMarker.setLatLng([dLL.lat, dLL.lng]);
            }
          }
          lastDriverLL = dLL;
        }

        // Ensure we have passenger marker (fallback from server if browser geo missing)
        if (!passengerMarker || !lastPassengerLL) {
          const pSrv = await fetchPassengerLocationFromServer(trackingRideId);
          if (pSrv) {
            const pIcon = makeIcon(PASSENGER_ICON_URL, [36, 36], [18, 36]);
            ensureMap();
            if (!passengerMarker) {
              passengerMarker = L.marker([pSrv.lat, pSrv.lng], { icon: pIcon })
                .addTo(MAP)
                .bindTooltip("You're here", { permanent: true, direction: 'top', offset: [0, -8] });
            } else {
              passengerMarker.setLatLng([pSrv.lat, pSrv.lng]);
            }
            lastPassengerLL = { lat: pSrv.lat, lng: pSrv.lng };
          }
        }

        // Fit bounds and draw route if both exist
        if (driverMarker && passengerMarker) {
          try {
            const group = L.featureGroup([driverMarker, passengerMarker]);
            MAP.fitBounds(group.getBounds().pad(0.25), { animate: true, duration: 0.4 });
          } catch {}
          await drawRoadBetween(
            { lat: driverMarker.getLatLng().lat,    lng: driverMarker.getLatLng().lng },
            { lat: passengerMarker.getLatLng().lat, lng: passengerMarker.getLatLng().lng }
          );
        }
      } catch (e) {
        console.warn('Passenger tracking tick error:', e);
      }
    }

    if (trackTimer) clearInterval(trackTimer);
    await tick();
    trackTimer = setInterval(tick, intervalMs);
  }
  // expose to other JS in this file (refreshCurrentRide / proceedToCurrentRide)
  window.passengerStartTracking = startTracking;
  window.passengerStopTracking  = stopAllTracking;
  /* Refresh current ride handler - comprehensive refresh (unchanged except for startTracking call) */
  async function refreshCurrentRide(e) {
    if (e) e.preventDefault();
    const module = document.getElementById('currentRideModule');
    const modal  = module?.querySelector('.modal');
    if (!module || !modal) return;

    try {
      const status = await fetchCurrentRideStatus();
      // If the status API failed (500, network error, host blocked),
      // do NOT clear the current ride/QR info. Just annotate the UI
      // and keep using the PHP-provided values so QR still works.
      if (!status) {
        const sEl = document.getElementById('current-ride-status');
        if (sEl) {
          const cur = sEl.textContent || 'unknown';
          if (!cur.includes('status unavailable')) {
            sEl.textContent = cur + ' (status unavailable)';
          }
        }
        return;
      }

      if (!status.success || status.status === 'none' || !status.ride_request_id) {
        modal.innerHTML = `
          <h2>Current Ride</h2>
          <div id="no-current-ride">No current ride.</div>
          <div class="modal-buttons">
            <button id="refreshCurrentRideBtn" type="button">Refresh</button>
          </div>
        `;
        document.getElementById('refreshCurrentRideBtn')?.addEventListener('click', refreshCurrentRide);
        window.RIDE_ID       = null;
        window.DRIVER_ID     = null;
        window.PAYMENT_METHOD= '';
        window.PAYMENT_STATUS= '';
        window.DRIVER_QR     = '';
        stopAllTracking();
        return;
      }

      window.RIDE_ID       = status.ride_request_id || status.id || null;
      window.DRIVER_ID     = status.driver?.id || null;
      window.PAYMENT_METHOD= status.payment_method || '';
      window.PAYMENT_STATUS= status.payment_status || '';
      // Prefer the raw path coming from DB (same as driver_profile.php
      // uses for its preview), and fall back to absolute URL if needed.
      window.DRIVER_QR     = status.gcash?.qr_raw || status.gcash?.qr_url || window.DRIVER_QR || '';

      const rideId        = status.ride_request_id || status.id || '-';
      const pickup        = status.pickup_location || '';
      const destination   = status.destination || '';
      const fare          = status.fare != null ? Number(status.fare).toFixed(2) : '';
      const rideStatus    = status.status || 'pending';
      const driverName    = status.driver?.name || 'Not assigned';
      const paymentMethod = status.payment_method || '';
      const paymentStatus = status.payment_status || '';
      const message       = status.message || '';

      const canCancel = rideStatus === 'pending' || rideStatus === 'accepted';
      const alreadyChosenStatuses = ['paid_pending_confirmation','payment_confirmed','method_selected_cash','method_selected_gcash'];
      const shouldShowPayment = (rideStatus === 'accepted' || rideStatus === 'in_progress') &&
                                 !paymentMethod && !alreadyChosenStatuses.includes(paymentStatus);

      let paymentNote = '';
      if (paymentStatus === 'paid_pending_confirmation') {
        paymentNote = `Payment selected${paymentMethod ? ` (${paymentMethod})` : ''} — waiting for driver to confirm payment.`;
      } else if (paymentMethod && paymentStatus) {
        paymentNote = `Payment method: ${paymentMethod} (${paymentStatus})`;
      } else if (message) {
        paymentNote = message;
      }

      modal.innerHTML = `
        <h2>Current Ride</h2>
        <div style="margin-bottom:16px;">
          <strong>Ride ID:</strong> ${rideId}<br>
          <strong>Pickup:</strong> ${pickup}<br>
          <strong>Destination:</strong> ${destination}<br>
          <strong>Fare:</strong> ₱${fare}<br>
          <strong>Status:</strong> <span id="current-ride-status">${rideStatus}</span><br>
          ${driverName !== 'Not assigned' ? `<strong>Driver:</strong> ${driverName}<br>` : ''}
        </div>
        <div id="completedBanner" class="completed-banner" style="display:${rideStatus === 'completed' ? 'block' : 'none'};">Ride completed. Thank you!</div>
        <div class="modal-buttons">
          <button id="refreshCurrentRideBtn" type="button">Refresh</button>
          ${canCancel ? '<button id="cancelRideBtn" type="button">Cancel Ride</button>' : ''}
          <button id="choosePaymentBtn" type="button" style="display:${shouldShowPayment ? 'inline-block' : 'none'};">Choose Payment</button>
        </div>
        ${paymentNote
          ? `<div id="paymentInlineNote" style="margin-top:8px;color:#0d6efd;font-size:13px;">${paymentNote}</div>`
          : '<div id="paymentInlineNote" style="margin-top:8px;color:#0d6efd;font-size:13px;"></div>'}
      `;

      document.getElementById('refreshCurrentRideBtn')?.addEventListener('click', refreshCurrentRide);
      bindCancelRide();
      setupPaymentOptionFlow();

      // For live map: only trigger startTracking when ride is active,
      // but do NOT auto-stop here for other statuses (to avoid
      // clearing the map when the backend status is briefly pending
      // or inconsistent). Stopping is handled explicitly on
      // completed/"no current ride" paths.
      if (rideStatus === 'accepted' || rideStatus === 'in_progress') {
        if (window.passengerStartTracking) {
          window.passengerStartTracking(window.RIDE_ID);
        }
      }

      if (rideStatus === 'completed') {
        const banner = document.getElementById('completedBanner');
        if (banner) {
          banner.style.display = 'block';
          if (completedTimer) clearTimeout(completedTimer);
          completedTimer = setTimeout(async () => {
            banner.style.display = 'none';
            showModule('rideHistoryModule');
            await loadPassengerHistory();
          }, 30000);
        }
      }
    } catch (err) {
      console.error('Refresh error:', err);
      const sEl = document.getElementById('current-ride-status');
      if (sEl) sEl.textContent = (sEl.textContent || 'unknown') + ' (refresh failed)';
    }
  }
  document.getElementById('refreshCurrentRideBtn')?.addEventListener('click', refreshCurrentRide);

  /* Cancel ride binding (unchanged) */
  function bindCancelRide() {
    const trigger = document.getElementById('cancelRideBtn');
    const overlay = document.getElementById('cancelConfirmOverlay');
    const keepBtn = document.getElementById('cancelCancelBtn');
    const yesBtn  = document.getElementById('confirmCancelBtn');

    if (!trigger || !overlay || !keepBtn || !yesBtn) return;

    trigger.addEventListener('click', (e)=>{
      e.preventDefault();
      overlay.style.display = 'flex';
    });
    keepBtn.addEventListener('click', (e)=>{
      e.preventDefault();
      overlay.style.display = 'none';
    });
    yesBtn.addEventListener('click', async (e)=>{
      e.preventDefault();
      const rideId = (window.RIDE_ID && Number.isFinite(+window.RIDE_ID)) ? +window.RIDE_ID : null;
      if (!rideId) { alert('No current ride to cancel.'); overlay.style.display='none'; return; }
      try {
        const res = await fetch('passenger_dashboard.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          credentials: 'include',
          body: new URLSearchParams({ action:'cancel_ride', ride_id:String(rideId) }).toString()
        });
        const data = await res.json().catch(()=>null);
        overlay.style.display='none';
        if (data && data.success) {
          alert('Ride cancelled.');
          window.HAS_ACTIVE_RIDE = false;
          await refreshCurrentRide();
          showModule('rideHistoryModule');
          await loadPassengerHistory();
        } else {
          alert((data && data.message) || 'Unable to cancel ride.');
        }
      } catch {
        overlay.style.display='none';
        alert('Network error while cancelling.');
      }
    });
  }
  bindCancelRide();

  /* Init: ensure we start tracking when a ride is already active on load */
  (async function init() {
    ensureMap();
    // Start watching passenger location early so pin appears even before driver
    try { ensurePassengerWatch(); } catch (_) {}
    updateBookButtonState();

    const refreshBtn = document.getElementById('refreshCurrentRideBtn');
    if (refreshBtn && !refreshBtn.dataset.bound) {
      refreshBtn.addEventListener('click', refreshCurrentRide);
      refreshBtn.dataset.bound = 'true';
    }

    // Refresh current ride on page load to ensure fresh data
    const status = await fetchCurrentRideStatus();
    if (status && status.success && status.ride_request_id) {
      // Full refresh will update all fields and bindings
      await refreshCurrentRide();

      // Start tracking immediately when there is an active ride
      const rideId = status.ride_request_id || status.id || null;
      if (rideId) {
        window.RIDE_ID = rideId;
        startTracking(rideId);
      }
    } else {
      // No current ride reported by API – still update UI and, if PHP says
      // there is an active ride, fall back to server-provided RIDE_ID.
      const sEl = document.getElementById('current-ride-status');
      if (sEl) updatePaymentButtonVisibility(sEl.textContent || '');
      setupPaymentOptionFlow();

      if (window.HAS_ACTIVE_RIDE && window.RIDE_ID) {
        try { startTracking(window.RIDE_ID); } catch (_) {}
      }
    }
  })();
});
</script>
</body>
</html>

