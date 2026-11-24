CREATE DATABASE IF NOT EXISTS gym_reservation
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gym_reservation;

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
    fitness_goal ENUM('Weight Loss', 'Muscle Gain', 'Endurance', 'General Fitness') NOT NULL,
    membership_plan ENUM('Monthly', 'Quarterly', 'Annual') NOT NULL,
    preferred_start_date DATE NOT NULL,
    health_notes_encrypted TEXT NULL,
    health_notes_iv VARCHAR(24) NULL,
    health_notes_tag VARCHAR(32) NULL,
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
    status ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_slot (user_id, slot_id),
    INDEX idx_reservations_slot_status (slot_id, status),
    INDEX idx_reservations_user (user_id, status),
    CONSTRAINT fk_reservation_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_reservation_slot FOREIGN KEY (slot_id) REFERENCES time_slots(id)
) ENGINE=InnoDB;

-- For the web account permissions, see scripts/app_grants.sql.
