-- IT 107 disposable fixture. Import once into a server without gym_it107_submission.
-- Stop on the first SQL error. All identities and events are fictional.
CREATE DATABASE gym_it107_submission
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gym_it107_submission;
SET time_zone = '+08:00';

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_number VARCHAR(9) NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50) NULL,
    family_name VARCHAR(50) NOT NULL,
    name_extension VARCHAR(50) NULL,
    birthdate DATE NOT NULL,
    age TINYINT UNSIGNED NOT NULL,
    purok_street VARCHAR(50) NOT NULL,
    barangay VARCHAR(50) NOT NULL,
    municipality_city VARCHAR(50) NOT NULL,
    province VARCHAR(50) NOT NULL,
    country VARCHAR(50) NOT NULL,
    zip_code VARCHAR(4) NOT NULL,
    email VARCHAR(100) NOT NULL,
    username VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    emergency_contact VARCHAR(11) NOT NULL,
    fitness_goal ENUM('Weight Loss', 'Muscle Gain', 'Endurance', 'General Fitness') NULL DEFAULT NULL,
    membership_plan ENUM('Monthly', 'Quarterly', 'Annual') NULL DEFAULT NULL,
    preferred_start_date DATE NULL DEFAULT NULL,
    privacy_consent_at DATETIME NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    failed_login_count INT UNSIGNED NOT NULL DEFAULT 0,
    lockout_until DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_id_number (id_number),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB;

CREATE TABLE security_answers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    question_number TINYINT UNSIGNED NOT NULL,
    answer_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_answer_user_question (user_id, question_number),
    CONSTRAINT fk_answers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE otps (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    username_typed VARCHAR(20) NULL,
    purpose ENUM('register', 'login', 'reset') NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    resend_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    resend_window_started_at DATETIME NULL,
    last_sent_at DATETIME NULL,
    consumed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_otps_lookup (purpose, expires_at),
    CONSTRAINT fk_otps_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE password_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_password_history_user (user_id, created_at),
    CONSTRAINT fk_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ip_blocks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address VARCHAR(45) NOT NULL,
    blocked_until DATETIME NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ip_active (ip_address, blocked_until),
    INDEX idx_ip_blocks_lookup (ip_address, blocked_until)
) ENGINE=InnoDB;

CREATE TABLE login_failures (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address VARCHAR(45) NOT NULL,
    username_typed VARCHAR(20) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_login_failures_ip_time (ip_address, created_at),
    INDEX idx_login_failures_user_time (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE activity_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_type VARCHAR(50) NOT NULL,
    username_typed VARCHAR(20) NULL,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(500) NULL,
    details VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_activity_event_time (event_type, created_at),
    INDEX idx_activity_username_time (username_typed, created_at),
    INDEX idx_activity_ip_time (ip_address, created_at)
) ENGINE=InnoDB;

CREATE TABLE security_flags (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pattern_type VARCHAR(100) NOT NULL,
    target VARCHAR(255) NOT NULL,
    flag_date DATE NOT NULL,
    details VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_security_flag_day (pattern_type, target, flag_date)
) ENGINE=InnoDB;

CREATE TABLE time_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slot_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_slots_date (slot_date, active)
) ENGINE=InnoDB;

CREATE TABLE blocked_dates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    blocked_date DATE NOT NULL,
    reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blocked_dates (blocked_date)
) ENGINE=InnoDB;

CREATE TABLE reservations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    slot_id BIGINT UNSIGNED NOT NULL,
    group_name VARCHAR(100) NULL,
    status ENUM('confirmed', 'cancelled', 'pending', 'cancellation_requested') NOT NULL DEFAULT 'pending',
    cancellation_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at DATETIME NULL,
    PRIMARY KEY (id),
    INDEX idx_reservations_slot_status (slot_id, status),
    INDEX idx_reservations_user (user_id, status),
    CONSTRAINT fk_reservation_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_reservation_slot FOREIGN KEY (slot_id) REFERENCES time_slots(id)
) ENGINE=InnoDB;


