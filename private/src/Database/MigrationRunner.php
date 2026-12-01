<?php

declare(strict_types=1);

namespace App\Database;

use App\Core\Database;
use PDO;
use PDOStatement;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

final class MigrationException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}

final readonly class MigrationFile
{
    public function __construct(
        public int $sequence,
        public string $key,
        public string $path,
        public string $contents,
        public string $checksum,
    ) {
    }
}

final readonly class MigrationRunResult
{
    /**
     * @param list<string> $applied
     * @param list<string> $alreadyApplied
     */
    public function __construct(
        public array $applied,
        public array $alreadyApplied,
    ) {
    }
}

interface MigrationConnection
{
    /**
     * @param array<string, int|string> $parameters
     * @return list<array<string, mixed>>
     */
    public function fetchAllPrepared(string $sql, array $parameters = []): array;

    /**
     * @param array<string, int|string|null> $parameters
     */
    public function executePrepared(string $sql, array $parameters = []): int;

    public function executeMigrationSql(string $sql): void;

    public function createMigrationLedger(): void;
}

final class PdoMigrationConnection implements MigrationConnection
{
    private const string CREATE_LEDGER_SQL = <<<'SQL'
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
        SQL;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function fetchAllPrepared(string $sql, array $parameters = []): array
    {
        $statement = $this->prepare($sql);
        $statement->execute($parameters);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $normalizedRows = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuntimeException('Database query returned malformed rows.');
            }
            $normalizedRow = [];
            foreach ($row as $column => $value) {
                if (!is_string($column)) {
                    throw new RuntimeException('Database query returned malformed columns.');
                }
                $normalizedRow[$column] = $value;
            }
            $normalizedRows[] = $normalizedRow;
        }

        return $normalizedRows;
    }

    public function executePrepared(string $sql, array $parameters = []): int
    {
        $statement = $this->prepare($sql);
        $statement->execute($parameters);

        return $statement->rowCount();
    }

    public function executeMigrationSql(string $sql): void
    {
        if ($this->pdo->exec($sql) === false) {
            throw new RuntimeException('Migration SQL execution failed.');
        }
    }

    public function createMigrationLedger(): void
    {
        if ($this->pdo->exec(self::CREATE_LEDGER_SQL) === false) {
            throw new RuntimeException('Migration ledger initialization failed.');
        }
    }

    private function prepare(string $sql): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Database query preparation failed.');
        }

        return $statement;
    }
}

final class MigrationRunner
{
    public const string APPROVED_SCHEMA = Database::APPROVED_MIGRATION_SCHEMA;
    private const string LOCK_NAME = 'app_migration_lock';
    private const int LOCK_TIMEOUT_SECONDS = 15;
    private const string COLLATION_MIGRATION_KEY = '0007_convert_collation_to_utf8mb4_0900_ai_ci.sql';
    private const string COLLATION_MIGRATION_SHA256 = '996d10e08d3a2292cc1b46eada3d6ee11d1b71ffe1a3ffe74ce61283d18b4c80';
    private const int COLLATION_TABLE_COUNT = 34;
    private const string APPLIED_LEDGER_QUERY = <<<'SQL'
        SELECT migration_key, batch_no, checksum_sha256, execution_ms, status, error_message, applied_by, applied_at
        FROM schema_migrations
        ORDER BY id ASC
        SQL;

    public function __construct(
        private readonly MigrationConnection $connection,
        private readonly string $migrationDirectory,
    ) {
    }

