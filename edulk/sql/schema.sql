-- =========================
-- PostgreSQL Schema: edulk
-- =========================

-- ===================== USERS =====================
CREATE TABLE IF NOT EXISTS users (
  user_id BIGSERIAL PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(255) UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  avatar_url VARCHAR(1000),
  role VARCHAR(30) NOT NULL DEFAULT 'Admin',
  status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ===================== SCHOOL YEARS =====================
CREATE TABLE IF NOT EXISTS school_years (
  school_year_id BIGSERIAL PRIMARY KEY,
  code VARCHAR(9) NOT NULL UNIQUE,      -- 2025-2026
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ===================== CLASSES =====================
CREATE TABLE IF NOT EXISTS classes (
  class_id BIGSERIAL PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  grade SMALLINT NOT NULL,              -- 10/11/12
  school_year_id BIGINT NOT NULL,
  homeroom_teacher_id BIGINT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT uq_classes_name_year UNIQUE (name, school_year_id),
  CONSTRAINT fk_classes_schoolyear FOREIGN KEY (school_year_id) REFERENCES school_years(school_year_id),
  CONSTRAINT fk_classes_teacher FOREIGN KEY (homeroom_teacher_id) REFERENCES users(user_id)
);

-- ===================== STUDENTS =====================
CREATE TABLE IF NOT EXISTS students (
  student_id BIGSERIAL PRIMARY KEY,
  student_code VARCHAR(30) UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  gender VARCHAR(20),
  class_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES classes(class_id),
  CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(user_id)
);

-- ===================== THI DUA WEEKS =====================
CREATE TABLE IF NOT EXISTS thi_dua_weeks (
  week_id BIGSERIAL PRIMARY KEY,
  school_year_id BIGINT NOT NULL,
  week_number SMALLINT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'OPEN',
  created_by BIGINT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT uq_weeks_year_week UNIQUE (school_year_id, week_number),
  CONSTRAINT fk_weeks_schoolyear FOREIGN KEY (school_year_id) REFERENCES school_years(school_year_id),
  CONSTRAINT fk_weeks_createdby FOREIGN KEY (created_by) REFERENCES users(user_id)
);

-- ===================== THI DUA CATEGORIES =====================
CREATE TABLE IF NOT EXISTS thi_dua_categories (
  category_id BIGSERIAL PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  type VARCHAR(30) NOT NULL,            -- VIOLATION / ACHIEVEMENT
  score INT NOT NULL,                   -- điểm +/- của danh mục
  description VARCHAR(500),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
-- 1) school year (nếu chưa có)
INSERT INTO school_years (code, start_date, end_date, status)
VALUES ('2025-2026', '2025-08-01', '2026-05-31', 'ACTIVE')
ON CONFLICT (code) DO NOTHING;   -- Postgres
SELECT 
  c.class_id,
  c.name,
  100 + COALESCE(SUM(r.score_snapshot),0) AS total_score
FROM classes c
LEFT JOIN thi_dua_records r 
  ON r.class_id = c.class_id
  AND r.week_id = $1
GROUP BY c.class_id, c.name
ORDER BY total_score DESC;

-- 2) Lấy school_year_id (Postgres)
-- SELECT school_year_id FROM school_years WHERE code='2025-2026';
SELECT * FROM thi_dua_categories;

INSERT INTO thi_dua_categories (name, type, score, is_active)
VALUES
('Vắng tiết không phép', 'VIOLATION', -5, true),
('Đi học trễ', 'VIOLATION', -2, true),
('Không đồng phục', 'VIOLATION', -3, true),
('Sử dụng điện thoại trong giờ', 'VIOLATION', -3, true),
('Mời phụ huynh', 'VIOLATION', -10, true);

SELECT 
  record_id,
  class_id,
  student_id,
  category_id,
  score_snapshot,
  status,
  created_at
FROM thi_dua_records
ORDER BY created_at DESC;


-- ===================== THI DUA RECORDS =====================
CREATE TABLE IF NOT EXISTS thi_dua_records (
  record_id BIGSERIAL PRIMARY KEY,
  student_id BIGINT NULL,
  class_id BIGINT NOT NULL,
  category_id BIGINT NOT NULL,
  score_snapshot INT NOT NULL,          -- lưu score tại thời điểm tạo
  description VARCHAR(500),
  status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
  week_id BIGINT NOT NULL,
  created_by BIGINT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_records_student FOREIGN KEY (student_id) REFERENCES students(student_id),
  CONSTRAINT fk_records_class FOREIGN KEY (class_id) REFERENCES classes(class_id),
  CONSTRAINT fk_records_category FOREIGN KEY (category_id) REFERENCES thi_dua_categories(category_id),
  CONSTRAINT fk_records_week FOREIGN KEY (week_id) REFERENCES thi_dua_weeks(week_id),
  CONSTRAINT fk_records_createdby FOREIGN KEY (created_by) REFERENCES users(user_id)
);

-- ===================== APPROVALS =====================
CREATE TABLE IF NOT EXISTS thi_dua_approvals (
  approval_id BIGSERIAL PRIMARY KEY,
  record_id BIGINT NOT NULL,
  approved_by BIGINT NOT NULL,
  action VARCHAR(30) NOT NULL,          -- APPROVE / REJECT
  note VARCHAR(500),
  approved_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_approvals_record FOREIGN KEY (record_id) REFERENCES thi_dua_records(record_id),
  CONSTRAINT fk_approvals_user FOREIGN KEY (approved_by) REFERENCES users(user_id)
);

-- ===================== ATTACHMENTS (minh chứng) =====================
CREATE TABLE IF NOT EXISTS attachments (
  attachment_id BIGSERIAL PRIMARY KEY,
  record_id BIGINT NOT NULL,
  type VARCHAR(30),
  url VARCHAR(1500) NOT NULL,
  source VARCHAR(100),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_attachments_record FOREIGN KEY (record_id) REFERENCES thi_dua_records(record_id)
);

-- ===================== CLASS WEEKLY STATS =====================
CREATE TABLE IF NOT EXISTS class_weekly_stats (
  stat_id BIGSERIAL PRIMARY KEY,
  class_id BIGINT NOT NULL,
  week_id BIGINT NOT NULL,
  total_violations INT NOT NULL DEFAULT 0,
  total_achievements INT NOT NULL DEFAULT 0,
  total_score INT NOT NULL DEFAULT 0,
  calculated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT uq_stats_class_week UNIQUE (class_id, week_id),
  CONSTRAINT fk_stats_class FOREIGN KEY (class_id) REFERENCES classes(class_id),
  CONSTRAINT fk_stats_week FOREIGN KEY (week_id) REFERENCES thi_dua_weeks(week_id)
);

-- ===================== ATTENDANCE SESSIONS =====================
CREATE TABLE IF NOT EXISTS attendance_sessions (
  session_id BIGSERIAL PRIMARY KEY,
  class_id BIGINT NOT NULL,
  school_year_id BIGINT NOT NULL,
  attendance_date DATE NOT NULL,
  session_code VARCHAR(20),
  status VARCHAR(20) NOT NULL DEFAULT 'OPEN',
  created_by BIGINT NULL,
  submitted_at TIMESTAMPTZ NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_att_sess_class FOREIGN KEY (class_id) REFERENCES classes(class_id),
  CONSTRAINT fk_att_sess_schoolyear FOREIGN KEY (school_year_id) REFERENCES school_years(school_year_id),
  CONSTRAINT fk_att_sess_user FOREIGN KEY (created_by) REFERENCES users(user_id)
);

-- ===================== ATTENDANCE ENTRIES =====================
CREATE TABLE IF NOT EXISTS attendance_entries (
  entry_id BIGSERIAL PRIMARY KEY,
  session_id BIGINT NOT NULL,
  student_id BIGINT NOT NULL,
  status VARCHAR(20) NOT NULL,          -- PRESENT/ABSENT/LATE/PERMITTED
  reason VARCHAR(500),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT uq_att_entry UNIQUE (session_id, student_id),
  CONSTRAINT fk_att_entry_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(session_id),
  CONSTRAINT fk_att_entry_student FOREIGN KEY (student_id) REFERENCES students(student_id)
);

-- ===================== ATTENDANCE ATTACHMENTS =====================
CREATE TABLE IF NOT EXISTS attendance_attachments (
  attachment_id BIGSERIAL PRIMARY KEY,
  entry_id BIGINT NOT NULL,
  type VARCHAR(30),
  url VARCHAR(1500) NOT NULL,
  source VARCHAR(100),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_att_attach_entry FOREIGN KEY (entry_id) REFERENCES attendance_entries(entry_id)
);

-- ===================== APP SETTINGS =====================
-- Lưu cấu hình linh hoạt (vd: deadline điểm danh)
CREATE TABLE IF NOT EXISTS app_settings (
  key VARCHAR(80) PRIMARY KEY,
  value VARCHAR(500) NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);


-- ===================== NOTIFICATIONS =====================
CREATE TABLE IF NOT EXISTS notifications (
  notification_id BIGSERIAL PRIMARY KEY,
  user_id BIGINT NOT NULL,              -- người nhận (đơn giản)
  type VARCHAR(30),
  title VARCHAR(200) NOT NULL,
  body VARCHAR(1000),
  related_class_id BIGINT NULL,
  related_date DATE NULL,
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  read_at TIMESTAMPTZ NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CONSTRAINT fk_noti_user FOREIGN KEY (user_id) REFERENCES users(user_id),
  CONSTRAINT fk_noti_class FOREIGN KEY (related_class_id) REFERENCES classes(class_id)
);

-- =========================================
-- (Khuyên dùng) Trigger auto-update updated_at
-- =========================================
CREATE OR REPLACE FUNCTION set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
  NEW.updated_at = NOW();
  RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DO $$
BEGIN
  -- users
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_users_updated_at') THEN
    CREATE TRIGGER trg_users_updated_at
    BEFORE UPDATE ON users
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- school_years
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_school_years_updated_at') THEN
    CREATE TRIGGER trg_school_years_updated_at
    BEFORE UPDATE ON school_years
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- classes
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_classes_updated_at') THEN
    CREATE TRIGGER trg_classes_updated_at
    BEFORE UPDATE ON classes
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- students
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_students_updated_at') THEN
    CREATE TRIGGER trg_students_updated_at
    BEFORE UPDATE ON students
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- thi_dua_categories
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_categories_updated_at') THEN
    CREATE TRIGGER trg_categories_updated_at
    BEFORE UPDATE ON thi_dua_categories
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- thi_dua_records
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_records_updated_at') THEN
    CREATE TRIGGER trg_records_updated_at
    BEFORE UPDATE ON thi_dua_records
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- attendance_sessions
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_att_sessions_updated_at') THEN
    CREATE TRIGGER trg_att_sessions_updated_at
    BEFORE UPDATE ON attendance_sessions
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;

  -- attendance_entries
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_att_entries_updated_at') THEN
    CREATE TRIGGER trg_att_entries_updated_at
    BEFORE UPDATE ON attendance_entries
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
  END IF;
END $$;
