<?php
require_once 'config.php';
requireAdmin();

$pdo=db();
$tab=clean($_GET['tab']??'overview');
$msg=''; $mt='success';
if(isset($_GET['logout'])){session_destroy();redirect('index.php');}

// AJAX districts
if(isset($_GET['ajax'])){
    header('Content-Type: application/json');
    $rid=(int)($_GET['rid']??0);
    $s=$pdo->prepare("SELECT id,name FROM districts WHERE region_id=? ORDER BY name");
    $s->execute([$rid]);echo json_encode($s->fetchAll());exit;
}

// ── POST ──────────────────────────────────────────────────────
if($_SERVER['REQUEST_METHOD']==='POST'){
    $action=clean($_POST['action']??'');

    // Users
    match($action){
        'del_user'    => $pdo->prepare("DELETE FROM users WHERE id=?")->execute([(int)$_POST['id']]),
        'toggle_user' => $pdo->prepare("UPDATE users SET is_active=NOT is_active WHERE id=?")->execute([(int)$_POST['id']]),
        'edit_user'   => (function()use($pdo){ $n=clean($_POST['full_name']??'');if($n)$pdo->prepare("UPDATE users SET full_name=? WHERE id=?")->execute([$n,(int)$_POST['id']]); })(),
        default       => null
    };
    // Regions
    match($action){
        'add_region'  => (function()use($pdo){ $n=clean($_POST['name']??'');if($n)$pdo->prepare("INSERT INTO regions(name)VALUES(?)")->execute([$n]); })(),
        'edit_region' => (function()use($pdo){ $n=clean($_POST['name']??'');if($n)$pdo->prepare("UPDATE regions SET name=? WHERE id=?")->execute([$n,(int)$_POST['id']]); })(),
        'del_region'  => $pdo->prepare("DELETE FROM regions WHERE id=?")->execute([(int)$_POST['id']]),
        default       => null
    };
    // Districts
    match($action){
        'add_district' => (function()use($pdo){ $rid=(int)$_POST['region_id'];$n=clean($_POST['name']??'');if($rid&&$n)$pdo->prepare("INSERT INTO districts(region_id,name)VALUES(?,?)")->execute([$rid,$n]); })(),
        'del_district' => $pdo->prepare("DELETE FROM districts WHERE id=?")->execute([(int)$_POST['id']]),
        default        => null
    };
    // Schools
    match($action){
        'add_school' => (function()use($pdo){
            $did=(int)$_POST['district_id'];$n=clean($_POST['name']??'');
            if($did&&$n){
                $pdo->prepare("INSERT INTO schools(district_id,name)VALUES(?,?)")->execute([$did,$n]);
                $schId=$pdo->lastInsertId();
                for($i=1;$i<=11;$i++) $pdo->prepare("INSERT INTO classes(school_id,name)VALUES(?,?)")->execute([$schId,"$i-sinf"]);
            }
        })(),
        'del_school' => $pdo->prepare("DELETE FROM schools WHERE id=?")->execute([(int)$_POST['id']]),
        default      => null
    };
    // Admin key
    if($action==='change_key'){
        $cur=$_POST['cur']??''; $new=$_POST['new']??''; $rep=$_POST['rep']??'';
        $hash=getAdminKey();
        if($cur!==$hash){$msg='Joriy kalit noto\'g\'ri!';$mt='danger';}
        elseif(strlen($new)<6){$msg='Yangi kalit kamida 6 belgi!';$mt='danger';}
        elseif($new!==$rep){$msg='Kalitlar mos kelmadi!';$mt='danger';}
        else{$pdo->prepare("UPDATE admin_config SET cfg_value=? WHERE cfg_key='admin_key'")->execute([password_hash($new,PASSWORD_BCRYPT,['cost'=>12])]);$msg='Kalit yangilandi!';}
    }
    redirect("admin_panel.php?tab=$tab&msg=".urlencode($msg ?: 'Amal bajarildi')."&mt=$mt");
}
if(isset($_GET['msg'])){$msg=clean($_GET['msg']);$mt=clean($_GET['mt']??'success');}

