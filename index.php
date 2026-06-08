<?php
require_once 'config.php';
if (isAdmin())    redirect('admin_panel.php');
if (isLoggedIn()) redirect('dashboard.php');

// ── Google OAuth sozlamalari ──────────────────────────────────
define('GOOGLE_CLIENT_ID',    '460008782136-kam4tn6ajato3vlsosahg5sfnuog11bc.apps.googleusercontent.com');
define('GOOGLE_REDIRECT_URI', BASE_URL . '/google_auth.php');

// STATE — faqat bo'sh bo'lsa yangisi yaratiladi
if (empty($_SESSION['google_state'])) {
    $_SESSION['google_state'] = bin2hex(random_bytes(16));
}
$googleUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['google_state'],
    'access_type'   => 'online',
    'prompt'        => 'select_account',
]);

// ── Facebook OAuth sozlamalari ────────────────────────────────
define('FB_APP_ID',       'SIZNING_FB_APP_ID');        // ← O'zgartiring
define('FB_APP_SECRET',   'SIZNING_FB_APP_SECRET');    // ← O'zgartiring
define('FB_REDIRECT_URI', BASE_URL . '/facebook_auth.php');

// Facebook STATE
if (empty($_SESSION['fb_state'])) {
    $_SESSION['fb_state'] = bin2hex(random_bytes(16));
}
$facebookUrl = 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
    'client_id'     => FB_APP_ID,
    'redirect_uri'  => FB_REDIRECT_URI,
    'scope'         => 'email,public_profile',
    'state'         => $_SESSION['fb_state'],
    'response_type' => 'code',
]);

