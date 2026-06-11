<?php
// ============================================================
// config.php — Asosiy konfiguratsiya va yordamchi funksiyalar
// ============================================================

define('DB_HOST',    'localhost');
define('DB_NAME',    'ambt_db');
define('DB_USER',    'root');      // ← O'zgartiring
define('DB_PASS',    '');          // ← O'zgartiring
define('DB_CHARSET', 'utf8mb4');

define('SITE_NAME',  'Aqlli Maktab');
define('BASE_URL',   'http://localhost/smart_school');
define('BASE_URL1',   'http://localhost/smart_school');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5 MB

// ── Session xavfsiz sozlamalar ──────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

// ── PDO singleton ───────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    try {
        $pdo = new PDO(
            "mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=".DB_CHARSET,
            DB_USER, DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        http_response_code(500);
        die(errorPage('Baza ulanish xatosi', 'config.php dagi DB_USER/DB_PASS ni tekshiring.', $e->getMessage()));
    }
    return $pdo;
}

// ── Xavfsizlik yordamchilari ─────────────────────────────────
function e(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function clean(string $v): string {
    return e(strip_tags(trim($v)));
}
function redirect(string $url): never {
    header("Location: $url"); exit;
}

// ── Session yordamchilari ────────────────────────────────────
function isLoggedIn(): bool  { return !empty($_SESSION['uid']); }
function isAdmin(): bool     { return !empty($_SESSION['is_admin']); }
function requireLogin(): void { if (!isLoggedIn()) redirect('index.php'); }
function requireAdmin(): void { if (!isAdmin())    redirect('index.php'); }

function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    static $u = null;
    if ($u) return $u;
    $s = db()->prepare("
        SELECT u.*, r.name rname, d.name dname, s.name sname, c.name cname
        FROM users u
        LEFT JOIN regions r   ON r.id=u.region_id
        LEFT JOIN districts d ON d.id=u.district_id
        LEFT JOIN schools s   ON s.id=u.school_id
        LEFT JOIN classes c   ON c.id=u.class_id
        WHERE u.id=?");
    $s->execute([$_SESSION['uid']]);
    $u = $s->fetch() ?: null;
    return $u;
}

function getAdminKey(): string {
    $s = db()->prepare("SELECT cfg_value FROM admin_config WHERE cfg_key='admin_key'");
    $s->execute();
    return $s->fetchColumn() ?: '';
}

// ── CSRF token ───────────────────────────────────────────────
function csrfToken(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrfCheck(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tok = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!hash_equals($_SESSION['csrf'] ?? '', $tok)) {
            http_response_code(403); die('CSRF xatosi');
        }
    }
}

// ── Upload papkalarini yaratish ──────────────────────────────
function ensureUploadDirs(): void {
    $dirs = [
        UPLOAD_DIR,
        UPLOAD_DIR . 'profiles/',
        UPLOAD_DIR . 'certs/',
    ];
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $ht = $dir . '.htaccess';
        if (!file_exists($ht)) {
            file_put_contents($ht,
                "Options -ExecCGI\nAddHandler cgi-script .php .pl .py .jsp .asp\nphp_flag engine off\nOptions -Indexes\n"
            );
        }
    }
}
ensureUploadDirs();

// ── Xato sahifasi ────────────────────────────────────────────
function errorPage(string $title, string $msg, string $detail = ''): string {
    return "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Xato</title>
    <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css'>
    </head><body class='bg-light d-flex align-items-center justify-content-center min-vh-100'>
    <div class='card border-0 shadow p-4' style='max-width:480px;border-radius:16px'>
    <h5 class='text-danger'><i class='bi bi-exclamation-triangle me-2'></i>$title</h5>
    <p class='mb-1'>$msg</p>" . ($detail ? "<code class='text-muted small'>$detail</code>" : '') .
    "</div></body></html>";
}

// ── Baho rangi ───────────────────────────────────────────────
function gradeClass(int $g): string {
    return match(true) {
        $g === 5 => 'success', $g === 4 => 'primary',
        $g === 3 => 'warning', default  => 'danger',
    };
}
