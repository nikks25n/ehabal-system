<?php
session_start();
require 'dbconnect.php';

// Redirect if not logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Role-based gating
$adminRole = $_SESSION['admin_role'] ?? 'viewer';

$totalRides = $conn->query("SELECT COUNT(*) as cnt FROM ride_requests")->fetch_assoc()['cnt'];
$totalEarnings = $conn->query("SELECT IFNULL(SUM(fare),0) as total FROM ride_requests WHERE status='completed'")->fetch_assoc()['total'];
$activeRides = $conn->query("SELECT COUNT(*) as cnt FROM ride_requests WHERE status='accepted'")->fetch_assoc()['cnt'];

// Monthly system performance (bar chart)
$performanceQuery = $conn->query("
    SELECT MONTH(request_time) as month, COUNT(*) as rides
    FROM ride_requests
    GROUP BY MONTH(request_time)
    ORDER BY MONTH(request_time)
");
$performanceData = [];
while ($row = $performanceQuery->fetch_assoc()) {
    $performanceData[] = $row;
}

// Ride distribution (line chart)
$distributionQuery = $conn->query("
    SELECT status, COUNT(*) as cnt
    FROM ride_requests
    GROUP BY status
");
$distributionData = [];
while ($row = $distributionQuery->fetch_assoc()) {
    $distributionData[$row['status']] = $row['cnt'];
}

// Replace unsafe search/query and add filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? trim($_GET['status']) : '';
$startDate = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$endDate = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

// Payment stats (ride_payments table) for extra cards
$paymentStats = [];
$payRes = $conn->query("SELECT status, COUNT(*) cnt FROM ride_payments GROUP BY status");
if ($payRes) {
  while ($r = $payRes->fetch_assoc()) { $paymentStats[$r['status']] = $r['cnt']; }
}

// Build dynamic WHERE with prepared statement
$where = [];
$params = [];
$types = '';
if ($search !== '') {
  $like = "%$search%";
  $where[] = "(p.fullname LIKE ? OR d.full_name LIKE ? OR r.pickup_location LIKE ? OR r.destination LIKE ?)";
  $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $types .= 'ssss';
}
if ($statusFilter !== '') {
  $where[] = "r.status = ?";
  $params[] = $statusFilter; $types .= 's';
}
if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/',$startDate)) {
  $where[] = "DATE(r.request_time) >= ?";
  $params[] = $startDate; $types .= 's';
}
if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/',$endDate)) {
  $where[] = "DATE(r.request_time) <= ?";
  $params[] = $endDate; $types .= 's';
}
$whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// Pagination
$page = isset($_GET['page']) && ctype_digit($_GET['page']) && (int)$_GET['page']>0 ? (int)$_GET['page'] : 1;
$perPage = 25;
$offset = ($page-1)*$perPage;

// Count total for pagination
$countSql = "SELECT COUNT(*) AS total FROM ride_requests r LEFT JOIN passenger p ON r.passenger_id=p.id LEFT JOIN drivers d ON r.driver_id=d.driver_id $whereSql";
$stmtCount = $conn->prepare($countSql);
if ($stmtCount && $types!==''){ $stmtCount->bind_param($types, ...$params); }
$stmtCount && $stmtCount->execute();
$totalRows = 0; $countRes = $stmtCount? $stmtCount->get_result():false; if($countRes && ($cr=$countRes->fetch_assoc())) $totalRows=(int)$cr['total'];
$stmtCount && $stmtCount->close();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// SQL for rides data
$sql = "SELECT r.id, p.fullname AS passenger, d.full_name AS driver, r.pickup_location, r.destination, r.status, r.fare, r.request_time,
        r.payment_status AS payment_status
        FROM ride_requests r
        LEFT JOIN passenger p ON r.passenger_id = p.id
        LEFT JOIN drivers d ON r.driver_id = d.driver_id
        $whereSql
        ORDER BY r.request_time DESC
        LIMIT $perPage OFFSET $offset";
