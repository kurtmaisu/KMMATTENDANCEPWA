-- =====================================================
-- MIRO KEMAMAN ATTENDANCE SYSTEM
-- Database Schema
-- =====================================================
-- Run in phpMyAdmin or via mysql CLI:
--   mysql -u root -p < database.sql
-- =====================================================

CREATE DATABASE IF NOT EXISTS `miro_attendance`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `miro_attendance`;

-- ---------------------------------------------------
-- Table: admins  (admin dashboard users)
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default admin: username=admin / password=admin123 (change after first login)
INSERT INTO `admins` (`username`, `password`, `full_name`) VALUES
('admin', '$2y$10$RHEAs7mEtBYjr8Qicr/SHunysgvX362Uws9kRgIVodx65gC0mm1mS', 'System Administrator');

-- ---------------------------------------------------
-- Table: staff
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `staff` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `staff_id` VARCHAR(20) NOT NULL UNIQUE,
  `full_name` VARCHAR(120) NOT NULL,
  `position` VARCHAR(80) DEFAULT NULL,
  `department` VARCHAR(80) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `status` ENUM('active','inactive') DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_staff_id` (`staff_id`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample staff (you may delete these)
INSERT INTO `staff` (`staff_id`, `full_name`, `position`, `department`, `phone`) VALUES
('1001', 'Ahmad Bin Abdullah', 'Operator', 'Production', '0123456789'),
('1002', 'Siti Binti Hassan', 'Supervisor', 'Production', '0198765432'),
('1003', 'Lim Wei Ming', 'Engineer', 'Maintenance', '0177654321');

-- ---------------------------------------------------
-- Table: attendance
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `staff_id` VARCHAR(20) NOT NULL,
  `clock_type` ENUM('IN','OUT') NOT NULL,
  `clock_time` DATETIME NOT NULL,
  `latitude` DECIMAL(11,8) DEFAULT NULL,
  `longitude` DECIMAL(11,8) DEFAULT NULL,
  `distance_m` INT(11) DEFAULT NULL COMMENT 'Distance from company in meters',
  `location_label` VARCHAR(255) NOT NULL DEFAULT 'GPS COORDINATE NOT AVAILABLE',
  `inside_office` TINYINT(1) DEFAULT 0,
  `is_late` TINYINT(1) DEFAULT 0,
  `photo` VARCHAR(255) DEFAULT NULL,
  `remarks` TEXT DEFAULT NULL,
  `synced_offline` TINYINT(1) DEFAULT 0 COMMENT '1 if record was queued offline then synced',
  `device_info` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_staff` (`staff_id`),
  INDEX `idx_clock_time` (`clock_time`),
  INDEX `idx_clock_type` (`clock_type`),
  CONSTRAINT `fk_attendance_staff`
    FOREIGN KEY (`staff_id`) REFERENCES `staff`(`staff_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------
-- Table: settings  (single-row key/value store)
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(50) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('company_name',     'MIRO KEMAMAN'),
('company_lat',      '3.8189764224123266'),
('company_lng',      '103.31241555449851'),
('radius_meters',    '100'),
('work_start_time',  '08:00'),
('work_finish_time', '17:00'),
('late_grace_min',   '10')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
