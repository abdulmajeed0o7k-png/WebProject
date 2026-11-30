-- Optional fictional demonstration records. Import once into an empty MyFKLab schema.
USE myfklab;
SET time_zone = '+08:00';
START TRANSACTION;

SET @demo_password = '$2y$10$yxl57x3TTgV59y1ApIeSguLf7XMf0GvBT7kIUR1g8br/ysm22ryIK';
SET @today = CURDATE();
SET @tomorrow = TIMESTAMP(DATE_ADD(@today, INTERVAL 1 DAY), '10:00:00');
SET @next_week = TIMESTAMP(DATE_ADD(@today, INTERVAL 6 DAY), '14:00:00');
SET @yesterday = TIMESTAMP(DATE_SUB(@today, INTERVAL 1 DAY), '09:00:00');
SET @last_week = TIMESTAMP(DATE_SUB(@today, INTERVAL 8 DAY), '10:00:00');

INSERT INTO users (user_id, university_id, full_name, email, password_hash, role, account_status, programme, approved_at) VALUES
(101, 'CB24001', 'Ahmad Rahman', 'ahmad@example.test', @demo_password, 'STUDENT', 'ACTIVE', 'Software Engineering', @last_week),
(102, 'CB24002', 'Ali Hassan', 'ali@example.test', @demo_password, 'STUDENT', 'PENDING', 'Software Engineering', NULL),
(103, 'CB24003', 'Sara Aziz', 'sara@example.test', @demo_password, 'STUDENT', 'REJECTED', NULL, NULL),
(104, 'CB24004', 'Danish Hamid', 'danish@example.test', @demo_password, 'STUDENT', 'DEACTIVATED', NULL, @last_week),
(201, 'FKST001', 'Nur Aisyah', 'technical@example.test', @demo_password, 'TECHNICAL_STAFF', 'ACTIVE', NULL, @last_week),
(202, 'FKFC001', 'Dr. Farah Idris', 'faculty@example.test', @demo_password, 'FACULTY_STAFF', 'ACTIVE', NULL, @last_week),
(203, 'FKLAB001', 'Rizal Ismail', 'labadmin@example.test', @demo_password, 'LAB_ADMIN', 'ACTIVE', NULL, @last_week),
(204, 'FKADM001', 'Mariam Zain', 'admin@example.test', @demo_password, 'SYSTEM_ADMIN', 'ACTIVE', NULL, @last_week);

INSERT INTO borrowing_clearances (clearance_id, student_id, student_id_document, enrolment_document, status, submitted_at, reviewed_by, reviewed_at, review_note)
VALUES (301, 101, 'demo/id-card.pdf', 'demo/enrolment.pdf', 'APPROVED', @last_week, 201, @yesterday, 'Fictional demo verification.');

INSERT INTO labs (lab_id, lab_name, location) VALUES
(601, 'Networking Lab', 'FK Building · Level 1'),
(602, 'IoT and Embedded Systems Lab', 'FK Building · Level 1'),
(603, 'Cybersecurity Lab', 'FK Building · Level 2'),
(604, 'Software Engineering Lab', 'FK Building · Level 2');

INSERT INTO lab_spaces (space_id, lab_id, space_name, space_type, capacity) VALUES
(701, 601, 'Networking Room', 'ROOM', 30),
(704, 602, 'IoT Project Room', 'ROOM', 24),
(706, 603, 'Cybersecurity Room', 'ROOM', 28),
(708, 604, 'Software Engineering Room', 'ROOM', 36);
INSERT INTO lab_spaces (space_id, lab_id, parent_room_id, space_name, space_type, capacity) VALUES
(702, 601, 701, 'Workstation 01', 'WORKSTATION', 1),
(703, 601, 701, 'Workstation 02', 'WORKSTATION', 1),
(705, 602, 704, 'IoT Workbench 01', 'WORKSTATION', 1),
(707, 603, 706, 'Workstation 01', 'WORKSTATION', 1),
(709, 604, 708, 'Workstation 01', 'WORKSTATION', 1);

INSERT INTO equipment_models (model_id, model_name, category, specifications, manufacturer) VALUES
(401, 'Meta Quest 3', 'VR headset', 'Mixed-reality headset with controllers and charging cable.', 'Meta'),
(402, 'ESP32 DevKit', 'IoT kit', 'ESP32 board, breadboard and jumper leads.', 'Espressif'),
(403, 'Raspberry Pi 5', 'Single-board computer', '8 GB RAM, power supply and microSD card.', 'Raspberry Pi'),
(404, 'Cisco Catalyst 2960', 'Networking', '24-port managed Ethernet switch with console lead.', 'Cisco');

