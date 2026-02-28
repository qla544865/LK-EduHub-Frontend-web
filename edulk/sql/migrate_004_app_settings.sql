-- ===================== APP SETTINGS =====================
-- Lưu cấu hình linh hoạt (vd: deadline điểm danh)
CREATE TABLE IF NOT EXISTS app_settings (
  key VARCHAR(80) NOT NULL,
  value VARCHAR(500) NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Nếu DB đã có bảng app_settings nhưng cột key chưa có UNIQUE/PK, thì thêm UNIQUE để ON CONFLICT chạy được
DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conrelid = 'app_settings'::regclass
      AND conname IN ('app_settings_pkey','uq_app_settings_key')
  ) THEN
    ALTER TABLE app_settings ADD CONSTRAINT uq_app_settings_key UNIQUE (key);
  END IF;
END$$;

-- Default deadline (nếu chưa set)
INSERT INTO app_settings(key, value)
VALUES ('attendance_deadline', '07:30')
ON CONFLICT (key) DO NOTHING;
