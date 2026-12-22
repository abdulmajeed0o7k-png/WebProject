-- MyFKLab, MySQL 8.0.16+ or XAMPP MariaDB 10.4+
CREATE DATABASE IF NOT EXISTS myfklab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE myfklab;

CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    university_id VARCHAR(20) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('STUDENT','FACULTY_STAFF','TECHNICAL_STAFF','LAB_ADMIN','SYSTEM_ADMIN') NOT NULL,
    account_status ENUM('PENDING','ACTIVE','REJECTED','DEACTIVATED') NOT NULL DEFAULT 'PENDING',
    phone VARCHAR(20),
    programme VARCHAR(100),
    emergency_contact VARCHAR(150),
    approved_at DATETIME,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    INDEX idx_users_status (account_status, created_at),
    CHECK (account_status <> 'ACTIVE' OR approved_at IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS borrowing_clearances (
    clearance_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    student_id_document VARCHAR(255) NOT NULL,
    enrolment_document VARCHAR(255) NOT NULL,
    status ENUM('PENDING','APPROVED','REJECTED','REVOKED') NOT NULL DEFAULT 'PENDING',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT UNSIGNED,
    reviewed_at DATETIME,
    review_note TEXT,
    CONSTRAINT fk_clearance_student FOREIGN KEY (student_id) REFERENCES users (user_id),
    CONSTRAINT fk_clearance_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (user_id),
    INDEX idx_clearance_latest (student_id, clearance_id),
    CHECK ((status = 'PENDING' AND reviewed_at IS NULL AND reviewed_by IS NULL)
        OR (status <> 'PENDING' AND reviewed_at IS NOT NULL AND reviewed_by IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS equipment_models (
    model_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_name VARCHAR(100) NOT NULL,
    category VARCHAR(50) NOT NULL,
    specifications TEXT NOT NULL,
    manufacturer VARCHAR(100),
    INDEX idx_equipment_model_category (category, model_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS labs (
    lab_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab_name VARCHAR(100) NOT NULL UNIQUE,
    location VARCHAR(150) NOT NULL,
    status ENUM('ACTIVE','ARCHIVED') NOT NULL DEFAULT 'ACTIVE'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS equipment (
    equipment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_id INT UNSIGNED NOT NULL,
    lab_id INT UNSIGNED NOT NULL,
    asset_tag VARCHAR(50) NOT NULL UNIQUE,
    serial_number VARCHAR(100) UNIQUE,
    owner VARCHAR(100) NOT NULL,
    service_status ENUM('SERVICEABLE','MAINTENANCE','MISSING','ARCHIVED') NOT NULL DEFAULT 'SERVICEABLE',
    approval_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
    approved_at DATETIME,
    qr_reference VARCHAR(64) UNIQUE,
    CONSTRAINT fk_equipment_model FOREIGN KEY (model_id) REFERENCES equipment_models (model_id),
    CONSTRAINT fk_equipment_lab FOREIGN KEY (lab_id) REFERENCES labs (lab_id),
    INDEX idx_equipment_availability (lab_id, approval_status, service_status),
    CHECK (approval_status <> 'APPROVED' OR (approved_at IS NOT NULL AND qr_reference IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_spaces (
    space_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab_id INT UNSIGNED NOT NULL,
    parent_room_id INT UNSIGNED,
    space_name VARCHAR(100) NOT NULL,
    space_type ENUM('ROOM','WORKSTATION') NOT NULL,
    parent_space_type ENUM('ROOM','WORKSTATION') NOT NULL DEFAULT 'ROOM',
    capacity SMALLINT UNSIGNED NOT NULL,
    status ENUM('ACTIVE','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
    UNIQUE (space_id, lab_id, space_type),
    UNIQUE (lab_id, space_name),
    CONSTRAINT fk_space_lab FOREIGN KEY (lab_id) REFERENCES labs (lab_id),
    CONSTRAINT fk_space_parent_room FOREIGN KEY (parent_room_id, lab_id, parent_space_type)
        REFERENCES lab_spaces (space_id, lab_id, space_type),
    CHECK (capacity > 0),
    CHECK (parent_space_type = 'ROOM'),
    CHECK ((space_type = 'ROOM' AND parent_room_id IS NULL)
        OR (space_type = 'WORKSTATION' AND parent_room_id IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_closures (
    closure_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    space_id INT UNSIGNED NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    reason VARCHAR(255) NOT NULL,
    status ENUM('ACTIVE','CANCELLED') NOT NULL DEFAULT 'ACTIVE',
    CONSTRAINT fk_closure_space FOREIGN KEY (space_id) REFERENCES lab_spaces (space_id),
    INDEX idx_closure_interval (space_id, status, start_at, end_at),
    CHECK (end_at > start_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_bookings (
    booking_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    space_id INT UNSIGNED NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    purpose VARCHAR(255) NOT NULL,
    status ENUM('CONFIRMED','CHECKED_IN','COMPLETED','CANCELLED') NOT NULL DEFAULT 'CONFIRMED',
    qr_reference VARCHAR(64) NOT NULL UNIQUE,
    check_in_at DATETIME,
    check_out_at DATETIME,
    cancellation_reason VARCHAR(255),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users (user_id),
    CONSTRAINT fk_booking_space FOREIGN KEY (space_id) REFERENCES lab_spaces (space_id),
    INDEX idx_booking_interval (space_id, status, start_at, end_at),
    INDEX idx_booking_user_date (user_id, start_at),
    CHECK (end_at > start_at),
    CHECK (check_out_at IS NULL OR (check_in_at IS NOT NULL AND check_out_at >= check_in_at)),
    CHECK (status <> 'CHECKED_IN' OR (check_in_at IS NOT NULL AND check_out_at IS NULL)),
    CHECK (status <> 'COMPLETED' OR check_out_at IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS borrowings (
    borrowing_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    requested_start_at DATETIME NOT NULL,
    requested_end_at DATETIME NOT NULL,
    purpose TEXT NOT NULL,
    status ENUM('CONFIRMED','ACTIVE','CLOSED','CANCELLED') NOT NULL DEFAULT 'CONFIRMED',
    qr_reference VARCHAR(64) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at DATETIME,
    CONSTRAINT fk_borrowing_student FOREIGN KEY (student_id) REFERENCES users (user_id),
    INDEX idx_borrowing_student_date (student_id, requested_start_at),
    CHECK (requested_end_at > requested_start_at),
    CHECK ((status = 'CANCELLED') = (cancelled_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS borrowing_items (
    borrowing_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    borrowing_id INT UNSIGNED NOT NULL,
    equipment_id INT UNSIGNED NOT NULL,
    pickup_at DATETIME,
    expected_return_at DATETIME,
    returned_at DATETIME,
    return_condition ENUM('GOOD','MINOR_DAMAGE','SEVERE_DAMAGE','MISSING'),
    inspection_note TEXT,
    CONSTRAINT fk_item_borrowing FOREIGN KEY (borrowing_id) REFERENCES borrowings (borrowing_id),
    CONSTRAINT fk_item_equipment FOREIGN KEY (equipment_id) REFERENCES equipment (equipment_id),
    UNIQUE (borrowing_id, equipment_id),
    INDEX idx_item_equipment (equipment_id, borrowing_id),
    CHECK ((pickup_at IS NULL AND expected_return_at IS NULL)
        OR (pickup_at IS NOT NULL AND expected_return_at IS NOT NULL AND expected_return_at > pickup_at)),
    CHECK (returned_at IS NULL OR (pickup_at IS NOT NULL AND returned_at >= pickup_at)),
    CHECK ((return_condition IS NULL AND returned_at IS NULL)
        OR (return_condition IS NOT NULL AND pickup_at IS NOT NULL
            AND ((return_condition = 'MISSING' AND returned_at IS NULL)
                OR (return_condition <> 'MISSING' AND returned_at IS NOT NULL))))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS violations (
    violation_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    borrowing_item_id INT UNSIGNED,
    violation_type ENUM('LATE_RETURN','POLICY_BREACH','DAMAGE_LOSS') NOT NULL,
    occurred_at DATETIME NOT NULL,
    description TEXT NOT NULL,
    status ENUM('OPEN','PENALIZED','DISMISSED') NOT NULL DEFAULT 'OPEN',
    source_reference VARCHAR(100) UNIQUE,
    UNIQUE (borrowing_item_id, violation_type),
    CONSTRAINT fk_violation_user FOREIGN KEY (user_id) REFERENCES users (user_id),
    CONSTRAINT fk_violation_item FOREIGN KEY (borrowing_item_id) REFERENCES borrowing_items (borrowing_item_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS penalties (
    penalty_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    violation_id INT UNSIGNED NOT NULL,
    issued_by INT UNSIGNED NOT NULL,
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fine_amount DECIMAL(10,2) NOT NULL,
    demerit_points SMALLINT UNSIGNED NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('ISSUED','PAID','VOID') NOT NULL DEFAULT 'ISSUED',
    qr_reference VARCHAR(64) NOT NULL UNIQUE,
    payment_receipt VARCHAR(100) UNIQUE,
    paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    paid_at DATETIME,
    void_reason TEXT,
    voided_at DATETIME,
    -- One ISSUED or PAID penalty per incident; voided penalties stay as history (see migration 002).
    active_violation_id INT UNSIGNED AS (IF(status <> 'VOID', violation_id, NULL)) STORED,
    UNIQUE INDEX uq_penalty_active_violation (active_violation_id),
    INDEX idx_penalty_violation (violation_id),
    CONSTRAINT fk_penalty_violation FOREIGN KEY (violation_id) REFERENCES violations (violation_id),
    CONSTRAINT fk_penalty_issuer FOREIGN KEY (issued_by) REFERENCES users (user_id),
    INDEX idx_penalty_issued (issued_at),
    CHECK (fine_amount >= 0 AND due_date >= DATE(issued_at)),
    CHECK (demerit_points IN (10, 15, 20)),
    CHECK ((payment_receipt IS NULL AND paid_at IS NULL AND paid_amount = 0)
        OR (payment_receipt IS NOT NULL AND paid_at IS NOT NULL AND paid_amount = fine_amount)),
    CHECK (status <> 'PAID' OR payment_receipt IS NOT NULL),
    CHECK (status <> 'ISSUED' OR payment_receipt IS NULL),
    CHECK (status <> 'VOID' OR (void_reason IS NOT NULL AND voided_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS restrictions (
    restriction_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    restriction_type ENUM('WARNING','BORROWING','BORROWING_AND_BOOKING','FACULTY_REVIEW','ALL_LAB') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE,
    status ENUM('ACTIVE','LIFTED','EXPIRED') NOT NULL DEFAULT 'ACTIVE',
    reason TEXT,
    CONSTRAINT fk_restriction_user FOREIGN KEY (user_id) REFERENCES users (user_id),
    INDEX idx_restrictions_effective (user_id, status, start_date, end_date),
    CHECK (end_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    audit_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED,
    table_name VARCHAR(50) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    action VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_actor FOREIGN KEY (user_id) REFERENCES users (user_id),
    INDEX idx_audit_record (table_name, record_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_throttles (
    subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    time_bucket BIGINT UNSIGNED NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (subject_hash, time_bucket),
    INDEX idx_login_bucket (time_bucket)
) ENGINE=InnoDB;
