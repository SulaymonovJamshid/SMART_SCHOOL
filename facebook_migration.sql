-- ============================================================
-- facebook_migration.sql
-- users jadvaliga Facebook OAuth ustunlari qo'shish
-- Faqat BIR MARTA ishga tushiring!
-- mysql -u root -p ambt_db < facebook_migration.sql
-- ============================================================

USE `ambt_db`;  -- yoki smart_school_db — o'zingizniki

-- Facebook ustunlari
ALTER TABLE `users`
  ADD COLUMN `facebook_id`     VARCHAR(50)  DEFAULT NULL UNIQUE
    COMMENT 'Facebook OAuth User ID'
    AFTER `google_avatar`,
  ADD COLUMN `facebook_avatar` VARCHAR(500) DEFAULT NULL
    COMMENT 'Facebook profil rasmi URL'
    AFTER `facebook_id`;

-- Indeks
ALTER TABLE `users`
  ADD INDEX `idx_facebook_id` (`facebook_id`);

-- Email ustuni allaqachon yo'q bo'lsa qo'shish
-- (google_migration.sql dan avval o'tkazilmagan bo'lsa)
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `email` VARCHAR(180) DEFAULT NULL
    COMMENT 'Foydalanuvchi email manzili'
    AFTER `username`,
  ADD COLUMN IF NOT EXISTS `google_id`     VARCHAR(50)  DEFAULT NULL UNIQUE
    COMMENT 'Google OAuth User ID'
    AFTER `email`,
  ADD COLUMN IF NOT EXISTS `google_avatar` VARCHAR(500) DEFAULT NULL
    COMMENT 'Google profil rasmi URL'
    AFTER `google_id`;

-- Tekshirish
-- DESCRIBE users;
-- SELECT id, username, email, google_id, facebook_id FROM users LIMIT 5;