$err      = '';
$adminErr = '';
$googleErr  = clean($_GET['google_err']  ?? '');
$googleOk   = clean($_GET['google_ok']   ?? '');
$fbErr      = clean($_GET['fb_err']      ?? '');
$fbOk       = clean($_GET['fb_ok']       ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ── Login/parol bilan kirish ──
    if (isset($_POST['do_login'])) {
        $uname = clean($_POST['username'] ?? '');
        $upass = $_POST['password'] ?? '';
        $urole = clean($_POST['role'] ?? '');

        if (!$uname || !$upass) {
            $err = 'Login va parol kiritilishi shart!';
        } elseif (!in_array($urole, ['teacher', 'student'])) {
            $err = "Rolni tanlang!";
        } else {
            // Username YOKI email bilan kirish mumkin
            $s = db()->prepare("
                SELECT * FROM users
                WHERE (username = ? OR email = ?)
                  AND role = ? AND is_active = 1
                LIMIT 1
            ");
            $s->execute([$uname, $uname, $urole]);
            $user = $s->fetch();
            if ($user && password_verify($upass, $user['password'])) {
                unset($_SESSION['google_state'], $_SESSION['fb_state']);
                $_SESSION['uid']  = $user['id'];
                $_SESSION['role'] = $user['role'];
                redirect('dashboard.php');
            } else {
                $err = "Login/email, parol yoki rol noto'g'ri!";
            }
        }
    }
    // ── Admin login ──
    if (isset($_POST['do_admin'])) {
        $key = $_POST['admin_key'] ?? '';
        if (password_verify($key, getAdminKey())) {
            unset($_SESSION['google_state'], $_SESSION['fb_state']);
            $_SESSION['is_admin'] = true;
            $_SESSION['uid']      = 0;
            redirect('admin_panel.php');
        } else {
            $adminErr = "Admin kaliti noto'g'ri!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= SITE_NAME ?> — Kirish</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root {
  --c1: #1e3a5f; --c2: #2d6a9f; --c3: #3a8fd4;
  --green: #1a9e5e; --green2: #22c55e;
  --bg: #f0f5fa; --border: #dde4ee;
  --shadow: 0 8px 40px rgba(30,58,95,0.13);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
  font-family: 'Inter', sans-serif;
  background: var(--bg);
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  color: #1a2840;
}

/* ── HEADER ── */
.site-header {
  background: var(--c1);
  padding: 13px 28px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
}
.brand { display: flex; align-items: center; gap: 9px; text-decoration: none; }
.brand-icon {
  width: 34px; height: 34px; border-radius: 9px;
  background: linear-gradient(135deg, var(--c3), #5bc4f5);
  display: flex; align-items: center; justify-content: center;
  font-size: 1rem; color: #fff;
}
.brand-name { font-family: 'Outfit', sans-serif; font-weight: 800; font-size: 1rem; color: #fff; }
.brand-sub  { font-size: .68rem; color: rgba(255,255,255,.4); }

/* ── MAIN LAYOUT ── */
.main-wrap {
  flex: 1;
  background: linear-gradient(160deg, var(--c1) 0%, #14304f 55%, #1a4a7a 100%);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 36px 16px;
  position: relative;
  overflow: hidden;
}
.main-wrap::before {
  content: '';
  position: absolute; top: -100px; right: -80px;
  width: 480px; height: 480px; border-radius: 50%;
  background: radial-gradient(circle, rgba(58,143,212,.18) 0%, transparent 70%);
}
.main-wrap::after {
  content: '';
  position: absolute; bottom: -60px; left: -40px;
  width: 300px; height: 300px; border-radius: 50%;
  background: radial-gradient(circle, rgba(58,143,212,.12) 0%, transparent 70%);
}

/* ── KARTA ── */
.auth-card {
  background: #fff;
  border-radius: 22px;
  box-shadow: var(--shadow);
  border: 1px solid rgba(255,255,255,.15);
  width: 100%;
  max-width: 440px;
  position: relative;
  z-index: 2;
  overflow: hidden;
  animation: slideUp .45s ease both;
}
@keyframes slideUp {
  from { opacity: 0; transform: translateY(24px); }
  to   { opacity: 1; transform: translateY(0); }
}

/* Rangli chiziq yuqorida */
.auth-card::before {
  content: '';
  position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, var(--c2), var(--c3), var(--green2));
  border-radius: 22px 22px 0 0;
}

.card-head {
  padding: 28px 30px 20px;
  text-align: center;
  border-bottom: 1px solid var(--border);
}
.logo-big {
  width: 58px; height: 58px; border-radius: 16px;
  background: linear-gradient(135deg, var(--c3), #5bc4f5);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.6rem; color: #fff;
  margin: 0 auto 12px;
  box-shadow: 0 4px 16px rgba(58,143,212,.3);
}
.card-head h5 {
  font-family: 'Outfit', sans-serif;
  font-weight: 800; font-size: 1.2rem;
  color: var(--c1); margin-bottom: 3px;
}
.card-head p {
  font-size: .8rem; color: #64748b;
}

.card-body { padding: 24px 30px 28px; }

/* ── GOOGLE TUGMASI ── */
.btn-google {
  display: flex; align-items: center; justify-content: center; gap: 10px;
  width: 100%; padding: 11px 18px;
  background: #fff; border: 1.5px solid #dadce0; border-radius: 11px;
  font-family: 'Inter', sans-serif; font-size: .9rem; font-weight: 600;
  color: #3c4043; text-decoration: none; cursor: pointer;
  box-shadow: 0 1px 4px rgba(0,0,0,.08);
  transition: all .2s;
}
.btn-google:hover {
  background: #f5f8ff; border-color: #bfcfe8;
  box-shadow: 0 3px 10px rgba(0,0,0,.11);
  color: #3c4043; transform: translateY(-1px);
}
.btn-google svg { width: 18px; height: 18px; flex-shrink: 0; }

/* ── FACEBOOK TUGMASI ── */
.btn-facebook {
  display: flex; align-items: center; justify-content: center; gap: 10px;
  width: 100%; padding: 11px 18px;
  background: #1877f2; border: 1.5px solid #1877f2; border-radius: 11px;
  font-family: 'Inter', sans-serif; font-size: .9rem; font-weight: 600;
  color: #fff; text-decoration: none; cursor: pointer;
  box-shadow: 0 1px 4px rgba(24,119,242,.25);
  transition: all .2s;
}
.btn-facebook:hover {
  background: #166fe5; border-color: #166fe5;
  box-shadow: 0 4px 14px rgba(24,119,242,.35);
  color: #fff; transform: translateY(-1px);
}
.btn-facebook svg { width: 20px; height: 20px; flex-shrink: 0; }

/* ── SOCIAL BUTTONS GRID ── */
.social-btns { display: flex; flex-direction: column; gap: 10px; margin-bottom: 0; }

/* ── DIVIDER ── */
.or-divider {
  display: flex; align-items: center; gap: 10px;
  margin: 18px 0 16px;
}
.or-divider::before, .or-divider::after {
  content: ''; flex: 1; height: 1px; background: var(--border);
}
.or-divider span {
  font-size: .73rem; font-weight: 600; color: #94a3b8; white-space: nowrap;
}

/* ── ROL TANLASH (tab) ── */
.role-tabs {
  display: flex; gap: 6px;
  background: #f1f5f9; border-radius: 10px; padding: 4px;
  margin-bottom: 16px;
}
.role-tab {
  flex: 1; padding: 8px 10px;
  background: transparent; border: none; border-radius: 7px;
  font-family: 'Inter', sans-serif; font-size: .82rem; font-weight: 600;
  color: #64748b; cursor: pointer; transition: all .18s;
  display: flex; align-items: center; justify-content: center; gap: 6px;
}
.role-tab.active {
  background: #fff;
  color: var(--c1);
  box-shadow: 0 1px 6px rgba(30,58,95,.1);
}
.role-tab.active.t-green { color: var(--green); }

/* ── FORMA ── */
.form-label { font-size: .78rem; font-weight: 600; color: #64748b; margin-bottom: 4px; }
.form-control, .input-group-text { border-color: var(--border); border-radius: 9px !important; }
.form-control { padding: 9px 13px; font-size: .88rem; }
.form-control:focus { border-color: var(--c3); box-shadow: 0 0 0 3px rgba(58,143,212,.13); }
.input-group-text { background: #f8fafc; color: #94a3b8; }

.btn-submit {
  width: 100%; padding: 11px;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  border: none; border-radius: 10px;
  color: #fff; font-weight: 700; font-size: .92rem;
  transition: opacity .2s, transform .1s; cursor: pointer;
  font-family: 'Inter', sans-serif;
}
.btn-submit:hover { opacity: .9; transform: translateY(-1px); }
.btn-submit.green { background: linear-gradient(135deg, var(--green), var(--green2)); }

.reg-hint { text-align: center; font-size: .78rem; color: #94a3b8; margin-top: 12px; }
.reg-hint a { color: var(--c3); font-weight: 600; text-decoration: none; }
.reg-hint a:hover { text-decoration: underline; }

/* ── ADMIN ── */
.admin-wrap { text-align: center; padding: 16px; flex-shrink: 0; }
.btn-admin {
  background: transparent; border: 1.5px solid rgba(255,255,255,.2);
  color: rgba(255,255,255,.5); border-radius: 9px; padding: 7px 20px;
  font-size: .78rem; font-weight: 600; cursor: pointer; transition: all .2s;
  font-family: 'Inter', sans-serif;
}
.btn-admin:hover { background: rgba(255,255,255,.1); border-color: rgba(255,255,255,.35); color: #fff; }

/* ── MODAL ── */
.modal-content { border-radius: 18px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,.14); }
.modal-header  { background: var(--c1); border-radius: 18px 18px 0 0; padding: 16px 20px; border: none; }
.modal-title   { color: #fff; font-family: 'Outfit', sans-serif; font-weight: 700; font-size: .95rem; }
.modal-header .btn-close { filter: invert(1); opacity: .7; }
.modal-body    { padding: 22px; }
.modal-footer  { padding: 12px 22px; border-color: var(--border); }

/* ── XATO BANNERLAR ── */
.err-banner  { display: flex; align-items: flex-start; gap: 9px; border-radius: 11px; padding: 11px 14px; font-size: .83rem; margin-bottom: 14px; }
.err-danger  { background: #fff7f7; border: 1px solid #fecaca; color: #b91c1c; }
.err-warning { background: #fff7ed; border: 1px solid #fed7aa; color: #92400e; }
.err-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }

/* Footer */
.site-footer { text-align: center; padding: 11px; font-size: .72rem; color: rgba(255,255,255,.3); flex-shrink: 0;
  background: rgba(0,0,0,.15); }
</style>
</head>
<body>

<!-- Header -->
<header class="site-header">
  <a href="index.php" class="brand">
    <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
    <div>
      <div class="brand-name"><?= SITE_NAME ?></div>
      <div class="brand-sub">Boshqaruv tizimi</div>
    </div>
  </a>
  <span style="font-size:.68rem;color:rgba(255,255,255,.28)">O'zbekiston ta'lim platformasi</span>
</header>

<!-- Main -->
<div class="main-wrap">
  <div class="auth-card">

    <!-- Karta yuqori qismi -->
    <div class="card-head">
      <div class="logo-big"><i class="fas fa-graduation-cap"></i></div>
      <h5><?= SITE_NAME ?></h5>
      <p>Tizimga kiring yoki ijtimoiy tarmoq orqali davom eting</p>
    </div>

    <!-- Karta pastki qismi -->
    <div class="card-body">

      <!-- Xato / muvaffaqiyat xabarlari -->
      <?php if ($err): ?>
      <div class="err-banner err-danger">
        <i class="fas fa-circle-exclamation mt-1" style="flex-shrink:0"></i>
        <span><?= $err ?></span>
      </div>
      <?php endif; ?>

      <?php if ($googleErr): ?>
      <div class="err-banner err-warning">
        <i class="fas fa-triangle-exclamation mt-1" style="flex-shrink:0"></i>
        <span><strong>Google xatosi:</strong> <?= $googleErr ?></span>
      </div>
      <?php endif; ?>

      <?php if ($googleOk): ?>
      <div class="err-banner err-success">
        <i class="fas fa-check-circle mt-1" style="flex-shrink:0"></i>
        <span><?= $googleOk ?></span>
      </div>
      <?php endif; ?>

      <!-- Facebook xato/muvaffaqiyat -->
      <?php if ($fbErr): ?>
      <div class="err-banner err-warning">
        <i class="fas fa-triangle-exclamation mt-1" style="flex-shrink:0"></i>
        <span><strong>Facebook xatosi:</strong> <?= $fbErr ?></span>
      </div>
      <?php endif; ?>
      <?php if ($fbOk): ?>
      <div class="err-banner err-success">
        <i class="fas fa-check-circle mt-1" style="flex-shrink:0"></i>
        <span><?= $fbOk ?></span>
      </div>
      <?php endif; ?>

      <!-- ════ IJTIMOIY TARMOQLAR ════ -->
      <div class="social-btns">

        <!-- Google -->
        <a href="<?= htmlspecialchars($googleUrl) ?>" class="btn-google">
          <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
          </svg>
          Google orqali kirish / ro'yxatdan o'tish
        </a>

        <!-- Facebook -->
        <a href="<?= htmlspecialchars($facebookUrl) ?>" class="btn-facebook">
          <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="#fff">
            <path d="M24 12.073C24 5.404 18.627 0 12 0S0 5.404 0 12.073c0 6.027 4.388 11.025 10.125 11.927v-8.437H7.078v-3.49h3.047V9.41c0-3.025 1.792-4.697 4.533-4.697 1.312 0 2.686.236 2.686.236v2.97h-1.514c-1.491 0-1.956.93-1.956 1.886v2.267h3.328l-.532 3.49h-2.796v8.437C19.612 23.098 24 18.1 24 12.073z"/>
          </svg>
          Facebook orqali kirish / ro'yxatdan o'tish
        </a>

      </div><!-- /social-btns -->

      <!-- ════ DIVIDER ════ -->
      <div class="or-divider"><span>yoki login va parol bilan</span></div>

      <!-- ════ ROL TANLASH TABLARI ════ -->
      <div class="role-tabs" id="roleTabs">
        <button type="button" class="role-tab active" id="tab-teacher" onclick="switchRole('teacher')">
          <i class="fas fa-chalkboard-teacher fa-sm"></i> O'qituvchi
        </button>
        <button type="button" class="role-tab t-green" id="tab-student" onclick="switchRole('student')">
          <i class="fas fa-user-graduate fa-sm"></i> O'quvchi
        </button>
      </div>

      <!-- ════ LOGIN FORMASI ════ -->
      <form method="POST" id="loginForm">
        <input type="hidden" name="role" id="roleInput" value="teacher">

        <div class="mb-3">
          <label class="form-label">Foydalanuvchi nomi</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-user fa-sm"></i></span>
            <input type="text" name="username" class="form-control" placeholder="username" required autocomplete="username">
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Parol</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-lock fa-sm"></i></span>
            <input type="password" name="password" id="pwField" class="form-control" placeholder="••••••••" required autocomplete="current-password">
            <button type="button" class="btn btn-outline-secondary"
              style="border-radius:0 9px 9px 0!important;border-color:var(--border);font-size:.75rem;color:#94a3b8"
              onclick="togglePw()">Ko'r</button>
          </div>
        </div>

        <button type="submit" name="do_login" class="btn-submit" id="submitBtn">
          <i class="fas fa-right-to-bracket me-2"></i>Kirish
        </button>
      </form>

      <div class="reg-hint" id="regHint">
        Hisob yo'qmi? <a href="register.php?role=teacher" id="regLink">Ro'yxatdan o'tish</a>
      </div>

    </div><!-- /card-body -->
  </div><!-- /auth-card -->
</div><!-- /main-wrap -->

<!-- Admin tugmasi -->
<div class="admin-wrap">
  <button class="btn-admin" data-bs-toggle="modal" data-bs-target="#adminModal">
    <i class="fas fa-shield-halved me-2"></i>Admin Panel
  </button>
</div>

<!-- Admin Modal -->
<div class="modal fade" id="adminModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:390px">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title"><i class="fas fa-key me-2"></i>Admin Kirishi</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <?php if ($adminErr): ?>
          <div class="err-banner err-danger mb-3">
            <i class="fas fa-circle-exclamation" style="flex-shrink:0"></i>
            <span><?= $adminErr ?></span>
          </div>
          <?php endif; ?>
          <p style="font-size:.83rem;color:#64748b;margin-bottom:14px">Maxsus admin kalitini kiriting:</p>
          <label class="form-label">Admin Kaliti</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-key fa-sm"></i></span>
            <input type="password" name="admin_key" id="admin-pw" class="form-control" placeholder="••••••••••••" required>
            <button type="button" class="btn btn-outline-secondary"
              style="border-radius:0 9px 9px 0!important;border-color:var(--border);font-size:.75rem;color:#94a3b8"
              onclick="toggleAdminPw()">Ko'r</button>
          </div>
          <div class="form-text mt-2" style="font-size:.75rem">Standart kalit: <code>AdminKey2025!</code></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button>
          <button type="submit" name="do_admin" class="btn btn-sm" style="background:var(--c1);color:#fff;border:none;border-radius:8px;padding:7px 18px;font-weight:600">
            <i class="fas fa-right-to-bracket me-1"></i>Kirish
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<footer class="site-footer">&copy; <?= date('Y') ?> <?= SITE_NAME ?></footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ── Rol almashtirish ─────────────────────────────────────────
function switchRole(role) {
  // Tab ko'rinishi
  document.getElementById('tab-teacher').classList.toggle('active', role === 'teacher');
  document.getElementById('tab-student').classList.toggle('active', role === 'student');

  // Hidden input
  document.getElementById('roleInput').value = role;

  // Kirish tugmasi rangi
  const btn = document.getElementById('submitBtn');
  btn.classList.toggle('green', role === 'student');

  // Ro'yxatdan o'tish havolasi
  const link = document.getElementById('regLink');
  link.href = `register.php?role=${role}`;
}

// ── Parol ko'rsatish ─────────────────────────────────────────
function togglePw() {
  const f   = document.getElementById('pwField');
  const btn = f.nextElementSibling;
  if (f.type === 'password') { f.type = 'text';     btn.textContent = 'Yopish'; }
  else                       { f.type = 'password'; btn.textContent = "Ko'r";   }
}
function toggleAdminPw() {
  const f   = document.getElementById('admin-pw');
  const btn = f.nextElementSibling;
  if (f.type === 'password') { f.type = 'text';     btn.textContent = 'Yopish'; }
  else                       { f.type = 'password'; btn.textContent = "Ko'r";   }
}

// Agar xato bo'lsa adminModal ochilsin
<?php if ($adminErr): ?>
document.addEventListener('DOMContentLoaded', () =>
  new bootstrap.Modal(document.getElementById('adminModal')).show()
);
<?php endif; ?>
</script>
</body>
</html>