    /**
     * @throws MigrationException
     */
    public function run(
        string $schemaName = self::APPROVED_SCHEMA,
        string $appliedBy = 'cli:migrate',
    ): MigrationRunResult {
        if ($schemaName !== self::APPROVED_SCHEMA) {
            throw new MigrationException(
                'UNSAFE_TARGET',
                'Migrations require the approved local development schema.',
            );
        }
        if ($appliedBy === '' || strlen($appliedBy) > 100 || preg_match('/[\x00-\x1F\x7F]/', $appliedBy) === 1) {
            throw new MigrationException('INVALID_SOURCE', 'Migration source metadata is invalid.');
        }

        $migrations = self::discoverMigrations($this->migrationDirectory);
        $lockAcquired = false;
        $result = null;
        $failure = null;

        try {
            $lockRows = $this->connection->fetchAllPrepared(
                'SELECT GET_LOCK(:lock_name, :timeout_seconds) AS lock_acquired',
                [':lock_name' => self::LOCK_NAME, ':timeout_seconds' => self::LOCK_TIMEOUT_SECONDS],
            );
            if (!self::lockResultIsOne($lockRows, 'lock_acquired')) {
                throw new MigrationException(
                    'MIGRATION_LOCK_FAILED',
                    'Could not acquire the migration lock within the allowed time.',
                );
            }
            $lockAcquired = true;

            try {
                $result = $this->runLocked($migrations, $schemaName, $appliedBy);
            } catch (Throwable $exception) {
                $failure = self::safeFailure($exception);
            }
        } catch (Throwable $exception) {
            $failure = self::safeFailure($exception);
        } finally {
            if ($lockAcquired) {
                try {
                    $releaseRows = $this->connection->fetchAllPrepared(
                        'SELECT RELEASE_LOCK(:lock_name) AS lock_released',
                        [':lock_name' => self::LOCK_NAME],
                    );
                    if (!self::lockResultIsOne($releaseRows, 'lock_released')) {
                        throw new RuntimeException('Migration lock release was not confirmed.');
                    }
                } catch (Throwable) {
                    $failure = new MigrationException(
                        'MIGRATION_LOCK_RELEASE_FAILED',
                        $failure === null
                            ? 'Migration lock release could not be confirmed.'
                            : 'Migration failed and lock release could not be confirmed; inspect the schema before retrying.',
                    );
                }
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
        if ($result === null) {
            throw new MigrationException('MIGRATION_FAILED', 'Migration execution did not complete.');
        }

        return $result;
    }

    /**
     * Discover only repository SQL files, validate safe paths and require a contiguous 0001-based sequence.
     *
     * @return list<MigrationFile>
     * @throws MigrationException
     */
    public static function discoverMigrations(string $migrationDirectory): array
    {
        $root = realpath($migrationDirectory);
        if ($root === false || !is_dir($root)) {
            throw new MigrationException('MIGRATION_INVENTORY_INVALID', 'Migration directory is unavailable.');
        }

        $migrations = [];
        try {
            foreach (new \DirectoryIterator($root) as $entry) {
                if ($entry->isDot()) {
                    continue;
                }
                $filename = $entry->getFilename();
                if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'sql') {
                    if (preg_match('/\A[0-9]{4}_/', $filename) === 1) {
                        throw new MigrationException(
                            'MIGRATION_INVENTORY_INVALID',
                            'A numbered migration file does not use the required SQL extension.',
                        );
                    }
                    continue;
                }
                if (
                    !$entry->isFile()
                    || $entry->isLink()
                    || preg_match('/\A([0-9]{4})_[a-z0-9][a-z0-9_-]*\.sql\z/D', $filename, $matches) !== 1
                ) {
                    throw new MigrationException(
                        'MIGRATION_INVENTORY_INVALID',
                        'A migration filename or file type is invalid.',
                    );
                }

                $sequence = (int) $matches[1];
                $path = realpath($entry->getPathname());
                if (
                    $path === false
                    || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
                    || basename($path) !== $filename
                ) {
                    throw new MigrationException('MIGRATION_INVENTORY_INVALID', 'A migration path is unsafe.');
                }

                $contents = file_get_contents($path);
                if (!is_string($contents) || trim($contents) === '') {
                    throw new MigrationException('MIGRATION_INVENTORY_INVALID', 'A migration file is empty or unreadable.');
                }

                $migrations[] = new MigrationFile(
                    $sequence,
                    $filename,
                    $path,
                    $contents,
                    hash('sha256', $contents),
                );
            }
        } catch (MigrationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new MigrationException('MIGRATION_INVENTORY_INVALID', 'Migration inventory could not be read safely.');
        }

        usort(
            $migrations,
            static fn (MigrationFile $left, MigrationFile $right): int => $left->sequence <=> $right->sequence,
        );

        $expectedSequence = 1;
        foreach ($migrations as $migration) {
            if ($migration->sequence !== $expectedSequence) {
                $reason = $migration->sequence < $expectedSequence ? 'duplicate order' : 'sequence gap';
                throw new MigrationException(
                    'MIGRATION_INVENTORY_INVALID',
                    sprintf('Migration inventory has a %s at order %04d.', $reason, $migration->sequence),
                );
            }
            $expectedSequence++;
        }

        if ($migrations === []) {
            throw new MigrationException('MIGRATION_INVENTORY_INVALID', 'No migration files were found.');
        }

        return $migrations;
    }

    /**
     * @param list<MigrationFile> $migrations
     */
    private function runLocked(array $migrations, string $schemaName, string $appliedBy): MigrationRunResult
    {
        $tableRows = $this->connection->fetchAllPrepared(
            'SELECT TABLE_NAME AS table_name FROM information_schema.tables WHERE table_schema = :schema_name',
            [':schema_name' => $schemaName],
        );
        $tableNames = [];
        foreach ($tableRows as $row) {
            $tableName = $row['table_name'] ?? null;
            if (!is_string($tableName)) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Database table inventory is malformed.');
            }
            $tableNames[] = $tableName;
        }

        if ($tableNames === []) {
            try {
                $this->connection->createMigrationLedger();
            } catch (Throwable) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger could not be initialized.');
            }
        } elseif (!in_array('schema_migrations', $tableNames, true)) {
            throw new MigrationException(
                'MIGRATION_LEDGER_INVALID',
                'The target schema is not empty and has no migration ledger; inspect it before proceeding.',
            );
        }