INSERT INTO equipment (equipment_id, model_id, lab_id, asset_tag, serial_number, owner, service_status, approval_status, approved_at, qr_reference) VALUES
(501, 401, 604, 'FK-VR-001', 'DEMO-VR-01', 'Faculty of Computing', 'SERVICEABLE', 'APPROVED', @last_week, 'EQ-DEMO-501'),
(502, 401, 604, 'FK-VR-002', 'DEMO-VR-02', 'Faculty of Computing', 'MAINTENANCE', 'APPROVED', @last_week, 'EQ-DEMO-502'),
(503, 402, 602, 'FK-IOT-001', 'DEMO-IOT-01', 'Faculty of Computing', 'SERVICEABLE', 'APPROVED', @last_week, 'EQ-DEMO-503'),
(504, 402, 602, 'FK-IOT-002', 'DEMO-IOT-02', 'Faculty of Computing', 'SERVICEABLE', 'APPROVED', @last_week, 'EQ-DEMO-504'),
(505, 403, 602, 'FK-PI-001', 'DEMO-PI-01', 'Faculty of Computing', 'SERVICEABLE', 'APPROVED', @last_week, 'EQ-DEMO-505'),
(506, 404, 601, 'FK-NET-001', 'DEMO-NET-01', 'Faculty of Computing', 'SERVICEABLE', 'APPROVED', @last_week, 'EQ-DEMO-506'),
(507, 403, 602, 'FK-PI-002', 'DEMO-PI-02', 'Faculty of Computing', 'SERVICEABLE', 'PENDING', NULL, NULL);

INSERT INTO lab_closures (space_id, start_at, end_at, reason)
VALUES (706, @tomorrow, DATE_ADD(@tomorrow, INTERVAL 5 HOUR), 'Scheduled network maintenance');

INSERT INTO lab_bookings (booking_id, user_id, space_id, start_at, end_at, purpose, status, qr_reference, check_in_at, check_out_at) VALUES
(1001, 101, 703, @tomorrow, DATE_ADD(@tomorrow, INTERVAL 2 HOUR), 'Project testing', 'CONFIRMED', 'BK-DEMO-1001', NULL, NULL),
(1002, 101, 708, @next_week, DATE_ADD(@next_week, INTERVAL 2 HOUR), 'Group project session', 'CONFIRMED', 'BK-DEMO-1002', NULL, NULL),
(1003, 101, 704, @yesterday, DATE_ADD(@yesterday, INTERVAL 2 HOUR), 'Lab practical', 'COMPLETED', 'BK-DEMO-1003', @yesterday, DATE_ADD(@yesterday, INTERVAL 2 HOUR)),
(1004, 202, 701, @next_week, DATE_ADD(@next_week, INTERVAL 1 HOUR), 'Faculty practical', 'CONFIRMED', 'BK-DEMO-1004', NULL, NULL);

INSERT INTO borrowings (borrowing_id, student_id, requested_start_at, requested_end_at, purpose, status, qr_reference) VALUES
(1101, 101, @yesterday, DATE_ADD(@today, INTERVAL 4 DAY), 'Embedded systems project', 'ACTIVE', 'BR-DEMO-1101'),
(1102, 101, @last_week, DATE_ADD(@last_week, INTERVAL 2 HOUR), 'VR application testing', 'CLOSED', 'BR-DEMO-1102');
INSERT INTO borrowing_items (borrowing_item_id, borrowing_id, equipment_id, pickup_at, expected_return_at, returned_at, return_condition, inspection_note) VALUES
(1201, 1101, 503, @yesterday, DATE_ADD(@today, INTERVAL 4 DAY), NULL, NULL, NULL),
(1202, 1102, 502, @last_week, DATE_ADD(@last_week, INTERVAL 2 HOUR), DATE_ADD(@last_week, INTERVAL 2 HOUR), 'MINOR_DAMAGE', 'Controller casing scratched.');

INSERT INTO violations (violation_id, user_id, borrowing_item_id, violation_type, occurred_at, description, status, source_reference) VALUES
(1301, 101, NULL, 'POLICY_BREACH', @last_week, 'Food brought into the computer laboratory.', 'PENALIZED', 'DEMO-POLICY-01'),
(1302, 101, 1202, 'DAMAGE_LOSS', DATE_ADD(@last_week, INTERVAL 2 HOUR), 'Minor damage recorded at return inspection.', 'OPEN', 'BI-1202-DAMAGE');
INSERT INTO penalties (penalty_id, violation_id, issued_by, issued_at, fine_amount, demerit_points, due_date, status, qr_reference, payment_receipt, paid_amount, paid_at)
VALUES (1401, 1301, 201, @yesterday, 10.00, 15, DATE_ADD(@today, INTERVAL 7 DAY), 'PAID', 'PEN-DEMO-1401', 'REC-DEMO-1401', 10.00, NOW());
INSERT INTO restrictions (user_id, restriction_type, start_date, reason)
VALUES (101, 'WARNING', DATE(@yesterday), '15 recorded demerit points. Booking and borrowing remain available.');

COMMIT;
