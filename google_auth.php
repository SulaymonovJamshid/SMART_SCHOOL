<?php
// ============================================================
// google_auth.php — Google OAuth 2.0 Callback (To'g'rilangan)
// ============================================================
require_once 'config.php';

// ── Sozlamalar ───────────────────────────────────────────────
// Bu qiymatlar index.php dagi bilan bir xil bo'lishi kerak!


// ── Xato bilan qaytish ──────────────────────────────────────
function failBack(string $msg): never {
    // State ni tozalash — qayta urinishda yangi state yaratilsin
    unset($_SESSION['google_state']);
    redirect('index.php?google_err=' . urlencode($msg));
}

// ── Google foydalanuvchi bekor qildi ────────────────────────
if (!empty($_GET['error'])) {
    unset($_SESSION['google_state']);
    redirect('index.php'); // xatosiz orqaga qaytish
}

// ── Authorization code tekshiruvi ───────────────────────────
if (empty($_GET['code'])) {
    failBack("Avtorizatsiya kodi topilmadi!");
}

// ── STATE tekshiruvi (CSRF himoya) ──────────────────────────
$receivedState = $_GET['state'] ?? '';
$sessionState  = $_SESSION['google_state'] ?? '';

if (empty($receivedState) || empty($sessionState) || !hash_equals($sessionState, $receivedState)) {
    // State mos kelmadi — debug uchun log
    error_log("Google OAuth state mismatch. Received: '$receivedState', Session: '$sessionState'");
    failBack("Xavfsizlik tekshiruvi muvaffaqiyatsiz! Iltimos qayta urinib ko'ring.");
}

// State tekshiruvdan o'tdi — endi o'chiramiz (bir martalik ishlatish)
unset($_SESSION['google_state']);

// ── 1. Authorization code → Access Token ────────────────────
$tokenRes = googlePost('https://oauth2.googleapis.com/token', [
    'code'          => $_GET['code'],
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
]);

if (empty($tokenRes['access_token'])) {
    $errDesc = $tokenRes['error_description'] ?? ($tokenRes['error'] ?? 'noma\'lum xato');
    failBack("Access token olishda xato: $errDesc");
}

// ── 2. Foydalanuvchi ma'lumotlari ───────────────────────────
$profile = googleGet('https://www.googleapis.com/oauth2/v2/userinfo', $tokenRes['access_token']);

if (empty($profile['email'])) {
    failBack("Google profilidan email olishda xato!");
}

$googleId = (string)($profile['id']             ?? '');
$email    = strtolower(trim($profile['email']   ?? ''));
$name     = trim($profile['name']               ?? $email);
$avatar   = $profile['picture']                 ?? '';
$verified = $profile['verified_email']          ?? false;

if (!$verified) {
    failBack("Google hisobingiz tasdiqlanmagan! Avval emailni tasdiqlang.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    failBack("Email manzil noto'g'ri!");
}

// ── 3. Foydalanuvchini bazada topish yoki yaratish ──────────
$pdo = db();

// Email yoki google_id bo'yicha qidirish
$stmt = $pdo->prepare("
    SELECT * FROM users
    WHERE google_id = ? OR (email = ? AND email IS NOT NULL)
    LIMIT 1
");
$stmt->execute([$googleId, $email]);
$user = $stmt->fetch();

if ($user) {
    // ── Mavjud foydalanuvchi ──
    if (!$user['is_active']) {
        failBack("Hisobingiz bloklangan! Admin bilan bog'laning.");
    }

    // google_id va avatar ni yangilash (agar birinchi marta Google bilan kirsa)
    if (empty($user['google_id'])) {
        $pdo->prepare("UPDATE users SET google_id=?, google_avatar=?, email=? WHERE id=?")
            ->execute([$googleId, $avatar, $email, $user['id']]);
    } elseif ($user['google_avatar'] !== $avatar) {
        // Avatar yangilangan bo'lsa
        $pdo->prepare("UPDATE users SET google_avatar=? WHERE id=?")
            ->execute([$avatar, $user['id']]);
    }

    // Session yaratish
    $_SESSION['uid']  = $user['id'];
    $_SESSION['role'] = $user['role'];

    // Maktab tanlanmagan bo'lsa setup sahifasiga
    if (!$user['school_id'] || !$user['class_id']) {
        $_SESSION['google_setup'] = true;
        redirect('google_setup.php');
    }

    redirect('dashboard.php');

} else {
    // ── Yangi foydalanuvchi ──
    // Ma'lumotlarni sessionga saqlab, setup sahifasiga yo'naltirish
    $_SESSION['google_pending'] = [
        'google_id' => $googleId,
        'email'     => $email,
        'name'      => $name,
        'avatar'    => $avatar,
    ];
    redirect('google_setup.php');
}

// ── Yordamchi funksiyalar ────────────────────────────────────

function googlePost(string $url, array $data): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($data),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) failBack("cURL xatosi: $err");
    if ($res === false) failBack("Google serveriga ulanib bo'lmadi!");

    $decoded = json_decode($res, true);
    if (!is_array($decoded)) failBack("Google javobini o'qib bo'lmadi (HTTP $code)");

    return $decoded;
}

function googleGet(string $url, string $token): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ["Authorization: Bearer $token"],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) failBack("Profil olishda xato: $err");

    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : [];
}
