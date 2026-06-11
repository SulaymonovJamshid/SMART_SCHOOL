<?php
// ============================================================
// google_setup.php — Google orqali kirgan foydalanuvchi
//                    FAQAT maktab va sinf tanlaydi (rol so'ralmaydi)
// ============================================================
require_once 'config.php';

if (empty($_SESSION['google_pending']) && empty($_SESSION['google_setup'])) {
    redirect('index.php');
}

// AJAX dropdowns
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = db();
    match($_GET['ajax']) {
        'districts' => (function() use($pdo) {
            $s = $pdo->prepare("SELECT id,name FROM districts WHERE region_id=? ORDER BY name");
            $s->execute([(int)($_GET['rid'] ?? 0)]);
            echo json_encode($s->fetchAll());
        })(),
        'schools' => (function() use($pdo) {
            $s = $pdo->prepare("SELECT id,name FROM schools WHERE district_id=? ORDER BY name");
            $s->execute([(int)($_GET['did'] ?? 0)]);
            echo json_encode($s->fetchAll());
        })(),
        'classes' => (function() use($pdo) {
            $s = $pdo->prepare("SELECT id,name FROM classes WHERE school_id=? ORDER BY CAST(name AS UNSIGNED)");
            $s->execute([(int)($_GET['sid'] ?? 0)]);
            echo json_encode($s->fetchAll());
        })(),
        default => print(json_encode([]))
    };
    exit;
}

$pdo     = db();
$pending = $_SESSION['google_pending'] ?? null;
$err     = '';

// Mavjud foydalanuvchi (maktab tanlamagan)
$existingUser = null;
if (!empty($_SESSION['google_setup']) && !empty($_SESSION['uid'])) {
    $s = $pdo->prepare("SELECT * FROM users WHERE id=?");
    $s->execute([$_SESSION['uid']]);
    $existingUser = $s->fetch();
    $pending = [
        'name'   => $existingUser['full_name']     ?? '',
        'email'  => $existingUser['email']         ?? '',
        'avatar' => $existingUser['google_avatar'] ?? '',
    ];
}

// POST — forma yuborilganda
// ROL so'ralmaydi — default 'student' sifatida saqlanadi
// (keyin o'qituvchi admin orqali teacher qilinishi mumkin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = (int)($_POST['region_id']   ?? 0);
    $did = (int)($_POST['district_id'] ?? 0);
    $sid = (int)($_POST['school_id']   ?? 0);
    $cid = (int)($_POST['class_id']    ?? 0);

    if (!$rid || !$did || !$sid || !$cid) {
        $err = 'Viloyat, tuman, maktab va sinfni to\'liq tanlang!';
    } else {
        if ($existingUser) {
            // Faqat maktab ma'lumotlarini yangilash (rol o'zgarmaydi)
            $pdo->prepare("UPDATE users SET region_id=?, district_id=?, school_id=?, class_id=? WHERE id=?")
                ->execute([$rid, $did, $sid, $cid, $existingUser['id']]);
            unset($_SESSION['google_setup']);
            redirect('dashboard.php');
        } else {
            // Yangi foydalanuvchi yaratish — ROL = 'student' (standart)
            $provider   = $pending['provider']    ?? 'google'; // 'google' yoki 'facebook'
            $gd         = $pending['google_id']   ?? '';
            $fbId       = $pending['facebook_id'] ?? '';
            $email      = $pending['email']        ?? '';
            $name       = $pending['name']         ?? ($email ?: 'Foydalanuvchi');
            $avatar     = $pending['avatar']       ?? '';

            // Xavfsiz username yaratish
            $base = '';
            if ($email) {
                $base = preg_replace('/[^a-z0-9_]/', '', strtolower(explode('@', $email)[0]));
            }
            if (empty($base)) {
                // Email yo'q (Facebook ba'zan email bermaydi) — ismdan foydalanish
                $base = preg_replace('/[^a-z0-9_]/', '', strtolower(str_replace(' ', '_', $name)));
            }
            if (empty($base)) $base = 'user';

            $username = $base;
            $try = 1;
            while (true) {
                $c = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $c->execute([$username]);
                if (!$c->fetch()) break;
                $username = $base . $try++;
            }

            // Tasodifiy parol (ijtimoiy tarmoq foydalanuvchilari login/parol ishlatmaydi)
            $randomPass = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);

            // Qaysi provider bo'lishiga qarab ustunlarni to'ldirish
            $stmt = $pdo->prepare("
                INSERT INTO users
                  (full_name, username, password, role, email,
                   google_id, google_avatar,
                   facebook_id, facebook_avatar,
                   region_id, district_id, school_id, class_id)
                VALUES (?, ?, ?, 'student', ?,
                        ?, ?,
                        ?, ?,
                        ?, ?, ?, ?)
            ");
            $stmt->execute([
                $name, $username, $randomPass,
                $email ?: null,
                $gd    ?: null, ($provider === 'google'   ? $avatar : null),
                $fbId  ?: null, ($provider === 'facebook' ? $avatar : null),
                $rid, $did, $sid, $cid,
            ]);
            $newId = $pdo->lastInsertId();

            // students_data ga ham qo'shish
            $pdo->prepare("INSERT INTO students_data(user_id, full_name, class_id, school_id) VALUES(?,?,?,?)")
                ->execute([$newId, $name, $cid, $sid]);

            unset($_SESSION['google_pending']);
            $_SESSION['uid']  = $newId;
            $_SESSION['role'] = 'student';
            redirect('dashboard.php');
        }
    }
}

