-- Run as the DBA for a dedicated, newly created web account. Match DB_USER and host in private config.
-- Existing global, database-wide or role grants must first be reviewed with SHOW GRANTS.
-- MySQL privileges add together. Table grants cannot undo a broader grant.
GRANT SELECT, INSERT (id_number, first_name, middle_name, family_name, name_extension, birthdate, age,
    purok_street, barangay, municipality_city, province, country, zip_code, email, username, password_hash,
    emergency_contact, fitness_goal, membership_plan, preferred_start_date, health_notes_encrypted,
    health_notes_iv, health_notes_tag, privacy_consent_at, email_verified),
    UPDATE (password_hash, failed_login_count, lockout_until)
    ON gym_reservation.users TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.security_answers TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON gym_reservation.otps TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.activity_log TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.security_flags TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.password_history TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.ip_blocks TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT ON gym_reservation.login_failures TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON gym_reservation.time_slots TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON gym_reservation.reservations TO 'gym_app'@'127.0.0.1';
GRANT SELECT, INSERT, DELETE ON gym_reservation.blocked_dates TO 'gym_app'@'127.0.0.1';
SHOW GRANTS FOR 'gym_app'@'127.0.0.1';
