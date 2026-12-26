ALTER TABLE `projects` ADD COLUMN IF NOT EXISTS `deadline` DATE DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `milestones` (
  `id`           int(11) NOT NULL AUTO_INCREMENT,
  `project_id`   int(11) NOT NULL,
  `title`        varchar(255) NOT NULL,
  `description`  text DEFAULT NULL,
  `due_date`     date DEFAULT NULL,
  `is_done`      tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` datetime DEFAULT NULL,
  `created_at`   timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_milestones_project` (`project_id`),
  KEY `idx_milestones_project_done` (`project_id`, `is_done`),
  CONSTRAINT `milestones_ibfk_1` FOREIGN KEY (`project_id`)
    REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
