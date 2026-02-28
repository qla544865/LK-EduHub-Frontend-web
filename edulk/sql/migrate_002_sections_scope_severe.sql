-- =========================================================
-- MIGRATION 002: Sections + scope + severe flags for categories
-- Run AFTER schema.sql (and optionally sample_data.sql)
-- =========================================================

-- 1) Sections table (group categories by rubric section)
CREATE TABLE IF NOT EXISTS thi_dua_sections (
  section_id BIGSERIAL PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 2) Add columns to thi_dua_categories
DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_name='thi_dua_categories' AND column_name='section_id'
  ) THEN
    ALTER TABLE thi_dua_categories ADD COLUMN section_id BIGINT NULL;
    ALTER TABLE thi_dua_categories
      ADD CONSTRAINT fk_categories_section
      FOREIGN KEY (section_id) REFERENCES thi_dua_sections(section_id);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_name='thi_dua_categories' AND column_name='scope'
  ) THEN
    ALTER TABLE thi_dua_categories ADD COLUMN scope VARCHAR(20) NOT NULL DEFAULT 'CLASS';
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_name='thi_dua_categories' AND column_name='is_severe'
  ) THEN
    ALTER TABLE thi_dua_categories ADD COLUMN is_severe BOOLEAN NOT NULL DEFAULT FALSE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_name='thi_dua_categories' AND column_name='code'
  ) THEN
    ALTER TABLE thi_dua_categories ADD COLUMN code VARCHAR(50) NULL;
    CREATE UNIQUE INDEX IF NOT EXISTS uq_categories_code ON thi_dua_categories(code) WHERE code IS NOT NULL;
  END IF;
END$$;

-- 3) Seed common sections if missing
INSERT INTO thi_dua_sections(name, sort_order) VALUES
  ('Đánh giá tiết học', 10),
  ('Chuyên cần', 20),
  ('Đồng phục', 30),
  ('Học tập', 40),
  ('Nề nếp - Tác phong - Đạo đức', 50),
  ('Chấp hành giao thông', 60),
  ('Vi phạm khác', 70)
ON CONFLICT (name) DO NOTHING;

-- 4) Mark "Mời PHHS" as severe (if exists)
UPDATE thi_dua_categories
SET is_severe = TRUE,
    code = COALESCE(code,'MOI_PHHS')
WHERE lower(name) LIKE '%mời%phụ%huynh%'
   OR lower(name) LIKE '%moi%phhs%'
   OR lower(name) LIKE '%moi%phu%huynh%';
