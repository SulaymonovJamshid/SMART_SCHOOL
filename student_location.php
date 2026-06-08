<?php
// ================================================================
// student_location.php — O'quvchi manzilini Google Map orqali saqlash
// ================================================================
// Joylashish: loyiha ildiz papkasiga (dashboard.php yoniga)
// O'quvchi dashboard.php dan quyidagicha chaqiradi:
//   <a href="student_location.php">Manzilim</a>
// ================================================================
require_once 'config.php';
requireLogin();

$user = currentUser();

// Faqat o'quvchilar kira oladi
if ($user['role'] !== 'student') {
    redirect('dashboard.php');
}

$pdo = db();
$msg = ''; $msgType = 'success';

// ── O'quvchi ma'lumotlarini olish ────────────────────────────
$stmt = $pdo->prepare("
    SELECT sd.id, sd.full_name, sd.location_lat, sd.location_lng,
           sd.location_address, sd.location_updated
    FROM students_data sd
    WHERE sd.user_id = ?
    LIMIT 1
");
$stmt->execute([$user['id']]);
$student = $stmt->fetch();

if (!$student) {
    redirect('dashboard.php');
}

// ── POST: Manzilni saqlash ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_location'])) {
    $lat     = filter_var($_POST['lat']     ?? '', FILTER_VALIDATE_FLOAT);
    $lng     = filter_var($_POST['lng']     ?? '', FILTER_VALIDATE_FLOAT);
    $address = clean($_POST['address']      ?? '');

    // Koordinata tekshiruvi
    if ($lat === false || $lng === false) {
        $msg = 'Koordinatalar noto\'g\'ri! Iltimos xaritada nuqta tanlang.';
        $msgType = 'danger';
    } elseif ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        $msg = 'Koordinatalar diapazoni noto\'g\'ri!';
        $msgType = 'danger';
    } else {
        $pdo->prepare("
            UPDATE students_data
            SET location_lat     = ?,
                location_lng     = ?,
                location_address = ?,
                location_updated = NOW()
            WHERE id = ? AND user_id = ?
        ")->execute([$lat, $lng, $address, $student['id'], $user['id']]);

        $msg = '✅ Manzilingiz muvaffaqiyatli saqlandi!';

        // Ma'lumotni qayta yuklash
        $stmt->execute([$user['id']]);
        $student = $stmt->fetch();
    }
}

// ── DELETE: Manzilni o'chirish ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_location'])) {
    $pdo->prepare("
        UPDATE students_data
        SET location_lat = NULL, location_lng = NULL,
            location_address = NULL, location_updated = NULL
        WHERE id = ? AND user_id = ?
    ")->execute([$student['id'], $user['id']]);

    $msg = '🗑️ Manzil o\'chirildi.';
    $student['location_lat']     = null;
    $student['location_lng']     = null;
    $student['location_address'] = null;
    $student['location_updated'] = null;
}

$hasLocation = !empty($student['location_lat']) && !empty($student['location_lng']);
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mening manzilim — <?= defined('SITE_NAME') ? SITE_NAME : 'Aqlli Maktab' ?></title>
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

