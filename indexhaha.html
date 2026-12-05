-- 1. Database Setup
CREATE DATABASE IF NOT EXISTS mutya1;
USE mutya1;

-- 2. Users Table
DROP TABLE IF EXISTS users;
CREATE TABLE users (
  id int NOT NULL AUTO_INCREMENT,
  username varchar(50) NOT NULL,
  email varchar(100) NOT NULL,
  phone varchar(20) DEFAULT NULL,
  password varchar(255) NOT NULL,
  role enum('admin','hr','employee') NOT NULL DEFAULT 'employee',
  status enum('pending', 'approved') DEFAULT 'pending',
  otp varchar(6) DEFAULT NULL,
  otp_expires_at datetime DEFAULT NULL,
  is_verified tinyint(1) DEFAULT '1', -- Ginawang 1 para auto-verified ang default accounts
  is_active tinyint(1) DEFAULT '1',   -- Ginawang 1 para active agad
  profile_image varchar(255) DEFAULT 'default_pfp.svg',
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY username (username),
  UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Attendance Table
DROP TABLE IF EXISTS attendance;
CREATE TABLE attendance (
  id int NOT NULL AUTO_INCREMENT,
  user_id int NOT NULL,
  log_date date NOT NULL,
  time_in datetime DEFAULT NULL,
  lunch_out datetime DEFAULT NULL,
  lunch_in datetime DEFAULT NULL,
  time_out datetime DEFAULT NULL,
  status enum('Present','Late','Incomplete') DEFAULT 'Present',
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT attendance_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Leave Requests Table
DROP TABLE IF EXISTS leave_requests;
CREATE TABLE leave_requests (
  id int NOT NULL AUTO_INCREMENT,
  user_id int NOT NULL,
  leave_type enum('sick','vacation','emergency','maternity') NOT NULL,
  start_date date NOT NULL,
  end_date date NOT NULL,
  reason text NOT NULL,
  attachment varchar(255) DEFAULT NULL,
  status enum('pending','approved','rejected') DEFAULT 'pending',
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT leave_requests_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Notifications Table
DROP TABLE IF EXISTS notifications;
CREATE TABLE notifications (
  id int NOT NULL AUTO_INCREMENT,
  user_id int NOT NULL,
  message text NOT NULL,
  is_read tinyint(1) DEFAULT '0',
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT notifications_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Payroll Table
DROP TABLE IF EXISTS payroll;
CREATE TABLE payroll (
  id int NOT NULL AUTO_INCREMENT,
  user_id int DEFAULT NULL,
  basic_pay decimal(10,2) DEFAULT '0.00',
  adjustments decimal(10,2) DEFAULT '0.00',
  net_payable decimal(10,2) DEFAULT '0.00',
  status enum('Verified','Pending','Finalized') DEFAULT 'Pending',
  period_start date DEFAULT NULL,
  period_end date DEFAULT NULL,
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT payroll_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Schedules Table
DROP TABLE IF EXISTS schedules;
CREATE TABLE schedules (
  id int NOT NULL AUTO_INCREMENT,
  user_id int DEFAULT NULL,
  schedule_date date NOT NULL,
  shift_time varchar(50) NOT NULL,
  shift_type varchar(50) DEFAULT 'Standard',
  station varchar(100) DEFAULT 'Unassigned',
  status enum('On-Duty','Off-Duty','Standby') DEFAULT 'Off-Duty',
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY user_id (user_id),
  CONSTRAINT schedules_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. System Settings Table
DROP TABLE IF EXISTS system_settings;
CREATE TABLE system_settings (
  id int NOT NULL AUTO_INCREMENT,
  setting_key varchar(50) NOT NULL,
  setting_value varchar(255) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY setting_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

---
-- INSERT DATA (Updated for immediate login access)
---

-- Siniguro natin na ang is_verified=1 at is_active=1 para hindi ma-block ng logic mo
INSERT INTO users (id, username, email, phone, password, role, status, is_verified, is_active, profile_image) VALUES 
(1, 'Alex Polintan', 'admin@gmail.com', '09171112222', '$2y$10$uQM5CTOFNQWYlV0RjJhsB.wt6.cFbnMQCcAThMomixqAr5HjNjRU6', 'admin', 'approved', 1, 1, 'michael.jpg'),
(2, 'Erica Franco', 'hr@gmail.com', '09173334444', '$2y$10$uQM5CTOFNQWYlV0RjJhsB.wt6.cFbnMQCcAThMomixqAr5HjNjRU6', 'hr', 'approved', 1, 1, 'Erica.jpg'),
(3, 'Tristan Bautista', 'employee1@gmail.com', '09175556666', '$2y$10$uQM5CTOFNQWYlV0RjJhsB.wt6.cFbnMQCcAThMomixqAr5HjNjRU6', 'employee', 'approved', 1, 1, 'Kalbo.jpg'),
(4, 'Lorenz Dela Torre', 'employee2@gmail.com', '09177778888', '$2y$10$uQM5CTOFNQWYlV0RjJhsB.wt6.cFbnMQCcAThMomixqAr5HjNjRU6', 'employee', 'approved', 1, 1, 'Lorenz.jpg'),
(5, 'Symond Castillo', 'monmonxd1545@gmail.com', NULL, '$2y$10$P2HxuBY7hNlvrTG4cAl8o.pcrvfXYQTwC87qhhy1naaKtF9yq3VS6', 'employee', 'approved', 1, 1, 'user_5_1775789515.jpg');

INSERT INTO system_settings (setting_key, setting_value) VALUES ('salary_daily_cap', '500');

SELECT * FROM users;