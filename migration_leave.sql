-- =====================================================
-- MIGRATION: Leave Module + Supervisor support
-- Run AFTER database.sql.  Safe to re-run.
-- In phpMyAdmin: select database "miro_attendance" -> Import this file.
-- =====================================================

USE `miro_attendance`;

-- ---------------------------------------------------
-- 1. Extend `staff`  (idempotent via stored procedure)
-- ---------------------------------------------------
DROP PROCEDURE IF EXISTS _miro_add_col;

DELIMITER $$
CREATE PROCEDURE _miro_add_col(
  IN tbl VARCHAR(64), IN col VARCHAR(64), IN coldef TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = tbl AND column_name = col
  ) THEN
    SET @s = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', coldef);
    PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

CALL _miro_add_col('staff', 'supervisor_id', 'VARCHAR(20) DEFAULT NULL AFTER `department`');
CALL _miro_add_col('staff', 'is_supervisor', 'TINYINT(1) DEFAULT 0 AFTER `supervisor_id`');
CALL _miro_add_col('staff', 'pin_hash',      'VARCHAR(255) DEFAULT NULL AFTER `is_supervisor`');

DROP PROCEDURE _miro_add_col;

-- Add index if absent
DROP PROCEDURE IF EXISTS _miro_add_index;

DELIMITER $$
CREATE PROCEDURE _miro_add_index(
  IN tbl VARCHAR(64), IN idx VARCHAR(64), IN coldef TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND table_name = tbl AND index_name = idx
  ) THEN
    SET @s = CONCAT('ALTER TABLE `', tbl, '` ADD INDEX `', idx, '` (', coldef, ')');
    PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

CALL _miro_add_index('staff', 'idx_supervisor', '`supervisor_id`');

DROP PROCEDURE _miro_add_index;

-- ---------------------------------------------------
-- 2. Yearly entitlements per staff
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `leave_entitlements` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `staff_id` VARCHAR(20) NOT NULL,
  `year` INT(11) NOT NULL,
  `annual_days` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `sick_days`   DECIMAL(5,1) NOT NULL DEFAULT 0,
  `hosp_days`   DECIMAL(5,1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_year` (`staff_id`, `year`),
  CONSTRAINT `fk_ent_staff`
    FOREIGN KEY (`staff_id`) REFERENCES `staff`(`staff_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------
-- 3. Leave requests
-- ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `leave_requests` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `staff_id` VARCHAR(20) NOT NULL,
  `leave_type` ENUM('ANNUAL','EMERGENCY','SICK','HOSPITALISATION') NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date`   DATE NOT NULL,
  `day_type`   ENUM('FULL','AM','PM') NOT NULL DEFAULT 'FULL',
  `days_count` DECIMAL(5,1) NOT NULL,
  `reason` TEXT NULL,
  `mc_file` VARCHAR(255) DEFAULT NULL COMMENT 'Medical certificate filename (sick leave)',
  `status` ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `supervisor_id`      VARCHAR(20) DEFAULT NULL COMMENT 'Snapshot at submission time',
  `decided_by`         VARCHAR(20) DEFAULT NULL COMMENT 'staff_id of approver, or "ADMIN"',
  `supervisor_remarks` TEXT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_lr_staff`  (`staff_id`),
  INDEX `idx_lr_super`  (`supervisor_id`),
  INDEX `idx_lr_status` (`status`),
  INDEX `idx_lr_dates`  (`start_date`, `end_date`),
  CONSTRAINT `fk_lr_staff`
    FOREIGN KEY (`staff_id`) REFERENCES `staff`(`staff_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------
-- 4. Default entitlements (fallback when no row for that year exists)
-- ---------------------------------------------------
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('default_annual_days', '14'),
('default_sick_days',   '14'),
('default_hosp_days',   '60')
ON DUPLICATE KEY UPDATE setting_value = setting_value;
