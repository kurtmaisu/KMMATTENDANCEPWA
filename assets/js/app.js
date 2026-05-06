/* ===================================================
 * app.js — Main staff app controller
 * =================================================== */

const API = './api';
const COMPANY_NAME = 'MIRO COMPANY';

// Will be loaded from settings.php on first run, with sane defaults
let CFG = {
  company_lat:  3.8189764224123266,
  company_lng:  103.31241555449851,
  radius_meters: 100,
  work_start_time:  '08:00',
  work_finish_time: '17:00'
};

/* ---------- DOM helpers ---------- */
const $ = (id) => document.getElementById(id);

let currentStaff = null;
let currentPos   = null;       // {lat,lng,accuracy} OR null if unavailable
let photoDataUrl = null;       // captured selfie (set automatically on clock)
let cameraReady  = false;      // true once getUserMedia stream is live



/* ---------- Brand header toggle (hide on inner screens) ---------- */
function showHomeBrand(show) {
  const el = document.getElementById('brandHeader');
  if (el) el.classList.toggle('d-none', !show);
}

/* ---------- Front-screen leave balance pills ---------- */
async function loadHomeBalance() {
  if (!currentStaff) return;
  try {
    const r = await fetch(API + '/leave_balance.php?staff_id=' +
                          encodeURIComponent(currentStaff.staff_id));
    const d = await r.json();
    if (!d.ok) return;
    const b = d.balance;
    setBal('balAnnual', b.annual_left, b.annual_total);
    setBal('balSick',   b.sick_left,   b.sick_total);
    setBal('balHosp',   b.hosp_left,   b.hosp_total);
  } catch (e) { /* offline -> leave dashes */ }
}
function setBal(idLeft, left, total) {
  const elL = document.getElementById(idLeft);
  const elT = document.getElementById(idLeft + 'Total');
  if (elL) elL.textContent = (left == null ? '—' : left);
  if (elT) elT.textContent = (total == null ? '—' : total);
}

/* ---------- Service worker ---------- */
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('./service-worker.js').catch(console.error);
    navigator.serviceWorker.addEventListener('message', (e) => {
      if (e.data && e.data.type === 'SYNC_NOW') syncQueue();
    });
  });
}

/* ---------- Live clock & footer year ---------- */
function tickClock() {
  const d = new Date();
  $('liveClock').textContent = d.toLocaleTimeString('en-GB');
  $('liveDate').textContent  = d.toLocaleDateString('en-GB',
    { weekday:'long', year:'numeric', month:'long', day:'numeric' });
}
setInterval(tickClock, 1000); tickClock();
$('footYear').textContent = new Date().getFullYear();

/* ---------- Online / offline UI ---------- */
function updateNetUI() {
  const online = navigator.onLine;
  const bar = $('netStatus');
  bar.classList.toggle('net-online',  online);
  bar.classList.toggle('net-offline', !online);
  $('netLabel').textContent = online ? 'Online' : 'Offline — records will queue';
  Store.count().then((n) => {
    const b = $('queueBadge');
    if (n > 0) { b.textContent = n + ' pending'; b.classList.remove('d-none'); }
    else       { b.classList.add('d-none'); }
  });
}
window.addEventListener('online',  () => { updateNetUI(); syncQueue(); });
window.addEventListener('offline',  updateNetUI);
updateNetUI();
setInterval(updateNetUI, 5000);

/* ---------- Settings ---------- */
async function loadSettings() {
  try {
    const r = await fetch(API + '/settings.php');
    if (!r.ok) return;
    const data = await r.json();
    if (data && data.ok) {
      CFG = Object.assign(CFG, data.settings);
      // Numeric coercion
      CFG.company_lat   = parseFloat(CFG.company_lat);
      CFG.company_lng   = parseFloat(CFG.company_lng);
      CFG.radius_meters = parseInt(CFG.radius_meters, 10);
    }
  } catch (e) { /* offline — use cached defaults */ }
}

/* ---------- Login ---------- */
$('btnLogin').addEventListener('click', async () => {
  const sid = $('inpStaffId').value.trim();
  $('loginErr').classList.add('d-none');
  if (!sid) {
    showLoginErr('Please enter your Staff ID');
    return;
  }

  // If offline, allow login from local cache (last logged in staff)
  if (!navigator.onLine) {
    const cached = JSON.parse(localStorage.getItem('miro_last_staff') || 'null');
    if (cached && cached.staff_id === sid) {
      enterClockScreen(cached);
      return;
    }
    showLoginErr('Offline. You can only sign in as the last staff who used this device.');
    return;
  }

  try {
    const r = await fetch(API + '/login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ staff_id: sid })
    });
    const data = await r.json();
    if (!data.ok) {
      showLoginErr(data.message || 'Staff ID not found');
      return;
    }
    localStorage.setItem('miro_last_staff', JSON.stringify(data.staff));
    enterClockScreen(data.staff);
  } catch (err) {
    showLoginErr('Connection error: ' + err.message);
  }
});

