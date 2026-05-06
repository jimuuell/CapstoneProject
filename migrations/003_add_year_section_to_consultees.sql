-- Migration: Add year_level, section, and course to consultees table
-- Date: 2026-01-20
-- Description: Add fields for student year level, section, and course

ALTER TABLE `consultees` 
ADD COLUMN `year_level` VARCHAR(20) DEFAULT NULL COMMENT 'Student year level (e.g., 1st Year, 2nd Year, 3rd Year, 4th Year)' AFTER `position`,
ADD COLUMN `section` VARCHAR(50) DEFAULT NULL COMMENT 'Student section (e.g., A, B, BSIT-3A)' AFTER `year_level`,
ADD COLUMN `course` VARCHAR(100) DEFAULT NULL COMMENT 'Student course/program (e.g., BSIT, BSCS, BSBA)' AFTER `section`;

-- Optional: Add index for faster queries
CREATE INDEX idx_year_section_course ON consultees(year_level, section, course);
