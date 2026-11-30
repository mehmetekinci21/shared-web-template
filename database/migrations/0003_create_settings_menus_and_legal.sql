-- ============================================================================
-- Migration 0003: Site settings, localized menus & legal documents / consents
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_unicode_ci)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` VARCHAR(120) NOT NULL,
  `setting_group` VARCHAR(64) NOT NULL DEFAULT 'general',
  `setting_value` LONGTEXT NOT NULL,
  `value_type` ENUM('string', 'int', 'bool', 'json') NOT NULL DEFAULT 'string',
  `is_public` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`setting_key`),
  KEY `idx_site_settings_group_public` (`setting_group`, `is_public`),
  CONSTRAINT `fk_site_settings_updated_by`
    FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `menus` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(100) NOT NULL,
  `location_code` VARCHAR(64) NOT NULL DEFAULT 'header',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_menus_slug` (`slug`),
  KEY `idx_menus_location_active` (`location_code`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `menu_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `menu_id` BIGINT UNSIGNED NOT NULL,
  `parent_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `url_path` VARCHAR(512) NOT NULL DEFAULT '/',
  `target_window` ENUM('_self', '_blank') NOT NULL DEFAULT '_self',
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_menu_items_menu_parent_sort` (`menu_id`, `parent_id`, `sort_order`),
  KEY `idx_menu_items_parent` (`parent_id`),
  CONSTRAINT `fk_menu_items_menu`
    FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_menu_items_parent`
    FOREIGN KEY (`parent_id`) REFERENCES `menu_items` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `menu_item_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `menu_item_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `label` VARCHAR(190) NOT NULL,
  `title_attr` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_menu_item_tr_item_locale` (`menu_item_id`, `locale_code`),
  KEY `idx_menu_item_tr_locale` (`locale_code`),
  CONSTRAINT `fk_menu_item_tr_item`
    FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_menu_item_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legal_documents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doc_type` VARCHAR(64) NOT NULL,
  `slug` VARCHAR(160) NOT NULL,
  `version_tag` VARCHAR(32) NOT NULL DEFAULT '1.0',
  `is_placeholder` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `published_at` DATETIME(6) NULL DEFAULT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_legal_documents_slug_ver` (`slug`, `version_tag`),
  KEY `idx_legal_documents_type_active` (`doc_type`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legal_document_translations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `legal_document_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `body_markdown` LONGTEXT NOT NULL,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_legal_doc_tr_doc_locale` (`legal_document_id`, `locale_code`),
  CONSTRAINT `fk_legal_doc_tr_doc`
    FOREIGN KEY (`legal_document_id`) REFERENCES `legal_documents` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_legal_doc_tr_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_consents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `legal_document_id` BIGINT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(24) NOT NULL,
  `consent_token` CHAR(64) NOT NULL,
  `accepted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `ip_address` VARBINARY(16) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_consents_user_doc` (`user_id`, `legal_document_id`),
  KEY `idx_user_consents_doc_accepted` (`legal_document_id`, `accepted_at`),
  CONSTRAINT `fk_user_consents_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_user_consents_doc`
    FOREIGN KEY (`legal_document_id`) REFERENCES `legal_documents` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_user_consents_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
