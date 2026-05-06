-- Migration: Add queue email notification log table
-- This table tracks all email notifications sent to consultees when it's their turn in the queue

CREATE TABLE IF NOT EXISTS `queue_email_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `consultee_id` int(11) NOT NULL,
  `queue_number` int(11) NOT NULL,
  `status` enum('sent','failed','failed_no_link','failed_no_location') NOT NULL DEFAULT 'sent',
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_appointment` (`appointment_id`),
  KEY `idx_consultee` (`consultee_id`),
  KEY `idx_sent_at` (`sent_at`),
  UNIQUE KEY `unique_appointment_queue` (`appointment_id`, `queue_number`),
  CONSTRAINT `fk_queue_email_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_queue_email_consultee` FOREIGN KEY (`consultee_id`) REFERENCES `consultees` (`consultee_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
