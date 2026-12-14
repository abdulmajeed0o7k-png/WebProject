-- Brings a myfklab database created from an earlier schema draft up to database/schema.sql.
-- Additive only: no table, column or row is removed. Safe to run more than once.
-- Back up first: mysqldump -u root myfklab > myfklab-backup.sql
-- Run: mysql -u root myfklab < database/migrations/001_align_older_databases.sql

SET NAMES utf8mb4;

-- Character set and collation used by schema.sql.
ALTER DATABASE myfklab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;
ALTER TABLE users CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE borrowing_clearances CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE equipment_models CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE labs CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE equipment CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE lab_spaces CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE lab_closures CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE lab_bookings CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE borrowings CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE borrowing_items CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE violations CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE penalties CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE restrictions CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE audit_logs CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- login_throttles keeps its ASCII hash column; only the table default changes.
ALTER TABLE login_throttles DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 1;

-- Clearance reviewer. Earlier reviewed rows get the first Lab Technical Staff account as reviewer.
ALTER TABLE borrowing_clearances ADD COLUMN IF NOT EXISTS reviewed_by INT UNSIGNED AFTER submitted_at;
UPDATE borrowing_clearances SET reviewed_by = (SELECT MIN(user_id) FROM users WHERE role = 'TECHNICAL_STAFF')
    WHERE status <> 'PENDING' AND reviewed_by IS NULL;
UPDATE borrowing_clearances SET reviewed_at = submitted_at WHERE status <> 'PENDING' AND reviewed_at IS NULL;
ALTER TABLE borrowing_clearances
    ADD CONSTRAINT fk_clearance_reviewer FOREIGN KEY IF NOT EXISTS (reviewed_by) REFERENCES users (user_id),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK ((status = 'PENDING' AND reviewed_at IS NULL AND reviewed_by IS NULL)
        OR (status <> 'PENDING' AND reviewed_at IS NOT NULL AND reviewed_by IS NOT NULL));

-- Workstations belong to their lab's room.
ALTER TABLE lab_spaces
    ADD COLUMN IF NOT EXISTS parent_room_id INT UNSIGNED AFTER lab_id,
    ADD COLUMN IF NOT EXISTS parent_space_type ENUM('ROOM','WORKSTATION') NOT NULL DEFAULT 'ROOM' AFTER space_type;
UPDATE lab_spaces ws JOIN lab_spaces room ON room.lab_id = ws.lab_id AND room.space_type = 'ROOM'
    SET ws.parent_room_id = room.space_id
    WHERE ws.space_type = 'WORKSTATION' AND ws.parent_room_id IS NULL;
-- The composite key must exist before the self-referencing foreign key can use it.
ALTER TABLE lab_spaces ADD UNIQUE KEY IF NOT EXISTS space_id (space_id, lab_id, space_type);
ALTER TABLE lab_spaces
    ADD CONSTRAINT fk_space_parent_room FOREIGN KEY IF NOT EXISTS (parent_room_id, lab_id, parent_space_type)
        REFERENCES lab_spaces (space_id, lab_id, space_type),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (capacity > 0),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_2 CHECK (parent_space_type = 'ROOM'),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_3 CHECK ((space_type = 'ROOM' AND parent_room_id IS NULL)
        OR (space_type = 'WORKSTATION' AND parent_room_id IS NOT NULL));

-- Booking cancellation reasons and creation time.
ALTER TABLE lab_bookings
    ADD COLUMN IF NOT EXISTS cancellation_reason VARCHAR(255) AFTER check_out_at,
    ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER cancellation_reason,
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (end_at > start_at),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_2 CHECK (check_out_at IS NULL OR (check_in_at IS NOT NULL AND check_out_at >= check_in_at)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_3 CHECK (status <> 'CHECKED_IN' OR (check_in_at IS NOT NULL AND check_out_at IS NULL)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_4 CHECK (status <> 'COMPLETED' OR check_out_at IS NOT NULL);

-- Remaining data rules from schema.sql.
ALTER TABLE users
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (account_status <> 'ACTIVE' OR approved_at IS NOT NULL);
ALTER TABLE equipment
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (approval_status <> 'APPROVED' OR (approved_at IS NOT NULL AND qr_reference IS NOT NULL));
ALTER TABLE lab_closures
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (end_at > start_at);
ALTER TABLE borrowings
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (requested_end_at > requested_start_at),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_2 CHECK ((status = 'CANCELLED') = (cancelled_at IS NOT NULL));
ALTER TABLE borrowing_items
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK ((pickup_at IS NULL AND expected_return_at IS NULL)
        OR (pickup_at IS NOT NULL AND expected_return_at IS NOT NULL AND expected_return_at > pickup_at)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_2 CHECK (returned_at IS NULL OR (pickup_at IS NOT NULL AND returned_at >= pickup_at)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_3 CHECK ((return_condition IS NULL AND returned_at IS NULL)
        OR (return_condition IS NOT NULL AND pickup_at IS NOT NULL
            AND ((return_condition = 'MISSING' AND returned_at IS NULL) OR (return_condition <> 'MISSING' AND returned_at IS NOT NULL))));
ALTER TABLE penalties
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (fine_amount >= 0 AND due_date >= CAST(issued_at AS DATE)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_2 CHECK (demerit_points IN (10, 15, 20)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_3 CHECK ((payment_receipt IS NULL AND paid_at IS NULL AND paid_amount = 0)
        OR (payment_receipt IS NOT NULL AND paid_at IS NOT NULL AND paid_amount = fine_amount)),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_4 CHECK (status <> 'PAID' OR payment_receipt IS NOT NULL),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_5 CHECK (status <> 'ISSUED' OR payment_receipt IS NULL),
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_6 CHECK (status <> 'VOID' OR (void_reason IS NOT NULL AND voided_at IS NOT NULL));
ALTER TABLE restrictions
    ADD CONSTRAINT IF NOT EXISTS CONSTRAINT_1 CHECK (end_date IS NULL OR end_date >= start_date);