// ── LOAD ─────────────────────────────────────────────────────
$page=max(1,(int)($_GET['page']??1)); $pp=20;
$q=clean($_GET['q']??''); $rf=clean($_GET['rf']??'');
$where='1=1'; $wp=[];
if($q){$where.=" AND (u.full_name LIKE ? OR u.username LIKE ?)";$wp[]="%$q%";$wp[]="%$q%";}
if($rf){$where.=" AND u.role=?";$wp[]=$rf;}
$total=$pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where");
$total->execute($wp);$tot=$total->fetchColumn();
$tpages=max(1,ceil($tot/$pp));$wp[]=$pp;$wp[]=($page-1)*$pp;
$usersS=$pdo->prepare("SELECT u.*,r.name rn,d.name dn,s.name sn,c.name cn FROM users u LEFT JOIN regions r ON r.id=u.region_id LEFT JOIN districts d ON d.id=u.district_id LEFT JOIN schools s ON s.id=u.school_id LEFT JOIN classes c ON c.id=u.class_id WHERE $where ORDER BY u.created_at DESC LIMIT ? OFFSET ?");
$usersS->execute($wp);$users=$usersS->fetchAll();

$regions =$pdo->query("SELECT r.*,COUNT(d.id)dc FROM regions r LEFT JOIN districts d ON d.region_id=r.id GROUP BY r.id ORDER BY r.name")->fetchAll();
$districts=$pdo->query("SELECT d.*,r.name rn,COUNT(s.id)sc FROM districts d JOIN regions r ON r.id=d.region_id LEFT JOIN schools s ON s.district_id=d.id GROUP BY d.id ORDER BY r.name,d.name LIMIT 300")->fetchAll();
$schools  =$pdo->query("SELECT s.*,d.name dn,r.name rn,COUNT(c.id)cc FROM schools s JOIN districts d ON d.id=s.district_id JOIN regions r ON r.id=d.region_id LEFT JOIN classes c ON c.school_id=s.id GROUP BY s.id ORDER BY r.name,d.name,s.name LIMIT 500")->fetchAll();

$stats=[
    'users'    =>$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'teachers' =>$pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher'")->fetchColumn(),
    'students_db' =>$pdo->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn(),
    'schools'  =>$pdo->query("SELECT COUNT(*) FROM schools")->fetchColumn(),
    'regions'  =>$pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn(),
    'certs'    =>$pdo->query("SELECT COUNT(*) FROM achievements")->fetchColumn(),
];
$allRegions=$pdo->query("SELECT id,name FROM regions ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin Panel — <?= SITE_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root{
  --c1:#0f2035;--c2:#1a3a5c;--c3:#2d6a9f;--c4:#3a8fd4;
  --purple:#6d28d9;--purple2:#7c3aed;
  --bg:#0d1b2a;--card:#14253a;--border:rgba(255,255,255,.07);
  --text:#e2e8f0;--muted:#64748b;
  --sidebar-w:240px;
}
*,*::before,*::after{box-sizing:border-box;}
body{font-family:'Inter',sans-serif;background:var(--bg);margin:0;color:var(--text);}

