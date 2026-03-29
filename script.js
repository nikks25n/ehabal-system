console.log('[DEBUG] script.js loaded');

// Responsive modal logic for Book a Ride, Current Ride, Ride History
// Dialog box for warnings and success
// Payment options modal
// Profile sidebar logic
// Footer

document.getElementById('bookRideBtn').addEventListener('click', function() {
  showModule('bookRideModule');
});
document.getElementById('currentRideBtn').addEventListener('click', function() {
  showModule('currentRideModule');
});
document.getElementById('rideHistoryBtn').addEventListener('click', function() {
  showModule('rideHistoryModule');
});

function showModule(moduleId) {
  const modules = document.querySelectorAll('.module');
  modules.forEach(module => module.style.display = 'none');
  if (moduleId) {
    const el = document.getElementById(moduleId);
    if (el) el.style.display = 'block';
  }
}

// ===== Payments helpers (GCash + Cash) =====
const BASE = window.location.origin;
const ROOT = BASE + '/habal';
function api(path) { return ROOT + path; }

async function postForm(url, dataObj) {
  const body = new URLSearchParams(dataObj);
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body
  });
  const ct = res.headers.get('content-type') || '';
  if (ct.includes('application/json')) return res.json();
  return res.text();
}

async function showGcashQR(driverId, rideId, passengerId) {
  const qrImg = document.getElementById('gcash-qr');
  const qrArea = document.getElementById('gcash-area');
  const paidBtn = document.getElementById('gcash-paid-btn');
  if (!qrImg || !qrArea || !paidBtn) { return; }
  if (!driverId || !rideId || !passengerId) { alert('Missing ride/driver/passenger info.'); return; }
  try {
    const r = await fetch(api(`/get_driver_qr.php?ride_id=${encodeURIComponent(rideId)}`));
    const ct = r.headers.get('content-type') || '';
    let imgUrl = null;
    if (ct.includes('application/json')) {
      const j = await r.json();
      if (j.qr_url) imgUrl = j.qr_url.startsWith('http') ? j.qr_url : (ROOT + j.qr_url.replace(/^\/+/, '/'));
    } else if (ct.startsWith('image/')) {
      const blob = await r.blob();
      imgUrl = URL.createObjectURL(blob);
    } else {
      imgUrl = api('/gcash_qr.png');
    }
    qrImg.src = imgUrl;
    qrArea.style.display = 'block';
    paidBtn.onclick = async () => {
      try {
        const resp = await postForm(api('/passenger_confirm_payment.php'), {
          ride_id: rideId,
          passenger_id: passengerId,
          method: 'gcash'
        });
        alert(typeof resp === 'string' ? resp : (resp.message || 'Payment recorded. Waiting for driver confirmation.'));
        window.location.href = api('/passenger_dashboard.php');
      } catch (e) { alert('Payment confirmation failed.'); }
    };
  } catch (e) { alert('Failed to load QR.'); }
}

async function markCashIntent(rideId, passengerId) {
  if (!rideId || !passengerId) { showGlobalDialog('Waiting for driver to confirm payment.'); return; }
  try {
    const resp = await postForm(api('/process_payment.php'), {
      ride_id: rideId,
      passenger_id: passengerId,
      method: 'cash',
      status: 'pending'
    });
    // Do not alert server response; show a single formal dialog and refresh
    showGlobalDialog('Waiting for driver to confirm payment.');
    // Optionally refresh current ride so steady text renders from PHP
    setTimeout(() => { window.location.href = api('/passenger_dashboard.php'); }, 500);
  } catch (e) {
    showGlobalDialog('Waiting for driver to confirm payment.');
  }
}

async function driverConfirmPayment(rideId, driverId) {
  if (!rideId || !driverId) { alert('Missing ride/driver info.'); return; }
  try {
    const r = await fetch(api(`/driver_confirm_payment.php?ride_id=${encodeURIComponent(rideId)}&driver_id=${encodeURIComponent(driverId)}`));
    const txt = await r.text();
    alert(txt || 'Payment confirmed.');
    window.location.href = api('/driver_dashboard.php');
  } catch (e) { alert('Driver confirmation failed.'); }
}

// ===== JSON helper =====
async function apiJson(path, options = {}) {
  const url = api(path);
  const opts = Object.assign({ headers: { 'Content-Type': 'application/json' } }, options);
  const res = await fetch(url, opts);
  const ct = res.headers.get('content-type') || '';
  if (!res.ok) throw new Error('HTTP ' + res.status);
  if (ct.includes('application/json')) return res.json();
  const txt = await res.text();
  try { return JSON.parse(txt); } catch { return txt; }
}

