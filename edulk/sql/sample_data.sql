-- =========================
-- SAMPLE DATA for edulk
-- Run after schema.sql
-- =========================

-- 1) Ensure school year
INSERT INTO school_years (code, start_date, end_date, status)
VALUES ('2025-2026', '2025-08-01', '2026-05-31', 'ACTIVE')
ON CONFLICT (code) DO NOTHING;

-- 2) Ensure admin user (password can be raw '123456' if your app allows, or replace with bcrypt hash)
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('admin', 'admin@edulk.local', '123456', 'Admin', 'ACTIVE')
ON CONFLICT (username) DO NOTHING;

-- 2.1) BCH users (for testing: BCH creates records -> PENDING for Admin)
INSERT INTO users (username, email, password_hash, role, status)
VALUES
  ('bch1','bch1@edulk.local','123456','BCH','ACTIVE'),
  ('bch2','bch2@edulk.local','123456','BCH','ACTIVE')
ON CONFLICT (username) DO NOTHING;

-- 3) Create some classes
WITH y AS (
  SELECT school_year_id FROM school_years WHERE code='2025-2026' LIMIT 1
)
INSERT INTO classes (name, grade, school_year_id, homeroom_teacher_id)
SELECT v.name, v.grade, y.school_year_id, u.user_id
FROM (VALUES
  ('10A1',10),('10A2',10),('11A1',11),('12A1',12)
) AS v(name,grade)
CROSS JOIN y
LEFT JOIN users u ON u.username='admin'
WHERE NOT EXISTS (
  SELECT 1 FROM classes c WHERE c.name=v.name AND c.school_year_id=y.school_year_id
);

-- 4) Create some students
WITH c AS (
  SELECT class_id, name FROM classes WHERE name IN ('10A1','10A2','11A1','12A1')
)
INSERT INTO students (student_code, full_name, gender, class_id)
SELECT v.code, v.full_name, v.gender, c.class_id
FROM (VALUES
  ('10A1-001','Nguyễn Minh Anh','F','10A1'),
  ('10A1-002','Trần Quốc Huy','M','10A1'),
  ('10A1-003','Lê Thuỳ Linh','F','10A1'),
  ('10A2-001','Phạm Gia Bảo','M','10A2'),
  ('10A2-002','Võ Thanh Trúc','F','10A2'),
  ('11A1-001','Đặng Hoàng Nam','M','11A1'),
  ('12A1-001','Ngô Bích Ngọc','F','12A1')
) AS v(code, full_name, gender, class_name)
JOIN c ON c.name = v.class_name
ON CONFLICT (student_code) DO NOTHING;

-- 5) Create weeks (4 weeks sample)
WITH y AS (
  SELECT school_year_id FROM school_years WHERE code='2025-2026' LIMIT 1
), u AS (
  SELECT user_id FROM users WHERE username='admin' LIMIT 1
)
INSERT INTO thi_dua_weeks (school_year_id, week_number, start_date, end_date, status, created_by)
SELECT y.school_year_id, v.week_number, v.start_date, v.end_date, 'OPEN', u.user_id
FROM (VALUES
  (1, DATE '2025-08-04', DATE '2025-08-10'),
  (2, DATE '2025-08-11', DATE '2025-08-17'),
  (3, DATE '2025-08-18', DATE '2025-08-24'),
  (4, DATE '2025-08-25', DATE '2025-08-31')
) AS v(week_number, start_date, end_date)
CROSS JOIN y
CROSS JOIN u
WHERE NOT EXISTS (
  SELECT 1 FROM thi_dua_weeks w WHERE w.school_year_id=y.school_year_id AND w.week_number=v.week_number
);

