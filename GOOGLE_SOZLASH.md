# 🔐 Google OAuth Sozlash Qo'llanmasi
## Aqlli Maktab Tizimi

---

## 📋 Qisqa chizma

```
index.php → [Google tugmasi] → accounts.google.com
                                       ↓ (foydalanuvchi ruxsat beradi)
                               google_auth.php  ← Google qaytaradi
                                       ↓
                          (yangi foydalanuvchi?)
                                ↙         ↘
                      google_setup.php   dashboard.php
                      (rol + maktab)
                             ↓
                       dashboard.php
```

---

## 1️⃣ Google Cloud Console sozlash

### 1.1 Loyiha yaratish
1. **[console.cloud.google.com](https://console.cloud.google.com)** ga kiring
2. Yuqori chap → **"Loyiha tanlang"** → **"Yangi loyiha"**
3. Nom: `Aqlli Maktab` → **Yaratish**

### 1.2 OAuth Consent Screen
1. Chap menyu → **APIs & Services** → **OAuth consent screen**
2. User Type: **External** → **Create**
3. Quyidagilarni to'ldiring:
   - App name: `Aqlli Maktab`
   - User support email: sizning emailingiz
   - Developer contact email: sizning emailingiz
4. **Save and Continue** × 3 → **Back to Dashboard**

### 1.3 Credentials (Muhim!)
1. Chap menyu → **APIs & Services** → **Credentials**
2. **+ CREATE CREDENTIALS** → **OAuth client ID**
3. Application type: **Web application**
4. Name: `Aqlli Maktab Web`
5. **Authorized redirect URIs** ga qo'shing:
   ```
   http://localhost/ambt/google_auth.php        ← local test uchun
   https://sizning-sayt.uz/google_auth.php      ← production uchun
   ```
6. **Create** → Paydo bo'lgan oynadan nusxa oling:
   - `Client ID`: `xxxxxx.apps.googleusercontent.com`
   - `Client Secret`: `GOCSPX-xxxxxxxxxx`

---

## 2️⃣ PHP fayllarini sozlash

### `index.php` da (6-qator atrofida):
```php
define('GOOGLE_CLIENT_ID',    'SIZNING_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_REDIRECT_URI', BASE_URL . '/google_auth.php');
```

### `google_auth.php` da (10-12 qatorlar):
```php
define('GOOGLE_CLIENT_ID',     'SIZNING_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'SIZNING_CLIENT_SECRET');
define('GOOGLE_REDIRECT_URI',  BASE_URL . '/google_auth.php');
```

### `config.php` da `BASE_URL` ni tekshiring:
```php
define('BASE_URL', 'http://localhost/ambt');   // local
// yoki
define('BASE_URL', 'https://sizning-sayt.uz'); // production
```

---

## 3️⃣ Ma'lumotlar bazasini yangilash

```bash
mysql -u root -p ambt_db < google_migration.sql
```

Bu buyruq `users` jadvaliga 3 ta yangi ustun qo'shadi:
- `email` — Google email manzili
- `google_id` — Google foydalanuvchi ID si
- `google_avatar` — Profil rasmi URL i

---

## 4️⃣ Fayllarni joylashtirish

```
loyiha/
├── index.php           ← eski o'rniga (yangilangan)
├── google_auth.php     ← YANGI
├── google_setup.php    ← YANGI
├── google_migration.sql← YANGI (bir marta ishlatib o'chiring)
├── config.php
├── dashboard.php
└── ...
```

---

## 5️⃣ PHP cURL tekshirish

```bash
php -m | grep curl
```
Agar `curl` ko'rinmasa:
```bash
# Ubuntu/Debian:
sudo apt install php-curl && sudo service apache2 restart

# Windows XAMPP:
# php.ini faylida ;extension=curl → extension=curl
```

---

## ✅ Ishlash mantiqi

| Holat | Nima bo'ladi |
|-------|-------------|
| **Birinchi marta** Google bilan kirish | `google_setup.php` → Rol + Maktab tanlash → `dashboard.php` |
| **Keyingi** Google bilan kirish | To'g'ridan to'g'ri `dashboard.php` |
| Email bazada bor, Google bilan kirish | Google ID ulanadi, login bo'ladi |
| **Oddiy** login/parol | Avvalgidek ishlaydi |

---

## ❓ Ko'p uchraydigan xatolar

| Xato | Sabab | Yechim |
|------|-------|--------|
| `redirect_uri_mismatch` | Redirect URI mos kelmaydi | Console da to'g'ri URI qo'shing |
| `invalid_client` | Client ID noto'g'ri | `GOOGLE_CLIENT_ID` ni tekshiring |
| `access_denied` | Foydalanuvchi bekor qildi | Normal holat, qayta urinish |
| cURL xatosi | cURL o'rnatilmagan | `php-curl` o'rnating |
| `State mismatch` | Session muammosi | Session sozlamalarini tekshiring |

---

## 🔒 Xavfsizlik

- **State parametri** — CSRF hujumlardan himoya (har so'rovda yangi random token)
- **HTTPS** — Production da albatta HTTPS ishlatilsin
- **Client Secret** — Hech qachon frontend/JS da ko'rsatilmaydi, faqat server tomonida
- **Email verification** — Faqat Google da tasdiqlangan emaillar qabul qilinadi
