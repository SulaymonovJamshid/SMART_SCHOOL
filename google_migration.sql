-- ============================================================
-- google_migration.sql
-- Mavjud users jadvaliga Google OAuth ustunlari qo'shish
-- ============================================================
-- Faqat BIR MARTA ishga tushiring!
-- mysql -u root -p ambt_db < google_migration.sql
-- ============================================================

USE `ambt_db`;

-- Google OAuth ustunlari qo'shish
ALTER TABLE `users`
  ADD COLUMN `email`         VARCHAR(180) DEFAULT NULL
    COMMENT 'Google email manzili'
    AFTER `username`,
  ADD COLUMN `google_id`     VARCHAR(50)  DEFAULT NULL UNIQUE
    COMMENT 'Google OAuth user ID'
    AFTER `email`,
  ADD COLUMN `google_avatar` VARCHAR(500) DEFAULT NULL
    COMMENT 'Google profil rasmi URL'
    AFTER `google_id`;

-- Email ustuniga indeks
ALTER TABLE `users`
  ADD INDEX `idx_email`     (`email`),
  ADD INDEX `idx_google_id` (`google_id`);

-- ============================================================
-- Tekshirish: ustunlar qo'shilganini ko'rish
-- ============================================================
-- DESCRIBE users;
