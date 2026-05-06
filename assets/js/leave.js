/* ===================================================
 * leave.js — Staff leave application screen
 * Wires:
 *   #btnOpenLeave   → open the leave screen
 *   #btnBackFromLeave → return to clock screen
 *   submit form     → POST /api/leave_apply.php
 *   refresh list    → GET /api/leave_my.php
 * Requires `currentStaff` (set by app.js after login).
 * =================================================== */

const Leave = (() => {
  const LV_API = './api';

  function el(id) { return document.getElementById(id); }

  function open() {
    if (typeof currentStaff === 'undefined' || !currentStaff) {
      alert('Please sign in first.');
      return;
    }
    Cam.stop();   // free camera while on leave screen
    el('screenClock').classList.add('d-none');
    el('screenLeave').classList.remove('d-none');
    presetDates();
    refreshBalance();
    refreshList();
  }

  function close() {
    el('screenLeave').classList.add('d-none');
    el('screenClock').classList.remove('d-none');
    // restart camera so user can clock again
    if (typeof startCamera === 'function') startCamera();
  }

  function presetDates() {
    const today = new Date().toISOString().slice(0, 10);
    if (!el('lvStart').value) el('lvStart').value = today;
    if (!el('lvEnd').value)   el('lvEnd').value   = today;
    onChangeAny();
  }

  function onChangeAny() {
    const type    = el('lvType').value;
    const dayType = el('lvDayType').value;
    const start   = el('lvStart').value;
    const end     = el('lvEnd').value;

    // MC field visibility (always required for SICK)
    el('lvMcBox').classList.toggle('d-none', type !== 'SICK');

    // If half-day chosen → force same day
    if (dayType === 'AM' || dayType === 'PM') {
      if (start) el('lvEnd').value = start;
    }

    // Calculate days
    el('lvDaysCalc').textContent = calcDays(
      el('lvStart').value, el('lvEnd').value, el('lvDayType').value
    ).toString();
  }

  function calcDays(s, e, dt) {
    if (!s || !e) return 0;
    const sd = new Date(s), ed = new Date(e);
    if (ed < sd) return 0;
    if (dt === 'AM' || dt === 'PM') return s === e ? 0.5 : 0;
    return Math.round((ed - sd) / 86400000) + 1;
  }

  async function refreshBalance() {
    const box = el('balBox');
    box.innerHTML = '<div class="col-12 text-muted">Loading...</div>';
    el('lblBalYear').textContent = new Date().getFullYear();
    try {
      const r = await fetch(`${LV_API}/leave_balance.php?staff_id=${encodeURIComponent(currentStaff.staff_id)}`);
      const d = await r.json();
      if (!d.ok) throw new Error(d.message || 'Failed to load');
      const b = d.balance;
      box.innerHTML = `
        <div class="col-4">
          <div class="border rounded p-2 text-center">
            <div class="fw-bold text-primary">${b.annual_left}</div>
            <small class="text-muted">Annual<br>(of ${b.annual_total})</small>
          </div>
        </div>
        <div class="col-4">
          <div class="border rounded p-2 text-center">
            <div class="fw-bold text-success">${b.sick_left}</div>
            <small class="text-muted">Sick<br>(of ${b.sick_total})</small>
          </div>
        </div>
        <div class="col-4">
          <div class="border rounded p-2 text-center">
            <div class="fw-bold text-warning">${b.hosp_left}</div>
            <small class="text-muted">Hosp.<br>(of ${b.hosp_total})</small>
          </div>
        </div>
        <div class="col-12 small text-muted text-center mt-1">
          Emergency leave deducts from Annual.
        </div>`;
    } catch (err) {
      box.innerHTML = `<div class="col-12 text-danger small">${err.message}</div>`;
    }
  }

  async function refreshList() {
    const list = el('myLeaveList');
    list.innerHTML = '<div class="list-group-item text-muted small text-center">Loading...</div>';
    try {
      const r = await fetch(`${LV_API}/leave_my.php?staff_id=${encodeURIComponent(currentStaff.staff_id)}`);
      const d = await r.json();
      if (!d.ok) throw new Error(d.message || 'Failed to load');
      if (!d.leaves.length) {
        list.innerHTML = '<div class="list-group-item text-muted small text-center">No applications yet.</div>';
        return;
      }
      list.innerHTML = d.leaves.map(renderRow).join('');
    } catch (err) {
      list.innerHTML = `<div class="list-group-item text-danger small">${err.message}</div>`;
    }
  }

  function renderRow(r) {
    const badge = {
      PENDING:  'bg-warning text-dark',
      APPROVED: 'bg-success',
      REJECTED: 'bg-danger',
      CANCELLED:'bg-secondary',
    }[r.status] || 'bg-secondary';

    const range = r.start_date === r.end_date
      ? r.start_date + (r.day_type !== 'FULL' ? ` (${r.day_type})` : '')
      : `${r.start_date} → ${r.end_date}`;

    const mc = r.mc_url
      ? `<a href="${r.mc_url}" target="_blank" class="small"><i class="bi bi-paperclip"></i> MC</a>`
      : '';

    const remarks = r.supervisor_remarks
      ? `<div class="small text-muted mt-1"><em>Supervisor: ${escapeHtml(r.supervisor_remarks)}</em></div>`
      : '';

    return `
      <div class="list-group-item">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="fw-semibold">${r.leave_type} <small class="text-muted">· ${r.days_count}d</small></div>
            <div class="small text-muted">${range}</div>
            ${r.reason ? `<div class="small">${escapeHtml(r.reason)}</div>` : ''}
            ${remarks}
          </div>
          <div class="text-end">
            <span class="badge ${badge}">${r.status}</span>
            <div>${mc}</div>
          </div>
        </div>
      </div>`;
  }

  function escapeHtml(s) {
    return (s || '').replace(/[&<>"']/g, (c) => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    })[c]);
  }

  async function submit() {
    if (!navigator.onLine) {
      showErr('You are offline — please connect to the internet to submit a leave request.');
      return;
    }
    el('lvErr').classList.add('d-none');
    el('lvOk').classList.add('d-none');

    const type    = el('lvType').value;
    const dayType = el('lvDayType').value;
    const start   = el('lvStart').value;
    const end     = el('lvEnd').value;
    const reason  = el('lvReason').value.trim();
    const mcFile  = el('lvMc').files[0];

    if (!start || !end)         return showErr('Please choose start and end dates.');
    if (calcDays(start, end, dayType) <= 0) return showErr('Invalid date range.');
    if (type === 'SICK' && !mcFile) return showErr('Sick leave requires a Medical Certificate upload.');
    if (mcFile && mcFile.size > 5 * 1024 * 1024) return showErr('MC file is larger than 5 MB.');

    const fd = new FormData();
    fd.append('staff_id',   currentStaff.staff_id);
    fd.append('leave_type', type);
    fd.append('start_date', start);
    fd.append('end_date',   end);
    fd.append('day_type',   dayType);
    fd.append('reason',     reason);
    if (mcFile) fd.append('mc', mcFile);

    el('btnSubmitLeave').disabled = true;
    el('btnSubmitLeave').innerHTML = '<i class="bi bi-hourglass-split"></i> Submitting...';

    try {
      const r = await fetch(`${LV_API}/leave_apply.php`, { method: 'POST', body: fd });
      const d = await r.json();
      if (!d.ok) throw new Error(d.message || 'Submission failed');

      let okMsg = d.message || 'Submitted.';
      if (d.has_supervisor === false) {
        okMsg += ' (No supervisor assigned — admin will review.)';
      }
      el('lvOk').textContent = okMsg;
      el('lvOk').classList.remove('d-none');

      // reset form
      el('lvReason').value = '';
      el('lvMc').value = '';
      refreshBalance();
      refreshList();
    } catch (err) {
      showErr(err.message);
    } finally {
      el('btnSubmitLeave').disabled = false;
      el('btnSubmitLeave').innerHTML = '<i class="bi bi-send"></i> Submit Application';
    }
  }

  function showErr(msg) {
    const el2 = el('lvErr');
    el2.textContent = msg;
    el2.classList.remove('d-none');
  }

  function init() {
    el('btnOpenLeave').addEventListener('click', open);
    el('btnBackFromLeave').addEventListener('click', close);
    el('btnSubmitLeave').addEventListener('click', submit);
    el('btnRefreshLeaves').addEventListener('click', () => { refreshBalance(); refreshList(); });
    ['lvType','lvDayType','lvStart','lvEnd'].forEach((id) =>
      el(id).addEventListener('change', onChangeAny));
  }

  return { init };
})();

document.addEventListener('DOMContentLoaded', Leave.init);
