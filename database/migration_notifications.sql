CREATE TABLE IF NOT EXISTS `notifications` (
  `id`         int(11) NOT NULL AUTO_INCREMENT,
  `user_id`    int(11) NOT NULL,
  `project_id` int(11) DEFAULT NULL,
  `type`       varchar(50) NOT NULL DEFAULT 'general',
  `message`    varchar(500) NOT NULL,
  `is_read`    tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`),
  KEY `idx_notifications_user_date` (`user_id`, `created_at`),
  KEY `idx_notifications_project` (`project_id`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`project_id`)
    REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