$stmtRides = $conn->prepare($sql);
if ($stmtRides && $types !== '') { $stmtRides->bind_param($types, ...$params); }
$stmtRides && $stmtRides->execute();
$ridesQuery = $stmtRides ? $stmtRides->get_result() : false;

// Totals that were referenced but not computed
$totalUsers = 0; $totalDrivers = 0;
$uRes = $conn->query("SELECT COUNT(*) c FROM passengers"); if($uRes){ $r=$uRes->fetch_assoc(); $totalUsers=(int)$r['c']; }
$dRes = $conn->query("SELECT COUNT(*) c FROM drivers"); if($dRes){ $r=$dRes->fetch_assoc(); $totalDrivers=(int)$r['c']; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Dashboard</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    body { font-family: Arial, sans-serif; margin: 0; padding: 0; background: #f4f6fb; color: #333; }
    .header { background: #1e3a8a; color: #fff; padding: 15px; text-align: center; position: relative; }
    .header h1 { margin: 0; font-size: 26px; }
    .logout-btn {
        position: absolute; right: 20px; top: 15px;
        background: #2563eb; color: #fff;
        border: none; padding: 8px 15px; border-radius: 6px;
        cursor: pointer; font-weight: bold;
        transition: 0.3s;
    }
    .logout-btn:hover { background: #1d4ed8; }

    .cards { display: grid; grid-template-columns: repeat(5,1fr); gap: 15px; padding: 20px; }
    .card { 
        background: #fff; padding: 20px; border-radius: 10px; 
        box-shadow: 0 2px 6px rgba(0,0,0,0.1); text-align: center;
        border-top: 4px solid #2563eb;
    }
    .card h2 { color: #1e3a8a; margin: 0; font-size: 22px; }
    .card p { margin: 5px 0 0; color: #555; }

    .charts { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding: 20px; }
    .chart-box { 
        background: #fff; padding: 20px; border-radius: 10px; 
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    .chart-box h3 { color: #1e3a8a; margin-bottom: 15px; }

    .table-box { background: #fff; padding: 20px; margin: 20px; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
    .table-box h3 { color: #1e3a8a; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    table, th, td { border: 1px solid #ddd; }
    th, td { padding: 10px; text-align: center; }
    th { background: #2563eb; color: #fff; }
    tr:nth-child(even) { background: #f9fafb; }

    .search-box { margin-bottom: 15px; display: flex; gap: 10px; }
    .search-box input {
        padding: 8px 12px; border: 1px solid #2563eb;
        border-radius: 6px; flex: 1;
    }
    .search-box button {
        padding: 8px 15px; background: #2563eb; color: #fff;
        border: none; border-radius: 6px; cursor: pointer; transition: 0.3s;
    }
    .search-box button:hover { background: #1d4ed8; }

    .status-badge {padding:4px 8px;border-radius:12px;font-size:12px;font-weight:bold;display:inline-block;}
    .status-pending {background:#fff8e1;color:#b58900;border:1px solid #e6d293;}
    .status-accepted {background:#e0f2fe;color:#0369a1;border:1px solid #94d5f7;}
    .status-completed {background:#e7f5e8;color:#1d6f2d;border:1px solid #b9e3c0;}
    .status-cancelled {background:#fde2e2;color:#c13737;border:1px solid #f5b5b5;}
    .status-paid {background:#fff3e0;color:#d97706;border:1px solid #f6ca8b;}
    .status-verified {background:#ecfdf5;color:#047857;border:1px solid #9ae6c7;}
    .filter-bar {display:flex;gap:10px;flex-wrap:wrap;margin-bottom:10px;}
    .filter-bar input, .filter-bar select {padding:6px 10px;border:1px solid #2563eb;border-radius:6px;}
    .export-btn {background:#059669;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-weight:600;}
    .export-btn:hover {background:#047857;}
    .refresh-note {font-size:12px;color:#555;margin-left:8px;}

    .payment-badge {padding:2px 6px;border-radius:10px;font-size:11px;margin-left:4px;display:inline-block;}
    .payment-paid {background:#fff3e0;color:#b45309;border:1px solid #f6ca8b;}
    .payment-verified {background:#ecfdf5;color:#047857;border:1px solid #9ae6c7;}
    .payment-pending {background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;}

    .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.55);display:none;align-items:center;justify-content:center;z-index:1000;}
    .modal-box{background:#fff;width:360px;max-width:90%;padding:18px 20px;border-radius:12px;box-shadow:0 6px 20px rgba(0,0,0,0.25);position:relative;font-size:14px;}
    .modal-box h4{margin:0 0 8px;font-size:16px;color:#1e3a8a;}
    .modal-close{position:absolute;top:6px;right:10px;background:#ef4444;color:#fff;border:none;border-radius:50%;width:26px;height:26px;cursor:pointer;font-weight:bold;}

    .pagination{display:flex;gap:6px;flex-wrap:wrap;margin:12px 0;}
    .pagination a{padding:6px 10px;background:#2563eb;color:#fff;text-decoration:none;border-radius:6px;font-size:13px;}
    .pagination a.active{background:#1d4ed8;font-weight:bold;}
    .pagination a.disabled{background:#94a3b8;pointer-events:none;}

    .force-cancel-btn{background:#dc2626;color:#fff;border:none;padding:5px 8px;border-radius:6px;font-size:12px;cursor:pointer;}
    .force-cancel-btn:hover{background:#b91c1c;}

    .admin-actions { margin: 20px; padding: 20px; background: #fff; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
    .admin-actions h3 { color: #1e3a8a; margin-bottom: 15px; }
    .admin-actions label { font-weight: bold; margin-right: 10px; }
    .admin-actions input { padding: 8px 12px; border: 1px solid #2563eb; border-radius: 6px; width: 100px; }
    .admin-actions button { padding: 8px 15px; background: #2563eb; color: #fff; border: none; border-radius: 6px; cursor: pointer; transition: 0.3s; }
    .admin-actions button:hover { background: #1d4ed8; }
  </style>
</head>
<body>
  <div class="header">
    <h1>Admin Dashboard</h1>
    <form method="post" action="logout.php" style="display:inline;">
      <button class="logout-btn">Logout</button>
    </form>
    <a href="admin/admin_maintenance.php" style="position:absolute;left:20px;bottom:10px;background:#2563eb;color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;">Maintenance</a>
    <div style="position:absolute;left:20px;top:15px;background:#334155;color:#fff;padding:6px 10px;border-radius:6px;font-size:12px;">Role: <?= htmlspecialchars($adminRole) ?></div>

  <!-- Totals -->
  <div class="cards">
    <div class="card"><h2><?= $totalUsers ?></h2><p>Total Users</p></div>
    <div class="card"><h2><?= $totalDrivers ?></h2><p>Total Drivers</p></div>
    <div class="card"><h2><?= $totalRides ?></h2><p>Total Rides</p></div>
    <div class="card"><h2>₱<?= $totalEarnings ?></h2><p>Total Earnings</p></div>
    <div class="card"><h2><?= $activeRides ?></h2><p>Active Rides</p></div>
  </div>

  <!-- Payment Stats -->
  <div class="cards" style="margin-top:-10px;">
    <?php if ($paymentStats): ?>
      <div class="card"><h2><?= $paymentStats['paid'] ?? 0 ?></h2><p>Payments Paid</p></div>
      <div class="card"><h2><?= $paymentStats['verified'] ?? 0 ?></h2><p>Payments Verified</p></div>
      <div class="card"><h2><?= $paymentStats['pending'] ?? 0 ?></h2><p>Payments Pending</p></div>
    <?php endif; ?>
  </div>

  <!-- Charts -->
  <div class="charts">
    <div class="chart-box">
      <h3>System Performance (Monthly Rides)</h3>
      <canvas id="performanceChart"></canvas>
    </div>
    <div class="chart-box">
      <h3>Ride Distribution</h3>
      <canvas id="distributionChart"></canvas>
    </div>
  </div>

  <!-- Ride history -->
  <div class="table-box">
    <h3>All Rides</h3>
    <form method="get" class="filter-bar">
      <input type="text" name="search" placeholder="Search (passenger/driver/pickup/destination)" value="<?= htmlspecialchars($search) ?>" />
      <select name="status">
        <option value="">Status (All)</option>
        <?php foreach(['pending','accepted','completed','cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $statusFilter===$st?'selected':'' ?>><?= ucfirst($st) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="start_date" value="<?= htmlspecialchars($startDate) ?>" />
      <input type="date" name="end_date" value="<?= htmlspecialchars($endDate) ?>" />
      <button type="submit">Apply</button>
      <a href="admin_dashboard.php" style="text-decoration:none;padding:8px 14px;background:#6b7280;color:#fff;border-radius:6px;">Reset</a>
      <button type="button" class="export-btn" onclick="window.location='export_rides_csv.php?<?= http_build_query(['search'=>$search,'status'=>$statusFilter,'start_date'=>$startDate,'end_date'=>$endDate]) ?>'">Export CSV</button>
      <span class="refresh-note">Auto-refresh every 30s</span>
    </form>
    <table id="ridesTable">
      <tr>
        <th>ID</th><th>Passenger</th><th>Driver</th><th>Pickup</th><th>Dropoff</th><th>Status</th><th>Fare</th><th>Payment</th><th>Request Time</th><th>Actions</th>
      </tr>
      <?php if ($ridesQuery): while ($ride = $ridesQuery->fetch_assoc()) { $cls = 'status-'.$ride['status']; $payCls = 'payment-'.($ride['payment_status']?:'pending'); ?>
        <tr>
          <td><?= $ride['id'] ?></td>
          <td><a href="#" onclick="showPassengerModal(<?= $ride['id'] ?>, '<?= htmlspecialchars($ride['passenger'],ENT_QUOTES) ?>');return false;"><?= htmlspecialchars($ride['passenger']) ?></a></td>
          <td><a href="#" onclick="showDriverModal(<?= $ride['id'] ?>, '<?= htmlspecialchars($ride['driver'],ENT_QUOTES) ?>');return false;"><?= htmlspecialchars($ride['driver']) ?></a></td>
          <td><?= htmlspecialchars($ride['pickup_location']) ?></td>
          <td><?= htmlspecialchars($ride['destination']) ?></td>
          <td><span class="status-badge <?= $cls ?>"><?= ucfirst($ride['status']) ?></span></td>
          <td>₱<?= htmlspecialchars($ride['fare']) ?></td>
          <td><span class="payment-badge <?= $payCls ?>"><?= ucfirst($ride['payment_status'] ?: 'pending') ?></span></td>
          <td><?= htmlspecialchars($ride['request_time']) ?></td>
          <td>
            <?php if ($ride['status']==='pending'): ?>
              <button class="force-cancel-btn" onclick="forceCancel(<?= $ride['id'] ?>)">Cancel</button>
            <?php else: ?>
              <span style="color:#64748b; font-size:11px;">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php } else: ?>
        <tr><td colspan="10">No data</td></tr>
      <?php endif; ?>
    </table>
    <div class="pagination">
      <a class="<?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':'?'.http_build_query(array_merge($_GET,['page'=>$page-1])) ?>">Prev</a>
      <?php for($i=1;$i<=$totalPages && $i<=15;$i++): ?>
        <a class="<?= $i===$page?'active':'' ?>" href="<?= '?'.http_build_query(array_merge($_GET,['page'=>$i])) ?>"><?= $i ?></a>
      <?php endfor; ?>
      <a class="<?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':'?'.http_build_query(array_merge($_GET,['page'=>$page+1])) ?>">Next</a>
    </div>
  </div>

  <!-- Maintenance (uses existing classes: table-box, filter-bar, export-btn, force-cancel-btn) -->
  <div class="table-box">
    <h3>Maintenance</h3>
    <div class="filter-bar">
      <label>Expire pending older than (minutes):</label>
      <input id="admMins" type="number" value="30" min="5" max="1440" />
      <button type="button" class="export-btn" onclick="admExpire()">Expire Pending</button>
      <label style="margin-left:10px;">Force-cancel ride id:</label>
      <input id="admRideId" type="number" min="1" />
      <button type="button" class="force-cancel-btn" onclick="admForceCancel()">Force Cancel</button>
    </div>
    <div id="admOut" class="filter-bar"></div>
  </div>

  <!-- Monthly Revenue Chart -->
  <?php
  $revQ = $conn->query("SELECT DATE_FORMAT(request_time,'%Y-%m') ym, SUM(fare) total FROM ride_requests WHERE status='completed' GROUP BY ym ORDER BY ym");
  $revLabels=[];$revValues=[];while($revQ && ($r=$revQ->fetch_assoc())){$revLabels[]=$r['ym'];$revValues[]=$r['total'];}
  ?>
  <div class="chart-box" style="margin:20px;">
    <h3>Monthly Revenue (Completed Fare Sum)</h3>
    <canvas id="revenueChart"></canvas>
  </div>

  <!-- Detail Modals -->
  <div id="driverModal" class="modal-overlay"><div class="modal-box"><button class="modal-close" onclick="hideDriverModal()">×</button><h4>Driver Details</h4><div id="driverModalContent">Loading...</div></div></div>
  <div id="passengerModal" class="modal-overlay"><div class="modal-box"><button class="modal-close" onclick="hidePassengerModal()">×</button><h4>Passenger Details</h4><div id="passengerModalContent">Loading...</div></div></div>

<script>
// Bar chart = System Performance
new Chart(document.getElementById('performanceChart'), {
    type: 'bar',
    data: {
        labels: [<?php foreach($performanceData as $p){echo "'".date("M", mktime(0,0,0,$p['month'],1))."',";} ?>],
        datasets: [{
            label: 'Rides',
            data: [<?php foreach($performanceData as $p){echo $p['rides'].",";} ?>],
            backgroundColor: '#2563eb'
        }]
    },
    options: { scales: { y: { beginAtZero: true } } }
});

// Line chart = Ride Distribution
new Chart(document.getElementById('distributionChart'), {
    type: 'line',
    data: {
        labels: ['Pending','Accepted','Completed','Cancelled'],
        datasets: [{
            label: 'Rides',
            data: [
                <?= $distributionData['pending'] ?? 0 ?>,
                <?= $distributionData['accepted'] ?? 0 ?>,
                <?= $distributionData['completed'] ?? 0 ?>,
                <?= $distributionData['cancelled'] ?? 0 ?>
            ],
            borderColor: '#1e3a8a',
            backgroundColor: 'rgba(37, 99, 235, 0.2)',
            fill: true,
            tension: 0.3
        }]
    },
    options: { scales: { y: { beginAtZero: true } } }
});

// Revenue chart
new Chart(document.getElementById('revenueChart'), {
  type:'line',
  data:{
    labels:[<?= implode(',', array_map(fn($l)=>"'".$l."'", $revLabels)) ?>],
    datasets:[{label:'Revenue', data:[<?= implode(',', $revValues) ?>], borderColor:'#10b981', backgroundColor:'rgba(16,185,129,0.25)', fill:true, tension:0.25}]
  },
  options:{scales:{y:{beginAtZero:true}}}
});

// AJAX auto-refresh for rides table
function refreshRides(){
  const params = new URLSearchParams({
    search: '<?= addslashes($search) ?>',
    status: '<?= addslashes($statusFilter) ?>',
    start_date: '<?= addslashes($startDate) ?>',
    end_date: '<?= addslashes($endDate) ?>'
  });
  fetch('get_rides_admin.php?'+params.toString())
    .then(r=>r.json())
    .then(rows=>{
      const tbodyHtml = rows.map(r=>{
        const cls = 'status-'+r.status;
        return `<tr>
          <td>${r.id}</td>
          <td>${escapeHtml(r.passenger||'')}</td>
            <td>${escapeHtml(r.driver||'')}</td>
          <td>${escapeHtml(r.pickup_location||'')}</td>
          <td>${escapeHtml(r.destination||'')}</td>
          <td><span class='status-badge ${cls}'>${(r.status||'').charAt(0).toUpperCase()+ (r.status||'').slice(1)}</span></td>
          <td>₱${r.fare}</td>
          <td>${r.payment_status ? `<span class='payment-badge payment-${r.payment_status}'>${r.payment_status.charAt(0).toUpperCase()+r.payment_status.slice(1)}</span>` : '-'}</td>
          <td>${r.request_time}</td>
        </tr>`;
      }).join('');
      const table = document.getElementById('ridesTable');
      // keep header row, replace others
      table.querySelectorAll('tr:not(:first-child)').forEach(tr=>tr.remove());
      table.insertAdjacentHTML('beforeend', tbodyHtml || '<tr><td colspan="8">No results</td></tr>');
    }).catch(err=>console.error('Refresh error', err));
}
function escapeHtml(str){return str.replace(/[&<>"']/g,function(c){return({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[c]);});}
setInterval(refreshRides, 30000);

function forceCancel(id){ if(!confirm('Force-cancel this pending ride?')) return; fetch('cancel_ride_admin.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'ride_id='+encodeURIComponent(id)}).then(r=>r.json()).then(d=>{ if(d.success){ alert('Ride cancelled'); location.reload(); } else { alert(d.error||'Failed'); } }); }
function showDriverModal(rideId, name){ const m=document.getElementById('driverModal'); m.style.display='flex'; const box=document.getElementById('driverModalContent'); box.innerHTML='Loading...'; fetch('get_driver_admin.php?ride_id='+rideId).then(r=>r.json()).then(d=>{ if(d.success){ box.innerHTML=`<p><strong>Name:</strong> ${escapeHtml(d.data.full_name||'')}</p><p><strong>Contact:</strong> ${escapeHtml(d.data.contact||'')}</p><p><strong>Total Rides:</strong> ${d.data.total_rides||0}</p>`;} else { box.innerHTML='No data'; } }); }
function hideDriverModal(){ document.getElementById('driverModal').style.display='none'; }
function showPassengerModal(rideId, name){ const m=document.getElementById('passengerModal'); m.style.display='flex'; const box=document.getElementById('passengerModalContent'); box.innerHTML='Loading...'; fetch('get_passenger_admin.php?ride_id='+rideId).then(r=>r.json()).then(d=>{ if(d.success){ box.innerHTML=`<p><strong>Name:</strong> ${escapeHtml(d.data.fullname||'')}</p><p><strong>Contact:</strong> ${escapeHtml(d.data.contact||'')}</p><p><strong>Total Rides:</strong> ${d.data.total_rides||0}</p>`;} else { box.innerHTML='No data'; } }); }
function canForceCancel(){ return ['superadmin','manager'].includes('<?= addslashes($adminRole) ?>'); }
function forceCancel(id){ if(!canForceCancel()){ alert('Insufficient role to force-cancel.'); return; } if(!confirm('Force-cancel this pending ride?')) return; fetch('cancel_ride_admin.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'ride_id='+encodeURIComponent(id)}).then(r=>r.json()).then(d=>{ if(d.success){ alert('Ride cancelled'); location.reload(); } else { alert(d.error||'Failed'); } }); }
</body>
</html>