        try {
            $ledgerRows = $this->connection->fetchAllPrepared(self::APPLIED_LEDGER_QUERY);
        } catch (Throwable) {
            throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger could not be read or is malformed.');
        }
        if ($ledgerRows === [] && count($tableNames) > 1) {
            throw new MigrationException(
                'MIGRATION_LEDGER_INVALID',
                'The target schema contains untracked tables; inspect it before proceeding.',
            );
        }

        [$alreadyAppliedCount, $batchNumber] = self::validateLedger($ledgerRows, $migrations);
        $alreadyApplied = [];
        for ($index = 0; $index < $alreadyAppliedCount; $index++) {
            $alreadyApplied[] = $migrations[$index]->key;
        }

        if ($alreadyAppliedCount === count($migrations)) {
            return new MigrationRunResult([], $alreadyApplied);
        }

        $batchNumber++;
        $applied = [];
        for ($index = $alreadyAppliedCount, $count = count($migrations); $index < $count; $index++) {
            $migration = $migrations[$index];
            if ($migration->sequence === 7) {
                if ($migration->key !== self::COLLATION_MIGRATION_KEY) {
                    throw new MigrationException(
                        'COLLATION_MIGRATION_SCOPE_INVALID',
                        'Migration 0007 must retain its approved filename.',
                    );
                }
                $this->assertApprovedCollationMigration($migration);
                $this->assertEmptyCollationTarget($migration->contents, $schemaName);
            }
            $startedAt = hrtime(true);

            try {
                $this->connection->executeMigrationSql($migration->contents);
            } catch (Throwable) {
                $executionMilliseconds = self::elapsedMilliseconds($startedAt);
                try {
                    $this->writeLedgerRow(
                        $migration,
                        $batchNumber,
                        $executionMilliseconds,
                        'failed',
                        'Migration execution failed; manual inspection is required.',
                        $appliedBy,
                    );
                } catch (Throwable) {
                    throw new MigrationException(
                        'MIGRATION_LEDGER_WRITE_FAILED',
                        sprintf(
                            'Migration %s failed and its failure state could not be recorded; inspect partial DDL before retrying.',
                            $migration->key,
                        ),
                    );
                }

                throw new MigrationException(
                    'MIGRATION_FAILED',
                    sprintf(
                        'Migration %s failed; MySQL may have committed partial DDL. Inspect the schema before any retry.',
                        $migration->key,
                    ),
                );
            }

            try {
                $this->writeLedgerRow(
                    $migration,
                    $batchNumber,
                    self::elapsedMilliseconds($startedAt),
                    'applied',
                    null,
                    $appliedBy,
                );
            } catch (Throwable) {
                throw new MigrationException(
                    'MIGRATION_LEDGER_WRITE_FAILED',
                    sprintf(
                        'Migration %s ran but its applied state could not be confirmed; inspect the schema before retrying.',
                        $migration->key,
                    ),
                );
            }
            $applied[] = $migration->key;
        }