START TRANSACTION;
INSERT INTO users (id,id_number,first_name,family_name,birthdate,age,purok_street,barangay,municipality_city,province,country,zip_code,email,username,password_hash,emergency_contact,fitness_goal,membership_plan,preferred_start_date,privacy_consent_at,role,email_verified) VALUES
(1, '9900-0001', 'Ana', 'Reyes', '2000-01-01', TIMESTAMPDIFF(YEAR,'2000-01-01',CURDATE()), 'Demo Street', 'Centro', 'Manila', 'Rizal', 'Philippines', '1000', 'labana26@example.test', 'LabAna26', '$2y$10$n8zoukk5M57F9.0XV4lPoeOCBsiJUwJal7B3jtTN6djU.Fasr/gwS', '09000000001', 'General Fitness', 'Monthly', CURDATE(), NOW(), 'user', 1),
(2, '9900-0002', 'Ben', 'Diaz', '2000-01-01', TIMESTAMPDIFF(YEAR,'2000-01-01',CURDATE()), 'Demo Street', 'Centro', 'Manila', 'Rizal', 'Philippines', '1000', 'labben26@example.test', 'LabBen26', '$2y$10$YcPozKQu.Pdb0r5D5RSBsO4/jTNCU2BtJCEWSggY.GVUacCvjOiaK', '09000000002', 'General Fitness', 'Monthly', CURDATE(), NOW(), 'user', 1),
(3, '9900-0003', 'Cara', 'Lim', '2000-01-01', TIMESTAMPDIFF(YEAR,'2000-01-01',CURDATE()), 'Demo Street', 'Centro', 'Manila', 'Rizal', 'Philippines', '1000', 'labcara26@example.test', 'LabCara26', '$2y$10$oiCjMp1vtXwAh9hCckyXwOM4f7bxR9YqJ3AWcLe2fCStHTyl.7Ygq', '09000000003', 'General Fitness', 'Monthly', CURDATE(), NOW(), 'user', 1),
(4, '9900-0004', 'Dan', 'Cruz', '2000-01-01', TIMESTAMPDIFF(YEAR,'2000-01-01',CURDATE()), 'Demo Street', 'Centro', 'Manila', 'Rizal', 'Philippines', '1000', 'labdan26@example.test', 'LabDan26', '$2y$10$kHu4a4e0.KEzXgU0sz6GQOvjhPdI7e4VJIYOjttAhC0sgsh/Vp8ce', '09000000004', 'General Fitness', 'Monthly', CURDATE(), NOW(), 'user', 1),
(5, '9900-0005', 'Eva', 'Luna', '2000-01-01', TIMESTAMPDIFF(YEAR,'2000-01-01',CURDATE()), 'Demo Street', 'Centro', 'Manila', 'Rizal', 'Philippines', '1000', 'labadmin26@example.test', 'LabAdmin26', '$2y$10$7gU.EsNE4.WDg3fWkMyMQ.4QAi/bNoJh6NZC3NdRPtTlc98Il5aim', '09000000005', 'General Fitness', 'Monthly', CURDATE(), NOW(), 'admin', 1);
INSERT INTO security_answers (user_id,question_number,answer_hash) VALUES
(1, 1, '$2y$10$DZLDg.ZGmM.MCn4JM.rPn.UUEPU35FqqpJkCovO/IvyNTc9MuvRXq'),
(1, 2, '$2y$10$8IZYxxkL3h9rcn22OF/afuAvqiBp17/O9cu67OW0RgxjR3coNPNzC'),
(1, 3, '$2y$10$Ci4fH/lqL5ri1qq8z4ZAZOJfPcU5LzYbDrwGIxwFMQU8OCbYS64OW'),
(2, 1, '$2y$10$jE6u2hExzT7ttRQTFOAfE.krWXX14vZyINvRoUDM/3XpO9cZ0UOLq'),
(2, 2, '$2y$10$/Ve/xwj.IrkXbopNV.Y6IuQfqI44eTzhExdWilrGrdBWyRf/r4fxy'),
(2, 3, '$2y$10$UXrHZWItl8bjqREyLzXUBOsvmJYr2b3jKDIsc.yqLBRYy8Tzi.28i'),
(3, 1, '$2y$10$0LlCOMHKPi3l5nVbYxXKBew6R5reOpHK1iXXA1OBLMoI61RS1211C'),
(3, 2, '$2y$10$wrv59JcsdlKbF.RfTAiA7unPm/FH5JRkCOxSIVTaRnjjUG9Ryfpum'),
(3, 3, '$2y$10$xfWnsyWJqy3pCYd7wZCmFeghPhvaFwgm09ND7xFeS7xp8mpwasC66'),
(4, 1, '$2y$10$VTg8Mn92b79wrSoFRGYDRO3L1GVqeupsZyXpTJOAbDRNfHhjoGsaS'),
(4, 2, '$2y$10$EWbHMW1DH8y7j.T76g6hgOyzol/4kNBGROb3r1iFd2y7hzk6WP7yi'),
(4, 3, '$2y$10$saJtzc5Liit6WIkhrADVXuXC9GYMO9/AavbGl2ct37ufS03lU2OUa'),
(5, 1, '$2y$10$tDcZXSEiRwYOY076JE7oGuweGfVNQ8Bmi1EbgYfu284NypHUjvkT.'),
(5, 2, '$2y$10$q.j4stQH0r17X8ljxqlNOufR7Hq1KiYS3MLOUGnsatwmB8Ntj2IQa'),
(5, 3, '$2y$10$z0Cenas22qX.afdsRvNjLey8JmxHyI4GkBk.4C5V1gRrkubYcKNri');
INSERT INTO password_history (user_id, password_hash) SELECT id,password_hash FROM users;
INSERT INTO time_slots (id,slot_date,start_time,end_time,capacity) VALUES
(1,CURDATE()+INTERVAL 1 DAY,'08:00','09:00',1),
(2,CURDATE()+INTERVAL 1 DAY,'10:00','11:00',1),
(3,CURDATE()+INTERVAL 1 DAY,'14:00','15:00',1),
(4,CURDATE()+INTERVAL 2 DAY,'08:00','09:00',1),
(5,CURDATE()-INTERVAL 1 DAY,'09:00','10:00',1);
INSERT INTO reservations (user_id,slot_id,group_name,status,created_at,cancelled_at) VALUES
(1,1,'Campus Basketball Club','confirmed',NOW(),NULL),(2,2,'Student Council','confirmed',NOW(),NULL),
(3,4,'Volleyball Club','cancelled',NOW()-INTERVAL 1 HOUR,NOW()),(4,5,'Campus Athletics','confirmed',NOW()-INTERVAL 2 DAY,NULL);
-- Synthetic evidence for all four monitor rules. Times are relative to import.
INSERT INTO activity_log (event_type,username_typed,user_id,ip_address,details,created_at) VALUES
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 60 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 61 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 62 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 63 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 64 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 65 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 66 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 67 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 68 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.1','Demo failure',NOW()-INTERVAL 69 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.2','Demo failure',NOW()-INTERVAL 70 MINUTE),
('LOGIN_FAILED','LabBen26',2,'192.0.2.3','Demo failure',NOW()-INTERVAL 71 MINUTE),
('OTP_FAILED','LabCara26',3,'192.0.2.10','Demo OTP check',NOW()-INTERVAL 10 MINUTE),
('OTP_FAILED','LabCara26',3,'192.0.2.10','Demo OTP check',NOW()-INTERVAL 11 MINUTE),
('OTP_FAILED','LabCara26',3,'192.0.2.10','Demo OTP check',NOW()-INTERVAL 12 MINUTE),
('OTP_FAILED','LabCara26',3,'192.0.2.10','Demo OTP check',NOW()-INTERVAL 13 MINUTE),
('OTP_FAILED','LabCara26',3,'192.0.2.10','Demo OTP check',NOW()-INTERVAL 14 MINUTE),
('LOGIN_SUCCESS','LabDan26',4,'192.0.2.20','Demo overnight log-in',IF(TIME(NOW()) >= '01:00:00',TIMESTAMP(CURDATE(),'01:00:00'),TIMESTAMP(CURDATE()-INTERVAL 1 DAY,'01:00:00')));
-- Historical, inactive fixtures leave new challenges and live monitor findings available.
INSERT INTO otps (user_id,purpose,code_hash,created_at,expires_at,consumed_at) VALUES
(1,'login','$2y$10$Ih8dDxy7F1okm/MjngBJ.uceb0VLFQMeFZt9xbLY000A1EhD5iD82',NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 2 DAY+INTERVAL 5 MINUTE,NOW()-INTERVAL 2 DAY+INTERVAL 1 MINUTE),
(2,'login','$2y$10$Mo/kvrbQ5lqibH1VNg28pu7I.O4XmWMgtXN/Xr2ukHlM2EOD9FDKK',NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 2 DAY+INTERVAL 5 MINUTE,NOW()-INTERVAL 2 DAY+INTERVAL 1 MINUTE),
(3,'login','$2y$10$s8lSQIdmO7ldgKtqNrexhOsjo9FR8uHlrNZhdmgHDU.7LARKE0mK.',NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 2 DAY+INTERVAL 5 MINUTE,NOW()-INTERVAL 2 DAY+INTERVAL 1 MINUTE),
(4,'login','$2y$10$TFjaRpVf/YpKmN0744DAOOko7cV3BDPA.2bzNBL1hvmfQtmoHBBhq',NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 2 DAY+INTERVAL 5 MINUTE,NOW()-INTERVAL 2 DAY+INTERVAL 1 MINUTE),
(5,'login','$2y$10$1rEEqrAPagSuW.yQDGndfe42y4q9jRafrvAd0KKr.GKlCydbtEqHe',NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 2 DAY+INTERVAL 5 MINUTE,NOW()-INTERVAL 2 DAY+INTERVAL 1 MINUTE);
INSERT INTO login_failures (ip_address,username_typed,user_id,created_at)
SELECT CONCAT('192.0.2.', 100+id),username,id,NOW()-INTERVAL 3 DAY FROM users;
INSERT INTO ip_blocks (ip_address,blocked_until,reason,created_at)
SELECT ip_address,created_at+INTERVAL 10 MINUTE,'Historical classroom fixture',created_at FROM login_failures;
INSERT INTO security_flags (pattern_type,target,flag_date,details,created_at)
SELECT 'IP_OVER_THRESHOLD',ip_address,DATE(created_at),'Archived classroom finding',created_at FROM login_failures;
INSERT INTO blocked_dates (blocked_date,reason)
SELECT CURDATE()-INTERVAL (10+id) DAY,'Historical maintenance' FROM users;
INSERT INTO reservations (user_id,slot_id,group_name,status,cancelled_at)
VALUES (5,5,'Historical group','cancelled',NOW()-INTERVAL 2 DAY);
COMMIT;
