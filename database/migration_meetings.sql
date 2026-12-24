-- ============================================================
-- Mentra — Meeting Requests migration
-- Run once in phpMyAdmin (SQL tab) on the `mentra` database.
-- Safe to re-run: IF NOT EXISTS (MariaDB).
-- Student requests -> supervisor approves/rejects/completes.
-- ============================================================

CREATE TABLE IF NOT EXISTS `meetings` (
  `id`            int(11) NOT NULL AUTO_INCREMENT,
  `project_id`    int(11) NOT NULL,
  `requested_by`  int(11) NOT NULL,
  `supervisor_id` int(11) DEFAULT NULL,
  `title`         varchar(255) NOT NULL,
  `purpose`       text DEFAULT NULL,
  `proposed_at`   datetime NOT NULL,
  `status`        enum('Pending','Approved','Rejected','Completed') NOT NULL DEFAULT 'Pending',
  `response_note` varchar(500) DEFAULT NULL,
  `created_at`    timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at`    timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_meetings_project` (`project_id`),
  KEY `idx_meetings_status` (`project_id`, `status`),
  CONSTRAINT `meetings_ibfk_1` FOREIGN KEY (`project_id`)
    REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `meetings_ibfk_2` FOREIGN KEY (`requested_by`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `meetings_ibfk_3` FOREIGN KEY (`supervisor_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
