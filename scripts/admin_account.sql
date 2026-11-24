-- Direct administrator provisioning. Run in a private DBA session.
-- Supply real profile values and an email that can receive OTPs in the session variables below.
-- Set @password_hash using PHP password_hash on a strong password.
-- Set @answer1_hash, @answer2_hash, @answer3_hash using password_hash on lowercased, trimmed answers.
-- Set @q1, @q2, @q3 to three different question IDs (1-8) from settings.php.
-- Use a SQL client that stops on error. Roll back the transaction if any statement fails.
USE gym_reservation;
START TRANSACTION;
INSERT INTO users
    (id_number, first_name, family_name, birthdate, age, purok_street, barangay, municipality_city,
     province, country, zip_code, email, username, password_hash, emergency_contact, fitness_goal,
     membership_plan, preferred_start_date, privacy_consent_at, role, email_verified)
VALUES
    (@id_number, @first_name, @family_name, @birthdate, TIMESTAMPDIFF(YEAR, @birthdate, CURDATE()),
     @street, @barangay, @city, @province, @country, @zip, LOWER(@email), @username, @password_hash,
     @contact, @goal, @plan, CURDATE(), @consent_at, 'admin', 1);
SET @admin_id = LAST_INSERT_ID();
INSERT INTO security_answers (user_id, question_number, answer_hash) VALUES
    (@admin_id, @q1, @answer1_hash), (@admin_id, @q2, @answer2_hash), (@admin_id, @q3, @answer3_hash);
INSERT INTO password_history (user_id, password_hash) VALUES (@admin_id, @password_hash);
COMMIT;
