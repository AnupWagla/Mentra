-- Remove the discontinued Milestones feature.
-- Run this in phpMyAdmin (hosted database) AFTER uploading the updated code.
-- The projects.deadline column is no longer used by the code and can be
-- left in place harmlessly, or dropped manually with:
-- ALTER TABLE `projects` DROP COLUMN `deadline`;

DROP TABLE IF EXISTS `milestones`;