// ===== Booking =====
function normalizePlace(str){ return (str||'').toLowerCase(); }
function computeFareFromPlaces(pickup, dest){
  const p = normalizePlace(pickup);
  const d = normalizePlace(dest);
  const rates = { pili: 30, linaba: 40, linaban: 40, guintas: 50 };
  const matches = [];
  Object.keys(rates).forEach(key => { if (p.includes(key) || d.includes(key)) matches.push(rates[key]); });
  if (matches.length === 0) return null;
  return Math.max(...matches);
}

window.addEventListener('DOMContentLoaded', () => {
  console.log('[DEBUG] DOMContentLoaded fired');
  const calcBtn = document.getElementById('calculate-fare-btn');
  const fareEl = document.getElementById('fare-display');
  const pickupEl = document.getElementById('pickup-input');
  const destEl = document.getElementById('destination-input');
  const submitBtn = document.getElementById('book-ride-submit');
  if (calcBtn && fareEl && pickupEl && destEl && submitBtn) {
    calcBtn.addEventListener('click', () => {
      const pickup = (pickupEl.value || '').trim();
      const dest = (destEl.value || '').trim();
      if (!pickup || !dest) { showGlobalDialog('Please select pickup and destination first.'); return; }
      const fare = computeFareFromPlaces(pickup, dest);
      if (fare == null) { showGlobalDialog('Unknown location. Please select Pili, Linaban, or Guintas.'); fareEl.textContent = 'Estimated fare: N/A'; submitBtn.disabled = true; return; }
      fareEl.textContent = 'Estimated fare: ₱' + Number(fare).toFixed(2);
      window.CALCULATED_FARE = fare;
      submitBtn.disabled = false;
    });
  }
  if (submitBtn) {
    submitBtn.addEventListener('click', (e) => {
      if (submitBtn.disabled || window.CALCULATED_FARE == null) {
        e.preventDefault();
        showGlobalDialog('Please calculate fare first.');
        return;
      }
      submitBookRideForm();
    });
  }
});

// Profile sidebar toggle and editing
window.addEventListener('DOMContentLoaded', () => {
  const profileToggle = document.getElementById('profileToggle');
  const sidebar = document.getElementById('profileSidebar');
  if (profileToggle && sidebar) {
    console.log('[DEBUG] profileToggle and sidebar found');
    profileToggle.addEventListener('click', (e) => {
      e.preventDefault();
      sidebar.classList.toggle('active');
      console.log('[DEBUG] Profile clicked, sidebar classes:', sidebar.className);
    });
  } else {
    console.log('[DEBUG] profileToggle or sidebar not found:', profileToggle, sidebar);
  }
  // Add debug button for forced sidebar show
  let debugBtn = document.getElementById('debugShowSidebarBtn');
  if (!debugBtn) {
    debugBtn = document.createElement('button');
    debugBtn.id = 'debugShowSidebarBtn';
    debugBtn.textContent = 'Show Sidebar (Debug)';
    debugBtn.style.position = 'fixed';
    debugBtn.style.top = '60px';
    debugBtn.style.right = '10px';
    debugBtn.style.zIndex = 10000;
    debugBtn.style.background = '#ff0';
    debugBtn.style.color = '#000';
    debugBtn.style.padding = '4px 8px';
    debugBtn.style.border = '2px solid #f00';
    document.body.appendChild(debugBtn);
  }
  debugBtn.addEventListener('click', () => {
    sidebar.classList.add('active');
    sidebar.style.left = '0px';
    sidebar.style.display = 'block';
    sidebar.style.zIndex = 99999;
    console.log('[DEBUG] Forced sidebar show:', sidebar.className, sidebar.style.cssText);
  });
});

