-- migrate-admin.sql  –  Phase 1 of 4  (safe to re-run)
-- Back up first:  mysqldump -u USER -p dorm_db > backup-$(date +%F).sql

-- ── users ──
CREATE TABLE IF NOT EXISTS users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  full_name  VARCHAR(100) NOT NULL DEFAULT '',
  email      VARCHAR(100) NOT NULL,
  phone      VARCHAR(20)  NULL,
  password_hash VARCHAR(255) NOT NULL,
  role       ENUM('student','user','admin') NOT NULL DEFAULT 'student',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT users_email_unique UNIQUE (email)
);

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS full_name VARCHAR(100) NOT NULL DEFAULT '' AFTER id,
  ADD COLUMN IF NOT EXISTS phone     VARCHAR(20)  NULL AFTER email;

-- Old tables used ENUM('student','admin'); newer ones used ENUM('user','admin').
ALTER TABLE users
  MODIFY COLUMN role ENUM('student','user','admin') NOT NULL DEFAULT 'student';

-- ── reservations: expand statuses + decision columns ──
ALTER TABLE reservations
  MODIFY COLUMN status ENUM('pending','approved','declined','cancelled','checked_in','completed')
    NOT NULL DEFAULT 'pending';

ALTER TABLE reservations
  MODIFY COLUMN student_id INT NULL,
  ADD COLUMN IF NOT EXISTS user_id INT NULL AFTER student_id,
  ADD COLUMN IF NOT EXISTS beds INT NOT NULL DEFAULT 1 AFTER check_out,
  ADD COLUMN IF NOT EXISTS decline_reason VARCHAR(255) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS decided_by    INT          NULL AFTER decline_reason,
  ADD COLUMN IF NOT EXISTS decided_at    DATETIME     NULL AFTER decided_by;

ALTER TABLE reservations
  MODIFY COLUMN decline_reason TEXT NULL AFTER status;

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS guest_phone VARCHAR(30)  NULL AFTER beds,
  ADD COLUMN IF NOT EXISTS note        VARCHAR(255) NULL AFTER guest_phone;

-- ── rooms: nullable coordinates + owner-posted listings ──
ALTER TABLE rooms
  ADD COLUMN IF NOT EXISTS latitude  DECIMAL(9,6) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(9,6) NULL AFTER latitude,
  ADD COLUMN IF NOT EXISTS owner_id INT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS capacity INT NOT NULL DEFAULT 2 AFTER room_no,
  ADD COLUMN IF NOT EXISTS title VARCHAR(150) NOT NULL DEFAULT '' AFTER room_no,
  ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER title,
  ADD COLUMN IF NOT EXISTS price_per_month DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER capacity,
  ADD COLUMN IF NOT EXISTS address VARCHAR(255) NOT NULL DEFAULT '' AFTER price_per_month,
  ADD COLUMN IF NOT EXISTS listing_status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending' AFTER status,
  ADD COLUMN IF NOT EXISTS decline_reason TEXT NULL AFTER listing_status,
  ADD COLUMN IF NOT EXISTS reviewed_by INT NULL AFTER decline_reason,
  ADD COLUMN IF NOT EXISTS reviewed_at DATETIME NULL AFTER reviewed_by,
  ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER reviewed_at;

UPDATE rooms SET listing_status = 'approved'
WHERE room_no IN ('101','102','201') AND listing_status <> 'approved';

CREATE TABLE IF NOT EXISTS room_photos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
);

-- ── activity log ──
CREATE TABLE IF NOT EXISTS activity_log (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT          NULL,
  actor_id    INT          NULL,
  actor_role  ENUM('guest','user','admin') NOT NULL DEFAULT 'guest',
  action      VARCHAR(50)  NOT NULL,
  target      VARCHAR(255) NULL,
  target_type VARCHAR(30)  NULL,
  target_id   INT          NULL,
  details     VARCHAR(255) NULL,
  ip          VARCHAR(45)  NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (admin_id) REFERENCES users(id)
);

