-- migrate-admin.sql  –  Phase 1 of 4  (safe to re-run)
-- Back up first:  mysqldump -u USER -p dorm_db > backup-$(date +%F).sql

-- ── users ──
CREATE TABLE IF NOT EXISTS users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT          NULL,
  email      VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role       ENUM('student','admin') NOT NULL DEFAULT 'student',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL
);

-- ── reservations: expand statuses + decision columns ──
ALTER TABLE reservations
  MODIFY COLUMN status ENUM('pending','approved','declined','cancelled','checked_in','completed')
    NOT NULL DEFAULT 'pending';

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS decline_reason VARCHAR(255) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS decided_by    INT          NULL AFTER decline_reason,
  ADD COLUMN IF NOT EXISTS decided_at    DATETIME     NULL AFTER decided_by;

-- ── rooms: nullable coordinates for the map ──
ALTER TABLE rooms
  ADD COLUMN IF NOT EXISTS latitude  DECIMAL(9,6) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(9,6) NULL AFTER latitude;

-- ── activity log ──
CREATE TABLE IF NOT EXISTS activity_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  admin_id   INT          NOT NULL,
  action     VARCHAR(100) NOT NULL,
  target     VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (admin_id) REFERENCES users(id)
);
