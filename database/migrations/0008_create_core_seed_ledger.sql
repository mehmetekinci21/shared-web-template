-- ============================================================================
-- Migration 0008: Versioned, checksum-verified core seed ledger
-- Target RDBMS : MySQL 8.4 (InnoDB, utf8mb4, utf8mb4_0900_ai_ci)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `core_seed_ledger` (
  `seed_version` VARCHAR(32) NOT NULL,
  `source_checksum_sha256` CHAR(64) NOT NULL,
  `applied_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`seed_version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