ALTER TABLE activity_log
  MODIFY COLUMN admin_id INT NULL,
  ADD COLUMN IF NOT EXISTS actor_id INT NULL AFTER admin_id,
  ADD COLUMN IF NOT EXISTS actor_role ENUM('guest','user','admin') NOT NULL DEFAULT 'guest' AFTER actor_id,
  MODIFY COLUMN action VARCHAR(50) NOT NULL,
  ADD COLUMN IF NOT EXISTS target_type VARCHAR(30) NULL AFTER target,
  ADD COLUMN IF NOT EXISTS target_id INT NULL AFTER target_type,
  ADD COLUMN IF NOT EXISTS details VARCHAR(255) NULL AFTER target_id,
  ADD COLUMN IF NOT EXISTS ip VARCHAR(45) NULL AFTER details,
  ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER ip,
  ADD INDEX IF NOT EXISTS idx_activity_created_at (created_at),
  ADD INDEX IF NOT EXISTS idx_activity_actor_id (actor_id);

UPDATE activity_log
SET actor_id = admin_id, actor_role = 'admin'
WHERE actor_id IS NULL AND admin_id IS NOT NULL;

-- ── amenities + nearby places ──
CREATE TABLE IF NOT EXISTS amenities (
  id    INT AUTO_INCREMENT PRIMARY KEY,
  code  VARCHAR(50) NOT NULL,
  label VARCHAR(80) NOT NULL,
  icon  VARCHAR(50) NOT NULL DEFAULT '',
  CONSTRAINT amenities_code_unique UNIQUE (code)
);

INSERT IGNORE INTO amenities (code, label, icon) VALUES
  ('aircon',       'Aircon',            'aircon'),
  ('wifi',         'Wi-Fi',             'wifi'),
  ('private_bath', 'Private bathroom',  'bath'),
  ('kitchen',      'Kitchen',           'kitchen'),
  ('laundry',      'Laundry',           'laundry'),
  ('parking',      'Parking',           'parking'),
  ('cctv',         'CCTV',              'cctv'),
  ('study_area',   'Study area',        'study'),
  ('water_heater', 'Water heater',      'heater'),
  ('furnished',    'Furnished',         'furnished'),
  ('pets_allowed', 'Pets allowed',      'pets'),
  ('access_24h',   '24/7 access',       'clock24');

CREATE TABLE IF NOT EXISTS room_amenities (
  room_id    INT NOT NULL,
  amenity_id INT NOT NULL,
  PRIMARY KEY (room_id, amenity_id),
  FOREIGN KEY (room_id)    REFERENCES rooms(id)     ON DELETE CASCADE,
  FOREIGN KEY (amenity_id) REFERENCES amenities(id) ON DELETE CASCADE
);

ALTER TABLE rooms
  ADD COLUMN IF NOT EXISTS other_amenities VARCHAR(255) NULL AFTER description;

CREATE TABLE IF NOT EXISTS nearby_places (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  room_id      INT NOT NULL,
  name         VARCHAR(80) NOT NULL,
  category     ENUM('grocery','convenience','pharmacy','laundry','restaurant','school','transport','other')
               NOT NULL DEFAULT 'other',
  walk_minutes SMALLINT NOT NULL DEFAULT 0,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
);

-- ── open-ended stays: check_out nullable (NULL = open-ended, check_in = move-in date) ──
ALTER TABLE reservations MODIFY check_out DATE NULL;

-- ── room photos: area label (existing rows become 'other') ──
ALTER TABLE room_photos ADD COLUMN IF NOT EXISTS area VARCHAR(20) NOT NULL DEFAULT 'other';

-- ── login attempts (rate limit) ──
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(100) NOT NULL,
  ip           VARCHAR(45)  NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_lookup (email, ip, attempted_at)
);
