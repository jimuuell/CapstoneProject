-- Migration: Add course to consultees table
-- Date: 2026-01-20
-- Description: Add course/program field for students

-- Check if year_level and section already exist, if not add them first
-- If you already ran migration 003, you only need the course column

-- Add course column
ALTER TABLE `consultees` 
ADD COLUMN `course` VARCHAR(100) DEFAULT NULL COMMENT 'Student course/program (e.g., BSIT, BSCS, BSBA)' AFTER `section`;

-- Update index to include course
DROP INDEX IF EXISTS idx_year_section ON consultees;
CREATE INDEX idx_year_section_course ON consultees(year_level, section, course);
