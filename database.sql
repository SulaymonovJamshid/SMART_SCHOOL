-- ============================================================
-- AQLLI MAKTAB BOSHQARUV TIZIMI — database.sql
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `ambt_db`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ambt_db`;



CREATE TABLE regions (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE districts (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  region_id INT UNSIGNED NOT NULL,
  name      VARCHAR(120) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE schools (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  district_id INT UNSIGNED NOT NULL,
  name        VARCHAR(160) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE classes (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id INT UNSIGNED NOT NULL,
  name      VARCHAR(30)  NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name   VARCHAR(150) NOT NULL,
  username    VARCHAR(80)  NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,
  role        ENUM('teacher','student') NOT NULL,
  region_id   INT UNSIGNED DEFAULT NULL,
  district_id INT UNSIGNED DEFAULT NULL,
  school_id   INT UNSIGNED DEFAULT NULL,
  class_id    INT UNSIGNED DEFAULT NULL,
  is_active   TINYINT(1) DEFAULT 1,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (region_id)   REFERENCES regions(id)   ON DELETE SET NULL,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE SET NULL,
  FOREIGN KEY (school_id)   REFERENCES schools(id)   ON DELETE SET NULL,
  FOREIGN KEY (class_id)    REFERENCES classes(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE students_data (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED DEFAULT NULL,
  full_name  VARCHAR(150) NOT NULL,
  class_id   INT UNSIGNED NOT NULL,
  school_id  INT UNSIGNED NOT NULL,
  birth_date DATE         DEFAULT NULL,
  phone      VARCHAR(25)  DEFAULT NULL,
  photo      VARCHAR(255) DEFAULT NULL,
  added_by   INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE SET NULL,
  FOREIGN KEY (class_id)  REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by)  REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE achievements (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id  INT UNSIGNED NOT NULL,
  title       VARCHAR(200) NOT NULL,
  description TEXT         DEFAULT NULL,
  type        ENUM('sertifikat','diplom','yorliq','medal','boshqa') DEFAULT 'sertifikat',
  image       VARCHAR(255) NOT NULL,
  issued_date DATE         DEFAULT NULL,
  issued_by   VARCHAR(150) DEFAULT NULL,
  uploaded_by INT UNSIGNED DEFAULT NULL,
  created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id)  REFERENCES students_data(id) ON DELETE CASCADE,
  FOREIGN KEY (uploaded_by) REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE grades (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  subject    VARCHAR(100) NOT NULL,
  grade      TINYINT      NOT NULL,
  note       TEXT         DEFAULT NULL,
  given_by   INT UNSIGNED DEFAULT NULL,
  grade_date DATE         DEFAULT (CURRENT_DATE),
  created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students_data(id) ON DELETE CASCADE,
  FOREIGN KEY (given_by)   REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE admin_config (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cfg_key   VARCHAR(80) NOT NULL UNIQUE,
  cfg_value TEXT        NOT NULL,
  updated_at TIMESTAMP  DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admin key: AdminKey2025!
INSERT INTO admin_config (cfg_key, cfg_value) VALUES
('admin_key','123456');

-- VILOYATLAR
INSERT INTO regions (id,name) VALUES
(1,'Toshkent shahri'),(2,'Toshkent viloyati'),(3,'Andijon viloyati'),
(4,'Farg\'ona viloyati'),(5,'Namangan viloyati'),(6,'Samarqand viloyati'),
(7,'Buxoro viloyati'),(8,'Navoiy viloyati'),(9,'Qashqadaryo viloyati'),
(10,'Surxondaryo viloyati'),(11,'Jizzax viloyati'),(12,'Sirdaryo viloyati'),
(13,'Xorazm viloyati'),(14,'Qoraqalpog\'iston Respublikasi');

-- TUMANLAR
INSERT INTO districts(region_id,name) VALUES
(1,'Bektemir'),(1,'Chilonzor'),(1,'Hamza'),(1,'Mirzo Ulug\'bek'),
(1,'Mirobod'),(1,'Olmazor'),(1,'Sergeli'),(1,'Shayxontohur'),
(1,'Uchtepa'),(1,'Yakkasaroy'),(1,'Yunusobod'),(1,'Yashnobod'),
(2,'Angren'),(2,'Bekobod'),(2,'Bo\'ka'),(2,'Bo\'stonliq'),(2,'Chirchiq'),
(2,'Chinoz'),(2,'Qibray'),(2,'Oqqo\'rg\'on'),(2,'Ohangaron'),
(2,'Parkent'),(2,'Piskent'),(2,'Toshkent tumani'),(2,'Yangiyo\'l'),
(2,'Yuqorichirchiq'),(2,'Zangota'),
(3,'Andijon shahri'),(3,'Asaka'),(3,'Baliqchi'),(3,'Bo\'z'),(3,'Buloqboshi'),
(3,'Izboskan'),(3,'Jalolquduq'),(3,'Xo\'jaobod'),(3,'Marhamat'),
(3,'Oltinko\'l'),(3,'Paxtaobod'),(3,'Qo\'rg\'ontepa'),(3,'Shahrixon'),(3,'Ulug\'nor'),
(4,'Farg\'ona shahri'),(4,'Beshariq'),(4,'Bog\'dod'),(4,'Buvayda'),
(4,'Dang\'ara'),(4,'Furqat'),(4,'Qo\'shtepa'),(4,'Quva'),(4,'Marg\'ilon'),
(4,'O\'zbekiston tumani'),(4,'Oltiariq'),(4,'Rishton'),(4,'So\'x'),
(4,'Toshloq'),(4,'Uchko\'prik'),(4,'Yozyovon'),
(5,'Namangan shahri'),(5,'Chortoq'),(5,'Chust'),(5,'Kosonsoy'),
(5,'Mingbuloq'),(5,'Namangan tumani'),(5,'Norin'),(5,'Pop'),
(5,'To\'raqo\'rg\'on'),(5,'Uychi'),(5,'Yangiqo\'rg\'on'),
(6,'Samarqand shahri'),(6,'Bulung\'ur'),(6,'Ishtixon'),(6,'Jomboy'),
(6,'Kattaqo\'rg\'on'),(6,'Narpay'),(6,'Nurobod'),(6,'Oqdaryo'),
(6,'Pastdarg\'om'),(6,'Paxtachi'),(6,'Payariq'),(6,'Qo\'shrabot'),
(6,'Toyloq'),(6,'Urgut'),
(7,'Buxoro shahri'),(7,'G\'ijduvon'),(7,'Jondor'),(7,'Kogon'),
(7,'Olot'),(7,'Peshku'),(7,'Qorovulbozor'),(7,'Romitan'),
(7,'Shofirkon'),(7,'Vobkent'),(7,'Galaosiyo'),
(8,'Navoiy shahri'),(8,'Karmana'),(8,'Konimex'),(8,'Navbahor'),
(8,'Nurota'),(8,'Qiziltepa'),(8,'Tomdi'),(8,'Uchquduq'),(8,'Xatirchi'),
(9,'Qarshi shahri'),(9,'Chiroqchi'),(9,'Dehqonobod'),(9,'G\'uzor'),
(9,'Kasbi'),(9,'Kitob'),(9,'Koson'),(9,'Mirishkor'),(9,'Muborak'),
(9,'Nishon'),(9,'Qamashi'),(9,'Shahrisabz'),(9,'Yakkabog\''),(9,'Kamashi'),
(10,'Termiz shahri'),(10,'Angor'),(10,'Bandixon'),(10,'Boysun'),
(10,'Denov'),(10,'Jarqo\'rg\'on'),(10,'Muzrabot'),(10,'Oltinsoy'),
(10,'Qiziriq'),(10,'Qumqo\'rg\'on'),(10,'Sariosiyo'),(10,'Sherobod'),
(10,'Sho\'rchi'),(10,'Uzun'),
(11,'Jizzax shahri'),(11,'Arnasoy'),(11,'Baxmal'),(11,'Do\'stlik'),
(11,'Forish'),(11,'G\'allaorol'),(11,'Mirzacho\'l'),(11,'Paxtakor'),
(11,'Yangiobod'),(11,'Zafarobod'),(11,'Zarbdor'),(11,'Zomin'),
(12,'Guliston'),(12,'Baxt'),(12,'Boyovut'),(12,'Mirzaobod'),
(12,'Oqoltin'),(12,'Sardoba'),(12,'Sayxunobod'),(12,'Shirin'),(12,'Xovos'),
(13,'Urganch'),(13,'Bog\'ot'),(13,'Gurlan'),(13,'Xiva'),
(13,'Xonqa'),(13,'Qo\'shko\'pir'),(13,'Shovot'),(13,'Tuproqqal\'a'),
(13,'Yangiariq'),(13,'Yangibozor'),(13,'Hazorasp'),
(14,'Nukus shahri'),(14,'Amudaryo'),(14,'Beruniy'),(14,'Chimboy'),
(14,'Ellikkala'),(14,'Kegeyli'),(14,'Mo\'ynoq'),(14,'Nukus tumani'),
(14,'Qanliko\'l'),(14,'Qo\'ng\'irot'),(14,'Shumanay'),(14,'Taxtako\'pir'),
(14,'To\'rtko\'l'),(14,'Xo\'jayli'),(14,'Bozatov');

-- MAKTABLAR (har tumanga 5 ta)
DELIMITER $$
DROP PROCEDURE IF EXISTS sp_schools$$
CREATE PROCEDURE sp_schools()
BEGIN
  DECLARE done INT DEFAULT 0;
  DECLARE did  INT;
  DECLARE cur CURSOR FOR SELECT id FROM districts ORDER BY id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done=1;
  OPEN cur;
  lp:LOOP FETCH cur INTO did; IF done THEN LEAVE lp; END IF;
    INSERT INTO schools(district_id,name) VALUES
      (did,'1-umumta\'lim maktabi'),(did,'2-umumta\'lim maktabi'),
      (did,'3-umumta\'lim maktabi'),(did,'4-ixtisoslashtirilgan maktab'),
      (did,'5-maktab-litsey');
  END LOOP; CLOSE cur;
END$$
DELIMITER ;
CALL sp_schools(); DROP PROCEDURE IF EXISTS sp_schools;

-- SINFLAR (1-11)
DELIMITER $$
DROP PROCEDURE IF EXISTS sp_classes$$
CREATE PROCEDURE sp_classes()
BEGIN
  DECLARE done INT DEFAULT 0;
  DECLARE sid  INT; DECLARE i INT;
  DECLARE cur CURSOR FOR SELECT id FROM schools ORDER BY id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done=1;
  OPEN cur;
  lp:LOOP FETCH cur INTO sid; IF done THEN LEAVE lp; END IF;
    SET i=1; WHILE i<=11 DO
      INSERT INTO classes(school_id,name) VALUES(sid,CONCAT(i,'-sinf'));
      SET i=i+1;
    END WHILE;
  END LOOP; CLOSE cur;
END$$
DELIMITER ;
CALL sp_classes(); DROP PROCEDURE IF EXISTS sp_classes;

SET FOREIGN_KEY_CHECKS=1;
