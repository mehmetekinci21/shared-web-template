-- ============================================================================
-- Migration 0006: Content revisions, audit logs & HTTP redirects
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_unicode_ci)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `record_revisions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` VARCHAR(64) NOT NULL,
  `entity_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NULL DEFAULT NULL,
  `revision_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `snapshot_json` JSON NOT NULL,
  `change_summary` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_record_revisions_entity_rev` (`entity_type`, `entity_id`, `locale_code`, `revision_number`),
  KEY `idx_record_revisions_lookup` (`entity_type`, `entity_id`, `created_at`),
  KEY `idx_record_revisions_actor` (`actor_user_id`),
  CONSTRAINT `fk_record_revisions_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_record_revisions_actor`
    FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `event_name` VARCHAR(120) NOT NULL,
  `risk_level` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'low',
  `target_type` VARCHAR(80) NULL DEFAULT NULL,
  `target_id` VARCHAR(120) NULL DEFAULT NULL,
  `context_json` JSON NULL DEFAULT NULL,
  `ip_address` VARBINARY(16) NULL DEFAULT NULL,
  `user_agent_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_audit_logs_actor_created` (`actor_user_id`, `created_at`),
  KEY `idx_audit_logs_event_created` (`event_name`, `created_at`),
  KEY `idx_audit_logs_target` (`target_type`, `target_id`),
  CONSTRAINT `fk_audit_logs_actor`
    FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `url_redirects` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_path` VARCHAR(512) NOT NULL,
  `target_url` VARCHAR(1024) NOT NULL,
  `http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 301,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `hit_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `last_hit_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_url_redirects_source_path` (`source_path`),
  KEY `idx_url_redirects_active_status` (`is_active`, `http_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
