<?php
require_once 'config.php';
if (isLoggedIn()) redirect('dashboard.php');

$role = in_array($_GET['role']??'',['teacher','student']) ? $_GET['role'] : 'student';

// ── AJAX endpoints ──────────────────────────────────────────
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = db();
    match($_GET['ajax']) {
        'districts' => (function() use($pdo){
            $s=$pdo->prepare("SELECT id,name FROM districts WHERE region_id=? ORDER BY name");
            $s->execute([(int)($_GET['rid']??0)]);
            echo json_encode($s->fetchAll());
        })(),
        'schools' => (function() use($pdo){
            $s=$pdo->prepare("SELECT id,name FROM schools WHERE district_id=? ORDER BY name");
            $s->execute([(int)($_GET['did']??0)]);
            echo json_encode($s->fetchAll());
        })(),
        'classes' => (function() use($pdo){
            $s=$pdo->prepare("SELECT id,name FROM classes WHERE school_id=? ORDER BY CAST(name AS UNSIGNED)");
            $s->execute([(int)($_GET['sid']??0)]);
            echo json_encode($s->fetchAll());
        })(),
        default => print(json_encode([]))
    };
    exit;
}

$err = ''; $ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname = clean($_POST['full_name']   ?? '');
    $uname = clean($_POST['username']    ?? '');
    $pass  = $_POST['password']            ?? '';
    $pass2 = $_POST['password2']           ?? '';
    $rid   = (int)($_POST['region_id']   ?? 0);
    $did   = (int)($_POST['district_id'] ?? 0);
    $sid   = (int)($_POST['school_id']   ?? 0);
    $cid   = (int)($_POST['class_id']    ?? 0);

    if (!$fname||!$uname||!$pass)      $err='Barcha maydonlarni to\'ldiring!';
    elseif (strlen($uname)<4)          $err='Login kamida 4 belgi bo\'lsin!';
    elseif (strlen($pass)<6)           $err='Parol kamida 6 belgi bo\'lsin!';
    elseif ($pass!==$pass2)            $err='Parollar mos kelmadi!';
    elseif (!$rid||!$did||!$sid||!$cid)$err='Viloyat, tuman, maktab va sinfni tanlang!';
    else {
        $chk=db()->prepare("SELECT id FROM users WHERE username=?");
        $chk->execute([$uname]);
        if ($chk->fetch()) $err='Bu login band! Boshqa tanlang.';
        else {
            $hash=password_hash($pass,PASSWORD_BCRYPT,['cost'=>12]);
            $ins=db()->prepare("INSERT INTO users(full_name,username,password,role,region_id,district_id,school_id,class_id) VALUES(?,?,?,?,?,?,?,?)");
            $ins->execute([$fname,$uname,$hash,$role,$rid,$did,$sid,$cid]);
            $newId=db()->lastInsertId();
            if ($role === 'student' || $_POST['role'] === 'student') {
                db()->prepare("INSERT INTO students_data(user_id,full_name,class_id,school_id) VALUES(?,?,?,?)")
                    ->execute([$newId,$fname,$cid,$sid]);
            }
            $ok='Muvaffaqiyatli ro\'yxatdan o\'tdingiz!';
        }
    }
}

