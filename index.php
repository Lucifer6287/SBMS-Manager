<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header("Location: " . BASE_PATH . "/modules/dashboard.php");
    exit;
}

// Apply saved theme from cookie
$theme = $_COOKIE['sbms_theme'] ?? 'dark';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= htmlspecialchars($theme) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>SBMS — Sign In</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📊</text></svg>">
<link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/style.css">
<script>
(function(){
  const t = localStorage.getItem('sbms_theme') || 'dark';
  document.documentElement.setAttribute('data-theme', t);
  document.cookie = 'sbms_theme=' + t + ';path=/;max-age=31536000';
})();
</script>
</head>
<body>
<div class="lp">
  <!-- Left Panel -->
  <div class="ll">
    <div class="ll-orb"></div>
    <div class="lb">
      <div class="logo-ic">📊</div>
      <h2>Smart Business<br>Management System</h2>
      <p>Complete HRMS + Business platform for modern organisations. Manage everything from one place.</p>
      <div class="lf-list">
        <div class="lf-it"><div class="lf-ic">📦</div>Real-time inventory &amp; orders</div>
        <div class="lf-it"><div class="lf-ic">👥</div>Full HRMS — Recruitment to Payroll</div>
        <div class="lf-it"><div class="lf-ic">💰</div>Payroll, invoicing &amp; expense tracking</div>
        <div class="lf-it"><div class="lf-ic">📊</div>Analytics, sales &amp; performance reports</div>
        <div class="lf-it"><div class="lf-ic">📆</div>Events, leave &amp; shift management</div>
        <div class="lf-it"><div class="lf-ic">🪪</div>Professional ID cards &amp; documents</div>
      </div>
    </div>
  </div>

  <!-- Right Panel -->
  <div class="lr">
    <div class="lbox">
      <div class="logo-ic" style="width:48px;height:48px;font-size:22px;margin-bottom:20px">📊</div>
      <div id="alertBox"></div>

      <div class="ltabs">
        <button class="ltab active" id="tabLogin"  onclick="showTab('login')">Sign In</button>
        <button class="ltab"        id="tabReg"    onclick="showTab('register')">Register</button>
      </div>

      <!-- LOGIN -->
      <div id="loginForm">
        <h3>Welcome back</h3>
        <p class="sub">Sign in to continue to SBMS</p>
        <div class="fg">
          <label class="fl">Email Address</label>
          <div class="ig"><span class="ii">✉️</span>
            <input class="fc" id="lEmail" type="email" placeholder="Enter your email" autocomplete="email">
          </div>
        </div>
        <div class="fg">
          <label class="fl">Password</label>
          <div class="ig"><span class="ii">🔒</span>
            <input class="fc" id="lPass" type="password" placeholder="Enter your password" autocomplete="current-password">
          </div>
        </div>
        <div class="flex jcsb aic mb4">
          <label class="flex aic gap2 tsm" style="cursor:pointer;color:var(--t2)">
            <input type="checkbox" id="rememberMe"> Remember me
          </label>
          <a href="#" class="tsm tacc" onclick="event.preventDefault(); openForgotPasswordModal();">Forgot password?</a>
        </div>
        <button class="btn btn-p w100 btn-lg" onclick="doLogin()" id="loginBtn">Sign In →</button>
      </div>

      <!-- REGISTER -->
      <div id="regForm" class="hidden">
        <h3>Create account</h3>
        <p class="sub">Join SBMS to manage your business</p>
        <div class="fgrid">
          <div class="fg"><label class="fl">Full Name *</label><input class="fc" id="rName" placeholder="Your full name"></div>
          <div class="fg"><label class="fl">Role</label>
            <select class="fc" id="rRole"><option>Staff</option><option>Manager</option><option>HR</option></select>
          </div>
        </div>
        <div class="fg"><label class="fl">Mobile Number *</label><input class="fc" id="rPhone" type="tel" placeholder="Enter registered mobile number" autocomplete="tel"></div>
        <div class="fg"><label class="fl">Email *</label><input class="fc" id="rEmail" type="email" placeholder="your@company.com"></div>
        <div class="fg"><label class="fl">Password *</label><input class="fc" id="rPass" type="password" placeholder="Create a strong password"></div>
        <button class="btn btn-p w100 btn-lg" onclick="doRegister()">Create Account →</button>
        <p class="txs tmut txt-c mt3">Admin approval may be required for Manager/HR roles.</p>
      </div>

      <!-- Theme toggle on login page -->
      <div class="txt-c mt4">
        <button onclick="toggleLoginTheme()" style="background:none;border:1px solid var(--bd);color:var(--tm);padding:6px 14px;border-radius:99px;cursor:pointer;font-size:12px;transition:.2s" id="themeToggleBtn">
          🌙 Switch to Light Mode
        </button>
      </div>
    </div>
  </div>
