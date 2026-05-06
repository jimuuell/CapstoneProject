-- Migration: Add created_at column to availability table
-- This allows tracking when schedules were created for edit time restrictions

ALTER TABLE `availability` 
ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `is_active`;

-- Update existing rows to have a created_at timestamp (set to current time as we don't have historical data)
-- In production, you might want to set this to a past date to prevent immediate editing of old schedules
UPDATE `availability` SET `created_at` = CURRENT_TIMESTAMP WHERE `created_at` IS NULL;