function showLoginErr(msg) {
  const el = $('loginErr');
  el.textContent = msg;
  el.classList.remove('d-none');
}

async function enterClockScreen(staff) {
  currentStaff = staff;
  $('lblStaffName').textContent = staff.full_name;
  $('lblStaffId').textContent   = staff.staff_id;
  $('screenLogin').classList.add('d-none');
  $('screenClock').classList.remove('d-none');

  // Show the "Approve Leave" button only for supervisors
  const supRow = $('rowSupervisor');
  if (supRow) {
    supRow.classList.toggle('d-none', Number(staff.is_supervisor) !== 1);
  }

  showHomeBrand(false);
  loadHomeBalance();

  await loadSettings();
  startCamera();
  detectLocation();
}

/* ---------- Logout ---------- */
$('btnLogout').addEventListener('click', () => {
  Cam.stop();
  currentStaff = null; photoDataUrl = null; currentPos = null;
  $('inpStaffId').value = '';
  $('inpRemarks').value = '';
  $('screenClock').classList.add('d-none');
  $('screenApprovals').classList.add('d-none');
  $('screenLeave').classList.add('d-none');
  $('screenLogin').classList.remove('d-none');
  showHomeBrand(true);
  if (typeof Approvals !== 'undefined') Approvals.reset();
  resetClockButtons();
});

/* ---------- Camera ---------- */
async function startCamera() {
  $('camPreview').classList.add('d-none');
  $('camVideo').classList.remove('d-none');
  hideCamError();
  photoDataUrl = null;
  cameraReady  = false;
  evaluateButtons();
  try {
    await Cam.start($('camVideo'));
    cameraReady = true;
  } catch (err) {
    cameraReady = false;
    // Show the message inline (alerts can be dismissed and lost on mobile)
    showCamError(err.message || 'Camera not available.');
  }
  evaluateButtons();
}

function showCamError(msg) {
  let box = document.getElementById('camErr');
  if (!box) {
    box = document.createElement('div');
    box.id = 'camErr';
    box.className = 'alert alert-danger small mt-2 mb-0';
    document.querySelector('.camera-box').insertAdjacentElement('afterend', box);
  }
  box.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> ' + msg;
  box.classList.remove('d-none');
  // Hide the video frame since it's unusable
  $('camVideo').classList.add('d-none');
}
function hideCamError() {
  const box = document.getElementById('camErr');
  if (box) box.classList.add('d-none');
}

/* ---------- Geolocation ---------- */
async function detectLocation() {
  const box = $('gpsBox');
  box.className = 'location-pill detecting';
  box.innerHTML = '<i class="bi bi-hourglass-split"></i> Detecting location...';
  currentPos = null;
  try {
    const pos = await Geo.getPosition();
    currentPos = pos;
    const dist = Geo.haversine(pos.lat, pos.lng, CFG.company_lat, CFG.company_lng);
    if (dist <= CFG.radius_meters) {
      box.className = 'location-pill in-office';
      box.innerHTML =
        `<i class="bi bi-check-circle-fill"></i>
         <span><strong>Inside ${COMPANY_NAME}</strong>
         <small class="d-block opacity-75">${dist} m from center</small></span>`;
    } else {
      box.className = 'location-pill outside';
      box.innerHTML =
        `<i class="bi bi-geo-alt-fill"></i>
         <span><strong>Outside office</strong> &middot; ${dist} m away
         <small class="d-block opacity-75">GPS: ${pos.lat.toFixed(6)}, ${pos.lng.toFixed(6)}</small></span>`;
    }
  } catch (err) {
    box.className = 'location-pill no-gps';
    box.innerHTML =
      '<i class="bi bi-x-circle-fill"></i>' +
      '<span><strong>GPS COORDINATE NOT AVAILABLE</strong>' +
      '<small class="d-block opacity-75">' + (err.message || 'Permission denied') + '</small></span>';
  }
  evaluateButtons();
}

/* ---------- Clock buttons ---------- */
function evaluateButtons() {
  // We do NOT block clock-in if GPS fails (per spec we just record "GPS COORDINATE NOT AVAILABLE").
  // We require the camera to be live so we can auto-capture the selfie when the user taps clock.
  const ok = cameraReady;
  $('btnIn').disabled  = !ok;
  $('btnOut').disabled = !ok;
}
function resetClockButtons() {
  $('btnIn').disabled = true;
  $('btnOut').disabled = true;
}

