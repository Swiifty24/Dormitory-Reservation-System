-- Made-up sample data for manual testing. Safe to re-run (INSERT IGNORE).
-- Do not run on real data without checking it first.
-- Run after schema.sql: mysql -h <vm-ip> -u dorm -p dorm_db < seed.sql

INSERT IGNORE INTO students (id, student_no, full_name, email) VALUES
  (9001, 'SAMPLE-001', 'Ana Reyes',  'ana.reyes@example.test'),
  (9002, 'SAMPLE-002', 'Ben Santos', 'ben.santos@example.test');

-- Room 101 (capacity 2) is full for these dates: a third booking must be rejected.
INSERT IGNORE INTO reservations (id, student_id, room_id, check_in, check_out, status)
SELECT 9001, 9001, id, '2027-01-10', '2027-01-12', 'approved' FROM rooms WHERE room_no = '101';

INSERT IGNORE INTO reservations (id, student_id, room_id, check_in, check_out, status)
SELECT 9002, 9002, id, '2027-01-10', '2027-01-12', 'approved' FROM rooms WHERE room_no = '101';

-- A cancelled booking must NOT count toward capacity.
INSERT IGNORE INTO reservations (id, student_id, room_id, check_in, check_out, status)
SELECT 9003, 9001, id, '2027-01-10', '2027-01-12', 'cancelled' FROM rooms WHERE room_no = '101';

-- One pending booking for the admin approval test.
INSERT IGNORE INTO reservations (id, student_id, room_id, check_in, check_out, status)
SELECT 9004, 9002, id, '2027-02-01', '2027-02-04', 'pending' FROM rooms WHERE room_no = '102';
