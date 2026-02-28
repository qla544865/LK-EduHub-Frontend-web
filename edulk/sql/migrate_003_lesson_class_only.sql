-- Ensure "Đánh giá tiết học" categories are CLASS scope (not student)
ALTER TABLE thi_dua_categories
  ADD COLUMN IF NOT EXISTS scope VARCHAR(20) DEFAULT 'CLASS';

UPDATE thi_dua_categories c
SET scope='CLASS'
FROM thi_dua_sections s
WHERE c.section_id = s.section_id
  AND s.name ILIKE '%đánh giá tiết học%';
