-- ================================================================
-- location_migration.sql
-- students_data jadvaliga manzil ustunlarini qo'shish
-- Bir marta ishga tushiring:
-- mysql -u root -p smart_school_db < location_migration.sql
-- ================================================================

USE `ambt_db`;  -- yoki ambt_db — o'zingiznikini yozing

ALTER TABLE `students_data`
  ADD COLUMN `location_lat`     DECIMAL(10, 8)  DEFAULT NULL
    COMMENT 'Kenglik (latitude)'
    AFTER `photo`,
  ADD COLUMN `location_lng`     DECIMAL(11, 8)  DEFAULT NULL
    COMMENT 'Uzunlik (longitude)'
    AFTER `location_lat`,
  ADD COLUMN `location_address` VARCHAR(500)    DEFAULT NULL
    COMMENT 'To\'liq manzil matni (Google reverse geocoding)'
    AFTER `location_lng`,
  ADD COLUMN `location_updated` TIMESTAMP       DEFAULT NULL
    COMMENT 'Manzil oxirgi yangilangan vaqt'
    AFTER `location_address`;

-- Tekshirish:
-- DESCRIBE students_data;
-- SELECT id, full_name, location_lat, location_lng, location_address FROM students_data LIMIT 5;