-- 6) Categories (from THPT Long Khánh rubric)
-- NOTE: Column in rubric is "điểm trừ" so we store as NEGATIVE score for VIOLATION.
-- Some entries are "Mời PHHS" (no numeric points): we store as -0 for tracking, you can still attach description.
DO $$
BEGIN
  -- helper: insert if not exists by name
  -- We keep type='VIOLATION' and score negative
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Giờ B') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Giờ B','VIOLATION',-10,'Đánh giá tiết học: Giờ B',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Giờ C') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Giờ C','VIOLATION',-15,'Đánh giá tiết học: Giờ C',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Vắng tiết có phép') THEN
    INSERT INTO thi_dua_categories VALUES (DEFAULT,'Vắng tiết có phép','VIOLATION',-1,'Tiết trước có mặt, tiết sau xin về',true,NOW(),NOW());
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Vắng buổi có phép') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Vắng buổi có phép','VIOLATION',-2,'Gửi giấy phép về VP Đoàn; GVCN gọi điện báo Ban thi đua',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Vắng buổi không phép') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Vắng buổi không phép','VIOLATION',-4,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Đi học trễ') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Đi học trễ','VIOLATION',-1,'Có mặt sau hồi chuông đầu',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Cúp tiết / cúp chào cờ') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Cúp tiết / cúp chào cờ','VIOLATION',-5,'1 lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không phù hiệu') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không phù hiệu','VIOLATION',-2,'/1 buổi',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Đoàn viên không mang huy hiệu Đoàn') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Đoàn viên không mang huy hiệu Đoàn','VIOLATION',-1,'/1 buổi',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không đúng trang phục') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không đúng trang phục','VIOLATION',-2,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Nam vi phạm tóc/móng/bông tai') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Nam vi phạm tóc/móng/bông tai','VIOLATION',-2,'Tóc dài/uốn/nhuộm; móng tay >0.5cm; đeo bông tai',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Nữ trang điểm/nhuộm tóc/sơn móng') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Nữ trang điểm/nhuộm tóc/sơn móng','VIOLATION',-2,'Tô son/đánh phấn/nhuộm tóc; đeo nhiều bông tai; sơn móng tay/chân',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không học bài / không làm BTVN / không soạn bài') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không học bài / không làm BTVN / không soạn bài','VIOLATION',-2,'Điểm KT miệng <5',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không có dụng cụ học tập') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không có dụng cụ học tập','VIOLATION',-2,'Thiết bị phục vụ học tập',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Lớp trầm, không phát biểu bài') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Lớp trầm, không phát biểu bài','VIOLATION',-5,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Lớp không chuẩn bị bài') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Lớp không chuẩn bị bài','VIOLATION',-10,'10 điểm / HS (GVBM không ghi rõ tên HS vi phạm)',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='HS không nghiêm túc trong tiết') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('HS không nghiêm túc trong tiết','VIOLATION',-2,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Lớp mất trật tự') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Lớp mất trật tự','VIOLATION',-5,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Vi phạm trong kiểm tra/thi') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Vi phạm trong kiểm tra/thi','VIOLATION',-10,NULL,true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Phát ngôn sai / thái độ sai') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Phát ngôn sai / thái độ sai','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Làm hư hại tài sản') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Làm hư hại tài sản','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Vi phạm luật giao thông') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Vi phạm luật giao thông','VIOLATION',-20,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Lớp bỏ trực ATGT / trực không tốt') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Lớp bỏ trực ATGT / trực không tốt','VIOLATION',-10,'/tuần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không làm vệ sinh theo phân công') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không làm vệ sinh theo phân công','VIOLATION',-10,'10 điểm / HS (cửa kính, dọn ghế chào cờ, ...)',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Sử dụng điện thoại không được phép') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Sử dụng điện thoại không được phép','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Hút thuốc / uống rượu / cờ bạc') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Hút thuốc / uống rượu / cờ bạc','VIOLATION',0,'Mời PHHS',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Sách nhiễu / đe doạ / tống tiền') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Sách nhiễu / đe doạ / tống tiền','VIOLATION',0,'Mời PHHS',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Gây rối / đánh nhau / mang hung khí') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Gây rối / đánh nhau / mang hung khí','VIOLATION',0,'Mời PHHS',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Xả rác / mang đồ ăn lên phòng học') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Xả rác / mang đồ ăn lên phòng học','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Lớp tổng hợp điểm thi đua sai') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Lớp tổng hợp điểm thi đua sai','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không nộp/mất sổ đầu bài hoặc sổ thi đua') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không nộp/mất sổ đầu bài hoặc sổ thi đua','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không tắt thiết bị điện khi không sử dụng') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không tắt thiết bị điện khi không sử dụng','VIOLATION',-10,'/lần',true);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='Không tham gia nhiệm vụ/hoạt động được phân công') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active) VALUES ('Không tham gia nhiệm vụ/hoạt động được phân công','VIOLATION',-10,'/lần',true);
  END IF;
END $$;

-- ===================== ATTENDANCE CATEGORIES =====================
-- Dùng name cố định để code attendance map (helpers.php)
INSERT INTO thi_dua_categories (name, type, score, description, is_active)
VALUES
  ('ATT_PERMITTED', 'VIOLATION', -2, 'Điểm danh: Vắng có phép', true),
  ('ATT_ABSENT',    'VIOLATION', -5, 'Điểm danh: Vắng không phép', true),
  ('ATT_LATE',      'VIOLATION', -2, 'Điểm danh: Đi học trễ', true),
  ('ATT_NO_SUBMIT', 'VIOLATION', -10, 'Điểm danh: Không điểm danh', true)
ON CONFLICT (name) DO NOTHING;

