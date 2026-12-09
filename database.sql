-- =====================================================================
-- Mutya Rice Mill - Attendance, Leave & Payroll System
-- Database schema v2 (follows docs/system-flow.md)
--
-- Target: MySQL 8.0 (also runs on MariaDB 10.4+)
-- Run the whole file in MySQL Workbench (File > Open SQL Script > Execute).
--
-- WARNING: running this script again ERASES the data of the new system
-- (every v2 table is dropped and created again, empty).
--
-- Old system data is never lost: when the tables of the old system are
-- found (users with a "username" column, attendance with "log_date",
-- schedules, payroll, system_settings ...), they are RENAMED to
-- legacy_<name> before the new tables are created. Import them later with
--   C:\xampp\php\php.exe tools\migrate-legacy.php
--
-- After running this file, create the first Owner account:
--   C:\xampp\php\php.exe tools\create-owner.php
-- =====================================================================

CREATE DATABASE IF NOT EXISTS mutya1
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE mutya1;

SET NAMES utf8mb4;
SET time_zone = '+08:00';

-- ---------------------------------------------------------------------
-- Keep the old (v1) tables as legacy_* so their data can be imported.
-- An existing legacy_<name> table is renamed with a time stamp first,
-- so nothing is ever overwritten.
-- ---------------------------------------------------------------------
DROP PROCEDURE IF EXISTS mutya_keep_legacy;
DELIMITER $$
CREATE PROCEDURE mutya_keep_legacy()
BEGIN
  DECLARE done INT DEFAULT 0;
  DECLARE t VARCHAR(64);
  DECLARE marker VARCHAR(64);
  DECLARE stamp VARCHAR(20) DEFAULT DATE_FORMAT(NOW(), '%Y%m%d%H%i%s');
  DECLARE cur CURSOR FOR
    SELECT 'users', 'username' UNION ALL
    SELECT 'attendance', 'log_date' UNION ALL
    SELECT 'leave_requests', 'leave_type' UNION ALL
    SELECT 'notifications', 'message' UNION ALL
    SELECT 'payroll', '' UNION ALL
    SELECT 'schedules', '' UNION ALL
    SELECT 'system_settings', '';
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

  OPEN cur;
  read_loop: LOOP
    FETCH cur INTO t, marker;
    IF done = 1 THEN
      LEAVE read_loop;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = t)
       AND (marker = '' OR EXISTS (SELECT 1 FROM information_schema.columns
                                   WHERE table_schema = DATABASE() AND table_name = t AND column_name = marker)) THEN
      IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = CONCAT('legacy_', t)) THEN
        SET @sql = CONCAT('RENAME TABLE `legacy_', t, '` TO `legacy_', t, '_', stamp, '`');
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
      END IF;
      SET @sql = CONCAT('RENAME TABLE `', t, '` TO `legacy_', t, '`');
      PREPARE stmt FROM @sql;
      EXECUTE stmt;
      DEALLOCATE PREPARE stmt;
    END IF;
  END LOOP;
  CLOSE cur;
END$$
DELIMITER ;

CALL mutya_keep_legacy();
DROP PROCEDURE IF EXISTS mutya_keep_legacy;

SET FOREIGN_KEY_CHECKS = 0;

