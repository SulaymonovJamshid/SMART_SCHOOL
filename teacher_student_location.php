<?php
// ================================================================
// teacher_student_location.php — O'qituvchi o'quvchi manzilini ko'radi
// ================================================================
// URL: teacher_student_location.php?id=STUDENT_ID
// Faqat tegishli o'qituvchi kira oladi
// ================================================================
require_once 'config.php';
requireLogin();

$user = currentUser();

// Faqat o'qituvchilar kira oladi
if ($user['role'] !== 'teacher') {
    redirect('dashboard.php');
}

$studentId = (int)($_GET['id'] ?? 0);
if (!$studentId) {
    redirect('dashboard.php');
}

$pdo = db();

// O'quvchini yuklash + ruxsat tekshiruvi
// (Faqat o'z maktabi va sinfidagi o'quvchini ko'ra oladi)
$stmt = $pdo->prepare("
    SELECT sd.id, sd.full_name, sd.photo,
           sd.location_lat, sd.location_lng,
           sd.location_address, sd.location_updated,
           c.name  AS class_name,
           s.name  AS school_name
    FROM students_data sd
    LEFT JOIN classes c ON c.id = sd.class_id
    LEFT JOIN schools s ON s.id = sd.school_id
    WHERE sd.id = ?
      AND sd.school_id = ?
      AND sd.class_id  = ?
    LIMIT 1
");
$stmt->execute([$studentId, $user['school_id'], $user['class_id']]);
$student = $stmt->fetch();

if (!$student) {
    // O'quvchi topilmadi yoki ruxsat yo'q
    redirect('dashboard.php?tab=students&err=notfound');
}

$hasLocation = !empty($student['location_lat']) && !empty($student['location_lng']);

// Profil rasmi URL
function studentPhotoUrl(?string $photo): string {
    if (empty($photo)) return '';
    if (str_starts_with($photo, 'http')) return $photo;
    return 'uploads/profiles/' . htmlspecialchars($photo);
}
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($student['full_name']) ?> — Manzil</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
  --c1: #1e3a5f; --c2: #2d6a9f; --c3: #3a8fd4;
  --bg: #f0f5fa; --card: #fff; --border: #dde4ee;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Inter', sans-serif; background: var(--bg); color: #1a2840; }

/* ── TOPBAR ── */
.topbar {
  background: var(--c1); padding: 13px 24px;
  display: flex; align-items: center; gap: 12px;
  position: sticky; top: 0; z-index: 100;
}
.topbar a { color: rgba(255,255,255,.65); text-decoration: none; font-size: .85rem;
  display: flex; align-items: center; gap: 6px; }
.topbar a:hover { color: #fff; }
.topbar .brand { color: #fff; font-weight: 700; font-size: .95rem; }

.page { max-width: 960px; margin: 28px auto; padding: 0 16px 60px; }

/* ── O'QUVCHI KARTA ── */
.student-card {
  background: var(--card); border-radius: 18px;
  border: 1px solid var(--border); padding: 20px 22px;
  display: flex; align-items: center; gap: 18px;
  margin-bottom: 20px;
  box-shadow: 0 4px 20px rgba(30,58,95,.07);
  flex-wrap: wrap;
}
.stu-av {
  width: 60px; height: 60px; border-radius: 50%;
  object-fit: cover; border: 3px solid var(--c3);
  flex-shrink: 0;
}
.stu-av-ph {
  width: 60px; height: 60px; border-radius: 50%;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 1.4rem; flex-shrink: 0;
}
.stu-name { font-size: 1.1rem; font-weight: 700; }
.stu-meta { font-size: .82rem; color: #64748b; display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
.stu-meta span { display: flex; align-items: center; gap: 4px; }

/* ── XARITA KARTA ── */
.map-card {
  background: var(--card); border-radius: 18px;
  border: 1px solid var(--border);
  overflow: hidden;
  box-shadow: 0 4px 20px rgba(30,58,95,.07);
}

/* ── XARITA ── */
#map {
  width: 100%; height: 480px;
  background: #e2e8f0;
}
.map-loading, .map-empty {
  width: 100%; height: 480px;
  display: flex; flex-direction: column;
  align-items: center; justify-content: center;
  gap: 12px; font-size: .95rem;
}
.map-loading { background: #f1f5f9; color: #64748b; }
.map-empty   { background: #fffbeb; color: #92400e; }

.map-spinner {
  width: 36px; height: 36px;
  border: 3px solid #dde4ee; border-top-color: var(--c3);
  border-radius: 50%; animation: spin .7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

/* ── MANZIL PANEL ── */
.loc-panel {
  padding: 20px 22px; border-top: 1px solid var(--border);
  display: flex; align-items: flex-start; gap: 16px; flex-wrap: wrap;
}
.loc-icon {
  width: 46px; height: 46px; border-radius: 12px;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 1.1rem; flex-shrink: 0;
}
.loc-details { flex: 1; min-width: 200px; }
.loc-label   { font-size: .72rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
.loc-address { font-size: .95rem; font-weight: 600; margin-bottom: 4px; }
.loc-coord   { font-size: .75rem; color: #94a3b8; font-family: monospace; }
.loc-upd     { font-size: .75rem; color: #94a3b8; margin-top: 2px; }

/* ── AMALLAR ── */
.action-btns { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 4px; }

.btn-directions {
  display: flex; align-items: center; gap: 7px;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  border: none; border-radius: 9px; color: #fff;
  font-weight: 600; font-size: .85rem; padding: 9px 18px;
  cursor: pointer; text-decoration: none; transition: all .2s;
}
.btn-directions:hover { opacity: .9; color: #fff; }

.btn-satellite {
  display: flex; align-items: center; gap: 7px;
  background: #f1f5f9; border: 1px solid var(--border);
  border-radius: 9px; color: #475569;
  font-weight: 600; font-size: .85rem; padding: 9px 16px;
  cursor: pointer; transition: all .2s;
}
.btn-satellite:hover { background: #e2e8f0; }

/* Bo'sh holat */
.no-location {
  padding: 20px 22px;
  display: flex; align-items: center; gap: 12px;
  background: #fffbeb; border-top: 1px solid #fde68a;
}
.no-loc-icon { width: 42px; height: 42px; border-radius: 10px; background: #fef3c7;
  display: flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
</style>
</head>
<body>

<!-- Topbar -->
<div class="topbar">
  <a href="dashboard.php?tab=students"><i class="fas fa-arrow-left"></i> O'quvchilar</a>
  <span class="brand" style="margin-left:8px">
    <i class="fas fa-graduation-cap me-1"></i>
    <?= defined('SITE_NAME') ? SITE_NAME : 'Aqlli Maktab' ?>
  </span>
</div>

<div class="page">

  <!-- O'quvchi ma'lumotlari -->
  <div class="student-card">
    <?php if ($student['photo']): ?>
    <img src="<?= studentPhotoUrl($student['photo']) ?>" class="stu-av"
         alt="<?= htmlspecialchars($student['full_name']) ?>"
         onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
    <div class="stu-av-ph" style="display:none"><i class="fas fa-user"></i></div>
    <?php else: ?>
    <div class="stu-av-ph"><i class="fas fa-user"></i></div>
    <?php endif; ?>

    <div>
      <div class="stu-name"><?= htmlspecialchars($student['full_name']) ?></div>
      <div class="stu-meta">
        <span><i class="fas fa-school"></i><?= htmlspecialchars($student['school_name'] ?? '—') ?></span>
        <span><i class="fas fa-layer-group"></i><?= htmlspecialchars($student['class_name'] ?? '—') ?></span>
      </div>
    </div>

    <!-- Status badge -->
    <div style="margin-left:auto">
      <?php if ($hasLocation): ?>
      <span style="background:#dcfce7;color:#166534;border-radius:20px;padding:5px 14px;font-size:.78rem;font-weight:600">
        <i class="fas fa-map-marker-alt me-1"></i>Manzil mavjud
      </span>
      <?php else: ?>
      <span style="background:#fef3c7;color:#92400e;border-radius:20px;padding:5px 14px;font-size:.78rem;font-weight:600">
        <i class="fas fa-exclamation me-1"></i>Manzil yo'q
      </span>
      <?php endif; ?>
    </div>
  </div>

  <!-- Xarita karta -->
  <div class="map-card">

    <?php if ($hasLocation): ?>
    <!-- Xarita -->
    <div id="mapLoading" class="map-loading">
      <div class="map-spinner"></div>
      <span>Xarita yuklanmoqda...</span>
    </div>
    <div id="map" style="display:none"></div>

    <!-- Manzil paneli -->
    <div class="loc-panel">
      <div class="loc-icon"><i class="fas fa-map-marker-alt"></i></div>
      <div class="loc-details">
        <div class="loc-label">O'quvchi manzili</div>
        <div class="loc-address">
          <?= $student['location_address'] ? htmlspecialchars($student['location_address']) : 'Manzil matni kiritilmagan' ?>
        </div>
        <div class="loc-coord">
          <i class="fas fa-crosshairs me-1"></i>
          <?= number_format((float)$student['location_lat'], 6) ?>,
          <?= number_format((float)$student['location_lng'], 6) ?>
        </div>
        <?php if ($student['location_updated']): ?>
        <div class="loc-upd">
          <i class="fas fa-clock me-1"></i>
          O'quvchi yangilagan: <?= date('d.m.Y H:i', strtotime($student['location_updated'])) ?>
        </div>
        <?php endif; ?>

        <div class="action-btns">
          <!-- Google Maps da ochish (yo'nalish bilan) -->
          <a class="btn-directions"
             href="https://www.google.com/maps/dir/?api=1&destination=<?= $student['location_lat'] ?>,<?= $student['location_lng'] ?>"
             target="_blank">
            <i class="fas fa-directions"></i>
            Yo'nalish olish
          </a>
          <!-- Google Maps da to'g'ridan ko'rish -->
          <a class="btn-directions"
             href="https://www.google.com/maps?q=<?= $student['location_lat'] ?>,<?= $student['location_lng'] ?>"
             target="_blank" style="background:linear-gradient(135deg,#16a34a,#22c55e)">
            <i class="fas fa-external-link-alt"></i>
            Google Maps da ochish
          </a>
          <!-- Satellite/Normal almashtirish -->
          <button class="btn-satellite" onclick="toggleMapType()">
            <i class="fas fa-satellite" id="mapTypeIcon"></i>
            <span id="mapTypeText">Satellite</span>
          </button>
        </div>
      </div>
    </div>

    <?php else: ?>
    <!-- Manzil yo'q holati -->
    <div class="map-empty">
      <div style="font-size:3rem;opacity:.3">📍</div>
      <div style="font-weight:600;font-size:1rem">Manzil hali saqlanmagan</div>
      <div style="font-size:.85rem;color:#b45309;max-width:320px;text-align:center">
        O'quvchi hali o'z manzilini kiritgani yo'q.
        Manzil kiritilgach bu yerda xarita chiqadi.
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /map-card -->

</div><!-- /page -->

<?php if ($hasLocation): ?>
<script>
const STUDENT_LAT = <?= (float)$student['location_lat'] ?>;
const STUDENT_LNG = <?= (float)$student['location_lng'] ?>;
const STUDENT_NAME = <?= json_encode($student['full_name']) ?>;

let map, mapType = 'roadmap';

function initMap() {
  document.getElementById('mapLoading').style.display = 'none';
  document.getElementById('map').style.display = 'block';

  map = new google.maps.Map(document.getElementById('map'), {
    center: { lat: STUDENT_LAT, lng: STUDENT_LNG },
    zoom: 16,
    mapTypeId: 'roadmap',
    mapTypeControl: false,
    streetViewControl: true,
    fullscreenControl: true,
  });

  // O'quvchi markeri
  const marker = new google.maps.Marker({
    position: { lat: STUDENT_LAT, lng: STUDENT_LNG },
    map: map,
    title: STUDENT_NAME,
    animation: google.maps.Animation.DROP,
    icon: {
      url: 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
      scaledSize: new google.maps.Size(40, 40),
    },
  });

  // Info oynasi
  const infoWindow = new google.maps.InfoWindow({
    content: `
      <div style="font-family:'Inter',sans-serif;padding:6px 4px;min-width:180px">
        <div style="font-weight:700;font-size:.95rem;margin-bottom:4px">${STUDENT_NAME}</div>
        <div style="font-size:.78rem;color:#64748b"><?= addslashes($student['location_address'] ?? '') ?></div>
        <div style="font-size:.72rem;color:#94a3b8;margin-top:4px;font-family:monospace">
          ${STUDENT_LAT.toFixed(6)}, ${STUDENT_LNG.toFixed(6)}
        </div>
      </div>
    `,
  });

  marker.addListener('click', () => infoWindow.open(map, marker));
  infoWindow.open(map, marker); // Boshida ochiq
}

// Satellite / Normal almashtirish
function toggleMapType() {
  if (mapType === 'roadmap') {
    mapType = 'satellite';
    map.setMapTypeId('satellite');
    document.getElementById('mapTypeIcon').className = 'fas fa-map me-1';
    document.getElementById('mapTypeText').textContent = 'Oddiy';
  } else {
    mapType = 'roadmap';
    map.setMapTypeId('roadmap');
    document.getElementById('mapTypeIcon').className = 'fas fa-satellite me-1';
    document.getElementById('mapTypeText').textContent = 'Satellite';
  }
}
</script>

<!-- ⚠️ API kalitingizni qo'ying -->
<script
  src="https://maps.googleapis.com/maps/api/js?key=AIzaSyCW1ehIC4S4KJcTRh0ypqOPHvEJcuL6pXA&callback=initMap"
  async defer
  onerror="document.getElementById('mapLoading').innerHTML='<div style=\'color:#dc2626;padding:20px;text-align:center\'><i class=\'fas fa-exclamation-triangle\'></i><br>Google Maps yuklanmadi!<br><small>API kalitini tekshiring</small></div>'"
></script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
