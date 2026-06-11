<?php
require_once 'config.php';
require_once 'upload_handler.php';
requireLogin();

$user=currentUser();
if(!$user){session_destroy();redirect('index.php');}

$pdo=db();
$role=$user['role'];
$tab=clean($_GET['tab']??'home');
if(isset($_GET['logout'])){session_destroy();redirect('index.php');}

// ── POST amallar ────────────────────────────────────────────
$msg=''; $msgType='success';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $action=clean($_POST['action']??'');

    if($role==='teacher'){
        // O'quvchi qo'shish
        if($action==='add_student'){
            $nm=clean($_POST['full_name']??'');
            $bd=clean($_POST['birth_date']??'');
            $ph=clean($_POST['phone']??'');
            if($nm){
                $pdo->prepare("INSERT INTO students_data(full_name,class_id,school_id,birth_date,phone,added_by) VALUES(?,?,?,?,?,?)")
                    ->execute([$nm,$user['class_id'],$user['school_id'],$bd?:null,$ph?:null,$user['id']]);
                $msg='O\'quvchi qo\'shildi!';
            }
            redirect('dashboard.php?tab=students&msg='.urlencode($msg));
        }

        // O'quvchi o'chirish
        if($action==='del_student'){
            $sid=(int)$_POST['sid'];
            $pdo->prepare("DELETE FROM students_data WHERE id=? AND school_id=?")->execute([$sid,$user['school_id']]);
            redirect('dashboard.php?tab=students&msg=O\'chirildi');
        }

        // Profil rasmi yuklash
        if($action==='upload_photo'&&isset($_FILES['photo'])){
            $sid=(int)$_POST['sid'];
            $r=uploadProfilePhoto($sid,$_FILES['photo']);
            $msg=$r['ok']?'Profil rasmi yangilandi!':'❌ '.$r['err'];
            $msgType=$r['ok']?'success':'danger';
            redirect('dashboard.php?tab=students&msg='.urlencode($msg).'&mt='.$msgType);
        }

        // O'quvchi tug'ilgan sana va telefon yangilash (o'qituvchi tomonidan)
        if($action==='update_student_info'){
            $sid = (int)$_POST['sid'];
            $bd  = clean($_POST['birth_date'] ?? '');
            $ph  = clean($_POST['phone']      ?? '');
            $pdo->prepare("UPDATE students_data SET birth_date=?, phone=? WHERE id=? AND school_id=? AND class_id=?")
                ->execute([$bd?:null, $ph?:null, $sid, $user['school_id'], $user['class_id']]);
            $msg = "✅ O'quvchi ma'lumotlari yangilandi!";
            redirect('dashboard.php?tab=students&msg='.urlencode($msg));
        }

        // Sertifikat yuklash
        if($action==='upload_cert'&&isset($_FILES['cert_img'])){
            $sid=(int)$_POST['sid'];
            $r=uploadCert($sid,$_FILES['cert_img'],[
                'title'       =>$_POST['cert_title']??'',
                'type'        =>$_POST['cert_type']??'sertifikat',
                'issued_date' =>$_POST['cert_date']??'',
                'issued_by'   =>$_POST['cert_issuer']??'',
                'description' =>$_POST['cert_desc']??'',
            ],$user['id']);

            // Tug'ilgan sana va telefon ham yangilash (agar kiritilgan bo'lsa)
            $bd = clean($_POST['cert_birth_date'] ?? '');
            $ph = clean($_POST['cert_phone']       ?? '');
            if ($bd || $ph) {
                $fields = []; $vals = [];
                if ($bd) { $fields[] = 'birth_date=?'; $vals[] = $bd; }
                if ($ph) { $fields[] = 'phone=?';      $vals[] = $ph; }
                $vals[] = $sid; $vals[] = $user['school_id']; $vals[] = $user['class_id'];
                $pdo->prepare("UPDATE students_data SET ".implode(',',$fields)." WHERE id=? AND school_id=? AND class_id=?")
                    ->execute($vals);
            }

            $msg=$r['ok']?'Sertifikat yuklandi!':'❌ '.$r['err'];
            $msgType=$r['ok']?'success':'danger';
            redirect('dashboard.php?tab=students&msg='.urlencode($msg).'&mt='.$msgType);
        }

        // Sertifikat o'chirish
        if($action==='del_cert'){
            deleteCert((int)$_POST['cert_id']);
            redirect('dashboard.php?tab=students&msg=Sertifikat+o\'chirildi');
        }

        // Baho qo'shish
        if($action==='add_grade'){
            $sid=(int)$_POST['student_id'];
            $subj=clean($_POST['subject']??'');
            $gr=(int)$_POST['grade'];
            $note=clean($_POST['note']??'');
            $date=clean($_POST['grade_date']??date('Y-m-d'));
            if($sid&&$subj&&$gr>=1&&$gr<=5){
                $pdo->prepare("INSERT INTO grades(student_id,subject,grade,note,given_by,grade_date) VALUES(?,?,?,?,?,?)")
                    ->execute([$sid,$subj,$gr,$note,$user['id'],$date]);
            }
            redirect('dashboard.php?tab=grades&msg=Baho+qo\'shildi');
        }
    }
}

if(isset($_GET['msg'])){$msg=clean($_GET['msg']);$msgType=clean($_GET['mt']??'success');}

// ── Ma'lumotlarni yuklash ────────────────────────────────────
$students=[];$grades=[];$certs=[];
if($role==='teacher'){
    $s=$pdo->prepare("SELECT * FROM students_data WHERE school_id=? AND class_id=? ORDER BY full_name");
    $s->execute([$user['school_id'],$user['class_id']]);
    $students=$s->fetchAll();

    $s=$pdo->prepare("SELECT g.*,sd.full_name sname FROM grades g JOIN students_data sd ON sd.id=g.student_id WHERE sd.school_id=? AND sd.class_id=? ORDER BY g.grade_date DESC LIMIT 100");
    $s->execute([$user['school_id'],$user['class_id']]);
    $grades=$s->fetchAll();
}else{
    $s=$pdo->prepare("SELECT * FROM students_data WHERE user_id=?");
    $s->execute([$user['id']]);
    $myInfo=$s->fetch();
    if($myInfo){
        $s=$pdo->prepare("SELECT * FROM grades WHERE student_id=? ORDER BY grade_date DESC");
        $s->execute([$myInfo['id']]);
        $grades=$s->fetchAll();
        $s=$pdo->prepare("SELECT * FROM achievements WHERE student_id=? ORDER BY issued_date DESC,created_at DESC");
        $s->execute([$myInfo['id']]);
        $certs=$s->fetchAll();
    }
}

