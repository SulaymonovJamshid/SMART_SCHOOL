<?php
// ============================================================
// upload_handler.php — Xavfsiz rasm yuklash
// ============================================================
require_once __DIR__ . '/config.php';

class Uploader
{
    private const ALLOWED_MIME = ['image/jpeg','image/jpg','image/png','image/webp'];
    private const ALLOWED_EXT  = ['jpg','jpeg','png','webp'];
    private const MAX_SIZE     = 5 * 1024 * 1024; // 5 MB
    private const MAX_DIM      = 1400; // px — profil uchun

    private array $errors = [];

    // ── Asosiy yuklash ───────────────────────────────────────
    public function upload(array $file, string $subDir, string $prefix = 'img'): string|false
    {
        $this->errors = [];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $this->errors[] = $this->errMsg($file['error']); return false;
        }
        if ($file['size'] > self::MAX_SIZE) {
            $this->errors[] = 'Fayl 5 MB dan oshmasligi kerak!'; return false;
        }

        // MIME — real content tekshiruvi
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            $this->errors[] = 'Faqat JPG, PNG, WEBP formatlar qabul qilinadi!'; return false;
        }

        // Kengaytma
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXT, true)) {
            $this->errors[] = "Noto'g'ri kengaytma: .$ext"; return false;
        }

        // Haqiqiy rasm mi?
        if (!@getimagesize($file['tmp_name'])) {
            $this->errors[] = 'Haqiqiy rasm fayli emas!'; return false;
        }

        // Saqlash
        $dir = UPLOAD_DIR . $subDir . '/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $name = $prefix . '_' . uniqid('', true) . '_' . time() . '.' . $ext;
        $path = $dir . $name;

        if (!move_uploaded_file($file['tmp_name'], $path)) {
            $this->errors[] = 'Fayl saqlashda xato. Papka ruxsatlarini tekshiring.'; return false;
        }

        // Rasm o'lchamini kamaytirish (profil uchun)
        if ($subDir === 'profiles') $this->resizeDown($path, $ext);

        return $name;
    }

    // ── Eski faylni o'chirish ────────────────────────────────
    public function delete(string $name, string $subDir): void
    {
        if (!$name) return;
        $path = UPLOAD_DIR . $subDir . '/' . $name;
        if (is_file($path) && str_starts_with(realpath($path) ?: '', realpath(UPLOAD_DIR))) {
            @unlink($path);
        }
    }

    // ── Xato yordamchilari ───────────────────────────────────
    public function hasErrors(): bool    { return !empty($this->errors); }
    public function firstError(): string { return $this->errors[0] ?? ''; }

    // ── URL ─────────────────────────────────────────────────
    public static function url(string $name, string $subDir): string
    {
        if (!$name) return '';
        return BASE_URL . '/uploads/' . $subDir . '/' . e($name);
    }

    // ── GD resize ───────────────────────────────────────────
    private function resizeDown(string $path, string $ext): void
    {
        if (!function_exists('imagecreatefromjpeg')) return;
        [$w, $h] = getimagesize($path) ?: [0,0];
        if ($w <= self::MAX_DIM && $h <= self::MAX_DIM) return;
        $ratio = min(self::MAX_DIM / $w, self::MAX_DIM / $h);
        $nw = (int)($w * $ratio); $nh = (int)($h * $ratio);
        $src = match($ext) {
            'jpg','jpeg' => imagecreatefromjpeg($path),
            'png'        => imagecreatefrompng($path),
            'webp'       => imagecreatefromwebp($path),
            default      => null,
        };
        if (!$src) return;
        $dst = imagecreatetruecolor($nw, $nh);
        if (in_array($ext,['png','webp'])) {
            imagealphablending($dst, false); imagesavealpha($dst, true);
        }
        imagecopyresampled($dst,$src,0,0,0,0,$nw,$nh,$w,$h);
        match($ext) {
            'jpg','jpeg' => imagejpeg($dst,$path,88),
            'png'        => imagepng($dst,$path,6),
            'webp'       => imagewebp($dst,$path,85),
        };
        imagedestroy($src); imagedestroy($dst);
    }

    private function errMsg(int $code): string
    {
        return match($code) {
            UPLOAD_ERR_INI_SIZE   => 'Fayl php.ini maksimal hajmidan katta!',
            UPLOAD_ERR_FORM_SIZE  => 'Fayl forma chegarasidan katta!',
            UPLOAD_ERR_PARTIAL    => 'Fayl to\'liq yuklanmadi!',
            UPLOAD_ERR_NO_FILE    => 'Fayl tanlanmagan!',
            UPLOAD_ERR_NO_TMP_DIR => 'Vaqtinchalik papka topilmadi!',
            UPLOAD_ERR_CANT_WRITE => 'Diskka yozib bo\'lmadi!',
            default               => "Yuklash xatosi (kod: $code)",
        };
    }
}

// ── Global yordamchi funksiyalar ──────────────────────────────

function uploadProfilePhoto(int $studentId, array $file): array
{
    $up = new Uploader();
    $s  = db()->prepare("SELECT photo FROM students_data WHERE id=?");
    $s->execute([$studentId]);
    $old = $s->fetchColumn();

    $name = $up->upload($file, 'profiles', 'prof');
    if ($up->hasErrors()) return ['ok'=>false,'err'=>$up->firstError()];

    db()->prepare("UPDATE students_data SET photo=? WHERE id=?")->execute([$name,$studentId]);
    if ($old) $up->delete($old, 'profiles');
    return ['ok'=>true,'name'=>$name];
}

function uploadCert(int $studentId, array $file, array $data, int $by): array
{
    $up = new Uploader();
    $name = $up->upload($file, 'certs', 'cert');
    if ($up->hasErrors()) return ['ok'=>false,'err'=>$up->firstError()];

    $allowed = ['sertifikat','diplom','yorliq','medal','boshqa'];
    $type = in_array($data['type']??'', $allowed) ? $data['type'] : 'sertifikat';

    db()->prepare("
        INSERT INTO achievements(student_id,title,description,type,image,issued_date,issued_by,uploaded_by)
        VALUES(?,?,?,?,?,?,?,?)
    ")->execute([
        $studentId,
        clean($data['title']       ?? ''),
        clean($data['description'] ?? ''),
        $type,
        $name,
        !empty($data['issued_date']) ? $data['issued_date'] : null,
        clean($data['issued_by']   ?? ''),
        $by,
    ]);
    return ['ok'=>true,'id'=>db()->lastInsertId(),'name'=>$name];
}

function deleteCert(int $achId): void
{
    $s = db()->prepare("SELECT image FROM achievements WHERE id=?");
    $s->execute([$achId]);
    $img = $s->fetchColumn();
    db()->prepare("DELETE FROM achievements WHERE id=?")->execute([$achId]);
    if ($img) (new Uploader)->delete($img,'certs');
}