.page { max-width: 900px; margin: 28px auto; padding: 0 16px 60px; }
.page-title { font-size: 1.25rem; font-weight: 700; margin-bottom: 6px; }
.page-sub   { font-size: .85rem; color: #64748b; margin-bottom: 24px; }

/* ── KARTA ── */
.loc-card {
  background: var(--card); border-radius: 18px;
  border: 1px solid var(--border); overflow: hidden;
  box-shadow: 0 4px 20px rgba(30,58,95,.07);
}

/* ── XARITA ── */
#map {
  width: 100%; height: 420px;
  background: #e2e8f0;
}
.map-loading {
  width: 100%; height: 420px;
  display: flex; flex-direction: column;
  align-items: center; justify-content: center;
  background: #f1f5f9; color: #64748b; gap: 10px;
}
.map-spinner {
  width: 32px; height: 32px;
  border: 3px solid #dde4ee;
  border-top-color: var(--c3);
  border-radius: 50%;
  animation: spin .7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

/* ── PANEL ── */
.loc-panel { padding: 22px 24px; }

.loc-info {
  display: flex; align-items: flex-start; gap: 14px;
  background: #f8fafc; border: 1px solid var(--border);
  border-radius: 12px; padding: 14px 16px; margin-bottom: 18px;
}
.loc-icon {
  width: 44px; height: 44px; border-radius: 11px;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 1.1rem; flex-shrink: 0;
}
.loc-text .lbl { font-size: .75rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
.loc-text .val { font-size: .92rem; font-weight: 500; }
.loc-text .coord { font-size: .75rem; color: #94a3b8; margin-top: 2px; font-family: monospace; }
.loc-text .upd  { font-size: .75rem; color: #94a3b8; margin-top: 2px; }

.loc-empty {
  display: flex; align-items: center; gap: 10px;
  background: #fffbeb; border: 1.5px dashed #fbbf24;
  border-radius: 12px; padding: 14px 16px; margin-bottom: 18px;
  font-size: .85rem; color: #92400e;
}

/* ── TUGMALAR ── */
.btn-locate {
  display: flex; align-items: center; gap: 8px;
  background: linear-gradient(135deg, var(--c2), var(--c3));
  border: none; border-radius: 10px; color: #fff;
  font-weight: 600; font-size: .9rem; padding: 10px 20px;
  cursor: pointer; transition: all .2s;
}
.btn-locate:hover { opacity: .9; transform: translateY(-1px); }
.btn-locate:disabled { opacity: .6; cursor: not-allowed; }

.btn-save {
  display: flex; align-items: center; gap: 8px;
  background: #16a34a; border: none; border-radius: 10px;
  color: #fff; font-weight: 600; font-size: .9rem;
  padding: 10px 20px; cursor: pointer; transition: all .2s;
}
.btn-save:hover { background: #15803d; }
.btn-save:disabled { opacity: .6; cursor: not-allowed; }

.btn-del {
  background: #fee2e2; border: none; border-radius: 10px;
  color: #dc2626; font-weight: 600; font-size: .85rem;
  padding: 10px 16px; cursor: pointer; transition: all .2s;
}
.btn-del:hover { background: #fecaca; }

/* Koordinata displei */
.coord-display {
  background: #f8fafc; border: 1px solid var(--border);
  border-radius: 9px; padding: 8px 12px;
  font-size: .8rem; color: #64748b; font-family: monospace;
  margin-bottom: 14px; min-height: 34px;
}

/* Instruksiya */
.instr-steps { list-style: none; padding: 0; }
.instr-steps li {
  display: flex; align-items: flex-start; gap: 10px;
  padding: 8px 0; border-bottom: 1px solid var(--border);
  font-size: .85rem;
}
.instr-steps li:last-child { border-bottom: none; }
.step-num {
  width: 24px; height: 24px; border-radius: 50%;
  background: var(--c3); color: #fff;
  display: flex; align-items: center; justify-content: center;
  font-size: .72rem; font-weight: 700; flex-shrink: 0; margin-top: 1px;
}

/* Alert */
.pm-alert { border-radius: 12px; padding: 11px 16px; font-size: .87rem; margin-bottom: 16px; }

/* GPS xato */
.gps-err {
  background: #fff7ed; border: 1px solid #fed7aa;
  border-radius: 10px; padding: 10px 14px;
  font-size: .83rem; color: #92400e;
  display: none; margin-top: 10px;
}
</style>
</head>
<body>

<!-- Topbar -->
<div class="topbar">
  <a href="dashboard.php"><i class="fas fa-arrow-left"></i> Orqaga</a>
  <span class="brand" style="margin-left:8px">
    <i class="fas fa-graduation-cap me-1"></i>
    <?= defined('SITE_NAME') ? SITE_NAME : 'Aqlli Maktab' ?>
  </span>
</div>

<div class="page">
  <div class="page-title"><i class="fas fa-map-marker-alt me-2 text-primary"></i>Mening manzilim</div>
  <div class="page-sub">Manzilingizni xaritada belgilang — o'qituvchi ko'ra oladi</div>

  <?php if ($msg): ?>
  <div class="alert pm-alert alert-<?= $msgType ?>">
    <?= $msg ?>
  </div>
  <?php endif; ?>

  <div class="loc-card">

    <!-- Xarita -->
    <div id="mapLoading" class="map-loading">
      <div class="map-spinner"></div>
      <span>Xarita yuklanmoqda...</span>
    </div>
    <div id="map" style="display:none"></div>

    <!-- Panel -->
    <div class="loc-panel">

      <!-- Joriy manzil ko'rsatish -->
      <?php if ($hasLocation): ?>
      <div class="loc-info">
        <div class="loc-icon"><i class="fas fa-map-marker-alt"></i></div>
        <div class="loc-text">
          <div class="lbl">Saqlangan manzil</div>
          <div class="val"><?= $student['location_address'] ? htmlspecialchars($student['location_address']) : 'Manzil matni yo\'q' ?></div>
          <div class="coord">📍 <?= number_format((float)$student['location_lat'], 6) ?>, <?= number_format((float)$student['location_lng'], 6) ?></div>
          <?php if ($student['location_updated']): ?>
          <div class="upd"><i class="fas fa-clock me-1"></i>Yangilangan: <?= date('d.m.Y H:i', strtotime($student['location_updated'])) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <div class="loc-empty">
        <i class="fas fa-exclamation-circle" style="font-size:1.1rem;flex-shrink:0"></i>
        <span>Hali manzil saqlanmagan. Quyida xaritadan manzilingizni belgilang.</span>
      </div>
      <?php endif; ?>

      <!-- Instruksiya -->
      <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:14px 16px;margin-bottom:18px">
        <div style="font-size:.8rem;font-weight:700;color:#1e40af;margin-bottom:8px">
          <i class="fas fa-info-circle me-1"></i>Qanday foydalanish:
        </div>
        <ul class="instr-steps">
          <li><div class="step-num">1</div><span><strong>"GPS orqali topish"</strong> tugmasini bosing — joylashuvingiz aniqlanadi</span></li>
          <li><div class="step-num">2</div><span>Yoki <strong>xaritada istalgan nuqtani bosing</strong> — marker o'sha yerga qo'yiladi</span></li>
          <li><div class="step-num">3</div><span><strong>"Manzilni saqlash"</strong> tugmasini bosing</span></li>
        </ul>
      </div>

      <!-- Tanlangan koordinatalar -->
      <div style="font-size:.8rem;font-weight:600;color:#64748b;margin-bottom:5px">Tanlangan koordinatalar:</div>
      <div class="coord-display" id="coordDisplay">
        <?php if ($hasLocation): ?>
          📍 <?= $student['location_lat'] ?>, <?= $student['location_lng'] ?>
        <?php else: ?>
          Hali tanlanmagan — xaritada nuqta bosing
        <?php endif; ?>
      </div>

      <!-- GPS xato -->
      <div class="gps-err" id="gpsErr">
        <i class="fas fa-triangle-exclamation me-1"></i>
        <span id="gpsErrText">GPS aniqlab bo'lmadi.</span>
      </div>

      <!-- Forma (yashirin — JS to'ldiradi) -->
      <form method="POST" id="locationForm">
        <input type="hidden" name="save_location" value="1">
        <input type="hidden" name="lat"     id="inputLat" value="<?= htmlspecialchars($student['location_lat'] ?? '') ?>">
        <input type="hidden" name="lng"     id="inputLng" value="<?= htmlspecialchars($student['location_lng'] ?? '') ?>">
        <input type="hidden" name="address" id="inputAddr" value="<?= htmlspecialchars($student['location_address'] ?? '') ?>">
      </form>

      <!-- Tugmalar -->
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button class="btn-locate" onclick="getGPS()" id="gpsBtn">
          <i class="fas fa-crosshairs"></i> GPS orqali topish
        </button>
        <button class="btn-save" onclick="saveLocation()" id="saveBtn"
                <?= $hasLocation ? '' : 'disabled' ?>>
          <i class="fas fa-save"></i> Manzilni saqlash
        </button>
        <?php if ($hasLocation): ?>
        <form method="POST" onsubmit="return confirm('Manzilni o\'chirishni tasdiqlaysizmi?')" style="display:inline">
          <input type="hidden" name="delete_location" value="1">
          <button type="submit" class="btn-del">
            <i class="fas fa-trash me-1"></i>O'chirish
          </button>
        </form>
        <?php endif; ?>
      </div>

    </div><!-- /panel -->
  </div><!-- /card -->
</div>

<!-- Google Maps API -->
<!-- ⚠️ MUHIM: SIZNING_API_KALITINGIZ o'rniga haqiqiy API key qo'ying! -->
<script>
// Mavjud koordinatalar (PHP dan)
const EXISTING_LAT = <?= $student['location_lat'] ? (float)$student['location_lat'] : 'null' ?>;
const EXISTING_LNG = <?= $student['location_lng'] ? (float)$student['location_lng'] : 'null' ?>;

// Toshkent markazi (default)
const DEFAULT_LAT = 41.2995;
const DEFAULT_LNG = 69.2401;

let map, marker, geocoder;
let selectedLat = EXISTING_LAT;
let selectedLng = EXISTING_LNG;

// ── Xaritani ishga tushirish ─────────────────────────────────
function initMap() {
  document.getElementById('mapLoading').style.display = 'none';
  document.getElementById('map').style.display = 'block';

  const center = {
    lat: EXISTING_LAT ?? DEFAULT_LAT,
    lng: EXISTING_LNG ?? DEFAULT_LNG,
  };

  map = new google.maps.Map(document.getElementById('map'), {
    center: center,
    zoom: EXISTING_LAT ? 15 : 11,
    // gestureHandling: "greedy" 
    styles: [
      { featureType: 'poi.business', stylers: [{ visibility: 'off' }] }
    ],
  });

  geocoder = new google.maps.Geocoder();

  // Mavjud manzil bo'lsa marker qo'yish
  if (EXISTING_LAT && EXISTING_LNG) {
    placeMarker({ lat: EXISTING_LAT, lng: EXISTING_LNG }, false);
  }

  // Xaritaga bosish — marker qo'yish
  map.addListener('click', (e) => {
    placeMarker(e.latLng, true);
  });
}

// ── Marker qo'yish va manzil olish ──────────────────────────
function placeMarker(position, doReverseGeocode) {
  const lat = typeof position.lat === 'function' ? position.lat() : position.lat;
  const lng = typeof position.lng === 'function' ? position.lng() : position.lng;

  // Eski markerni o'chirish
  if (marker) marker.setMap(null);

  marker = new google.maps.Marker({
    position: { lat, lng },
    map: map,
    draggable: true,  // Marker siljitish mumkin
    animation: google.maps.Animation.DROP,
    title: 'Mening manzilim',
    icon: {
      url: 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
    },
  });

  // Marker sudrab olib borilganda yangilash
  marker.addListener('dragend', (e) => {
    const newLat = e.latLng.lat();
    const newLng = e.latLng.lng();
    updateCoords(newLat, newLng);
    reverseGeocode(newLat, newLng);
  });

  updateCoords(lat, lng);

  if (doReverseGeocode) {
    reverseGeocode(lat, lng);
  }

  // Saqlash tugmasini faollashtirish
  document.getElementById('saveBtn').disabled = false;
}

// ── Koordinatalarni yangilash ────────────────────────────────
function updateCoords(lat, lng) {
  selectedLat = lat;
  selectedLng = lng;
  document.getElementById('inputLat').value = lat;
  document.getElementById('inputLng').value = lng;
  document.getElementById('coordDisplay').textContent = `📍 ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
}

// ── Manzil matnini olish (reverse geocoding) ─────────────────
function reverseGeocode(lat, lng) {
  geocoder.geocode({ location: { lat, lng } }, (results, status) => {
    if (status === 'OK' && results[0]) {
      const addr = results[0].formatted_address;
      document.getElementById('inputAddr').value = addr;
    } else {
      document.getElementById('inputAddr').value = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    }
  });
}

// ── GPS orqali joylashuvni topish ────────────────────────────
function getGPS() {
  const btn = document.getElementById('gpsBtn');
  const errDiv = document.getElementById('gpsErr');
  errDiv.style.display = 'none';

  if (!navigator.geolocation) {
    showGPSError('Brauzeringiz GPS ni qo\'llamaydi!');
    return;
  }

  btn.disabled = true;
  btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Aniqlanmoqda...';

  navigator.geolocation.getCurrentPosition(
    (pos) => {
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-crosshairs"></i> GPS orqali topish';

      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;

      map.setCenter({ lat, lng });
      map.setZoom(16);
      placeMarker({ lat, lng }, true);
    },
    (err) => {
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-crosshairs"></i> GPS orqali topish';

      const msgs = {
        1: 'GPS ruxsati rad etildi! Brauzer sozlamalarida joylashuvga ruxsat bering.',
        2: 'GPS signal topilmadi. Boshqa tarmoqda urinib ko\'ring.',
        3: 'GPS aniqlash vaqti tugadi. Qayta urining.',
      };
      showGPSError(msgs[err.code] || 'GPS xatosi: ' + err.message);
    },
    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
  );
}

function showGPSError(text) {
  const el = document.getElementById('gpsErr');
  document.getElementById('gpsErrText').textContent = text;
  el.style.display = 'flex';
  el.style.alignItems = 'center';
  el.style.gap = '8px';
}

// ── Saqlash ──────────────────────────────────────────────────
function saveLocation() {
  if (!selectedLat || !selectedLng) {
    alert('Iltimos avval xaritada nuqta tanlang!');
    return;
  }
  document.getElementById('locationForm').submit();
}
</script>

<!-- ⚠️ MUHIM: SIZNING_API_KALITINGIZ o'rniga o'zingizni kalitingizni yozing! -->
<script
  src="https://maps.googleapis.com/maps/api/js?key=AIzaSyCW1ehIC4S4KJcTRh0ypqOPHvEJcuL6pXA&callback=initMap&libraries=geocoding"
  async defer
  onerror="document.getElementById('mapLoading').innerHTML='<div style=\'color:#dc2626;padding:20px;text-align:center\'><i class=\'fas fa-exclamation-triangle\'></i><br>Google Maps yuklanmadi!<br><small>API kalitini tekshiring</small></div>'"
></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