        return new MigrationRunResult($applied, $alreadyApplied);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<MigrationFile> $migrations
     * @return array{int, int} Applied prefix length and last batch number.
     */
    private static function validateLedger(array $rows, array $migrations): array
    {
        $migrationsByKey = [];
        foreach ($migrations as $migration) {
            $migrationsByKey[$migration->key] = $migration;
        }

        $seen = [];
        $expectedIndex = 0;
        $lastBatch = 0;

        foreach ($rows as $row) {
            $key = $row['migration_key'] ?? null;
            $status = $row['status'] ?? null;
            if (!is_string($key) || !isset($migrationsByKey[$key])) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger contains an unknown entry.');
            }
            if (isset($seen[$key])) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger contains a duplicate entry.');
            }
            $seen[$key] = true;

            if ($status === 'failed') {
                throw new MigrationException(
                    'MIGRATION_LEDGER_FAILED',
                    sprintf('Migration %s is recorded as failed; inspect the schema before proceeding.', $key),
                );
            }
            if ($status !== 'applied') {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger contains an unknown status.');
            }
            if (!isset($migrations[$expectedIndex]) || $migrations[$expectedIndex]->key !== $key) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Applied migration history is not a contiguous prefix.');
            }

            $checksum = $row['checksum_sha256'] ?? null;
            if (!is_string($checksum) || preg_match('/\A[a-f0-9]{64}\z/D', $checksum) !== 1) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger checksum is malformed.');
            }
            if (!hash_equals($migrationsByKey[$key]->checksum, $checksum)) {
                throw new MigrationException(
                    'CHECKSUM_MISMATCH',
                    sprintf('Applied migration %s differs from its recorded checksum.', $key),
                );
            }

            $batch = self::nonNegativeInteger($row['batch_no'] ?? null);
            $execution = self::nonNegativeInteger($row['execution_ms'] ?? null);
            $appliedAt = $row['applied_at'] ?? null;
            $errorMessage = $row['error_message'] ?? null;
            $appliedBy = $row['applied_by'] ?? null;
            if (
                $batch === null
                || $batch < 1
                || $batch < $lastBatch
                || $execution === null
                || !is_string($appliedAt)
                || !self::isValidAppliedAt($appliedAt)
                || $errorMessage !== null
                || ($appliedBy !== null && (
                    !is_string($appliedBy)
                    || strlen($appliedBy) > 100
                    || preg_match('/[\x00-\x1F\x7F]/', $appliedBy) === 1
                ))
            ) {
                throw new MigrationException('MIGRATION_LEDGER_INVALID', 'Migration ledger entry is malformed.');
            }

            $lastBatch = $batch;
            $expectedIndex++;
        }

        return [$expectedIndex, $lastBatch];
    }

    private function assertEmptyCollationTarget(string $migrationSql, string $schemaName): void
    {
        preg_match_all(
            '/^ALTER TABLE `shared_web_template_dev`\.`([A-Za-z0-9_]+)` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;$/m',
            $migrationSql,
            $matches,
        );
        $conversionTables = $matches[1];
        if (
            count($conversionTables) !== self::COLLATION_TABLE_COUNT
            || count(array_unique($conversionTables)) !== self::COLLATION_TABLE_COUNT
        ) {
            throw new MigrationException(
                'COLLATION_MIGRATION_SCOPE_INVALID',
                'Collation migration does not match the approved table scope.',
            );
        }

        $actualRows = $this->connection->fetchAllPrepared(
            'SELECT TABLE_NAME AS table_name FROM information_schema.tables WHERE table_schema = :schema_name',
            [':schema_name' => $schemaName],
        );
        $actualTables = [];
        foreach ($actualRows as $row) {
            $tableName = $row['table_name'] ?? null;
            if (!is_string($tableName)) {
                throw new MigrationException(
                    'COLLATION_MIGRATION_SCOPE_INVALID',
                    'Collation migration target inventory is malformed.',
                );
            }
            $actualTables[] = $tableName;
        }

        $expectedTables = $conversionTables;
        sort($expectedTables, SORT_STRING);
        sort($actualTables, SORT_STRING);
        if ($actualTables !== $expectedTables) {
            throw new MigrationException(
                'COLLATION_MIGRATION_SCOPE_INVALID',
                'Collation migration requires the exact approved table inventory.',
            );
        }

        foreach ($conversionTables as $tableName) {
            if ($tableName === 'schema_migrations') {
                continue;
            }
            $rows = $this->connection->fetchAllPrepared(
                sprintf(
                    'SELECT 1 AS row_exists FROM `%s`.`%s` LIMIT 1',
                    $schemaName,
                    $tableName,
                ),
            );
            if ($rows !== []) {
                throw new MigrationException(
                    'COLLATION_TARGET_NOT_EMPTY',
                    'Collation migration requires all application tables to be empty.',
                );
            }
        }
    }

    private function assertApprovedCollationMigration(MigrationFile $migration): void
    {
        if (!hash_equals(self::COLLATION_MIGRATION_SHA256, $migration->checksum)) {
            throw new MigrationException(
                'COLLATION_MIGRATION_SCOPE_INVALID',
                'Collation migration differs from the approved statement set.',
            );
        }
    }

    private function writeLedgerRow(
        MigrationFile $migration,
        int $batchNumber,
        int $executionMilliseconds,
        string $status,
        ?string $errorMessage,
        string $appliedBy,
    ): void {
        $affectedRows = $this->connection->executePrepared(
            <<<'SQL'
                INSERT INTO schema_migrations
                    (migration_key, batch_no, checksum_sha256, execution_ms, status, error_message, applied_by)
                VALUES
                    (:migration_key, :batch_no, :checksum_sha256, :execution_ms, :status, :error_message, :applied_by)
                SQL,
            [
                ':migration_key' => $migration->key,
                ':batch_no' => $batchNumber,
                ':checksum_sha256' => $migration->checksum,
                ':execution_ms' => $executionMilliseconds,
                ':status' => $status,
                ':error_message' => $errorMessage,
                ':applied_by' => $appliedBy,
            ],
        );
        if ($affectedRows !== 1) {
            throw new RuntimeException('Migration ledger row was not written.');
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function lockResultIsOne(array $rows, string $column): bool
    {
        if (count($rows) !== 1) {
            return false;
        }
        $value = $rows[0][$column] ?? null;

        return $value === 1 || $value === '1';
    }

    private static function elapsedMilliseconds(int $startedAt): int
    {
        return max(0, (int) ceil((hrtime(true) - $startedAt) / 1_000_000));
    }

    private static function nonNegativeInteger(mixed $value): ?int
    {
        if (!is_int($value) && (!is_string($value) || preg_match('/\A[0-9]+\z/D', $value) !== 1)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false || $integer < 0 ? null : $integer;
    }

    private static function isValidAppliedAt(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    private static function safeFailure(Throwable $exception): MigrationException
    {
        if ($exception instanceof MigrationException) {
            return $exception;
        }

        return new MigrationException(
            'DATABASE_OPERATION_FAILED',
            'A migration database operation failed; credentials and driver details are withheld.',
        );
    }
}
