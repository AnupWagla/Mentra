-- ============================================================
-- Mentra — Weekly Log migration
-- Run once in phpMyAdmin (SQL tab) on the `mentra` database.
-- Safe to re-run: IF NOT EXISTS (MariaDB).
-- One entry per project per week (week_start = Monday date).
-- ============================================================

CREATE TABLE IF NOT EXISTS `weekly_logs` (
  `id`          int(11) NOT NULL AUTO_INCREMENT,
  `project_id`  int(11) NOT NULL,
  `student_id`  int(11) NOT NULL,
  `week_start`  date NOT NULL,
  `work_done`   text NOT NULL,
  `problems`    text DEFAULT NULL,
  `next_week`   text DEFAULT NULL,
  `created_at`  timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at`  timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_weekly_project_week` (`project_id`, `week_start`),
  KEY `idx_weekly_student` (`student_id`),
  CONSTRAINT `weekly_logs_ibfk_1` FOREIGN KEY (`project_id`)
    REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `weekly_logs_ibfk_2` FOREIGN KEY (`student_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
