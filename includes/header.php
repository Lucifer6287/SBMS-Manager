<?php
// ============================================================
//  SBMS v4 — Header (notifications + theme + settings)
// ============================================================
$user    = currentUser();
$uName   = $user['name'] ?? '';
$uRole   = $user['role'] ?? 'Staff';
$uInit   = strtoupper(substr($uName, 0, 1));
$curPage = $curPage ?? 'dashboard';
$B       = BASE_PATH;

$roleColors = ['Admin'=>'re','Manager'=>'am','HR'=>'pu','Staff'=>'bl'];
$roleColor  = $roleColors[$uRole] ?? 'bl';

$navItems = [
    'Main' => [
        ['pg'=>'dashboard',  'ic'=>'🏠', 'label'=>'Dashboard'],
      ['pg'=>'analytics',  'ic'=>'📊', 'label'=>'Analytics'],
      ['pg'=>'project_management', 'ic'=>'🗂️', 'label'=>'Projects'],
        ['pg'=>'orders',     'ic'=>'🧾', 'label'=>'Orders',   'badge'=>true],
        ['pg'=>'events',     'ic'=>'📆', 'label'=>'Events'],
    ],
    'Inventory' => [
        ['pg'=>'products',  'ic'=>'📦', 'label'=>'Products'],
        ['pg'=>'invoices',  'ic'=>'🧮', 'label'=>'Invoices'],
    ],
    'Finance' => [
        ['pg'=>'expenses',  'ic'=>'💸', 'label'=>'Expenses'],
        ['pg'=>'payroll',   'ic'=>'💰', 'label'=>'Payroll'],
        ['pg'=>'sales',     'ic'=>'📈', 'label'=>'All Sales'],
    ],
    'HRMS' => [
        ['pg'=>'employees',    'ic'=>'👥', 'label'=>'Employees'],
        ['pg'=>'resumes',      'ic'=>'📄', 'label'=>'Resumes'],
        ['pg'=>'recruitment',  'ic'=>'🎯', 'label'=>'Recruitment'],
        ['pg'=>'attendance',   'ic'=>'📅', 'label'=>'Attendance'],
        ['pg'=>'leaves',       'ic'=>'🏖️','label'=>'Leave Mgmt',  'badge_leave'=>true],
        ['pg'=>'performance',  'ic'=>'⭐', 'label'=>'Performance'],
        ['pg'=>'shifts',       'ic'=>'🕐', 'label'=>'Shifts'],
    ],
    'Comms' => [
        ['pg'=>'announcements','ic'=>'📢','label'=>'Announcements'],
      ['pg'=>'clients',      'ic'=>'🤝','label'=>'Clients'],
    ],
    'System' => [
        ['pg'=>'admin',       'ic'=>'⚙️','label'=>'Admin Panel'],
        ['pg'=>'id_cards',    'ic'=>'🪪','label'=>'ID Cards', 'admin_only'=>true],
    ],
];

// Fetch notification data
try {
    $pendingOrders = row("SELECT COUNT(*) c FROM orders WHERE status IN ('Pending','Processing')")['c'] ?? 0;
    $pendingLeaves = row("SELECT COUNT(*) c FROM leave_requests WHERE status='Pending'")['c'] ?? 0;
    $pendingPerms  = row("SELECT COUNT(*) c FROM permission_requests WHERE status='Pending'")['c'] ?? 0;
    $lowStock      = row("SELECT COUNT(*) c FROM products WHERE stock <= 5 AND stock >= 0")['c'] ?? 0;
    $overdueInv    = row("SELECT COUNT(*) c FROM invoices WHERE status NOT IN ('Paid','Cancelled') AND due_date < CURDATE()")['c'] ?? 0;
    $totalNotifs   = $pendingLeaves + $pendingPerms + ($lowStock > 0 ? 1 : 0) + $overdueInv;
} catch(Exception $e) {
    $pendingOrders=$pendingLeaves=$pendingPerms=$lowStock=$overdueInv=$totalNotifs=0;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'SBMS') ?> — Business Manager</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📊</text></svg>">
