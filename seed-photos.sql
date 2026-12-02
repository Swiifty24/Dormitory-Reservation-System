-- seed-photos.sql — sample room photos for the three sample rooms.
-- Safe to re-run: clears existing photos for those rooms, then re-inserts.
-- Run AFTER schema.sql / migrate-admin.sql (room_photos table + sample rooms).
-- Back up first: mysqldump -u USER -p dorm_db > backup-$(date +%F).sql

DROP TEMPORARY TABLE IF EXISTS tmp_sample_rooms;
CREATE TEMPORARY TABLE tmp_sample_rooms (
  room_no_in_list INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id         INT NOT NULL
);

-- The three lowest rooms.id values become Room 1, Room 2, Room 3 (no hard-coded ids)
INSERT INTO tmp_sample_rooms (room_id)
SELECT id FROM rooms ORDER BY id LIMIT 3;

-- Remove existing photos for those rooms so re-running is safe
DELETE FROM room_photos
WHERE room_id IN (SELECT room_id FROM tmp_sample_rooms);

-- Photos per room, sort_order 1..4
INSERT INTO room_photos (room_id, file_path, sort_order) VALUES
  -- Room 1
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 1), 'images/livingroom1.jpg', 1),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 1), 'images/kitchen1.jpg',    2),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 1), 'images/bedroom1.jpg',    3),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 1), 'images/bathroom1.jpg',   4),
  -- Room 2
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 2), 'images/livingroom2.jpg', 1),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 2), 'images/kitchen2.jpg',    2),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 2), 'images/bedroom2.jpg',    3),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 2), 'images/bathroom2.jpg',   4),
  -- Room 3
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 3), 'images/livingroom3.jpg', 1),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 3), 'images/kitchen3.jpg',    2),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 3), 'images/bedroom3.jpg',    3),
  ((SELECT room_id FROM tmp_sample_rooms WHERE room_no_in_list = 3), 'images/bathroom3.jpg',   4);

DROP TEMPORARY TABLE tmp_sample_rooms;
