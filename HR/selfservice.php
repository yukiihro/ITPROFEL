<?php
declare(strict_types=1);
session_start();
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    header('Location: ../root/index.php');
    exit;
}
$user = $_SESSION['user'];
$fullName = (string)($user['fullName'] ?? $user['name'] ?? 'Employee');
$dept = (string)($user['department'] ?? '');
$role = (string)($user['role'] ?? '');
$page = strtolower(trim((string)($_GET['page'] ?? 'attendance')));
if (!in_array($page, ['attendance', 'leave'], true)) $page = 'attendance';
session_write_close();
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
$deptHome = [
    'finance' => '../FINANCE/index.php',
    'hr' => 'index.php',
    'sales' => '../SALES/index.php',
    'inventory' => '../INVENTORY/index.php',
    'production' => '../PRODUCTION/index.php',
    'procurement' => '../PROCUREMENT/index.php',
];
$home = $deptHome[strtolower($dept)] ?? '../root/index.php';
$pageTitle = $page === 'leave' ? 'Leave Request' : 'Attendance';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#9c2625">
    <title>D.E.V.S | <?php echo h($pageTitle); ?></title>
    <link rel="stylesheet" href="style.css?v=20261130redtheme4">
    <style>
        body { margin:0; background:#f3f4f6; }
        .ss-app { min-height:100vh; display:flex; flex-direction:column; }
        .ss-topbar {
            position:sticky; top:0; z-index:20;
            display:flex; align-items:center; justify-content:space-between; gap:16px;
            padding:14px 24px; background:#9c2625; border-bottom:1px solid #8a1f1f; color:#fff;
        }
        .ss-topbar-left { display:flex; align-items:center; gap:14px; }
        .ss-brand-mark {
            width:42px; height:42px; border-radius:10px; background:#fff;
            display:flex; align-items:center; justify-content:center; border:1px solid rgba(255,255,255,.25);
        }
        .ss-brand-mark img { width:30px; height:30px; object-fit:contain; }
        .ss-topbar-context span {
            display:block; font-size:11px; font-weight:700; color:rgba(255,255,255,.85);
            text-transform:uppercase; letter-spacing:.06em; margin-bottom:2px;
        }
        .ss-topbar-context strong { display:block; font-size:22px; color:#fff; line-height:1.2; }
        .ss-topbar-right { display:flex; align-items:center; gap:14px; }
        .ss-user { text-align:right; }
        .ss-user strong { display:block; font-size:14px; color:#fff; }
        .ss-user span { display:block; font-size:12px; color:rgba(255,255,255,.85); }
        .ss-avatar {
            width:40px; height:40px; border-radius:50%; background:#fff; color:#9c2625;
            display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px;
        }
        .ss-back {
            display:inline-flex; align-items:center; gap:6px; padding:9px 14px;
            border-radius:8px; border:1px solid rgba(255,255,255,.35); background:rgba(255,255,255,.12);
            color:#fff; text-decoration:none; font-size:13px; font-weight:600;
        }
        .ss-back:hover { background:rgba(255,255,255,.2); }
        .ss-body { padding:24px; max-width:1280px; width:100%; box-sizing:border-box; margin:0 auto; }

        .ss-tabs { display:flex; gap:8px; margin-bottom:18px; }
        .ss-tab {
            padding:10px 18px; border-radius:8px; text-decoration:none; font-size:14px; font-weight:600;
            border:1px solid #e5e7eb; background:#fff; color:#374151;
        }
        .ss-tab.active { background:#9c2625; color:#fff; border-color:#9c2625; }
        .ss-card {
            background:#fff; border:1px solid #e5e7eb; border-radius:12px;
            box-shadow:0 1px 2px rgba(0,0,0,.04); margin-bottom:20px; overflow:hidden;
        }
        .ss-card-head {
            padding:18px 20px; border-bottom:1px solid #eef2f7;
            display:flex; align-items:flex-start; justify-content:space-between; gap:12px; flex-wrap:wrap;
        }
        .ss-card-head h3 { margin:0; font-size:18px; color:#111827; }
        .ss-card-head p { margin:5px 0 0; font-size:13px; color:#6b7280; }
        .ss-card-body { padding:20px; }
        .ss-msg { display:none; margin-bottom:16px; padding:12px 14px; border-radius:8px; font-size:14px; }
        .ss-msg.ok { display:block; background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; }
        .ss-msg.err { display:block; background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
        .ss-clock-row { display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; }
        .ss-clock { }
        .ss-clock-time { font-size:34px; font-weight:700; color:#111827; letter-spacing:.5px; line-height:1.1; }
        .ss-clock-date { margin-top:6px; font-size:14px; color:#6b7280; }
        .ss-actions { display:flex; gap:10px; flex-wrap:wrap; }
        .ss-btn {
            display:inline-flex; align-items:center; gap:8px; padding:11px 18px; border-radius:8px;
            border:1px solid transparent; font-size:14px; font-weight:600; cursor:pointer; font-family:inherit;
        }
        .ss-btn-primary { background:#9c2625; color:#fff; border-color:#9c2625; }
        .ss-btn-primary:hover { background:#7f1d1d; }
        .ss-btn-outline { background:#fff; color:#374151; border-color:#d1d5db; }
        .ss-btn-outline:hover { background:#f9fafb; }
        .ss-btn:disabled { opacity:.6; cursor:not-allowed; }
        .ss-form-grid { display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:16px; }
        .ss-field label { display:block; margin-bottom:6px; font-size:13px; font-weight:600; color:#374151; }
        .ss-field input, .ss-field select, .ss-field textarea {
            width:100%; box-sizing:border-box; padding:11px 12px; border:1px solid #d1d5db;
            border-radius:8px; font:inherit; font-size:14px; color:#111827; background:#fff;
        }
        .ss-field input:focus, .ss-field select:focus, .ss-field textarea:focus {
            outline:none; border-color:#9c2625; box-shadow:0 0 0 3px rgba(156,38,37,.08);
        }
        .ss-field textarea { min-height:110px; resize:vertical; }
        .ss-field-full { grid-column:1 / -1; }
        .ss-form-actions { margin-top:18px; display:flex; gap:10px; flex-wrap:wrap; }
        .ss-table-wrap { overflow:auto; }
        .ss-table { width:100%; border-collapse:collapse; min-width:640px; }
        .ss-table th, .ss-table td { padding:13px 16px; text-align:left; border-bottom:1px solid #eef2f7; font-size:14px; vertical-align:middle; }
        .ss-table th {
            font-size:12px; font-weight:700; color:#6b7280; text-transform:uppercase;
            letter-spacing:.05em; background:#fafafa;
        }
        .ss-table tbody tr:hover { background:#fcfcfd; }
        .ss-pill { display:inline-flex; align-items:center; padding:5px 10px; border-radius:999px; font-size:12px; font-weight:700; }
        .ss-pill-pending { background:#fff7ed; color:#c2410c; }
        .ss-pill-approved, .ss-pill-present { background:#ecfdf5; color:#047857; }
        .ss-pill-rejected, .ss-pill-absent { background:#fef2f2; color:#b91c1c; }
        .ss-pill-late { background:#fffbeb; color:#b45309; }
        .ss-empty { padding:22px 16px; text-align:center; color:#6b7280; font-size:14px; }
        .ss-note { font-size:12px; color:#6b7280; margin-top:10px; }
        @media (max-width: 900px) { .ss-form-grid { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 700px) {
            .ss-topbar { padding:14px 16px; flex-wrap:wrap; }
            .ss-body { padding:16px; }
            .ss-topbar-right { width:100%; justify-content:space-between; }
            .ss-user { text-align:left; }
            .ss-form-grid { grid-template-columns: 1fr; }
            .ss-clock-time { font-size:30px; }
        }
    </style>
</head>
<body>
<div class="ss-app">
    <header class="ss-topbar">
        <div class="ss-topbar-left">
            <div class="ss-brand-mark"><img src="assets/logo.png" alt="DEVS logo"></div>
            <div class="ss-topbar-context">
                <span>HR</span>
                <strong><?php echo h($pageTitle); ?></strong>
            </div>
        </div>
        <div class="ss-topbar-right">
            <a class="ss-back" href="<?php echo h($home); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                Back to module
            </a>
            <div class="ss-user">
                <strong><?php echo h($fullName); ?></strong>
                <span><?php echo h($dept !== '' ? $dept : 'Employee'); ?><?php echo $role !== '' ? ' &middot; ' . h($role) : ''; ?></span>
            </div>
            <div class="ss-avatar" aria-hidden="true"><?php echo h(strtoupper(substr($fullName, 0, 1))); ?></div>
        </div>
    </header>

    <main class="ss-body">


        <div class="ss-tabs" aria-label="HR self-service pages">
            <a class="ss-tab <?php echo $page === 'attendance' ? 'active' : ''; ?>" href="selfservice.php?page=attendance">Attendance</a>
            <a class="ss-tab <?php echo $page === 'leave' ? 'active' : ''; ?>" href="selfservice.php?page=leave">Leave Request</a>
        </div>

        <?php if ($page === 'attendance'): ?>
        <section class="ss-card">
            <div class="ss-card-head">
                <div>
                    <h3>Log Attendance</h3>
                    
                </div>
            </div>
            <div class="ss-card-body">
                <div id="attMsg" class="ss-msg"></div>
                <div class="ss-clock-row">
                    <div class="ss-clock">
                        <div class="ss-clock-time" id="liveClock">--:--:--</div>
                        <div class="ss-clock-date" id="liveDate"></div>
                    </div>
                    <div class="ss-actions">
                        <button type="button" class="ss-btn ss-btn-primary" id="btnClockIn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2.5"/></svg>
                            Clock In
                        </button>
                        <button type="button" class="ss-btn ss-btn-outline" id="btnClockOut">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
                            Clock Out
                        </button>
                        <button type="button" class="ss-btn ss-btn-outline" id="btnRefreshAtt">Refresh</button>
                    </div>
                </div>
                
            </div>
        </section>

        <section class="ss-card">
            <div class="ss-card-head">
                <div>
                    <h3>My Attendance Records</h3>
                    
                </div>
            </div>
            <div class="ss-table-wrap">
                <table class="ss-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Time In</th>
                            <th>Time Out</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="attBody">
                        <tr><td colspan="4" class="ss-empty">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <?php else: ?>
        <section class="ss-card">
            <div class="ss-card-head">
                <div>
                    <h3>Request Leave</h3>
                    
                </div>
            </div>
            <div class="ss-card-body">
                <div id="leaveMsg" class="ss-msg"></div>
                <form id="leaveForm">
                    <div class="ss-form-grid">
                        <div class="ss-field">
                            <label for="leaveType">Leave Type</label>
                            <select id="leaveType" required>
                                <option value="Vacation Leave">Vacation Leave</option>
                                <option value="Sick Leave">Sick Leave</option>
                                <option value="Emergency Leave">Emergency Leave</option>
                                <option value="Personal Leave">Personal Leave</option>
                                <option value="Maternity Leave">Maternity Leave</option>
                                <option value="Paternity Leave">Paternity Leave</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="ss-field">
                            <label for="leaveFrom">Start Date</label>
                            <input type="date" id="leaveFrom" required>
                        </div>
                        <div class="ss-field">
                            <label for="leaveTo">End Date</label>
                            <input type="date" id="leaveTo" required>
                        </div>
                        <div class="ss-field ss-field-full">
                            <label for="leaveReason">Reason</label>
                            <textarea id="leaveReason" placeholder="Enter the reason for your leave request" required></textarea>
                        </div>
                    </div>
                    <div class="ss-form-actions">
                        <button type="submit" class="ss-btn ss-btn-primary" id="btnSubmitLeave">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22 11 13 2 9z"/></svg>
                            Submit Leave Request
                        </button>
                        <button type="reset" class="ss-btn ss-btn-outline">Clear</button>
                    </div>
                    
                </form>
            </div>
        </section>

        <section class="ss-card">
            <div class="ss-card-head">
                <div>
                    <h3>My Leave Requests</h3>
                    
                </div>
                <div class="ss-actions">
                    <button type="button" class="ss-btn ss-btn-outline" id="btnRefreshLeave">Refresh</button>
                </div>
            </div>
            <div class="ss-table-wrap">
                <table class="ss-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>From</th>
                            <th>To</th>
                            <th>Reason</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="leaveBody">
                        <tr><td colspan="5" class="ss-empty">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>
    </main>
</div>

<script>
(function () {
    var page = <?php echo json_encode($page); ?>;
    var API = 'api.php';

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function fmtTime(t) {
        if (!t) return '-';
        var m = String(t).match(/^(\d{1,2}):(\d{2})/);
        if (!m) return esc(t);
        var h = parseInt(m[1], 10), min = m[2], ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12; if (h === 0) h = 12;
        return h + ':' + min + ' ' + ampm;
    }
    function fmtDate(d) {
        if (!d) return '-';
        var dt = new Date(String(d).replace(' ', 'T'));
        if (isNaN(dt.getTime())) return esc(d);
        return dt.toLocaleDateString(undefined, {year:'numeric', month:'short', day:'numeric'});
    }
    function pill(status) {
        var s = String(status || '').toLowerCase();
        var cls = 'ss-pill-pending';
        if (s === 'approved' || s === 'present') cls = 'ss-pill-approved';
        else if (s === 'rejected' || s === 'absent') cls = 'ss-pill-rejected';
        else if (s === 'late') cls = 'ss-pill-late';
        return '<span class="ss-pill ' + cls + '">' + esc(status || 'Pending') + '</span>';
    }
    function showMsg(id, text, ok) {
        var el = document.getElementById(id);
        if (!el) return;
        el.className = 'ss-msg ' + (ok ? 'ok' : 'err');
        el.textContent = text;
    }
    async function apiGet(action) {
        var res = await fetch(API + '?action=' + encodeURIComponent(action), { credentials: 'same-origin' });
        return res.json();
    }
    async function apiPost(action, body) {
        var res = await fetch(API + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body || {})
        });
        return res.json();
    }

    if (page === 'attendance') {
        var clockEl = document.getElementById('liveClock');
        var dateEl = document.getElementById('liveDate');
        function tick() {
            var now = new Date();
            if (clockEl) clockEl.textContent = now.toLocaleTimeString([], {hour:'2-digit', minute:'2-digit', second:'2-digit'});
            if (dateEl) dateEl.textContent = now.toLocaleDateString([], {weekday:'long', year:'numeric', month:'long', day:'numeric'});
        }
        tick(); setInterval(tick, 1000);

        async function loadAttendance() {
            var body = document.getElementById('attBody');
            try {
                var data = await apiGet('attendance.my');
                var rows = (data && data.attendance) || [];
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="4" class="ss-empty">No attendance records yet.</td></tr>';
                    return;
                }
                body.innerHTML = rows.map(function (r) {
                    return '<tr>' +
                        '<td>' + fmtDate(r.date) + '</td>' +
                        '<td>' + fmtTime(r.timeIn) + '</td>' +
                        '<td>' + fmtTime(r.timeOut) + '</td>' +
                        '<td>' + pill(r.status) + '</td>' +
                    '</tr>';
                }).join('');
            } catch (e) {
                body.innerHTML = '<tr><td colspan="4" class="ss-empty">Failed to load attendance records.</td></tr>';
            }
        }

        async function doClock(mode) {
            var btnIn = document.getElementById('btnClockIn');
            var btnOut = document.getElementById('btnClockOut');
            btnIn.disabled = true; btnOut.disabled = true;
            try {
                var data = await apiPost('attendance.log', { mode: mode });
                showMsg('attMsg', data.message || (data.ok ? 'Attendance logged.' : 'Failed to log attendance.'), !!data.ok);
                if (data.ok) await loadAttendance();
            } catch (e) {
                showMsg('attMsg', 'Network error while logging attendance.', false);
            } finally {
                btnIn.disabled = false; btnOut.disabled = false;
            }
        }

        document.getElementById('btnClockIn').addEventListener('click', function () { doClock('in'); });
        document.getElementById('btnClockOut').addEventListener('click', function () { doClock('out'); });
        document.getElementById('btnRefreshAtt').addEventListener('click', loadAttendance);
        loadAttendance();
    }

    if (page === 'leave') {
        async function loadLeaves() {
            var body = document.getElementById('leaveBody');
            try {
                var data = await apiGet('leave.my');
                var rows = (data && data.leaves) || [];
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="5" class="ss-empty">No leave requests yet.</td></tr>';
                    return;
                }
                body.innerHTML = rows.map(function (r) {
                    return '<tr>' +
                        '<td>' + esc(r.type) + '</td>' +
                        '<td>' + fmtDate(r.from) + '</td>' +
                        '<td>' + fmtDate(r.to) + '</td>' +
                        '<td>' + esc(r.reason || '-') + '</td>' +
                        '<td>' + pill(r.status) + '</td>' +
                    '</tr>';
                }).join('');
            } catch (e) {
                body.innerHTML = '<tr><td colspan="5" class="ss-empty">Failed to load leave requests.</td></tr>';
            }
        }

        document.getElementById('leaveForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            var btn = document.getElementById('btnSubmitLeave');
            btn.disabled = true;
            try {
                var payload = {
                    type: document.getElementById('leaveType').value,
                    from: document.getElementById('leaveFrom').value,
                    to: document.getElementById('leaveTo').value,
                    reason: document.getElementById('leaveReason').value.trim()
                };
                var data = await apiPost('leave.request', payload);
                showMsg('leaveMsg', data.message || (data.ok ? 'Leave request submitted.' : 'Failed to submit leave request.'), !!data.ok);
                if (data.ok) {
                    document.getElementById('leaveForm').reset();
                    await loadLeaves();
                }
            } catch (err) {
                showMsg('leaveMsg', 'Network error while submitting leave request.', false);
            } finally {
                btn.disabled = false;
            }
        });
        document.getElementById('btnRefreshLeave').addEventListener('click', loadLeaves);
        loadLeaves();
    }
})();
</script>
</body>
</html>
