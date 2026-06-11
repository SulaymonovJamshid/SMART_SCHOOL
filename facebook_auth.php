<?php
// ============================================================
// facebook_auth.php — Facebook OAuth 2.0 Callback
// ============================================================
// URL: BASE_URL/facebook_auth.php
// Bu manzilni Facebook Developer Console ga qo'shing!
// ============================================================
require_once 'config.php';

// ── Sozlamalar ───────────────────────────────────────────────
// index.php dagi bilan bir xil bo'lishi kerak!
define('FB_APP_ID',       'SIZNING_FB_APP_ID');        // ← O'zgartiring
define('FB_APP_SECRET',   'SIZNING_FB_APP_SECRET');    // ← O'zgartiring
define('FB_REDIRECT_URI', BASE_URL1 . '/facebook_auth.php');
define('FB_API_VERSION',  'v19.0');

// ── Xato bilan orqaga qaytish ───────────────────────────────
function failBack(string $msg): never {
    unset($_SESSION['fb_state']);
    redirect('index.php?fb_err=' . urlencode($msg));
}

// ── Foydalanuvchi bekor qildi ────────────────────────────────
if (!empty($_GET['error'])) {
    unset($_SESSION['fb_state']);
    redirect('index.php'); // xatosiz orqaga
}

// ── Authorization code tekshiruvi ───────────────────────────
if (empty($_GET['code'])) {
    failBack("Avtorizatsiya kodi topilmadi!");
}

// ── STATE tekshiruvi (CSRF himoya) ──────────────────────────
$receivedState = $_GET['state'] ?? '';
$sessionState  = $_SESSION['fb_state'] ?? '';

if (empty($receivedState) || empty($sessionState) || !hash_equals($sessionState, $receivedState)) {
    error_log("Facebook OAuth state mismatch. Received: '$receivedState', Session: '$sessionState'");
    failBack("Xavfsizlik tekshiruvi muvaffaqiyatsiz! Iltimos qayta urinib ko'ring.");
}
unset($_SESSION['fb_state']); // Bir martalik — o'chiramiz

// ── 1. Authorization code → Access Token ────────────────────
$tokenRes = fbGet('https://graph.facebook.com/' . FB_API_VERSION . '/oauth/access_token', [
    'client_id'     => FB_APP_ID,
    'client_secret' => FB_APP_SECRET,
    'redirect_uri'  => FB_REDIRECT_URI,
    'code'          => $_GET['code'],
]);

if (empty($tokenRes['access_token'])) {
    $errMsg = $tokenRes['error']['message'] ?? "Access token olishda xato";
    failBack($errMsg);
}

$accessToken = $tokenRes['access_token'];

// ── 2. Foydalanuvchi ma'lumotlari ───────────────────────────
$profile = fbGet('https://graph.facebook.com/' . FB_API_VERSION . '/me', [
    'fields'       => 'id,name,email,picture.type(large)',
    'access_token' => $accessToken,
]);

if (empty($profile['id'])) {
    failBack("Facebook profilidan ma'lumot olishda xato!");
}

$fbId   = (string)$profile['id'];
$name   = trim($profile['name'] ?? '');
$email  = strtolower(trim($profile['email'] ?? ''));
$avatar = $profile['picture']['data']['url'] ?? '';

// Email bo'lmagan holat (ba'zi Facebook hisoblarida email yo'q)
// Bunday hollarda unikal email o'rnini bosuvchi identifikator yaratamiz
if (empty($email)) {
    $email = ''; // Bo'sh qoldirish — bazada NULL bo'ladi
}

// ── 3. Foydalanuvchini bazada topish yoki yaratish ──────────
$pdo = db();

// facebook_id yoki email bo'yicha qidirish
$stmt = $pdo->prepare("
    SELECT * FROM users
    WHERE facebook_id = ?
       OR (email != '' AND email IS NOT NULL AND email = ? AND ? != '')
    LIMIT 1
");
$stmt->execute([$fbId, $email, $email]);
$user = $stmt->fetch();

if ($user) {
    // ── Mavjud foydalanuvchi ──
    if (!$user['is_active']) {
        failBack("Hisobingiz bloklangan! Admin bilan bog'laning.");
    }

    // facebook_id va avatar ni yangilash
    if (empty($user['facebook_id'])) {
        $pdo->prepare("UPDATE users SET facebook_id=?, facebook_avatar=? WHERE id=?")
            ->execute([$fbId, $avatar, $user['id']]);
    } elseif ($user['facebook_avatar'] !== $avatar && $avatar) {
        $pdo->prepare("UPDATE users SET facebook_avatar=? WHERE id=?")
            ->execute([$avatar, $user['id']]);
    }

    $_SESSION['uid']  = $user['id'];
    $_SESSION['role'] = $user['role'];

    // Maktab tanlanmagan bo'lsa setup sahifasiga
    if (!$user['school_id'] || !$user['class_id']) {
        $_SESSION['google_setup'] = true; // google_setup.php ham Facebook uchun ishlaydi
        redirect('google_setup.php');
    }

    redirect('dashboard.php');

} else {
    // ── Yangi foydalanuvchi ──
    $_SESSION['google_pending'] = [
        'facebook_id' => $fbId,
        'google_id'   => '',       // Google ID yo'q
        'email'       => $email,
        'name'        => $name,
        'avatar'      => $avatar,
        'provider'    => 'facebook',
    ];
    redirect('google_setup.php');
}

// ── Yordamchi funksiyalar ────────────────────────────────────

function fbGet(string $url, array $params): array
{
    $fullUrl = $url . '?' . http_build_query($params);
    $ch = curl_init($fullUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err)          failBack("cURL xatosi: $err");
    if ($res === false) failBack("Facebook serveriga ulanib bo'lmadi!");

    $decoded = json_decode($res, true);
    if (!is_array($decoded)) failBack("Facebook javobini o'qib bo'lmadi (HTTP $code)");

    return $decoded;
}
