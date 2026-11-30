-- ============================================================================
-- Migration 0005: Posts, events, UI cards & form definitions / submissions
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_unicode_ci)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `posts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `author_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `featured_media_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `location_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `status` ENUM('draft', 'scheduled', 'published', 'archived') NOT NULL DEFAULT 'draft',
  `published_at` DATETIME(6) NULL DEFAULT NULL,
  `deleted_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_posts_uuid` (`uuid`),
  UNIQUE KEY `uq_posts_slug` (`slug`),
  KEY `idx_posts_status_published` (`status`, `published_at`),
  KEY `idx_posts_author` (`author_user_id`),
  KEY `idx_posts_featured_media` (`featured_media_id`),
  KEY `idx_posts_location` (`location_id`),
  CONSTRAINT `fk_posts_author`
    FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_posts_featured_media`
    FOREIGN KEY (`featured_media_id`) REFERENCES `media_assets` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_posts_location`
    FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `post_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `excerpt` TEXT NULL DEFAULT NULL,
  `body_markdown` LONGTEXT NULL DEFAULT NULL,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_post_tr_post_locale` (`post_id`, `locale_code`),
  KEY `idx_post_tr_locale_title` (`locale_code`, `title`),
  FULLTEXT KEY `ft_post_tr_search` (`title`, `excerpt`, `body_markdown`),
  CONSTRAINT `fk_post_tr_post`
    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_post_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `organizer_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `cover_media_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `location_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `starts_at` DATETIME(6) NOT NULL,
  `ends_at` DATETIME(6) NULL DEFAULT NULL,
  `timezone_name` VARCHAR(64) NOT NULL DEFAULT 'UTC',
  `status` ENUM('draft', 'published', 'cancelled', 'completed') NOT NULL DEFAULT 'draft',
  `deleted_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_events_uuid` (`uuid`),
  UNIQUE KEY `uq_events_slug` (`slug`),
  KEY `idx_events_starts_status` (`starts_at`, `status`),
  KEY `idx_events_organizer` (`organizer_user_id`),
  KEY `idx_events_cover_media` (`cover_media_id`),
  KEY `idx_events_location` (`location_id`),
  CONSTRAINT `fk_events_organizer`
    FOREIGN KEY (`organizer_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_events_cover_media`
    FOREIGN KEY (`cover_media_id`) REFERENCES `media_assets` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_events_location`
    FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `event_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `summary` TEXT NULL DEFAULT NULL,
  `description_markdown` LONGTEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_event_tr_event_locale` (`event_id`, `locale_code`),
  FULLTEXT KEY `ft_event_tr_search` (`title`, `summary`, `description_markdown`),
  CONSTRAINT `fk_event_tr_event`
    FOREIGN KEY (`event_id`) REFERENCES `events` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_event_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cards` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `card_group` VARCHAR(80) NOT NULL DEFAULT 'showcase',
  `media_asset_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `link_url` VARCHAR(512) NULL DEFAULT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `deleted_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cards_uuid` (`uuid`),
  KEY `idx_cards_group_active_sort` (`card_group`, `is_active`, `sort_order`),
  KEY `idx_cards_media` (`media_asset_id`),
  CONSTRAINT `fk_cards_media`
    FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `card_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `subtitle` VARCHAR(255) NULL DEFAULT NULL,
  `body_text` TEXT NULL DEFAULT NULL,
  `cta_label` VARCHAR(120) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_card_tr_card_locale` (`card_id`, `locale_code`),
  CONSTRAINT `fk_card_tr_card`
    FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_card_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `form_definitions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(120) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `show_in_menu` TINYINT(1) NOT NULL DEFAULT 0,
  `show_in_contact` TINYINT(1) NOT NULL DEFAULT 0,
  `require_kvkk_consent` TINYINT(1) NOT NULL DEFAULT 1,
  `schema_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_definitions_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `form_submissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `form_definition_id` BIGINT UNSIGNED NOT NULL,
  `submitted_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locale_code` VARCHAR(24) NULL DEFAULT NULL,
  `payload_json` JSON NOT NULL,
  `review_status` ENUM('new', 'reviewing', 'approved', 'rejected', 'archived') NOT NULL DEFAULT 'new',
  `ip_address` VARBINARY(16) NULL DEFAULT NULL,
  `submitted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_submissions_uuid` (`uuid`),
  KEY `idx_form_submissions_form_time` (`form_definition_id`, `submitted_at`),
  KEY `idx_form_submissions_user` (`submitted_by_user_id`),
  KEY `idx_form_submissions_locale` (`locale_code`),
  CONSTRAINT `fk_form_submissions_form`
    FOREIGN KEY (`form_definition_id`) REFERENCES `form_definitions` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_form_submissions_user`
    FOREIGN KEY (`submitted_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_form_submissions_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