</div>

<div class="tc" id="tc"></div>

<div class="mo" id="moForgotPass">
  <div class="mo-box" style="max-width:520px">
    <div class="mo-h">
      <div class="mo-t">🔐 Reset Password</div>
      <button class="mo-cl" onclick="closeForgotPasswordModal()">✕</button>
    </div>
    <div class="mo-b">
      <p class="tmut tsm mb3">Enter your registered mobile number, verify using code sent by SMS, then set a new password.</p>

      <div class="fg">
        <label class="fl">Registered Mobile Number</label>
        <div class="flex gap2">
          <input class="fc" id="fpPhone" type="tel" placeholder="Enter registered mobile number" style="flex:1" autocomplete="tel">
          <button class="btn btn-bl" id="fpSendBtn" onclick="sendResetCode()">Send Code</button>
        </div>
      </div>

      <div class="fg">
        <label class="fl">Verification Code</label>
        <input class="fc" id="fpCode" placeholder="6-digit code" maxlength="6" inputmode="numeric" autocomplete="one-time-code">
      </div>

      <div class="fgrid">
        <div class="fg">
          <label class="fl">New Password</label>
          <input class="fc" id="fpPass" type="password" placeholder="At least 6 characters" autocomplete="new-password">
        </div>
        <div class="fg">
          <label class="fl">Confirm Password</label>
          <input class="fc" id="fpPass2" type="password" placeholder="Re-enter password" autocomplete="new-password">
        </div>
      </div>

      <div class="txs tmut">Verification code will be sent to your registered number by SMS. Copy and paste the code here. It expires in 10 minutes and allows limited attempts.</div>
    </div>
    <div class="mo-f">
      <button class="btn btn-s" onclick="closeForgotPasswordModal()">Cancel</button>
      <button class="btn btn-p" id="fpResetBtn" onclick="doForgotPasswordReset()">Reset Password</button>
    </div>
  </div>
</div>

<script>
const BASE = '<?= BASE_PATH ?>';

// Restore email if remembered
const savedEmail = localStorage.getItem('sbms_remember_email');
if (savedEmail) {
  document.getElementById('lEmail').value = savedEmail;
  document.getElementById('rememberMe').checked = true;
}

function showTab(tab) {
  document.getElementById('tabLogin').classList.toggle('active', tab === 'login');
  document.getElementById('tabReg').classList.toggle('active', tab === 'register');
  document.getElementById('loginForm').classList.toggle('hidden', tab !== 'login');
  document.getElementById('regForm').classList.toggle('hidden', tab !== 'register');
  document.getElementById('alertBox').innerHTML = '';
}

