-- Migration: Add announcement targeting support
-- Allows announcements to be public or targeted to specific year/course/section combinations

-- Create announcement_targets table to store visibility targets
CREATE TABLE IF NOT EXISTS `announcement_targets` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `announcement_id` int(11) NOT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Public to all, 0 = Targeted',
  `year_level` varchar(20) DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  UNIQUE KEY `unique_target` (`announcement_id`, `year_level`, `course`, `section`),
  FOREIGN KEY (`announcement_id`) REFERENCES `announcements`(`announcement_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Note: If an announcement is set as public, is_public should be 1 and other fields can be NULL
-- Multiple rows can exist for one announcement with different year/course/section combinations