// --- Book a Ride modal logic ---
window.addEventListener('DOMContentLoaded', () => {
  // Book a Ride, Current Ride, Ride History buttons
  const bookRideBtn = document.getElementById('bookRideBtn');
  const currentRideBtn = document.getElementById('currentRideBtn');
  const rideHistoryBtn = document.getElementById('rideHistoryBtn');
  if (bookRideBtn) bookRideBtn.onclick = () => showModule('bookRideModule');
  if (currentRideBtn) currentRideBtn.onclick = () => showModule('currentRideModule');
  if (rideHistoryBtn) rideHistoryBtn.onclick = () => showModule('rideHistoryModule');

  // Calculate Fare and Book Now logic
  let fareCalculated = false;
  const calculateFareBtn = document.getElementById('calculateFareBtn');
  const bookNowBtn = document.getElementById('bookNowBtn');
  const fareResult = document.getElementById('fareResult');
  if (calculateFareBtn && bookNowBtn && fareResult) {
    calculateFareBtn.onclick = function() {
      const pickup = document.getElementById('pickup').value;
      const destination = document.getElementById('destination').value;
      if (!pickup || !destination || pickup === destination) {
        showGlobalDialog('Select valid pickup and destination.');
        fareResult.textContent = 'Select valid locations.';
        fareCalculated = false;
        bookNowBtn.disabled = true;
        return;
      }
      // Fare logic
      let fare = 30;
      if ((pickup === 'pili' && destination === 'guintas') || (pickup === 'guintas' && destination === 'pili')) fare = 50;
      if ((pickup === 'linaban' && destination === 'guintas') || (pickup === 'guintas' && destination === 'linaban')) fare = 40;
      fareResult.textContent = '₱' + fare;
      window.CALCULATED_FARE = fare;
      fareCalculated = true;
      bookNowBtn.disabled = false;
    };
    bookNowBtn.onclick = async function() {
      if (!fareCalculated) {
        showGlobalDialog('Please calculate fare first.');
        return;
      }
      const pickup = document.getElementById('pickup').value;
      const destination = document.getElementById('destination').value;
      if (!pickup || !destination || pickup === destination) {
        showGlobalDialog('Select valid pickup and destination.');
        return;
      }
      // Book ride via API
      try {
        const res = await fetch('api/book_ride.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ pickup, destination, fare: window.CALCULATED_FARE })
        });
        const data = await res.json();
        if (data.success) {
          showGlobalDialog('Ride booked successfully! Waiting for driver to accept.');
          showModule('currentRideModule');
          // Optionally refresh current ride
        } else {
          showGlobalDialog(data.message || 'Booking failed.');
        }
      } catch (e) {
        showGlobalDialog('Booking failed.');
      }
    };
  }
});

// Cancel ride logic
const cancelRideBtn = document.getElementById('cancel-current-ride');
if (cancelRideBtn) {
  cancelRideBtn.onclick = async function() {
    if (!window.RIDE_ID) {
      showGlobalDialog('No active ride to cancel.');
      return;
    }
    try {
      const res = await fetch('api/cancel_ride.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ride_id: window.RIDE_ID })
      });
      const data = await res.json();
      if (data.success) {
        showGlobalDialog('Ride cancelled.');
        showModule('rideHistoryModule');
        await refreshCurrentRide();
      } else {
        showGlobalDialog(data.message || 'Cancel failed.');
      }
    } catch (e) {
      showGlobalDialog('Cancel failed.');
    }
  };
}

// ===== Current ride =====
async function refreshCurrentRide() {
  const detailsEl = document.getElementById('current-ride-details');
  const statusEl = document.getElementById('current-ride-status');
  const loadingEl = document.getElementById('current-ride-loading');
  const payCashBtn = document.getElementById('pay-cash-btn');
  const payGcashBtn = document.getElementById('pay-gcash-btn');
  const gcashArea = document.getElementById('gcash-area');
  if (!detailsEl) return;
  if (loadingEl) loadingEl.style.display = 'block';
  if (statusEl) statusEl.textContent = '';
  if (payCashBtn) payCashBtn.style.display = 'none';
  if (payGcashBtn) payGcashBtn.style.display = 'none';
  if (gcashArea) gcashArea.style.display = 'none';
  try {
    const data = await apiJson('/api/get_current_ride_passenger.php');
    await new Promise(r => setTimeout(r, 500));
    if (!data || data.success === false || data.status === 'none') {
      detailsEl.textContent = 'No current ride.';
      if (statusEl) statusEl.textContent = data && data.message ? data.message : '';
      return;
    }
    const rideId = data.ride_request_id; window.RIDE_ID = rideId;
    const driverId = data.driver && data.driver.id ? data.driver.id : null; window.DRIVER_ID = driverId;
    let html = '';
    html += '<p><strong>Ride ID:</strong> ' + rideId + '</p>';
    html += '<p><strong>Pickup:</strong> ' + (data.pickup_location || '') + '</p>';
    html += '<p><strong>Destination:</strong> ' + (data.destination || '') + '</p>';
    if (data.fare != null) html += '<p><strong>Fare:</strong> ₱' + Number(data.fare).toFixed(2) + '</p>';
    if (data.driver && data.driver.name) html += '<p><strong>Driver:</strong> ' + data.driver.name + '</p>';
    html += '<p><strong>Status:</strong> ' + (data.status || '') + '</p>';
    if (data.message) html += '<p>' + data.message + '</p>';
    detailsEl.innerHTML = html;
    if (statusEl) statusEl.textContent = data.message || '';

    // only show Pay buttons when accepted/in_progress
    const showPayments = (data.status === 'accepted' || data.status === 'in_progress');
    if (payCashBtn) payCashBtn.style.display = showPayments ? 'inline-block' : 'none';
    if (payGcashBtn) payGcashBtn.style.display = showPayments ? 'inline-block' : 'none';
    if (showPayments) {
      if (gcashArea) gcashArea.style.display = 'none';
      startDriverTracking(rideId);
    }
  } catch (e) {
    console.error(e);
    if (statusEl) statusEl.textContent = 'Failed to load current ride.';
  } finally {
    if (loadingEl) loadingEl.style.display = 'none';
  }
}

