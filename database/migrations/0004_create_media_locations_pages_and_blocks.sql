-- ============================================================================
-- Migration 0004: Media assets (public/private), locations, pages & blocks
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_unicode_ci)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `media_assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `owner_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `visibility` ENUM('public', 'private') NOT NULL DEFAULT 'public',
  `storage_rel_path` VARCHAR(512) NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(128) NOT NULL,
  `file_size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `checksum_sha256` CHAR(64) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `width_px` INT UNSIGNED NULL DEFAULT NULL,
  `height_px` INT UNSIGNED NULL DEFAULT NULL,
  `duration_ms` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_media_assets_uuid` (`uuid`),
  UNIQUE KEY `uq_media_assets_checksum_vis` (`checksum_sha256`, `visibility`),
  KEY `idx_media_assets_owner_vis` (`owner_user_id`, `visibility`),
  CONSTRAINT `fk_media_assets_owner`
    FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `locations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `slug` VARCHAR(160) NOT NULL,
  `country_code` CHAR(2) NOT NULL DEFAULT 'TR',
  `admin_area` VARCHAR(120) NULL DEFAULT NULL,
  `city_name` VARCHAR(120) NULL DEFAULT NULL,
  `postal_code` VARCHAR(32) NULL DEFAULT NULL,
  `latitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `google_maps_url` VARCHAR(1024) NULL DEFAULT NULL,
  `map_iframe_url` VARCHAR(1024) NULL DEFAULT NULL,
  `show_in_contact` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_locations_uuid` (`uuid`),
  UNIQUE KEY `uq_locations_slug` (`slug`),
  KEY `idx_locations_country_city` (`country_code`, `city_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `location_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `location_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `label` VARCHAR(190) NOT NULL,
  `address_line` VARCHAR(255) NULL DEFAULT NULL,
  `notes` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_location_tr_loc_locale` (`location_id`, `locale_code`),
  CONSTRAINT `fk_location_tr_location`
    FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_location_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `parent_page_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `author_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `template_key` VARCHAR(80) NOT NULL DEFAULT 'default',
  `status` ENUM('draft', 'published', 'scheduled', 'archived') NOT NULL DEFAULT 'draft',
  `published_at` DATETIME(6) NULL DEFAULT NULL,
  `expires_at` DATETIME(6) NULL DEFAULT NULL,
  `deleted_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pages_uuid` (`uuid`),
  UNIQUE KEY `uq_pages_slug` (`slug`),
  KEY `idx_pages_status_published` (`status`, `published_at`),
  KEY `idx_pages_parent` (`parent_page_id`),
  CONSTRAINT `fk_pages_parent`
    FOREIGN KEY (`parent_page_id`) REFERENCES `pages` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pages_author`
    FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `meta_description` VARCHAR(512) NULL DEFAULT NULL,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_page_tr_page_locale` (`page_id`, `locale_code`),
  FULLTEXT KEY `ft_page_tr_title_desc` (`title`, `meta_description`),
  CONSTRAINT `fk_page_tr_page`
    FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_page_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_blocks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_id` BIGINT UNSIGNED NOT NULL,
  `block_type` VARCHAR(80) NOT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `settings_json` JSON NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_page_blocks_page_sort` (`page_id`, `sort_order`),
  CONSTRAINT `fk_page_blocks_page`
    FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_block_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_block_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `heading` VARCHAR(255) NULL DEFAULT NULL,
  `content_body` LONGTEXT NULL DEFAULT NULL,
  `media_asset_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_page_block_tr_block_locale` (`page_block_id`, `locale_code`),
  KEY `idx_page_block_tr_media` (`media_asset_id`),
  CONSTRAINT `fk_page_block_tr_block`
    FOREIGN KEY (`page_block_id`) REFERENCES `page_blocks` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_page_block_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_page_block_tr_media`
    FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