<link rel="stylesheet" href="<?= $B ?>/assets/css/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
// Apply saved theme immediately (before paint)
(function(){
  const t = localStorage.getItem('sbms_theme') || 'dark';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
</head>
<body>
<div class="wrap">
  <aside class="sb" id="sidebar">
    <div class="sb-logo">
      <div class="logo-ic">📊</div>
      <div style="min-width:0">
        <div class="logo-nm">SBMS</div>
        <div class="logo-sub">Business Manager</div>
      </div>
    </div>
    <nav class="sb-nav">
      <?php foreach ($navItems as $sec => $items): ?>
      <div class="nav-sec"><?= $sec ?></div>
      <?php foreach ($items as $item):
        if (!empty($item['admin_only']) && !isAdmin()) continue;
        if (!canRead($item['pg']) && !in_array($item['pg'],['dashboard','events','announcements','resumes'])) continue;
        $isActive = ($curPage === $item['pg']);
        $badge = '';
        if (!empty($item['badge']) && $pendingOrders > 0)
          $badge = "<span class='nav-badge'>{$pendingOrders}</span>";
        if (!empty($item['badge_leave']) && $pendingLeaves > 0 && in_array($uRole,['Admin','HR','Manager']))
          $badge = "<span class='nav-badge red'>{$pendingLeaves}</span>";
      ?>
      <a class="nav-a <?= $isActive ? 'active' : '' ?>" href="<?= $B ?>/modules/<?= $item['pg'] ?>.php">
        <span class="nav-ic"><?= $item['ic'] ?></span>
        <span class="nav-txt"><?= $item['label'] ?></span>
        <?= $badge ?>
      </a>
      <?php endforeach; endforeach; ?>
    </nav>
    <div class="sb-foot">
      <div class="u-card">
        <div class="av av-sm"><?= htmlspecialchars($uInit) ?></div>
        <div class="f1" style="min-width:0">
          <div class="u-nm text-ellipsis"><?= htmlspecialchars($uName) ?></div>
          <div class="u-rl"><span class="b <?= $roleColor ?>" style="font-size:9px;padding:1px 5px"><?= $uRole ?></span></div>
        </div>
        <a class="u-out" href="<?= $B ?>/api/auth.php?action=logout" title="Logout">⎋</a>
      </div>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="tb-l">
        <button class="tb-btn" id="hambtn" style="display:none"
          onclick="document.getElementById('sidebar').classList.toggle('mob-open')">☰</button>
        <div>
          <h1><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h1>
          <p><?= htmlspecialchars($pageSubtitle ?? '') ?></p>
        </div>
      </div>
      <div class="tb-r">
        <div class="srch"><span style="color:var(--tm)">🔍</span>
          <input type="text" placeholder="Search…" id="globalSearch" oninput="globalSearchFn(this.value)">
        </div>

        <!-- Theme Toggle -->
        <button class="tb-btn" id="themeBtn" onclick="toggleTheme()" title="Toggle light/dark mode">🌙</button>

        <!-- NOTIFICATIONS (fixed - now works properly) -->
        <div class="notif-wrap">
          <button class="tb-btn" id="notifBtn" onclick="toggleNotif(event)" title="Notifications">
            🔔
            <?php if ($totalNotifs > 0): ?>
            <span class="notif-dot" id="notifDot"></span>
            <?php endif; ?>
          </button>
          <div class="notif-panel" id="notifPanel">
            <div class="notif-h">
              <span class="notif-h-t">Notifications</span>
              <?php if ($totalNotifs > 0): ?>
              <span class="b re"><?= $totalNotifs ?> new</span>
              <?php else: ?>
              <span class="b gy">All clear</span>
              <?php endif; ?>
            </div>
            <?php if ($pendingLeaves > 0): ?>
            <div class="notif-item" onclick="location.href='<?= $B ?>/modules/leaves.php'">
              <div class="notif-item-dot" style="background:var(--acc)"></div>
              <div>
                <div class="notif-item-txt">🏖️ <strong><?= $pendingLeaves ?> leave request<?= $pendingLeaves>1?'s':'' ?></strong> pending approval</div>
                <div class="notif-item-time">Click to review</div>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($pendingOrders > 0): ?>
            <div class="notif-item" onclick="location.href='<?= $B ?>/modules/orders.php'">
              <div class="notif-item-dot" style="background:var(--blu)"></div>
              <div>
                <div class="notif-item-txt">🧾 <strong><?= $pendingOrders ?> order<?= $pendingOrders>1?'s':'' ?></strong> need attention</div>
                <div class="notif-item-time">Click to manage</div>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($lowStock > 0): ?>
            <div class="notif-item" onclick="location.href='<?= $B ?>/modules/products.php'">
              <div class="notif-item-dot" style="background:var(--red)"></div>
              <div>
                <div class="notif-item-txt">📦 <strong><?= $lowStock ?> product<?= $lowStock>1?'s':'' ?></strong> low or out of stock</div>
                <div class="notif-item-time">Click to restock</div>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($overdueInv > 0): ?>
            <div class="notif-item" onclick="location.href='<?= $B ?>/modules/invoices.php'">
              <div class="notif-item-dot" style="background:var(--red)"></div>
              <div>
                <div class="notif-item-txt">🧮 <strong><?= $overdueInv ?> invoice<?= $overdueInv>1?'s':'' ?></strong> overdue</div>
                <div class="notif-item-time">Click to follow up</div>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($pendingPerms > 0 && isAdmin()): ?>
            <div class="notif-item" onclick="location.href='<?= $B ?>/modules/admin.php#permissions'">
              <div class="notif-item-dot" style="background:var(--pur)"></div>
              <div>
                <div class="notif-item-txt">🔑 <strong><?= $pendingPerms ?> permission request<?= $pendingPerms>1?'s':'' ?></strong> pending</div>
                <div class="notif-item-time">Admin approval needed</div>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($totalNotifs === 0): ?>
            <div class="notif-empty">✅ All caught up! No new notifications.</div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Settings -->
        <button class="tb-btn" onclick="openM('moSettings')" title="Settings">⚙️</button>
      </div>
    </header>
    <main class="pg">

<!-- SETTINGS MODAL -->
<div class="mo" id="moSettings">
  <div class="mo-box mo-lg">
    <div class="mo-h"><div class="mo-t">⚙️ Settings</div><button class="mo-cl" onclick="closeM('moSettings')">✕</button></div>
    <div class="mo-b">
      <div class="tabs" id="setTabs">
        <button class="tab active" onclick="setTab('appearance',this)">🎨 Appearance</button>
        <button class="tab" onclick="setTab('profile',this)">👤 Profile</button>
        <button class="tab" onclick="setTab('notifications',this)">🔔 Notifications</button>
        <?php if (isAdmin()): ?><button class="tab" onclick="setTab('system',this)">🖥️ System</button><?php endif; ?>
      </div>

      <!-- Appearance -->
      <div id="set-appearance">
        <div class="fg">
          <label class="fl">Theme</label>
          <div class="flex gap3">
            <div class="theme-opt" id="opt-dark" onclick="setTheme('dark')" style="cursor:pointer;border:2px solid var(--acc);border-radius:10px;padding:14px 20px;background:#0a0b0f;flex:1;text-align:center;transition:.2s">
              <div style="font-size:24px;margin-bottom:6px">🌙</div>
              <div style="font-size:13px;font-weight:600;color:#f0f1f5">Dark Mode</div>
              <div style="font-size:11px;color:#555870;margin-top:2px">Easy on eyes</div>
            </div>
            <div class="theme-opt" id="opt-light" onclick="setTheme('light')" style="cursor:pointer;border:2px solid transparent;border-radius:10px;padding:14px 20px;background:#f8f9fa;flex:1;text-align:center;transition:.2s">
              <div style="font-size:24px;margin-bottom:6px">☀️</div>
              <div style="font-size:13px;font-weight:600;color:#111827">Light Mode</div>
              <div style="font-size:11px;color:#9ca3af;margin-top:2px">Clean & bright</div>
            </div>
          </div>
        </div>
        <div class="fg">
          <label class="fl">Sidebar Accent Color</label>
          <div class="flex gap2 fw">
            <?php foreach (['#f5a623'=>'Gold (Default)','#3b82f6'=>'Blue','#22c55e'=>'Green','#a855f7'=>'Purple','#ef4444'=>'Red','#06b6d4'=>'Cyan'] as $hex=>$name): ?>
            <div onclick="setAccent('<?= $hex ?>')" title="<?= $name ?>"
              style="width:36px;height:36px;border-radius:50%;background:<?= $hex ?>;cursor:pointer;border:3px solid transparent;transition:.2s"
              class="accent-opt" data-color="<?= $hex ?>"></div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="fg">
          <label class="fl">Font Size</label>
          <select class="fc" id="fontSize" onchange="applyFontSize(this.value)">
            <option value="14">Small (14px)</option>
            <option value="15" selected>Medium (15px) — Default</option>
            <option value="16">Large (16px)</option>
            <option value="17">Extra Large (17px)</option>
          </select>
        </div>
      </div>

      <!-- Profile -->
      <div id="set-profile" class="hidden">
        <div class="fgrid">
          <div class="fg"><label class="fl">Display Name</label><input class="fc" id="setProfName" value="<?= htmlspecialchars($uName) ?>"></div>
          <div class="fg"><label class="fl">Role</label><input class="fc" value="<?= htmlspecialchars($uRole) ?>" disabled></div>
        </div>
        <div class="fg"><label class="fl">Email</label><input class="fc" id="setProfEmail" value="<?= htmlspecialchars($user['email']??'') ?>"></div>
        <div class="fg"><label class="fl">New Password</label><input class="fc" id="setProfPass" type="password" placeholder="Leave blank to keep current"></div>
        <button class="btn btn-p" onclick="saveProfile()">💾 Update Profile</button>
      </div>

      <!-- Notifications -->
      <div id="set-notifications" class="hidden">
        <?php
        $notifSettings = [
          ['Low stock alerts', 'notif_stock', true],
          ['Leave request notifications', 'notif_leave', true],
          ['Overdue invoice alerts', 'notif_invoice', true],
          ['New order notifications', 'notif_orders', true],
          ['Payroll reminders', 'notif_payroll', true],
          ['Permission request alerts (Admin)', 'notif_perms', true],
        ];
        foreach ($notifSettings as [$label, $key, $default]):
        ?>
        <div class="flex jcsb aic" style="padding:10px 0;border-bottom:1px solid var(--bd)">
          <span class="tsm"><?= $label ?></span>
          <label style="cursor:pointer;position:relative;width:42px;height:22px">
            <input type="checkbox" id="<?= $key ?>" checked style="opacity:0;width:0;height:0;position:absolute">
            <span onclick="toggleNotifSetting('<?= $key ?>')" id="<?= $key ?>_toggle"
              style="position:absolute;inset:0;background:var(--grn);border-radius:99px;transition:.3s;cursor:pointer">
              <span style="position:absolute;left:3px;top:3px;width:16px;height:16px;background:#fff;border-radius:50%;transition:.3s;transform:translateX(18px)"></span>
            </span>
          </label>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- System (Admin only) -->
      <?php if (isAdmin()): ?>
      <div id="set-system" class="hidden">
        <div class="fgrid">
          <div class="fg"><label class="fl">Business Name</label><input class="fc" id="setSysBiz" value="SBMS Business"></div>
          <div class="fg"><label class="fl">Currency</label><select class="fc" id="setSysCur"><option>INR (₹)</option><option>USD ($)</option></select></div>
          <div class="fg"><label class="fl">Financial Year</label><select class="fc"><option>April – March</option><option>January – December</option></select></div>
          <div class="fg"><label class="fl">Date Format</label><select class="fc"><option>DD MMM YYYY</option><option>YYYY-MM-DD</option></select></div>
        </div>
        <div class="div"></div>
        <div class="flex gap3 fw">
          <button class="btn btn-s" onclick="toast('Settings saved!','s');closeM('moSettings')">💾 Save System Settings</button>
          <a class="btn btn-s" href="<?= $B ?>/schema.sql" download>🗄️ Download Schema</a>
          <button class="btn btn-d" onclick="toast('Reset disabled in production ⚠️','w')">⚠️ Reset Data</button>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <div class="mo-f">
      <button class="btn btn-s" onclick="closeM('moSettings')">Close</button>
    </div>
  </div>
</div>

<script>
const BASE = '<?= $B ?>';
const CURRENT_ROLE = '<?= $uRole ?>';
const IS_ADMIN = <?= isAdmin() ? 'true' : 'false' ?>;
const IS_HR = <?= isHR() ? 'true' : 'false' ?>;

// ── Mobile hamburger ─────────────────────────────────────
if (window.innerWidth <= 960) document.getElementById('hambtn').style.display = 'flex';
window.addEventListener('resize', () => {
  const h = document.getElementById('hambtn');
  if (h) h.style.display = window.innerWidth <= 960 ? 'flex' : 'none';
});
document.addEventListener('click', e => {
  const sb = document.getElementById('sidebar');
  if (sb && sb.classList.contains('mob-open') && !sb.contains(e.target) && e.target.id !== 'hambtn')
    sb.classList.remove('mob-open');
  // Close notif panel when clicking outside
  const np = document.getElementById('notifPanel');
  const nb = document.getElementById('notifBtn');
  if (np && np.classList.contains('open') && !np.contains(e.target) && !nb.contains(e.target))
    np.classList.remove('open');
});

// ── Chart colors helper ──────────────────────────────────
function getChartColors() {
  const cs = getComputedStyle(document.documentElement);
  return {
    text: cs.getPropertyValue('--t2').trim() || '#9ca3b8',
    muted: cs.getPropertyValue('--tm').trim() || '#555870',
    grid: (cs.getPropertyValue('--bd').trim() || '#2a2d38') + '44',
    border: cs.getPropertyValue('--bd').trim() || '#2a2d38',
    red: cs.getPropertyValue('--red').trim() || '#ef4444',
    green: cs.getPropertyValue('--grn').trim() || '#22c55e',
    blue: cs.getPropertyValue('--blu').trim() || '#3b82f6',
    accent: cs.getPropertyValue('--acc').trim() || '#f5a623',
    purple: cs.getPropertyValue('--pur').trim() || '#a855f7',
    cyan: cs.getPropertyValue('--cya').trim() || '#06b6d4',
  };
}
function updateChartDefaults() {
  if (typeof Chart === 'undefined') return;
  const c = getChartColors();
  Chart.defaults.color = c.text;
  Chart.defaults.borderColor = c.border;
  Chart.defaults.font.family = 'DM Sans';
}
updateChartDefaults();

// ── Toast ────────────────────────────────────────────────
function toast(msg, type = 's') {
  const tc = document.getElementById('tc');
  if (!tc) return;
  const icons = { s:'✅', e:'❌', w:'⚠️', i:'ℹ️' };
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<span>${icons[type]||'ℹ️'}</span><span>${msg}</span>`;
  tc.appendChild(el);
  setTimeout(() => { el.style.opacity='0'; el.style.transform='translateX(110%)'; el.style.transition='.3s'; }, 3200);
  setTimeout(() => el.remove(), 3500);
}

// ── Modals ───────────────────────────────────────────────
function openM(id)  { document.getElementById(id)?.classList.add('open'); }
function closeM(id) { document.getElementById(id)?.classList.remove('open'); }
document.addEventListener('click', e => {
  if (e.target.classList.contains('mo')) e.target.classList.remove('open');
});

// ── Notification panel ───────────────────────────────────
function toggleNotif(e) {
  e.stopPropagation();
  const p = document.getElementById('notifPanel');
  p.classList.toggle('open');
}

// ── Theme ────────────────────────────────────────────────
function toggleTheme() {
  const cur = document.documentElement.getAttribute('data-theme') || 'dark';
  setTheme(cur === 'dark' ? 'light' : 'dark');
}
function setTheme(theme) {
  document.documentElement.setAttribute('data-theme', theme);
  localStorage.setItem('sbms_theme', theme);
  const btn = document.getElementById('themeBtn');
  if (btn) btn.textContent = theme === 'dark' ? '🌙' : '☀️';
  // Update theme selector in settings
  document.getElementById('opt-dark')?.style.setProperty('border-color', theme==='dark'?'var(--acc)':'transparent');
  document.getElementById('opt-light')?.style.setProperty('border-color', theme==='light'?'var(--acc)':'transparent');
  // Update Chart.js defaults for new theme
  setTimeout(() => { updateChartDefaults(); }, 50);
}
// Apply saved theme on load
const _savedTheme = localStorage.getItem('sbms_theme') || 'dark';
document.getElementById('themeBtn').textContent = _savedTheme === 'dark' ? '🌙' : '☀️';
document.getElementById('opt-'+_savedTheme)?.style.setProperty('border-color', 'var(--acc)');

// ── Accent color ─────────────────────────────────────────
function setAccent(hex) {
  document.documentElement.style.setProperty('--acc', hex);
  document.documentElement.style.setProperty('--accd', hex);
  localStorage.setItem('sbms_accent', hex);
  document.querySelectorAll('.accent-opt').forEach(o =>
    o.style.borderColor = o.dataset.color === hex ? '#fff' : 'transparent'
  );
}
const _savedAccent = localStorage.getItem('sbms_accent');
if (_savedAccent) {
  setAccent(_savedAccent);
  document.querySelectorAll('.accent-opt').forEach(o =>
    o.style.borderColor = o.dataset.color === _savedAccent ? '#fff' : 'transparent'
  );
}

// ── Font size ────────────────────────────────────────────
function applyFontSize(size) {
  document.body.style.fontSize = size + 'px';
  localStorage.setItem('sbms_fontsize', size);
}
const _savedSize = localStorage.getItem('sbms_fontsize');
if (_savedSize) { document.body.style.fontSize = _savedSize + 'px'; document.getElementById('fontSize').value = _savedSize; }

// ── Settings tabs ────────────────────────────────────────
function setTab(name, btn) {
  document.querySelectorAll('[id^="set-"]').forEach(t => t.classList.add('hidden'));
  document.querySelectorAll('#setTabs .tab').forEach(t => t.classList.remove('active'));
  document.getElementById('set-'+name)?.classList.remove('hidden');
  if (btn) btn.classList.add('active');
}

// ── Notification toggle ──────────────────────────────────
function toggleNotifSetting(key) {
  const cb = document.getElementById(key);
  const tgl = document.getElementById(key+'_toggle');
  if (!cb) return;
  cb.checked = !cb.checked;
  const inner = tgl.querySelector('span');
  if (cb.checked) { tgl.style.background='var(--grn)'; inner.style.transform='translateX(18px)'; }
  else { tgl.style.background='var(--bd)'; inner.style.transform='translateX(0)'; }
  localStorage.setItem('notif_'+key, cb.checked);
}

// ── Profile save ─────────────────────────────────────────
async function saveProfile() {
  const name = document.getElementById('setProfName').value;
  const email = document.getElementById('setProfEmail').value;
  const pass = document.getElementById('setProfPass').value;
  const r = await fetch(BASE+'/api/auth.php?action=update_profile', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify({name,email,password:pass})
  });
  const d = await r.json();
  if (d.ok) { toast('Profile updated!'); closeM('moSettings'); setTimeout(()=>location.reload(),1000); }
  else toast(d.msg || 'Failed','e');
}

// ── Globals ──────────────────────────────────────────────
function fmtINR(v) {
  v = parseFloat(v) || 0;
  return '₹' + (v >= 100000 ? (v/100000).toFixed(1)+'L' : v >= 1000 ? (v/1000).toFixed(1)+'K' : v.toLocaleString('en-IN'));
}
function globalSearchFn(q) {
  q = q.toLowerCase().trim();
  document.querySelectorAll('tbody tr').forEach(r => {
    r.style.display = (!q || r.textContent.toLowerCase().includes(q)) ? '' : 'none';
  });
}
async function apiPost(data) {
  const r = await fetch('', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(data) });
  return r.json();
}
function confirmAction(msg, fn) { if (confirm(msg)) fn(); }
</script>