async function cancelCurrentRide() {
  const rideId = window.RIDE_ID;
  if (!rideId) { alert('No active ride to cancel.'); return; }
  if (!confirm('Are you sure you want to cancel this ride?')) return;
  try {
    // use form-encoded POST matching PHP (expects $_POST)
    const resp = await postForm(api('/api/cancel_ride_passenger.php'), { ride_request_id: rideId });
    const data = typeof resp === 'string' ? (()=>{ try{return JSON.parse(resp);}catch{return null;} })() : resp;
    if (!data || data.success === false) {
      alert((data && (data.error || data.message)) || 'Cancel failed.');
      return;
    }
    alert('Ride cancelled.');
    await refreshCurrentRide();
    await loadRideHistory();
  } catch (e) {
    console.error(e);
    alert('Cancel failed.');
  }
}

// ===== Ride history =====
let rideHistoryPage = 1;
const RIDES_PER_PAGE = 5;
let rideHistoryData = [];

async function loadRideHistory(page = 1) {
  const listEl = document.getElementById('ride-history-list');
  const tbody = document.getElementById('ride-history-body');
  const pageInfo = document.getElementById('history-page-info');
  const prevBtn = document.getElementById('history-prev');
  const nextBtn = document.getElementById('history-next');
  if (!listEl || !tbody || !pageInfo || !prevBtn || !nextBtn) return;

  // DEBUG: JS is running
  tbody.innerHTML = '<tr><td colspan="6" style="color:red;font-weight:bold;">[DEBUG] JS running, calling API...</td></tr>';

  // Always fetch fresh data to reflect new rides
  listEl.classList.add('loading');
  try {
    const data = await apiJson('/api/get_ride_history_passenger.php');
    // DEBUG: API called
    tbody.innerHTML = `<tr><td colspan='6' style='color:orange;font-weight:bold;'>[DEBUG] API called, rides found: ${data.rides ? data.rides.length : 0}</td></tr>`;
    if (!data || data.success === false) {
      tbody.innerHTML = '<tr><td colspan="6">Failed to load history.</td></tr>';
      return;
    }
    // Only show cancelled and completed rides
    rideHistoryData = (data.rides || []).filter(r => r.status === 'cancelled' || r.status === 'completed');
  } catch (e) {
    console.error(e);
    tbody.innerHTML = '<tr><td colspan="6">Failed to load history.</td></tr>';
    return;
  } finally {
    listEl.classList.remove('loading');
  }

  // Paging logic
  const totalPages = Math.max(1, Math.ceil(rideHistoryData.length / RIDES_PER_PAGE));
  rideHistoryPage = Math.max(1, Math.min(page, totalPages));
  const startIdx = (rideHistoryPage - 1) * RIDES_PER_PAGE;
  const endIdx = startIdx + RIDES_PER_PAGE;
  const rides = rideHistoryData.slice(startIdx, endIdx);

  if (!rides.length) {
    tbody.innerHTML += '<tr><td colspan="6">No ride history.</td></tr>';
  } else {
    tbody.innerHTML = '';
    rides.forEach(r => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td>${r.id}</td>
        <td>${r.pickup_location}</td>
        <td>${r.destination}</td>
        <td>₱${Number(r.fare).toFixed(2)}</td>
        <td>${r.status.charAt(0).toUpperCase() + r.status.slice(1)}</td>
        <td>${r.date ? r.date.replace('T', ' ').slice(0, 19) : ''}</td>
      `;
      tbody.appendChild(tr);
    });
  }
  pageInfo.textContent = `Page ${rideHistoryPage} of ${totalPages}`;
  prevBtn.disabled = rideHistoryPage === 1;
  nextBtn.disabled = rideHistoryPage === totalPages;

  prevBtn.onclick = () => loadRideHistory(rideHistoryPage - 1);
  nextBtn.onclick = () => loadRideHistory(rideHistoryPage + 1);
}

window.addEventListener('DOMContentLoaded', () => {
  const historyBtn = document.getElementById('rideHistoryBtn');
  if (historyBtn) historyBtn.addEventListener('click', () => {
    loadRideHistory(1);
  });
});


// Wire controls
window.addEventListener('DOMContentLoaded', () => {
  const submitBtn = document.getElementById('book-ride-submit');
  if (submitBtn) submitBtn.addEventListener('click', submitBookRideForm);
  const refreshBtn = document.getElementById('refresh-current-ride');
  if (refreshBtn) refreshBtn.addEventListener('click', refreshCurrentRide);
  const cancelBtn = document.getElementById('cancel-current-ride');
  if (cancelBtn) cancelBtn.addEventListener('click', cancelCurrentRide);
  const historyBtn = document.getElementById('rideHistoryBtn');
  if (historyBtn) historyBtn.addEventListener('click', loadRideHistory);
  refreshCurrentRide();
});

// Payment dialog logic
const paymentOptionsModal = document.getElementById('paymentOptionsModal');
const closePaymentModalBtn = document.getElementById('closePaymentModalBtn');

if (closePaymentModalBtn) {
    closePaymentModalBtn.addEventListener('click', function() {
        if (paymentOptionsModal) paymentOptionsModal.style.display = 'none';
    });
}

// Login handler
window.addEventListener('DOMContentLoaded', () => {
  const loginForm = document.getElementById('passengerLoginForm');
  if (loginForm) {
    loginForm.addEventListener('submit', async function(e) {
      e.preventDefault();
      const username = document.getElementById('passengerUsername').value;
      const password = document.getElementById('passengerPassword').value;
      const res = await fetch('api/passenger_login.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `username=${encodeURIComponent(username)}&password=${encodeURIComponent(password)}`
      });
      let data;
      try { data = await res.json(); } catch { data = null; }
      if (data && data.success) {
        window.location.href = 'passenger_dashboard.php';
      } else {
        const err = document.getElementById('loginError');
        if (err) {
          err.textContent = data && data.message ? data.message : 'Login failed. Please check your credentials.';
          err.style.display = 'block';
        } else {
          alert(data && data.message ? data.message : 'Login failed. Please check your credentials.');
        }
      }
    });
  }
});

// Global dialog function
function showGlobalDialog(message) {
  // Simple dialog box implementation (modal-like)
  let overlay = document.createElement('div');
  overlay.style.position = 'fixed';
  overlay.style.top = '0';
  overlay.style.left = '0';
  overlay.style.width = '100vw';
  overlay.style.height = '100vh';
  overlay.style.background = 'rgba(0,0,0,0.3)';
  overlay.style.zIndex = '9998';

  let box = document.createElement('div');
  box.style.position = 'fixed';
  box.style.top = '50%';
  box.style.left = '50%';
  box.style.transform = 'translate(-50%, -50%)';
  box.style.background = '#fff';
  box.style.borderRadius = '8px';
  box.style.boxShadow = '0 4px 24px rgba(0,0,0,0.18)';
  box.style.minWidth = '280px';
  box.style.maxWidth = '90vw';
  box.style.zIndex = '9999';
  box.style.padding = '16px';
  box.innerHTML = `<div style="margin-bottom:12px;">${message}</div>`;
  const btn = document.createElement('button');
  btn.textContent = 'OK';
  btn.style.padding = '8px 16px';
  btn.style.background = '#0d6efd';
  btn.style.color = '#fff';
  btn.style.border = 'none';
  btn.style.borderRadius = '4px';
  btn.onclick = () => { document.body.removeChild(overlay); };
  box.appendChild(btn);
  overlay.appendChild(box);
  document.body.appendChild(overlay);
}

// Minimal two-button confirm dialog used by payment flow
function showActionDialog(message, buttons) {
  try {
    const overlay = document.createElement('div');
    overlay.style.position = 'fixed';
    overlay.style.top = '0';
    overlay.style.left = '0';
    overlay.style.width = '100vw';
    overlay.style.height = '100vh';
    overlay.style.background = 'rgba(0,0,0,0.3)';
    overlay.style.zIndex = '9998';

    const box = document.createElement('div');
    box.style.position = 'fixed';
    box.style.top = '50%';
    box.style.left = '50%';
    box.style.transform = 'translate(-50%, -50%)';
    box.style.background = '#fff';
    box.style.borderRadius = '8px';
    box.style.boxShadow = '0 4px 24px rgba(0,0,0,0.18)';
    box.style.minWidth = '280px';
    box.style.maxWidth = '90vw';
    box.style.zIndex = '9999';
    box.style.padding = '16px';
    box.innerHTML = `<div style="margin-bottom:12px;">${message}</div>`;

    const row = document.createElement('div');
    row.style.display = 'flex';
    row.style.justifyContent = 'center';
    row.style.gap = '8px';

    (buttons || [{ text: 'OK', onClick: function(){} }]).forEach(btn => {
      const b = document.createElement('button');
      b.textContent = btn.text || 'OK';
      b.style.padding = '8px 12px';
      b.style.background = '#0d6efd';
      b.style.color = '#fff';
      b.style.border = 'none';
      b.style.borderRadius = '4px';
      b.onclick = () => { try { document.body.removeChild(overlay); } catch(_){} try { btn.onClick && btn.onClick(); } catch(_){} };
      row.appendChild(b);
    });

    box.appendChild(row);
    overlay.appendChild(box);
    document.body.appendChild(overlay);
  } catch(_) {
    // Fallback to simple alert if anything goes wrong
    try { showGlobalDialog(message); } catch(e) { alert(message); }
  }
}

// Payment button handler
(function(){
  const choosePaymentBtn = document.getElementById('choosePaymentBtn');
  const paymentDialog = document.getElementById('paymentDialog');
  const payCashBtn = document.getElementById('payCashBtn');
  const payGcashBtn = document.getElementById('payGcashBtn');
  const cashDialog = document.getElementById('cashDialog');
  const gcashDialog = document.getElementById('gcashDialog');
  const gcashQR = document.getElementById('gcash-qr');
  const gcashPaidBtn = document.getElementById('gcash-paid-btn');
  if (choosePaymentBtn) {
    choosePaymentBtn.addEventListener('click', function() {
      if (paymentDialog) paymentDialog.style.display = 'block';
    });
  }
  if (payCashBtn) {
    payCashBtn.addEventListener('click', function() {
      const rideId = window.RIDE_ID;
      const passengerId = window.PASSENGER_ID;
      if (paymentDialog) paymentDialog.style.display = 'none';
      // Show 'I Paid' before the steady waiting dialog
      showActionDialog('Confirm cash payment?', [
        { text: 'Cancel', onClick: function() {} },
        { text: 'I Paid', onClick: async function() {
            if (!rideId || !passengerId) {
              showGlobalDialog('Waiting for driver to confirm payment.');
              return;
            }
            try {
              // Record passenger cash confirmation, set to pending verification
              await postForm(api('/passenger_confirm_payment.php'), {
                ride_id: rideId,
                passenger_id: passengerId,
                method: 'cash'
              });
            } catch {}
            // Single formal dialog
            showGlobalDialog('Waiting for driver to confirm payment.');
            setTimeout(() => { window.location.href = api('/passenger_dashboard.php'); }, 500);
          }
        }
      ]);
    });
  }
  if (payGcashBtn) {
    payGcashBtn.addEventListener('click', function() {
      const driverId = window.DRIVER_ID;
      const rideId = window.RIDE_ID;
      const passengerId = window.PASSENGER_ID;
      if (!driverId || !rideId || !passengerId) {
        showGlobalDialog('Waiting for driver to confirm payment.');
        return;
      }
      if (paymentDialog) paymentDialog.style.display = 'none';
      showGcashQR(driverId, rideId, passengerId);
    });
  }
  if (gcashPaidBtn) {
    gcashPaidBtn.addEventListener('click', async function() {
      const rideId = window.RIDE_ID;
      const passengerId = window.PASSENGER_ID;
      if (!rideId || !passengerId) { showGlobalDialog('Waiting for driver to confirm payment.'); return; }
      try {
        const resp = await postForm(api('/passenger_confirm_payment.php'), {
          ride_id: rideId,
          passenger_id: passengerId,
          method: 'gcash'
        });
      } catch {}
      showGlobalDialog('Waiting for driver to confirm payment.');
      setTimeout(() => { window.location.href = api('/passenger_dashboard.php'); }, 500);
    });
  }
})();