-- ===================== EXTRA ROLES (GVCN + LỚP TRƯỞNG) =====================
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('gvcn10a1','gvcn10a1@edulk.local','123456','GVCN','ACTIVE')
ON CONFLICT (username) DO NOTHING;

-- Set GVCN cho lớp 10A1 (nếu có)
UPDATE classes
SET homeroom_teacher_id = (SELECT user_id FROM users WHERE username='gvcn10a1' LIMIT 1)
WHERE name='10A1' AND (homeroom_teacher_id IS NULL OR homeroom_teacher_id=0);

-- Tài khoản lớp trưởng (gắn qua bảng students.user_id)
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('loptruong10a1','loptruong10a1@edulk.local','123456','CLASS_LEADER','ACTIVE')
ON CONFLICT (username) DO NOTHING;

-- Gắn lớp trưởng vào 1 học sinh của 10A1 (ưu tiên student_code 10A1-001 nếu có)
UPDATE students
SET user_id = (SELECT user_id FROM users WHERE username='loptruong10a1' LIMIT 1)
WHERE student_id = (
  SELECT s.student_id FROM students s
  JOIN classes c ON c.class_id=s.class_id
  WHERE c.name='10A1'
  ORDER BY (CASE WHEN s.student_code='10A1-001' THEN 0 ELSE 1 END), s.student_id
  LIMIT 1
);

-- ===================== EXTRA ROLES (GVCN + LỚP TRƯỞNG) =====================
-- GVCN: chỉ xem lớp mình + ranking + biểu đồ
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('gvcn10a1','gvcn10a1@edulk.local','123456','GVCN','ACTIVE')
ON CONFLICT (username) DO NOTHING;

-- Set GVCN cho lớp 10A1
UPDATE classes
SET homeroom_teacher_id = (SELECT user_id FROM users WHERE username='gvcn10a1' LIMIT 1)
WHERE name='10A1'
  AND school_year_id = (SELECT school_year_id FROM school_years WHERE code='2025-2026' LIMIT 1);

-- Lớp trưởng: user gắn vào 1 học sinh (students.user_id)
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('loptruong10a1','lt10a1@edulk.local','123456','CLASS_LEADER','ACTIVE')
ON CONFLICT (username) DO NOTHING;

UPDATE students
SET user_id = (SELECT user_id FROM users WHERE username='loptruong10a1' LIMIT 1)
WHERE student_code='10A1-002';

-- ===================== ATTENDANCE -> THI ĐUA mapping categories =====================
-- These names are used by attendance.php to auto create PENDING thi_dua_records.
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='ATT_PERMITTED') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active,scope,is_severe)
    VALUES ('ATT_PERMITTED','VIOLATION',-2,'Điểm danh: Vắng có phép (auto)',true,'STUDENT',false);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='ATT_ABSENT') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active,scope,is_severe)
    VALUES ('ATT_ABSENT','VIOLATION',-5,'Điểm danh: Vắng không phép (auto)',true,'STUDENT',false);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='ATT_LATE') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active,scope,is_severe)
    VALUES ('ATT_LATE','VIOLATION',-1,'Điểm danh: Đi học trễ (auto)',true,'STUDENT',false);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM thi_dua_categories WHERE name='ATT_NO_SUBMIT') THEN
    INSERT INTO thi_dua_categories(name,type,score,description,is_active,scope,is_severe)
    VALUES ('ATT_NO_SUBMIT','VIOLATION',-10,'Điểm danh: Không điểm danh đúng hạn (auto)',true,'CLASS',false);
  END IF;
END $$;

-- 7) Sample records for week 1 (so you can see leaderboard immediately)
WITH w AS (
  SELECT week_id FROM thi_dua_weeks wd
  JOIN school_years y ON y.school_year_id = wd.school_year_id
  WHERE y.code='2025-2026' AND wd.week_number=1
  LIMIT 1
), c AS (
  SELECT class_id, name FROM classes WHERE name IN ('10A1','10A2')
), u AS (
  SELECT user_id FROM users WHERE username='admin' LIMIT 1
), cat AS (
  SELECT category_id, name, score FROM thi_dua_categories
)
INSERT INTO thi_dua_records (student_id, class_id, category_id, score_snapshot, description, status, week_id, created_by)
SELECT s.student_id, c.class_id, cat.category_id,
       (cat.score * v.qty) AS score_snapshot,
       v.note,
       'APPROVED',
       w.week_id,
       u.user_id
FROM (VALUES
  ('10A1','10A1-001','Đi học trễ',2,'Đi trễ 2 bạn'),
  ('10A1',NULL,'Lớp mất trật tự',1,'Tiết 3 ồn'),
  ('10A2','10A2-001','Sử dụng điện thoại không được phép',1,'Dùng điện thoại trong giờ')
) AS v(class_name, student_code, cat_name, qty, note)
JOIN c ON c.name=v.class_name
JOIN w ON TRUE
JOIN u ON TRUE
JOIN cat ON cat.name=v.cat_name
LEFT JOIN students s ON s.student_code=v.student_code
;