$regions = $pdo->query("SELECT id,name FROM regions ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maktab tanlash — <?= SITE_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root { --c1:#1e3a5f; --c2:#2d6a9f; --c3:#3a8fd4; --border:#dde4ee; --bg:#f0f5fa; }
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Inter', sans-serif; background: var(--bg); min-height: 100vh; }

.top-bar { background: var(--c1); padding: 12px 28px; display: flex; align-items: center; gap: 10px; }
.top-bar .logo { width: 32px; height: 32px; border-radius: 8px; background: linear-gradient(135deg,var(--c3),#5bc4f5); display: flex; align-items: center; justify-content: center; color: #fff; }
.top-bar .site-name { font-family: 'Outfit', sans-serif; font-weight: 700; color: #fff; font-size: .92rem; }

.page { max-width: 520px; margin: 36px auto; padding: 0 16px 60px; }

.setup-card { background: #fff; border-radius: 20px; border: 1px solid var(--border); box-shadow: 0 6px 32px rgba(30,58,95,.09); overflow: hidden; animation: slideUp .4s ease; }
@keyframes slideUp { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }

/* Karta bosh qismi */
.setup-head { background: linear-gradient(135deg, var(--c1), #16304f); padding: 24px 28px; color: #fff; display: flex; align-items: center; gap: 16px; }
.g-avatar { width: 52px; height: 52px; border-radius: 50%; border: 2px solid rgba(255,255,255,.3); object-fit: cover; flex-shrink: 0; }
.g-avatar-ph { width: 52px; height: 52px; border-radius: 50%; background: rgba(255,255,255,.15); border: 2px solid rgba(255,255,255,.3); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
.setup-head h4 { font-family: 'Outfit', sans-serif; font-weight: 800; font-size: 1.1rem; margin: 0 0 2px; }
.setup-head p  { color: rgba(255,255,255,.55); font-size: .8rem; margin: 0; }

.google-badge { display: inline-flex; align-items: center; gap: 5px; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2); border-radius: 20px; padding: 2px 10px; font-size: .72rem; margin-top: 5px; }

/* Karta ichki qism */
.setup-body { padding: 24px 28px 28px; }

.info-box { border-radius: 10px; padding: 10px 14px; font-size: .8rem; margin-bottom: 18px; display: flex; align-items: flex-start; gap: 8px; }
.info-blue   { background: #eff6ff; border: 1.5px solid #bfdbfe; color: #1d4ed8; }
.info-orange { background: #fff7ed; border: 1.5px solid #fed7aa; color: #92400e; }

.sep { display: flex; align-items: center; gap: 10px; margin: 16px 0 12px; }
.sep-line { flex: 1; height: 1px; background: var(--border); }
.sep-lbl  { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; color: #94a3b8; white-space: nowrap; }

.form-label { font-size: .79rem; font-weight: 600; color: #64748b; margin-bottom: 4px; }
.form-control, .form-select { border-color: var(--border) !important; border-radius: 9px !important; padding: 9px 12px; font-size: .88rem; }
.form-control:focus, .form-select:focus { border-color: var(--c3) !important; box-shadow: 0 0 0 3px rgba(58,143,212,.12) !important; }
.form-select:disabled { background: #f8fafc; color: #94a3b8; }

/* Spinner */
.sel-w { position: relative; }
.sel-spin { display: none; position: absolute; right: 34px; top: 50%; transform: translateY(-50%); width: 15px; height: 15px; border: 2px solid #dde4ee; border-top-color: var(--c3); border-radius: 50%; animation: spin .6s linear infinite; }
@keyframes spin { to { transform: translateY(-50%) rotate(360deg); } }

.btn-save { background: linear-gradient(135deg, var(--c2), var(--c3)); border: none; border-radius: 10px; color: #fff; font-weight: 700; font-size: .92rem; padding: 12px; width: 100%; transition: all .2s; cursor: pointer; font-family: 'Inter', sans-serif; }
.btn-save:hover { opacity: .9; transform: translateY(-1px); }
</style>
</head>
<body>

<div class="top-bar">
  <div class="logo"><i class="fas fa-graduation-cap"></i></div>
  <span class="site-name"><?= SITE_NAME ?></span>
</div>

<div class="page">
  <div class="setup-card">

    <!-- Foydalanuvchi ma'lumotlari -->
    <div class="setup-head">
      <?php if (!empty($pending['avatar'])): ?>
      <img src="<?= htmlspecialchars($pending['avatar']) ?>" class="g-avatar" alt="avatar">
      <?php else: ?>
      <div class="g-avatar-ph">😊</div>
      <?php endif; ?>
      <div>
        <h4><?= e($pending['name'] ?? 'Foydalanuvchi') ?></h4>
        <p><?= e($pending['email'] ?? '') ?></p>
        <div class="google-badge">
          <svg width="12" height="12" viewBox="0 0 24 24">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
          </svg>
          Google orqali ulandi
        </div>
      </div>
    </div>

    <div class="setup-body">

      <?php if ($err): ?>
      <div class="info-box info-orange" style="margin-bottom:14px">
        <i class="fas fa-triangle-exclamation" style="flex-shrink:0;margin-top:1px"></i>
        <span><?= $err ?></span>
      </div>
      <?php endif; ?>

      <!-- Info xabar -->
      <div class="info-box info-blue">
        <i class="fas fa-circle-info" style="flex-shrink:0;margin-top:1px"></i>
        <span>
          <strong>Bir qadam qoldi!</strong>
          <?= ($pending['provider'] ?? 'google') === 'facebook' ? 'Facebook' : 'Google' ?>
          hisobingiz ulandi. O'quvchi sifatida ro'yxatga olinasiz. Maktabingizni tanlang.
        </span>
      </div>

      <form method="POST">

        <!-- Maktab joylashuvi -->
        <div class="sep">
          <div class="sep-line"></div>
          <span class="sep-lbl"><i class="fas fa-school me-1"></i>Maktab joylashuvi</span>
          <div class="sep-line"></div>
        </div>

        <div class="mb-3">
          <label class="form-label">Viloyat *</label>
          <select name="region_id" id="region" class="form-select" required onchange="loadDistricts(this.value)">
            <option value="">— Viloyat tanlang —</option>
            <?php foreach ($regions as $r): ?>
            <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Tuman *</label>
          <div class="sel-w">
            <select name="district_id" id="district" class="form-select" required disabled onchange="loadSchools(this.value)">
              <option value="">— Avval viloyat tanlang —</option>
            </select>
            <div class="sel-spin" id="sd"></div>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Maktab *</label>
          <div class="sel-w">
            <select name="school_id" id="school" class="form-select" required disabled onchange="loadClasses(this.value)">
              <option value="">— Avval tuman tanlang —</option>
            </select>
            <div class="sel-spin" id="ss"></div>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label">Sinf *</label>
          <div class="sel-w">
            <select name="class_id" id="class" class="form-select" required disabled>
              <option value="">— Avval maktab tanlang —</option>
            </select>
            <div class="sel-spin" id="sc"></div>
          </div>
        </div>

        <div class="info-box info-orange" style="margin-bottom:18px">
          <i class="fas fa-triangle-exclamation" style="flex-shrink:0;margin-top:1px"></i>
          <span><strong>Diqqat:</strong> Maktab va sinf bir marta tanlanadi, keyinchalik o'zgartirib bo'lmaydi.</span>
        </div>

        <button type="submit" class="btn-save">
          <i class="fas fa-check-circle me-2"></i>Saqlash va davom etish
        </button>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const BASE = '<?= e($_SERVER['PHP_SELF']) ?>';
async function aj(p) { const r = await fetch(BASE + '?' + new URLSearchParams(p)); return r.json(); }
function spin(id, selId, on) {
  document.getElementById(id).style.display = on ? 'block' : 'none';
  document.getElementById(selId).disabled = on;
}
function fill(selId, data, ph) {
  const s = document.getElementById(selId);
  s.innerHTML = `<option value="">${ph}</option>`;
  data.forEach(d => { const o = document.createElement('option'); o.value = d.id; o.textContent = d.name; s.appendChild(o); });
  s.disabled = false;
}
function reset(...ids) { ids.forEach(id => { const s = document.getElementById(id); s.innerHTML = '<option value="">—</option>'; s.disabled = true; }); }

async function loadDistricts(rid) { reset('district','school','class'); if (!rid) return; spin('sd','district',true); fill('district', await aj({ajax:'districts',rid}), '— Tuman tanlang —'); spin('sd','district',false); }
async function loadSchools(did)   { reset('school','class');            if (!did) return; spin('ss','school',true);   fill('school',   await aj({ajax:'schools',did}),   '— Maktab tanlang —'); spin('ss','school',false); }
async function loadClasses(sid)   { reset('class');                     if (!sid) return; spin('sc','class',true);    fill('class',    await aj({ajax:'classes',sid}),   '— Sinf tanlang —');  spin('sc','class',false); }
</script>
</body>
</html>