function toast(msg, type = 's') {
  const tc = document.getElementById('tc');
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<span>${{s:'✅',e:'❌',w:'⚠️'}[type]||'ℹ️'}</span><span>${msg}</span>`;
  tc.appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

async function doLogin() {
  const email = document.getElementById('lEmail').value.trim();
  const pass  = document.getElementById('lPass').value;
  if (!email || !pass) { toast('Enter email and password','w'); return; }

  const btn = document.getElementById('loginBtn');
  btn.innerHTML = '⏳ Signing in…'; btn.disabled = true;

  try {
    const r = await fetch(BASE + '/api/auth.php?action=login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password: pass })
    });
    const d = await r.json();
    if (d.ok) {
      if (document.getElementById('rememberMe').checked)
        localStorage.setItem('sbms_remember_email', email);
      else
        localStorage.removeItem('sbms_remember_email');
      window.location = BASE + '/modules/dashboard.php';
    } else {
      document.getElementById('alertBox').innerHTML =
        `<div class="alert err">❌ ${d.msg}</div>`;
      btn.innerHTML = 'Sign In →'; btn.disabled = false;
    }
  } catch(e) {
    toast('Connection error — check PHP server','e');
    btn.innerHTML = 'Sign In →'; btn.disabled = false;
  }
}

async function doRegister() {
  const name  = document.getElementById('rName').value.trim();
  const phone = document.getElementById('rPhone').value.trim();
  const email = document.getElementById('rEmail').value.trim();
  const pass  = document.getElementById('rPass').value;
  if (!name || !phone || !email || !pass) { toast('All fields required','w'); return; }
  const r = await fetch(BASE + '/api/auth.php?action=register', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ name, phone, email, password: pass, role: document.getElementById('rRole').value })
  });
  const d = await r.json();
  if (d.ok) {
    document.getElementById('alertBox').innerHTML = '<div class="alert suc">✅ Account created! Sign in now.</div>';
    showTab('login');
  } else {
    document.getElementById('alertBox').innerHTML = `<div class="alert err">❌ ${d.msg}</div>`;
  }
}

function openForgotPasswordModal() {
  const modal = document.getElementById('moForgotPass');
  if (!modal) return;
  modal.classList.add('open');
  setTimeout(() => document.getElementById('fpPhone').focus(), 40);
}

function closeForgotPasswordModal() {
  const modal = document.getElementById('moForgotPass');
  if (modal) modal.classList.remove('open');
}

async function sendResetCode() {
  const phone = document.getElementById('fpPhone').value.trim();
  if (!phone) { toast('Registered mobile number is required', 'w'); return; }

  const sendBtn = document.getElementById('fpSendBtn');
  const oldText = sendBtn.textContent;
  sendBtn.textContent = 'Sending...';
  sendBtn.disabled = true;

  try {
    const codeReq = await fetch(BASE + '/api/auth.php?action=request_reset_code', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ phone })
    });
    const codeRes = await codeReq.json();
    if (!codeRes.ok) {
      toast(codeRes.msg || 'Unable to send verification code', 'e');
      return;
    }

    if (codeRes.code) {
      document.getElementById('fpCode').value = String(codeRes.code);
      toast('Verification code generated automatically.', 's');
    } else {
      toast('Verification code created. Enter it to continue.', 's');
      document.getElementById('fpCode').value = '';
    }
    document.getElementById('fpCode').focus();
  } catch (e) {
    toast('Connection error — check PHP server', 'e');
  } finally {
    sendBtn.textContent = oldText;
    sendBtn.disabled = false;
  }
}

async function doForgotPasswordReset() {
  const phone = document.getElementById('fpPhone').value.trim();
  const codeTrim = document.getElementById('fpCode').value.trim();
  const newPass = document.getElementById('fpPass').value;
  const confirmPass = document.getElementById('fpPass2').value;

  if (!phone) { toast('Registered mobile number is required', 'w'); return; }
  if (!codeTrim) { toast('Verification code is required', 'w'); return; }
  if (!newPass) { toast('New password is required', 'w'); return; }
  if (newPass !== confirmPass) { toast('Passwords do not match', 'w'); return; }

  const resetBtn = document.getElementById('fpResetBtn');
  const oldText = resetBtn.textContent;
  resetBtn.textContent = 'Resetting...';
  resetBtn.disabled = true;

  try {
    const resetReq = await fetch(BASE + '/api/auth.php?action=forgot_password', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ phone, code: codeTrim, password: newPass })
    });
    const resetRes = await resetReq.json();
    if (resetRes.ok) {
      document.getElementById('alertBox').innerHTML = '<div class="alert suc">✅ Password reset successful. Please sign in with your new password.</div>';
      document.getElementById('fpCode').value = '';
      document.getElementById('fpPass').value = '';
      document.getElementById('fpPass2').value = '';
      closeForgotPasswordModal();
    } else {
      toast(resetRes.msg || 'Unable to reset password', 'e');
    }
  } catch (e) {
    toast('Connection error — check PHP server', 'e');
  } finally {
    resetBtn.textContent = oldText;
    resetBtn.disabled = false;
  }
}

function toggleLoginTheme() {
  const cur = document.documentElement.getAttribute('data-theme') || 'dark';
  const next = cur === 'dark' ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', next);
  localStorage.setItem('sbms_theme', next);
  document.cookie = 'sbms_theme=' + next + ';path=/;max-age=31536000';
  document.getElementById('themeToggleBtn').textContent = next === 'dark' ? '🌙 Switch to Light Mode' : '☀️ Switch to Dark Mode';
}
// Set initial toggle text
const _t = localStorage.getItem('sbms_theme') || 'dark';
document.getElementById('themeToggleBtn').textContent = _t === 'dark' ? '🌙 Switch to Light Mode' : '☀️ Switch to Dark Mode';

document.addEventListener('keydown', e => {
  if (e.key === 'Enter' && !document.getElementById('loginForm').classList.contains('hidden'))
    doLogin();

  if (e.key === 'Escape') closeForgotPasswordModal();
});

document.getElementById('moForgotPass').addEventListener('click', (e) => {
  if (e.target.id === 'moForgotPass') closeForgotPasswordModal();
});
</script>
</body>
</html>