-- v2 tables (children first)
DROP TABLE IF EXISTS device_heartbeats;
DROP TABLE IF EXISTS job_runs;
DROP TABLE IF EXISTS announcements;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS email_outbox;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS cash_advance_deductions;
DROP TABLE IF EXISTS cash_advances;
DROP TABLE IF EXISTS payroll_items;
DROP TABLE IF EXISTS payroll_entries;
DROP TABLE IF EXISTS payroll_periods;
DROP TABLE IF EXISTS gov_rates;
DROP TABLE IF EXISTS attendance_corrections;
DROP TABLE IF EXISTS attendance_punches;
DROP TABLE IF EXISTS punch_logs;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS devices;
DROP TABLE IF EXISTS leave_cover_requests;
DROP TABLE IF EXISTS leave_coverage;
DROP TABLE IF EXISTS leave_requests;
DROP TABLE IF EXISTS leave_ledger;
DROP TABLE IF EXISTS leave_types;
DROP TABLE IF EXISTS holidays;
DROP TABLE IF EXISTS shift_swaps;
DROP TABLE IF EXISTS schedule_overrides;
DROP TABLE IF EXISTS shift_assignments;
DROP TABLE IF EXISTS employee_skills;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS shifts;
DROP TABLE IF EXISTS stations;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS auth_tokens;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Accounts
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email               VARCHAR(190) NOT NULL,
  password_hash       VARCHAR(255) NULL,
  full_name           VARCHAR(120) NOT NULL,
  phone               VARCHAR(30)  NULL,
  role                ENUM('owner','admin','finance','employee') NOT NULL DEFAULT 'employee',
  status              ENUM('invited','active','suspended','deactivated') NOT NULL DEFAULT 'invited',
  language            ENUM('en','tl') NOT NULL DEFAULT 'en',
  photo_path          VARCHAR(255) NULL,
  email_verified_at   DATETIME NULL,
  failed_logins       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until        DATETIME NULL,
  last_login_at       DATETIME NULL,
  password_changed_at DATETIME NULL,
  invited_at          DATETIME NULL,
  suspended_at        DATETIME NULL,
  suspended_by        INT UNSIGNED NULL,
  suspend_reason      VARCHAR(255) NULL,
  deactivated_at      DATETIME NULL,
  deactivated_by      INT UNSIGNED NULL,
  created_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status),
  CONSTRAINT fk_users_created_by     FOREIGN KEY (created_by)     REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_users_suspended_by   FOREIGN KEY (suspended_by)   REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_users_deactivated_by FOREIGN KEY (deactivated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invite links, OTP codes and password-reset sessions (only hashes are stored)
CREATE TABLE auth_tokens (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  purpose     ENUM('invite','activation_otp','reset_otp','reset_session') NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tokens_user_purpose (user_id, purpose),
  KEY idx_tokens_hash (token_hash),
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login rate limit per IP address
CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45)  NOT NULL,
  email        VARCHAR(190) NULL,
  succeeded    TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- System settings (rules, rates, company info). Edited by the Owner.
CREATE TABLE settings (
  setting_key   VARCHAR(64)   NOT NULL,
  setting_value VARCHAR(1000) NOT NULL,
  updated_by    INT UNSIGNED  NULL,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Organisation: stations, shifts, employees, skills
-- ---------------------------------------------------------------------
CREATE TABLE stations (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(80)  NOT NULL,
  min_staff  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stations_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shifts (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(60)  NOT NULL,
  start_time    TIME         NOT NULL,
  end_time      TIME         NOT NULL,
  break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_shifts_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- HR and pay profile of every person on payroll (Admin, Finance, Employee).
-- Sensitive numbers are encrypted by the application (AES-256-GCM);
-- only the last 4 digits are stored in plain text for masked display.
CREATE TABLE employees (
  user_id                 INT UNSIGNED NOT NULL,
  employee_code           VARCHAR(20)  NOT NULL,
  station_id              INT UNSIGNED NULL,
  employment_type         ENUM('regular','probationary') NOT NULL DEFAULT 'probationary',
  start_date              DATE         NOT NULL,
  regularization_date     DATE         NULL,
  last_day                DATE         NULL,
  emergency_contact_name  VARCHAR(120) NULL,
  emergency_contact_phone VARCHAR(30)  NULL,
  device_user_id          VARCHAR(20)  NULL,
  daily_rate              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  allowance_per_day       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  birth_date              DATE         NULL,
  address                 VARCHAR(255) NULL,
  sss_no_enc              TEXT NULL,
  sss_last4               CHAR(4) NULL,
  philhealth_no_enc       TEXT NULL,
  philhealth_last4        CHAR(4) NULL,
  pagibig_no_enc          TEXT NULL,
  pagibig_last4           CHAR(4) NULL,
  tin_enc                 TEXT NULL,
  tin_last4               CHAR(4) NULL,
  bank_name               VARCHAR(80) NULL,
  bank_account_enc        TEXT NULL,
  bank_last4              CHAR(4) NULL,
  items_returned_at       DATETIME NULL,
  items_returned_by       INT UNSIGNED NULL,
  offboarding_note        VARCHAR(255) NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_employees_code (employee_code),
  UNIQUE KEY uq_employees_device_user (device_user_id),
  KEY idx_employees_station (station_id),
  CONSTRAINT fk_employees_user     FOREIGN KEY (user_id)    REFERENCES users (id)    ON DELETE CASCADE,
  CONSTRAINT fk_employees_station  FOREIGN KEY (station_id) REFERENCES stations (id) ON DELETE SET NULL,
  CONSTRAINT fk_employees_returned FOREIGN KEY (items_returned_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_employees_rate CHECK (daily_rate >= 0 AND allowance_per_day >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Skill tags = stations a person is qualified to cover (besides the home station)
CREATE TABLE employee_skills (
  user_id    INT UNSIGNED NOT NULL,
  station_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, station_id),
  KEY idx_skills_station (station_id),
  CONSTRAINT fk_skills_user    FOREIGN KEY (user_id)    REFERENCES users (id)    ON DELETE CASCADE,
  CONSTRAINT fk_skills_station FOREIGN KEY (station_id) REFERENCES stations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Schedules
-- ---------------------------------------------------------------------
-- Fixed shift per employee with an effective date range.
-- rest_days: ISO weekday numbers separated by commas (1 = Monday ... 7 = Sunday)
CREATE TABLE shift_assignments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  shift_id       INT UNSIGNED NOT NULL,
  rest_days      VARCHAR(20)  NOT NULL DEFAULT '7',
  effective_from DATE         NOT NULL,
  effective_to   DATE         NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_assign_user_from (user_id, effective_from),
  CONSTRAINT fk_assign_user    FOREIGN KEY (user_id)    REFERENCES users (id)  ON DELETE CASCADE,
  CONSTRAINT fk_assign_shift   FOREIGN KEY (shift_id)   REFERENCES shifts (id) ON DELETE RESTRICT,
  CONSTRAINT fk_assign_creator FOREIGN KEY (created_by) REFERENCES users (id)  ON DELETE SET NULL,
  CONSTRAINT chk_assign_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-day changes to the fixed schedule: approved shift swaps and leave covers.
-- shift_id NULL means "day off" for that date.
CREATE TABLE schedule_overrides (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  work_date  DATE         NOT NULL,
  shift_id   INT UNSIGNED NULL,
  station_id INT UNSIGNED NULL,
  kind       ENUM('swap','cover') NOT NULL,
  source_id  INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_override_user_date (user_id, work_date),
  KEY idx_override_date (work_date),
  CONSTRAINT fk_override_user    FOREIGN KEY (user_id)    REFERENCES users (id)    ON DELETE CASCADE,
  CONSTRAINT fk_override_shift   FOREIGN KEY (shift_id)   REFERENCES shifts (id)   ON DELETE SET NULL,
  CONSTRAINT fk_override_station FOREIGN KEY (station_id) REFERENCES stations (id) ON DELETE SET NULL,
  CONSTRAINT fk_override_creator FOREIGN KEY (created_by) REFERENCES users (id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shift_swaps (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  requester_id         INT UNSIGNED NOT NULL,
  partner_id           INT UNSIGNED NOT NULL,
  swap_date            DATE         NOT NULL,
  reason               VARCHAR(255) NULL,
  status               ENUM('pending_partner','pending_admin','approved','rejected','declined','cancelled','expired') NOT NULL DEFAULT 'pending_partner',
  partner_responded_at DATETIME     NULL,
  decided_by           INT UNSIGNED NULL,
  decided_at           DATETIME     NULL,
  decision_note        VARCHAR(255) NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_swaps_date (swap_date),
  KEY idx_swaps_status (status),
  CONSTRAINT fk_swaps_requester FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_swaps_partner   FOREIGN KEY (partner_id)   REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_swaps_decider   FOREIGN KEY (decided_by)   REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin enters the list each year, the Owner approves it.
CREATE TABLE holidays (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  holiday_date DATE         NOT NULL,
  name         VARCHAR(120) NOT NULL,
  type         ENUM('regular','special') NOT NULL,
  status       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_by   INT UNSIGNED NULL,
  decided_by   INT UNSIGNED NULL,
  decided_at   DATETIME     NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_holidays_date (holiday_date),
  CONSTRAINT fk_holidays_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_holidays_decider FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. Leave
-- ---------------------------------------------------------------------
CREATE TABLE leave_types (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                  VARCHAR(30)  NOT NULL,
  name_en               VARCHAR(60)  NOT NULL,
  name_tl               VARCHAR(60)  NOT NULL,
  annual_days           DECIMAL(5,2) NOT NULL,
  accrual               ENUM('monthly','annual') NOT NULL,
  is_paid               TINYINT(1)   NOT NULL DEFAULT 1,
  min_notice_days       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  late_filing_days      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  attachment_after_days DECIMAL(5,2) NULL,
  allow_half_day        TINYINT(1)   NOT NULL DEFAULT 1,
  convertible_on_exit   TINYINT(1)   NOT NULL DEFAULT 0,
  needs_replacement     TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  is_active             TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leave_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every credit movement (monthly accrual, yearly grant, manual adjustment, payout).
-- Balance = SUM(amount) - approved leave days of the same year.
CREATE TABLE leave_ledger (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  leave_type_id INT UNSIGNED NOT NULL,
  year          SMALLINT UNSIGNED NOT NULL,
  amount        DECIMAL(6,2) NOT NULL,
  kind          ENUM('accrual','grant','adjustment','payout') NOT NULL,
  period_month  TINYINT UNSIGNED NULL,
  note          VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ledger_period (user_id, leave_type_id, year, kind, period_month),
  KEY idx_ledger_user_year (user_id, year),
  CONSTRAINT fk_ledger_user    FOREIGN KEY (user_id)       REFERENCES users (id)       ON DELETE CASCADE,
  CONSTRAINT fk_ledger_type    FOREIGN KEY (leave_type_id) REFERENCES leave_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_ledger_creator FOREIGN KEY (created_by)    REFERENCES users (id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_requests (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           INT UNSIGNED NOT NULL,
  leave_type_id     INT UNSIGNED NOT NULL,
  start_date        DATE         NOT NULL,
  end_date          DATE         NOT NULL,
  half_day          ENUM('none','am','pm') NOT NULL DEFAULT 'none',
  days              DECIMAL(5,2) NOT NULL,
  reason            VARCHAR(1000) NOT NULL,
  attachment_path   VARCHAR(255) NULL,
  status            ENUM('waiting_replacement','waiting_admin','waiting_owner','approved','rejected','cancelled') NOT NULL DEFAULT 'waiting_replacement',
  needs_owner       TINYINT(1)   NOT NULL DEFAULT 0,
  coverage_gap      TINYINT(1)   NOT NULL DEFAULT 0,
  admin_reviewed_by INT UNSIGNED NULL,
  admin_reviewed_at DATETIME     NULL,
  admin_note        VARCHAR(500) NULL,
  admin_recommendation ENUM('approve','reject') NULL,
  decided_by        INT UNSIGNED NULL,
  decided_at        DATETIME     NULL,
  decision_note     VARCHAR(500) NULL,
  cancelled_at      DATETIME     NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_leave_user_dates (user_id, start_date, end_date),
  KEY idx_leave_status (status),
  KEY idx_leave_dates (start_date, end_date),
  CONSTRAINT fk_leave_user     FOREIGN KEY (user_id)           REFERENCES users (id)       ON DELETE CASCADE,
  CONSTRAINT fk_leave_type     FOREIGN KEY (leave_type_id)     REFERENCES leave_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leave_reviewer FOREIGN KEY (admin_reviewed_by) REFERENCES users (id)       ON DELETE SET NULL,
  CONSTRAINT fk_leave_decider  FOREIGN KEY (decided_by)        REFERENCES users (id)       ON DELETE SET NULL,
  CONSTRAINT chk_leave_dates CHECK (end_date >= start_date),
  CONSTRAINT chk_leave_days  CHECK (days > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per leave day that needs a replacement
CREATE TABLE leave_coverage (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leave_request_id INT UNSIGNED NOT NULL,
  cover_date       DATE         NOT NULL,
  station_id       INT UNSIGNED NULL,
  shift_id         INT UNSIGNED NULL,
  status           ENUM('searching','requested','accepted','none_found','not_needed','gap_accepted','assigned','released') NOT NULL DEFAULT 'searching',
  covered_by       INT UNSIGNED NULL,
  assigned_by      INT UNSIGNED NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_coverage_leave_date (leave_request_id, cover_date),
  KEY idx_coverage_date (cover_date),
  CONSTRAINT fk_coverage_leave    FOREIGN KEY (leave_request_id) REFERENCES leave_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_coverage_station  FOREIGN KEY (station_id)       REFERENCES stations (id)       ON DELETE SET NULL,
  CONSTRAINT fk_coverage_shift    FOREIGN KEY (shift_id)         REFERENCES shifts (id)         ON DELETE SET NULL,
  CONSTRAINT fk_coverage_cover    FOREIGN KEY (covered_by)       REFERENCES users (id)          ON DELETE SET NULL,
  CONSTRAINT fk_coverage_assigner FOREIGN KEY (assigned_by)      REFERENCES users (id)          ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each "can you cover?" request sent to a candidate (accept/decline within 12 h)
CREATE TABLE leave_cover_requests (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  coverage_id  INT UNSIGNED NOT NULL,
  candidate_id INT UNSIGNED NOT NULL,
  rank_no      TINYINT UNSIGNED NOT NULL,
  status       ENUM('pending','accepted','declined','expired','withdrawn') NOT NULL DEFAULT 'pending',
  expires_at   DATETIME     NOT NULL,
  responded_at DATETIME     NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cover_request (coverage_id, candidate_id),
  KEY idx_cover_status_expiry (status, expires_at),
  KEY idx_cover_candidate (candidate_id, status),
  CONSTRAINT fk_cover_req_coverage  FOREIGN KEY (coverage_id)  REFERENCES leave_coverage (id) ON DELETE CASCADE,
  CONSTRAINT fk_cover_req_candidate FOREIGN KEY (candidate_id) REFERENCES users (id)          ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. Attendance and biometric devices
-- ---------------------------------------------------------------------
CREATE TABLE devices (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  serial_no          VARCHAR(60)  NOT NULL,
  name               VARCHAR(80)  NOT NULL,
  station_id         INT UNSIGNED NULL,
  ip_address         VARCHAR(45)  NULL,
  port               SMALLINT UNSIGNED NULL DEFAULT 4370,
  is_down            TINYINT(1)   NOT NULL DEFAULT 0,
  down_reported_at   DATETIME     NULL,
  down_reported_by   INT UNSIGNED NULL,
  down_alert_sent_at DATETIME     NULL,
  last_heartbeat_at  DATETIME     NULL,
  last_punch_at      DATETIME     NULL,
  is_active          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_devices_serial (serial_no),
  CONSTRAINT fk_devices_station  FOREIGN KEY (station_id)       REFERENCES stations (id) ON DELETE SET NULL,
  CONSTRAINT fk_devices_reporter FOREIGN KEY (down_reported_by) REFERENCES users (id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uptime history: one row per device per 10-minute slot in which the bridge
-- reported the device (used by the weekly device health report)
CREATE TABLE device_heartbeats (
  device_id    INT UNSIGNED NOT NULL,
  slot_start   DATETIME     NOT NULL,
  failed_reads SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (device_id, slot_start),
  CONSTRAINT fk_heartbeats_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per employee per work date. The work date of a night shift is
-- the date the shift starts.
CREATE TABLE attendance (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             INT UNSIGNED NOT NULL,
  work_date           DATE         NOT NULL,
  shift_id            INT UNSIGNED NULL,
  station_id          INT UNSIGNED NULL,
  scheduled_start     DATETIME     NULL,
  scheduled_end       DATETIME     NULL,
  paid_minutes        SMALLINT UNSIGNED NULL,
  is_rest_day         TINYINT(1)   NOT NULL DEFAULT 0,
  half_day_leave      ENUM('none','am','pm') NOT NULL DEFAULT 'none',
  time_in             DATETIME     NULL,
  lunch_out           DATETIME     NULL,
  lunch_in            DATETIME     NULL,
  time_out            DATETIME     NULL,
  status              ENUM('open','complete','missing_punch','absent') NOT NULL DEFAULT 'open',
  late_minutes        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  undertime_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  worked_minutes      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  night_minutes       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ot_minutes          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ot_status           ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
  ot_approved_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ot_decided_by       INT UNSIGNED NULL,
  ot_decided_at       DATETIME     NULL,
  has_admin_assisted  TINYINT(1)   NOT NULL DEFAULT 0,
  has_correction      TINYINT(1)   NOT NULL DEFAULT 0,
  needs_review        TINYINT(1)   NOT NULL DEFAULT 0,
  closed_at           DATETIME     NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_user_date (user_id, work_date),
  KEY idx_attendance_date_status (work_date, status),
  KEY idx_attendance_ot (ot_status),
  CONSTRAINT fk_attendance_user    FOREIGN KEY (user_id)       REFERENCES users (id)    ON DELETE CASCADE,
  CONSTRAINT fk_attendance_shift   FOREIGN KEY (shift_id)      REFERENCES shifts (id)   ON DELETE SET NULL,
  CONSTRAINT fk_attendance_station FOREIGN KEY (station_id)    REFERENCES stations (id) ON DELETE SET NULL,
  CONSTRAINT fk_attendance_ot_by   FOREIGN KEY (ot_decided_by) REFERENCES users (id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raw punches received from the bridge (idempotent: same punch is stored once)
CREATE TABLE punch_logs (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  device_id      INT UNSIGNED NULL,
  device_serial  VARCHAR(60)  NOT NULL,
  device_user_id VARCHAR(20)  NOT NULL,
  punch_time     DATETIME     NOT NULL,
  verify_mode    VARCHAR(20)  NULL,
  user_id        INT UNSIGNED NULL,
  attendance_id  INT UNSIGNED NULL,
  result         ENUM('applied','duplicate','unmatched','outside_employment','ignored') NOT NULL,
  received_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_punch_logs (device_serial, device_user_id, punch_time),
  KEY idx_punch_logs_result (result),
  CONSTRAINT fk_punch_logs_device     FOREIGN KEY (device_id)     REFERENCES devices (id)    ON DELETE SET NULL,
  CONSTRAINT fk_punch_logs_user       FOREIGN KEY (user_id)       REFERENCES users (id)      ON DELETE SET NULL,
  CONSTRAINT fk_punch_logs_attendance FOREIGN KEY (attendance_id) REFERENCES attendance (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_corrections (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  attendance_id  INT UNSIGNED NULL,
  work_date      DATE         NOT NULL,
  punch_type     ENUM('time_in','lunch_out','lunch_in','time_out') NOT NULL,
  requested_time DATETIME     NOT NULL,
  reason         VARCHAR(500) NOT NULL,
  evidence_path  VARCHAR(255) NULL,
  status         ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decided_by     INT UNSIGNED NULL,
  decided_at     DATETIME     NULL,
  decision_note  VARCHAR(255) NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_corrections_status (status),
  KEY idx_corrections_user_date (user_id, work_date),
  CONSTRAINT fk_corrections_user       FOREIGN KEY (user_id)       REFERENCES users (id)      ON DELETE CASCADE,
  CONSTRAINT fk_corrections_attendance FOREIGN KEY (attendance_id) REFERENCES attendance (id) ON DELETE SET NULL,
  CONSTRAINT fk_corrections_decider    FOREIGN KEY (decided_by)    REFERENCES users (id)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every punch with its source. Replaced punches are kept (is_active = 0) for audit.
CREATE TABLE attendance_punches (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  attendance_id INT UNSIGNED NOT NULL,
  punch_type    ENUM('time_in','lunch_out','lunch_in','time_out','extra') NOT NULL,
  punch_time    DATETIME     NOT NULL,
  source        ENUM('biometric','admin_assisted','correction','admin_edit','legacy') NOT NULL,
  device_id     INT UNSIGNED NULL,
  entered_by    INT UNSIGNED NULL,
  punch_log_id  BIGINT UNSIGNED NULL,
  correction_id INT UNSIGNED NULL,
  reason        VARCHAR(255) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_punches_attendance (attendance_id, is_active),
  CONSTRAINT fk_punches_attendance FOREIGN KEY (attendance_id) REFERENCES attendance (id)             ON DELETE CASCADE,
  CONSTRAINT fk_punches_device     FOREIGN KEY (device_id)     REFERENCES devices (id)                ON DELETE SET NULL,
  CONSTRAINT fk_punches_enterer    FOREIGN KEY (entered_by)    REFERENCES users (id)                  ON DELETE SET NULL,
  CONSTRAINT fk_punches_log        FOREIGN KEY (punch_log_id)  REFERENCES punch_logs (id)             ON DELETE SET NULL,
  CONSTRAINT fk_punches_correction FOREIGN KEY (correction_id) REFERENCES attendance_corrections (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. Payroll
-- ---------------------------------------------------------------------
-- Government contribution and tax tables with effective dates (Owner edits).
CREATE TABLE gov_rates (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agency         ENUM('sss','philhealth','pagibig','bir') NOT NULL,
  effective_from DATE         NOT NULL,
  params         JSON         NOT NULL,
  notes          VARCHAR(255) NULL,
  verified_at    DATETIME     NULL,
  updated_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gov_rates (agency, effective_from),
  CONSTRAINT fk_gov_rates_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_periods (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  period_start  DATE         NOT NULL,
  period_end    DATE         NOT NULL,
  pay_date      DATE         NOT NULL,
  status        ENUM('open','draft','submitted','finalized','released') NOT NULL DEFAULT 'open',
  computed_at   DATETIME     NULL,
  submitted_by  INT UNSIGNED NULL,
  submitted_at  DATETIME     NULL,
  approved_by   INT UNSIGNED NULL,
  approved_at   DATETIME     NULL,
  returned_note VARCHAR(500) NULL,
  warnings_ack_by INT UNSIGNED NULL,
  warnings_ack_at DATETIME   NULL,
  released_by   INT UNSIGNED NULL,
  released_at   DATETIME     NULL,
  reopened_by   INT UNSIGNED NULL,
  reopened_at   DATETIME     NULL,
  reopen_reason VARCHAR(500) NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payroll_periods (period_start, period_end),
  CONSTRAINT fk_periods_submitter FOREIGN KEY (submitted_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_periods_approver  FOREIGN KEY (approved_by)  REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_periods_releaser  FOREIGN KEY (released_by)  REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_periods_reopener  FOREIGN KEY (reopened_by)  REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_periods_acker     FOREIGN KEY (warnings_ack_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_periods_dates CHECK (period_end >= period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_entries (
  id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  period_id              INT UNSIGNED NOT NULL,
  user_id                INT UNSIGNED NOT NULL,
  daily_rate             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  scheduled_days         DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  present_days           DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  absent_days            DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  paid_leave_days        DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  unpaid_leave_days      DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  basic_pay              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  absent_deduction       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  unpaid_leave_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  late_minutes           INT UNSIGNED  NOT NULL DEFAULT 0,
  late_deduction         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  undertime_minutes      INT UNSIGNED  NOT NULL DEFAULT 0,
  undertime_deduction    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  holiday_pay            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  rest_day_pay           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ot_minutes             INT UNSIGNED  NOT NULL DEFAULT 0,
  ot_pay                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  night_minutes          INT UNSIGNED  NOT NULL DEFAULT 0,
  night_pay              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  allowance_pay          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  other_earnings         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  leave_conversion       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  thirteenth_month       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  gross_pay              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sss_ee                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  philhealth_ee          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pagibig_ee             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  withholding_tax        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cash_advance           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  other_deductions       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_deductions       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_pay                DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  taxable_income         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sss_er                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sss_ec                 DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  philhealth_er          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pagibig_er             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_final_pay           TINYINT(1)    NOT NULL DEFAULT 0,
  warnings               JSON          NULL,
  details                JSON          NULL,
  payslip_path           VARCHAR(255)  NULL,
  emailed_at             DATETIME      NULL,
  computed_at            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payroll_entries (period_id, user_id),
  KEY idx_payroll_entries_user (user_id),
  CONSTRAINT fk_entries_period FOREIGN KEY (period_id) REFERENCES payroll_periods (id) ON DELETE CASCADE,
  CONSTRAINT fk_entries_user   FOREIGN KEY (user_id)   REFERENCES users (id)           ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Allowances, bonuses, adjustments and damage deductions added by Finance
CREATE TABLE payroll_items (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  period_id   INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  direction   ENUM('earning','deduction') NOT NULL,
  category    ENUM('allowance','bonus','adjustment','damage','other') NOT NULL,
  description VARCHAR(120) NOT NULL,
  amount      DECIMAL(12,2) NOT NULL,
  reason      VARCHAR(255) NOT NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_items_period_user (period_id, user_id),
  CONSTRAINT fk_items_period  FOREIGN KEY (period_id)  REFERENCES payroll_periods (id) ON DELETE CASCADE,
  CONSTRAINT fk_items_user    FOREIGN KEY (user_id)    REFERENCES users (id)           ON DELETE CASCADE,
  CONSTRAINT fk_items_creator FOREIGN KEY (created_by) REFERENCES users (id)           ON DELETE SET NULL,
  CONSTRAINT chk_items_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cash advance / salary loan: Admin requests, Owner approves, deducted per period
CREATE TABLE cash_advances (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  amount             DECIMAL(12,2) NOT NULL,
  installments       TINYINT UNSIGNED NOT NULL,
  installment_amount DECIMAL(12,2) NOT NULL,
  reason             VARCHAR(255) NOT NULL,
  status             ENUM('pending','approved','rejected','paid','cancelled') NOT NULL DEFAULT 'pending',
  requested_by       INT UNSIGNED NULL,
  decided_by         INT UNSIGNED NULL,
  decided_at         DATETIME     NULL,
  decision_note      VARCHAR(255) NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_advances_user_status (user_id, status),
  CONSTRAINT fk_advances_user      FOREIGN KEY (user_id)      REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_advances_requester FOREIGN KEY (requested_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_advances_decider   FOREIGN KEY (decided_by)   REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_advances_amount CHECK (amount > 0 AND installments > 0 AND installment_amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_advance_deductions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cash_advance_id INT UNSIGNED NOT NULL,
  period_id       INT UNSIGNED NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_advance_period (cash_advance_id, period_id),
  CONSTRAINT fk_ca_deductions_advance FOREIGN KEY (cash_advance_id) REFERENCES cash_advances (id)   ON DELETE CASCADE,
  CONSTRAINT fk_ca_deductions_period  FOREIGN KEY (period_id)       REFERENCES payroll_periods (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. Notifications, email, audit log, announcements, scheduler
-- ---------------------------------------------------------------------
-- message_key + params are translated when shown, so the text follows
-- the language the user picks.
CREATE TABLE notifications (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  message_key VARCHAR(80)  NOT NULL,
  params      JSON         NULL,
  link        VARCHAR(255) NULL,
  is_read     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, is_read, created_at),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_outbox (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sender          ENUM('registration','recovery') NOT NULL DEFAULT 'registration',
  to_email        VARCHAR(190) NOT NULL,
  to_name         VARCHAR(120) NULL,
  subject         VARCHAR(200) NOT NULL,
  body_html       MEDIUMTEXT   NOT NULL,
  body_text       MEDIUMTEXT   NOT NULL,
  attachment_path VARCHAR(255) NULL,
  attachment_name VARCHAR(120) NULL,
  status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error      VARCHAR(500) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_outbox_status (status, attempts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor_type   ENUM('user','system','device','scheduler') NOT NULL,
  actor_id     INT UNSIGNED NULL,
  event        VARCHAR(60)  NOT NULL,
  subject_type VARCHAR(40)  NULL,
  subject_id   INT UNSIGNED NULL,
  result       ENUM('ok','warning','failed') NOT NULL DEFAULT 'ok',
  message      VARCHAR(500) NOT NULL,
  meta         JSON         NULL,
  ip           VARCHAR(45)  NULL,
  PRIMARY KEY (id),
  KEY idx_logs_created (created_at),
  KEY idx_logs_event (event),
  KEY idx_logs_actor (actor_id),
  KEY idx_logs_subject (subject_type, subject_id),
  KEY idx_logs_result (result)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcements (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title      VARCHAR(150) NOT NULL,
  body       TEXT         NOT NULL,
  posted_by  INT UNSIGNED NULL,
  expires_on DATE         NULL,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_announcements_active (is_active, created_at),
  CONSTRAINT fk_announcements_user FOREIGN KEY (posted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Last run of each automatic task (Windows Task Scheduler calls cron/run.php)
CREATE TABLE job_runs (
  job          VARCHAR(60)  NOT NULL,
  last_run_at  DATETIME     NULL,
  last_status  ENUM('ok','failed') NULL,
  last_message VARCHAR(500) NULL,
  PRIMARY KEY (job)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- REFERENCE DATA
-- =====================================================================

-- Rules and company information (Owner can change these in Settings)
INSERT INTO settings (setting_key, setting_value) VALUES
  ('company_name',               'Mutya Rice Mill'),
  ('company_address',            'San Isidro, Nueva Ecija, Philippines'),
  ('company_phone',              '+63 960 560 9749'),
  ('company_email',              ''),
  ('company_tin',                ''),
  ('company_rdo',                ''),
  ('company_sss_no',             ''),
  ('company_philhealth_no',      ''),
  ('company_pagibig_no',         ''),
  ('company_logo',               'public/assets/img/logo.png'),
  ('grace_minutes',              '5'),
  ('ot_threshold_minutes',       '15'),
  ('missing_close_hours',        '2'),
  ('correction_window_hours',    '24'),
  ('device_heartbeat_minutes',   '2'),
  ('device_idle_minutes',        '30'),
  ('device_down_alert_hours',    '24'),
  ('duplicate_punch_minutes',    '2'),
  ('tardy_limit',                '3'),
  ('leave_owner_threshold_days', '3'),
  ('replacement_reply_hours',    '12'),
  ('invite_expiry_hours',        '24'),
  ('otp_minutes',                '10'),
  ('otp_max_attempts',           '5'),
  ('otp_resend_seconds',         '60'),
  ('lockout_attempts',           '5'),
  ('lockout_minutes',            '15'),
  ('ip_rate_limit',              '30'),
  ('session_minutes',            '30'),
  ('probation_months',           '6'),
  ('salary_daily_cap',           '1000'),
  ('hours_per_day',              '8'),
  ('ot_rate',                    '1.25'),
  ('ot_premium_rest_holiday',    '1.30'),
  ('night_diff_rate',            '0.10'),
  ('night_start',                '22:00'),
  ('night_end',                  '06:00'),
  ('rest_day_rate',              '1.30'),
  ('special_holiday_rate',       '1.30'),
  ('regular_holiday_rate',       '2.00'),
  ('special_rest_rate',          '1.50'),
  ('regular_rest_rate',          '2.60'),
  ('holiday_unworked_rule',      'prior_day'),
  ('high_net_ratio',             '1.5'),
  ('daily_report_time',          '06:00'),
  ('employee_code_prefix',       'MRM-'),
  ('employee_code_next',         '1'),
  ('log_retention_days',         '1095'),
  ('backup_keep_days',           '30'),
  ('bridge_key_hash',            ''),
  ('rates_verified_at',          '');

INSERT INTO stations (name, min_staff) VALUES
  ('Receiving & Drying', 1),
  ('Milling',            2),
  ('Packing (Sack-line)', 2),
  ('Warehouse & Dispatch', 1),
  ('Office',             1);

-- paid minutes = (end - start) - break_minutes = 8 hours
INSERT INTO shifts (name, start_time, end_time, break_minutes) VALUES
  ('Day shift',   '07:00:00', '16:00:00', 60),
  ('Mid shift',   '10:00:00', '19:00:00', 60),
  ('Night shift', '22:00:00', '07:00:00', 60);

-- Leave credits per year (decided in the walkthrough).
-- Solo parent leave is 7 working days under RA 8972 / RA 11861.
-- Unpaid leave has no credit limit; each day is deducted in payroll.
INSERT INTO leave_types
  (code, name_en, name_tl, annual_days, accrual, is_paid, min_notice_days, late_filing_days,
   attachment_after_days, allow_half_day, convertible_on_exit, needs_replacement, sort_order) VALUES
  ('vacation',    'Vacation leave',    'Bakasyon (Vacation leave)',      7.00, 'monthly', 1, 3, 0, NULL, 1, 1, 1, 1),
  ('sick',        'Sick leave',        'Pagkakasakit (Sick leave)',      5.00, 'monthly', 1, 0, 7, 1.00, 1, 0, 1, 2),
  ('emergency',   'Emergency leave',   'Emergency leave',                3.00, 'monthly', 1, 0, 7, NULL, 1, 0, 1, 3),
  ('bereavement', 'Bereavement leave', 'Pagluluksa (Bereavement leave)', 3.00, 'annual',  1, 0, 7, NULL, 0, 0, 1, 4),
  ('paternity',   'Paternity leave',   'Paternity leave',                7.00, 'annual',  1, 0, 7, NULL, 0, 0, 1, 5),
  ('solo_parent', 'Solo parent leave', 'Leave ng solo parent',           7.00, 'annual',  1, 0, 7, NULL, 1, 0, 1, 6),
  ('maternity',   'Maternity leave',   'Maternity leave',              105.00, 'annual',  1, 0, 7, NULL, 0, 0, 0, 7),
  ('unpaid',      'Unpaid leave',      'Leave na walang bayad',          0.00, 'annual',  0, 0, 7, NULL, 1, 0, 1, 8);

-- Government tables (seeded from the published 2023-2025 schedules).
-- Owner must verify them against the official SSS, PhilHealth, Pag-IBIG
-- and BIR tables in Owner > Settings > Government rates before the first payroll.
INSERT INTO gov_rates (agency, effective_from, params, notes) VALUES
  ('sss', '2025-01-01',
   '{"ee_rate":0.05,"er_rate":0.10,"msc_min":5000,"msc_max":35000,"msc_step":500,"ec_low":10,"ec_high":30,"ec_threshold":15000}',
   'SSS 15% total (EE 5%, ER 10%), MSC 5,000-35,000'),
  ('philhealth', '2024-01-01',
   '{"rate":0.05,"ee_share":0.5,"floor":10000,"ceiling":100000}',
   'PhilHealth 5% premium, shared 50/50'),
  ('pagibig', '2024-02-01',
   '{"ee_rate":0.02,"ee_rate_low":0.01,"low_threshold":1500,"er_rate":0.02,"max_fund_salary":10000}',
   'Pag-IBIG 2%, maximum fund salary 10,000'),
  ('bir', '2023-01-01',
   '{"period":"semi-monthly","brackets":[{"over":0,"base":0,"rate":0},{"over":10417,"base":0,"rate":0.15},{"over":16667,"base":937.50,"rate":0.20},{"over":33333,"base":4270.70,"rate":0.25},{"over":83333,"base":16770.70,"rate":0.30},{"over":333333,"base":91770.70,"rate":0.35}]}',
   'TRAIN law withholding table, semi-monthly');

-- End of schema. Next step: tools/create-owner.php