// O'quvchi uchun sertifikatlar (o'qituvchi panelida)
function getStudentCerts(int $sid): array {
    $s=db()->prepare("SELECT * FROM achievements WHERE student_id=? ORDER BY created_at DESC");
    $s->execute([$sid]); return $s->fetchAll();
}

$subjects=['Matematika','Algebra','Geometriya','Fizika','Kimyo','Biologiya','Tarix','Geografiya','O\'zbek tili','Adabiyot','Ingliz tili','Rus tili','Informatika','Jismoniy tarbiya'];
$achTypes=['sertifikat'=>['🎓','#3b82f6','#dbeafe'],'diplom'=>['🏆','#f59e0b','#fef3c7'],'yorliq'=>['🥇','#22c55e','#dcfce7'],'medal'=>['🏅','#8b5cf6','#ede9fe'],'boshqa'=>['📄','#64748b','#f1f5f9']];
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $role==='teacher'?'O\'qituvchi':'O\'quvchi' ?> — <?= SITE_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root{
  --c1:#1e3a5f;--c2:#2d6a9f;--c3:#3a8fd4;--c4:#e8f4fc;
  --bg:#f0f5fa;--white:#fff;--border:#dde4ee;
  --sidebar-w:250px;
}
*,*::before,*::after{box-sizing:border-box;}
body{font-family:'Inter',sans-serif;background:var(--bg);margin:0;color:#1a2840;}

/* SIDEBAR */
.sidebar{
  width:var(--sidebar-w);background:var(--c1);
  height:100vh;position:fixed;left:0;top:0;
  display:flex;flex-direction:column;z-index:200;
  border-right:1px solid rgba(255,255,255,.06);
  transition:transform .3s;
}
.sb-logo{padding:18px 16px 14px;border-bottom:1px solid rgba(255,255,255,.07);}
.sb-logo .lg-icon{width:34px;height:34px;background:linear-gradient(135deg,var(--c3),#5bc4f5);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:1rem;color:#fff;margin-bottom:7px;}
.sb-logo .lg-name{font-family:'Outfit',sans-serif;font-weight:700;color:#fff;font-size:.88rem;}
.sb-logo .lg-sub{color:rgba(255,255,255,.35);font-size:.7rem;}
.sb-section{padding:12px 14px 4px;font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:1.5px;color:rgba(255,255,255,.28);}
.nav-link{display:flex;align-items:center;gap:9px;padding:8px 14px;margin:1px 8px;border-radius:8px;color:rgba(255,255,255,.6);text-decoration:none;font-size:.86rem;font-weight:500;transition:all .18s;}
.nav-link i{width:18px;text-align:center;font-size:.88rem;}
.nav-link:hover{background:rgba(255,255,255,.06);color:#fff;}
.nav-link.active{background:rgba(58,143,212,.2);color:#fff;border:1px solid rgba(58,143,212,.25);}
.sb-user{margin-top:auto;padding:13px;border-top:1px solid rgba(255,255,255,.07);}
.user-mini{background:rgba(255,255,255,.06);border-radius:11px;padding:11px;display:flex;align-items:center;gap:9px;}
.user-av{width:34px;height:34px;background:linear-gradient(135deg,var(--c3),#5bc4f5);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0;}
.user-nm{color:#fff;font-size:.8rem;font-weight:600;}
.user-rl{color:rgba(255,255,255,.38);font-size:.68rem;}

/* MAIN */
.main-wrap{margin-left:var(--sidebar-w);min-height:100vh;}
.topbar{background:var(--white);border-bottom:1px solid var(--border);padding:11px 24px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:99;}
.topbar .breadcrumb{margin:0;font-size:.8rem;}
.topbar .breadcrumb-item.active{color:#64748b;}
.content{padding:24px;}

/* STAT CARDS */
.stat-card{background:#fff;border-radius:14px;border:1px solid var(--border);padding:18px 20px;display:flex;align-items:center;gap:14px;}
.stat-icon{width:44px;height:44px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:1.25rem;flex-shrink:0;}
.stat-val{font-family:'Outfit',sans-serif;font-size:1.65rem;font-weight:800;line-height:1;}
.stat-lbl{font-size:.75rem;color:#64748b;margin-top:2px;}

/* SECTION HEADER */
.sec-hd{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px;}
.sec-title{font-family:'Outfit',sans-serif;font-weight:700;font-size:1.05rem;margin:0;}
.sec-sub{font-size:.78rem;color:#64748b;}

/* TABLE */
.tbl-card{background:#fff;border-radius:14px;border:1px solid var(--border);overflow:hidden;}
.tbl-card table{margin:0;font-size:.84rem;}
.tbl-card th{background:#f8fafc;color:#64748b;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.6px;padding:10px 14px;border-color:var(--border);}
.tbl-card td{padding:10px 14px;border-color:var(--border);vertical-align:middle;}
.tbl-card tbody tr:hover{background:#fafcff;}

/* Grade badge */
.gr{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:6px;font-weight:700;font-size:.85rem;}
.gr-5{background:#dcfce7;color:#166534;}.gr-4{background:#dbeafe;color:#1e40af;}
.gr-3{background:#fef3c7;color:#92400e;}.gr-2{background:#fee2e2;color:#991b1b;}

/* Student actions (3 buttons) */
.action-btns{display:flex;gap:5px;flex-wrap:nowrap;}
.ab{border:none;border-radius:7px;padding:5px 9px;cursor:pointer;transition:opacity .2s;font-size:.78rem;white-space:nowrap;}
.ab:hover{opacity:.8;}
.ab-photo{background:#dbeafe;color:#1d6fce;}
.ab-cert {background:#fef3c7;color:#92400e;}
.ab-del  {background:#fee2e2;color:#dc2626;}

/* GALLERY */
.cert-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px;}
.cert-card{background:#fff;border:1px solid var(--border);border-radius:13px;overflow:hidden;transition:transform .2s,box-shadow .2s;}
.cert-card:hover{transform:translateY(-4px);box-shadow:0 10px 28px rgba(30,58,95,.12);}
.cert-img{height:150px;overflow:hidden;background:#f1f5f9;position:relative;cursor:pointer;}
.cert-img img{width:100%;height:100%;object-fit:cover;transition:transform .3s;}
.cert-card:hover .cert-img img{transform:scale(1.05);}
.cert-overlay{position:absolute;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .2s;}
.cert-card:hover .cert-overlay{opacity:1;}
.cert-type-badge{position:absolute;top:8px;left:8px;border-radius:16px;padding:2px 9px;font-size:.68rem;font-weight:700;}
.cert-body{padding:10px 12px;}
.cert-title{font-weight:700;font-size:.82rem;margin-bottom:3px;line-height:1.3;}
.cert-meta{font-size:.72rem;color:#64748b;}

/* Info banner */
.info-banner{background:linear-gradient(135deg,var(--c1),#1a4a7a);border-radius:14px;padding:20px 24px;color:#fff;display:flex;align-items:center;gap:18px;flex-wrap:wrap;margin-bottom:20px;}
.ib-item{font-size:.78rem;color:rgba(255,255,255,.55);}
.ib-val{font-weight:700;font-size:.9rem;}

/* Avatar */
.stu-av{width:36px;height:36px;border-radius:8px;object-fit:cover;background:linear-gradient(135deg,var(--c3),#5bc4f5);display:flex;align-items:center;justify-content:center;color:#fff;font-size:.85rem;flex-shrink:0;}

/* LIGHTBOX */
.lightbox{display:none;position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:9999;align-items:center;justify-content:center;}
.lightbox.show{display:flex;}
.lb-inner{position:relative;max-width:90vw;max-height:90vh;}
.lb-img{max-width:100%;max-height:85vh;object-fit:contain;border-radius:8px;}
.lb-close{position:absolute;top:-38px;right:0;background:rgba(255,255,255,.15);border:none;color:#fff;width:34px;height:34px;border-radius:50%;cursor:pointer;font-size:.9rem;}
.lb-caption{text-align:center;color:rgba(255,255,255,.7);font-size:.82rem;margin-top:10px;}

/* MODAL */
.modal-content{border-radius:17px;border:none;box-shadow:0 20px 56px rgba(0,0,0,.12);}
.modal-header{background:var(--c1);border-radius:17px 17px 0 0;padding:16px 20px;border:none;}
.modal-title{color:#fff;font-family:'Outfit',sans-serif;font-weight:700;font-size:.92rem;}
.modal-header .btn-close{filter:invert(1);opacity:.7;}
.modal-body{padding:20px;}
.modal-footer{padding:12px 20px;border-color:var(--border);}
.form-label{font-size:.78rem;font-weight:600;color:#64748b;}
.form-control,.form-select{border-color:var(--border);border-radius:8px;font-size:.86rem;padding:8px 11px;}
.form-control:focus,.form-select:focus{border-color:var(--c3);box-shadow:0 0 0 3px rgba(58,143,212,.12);}
.form-select option{background:#fff;}

/* Upload zone */
.upload-zone{border:2px dashed var(--border);border-radius:12px;padding:22px;text-align:center;cursor:pointer;transition:all .2s;background:#fafcff;}
.upload-zone:hover,.upload-zone.dov{border-color:var(--c3);background:#eff8ff;}
.upload-zone input{display:none;}

/* Profile photo in student view */
.student-profile-photo{
  width:110px;height:110px;border-radius:50%;
  object-fit:cover;border:3px solid #fff;
  box-shadow:0 4px 16px rgba(30,58,95,.15);
}
.profile-placeholder{
  width:110px;height:110px;border-radius:50%;
  background:linear-gradient(135deg,#1e3a5f,#2d6a9f);
  display:flex;align-items:center;justify-content:center;
  font-size:2.5rem;color:rgba(255,255,255,.6);
  border:3px solid #fff;box-shadow:0 4px 16px rgba(30,58,95,.15);
}

/* Mobile */
.mob-topbar{display:none;}
@media(max-width:768px){
  .sidebar{transform:translateX(-100%);}
  .sidebar.open{transform:translateX(0);}
  .main-wrap{margin-left:0;}
  .mob-topbar{display:flex;align-items:center;justify-content:space-between;padding:11px 16px;background:var(--c1);position:sticky;top:0;z-index:300;}
  .overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:199;}
  .overlay.show{display:block;}
  .content{padding:14px;}
  .action-btns{flex-wrap:wrap;}
}
</style>
</head>
<body>

<!-- Mobile topbar -->
<div class="mob-topbar">
  <button onclick="toggleSide()" style="background:none;border:none;color:#fff;font-size:1.3rem"><i class="fas fa-bars"></i></button>
  <span style="color:#fff;font-family:'Outfit',sans-serif;font-weight:700;font-size:.9rem"><?= SITE_NAME ?></span>
  <a href="?logout=1" style="color:rgba(255,255,255,.6)"><i class="fas fa-sign-out-alt"></i></a>
</div>
<div class="overlay" id="overlay" onclick="toggleSide()"></div>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
  <div class="sb-logo">
    <div class="lg-icon"><i class="fas fa-graduation-cap"></i></div>
    <div class="lg-name"><?= SITE_NAME ?></div>
    <div class="lg-sub"><?= $role==='teacher'?'O\'qituvchi':'O\'quvchi' ?> paneli</div>
  </div>
  <nav style="flex:1;overflow-y:auto;padding:6px 0">
    <div class="sb-section">Asosiy</div>
    <a class="nav-link <?= $tab==='home'?'active':'' ?>" href="?tab=home">
      <i class="fas fa-th-large"></i>Bosh sahifa
    </a>
    <?php if($role==='teacher'): ?>
    <div class="sb-section">Boshqaruv</div>
    <a class="nav-link <?= $tab==='students'?'active':'' ?>" href="?tab=students">
      <i class="fas fa-users"></i>O'quvchilar
    </a>
    <a class="nav-link <?= $tab==='grades'?'active':'' ?>" href="?tab=grades">
      <i class="fas fa-clipboard-list"></i>Baholar
    </a>
    <?php else: ?>
    <div class="sb-section">Mening</div>
    <a class="nav-link <?= $tab==='profile'?'active':'' ?>" href="?tab=profile">
      <i class="fas fa-user-circle"></i>Profilim
    </a>
    <a class="nav-link <?= $tab==='mygrades'?'active':'' ?>" href="?tab=mygrades">
      <i class="fas fa-star"></i>Baholarim
    </a>
    <a class="nav-link <?= $tab==='mycerts'?'active':'' ?>" href="?tab=mycerts">
      <i class="fas fa-award"></i>Yutuqlarim
    </a>
    <a class="nav-link" href="student_location.php">
      <i class="fas fa-map-marker-alt"></i>Manzilim
    </a>
    <?php endif; ?>
  </nav>
  <div class="sb-user">
    <div class="user-mini">
      <div class="user-av"><i class="fas fa-<?= $role==='teacher'?'chalkboard-teacher':'user-graduate' ?>"></i></div>
      <div>
        <div class="user-nm"><?= e($user['full_name']) ?></div>
        <div class="user-rl"><?= e($user['sname']??'') ?> · <?= e($user['cname']??'') ?></div>
      </div>
    </div>
    <a href="?logout=1" class="nav-link mt-1" style="color:rgba(239,68,68,.7)">
      <i class="fas fa-sign-out-alt"></i>Chiqish
    </a>
  </div>
</aside>

<!-- MAIN -->
<div class="main-wrap">
  <div class="topbar">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="?tab=home" style="color:var(--c3);text-decoration:none">Bosh sahifa</a></li>
        <?php if($tab!=='home'): ?><li class="breadcrumb-item active"><?= ucfirst($tab) ?></li><?php endif; ?>
      </ol>
    </nav>
    <a href="?logout=1" class="btn btn-sm" style="background:#f1f5f9;color:#64748b;border:1px solid var(--border);border-radius:8px;font-size:.78rem">
      <i class="fas fa-sign-out-alt me-1"></i>Chiqish
    </a>
  </div>

  <div class="content">

    <?php if($msg): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" style="font-size:.83rem;border-radius:10px">
      <?= $msg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- ====================================================
         BOS SAHIFA
    ==================================================== -->
    <?php if($tab==='home'): ?>
    <div class="sec-hd">
      <div><h4 class="sec-title">Xush kelibsiz, <?= e($user['full_name']) ?>! 👋</h4>
      <div class="sec-sub"><?= date('d-M, Y') ?></div></div>
    </div>
    <div class="info-banner">
      <div style="font-size:2rem">🏫</div>
      <div class="d-flex gap-4 flex-wrap">
        <div><div class="ib-item">Viloyat</div><div class="ib-val"><?= e($user['rname']??'—') ?></div></div>
        <div><div class="ib-item">Tuman</div><div class="ib-val"><?= e($user['dname']??'—') ?></div></div>
        <div><div class="ib-item">Maktab</div><div class="ib-val"><?= e($user['sname']??'—') ?></div></div>
        <div><div class="ib-item">Sinf</div><div class="ib-val"><?= e($user['cname']??'—') ?></div></div>
      </div>
    </div>

    <?php if($role==='teacher'): ?>
    <div class="row g-3">
      <?php foreach([['fas fa-users','#dbeafe',count($students),'O\'quvchilar'],['fas fa-clipboard-check','#dcfce7',count($grades),'Baholar']] as [$ic,$bg,$val,$lbl]): ?>
      <div class="col-sm-6 col-md-4">
        
        <div class="stat-card">
          <div class="stat-icon" style="background:<?= $bg ?>"><i class="<?= $ic ?>" style="color:var(--c2)"></i></div>
          <div><div class="stat-val"><?= $val ?></div><div class="stat-lbl"><?= $lbl ?></div></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <?php $avg=count($grades)?array_sum(array_column($grades,'grade'))/count($grades):0; ?>
    <div class="row g-3">
      <div class="col-sm-4">
        <div class="stat-card">
          <div class="stat-icon" style="background:#fef3c7"><i class="fas fa-star" style="color:#f59e0b"></i></div>
          <div><div class="stat-val"><?= number_format($avg,1) ?></div><div class="stat-lbl">O'rtacha ball</div></div>
        </div>
      </div>
      <div class="col-sm-4">
        <div class="stat-card">
          <div class="stat-icon" style="background:#dbeafe"><i class="fas fa-award" style="color:var(--c2)"></i></div>
          <div><div class="stat-val"><?= count($certs) ?></div><div class="stat-lbl">Yutuqlar</div></div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- ====================================================
         O'QITUVCHI: O'QUVCHILAR
    ==================================================== -->
    <?php elseif($tab==='students'&&$role==='teacher'): ?>
    <div class="sec-hd">
      <div><h4 class="sec-title">O'quvchilar ro'yxati</h4>
      <div class="sec-sub"><?= e($user['sname']??'') ?> — <?= e($user['cname']??'') ?></div></div>
      <!-- <button class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:9px;padding:8px 16px;font-weight:600"
        data-bs-toggle="modal" data-bs-target="#addStudentModal">
        <i class="fas fa-user-plus me-1"></i>O'quvchi qo'shish
      </button> -->
    </div>

    <div class="tbl-card">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead>
            <tr><th>#</th><th>Rasm</th><th>Ism-Familiya</th><th>Tug'ilgan</th><th>Telefon</th><th>Amallar</th></tr>
          </thead>
          <tbody>
            <?php if(empty($students)): ?>
            <tr><td colspan="6" class="text-center py-5 text-muted">
              <i class="fas fa-users fa-2x d-block mb-2 opacity-25"></i>Hali o'quvchi qo'shilmagan
            </td></tr>
            <?php else: ?>
            <?php foreach($students as $i=>$st): ?>
            <tr>
              <td class="text-muted"><?= $i+1 ?></td>
              <td>
                <?php if($st['photo']): ?>
                <img src="uploads/profiles/<?= e($st['photo']) ?>" alt="rasm"
                     style="width:36px;height:36px;border-radius:8px;object-fit:cover;cursor:pointer"
                     onclick="openLb('<?= BASE_URL.'/uploads/profiles/'.e($st['photo']) ?>','<?= e($st['full_name']) ?>')">
                <?php else: ?>
                <div class="stu-av"><i class="fas fa-user"></i></div>
                <?php endif; ?>
              </td>
              <td><strong><?= e($st['full_name']) ?></strong></td>
              <td class="text-muted"><?= $st['birth_date']?date('d.m.Y',strtotime($st['birth_date'])):'—' ?></td>
              <td class="text-muted"><?= $st['phone']?e($st['phone']):'—' ?></td>
              <td>
                <div class="action-btns">
                  <!-- 1. Ma'lumotlarni tahrirlash (tug'ilgan kun + telefon) -->
                  <button class="ab" style="background:#f0fdf4;color:#16a34a;"
                    data-bs-toggle="modal" data-bs-target="#infoModal"
                    onclick="setInfoModal(<?= $st['id'] ?>,'<?= e($st['full_name']) ?>','<?= e($st['birth_date']??'') ?>','<?= e($st['phone']??'') ?>')">
                    <i class="fas fa-user-edit me-1"></i>Ma'lumot
                  </button>
                  <!-- 2. Sertifikat -->
                  <button class="ab ab-cert" data-bs-toggle="modal" data-bs-target="#certModal"
                    onclick="setCertSid(<?= $st['id'] ?>,'<?= e($st['full_name']) ?>','<?= e($st['birth_date']??'') ?>','<?= e($st['phone']??'') ?>')">
                    <i class="fas fa-award me-1"></i>Sert
                  </button>
                  <!-- 3. Manzilni ko'rish -->
                  <a href="teacher_student_location.php?id=<?= $st['id'] ?>"
                     class="ab" style="background:#ede9fe;color:#7c3aed;text-decoration:none;"
                     title="O'quvchi manzilini ko'rish">
                    <i class="fas fa-map-marker-alt me-1"></i>Manzil
                  </a>
                  <!-- 4. O'chirish -->
                  <form method="POST" onsubmit="return confirm('O\'chirilsinmi?')" style="display:inline">
                    <input type="hidden" name="action" value="del_student">
                    <input type="hidden" name="sid" value="<?= $st['id'] ?>">
                    <button type="submit" class="ab ab-del"><i class="fas fa-trash"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <!-- Sertifikatlar sub-row -->
            <?php $sc=getStudentCerts($st['id']); if($sc): ?>
            <tr style="background:#fafcff">
              <td colspan="6" style="padding:8px 14px 12px 14px">
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                  <span style="font-size:.72rem;font-weight:600;color:#64748b">
                    <i class="fas fa-award me-1"></i>Yutuqlar (<?= count($sc) ?>):
                  </span>
                  <?php foreach($sc as $ac):
                    $t=$achTypes[$ac['type']]??$achTypes['boshqa']; ?>
                  <div style="display:flex;align-items:center;gap:5px;background:<?= $t[2] ?>;border-radius:20px;padding:3px 10px;font-size:.72rem">
                    <img src="uploads/certs/<?= e($ac['image']) ?>"
                         style="width:22px;height:22px;border-radius:4px;object-fit:cover;cursor:pointer"
                         onclick="openLb('<?= BASE_URL.'/uploads/certs/'.e($ac['image']) ?>','<?= e($ac['title']) ?>')" alt="">
                    <span style="color:<?= $t[1] ?>;font-weight:600"><?= e($ac['title']) ?></span>
                    <form method="POST" onsubmit="return confirm('O\'chirilsinmi?')" style="display:inline">
                      <input type="hidden" name="action" value="del_cert">
                      <input type="hidden" name="cert_id" value="<?= $ac['id'] ?>">
                      <button type="submit" style="background:none;border:none;color:<?= $t[1] ?>;font-size:.68rem;cursor:pointer;opacity:.7">✕</button>
                    </form>
                  </div>
                  <?php endforeach; ?>
                </div>
              </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         O'QITUVCHI: BAHOLAR
    ==================================================== -->
    <?php elseif($tab==='grades'&&$role==='teacher'): ?>
    <div class="sec-hd">
      <div><h4 class="sec-title">Baholar</h4><div class="sec-sub">Jami <?= count($grades) ?> ta</div></div>
      <button class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:9px;padding:8px 16px;font-weight:600"
        data-bs-toggle="modal" data-bs-target="#gradeModal">
        <i class="fas fa-plus me-1"></i>Baho qo'shish
      </button>
    </div>
    <div class="tbl-card">
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th>O'quvchi</th><th>Fan</th><th>Baho</th><th>Izoh</th><th>Sana</th></tr></thead>
          <tbody>
            <?php if(empty($grades)): ?>
            <tr><td colspan="5" class="text-center py-5 text-muted"><i class="fas fa-clipboard fa-2x d-block mb-2 opacity-25"></i>Hali baho yo'q</td></tr>
            <?php else: ?>
            <?php foreach($grades as $g): ?>
            <tr>
              <td><strong><?= e($g['sname']) ?></strong></td>
              <td><?= e($g['subject']) ?></td>
              <td><span class="gr gr-<?= $g['grade'] ?>"><?= $g['grade'] ?></span></td>
              <td class="text-muted" style="font-size:.8rem"><?= $g['note']?e($g['note']):'—' ?></td>
              <td class="text-muted" style="font-size:.8rem"><?= date('d.m.Y',strtotime($g['grade_date'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ====================================================
         O'QUVCHI: PROFIL
    ==================================================== -->
    <?php elseif($tab==='profile'&&$role==='student'): ?>
    <h4 class="sec-title mb-3">Mening profilim</h4>
    
    <?php if(!empty($myInfo)): ?>
<div style="background:#fff; border-radius:16px; border:1px solid var(--border); padding:28px;">
    
    <!-- TEPADA: Rasm va Tugma -->
    <div style="display:flex; align-items:center; gap:20px; margin-bottom:20px;">
        <div class="profile-image-container">
            <?php if($myInfo['photo']): ?>
                <img src="uploads/profiles/<?= e($myInfo['photo']) ?>" style="width:100px; height:100px; border-radius:50%; object-fit:cover; border:3px solid #f0f0f0;">
            <?php else: ?>
                <div style="width:100px; height:100px; background:#f8f9fa; border-radius:50%; display:flex; align-items:center; justify-content:center; border:1px dashed #ccc;">
                    <i class="fas fa-user" style="font-size:40px; color:#ccc;"></i>
                </div>
            <?php endif; ?>
        </div>

        <!-- O'ng tomonda yuklash tugmasi va manzil -->
        <div style="display:flex;flex-direction:column;gap:10px;align-items:flex-start;">
          <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#photoModal">
            <i class="fas fa-camera me-1"></i> Rasmni o'zgartirish
          </button>
          <a href="student_location.php"
             style="display:inline-flex;align-items:center;gap:7px;background:#f0fdf4;border:1.5px solid #86efac;color:#166534;border-radius:9px;padding:6px 14px;font-size:.83rem;font-weight:600;text-decoration:none;transition:all .2s;"
             onmouseover="this.style.background='#dcfce7'" onmouseout="this.style.background='#f0fdf4'">
            <i class="fas fa-map-marker-alt"></i>
            <?php
            // Manzil bor-yo'qligini tekshirish
            $locCheck = $pdo->prepare("SELECT location_lat FROM students_data WHERE user_id=? AND location_lat IS NOT NULL");
            $locCheck->execute([$user['id']]);
            echo $locCheck->fetch() ? "Manzilim (saqlangan ✓)" : "Manzilimni belgilash";
            ?>
          </a>
        </div>
    </div>

    <!-- PASTDA: Ism va Ma'lumotlar -->
    <div>
        <h4 style="font-family: 'Outfit'; font-weight:800; margin-bottom:12px;"><?= e($myInfo['full_name']) ?></h4>
        
        <!-- Ma'lumotlar yonma-yon -->
        <div style="display:flex; flex-wrap:wrap; gap:20px; font-size:.9rem; color:#555;">
            <div style="display:flex; align-items:center;">
                <i class="fas fa-school text-primary me-2"></i> 
                <span><?= e($user['sname'] ?? '-') ?></span>
            </div>
            <div style="display:flex; align-items:center;">
                <i class="fas fa-layer-group text-success me-2"></i> 
                <span><?= e($user['cname'] ?? '-') ?>-sinf</span>
            </div>
            <?php if($myInfo['phone']): ?>
            <div style="display:flex; align-items:center;">
                <i class="fas fa-phone text-info me-2"></i> 
                <span><?= e($myInfo['phone']) ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="photoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:400px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title" id="photoTitle"><i class="fas fa-camera me-2"></i>Profil Rasmi</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <form action="profil_photo_update.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_photo">
        <input type="hidden" name="sid" id="photo-sid" value="<?= (int)$myInfo['id'] ?>">
        <div class="modal-body">
          
          <div class="upload-zone" id="photoZone" onclick="document.getElementById('photoFile').click()"
               ondrop="doDrop(event,'photoFile','photoPreview')"
               ondragover="event.preventDefault();this.classList.add('dov')"
               ondragleave="this.classList.remove('dov')">
            <input type="file" name="photo" id="photoFile" accept="image/jpeg,image/png,image/webp" onchange="showPrev(this,'photoPreview')">
            <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2 d-block"></i>
            <div style="font-size:.85rem;font-weight:600;color:#475569">Rasm tanlash yoki sudrab tashlash</div>
            <div style="font-size:.75rem;color:#94a3b8">JPG, PNG, WEBP • max 5 MB</div>
          </div>
          <div id="photoPreview" style="display:none;margin-top:10px;border-radius:10px;overflow:hidden;max-height:180px">
            <img id="photoPreviewImg" src="" style="width:100%;height:180px;object-fit:cover">
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button><button type="submit" name="upload_photo" class="btn btn-primary">Saqlash</button>
</div>
      </form>
      
    </div>
    
  </div>
</div>
    <?php endif; ?>

    <!-- ====================================================
         O'QUVCHI: BAHOLARIM
    ==================================================== -->
    <?php elseif($tab==='mygrades'&&$role==='student'): ?>
    <h4 class="sec-title mb-3">Mening baholarim</h4>
    <?php if(empty($grades)): ?>
    <div class="tbl-card p-5 text-center text-muted"><i class="fas fa-star fa-2x d-block mb-2 opacity-25"></i>Hali baho yo'q</div>
    <?php else: ?>
    <div class="tbl-card">
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Fan</th><th>Baho</th><th>Izoh</th><th>Sana</th></tr></thead>
          <tbody>
            <?php foreach($grades as $g): ?>
            <tr>
              <td><?= e($g['subject']) ?></td>
              <td><span class="gr gr-<?= $g['grade'] ?>"><?= $g['grade'] ?></span></td>
              <td class="text-muted" style="font-size:.8rem"><?= $g['note']?e($g['note']):'—' ?></td>
              <td class="text-muted" style="font-size:.8rem"><?= date('d.m.Y',strtotime($g['grade_date'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <!-- ====================================================
         O'QUVCHI: YUTUQLARIM
    ==================================================== -->
    <?php elseif($tab==='mycerts'&&$role==='student'): ?>
    <h4 class="sec-title mb-3">Mening yutuqlarim va sertifikatlarim</h4>
    <?php if(empty($certs)): ?>
    <div style="background:#fff;border-radius:14px;border:1px solid var(--border);padding:40px;text-align:center;color:#94a3b8">
      <i class="fas fa-award fa-3x d-block mb-3 opacity-25"></i>
      <h6>Hali sertifikat yuklanmagan</h6>
      <p style="font-size:.82rem">O'qituvchingiz sertifikat va diplomlaringizni yuklagandan so'ng shu yerda chiqadi.</p>
    </div>
    <?php else: ?>
    <div class="cert-gallery">
      <?php foreach($certs as $c):
        $t=$achTypes[$c['type']]??$achTypes['boshqa']; ?>
      <div class="cert-card">
        <div class="cert-img" onclick="openLb('<?= BASE_URL.'/uploads/certs/'.e($c['image']) ?>','<?= e($c['title']) ?>')">
          <img src="uploads/certs/<?= e($c['image']) ?>" alt="<?= e($c['title']) ?>" loading="lazy"
               onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22><rect fill=%22%23f1f5f9%22 width=%22100%22 height=%22100%22/><text x=%2250%25%22 y=%2250%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 font-size=%2230%22>📄</text></svg>'">
          <div class="cert-type-badge" style="background:<?= $t[2] ?>;color:<?= $t[1] ?>"><?= $t[0] ?> <?= $t[0]==='📄'?'Boshqa':ucfirst($c['type']) ?></div>
          <div class="cert-overlay"><i class="fas fa-search-plus" style="color:#fff;font-size:1.4rem"></i></div>
        </div>
        <div class="cert-body">
          <div class="cert-title"><?= e($c['title']) ?></div>
          <div class="cert-meta">
            <?php if($c['issued_date']): ?><i class="fas fa-calendar-alt me-1"></i><?= date('M Y',strtotime($c['issued_date'])) ?><?php endif; ?>
            <?php if($c['issued_by']): ?> · <?= e($c['issued_by']) ?><?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    

    <?php endif; // tab end ?>

  </div>
</div>

<!-- ============================================================
     MODALS
============================================================ -->

<!-- O'quvchi qo'shish -->
<!-- <div class="modal fade" id="addStudentModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title"><i class="fas fa-user-plus me-2"></i>O'quvchi qo'shish</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="action" value="add_student">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label">Ism-Familiya *</label><input type="text" name="full_name" class="form-control" required placeholder="Ism Familiya"></div>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Tug'ilgan sana</label><input type="date" name="birth_date" class="form-control"></div>
            <div class="col-6"><label class="form-label">Telefon</label><input type="tel" name="phone" class="form-control" placeholder="+998..."></div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:8px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div> -->

<!-- Profil rasmi -->
<!-- <div class="modal fade" id="photoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:400px">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title" id="photoTitle"><i class="fas fa-camera me-2"></i>Profil Rasmi</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_photo">
        <input type="hidden" name="sid" id="photo-sid">
        <div class="modal-body">
          <div class="upload-zone" id="photoZone" onclick="document.getElementById('photoFile').click()"
               ondrop="doDrop(event,'photoFile','photoPreview')"
               ondragover="event.preventDefault();this.classList.add('dov')"
               ondragleave="this.classList.remove('dov')">
            <input type="file" name="photo" id="photoFile" accept="image/jpeg,image/png,image/webp" onchange="showPrev(this,'photoPreview')">
            <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2 d-block"></i>
            <div style="font-size:.85rem;font-weight:600;color:#475569">Rasm tanlash yoki sudrab tashlash</div>
            <div style="font-size:.75rem;color:#94a3b8">JPG, PNG, WEBP • max 5 MB</div>
          </div>
          <div id="photoPreview" style="display:none;margin-top:10px;border-radius:10px;overflow:hidden;max-height:180px">
            <img id="photoPreviewImg" src="" style="width:100%;height:180px;object-fit:cover">
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:8px" id="photoSubmit">Yuklash</button></div>
      </form>
    </div>
  </div>
</div> -->

<!-- O'quvchi ma'lumotlarini tahrirlash (o'qituvchi uchun) -->
<div class="modal fade" id="infoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:400px">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title"><i class="fas fa-user-edit me-2"></i>O'quvchi ma'lumotlari</h6>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="update_student_info">
        <input type="hidden" name="sid" id="info-sid">
        <div class="modal-body">
          <div style="font-size:.82rem;font-weight:600;color:var(--c1);margin-bottom:14px" id="infoStudentName"></div>
          <div class="mb-3">
            <label class="form-label">Tug'ilgan sana</label>
            <input type="date" name="birth_date" id="infoBirthDate" class="form-control">
          </div>
          <div class="mb-2">
            <label class="form-label">Telefon raqam</label>
            <div class="input-group">
              <span class="input-group-text" style="background:#f8fafc;color:#94a3b8;border-color:var(--border);font-size:.8rem">
                <i class="fas fa-phone"></i>
              </span>
              <input type="tel" name="phone" id="infoPhone" class="form-control" placeholder="+998901234567">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button>
          <button type="submit" class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:8px">
            <i class="fas fa-save me-1"></i>Saqlash
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Sertifikat yuklash -->
<div class="modal fade" id="certModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title" id="certTitle"><i class="fas fa-award me-2"></i>Sertifikat / Diplom yuklash</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_cert">
        <input type="hidden" name="sid" id="cert-sid">
        <div class="modal-body">

          <!-- Tug'ilgan sana va telefon (sertifikatdan OLDIN) -->
          <div style="background:#f8fafc;border:1px solid var(--border);border-radius:11px;padding:14px 16px;margin-bottom:16px;">
            <div style="font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;">
              <i class="fas fa-user-edit me-1"></i>O'quvchi ma'lumotlari
            </div>
            <div class="row g-2">
              <div class="col-6">
                <label class="form-label">Tug'ilgan sana</label>
                <input type="date" name="cert_birth_date" id="certBirthDate" class="form-control">
              </div>
              <div class="col-6">
                <label class="form-label">Telefon raqam</label>
                <input type="tel" name="cert_phone" id="certPhone" class="form-control" placeholder="+998901234567">
              </div>
            </div>
            <div style="font-size:.72rem;color:#94a3b8;margin-top:6px;">
              <i class="fas fa-info-circle me-1"></i>Bu maydonlar to'ldirilsa, o'quvchi ma'lumotlari ham yangilanadi
            </div>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <div class="mb-3"><label class="form-label">Sarlavha *</label><input type="text" name="cert_title" class="form-control" required placeholder="Matematika olimpiadasi 1-o'rin"></div>
              <div class="mb-3">
                <label class="form-label">Turi</label>
                <select name="cert_type" class="form-select">
                  <option value="sertifikat">🎓 Sertifikat</option>
                  <option value="diplom">🏆 Diplom</option>
                  <option value="yorliq">🥇 Yorliq</option>
                  <option value="medal">🏅 Medal</option>
                  <option value="boshqa">📄 Boshqa</option>
                </select>
              </div>
              <div class="mb-3"><label class="form-label">Sana</label><input type="date" name="cert_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
              <div class="mb-3"><label class="form-label">Beruvchi tashkilot</label><input type="text" name="cert_issuer" class="form-control" placeholder="Toshkent shahar XTB"></div>
              <div><label class="form-label">Izoh</label><textarea name="cert_desc" class="form-control" rows="2" placeholder="Ixtiyoriy..."></textarea></div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Sertifikat rasmi *</label>
              <div class="upload-zone" onclick="document.getElementById('certFile').click()"
                   ondrop="doDrop(event,'certFile','certPreview')"
                   ondragover="event.preventDefault();this.classList.add('dov')"
                   ondragleave="this.classList.remove('dov')">
                <input type="file" name="cert_img" id="certFile" accept="image/jpeg,image/png,image/webp" required onchange="showPrev(this,'certPreview')">
                <i class="fas fa-file-image fa-2x text-muted mb-2 d-block"></i>
                <div style="font-size:.85rem;font-weight:600;color:#475569">Rasmni tanlang yoki tashlang</div>
                <div style="font-size:.75rem;color:#94a3b8">JPG, PNG, WEBP • max 5 MB</div>
              </div>
              <div id="certPreview" style="display:none;margin-top:10px;border-radius:10px;overflow:hidden;max-height:160px">
                <img id="certPreviewImg" src="" style="width:100%;height:160px;object-fit:cover">
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:8px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Baho qo'shish -->
<div class="modal fade" id="gradeModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h6 class="modal-title"><i class="fas fa-star me-2"></i>Baho qo'shish</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="action" value="add_grade">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label">O'quvchi *</label>
            <select name="student_id" class="form-select" required>
              <option value="">— Tanlang —</option>
              <?php foreach($students as $st): ?>
              <option value="<?= $st['id'] ?>"><?= e($st['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-7"><label class="form-label">Fan *</label>
              <select name="subject" class="form-select" required>
                <option value="">— Fan —</option>
                <?php foreach($subjects as $sub): ?>
                <option><?= $sub ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-5"><label class="form-label">Baho *</label>
              <select name="grade" class="form-select" required>
                <option value="">—</option>
                <?php for($i=5;$i>=1;$i--): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
              </select>
            </div>
          </div>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Sana</label><input type="date" name="grade_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-6"><label class="form-label">Izoh</label><input type="text" name="note" class="form-control" placeholder="Ixtiyoriy..."></div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Bekor</button><button type="submit" class="btn btn-sm" style="background:var(--c3);color:#fff;border:none;border-radius:8px">Saqlash</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Lightbox -->
<div class="lightbox" id="lb" onclick="closeLb(event)">
  <div class="lb-inner">
    <button class="lb-close" onclick="closeLb()"><i class="fas fa-times"></i></button>
    <img class="lb-img" id="lb-img" src="" alt="">
    <div class="lb-caption" id="lb-cap"></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSide(){
  document.getElementById('sidebar').classList.toggle('open');
  document.getElementById('overlay').classList.toggle('show');
}
function setSid(id,modalId,name){
  document.getElementById(modalId.replace('Modal','').toLowerCase()+'-sid').value=id;
  document.getElementById(modalId.replace('Modal','').toLowerCase()+'Title').innerHTML=
    `<i class="fas fa-${modalId==='photoModal'?'camera':'award'} me-2"></i>${name}`;
}

// O'quvchi ma'lumotlari modalini to'ldirish
function setInfoModal(id, name, birthDate, phone) {
  document.getElementById('info-sid').value      = id;
  document.getElementById('infoStudentName').textContent = '👤 ' + name;
  document.getElementById('infoBirthDate').value  = birthDate || '';
  document.getElementById('infoPhone').value      = phone     || '';
}

// Sertifikat modali ochilganda mavjud ma'lumotlarni ham ko'rsatish
function setCertSid(id, name, birthDate, phone) {
  document.getElementById('cert-sid').value      = id;
  document.getElementById('certTitle').innerHTML = `<i class="fas fa-award me-2"></i>${name}`;
  // Sertifikat modal ichidagi o'quvchi ma'lumotlari maydonlari
  const bd = document.getElementById('certBirthDate');
  const ph = document.getElementById('certPhone');
  if (bd) bd.value = birthDate || '';
  if (ph) ph.value = phone     || '';
}
function showPrev(inp,prevId){
  const f=inp.files[0]; if(!f) return;
  if(f.size>5*1024*1024){alert('❌ Fayl 5 MB dan katta!');inp.value='';return;}
  const r=new FileReader();
  r.onload=e=>{
    document.getElementById(prevId).style.display='block';
    document.getElementById(prevId+'Img').src=e.target.result;
  };
  r.readAsDataURL(f);
}
function doDrop(e,inputId,prevId){
  e.preventDefault();e.currentTarget.classList.remove('dov');
  const dt=new DataTransfer();
  dt.items.add(e.dataTransfer.files[0]);
  const inp=document.getElementById(inputId);
  inp.files=dt.files;showPrev(inp,prevId);
}
function openLb(src,cap){
  document.getElementById('lb-img').src=src;
  document.getElementById('lb-cap').textContent=cap||'';
  document.getElementById('lb').classList.add('show');
  document.body.style.overflow='hidden';
}
function closeLb(e){
  if(!e||e.target===document.getElementById('lb')||e.currentTarget.classList.contains('lb-close')){
    document.getElementById('lb').classList.remove('show');
    document.body.style.overflow='';
  }
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeLb({target:document.getElementById('lb')});});
</script>
</body>
</html>