/* SIDEBAR */
.sidebar{width:var(--sidebar-w);background:var(--c1);height:100vh;position:fixed;left:0;top:0;display:flex;flex-direction:column;z-index:200;border-right:1px solid var(--border);}
.sb-logo{padding:16px 14px 12px;border-bottom:1px solid var(--border);}
.sb-brand{display:flex;align-items:center;gap:9px;}
.sb-icon{width:32px;height:32px;background:linear-gradient(135deg,var(--purple),var(--purple2));border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.9rem;color:#fff;}
.sb-name{font-family:'Outfit',sans-serif;font-weight:700;color:#fff;font-size:.88rem;}
.sb-badge{display:inline-flex;align-items:center;gap:4px;background:rgba(109,40,217,.2);border:1px solid rgba(109,40,217,.3);color:#c4b5fd;padding:2px 9px;border-radius:12px;font-size:.68rem;font-weight:600;margin-top:5px;}
.sb-section{padding:11px 14px 3px;font-size:.63rem;font-weight:700;text-transform:uppercase;letter-spacing:1.5px;color:rgba(255,255,255,.25);}
.nav-link{display:flex;align-items:center;gap:8px;padding:8px 12px;margin:1px 7px;border-radius:8px;color:rgba(255,255,255,.55);text-decoration:none;font-size:.83rem;font-weight:500;transition:all .16s;}
.nav-link i{width:17px;text-align:center;font-size:.85rem;}
.nav-link:hover{background:rgba(255,255,255,.05);color:#fff;}
.nav-link.active{background:rgba(109,40,217,.2);color:#c4b5fd;border:1px solid rgba(109,40,217,.22);}
.sb-bot{margin-top:auto;padding:11px;border-top:1px solid var(--border);}

/* MAIN */
.main-wrap{margin-left:var(--sidebar-w);min-height:100vh;}
.topbar{background:var(--card);border-bottom:1px solid var(--border);padding:10px 24px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:99;}
.topbar-title{color:var(--text);font-weight:600;font-size:.88rem;}
.content{padding:22px 24px;}

/* STATS */
.sc{background:var(--card);border-radius:13px;border:1px solid var(--border);padding:17px 19px;}
.sc-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;margin-bottom:9px;}
.sc-val{font-family:'Outfit',sans-serif;font-size:1.55rem;font-weight:800;}
.sc-lbl{font-size:.73rem;color:var(--muted);}

/* TABLE */
.tc{background:var(--card);border-radius:13px;border:1px solid var(--border);overflow:hidden;}
.tc-hd{padding:13px 17px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;}
.tc-title{font-weight:700;font-size:.88rem;}
.table{color:var(--text);margin:0;font-size:.82rem;}
.table th{background:rgba(255,255,255,.03);color:var(--muted);font-size:.69rem;font-weight:700;text-transform:uppercase;letter-spacing:.6px;padding:9px 13px;border-color:var(--border);}
.table td{padding:9px 13px;border-color:var(--border);vertical-align:middle;}
.table tbody tr:hover{background:rgba(255,255,255,.015);}

/* Badges */
.rb-t{background:rgba(45,106,159,.2);color:#7ec8f5;border-radius:5px;padding:2px 7px;font-size:.69rem;font-weight:600;}
.rb-s{background:rgba(34,197,94,.15);color:#86efac;border-radius:5px;padding:2px 7px;font-size:.69rem;font-weight:600;}
.rb-on{background:rgba(34,197,94,.15);color:#86efac;border-radius:5px;padding:2px 8px;font-size:.69rem;font-weight:600;}
.rb-off{background:rgba(239,68,68,.15);color:#fca5a5;border-radius:5px;padding:2px 8px;font-size:.69rem;font-weight:600;}

/* MODAL */
.modal-content{background:#1e2d40;border:1px solid var(--border);border-radius:16px;color:var(--text);}
.modal-header{background:var(--c1);border-radius:16px 16px 0 0;padding:15px 20px;border-color:var(--border);}
.modal-title{color:#fff;font-family:'Outfit',sans-serif;font-weight:700;font-size:.9rem;}
.modal-header .btn-close{filter:invert(1);opacity:.6;}
.modal-body{padding:20px;}
.modal-footer{border-color:var(--border);padding:12px 20px;}
.form-label{font-size:.77rem;font-weight:600;color:var(--muted);}
.form-control,.form-select{background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:var(--text);border-radius:8px;font-size:.84rem;padding:8px 11px;}
.form-control:focus,.form-select:focus{border-color:var(--c4);box-shadow:0 0 0 3px rgba(58,143,212,.15);background:rgba(255,255,255,.1);}
.form-control::placeholder{color:rgba(255,255,255,.25);}
.form-select option{background:#1e2d40;}

/* Pagination */
.pagination .page-link{background:var(--card);border-color:var(--border);color:var(--text);font-size:.78rem;}
.pagination .page-item.active .page-link{background:var(--c4);border-color:var(--c4);}

/* Search bar */
.sbar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.sbar .form-control,.sbar .form-select{max-width:180px;}

@media(max-width:768px){
  .sidebar{transform:translateX(-100%);}
  .sidebar.open{transform:translateX(0);}
  .main-wrap{margin-left:0;}
  .content{padding:14px;}
}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <div class="sb-logo">
    <div class="sb-brand">
      <div class="sb-icon"><i class="fas fa-shield-halved"></i></div>
      <span class="sb-name">Admin Panel</span>
    </div>
    <div class="sb-badge"><i class="fas fa-lock me-1" style="font-size:.55rem"></i><?= SITE_NAME ?></div>
  </div>
  <nav style="flex:1;overflow-y:auto;padding:5px 0">
    <div class="sb-section">Dashboard</div>
    <a class="nav-link <?= $tab==='overview'?'active':'' ?>" href="?tab=overview"><i class="fas fa-gauge-high"></i>Statistika</a>
    <div class="sb-section">Boshqaruv</div>
    <a class="nav-link <?= $tab==='users'?'active':'' ?>"     href="?tab=users"><i class="fas fa-users"></i>Foydalanuvchilar</a>
    <a class="nav-link <?= $tab==='schools'?'active':'' ?>"   href="?tab=schools"><i class="fas fa-school"></i>Maktablar</a>
    <a class="nav-link <?= $tab==='regions'?'active':'' ?>"   href="?tab=regions"><i class="fas fa-map"></i>Viloyatlar</a>
    <a class="nav-link <?= $tab==='districts'?'active':'' ?>" href="?tab=districts"><i class="fas fa-location-dot"></i>Tumanlar</a>
    <div class="sb-section">Tizim</div>
    <a class="nav-link <?= $tab==='settings'?'active':'' ?>"  href="?tab=settings"><i class="fas fa-gear"></i>Sozlamalar</a>
  </nav>
  <div class="sb-bot">
    <a href="?logout=1" class="nav-link" style="color:rgba(239,68,68,.7)"><i class="fas fa-right-from-bracket"></i>Chiqish</a>
  </div>
</aside>

<div class="main-wrap">
  <div class="topbar">
    <div class="topbar-title">
      <button onclick="document.getElementById('sidebar').classList.toggle('open')" style="background:none;border:none;color:var(--muted);font-size:1.1rem;margin-right:8px"><i class="fas fa-bars"></i></button>
      Admin / <?= ucfirst($tab) ?>
    </div>
    <a href="?logout=1" class="btn btn-sm" style="background:rgba(239,68,68,.15);color:#fca5a5;border:none;border-radius:8px;font-size:.76rem"><i class="fas fa-right-from-bracket me-1"></i>Chiqish</a>
  </div>

  <div class="content">

    <?php if($msg): ?>
    <div class="alert alert-<?= $mt ?> alert-dismissible fade show" style="font-size:.83rem;border-radius:9px">
      <?= $msg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- ====================================================
         STATISTIKA
    ==================================================== -->
    <?php if($tab==='overview'): ?>
    <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin-bottom:16px">Tizim statistikasi</h5>
    <div class="row g-3 mb-4">
      <?php
      $scs=[
        ['fas fa-users','rgba(45,106,159,.25)',$stats['users'],'Jami foydalanuvchilar'],
        ['fas fa-chalkboard-teacher','rgba(245,158,11,.2)',$stats['teachers'],'O\'qituvchilar'],
        ['fas fa-user-graduate','rgba(34,197,94,.15)',$stats['students_db'],'O\'quvchilar'],
        ['fas fa-school','rgba(109,40,217,.2)',$stats['schools'],'Maktablar'],
        ['fas fa-map','rgba(239,68,68,.15)',$stats['regions'],'Viloyatlar'],
        ['fas fa-award','rgba(6,182,212,.15)',$stats['certs'],'Sertifikatlar'],
      ];
      foreach($scs as $s): ?>
      <div class="col-6 col-md-4 col-xl-2">
        <div class="sc">
          <div class="sc-icon" style="background:<?= $s[1] ?>"><i class="<?= $s[0] ?>"></i></div>
          <div class="sc-val"><?= $s[2] ?></div>
          <div class="sc-lbl"><?= $s[3] ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="tc">
      <div class="tc-hd"><span class="tc-title">Oxirgi foydalanuvchilar</span>
        <a href="?tab=users" style="font-size:.78rem;color:var(--c4);text-decoration:none">Hammasi →</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>Ism</th><th>Login</th><th>Rol</th><th>Maktab</th><th>Sana</th></tr></thead>
          <tbody>
            <?php foreach(array_slice($users,0,8) as $u): ?>
            <tr>
              <td><strong><?= e($u['full_name']) ?></strong></td>
              <td class="text-muted">@<?= e($u['username']) ?></td>
              <td><span class="<?= $u['role']==='teacher'?'rb-t':'rb-s' ?>"><?= $u['role']==='teacher'?'O\'qituvchi':'O\'quvchi' ?></span></td>
              <td style="font-size:.78rem"><?= e($u['sn']??'—') ?></td>
              <td style="font-size:.78rem;color:var(--muted)"><?= date('d.m.Y',strtotime($u['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         FOYDALANUVCHILAR
    ==================================================== -->
    <?php elseif($tab==='users'): ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin:0">Foydalanuvchilar
        <span class="badge" style="background:var(--c4);border-radius:6px;font-size:.72rem"><?= $tot ?></span>
      </h5>
    </div>
    <form method="GET" class="sbar">
      <input type="hidden" name="tab" value="users">
      <input type="text" name="q" class="form-control" placeholder="Ism yoki login..." value="<?= e($q) ?>" style="background:rgba(255,255,255,.07);border-color:var(--border);color:#fff;">
      <select name="rf" class="form-select" style="background:rgba(255,255,255,.07);border-color:var(--border);color:#fff;">
        <option value="">Barcha</option>
        <option value="teacher" <?= $rf==='teacher'?'selected':'' ?>>O'qituvchi</option>
        <option value="student" <?= $rf==='student'?'selected':'' ?>>O'quvchi</option>
      </select>
      <button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:8px;padding:6px 14px">
        <i class="fas fa-magnifying-glass me-1"></i>Qidirish
      </button>
      <?php if($q||$rf): ?><a href="?tab=users" class="btn btn-sm" style="background:rgba(255,255,255,.07);color:var(--muted);border:none;border-radius:8px">✕</a><?php endif; ?>
    </form>
    <div class="tc">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>#</th><th>Ism-Familiya</th><th>Login</th><th>Rol</th><th>Maktab / Sinf</th><th>Status</th><th>Sana</th><th>Amal</th></tr></thead>
          <tbody>
            <?php if(empty($users)): ?>
            <tr><td colspan="8" class="text-center py-4" style="color:var(--muted)">Natija topilmadi</td></tr>
            <?php else: ?>
            <?php foreach($users as $i=>$u): ?>
            <tr>
              <td style="color:var(--muted)"><?= ($page-1)*$pp+$i+1 ?></td>
              <td><strong><?= e($u['full_name']) ?></strong></td>
              <td style="color:var(--muted)">@<?= e($u['username']) ?></td>
              <td><span class="<?= $u['role']==='teacher'?'rb-t':'rb-s' ?>"><?= $u['role']==='teacher'?'O\'qituvchi':'O\'quvchi' ?></span></td>
              <td style="font-size:.78rem"><?= e($u['sn']??'—') ?><br><span style="color:var(--muted)"><?= e($u['cn']??'') ?></span></td>
              <td>
                <form method="POST" style="display:inline">
                  <input type="hidden" name="action" value="toggle_user"><input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <button type="submit" style="border:none;cursor:pointer;border-radius:5px;padding:2px 8px;font-size:.69rem;font-weight:600"
                    class="<?= $u['is_active']?'rb-on':'rb-off' ?>">
                    <?= $u['is_active']?'Faol':'Bloklangan' ?>
                  </button>
                </form>
              </td>
              <td style="font-size:.76rem;color:var(--muted)"><?= date('d.m.Y',strtotime($u['created_at'])) ?></td>
              <td>
                <div class="d-flex gap-1">
                  <button class="btn btn-sm" style="background:rgba(45,106,159,.25);color:#7ec8f5;border:none;border-radius:6px;padding:3px 8px"
                    data-bs-toggle="modal" data-bs-target="#editUserModal"
                    onclick="setEdit('editUserModal',{id:<?= $u['id'] ?>,name:'<?= addslashes(e($u['full_name'])) ?>'})">
                    <i class="fas fa-pen"></i>
                  </button>
                  <form method="POST" onsubmit="return confirm('O\'chirilsinmi?')" style="display:inline">
                    <input type="hidden" name="action" value="del_user"><input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,.2);color:#fca5a5;border:none;border-radius:6px;padding:3px 8px">
                      <i class="fas fa-trash"></i>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if($tpages>1): ?>
      <div style="padding:11px 16px">
        <nav><ul class="pagination pagination-sm mb-0">
          <?php for($p=1;$p<=$tpages;$p++): ?>
          <li class="page-item <?= $p==$page?'active':'' ?>">
            <a class="page-link" href="?tab=users&page=<?= $p ?>&q=<?= urlencode($q) ?>&rf=<?= $rf ?>"><?= $p ?></a>
          </li>
          <?php endfor; ?>
        </ul></nav>
      </div>
      <?php endif; ?>
    </div>

    <!-- ====================================================
         MAKTABLAR
    ==================================================== -->
    <?php elseif($tab==='schools'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin:0">Maktablar
        <span class="badge" style="background:var(--c4);border-radius:6px;font-size:.72rem"><?= count($schools) ?></span>
      </h5>
      <button class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:9px;padding:7px 14px;font-weight:600"
        data-bs-toggle="modal" data-bs-target="#addSchoolModal">
        <i class="fas fa-plus me-1"></i>Maktab qo'shish
      </button>
    </div>
    <div class="tc">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>#</th><th>Maktab nomi</th><th>Tuman</th><th>Viloyat</th><th>Sinflar</th><th>Amal</th></tr></thead>
          <tbody>
            <?php foreach($schools as $i=>$s): ?>
            <tr>
              <td style="color:var(--muted)"><?= $i+1 ?></td>
              <td><strong><?= e($s['name']) ?></strong></td>
              <td style="font-size:.8rem"><?= e($s['dn']) ?></td>
              <td style="font-size:.78rem;color:var(--muted)"><?= e($s['rn']) ?></td>
              <td><span style="background:rgba(109,40,217,.2);color:#c4b5fd;border-radius:5px;padding:2px 8px;font-size:.7rem"><?= $s['cc'] ?> sinf</span></td>
              <td>
                <form method="POST" onsubmit="return confirm('Maktab va barcha ma\'lumotlar o\'chiriladi!')" style="display:inline">
                  <input type="hidden" name="action" value="del_school"><input type="hidden" name="id" value="<?= $s['id'] ?>">
                  <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,.2);color:#fca5a5;border:none;border-radius:6px;padding:3px 8px"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         VILOYATLAR
    ==================================================== -->
    <?php elseif($tab==='regions'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin:0">Viloyatlar</h5>
      <button class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:9px;padding:7px 14px;font-weight:600"
        data-bs-toggle="modal" data-bs-target="#addRegionModal">
        <i class="fas fa-plus me-1"></i>Qo'shish
      </button>
    </div>
    <div class="tc">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>#</th><th>Viloyat nomi</th><th>Tumanlar</th><th>Amal</th></tr></thead>
          <tbody>
            <?php foreach($regions as $i=>$r): ?>
            <tr>
              <td style="color:var(--muted)"><?= $i+1 ?></td>
              <td><strong><?= e($r['name']) ?></strong></td>
              <td><?= $r['dc'] ?> ta</td>
              <td>
                <div class="d-flex gap-1">
                  <button class="btn btn-sm" style="background:rgba(45,106,159,.25);color:#7ec8f5;border:none;border-radius:6px;padding:3px 8px"
                    data-bs-toggle="modal" data-bs-target="#editRegionModal"
                    onclick="setEdit('editRegionModal',{id:<?= $r['id'] ?>,name:'<?= addslashes(e($r['name'])) ?>'})">
                    <i class="fas fa-pen"></i>
                  </button>
                  <form method="POST" onsubmit="return confirm('Viloyat va barcha bog\'liq ma\'lumotlar o\'chiriladi!')" style="display:inline">
                    <input type="hidden" name="action" value="del_region"><input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,.2);color:#fca5a5;border:none;border-radius:6px;padding:3px 8px"><i class="fas fa-trash"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         TUMANLAR
    ==================================================== -->
    <?php elseif($tab==='districts'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin:0">Tumanlar
        <span class="badge" style="background:var(--c4);border-radius:6px;font-size:.72rem"><?= count($districts) ?></span>
      </h5>
      <button class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:9px;padding:7px 14px;font-weight:600"
        data-bs-toggle="modal" data-bs-target="#addDistrictModal">
        <i class="fas fa-plus me-1"></i>Qo'shish
      </button>
    </div>
    <div class="tc">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>#</th><th>Tuman nomi</th><th>Viloyat</th><th>Maktablar</th><th>Amal</th></tr></thead>
          <tbody>
            <?php foreach($districts as $i=>$d): ?>
            <tr>
              <td style="color:var(--muted);font-size:.76rem"><?= $i+1 ?></td>
              <td><strong><?= e($d['name']) ?></strong></td>
              <td style="font-size:.78rem;color:var(--muted)"><?= e($d['rn']) ?></td>
              <td><?= $d['sc'] ?> ta</td>
              <td>
                <form method="POST" onsubmit="return confirm('Tuman o\'chirilsinmi?')" style="display:inline">
                  <input type="hidden" name="action" value="del_district"><input type="hidden" name="id" value="<?= $d['id'] ?>">
                  <button type="submit" class="btn btn-sm" style="background:rgba(239,68,68,.2);color:#fca5a5;border:none;border-radius:6px;padding:3px 8px"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         SOZLAMALAR
    ==================================================== -->
    <?php elseif($tab==='settings'): ?>
    <h5 style="font-family:'Outfit',sans-serif;font-weight:800;margin-bottom:16px">Sozlamalar</h5>
    <div class="row g-3">
      <div class="col-md-5">
        <div class="tc">
          <div class="tc-hd"><span class="tc-title"><i class="fas fa-key me-2"></i>Admin kalitini o'zgartirish</span></div>
          <div style="padding:18px">
            <form method="POST">
              <input type="hidden" name="action" value="change_key">
              <div class="mb-3"><label class="form-label">Joriy kalit</label><input type="password" name="cur" class="form-control" required></div>
              <div class="mb-3"><label class="form-label">Yangi kalit</label><input type="password" name="new" class="form-control" required minlength="6"></div>
              <div class="mb-3"><label class="form-label">Tasdiqlash</label><input type="password" name="rep" class="form-control" required></div>
              <button type="submit" class="btn btn-sm w-100" style="background:var(--purple2);color:#fff;border:none;border-radius:8px;padding:9px;font-weight:600">
                <i class="fas fa-shield-check me-1"></i>Yangilash
              </button>
            </form>
          </div>
        </div>
      </div>
      <div class="col-md-7">
        <div class="tc">
          <div class="tc-hd"><span class="tc-title"><i class="fas fa-circle-info me-2"></i>Tizim ma'lumotlari</span></div>
          <div style="padding:18px">
            <?php
            $info=[['Sayt nomi',SITE_NAME],['PHP versiyasi',phpversion()],['Database',DB_NAME.' @ '.DB_HOST],
                   ['Foydalanuvchilar',$stats['users'].' ta'],['Maktablar',$stats['schools'].' ta'],['Sertifikatlar',$stats['certs'].' ta']];
            foreach($info as $it): ?>
            <div class="d-flex justify-content-between py-2" style="border-bottom:1px solid var(--border);font-size:.82rem">
              <span style="color:var(--muted)"><?= $it[0] ?></span>
              <strong><?= $it[1] ?></strong>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <?php endif; // tab end ?>
  </div>
</div>

<!-- ============================================================
     MODALS
============================================================ -->

<!-- User edit -->
<div class="modal fade" id="editUserModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:380px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title">Foydalanuvchini tahrirlash</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="action" value="edit_user"><input type="hidden" name="id" id="eu-id">
        <div class="modal-body"><label class="form-label">Ism-Familiya</label><input type="text" name="full_name" id="eu-name" class="form-control" required></div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:7px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Add Region -->
<div class="modal fade" id="addRegionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:360px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title">Viloyat qo'shish</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST"><input type="hidden" name="action" value="add_region">
        <div class="modal-body"><label class="form-label">Viloyat nomi *</label><input type="text" name="name" class="form-control" required></div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:7px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Region -->
<div class="modal fade" id="editRegionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:360px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title">Viloyatni tahrirlash</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST"><input type="hidden" name="action" value="edit_region"><input type="hidden" name="id" id="er-id">
        <div class="modal-body"><label class="form-label">Viloyat nomi *</label><input type="text" name="name" id="er-name" class="form-control" required></div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:7px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Add District -->
<div class="modal fade" id="addDistrictModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:380px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title">Tuman qo'shish</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST"><input type="hidden" name="action" value="add_district">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label">Viloyat *</label>
            <select name="region_id" class="form-select" required>
              <option value="">— Tanlang —</option>
              <?php foreach($allRegions as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <label class="form-label">Tuman nomi *</label><input type="text" name="name" class="form-control" required>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:7px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Add School -->
<div class="modal fade" id="addSchoolModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title">Maktab qo'shish</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST"><input type="hidden" name="action" value="add_school">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label">Viloyat</label>
            <select id="sch-region" class="form-select" onchange="loadAdminDistricts(this.value)">
              <option value="">— Tanlang —</option>
              <?php foreach($allRegions as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3"><label class="form-label">Tuman *</label>
            <select name="district_id" id="sch-district" class="form-select" required disabled>
              <option value="">— Avval viloyat tanlang —</option>
            </select>
          </div>
          <div class="mb-2"><label class="form-label">Maktab nomi *</label><input type="text" name="name" class="form-control" required placeholder="15-umumta'lim maktabi"></div>
          <div style="background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.2);border-radius:8px;padding:8px 11px;font-size:.75rem;color:#86efac">
            <i class="fas fa-circle-check me-1"></i>Maktab qo'shilganda 1–11-sinflar avtomatik yaratiladi
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c4);color:#fff;border:none;border-radius:7px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setEdit(modalId,data){
  if(modalId==='editUserModal'){ document.getElementById('eu-id').value=data.id; document.getElementById('eu-name').value=data.name; }
  if(modalId==='editRegionModal'){ document.getElementById('er-id').value=data.id; document.getElementById('er-name').value=data.name; }
}
async function loadAdminDistricts(rid){
  const sel=document.getElementById('sch-district');
  sel.disabled=true; sel.innerHTML='<option>Yuklanmoqda...</option>';
  if(!rid){ sel.innerHTML='<option value="">— Avval viloyat —</option>'; return; }
  const r=await fetch(`?ajax=1&rid=${rid}`);
  const data=await r.json();
  sel.innerHTML='<option value="">— Tuman tanlang —</option>';
  data.forEach(d=>{const o=document.createElement('option');o.value=d.id;o.textContent=d.name;sel.appendChild(o);});
  sel.disabled=false;
}
</script>
</body>
</html>
