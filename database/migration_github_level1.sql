-- ============================================================
-- Mentra — GitHub Level-1 tracking migration
-- Run once in phpMyAdmin (SQL tab) on the `mentra` database.
-- Safe to re-run: every statement uses IF NOT EXISTS (MariaDB).
-- Covers: columns the current code already expects (from earlier
-- manual ALTERs) + the new GitHub Level-1 columns/table.
-- ============================================================

-- Columns already used by the code (were added manually before;
-- included here so a fresh setup from mentra.sql also works)
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `batch`      VARCHAR(20);
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `semester`   VARCHAR(20);
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_active`  TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `git_link` VARCHAR(500) DEFAULT NULL;
ALTER TABLE `project_versions` ADD COLUMN IF NOT EXISTS `git_link` VARCHAR(500) DEFAULT NULL;

-- GitHub Level-1: last-sync stats cached on the project row
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `github_last_sync`           DATETIME DEFAULT NULL;
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `github_last_commit_at`      DATETIME DEFAULT NULL;
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `github_last_commit_message` VARCHAR(255) DEFAULT NULL;
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `github_commits_30d`         INT NOT NULL DEFAULT 0;
ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `github_contributors`        INT DEFAULT NULL;

-- GitHub Level-1: daily commit counts (the heartbeat/ECG data source)
CREATE TABLE IF NOT EXISTS `github_activity` (
  `id`            int(11) NOT NULL AUTO_INCREMENT,
  `project_id`    int(11) NOT NULL,
  `activity_date` date NOT NULL,
  `commit_count`  int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gh_activity_project_date` (`project_id`, `activity_date`),
  KEY `idx_gh_activity_date` (`activity_date`),
  CONSTRAINT `github_activity_ibfk_1` FOREIGN KEY (`project_id`)
    REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
