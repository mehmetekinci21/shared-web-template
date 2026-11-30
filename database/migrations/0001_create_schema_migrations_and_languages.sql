-- ============================================================================
-- Migration 0001: Schema migrations ledger & multi-language architecture
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_unicode_ci)
-- Languages    : TR, EN, KU dialects (ku-kmr, ku-zza, ku-ckb) + dynamic locales
-- ============================================================================

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `migration_key` VARCHAR(190) NOT NULL,
  `batch_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `checksum_sha256` CHAR(64) NOT NULL,
  `execution_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('applied', 'failed') NOT NULL DEFAULT 'applied',
  `error_message` TEXT NULL DEFAULT NULL,
  `applied_by` VARCHAR(100) NULL DEFAULT NULL,
  `applied_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_schema_migrations_key` (`migration_key`),
  KEY `idx_schema_migrations_status_applied` (`status`, `applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `languages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `language_group` VARCHAR(24) NOT NULL DEFAULT 'custom',
  `dialect_code` VARCHAR(24) NULL DEFAULT NULL,
  `name_native` VARCHAR(120) NOT NULL,
  `name_english` VARCHAR(120) NOT NULL,
  `text_direction` ENUM('ltr', 'rtl') NOT NULL DEFAULT 'ltr',
  `fallback_locale_code` VARCHAR(24) NULL DEFAULT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_languages_code` (`code`),
  KEY `idx_languages_group_active_sort` (`language_group`, `is_active`, `sort_order`),
  KEY `idx_languages_fallback` (`fallback_locale_code`),
  CONSTRAINT `fk_languages_fallback`
    FOREIGN KEY (`fallback_locale_code`) REFERENCES `languages` (`code`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translation_entries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `locale_code` VARCHAR(24) NOT NULL,
  `domain_name` VARCHAR(80) NOT NULL DEFAULT 'common',
  `translation_key` VARCHAR(190) NOT NULL,
  `translation_value` MEDIUMTEXT NOT NULL,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_translation_locale_domain_key` (`locale_code`, `domain_name`, `translation_key`),
  KEY `idx_translation_domain_key` (`domain_name`, `translation_key`),
  CONSTRAINT `fk_translation_locale`
    FOREIGN KEY (`locale_code`) REFERENCES `languages` (`code`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