$regions=db()->query("SELECT id,name FROM regions ORDER BY name")->fetchAll();
$lbl=$role==='teacher'?'O\'qituvchi':'O\'quvchi';
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Ro'yxatdan o'tish — <?= SITE_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root{--c1:#1e3a5f;--c2:#2d6a9f;--c3:#3a8fd4;--border:#dde4ee;--bg:#f0f5fa;}
*,*::before,*::after{box-sizing:border-box;}
body{font-family:'Inter',sans-serif;background:var(--bg);min-height:100vh;padding:0;}

.site-header{background:var(--c1);padding:12px 28px;display:flex;align-items:center;gap:10px;}
.brand-icon{width:34px;height:34px;border-radius:9px;background:linear-gradient(135deg,var(--c3),#5bc4f5);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1rem;}
.brand-name{font-family:'Outfit',sans-serif;font-weight:700;color:#fff;font-size:.95rem;}
.back-btn{margin-left:auto;color:rgba(255,255,255,.55);text-decoration:none;font-size:.8rem;display:flex;align-items:center;gap:6px;}
.back-btn:hover{color:#fff;}

.page-wrap{max-width:640px;margin:36px auto;padding:0 16px 60px;}

.reg-card{background:#fff;border-radius:20px;border:1px solid var(--border);box-shadow:0 6px 32px rgba(30,58,95,.09);overflow:hidden;}
.reg-head{background:linear-gradient(135deg,var(--c1),#16304f);padding:26px 30px;color:#fff;}
.reg-head .role-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);padding:3px 11px;border-radius:20px;font-size:.72rem;font-weight:600;margin-bottom:8px;}
.reg-head h4{font-family:'Outfit',sans-serif;font-weight:800;font-size:1.2rem;margin:0;}
.reg-head p{color:rgba(255,255,255,.5);font-size:.82rem;margin:4px 0 0;}
.reg-body{padding:28px 30px;}

.sep{display:flex;align-items:center;gap:10px;margin:20px 0 16px;}
.sep-line{flex:1;height:1px;background:var(--border);}
.sep-lbl{font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#94a3b8;white-space:nowrap;}

.form-label{font-size:.8rem;font-weight:600;color:#64748b;margin-bottom:4px;}
.form-control,.form-select,.input-group-text{border-color:var(--border)!important;border-radius:9px!important;}
.form-control,.form-select{padding:9px 12px;font-size:.88rem;}
.form-control:focus,.form-select:focus{border-color:var(--c3)!important;box-shadow:0 0 0 3px rgba(58,143,212,.12)!important;}
.form-select:disabled{background:#f8fafc;color:#94a3b8;}
.input-group-text{background:#f8fafc;color:#94a3b8;}

/* Spinner yonida */
.sel-wrap{position:relative;}
.sel-spin{display:none;position:absolute;right:34px;top:50%;transform:translateY(-50%);width:16px;height:16px;border:2px solid #dde4ee;border-top-color:var(--c3);border-radius:50%;animation:spin .6s linear infinite;}
@keyframes spin{to{transform:translateY(-50%) rotate(360deg)}}

.pw-bar{height:3px;border-radius:2px;margin-top:5px;transition:width .3s,background .3s;}

.btn-reg{background:linear-gradient(135deg,var(--c2),var(--c3));border:none;border-radius:10px;color:#fff;font-weight:700;font-size:.92rem;padding:12px;width:100%;transition:all .2s;}
.btn-reg:hover{opacity:.9;transform:translateY(-1px);color:#fff;}

.success-box{background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:14px;padding:24px;text-align:center;}
.success-box h5{color:#166534;font-family:'Outfit',sans-serif;font-weight:700;}
.success-box p{color:#15803d;font-size:.85rem;}

@keyframes fadeSlide{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
.page-wrap{animation:fadeSlide .4s ease;}
</style>
</head>
<body>
<header class="site-header">
  <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
  <span class="brand-name"><?= SITE_NAME ?></span>
  <a href="index.php" class="back-btn"><i class="fas fa-arrow-left"></i> Orqaga</a>
</header>

<div class="page-wrap">
  <div class="reg-card">
    <div class="reg-head">
      <div class="role-badge">
        <i class="fas fa-<?= $role==='teacher'?'chalkboard-teacher':'user-graduate' ?>"></i> <?= $lbl ?>
      </div>
      <h4>Ro'yxatdan o'tish</h4>
      <p>Maktab ma'lumotlari bir marta tanlanadi — diqqat bilan tanlang</p>
    </div>

    <div class="reg-body">
    <?php if($ok): ?>
    <div class="success-box">
      <div style="font-size:2.5rem;margin-bottom:10px">✅</div>
      <h5>Muvaffaqiyatli!</h5>
      <p><?= $ok ?></p>
      <a href="index.php" class="btn btn-sm mt-2" style="background:var(--c1);color:#fff;border:none;border-radius:9px;padding:8px 20px;font-weight:600">
        <i class="fas fa-right-to-bracket me-1"></i>Kirish sahifasiga
      </a>
    </div>
    <?php else: ?>

    <?php if($err): ?>
    <div class="alert alert-danger" style="font-size:.83rem;border-radius:9px">
      <i class="fas fa-triangle-exclamation me-1"></i><?= $err ?>
    </div>
    <?php endif; ?>

    <form method="POST" autocomplete="off" id="regForm">
      <div class="sep"><div class="sep-line"></div><span class="sep-lbl"><i class="fas fa-user me-1"></i>Shaxsiy</span><div class="sep-line"></div></div>

      <div class="mb-3">
        <label class="form-label">To'liq ism-familiya *</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-id-card fa-sm"></i></span>
          <input type="text" name="full_name" class="form-control" placeholder="Karimov Bobur" value="<?= clean($_POST['full_name']??'') ?>" required>
        </div>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label">Login *</label>
          <div class="input-group">
            <span class="input-group-text">@</span>
            <input type="text" name="username" class="form-control" placeholder="login123" value="<?= clean($_POST['username']??'') ?>" required minlength="4">
          </div>
        </div>
        <div class="col-6">
          <label class="form-label">Parol *</label>
          <input type="password" name="password" id="pw1" class="form-control" placeholder="min 6 ta belgi" required minlength="6" oninput="pwStr(this.value)">
          <div class="pw-bar" id="pwbar" style="width:0;background:#ef4444"></div>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">Parolni tasdiqlang *</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-check fa-sm"></i></span>
          <input type="password" name="password2" id="pw2" class="form-control" placeholder="Qayta kiriting" required oninput="pwMatch()">
          <span class="input-group-text" id="pmicon"></span>
        </div>
      </div>

      <div class="sep"><div class="sep-line"></div><span class="sep-lbl"><i class="fas fa-school me-1"></i>Maktab joylashuvi</span><div class="sep-line"></div></div>

      <div class="mb-3">
        <label class="form-label">Viloyat *</label>
        <select name="region_id" id="region" class="form-select" required onchange="loadDistricts(this.value)">
          <option value="">— Viloyat tanlang —</option>
          <?php foreach($regions as $r): ?>
          <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-3">
        <label class="form-label">Tuman *</label>
        <div class="sel-wrap">
          <select name="district_id" id="district" class="form-select" required disabled onchange="loadSchools(this.value)">
            <option value="">— Avval viloyat tanlang —</option>
          </select>
          <div class="sel-spin" id="sd"></div>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Maktab *</label>
        <div class="sel-wrap">
          <select name="school_id" id="school" class="form-select" required disabled onchange="loadClasses(this.value)">
            <option value="">— Avval tuman tanlang —</option>
          </select>
          <div class="sel-spin" id="ss"></div>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label">Sinf *</label>
        <div class="sel-wrap">
          <select name="class_id" id="class" class="form-select" required disabled>
            <option value="">— Avval maktab tanlang —</option>
          </select>
          <div class="sel-spin" id="sc"></div>
        </div>
      </div>

      <div class="alert alert-info" style="font-size:.78rem;border-radius:9px;background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8">
        <i class="fas fa-circle-info me-1"></i><strong>Muhim:</strong> Maktab va sinf ro'yxatdan o'tishda bir marta tanlanadi.
      </div>

      <button type="submit" class="btn-reg btn mt-2">
        <i class="fas fa-user-plus me-2"></i>Ro'yxatdan o'tish
      </button>
      <p class="text-center mt-3 mb-0" style="font-size:.8rem;color:#94a3b8">
        Hisobingiz bormi? <a href="index.php" style="color:var(--c3);font-weight:600">Kirish</a>
      </p>
    </form>
    <?php endif; ?>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const BASE='<?= e($_SERVER['PHP_SELF']) ?>';
async function aj(params){
  const r=await fetch(BASE+'?'+new URLSearchParams(params));
  return r.json();
}
function spin(id,selId,on){
  document.getElementById(id).style.display=on?'block':'none';
  document.getElementById(selId).disabled=on;
}
function fill(selId,data,ph){
  const s=document.getElementById(selId);
  s.innerHTML=`<option value="">${ph}</option>`;
  data.forEach(d=>{const o=document.createElement('option');o.value=d.id;o.textContent=d.name;s.appendChild(o);});
  s.disabled=false;
}
function reset(...ids){ids.forEach(id=>{const s=document.getElementById(id);s.innerHTML='<option value="">—</option>';s.disabled=true;});}

async function loadDistricts(rid){
  reset('district','school','class');
  if(!rid)return;
  spin('sd','district',true);
  fill('district',await aj({ajax:'districts',rid}),'— Tuman tanlang —');
  spin('sd','district',false);
}
async function loadSchools(did){
  reset('school','class');
  if(!did)return;
  spin('ss','school',true);
  fill('school',await aj({ajax:'schools',did}),'— Maktab tanlang —');
  spin('ss','school',false);
}
async function loadClasses(sid){
  reset('class');
  if(!sid)return;
  spin('sc','class',true);
  fill('class',await aj({ajax:'classes',sid}),'— Sinf tanlang —');
  spin('sc','class',false);
}
function pwStr(v){
  const bar=document.getElementById('pwbar');
  let w=0,col='#ef4444';
  if(v.length>=6){w=33;col='#f59e0b';}
  if(v.length>=10){w=66;col='#3b82f6';}
  if(v.length>=12&&/[A-Z]/.test(v)&&/[0-9]/.test(v)){w=100;col='#22c55e';}
  bar.style.width=w+'%';bar.style.background=col;
}
function pwMatch(){
  const ic=document.getElementById('pmicon');
  const ok=document.getElementById('pw2').value===document.getElementById('pw1').value;
  ic.innerHTML=document.getElementById('pw2').value?`<span style="color:${ok?'#22c55e':'#ef4444'}">${ok?'✓':'✗'}</span>`:'';
}
</script>
</body>
</html>
