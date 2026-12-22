-- Lets authorised staff correct a wrongly issued penalty: void it, then issue a replacement for the same incident.
-- Before: penalties.violation_id was UNIQUE, so the voided record blocked any replacement penalty.
-- After: an incident may keep any number of VOID penalties as history, but at most one ISSUED or PAID penalty.
-- That rule is enforced by a unique index on a generated column that is NULL for VOID rows.
-- Additive only: no row is changed or removed. Safe to run more than once (MariaDB 10.4+, as XAMPP ships).
-- Back up first: mysqldump -u root myfklab > myfklab-backup.sql
-- Run: mysql -u root myfklab < database/migrations/002_allow_penalty_reissue.sql

ALTER TABLE penalties ADD COLUMN IF NOT EXISTS active_violation_id INT UNSIGNED
    AS (IF(status <> 'VOID', violation_id, NULL)) STORED;
ALTER TABLE penalties ADD UNIQUE INDEX IF NOT EXISTS uq_penalty_active_violation (active_violation_id);
-- The foreign key keeps a plain index on violation_id once the old unique index is removed.
ALTER TABLE penalties ADD INDEX IF NOT EXISTS idx_penalty_violation (violation_id);
ALTER TABLE penalties DROP INDEX IF EXISTS violation_id;
