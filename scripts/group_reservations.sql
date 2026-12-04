-- Apply once to an existing installation before deploying the group booking form.
ALTER TABLE users
    MODIFY fitness_goal ENUM('Weight Loss', 'Muscle Gain', 'Endurance', 'General Fitness') NULL DEFAULT NULL,
    MODIFY membership_plan ENUM('Monthly', 'Quarterly', 'Annual') NULL DEFAULT NULL,
    MODIFY preferred_start_date DATE NULL DEFAULT NULL;
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS group_name VARCHAR(100) NULL;