-- 8) Optional: enrich categories after you run migration 002
--     (sections + scope + severe flags)
DO $$
DECLARE
  s_danhgia BIGINT;
  s_chuyencan BIGINT;
  s_dongphuc BIGINT;
  s_hoctap BIGINT;
  s_nepnep BIGINT;
  s_giaothong BIGINT;
  s_khac BIGINT;
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_name='thi_dua_sections')
     AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name='thi_dua_categories' AND column_name='section_id') THEN

    SELECT section_id INTO s_danhgia FROM thi_dua_sections WHERE name='Đánh giá tiết học' LIMIT 1;
    SELECT section_id INTO s_chuyencan FROM thi_dua_sections WHERE name='Chuyên cần' LIMIT 1;
    SELECT section_id INTO s_dongphuc FROM thi_dua_sections WHERE name='Đồng phục' LIMIT 1;
    SELECT section_id INTO s_hoctap FROM thi_dua_sections WHERE name='Học tập' LIMIT 1;
    SELECT section_id INTO s_nepnep FROM thi_dua_sections WHERE name='Nề nếp - Tác phong - Đạo đức' LIMIT 1;
    SELECT section_id INTO s_giaothong FROM thi_dua_sections WHERE name='Chấp hành giao thông' LIMIT 1;
    SELECT section_id INTO s_khac FROM thi_dua_sections WHERE name='Vi phạm khác' LIMIT 1;

    -- Sections by name keywords
    UPDATE thi_dua_categories SET section_id = s_danhgia WHERE name IN ('Giờ B','Giờ C');
    UPDATE thi_dua_categories SET section_id = s_chuyencan WHERE name ILIKE '%Vắng%' OR name ILIKE '%Đi học trễ%'
      OR name ILIKE '%Cúp tiết%' OR name ILIKE '%Đoàn viên không%' OR name ILIKE '%Dự học trễ%';
    UPDATE thi_dua_categories SET section_id = s_dongphuc WHERE name ILIKE '%đồng phục%' OR name ILIKE '%tóc%' OR name ILIKE '%móng%';
    UPDATE thi_dua_categories SET section_id = s_hoctap WHERE name ILIKE '%bài%' OR name ILIKE '%dụng cụ%' OR name ILIKE '%lặp%'
      OR name ILIKE '%BTVN%' OR name ILIKE '%chưa học%';
    UPDATE thi_dua_categories SET section_id = s_nepnep WHERE name ILIKE '%trật tự%' OR name ILIKE '%vệ sinh%' OR name ILIKE '%nói tục%'
      OR name ILIKE '%xích mích%' OR name ILIKE '%phạm thượng%' OR name ILIKE '%phát ngôn%' OR name ILIKE '%hút thuốc%'
      OR name ILIKE '%uống rượu%' OR name ILIKE '%cờ bạc%' OR name ILIKE '%sách nhiễu%' OR name ILIKE '%đe doạ%' OR name ILIKE '%tống tiền%'
      OR name ILIKE '%gây rối%' OR name ILIKE '%đánh nhau%' OR name ILIKE '%hung khí%' OR name ILIKE '%vũ khí%';
    UPDATE thi_dua_categories SET section_id = s_giaothong WHERE name ILIKE '%ATGT%' OR name ILIKE '%giao thông%';
    UPDATE thi_dua_categories SET section_id = s_khac WHERE section_id IS NULL;

    -- Scope: student vs class
    UPDATE thi_dua_categories SET scope='CLASS' WHERE name ILIKE 'Lớp %' OR name ILIKE '%Lớp%không%' OR name ILIKE '%Sạch%'
      OR name ILIKE '%Không tắt thiết bị điện%' OR name ILIKE '%Không tham gia nhiệm vụ%';
    UPDATE thi_dua_categories SET scope='STUDENT' WHERE scope IS NULL OR scope='CLASS';
    -- Revert class ones after blanket
    UPDATE thi_dua_categories SET scope='CLASS' WHERE name ILIKE 'Lớp %' OR name ILIKE '%Lớp%không%' OR name ILIKE '%Sạch%'
      OR name ILIKE '%Không tắt thiết bị điện%' OR name ILIKE '%Không tham gia nhiệm vụ%';

    -- Severe: any category that requires "Mời PHHS"
    UPDATE thi_dua_categories SET is_severe=TRUE WHERE description ILIKE '%Mời PHHS%'
      OR lower(name) LIKE '%mời%phụ%huynh%'
      OR lower(name) LIKE '%moi%phhs%';
  END IF;
END $$;
