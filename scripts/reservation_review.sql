-- Keep each completed cancellation as history when the organizer requests the slot again.
ALTER TABLE reservations
    MODIFY status ENUM('confirmed', 'cancelled', 'pending', 'cancellation_requested') NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS cancellation_reason VARCHAR(500) NULL,
    DROP INDEX IF EXISTS uq_user_slot;
