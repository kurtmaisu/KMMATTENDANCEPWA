/* ===================================================
 * approvals.js — Supervisor approval screen inside the staff PWA
 * Visible only when currentStaff.is_supervisor === 1.
 * Requires the supervisor's PIN before showing the team's leave records.
 * The PIN is held in memory only for the session.
 *
 * Three tabs:
 *   - Pending  : approve/reject targets
 *   - Upcoming : APPROVED leaves whose end_date >= today
 *   - History  : APPROVED/REJECTED/CANCELLED, latest 50
 * =================================================== */

const Approvals = (() => {
  const API = './api';
  let supPin     = null;       // unlocked PIN (memory only)
  let activeView = 'pending';  // pending | upcoming | history

  function el(id) { return document.getElementById(id); }

  function open() {
    if (typeof currentStaff === 'undefined' || !currentStaff) {
      alert('Please sign in first.');
      return;
    }
    if (Number(currentStaff.is_supervisor) !== 1) {
      alert('You are not registered as a supervisor.');
      return;
    }
    Cam.stop();
    el('screenClock').classList.add('d-none');
    el('screenApprovals').classList.remove('d-none');

    if (Number(currentStaff.has_pin) !== 1) {
      el('pinCard').classList.add('d-none');
      el('approvalsArea').classList.remove('d-none');
      el('apvList').innerHTML =
        '<div class="alert alert-warning small">' +
        '<i class="bi bi-exclamation-triangle"></i> ' +
        "You don't have a supervisor PIN yet. Please ask your admin to " +
        'generate one for you in <em>Admin → Staff → Reset PIN</em>.</div>';
      el('apvCount').textContent = '0';
      return;
    }

    if (supPin) {
      el('pinCard').classList.add('d-none');
      el('approvalsArea').classList.remove('d-none');
      switchTab(activeView);
    } else {
      el('pinCard').classList.remove('d-none');
      el('approvalsArea').classList.add('d-none');
      el('inpSupPin').value = '';
      el('pinErr').classList.add('d-none');
      setTimeout(() => el('inpSupPin').focus(), 100);
    }
  }

  function close() {
    el('screenApprovals').classList.add('d-none');
    el('screenClock').classList.remove('d-none');
    if (typeof startCamera === 'function') startCamera();
  }

  async function unlock() {
    const pin = el('inpSupPin').value.trim();
    el('pinErr').classList.add('d-none');
    if (!pin) return showPinErr('Please enter your PIN');
    try {
      const r = await fetch(`${API}/supervisor_pending.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ staff_id: currentStaff.staff_id, pin, view: 'pending' })
      });
      const d = await r.json();
      if (!d.ok) return showPinErr(d.message || 'Invalid PIN');
      supPin = pin;
      el('pinCard').classList.add('d-none');
      el('approvalsArea').classList.remove('d-none');
      activeView = 'pending';
      highlightTab();
      render(d.items, 'pending');
      updateBadge(d.pending_count);
    } catch (err) {
      showPinErr('Connection error: ' + err.message);
    }
  }

  function showPinErr(msg) {
    const e = el('pinErr');
    e.textContent = msg;
    e.classList.remove('d-none');
  }

  async function switchTab(view) {
    if (!supPin) return open();
    activeView = view;
    highlightTab();
    el('apvList').innerHTML =
      '<div class="text-center text-muted small py-3">Loading...</div>';
    try {
      const r = await fetch(`${API}/supervisor_pending.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ staff_id: currentStaff.staff_id, pin: supPin, view })
      });
      const d = await r.json();
      if (!d.ok) {
        // PIN may have been changed by admin
        supPin = null;
        return open();
      }
      render(d.items, view);
      updateBadge(d.pending_count);
    } catch (err) {
      el('apvList').innerHTML =
        `<div class="alert alert-danger small">${err.message}</div>`;
    }
  }

  function highlightTab() {
    ['pending','upcoming','history'].forEach((v) => {
      const t = el('tab_' + v);
      if (!t) return;
      t.classList.toggle('active',  v === activeView);
      t.classList.toggle('text-primary', v === activeView);
    });
  }

  function render(items, view) {
    el('apvCount').textContent = items.length;

    if (!items.length) {
      const empty = {
        pending:  ['bi-emoji-smile',  'No pending requests right now.'],
        upcoming: ['bi-calendar-x',   'No upcoming approved leaves.'],
        history:  ['bi-archive',      'No past leave decisions yet.'],
      }[view] || ['bi-inbox','No records.'];
      el('apvList').innerHTML =
        '<div class="card shadow-sm"><div class="card-body text-center text-muted py-4">' +
        `<i class="bi ${empty[0]} display-6"></i><br>${empty[1]}` +
        '</div></div>';
      return;
    }

    el('apvList').innerHTML = items.map((r) => renderCard(r, view)).join('');
    if (view === 'pending') {
      items.forEach((r) => {
        el(`btnApv_${r.id}`).addEventListener('click', () => decide(r.id, 'approve'));
        el(`btnRej_${r.id}`).addEventListener('click', () => decide(r.id, 'reject'));
      });
    }
  }

  function renderCard(r, view) {
    const range = r.start_date === r.end_date
      ? r.start_date + (r.day_type !== 'FULL' ? ` (${r.day_type})` : '')
      : `${r.start_date} → ${r.end_date}`;
    const mc = r.mc_url
      ? `<a href="${r.mc_url}" target="_blank" class="btn btn-sm btn-outline-secondary mt-1">
           <i class="bi bi-paperclip"></i> View MC
         </a>`
      : '';
    const reason = r.reason
      ? `<div class="small mt-2"><strong>Reason:</strong> ${escapeHtml(r.reason)}</div>`
      : '';
    const supRemarks = r.supervisor_remarks
      ? `<div class="small text-muted mt-1"><em>Your remarks: ${escapeHtml(r.supervisor_remarks)}</em></div>`
      : '';

    const statusBadge = {
      PENDING:   'bg-warning text-dark',
      APPROVED:  'bg-success',
      REJECTED:  'bg-danger',
      CANCELLED: 'bg-secondary',
    }[r.status] || 'bg-secondary';

    const decidedLine = r.decided_at
      ? `<div class="small text-muted mt-1">
           <i class="bi bi-clock-history"></i> Decided: ${escapeHtml(r.decided_at)}
         </div>`
      : '';

    // Action panel — only on Pending tab
    const actions = (view === 'pending') ? `
        <hr class="my-2">
        <div class="mb-2">
          <textarea id="rmk_${r.id}" rows="2" class="form-control form-control-sm"
                    placeholder="Decision remarks (optional)..."></textarea>
        </div>
        <div class="d-flex gap-2">
          <button id="btnRej_${r.id}" class="btn btn-outline-danger btn-sm flex-grow-1">
            <i class="bi bi-x-circle"></i> Reject
          </button>
          <button id="btnApv_${r.id}" class="btn btn-success btn-sm flex-grow-1">
            <i class="bi bi-check2-circle"></i> Approve
          </button>
        </div>` : '';

    return `
    <div class="card shadow-sm mb-3">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <div class="fw-bold">${escapeHtml(r.full_name || r.staff_id)}</div>
            <small class="text-muted">
              ID: ${escapeHtml(r.staff_id)}${r.position ? ' · ' + escapeHtml(r.position) : ''}
            </small>
          </div>
          <div class="text-end">
            <span class="badge bg-primary d-block mb-1">${r.leave_type}</span>
            <span class="badge ${statusBadge}">${r.status}</span>
          </div>
        </div>
        <div class="small">
          <i class="bi bi-calendar-event"></i> ${range}
          <span class="badge bg-light text-dark ms-1">${r.days_count} day${r.days_count==1?'':'s'}</span>
        </div>
        ${reason}
        ${mc}
        ${supRemarks}
        ${decidedLine}
        ${actions}
      </div>
    </div>`;
  }

  async function decide(leaveId, action) {
    const remarks = (el(`rmk_${leaveId}`) || {}).value || '';
    const verb = action === 'approve' ? 'APPROVE' : 'REJECT';
    if (!confirm(`${verb} this leave request?`)) return;

    const apv = el(`btnApv_${leaveId}`);
    const rej = el(`btnRej_${leaveId}`);
    if (apv) apv.disabled = true;
    if (rej) rej.disabled = true;

    try {
      const r = await fetch(`${API}/supervisor_decide.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          staff_id: currentStaff.staff_id, pin: supPin,
          leave_id: leaveId, action, remarks
        })
      });
      const d = await r.json();
      if (!d.ok) throw new Error(d.message || 'Failed');
      // refresh the current tab so the just-decided record moves into history
      switchTab(activeView);
    } catch (err) {
      alert(err.message);
      if (apv) apv.disabled = false;
      if (rej) rej.disabled = false;
    }
  }

  /* Update the red badge on the home-screen "Approve Leave" button */
  async function refreshBadge() {
    if (typeof currentStaff === 'undefined' || !currentStaff) return;
    if (Number(currentStaff.is_supervisor) !== 1) return;
    if (!supPin) return;
    try {
      const r = await fetch(`${API}/supervisor_pending.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ staff_id: currentStaff.staff_id, pin: supPin, view: 'pending' })
      });
      const d = await r.json();
      if (d.ok) updateBadge(d.pending_count);
    } catch (e) { /* ignore */ }
  }

  function updateBadge(n) {
    const b = el('approvalsBadge');
    if (!b) return;
    if (n > 0) { b.textContent = n; b.classList.remove('d-none'); }
    else       { b.classList.add('d-none'); }
  }

  function reset() {
    supPin = null;
    activeView = 'pending';
    el('rowSupervisor').classList.add('d-none');
    updateBadge(0);
  }

  function escapeHtml(s) {
    return (s || '').replace(/[&<>"']/g, (c) => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    })[c]);
  }

  function init() {
    el('btnOpenApprovals').addEventListener('click', open);
    el('btnBackFromApprovals').addEventListener('click', close);
    el('btnUnlockApprovals').addEventListener('click', unlock);
    el('btnRefreshApprovals').addEventListener('click', () => switchTab(activeView));
    el('inpSupPin').addEventListener('keydown', (e) => {
      if (e.key === 'Enter') unlock();
    });
    ['pending','upcoming','history'].forEach((v) => {
      const t = el('tab_' + v);
      if (t) t.addEventListener('click', (e) => { e.preventDefault(); switchTab(v); });
    });
  }

  return { init, reset, refreshBadge };
})();

document.addEventListener('DOMContentLoaded', Approvals.init);