$('btnIn').addEventListener('click',  () => doClock('IN'));
$('btnOut').addEventListener('click', () => doClock('OUT'));

async function doClock(type) {
  if (!cameraReady) {
    showCamError('Camera is not ready. Please grant permission and retry.');
    return;
  }

  // Disable both buttons immediately so a double-tap can't double-submit
  $('btnIn').disabled  = true;
  $('btnOut').disabled = true;

  // === Auto-capture the selfie now ===
  try {
    photoDataUrl = Cam.snap($('camVideo'), $('camCanvas'));
  } catch (e) {
    showCamError('Could not capture photo: ' + (e.message || e));
    evaluateButtons();
    return;
  }

  // Show a brief flash + freeze frame so user knows the photo was taken
  flashCamera();
  $('camPreview').src = photoDataUrl;
  $('camPreview').classList.remove('d-none');
  $('camVideo').classList.add('d-none');

  // Build payload
  let label = 'GPS COORDINATE NOT AVAILABLE';
  let inside = 0, distance = null;
  if (currentPos) {
    distance = Geo.haversine(currentPos.lat, currentPos.lng,
                             CFG.company_lat, CFG.company_lng);
    inside = distance <= CFG.radius_meters ? 1 : 0;
    label = inside
      ? COMPANY_NAME
      : `OUTSIDE OFFICE (${currentPos.lat.toFixed(6)}, ${currentPos.lng.toFixed(6)})`;
  }

  const payload = {
    staff_id:        currentStaff.staff_id,
    clock_type:      type,
    clock_time:      formatLocalDateTime(new Date()),
    latitude:        currentPos ? currentPos.lat : null,
    longitude:       currentPos ? currentPos.lng : null,
    distance_m:      distance,
    location_label:  label,
    inside_office:   inside,
    photo_data:      photoDataUrl,
    remarks:         $('inpRemarks').value.trim(),
    device_info:     navigator.userAgent.substring(0, 200)
  };

  // Try send immediately, otherwise queue
  if (navigator.onLine) {
    try {
      const sent = await sendClock(payload);
      if (sent.ok) { showResult(type, true, sent.message || 'Recorded successfully.'); afterClock(); return; }
      throw new Error(sent.message || 'Server rejected the record');
    } catch (err) {
      // Fall through to offline queue
      console.warn('Live send failed, queuing offline:', err);
    }
  }

  await Store.add(payload);
  showResult(type, true, 'Saved on device. Will sync when internet returns.');
  afterClock();
  updateNetUI();
}

function afterClock() {
  $('inpRemarks').value = '';
  // restart camera so user can clock again later
  startCamera();
  loadHomeBalance();   // keep front pills fresh
}

async function sendClock(payload) {
  const r = await fetch(API + '/clock.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });
  return r.json();
}

/* ---------- Sync queue ---------- */
async function syncQueue() {
  if (!navigator.onLine) return;
  const items = await Store.all();
  if (!items.length) return;
  for (const it of items) {
    try {
      // mark as offline-synced server-side
      const payload = Object.assign({}, it.payload, { synced_offline: 1 });
      const res = await sendClock(payload);
      if (res && res.ok) {
        await Store.remove(it.id);
      } else {
        await Store.bumpTries(it.id);
      }
    } catch (e) {
      await Store.bumpTries(it.id);
    }
  }
  updateNetUI();
}

/* Trigger sync when window regains focus or app loads online */
window.addEventListener('focus', () => { if (navigator.onLine) syncQueue(); });
if (navigator.onLine) setTimeout(syncQueue, 2000);


function flashCamera() {
  const f = document.getElementById('camFlash');
  if (!f) return;
  f.classList.remove('flash-on');
  // re-trigger animation
  void f.offsetWidth;
  f.classList.add('flash-on');
}

/* ---------- Result modal ---------- */
function showResult(type, ok, message) {
  $('resultIcon').className = ok
    ? 'display-1 text-success'
    : 'display-1 text-danger';
  $('resultIcon').innerHTML = ok
    ? '<i class="bi bi-check-circle-fill"></i>'
    : '<i class="bi bi-x-circle-fill"></i>';
  $('resultTitle').textContent = type === 'IN' ? 'Clocked In' : 'Clocked Out';
  $('resultMsg').textContent   = message;
  $('resultModal').classList.remove('d-none');
}
window.closeResult = () => $('resultModal').classList.add('d-none');

/* ---------- Helpers ---------- */
function formatLocalDateTime(d) {
  const pad = (n) => n.toString().padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())} ` +
         `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}
