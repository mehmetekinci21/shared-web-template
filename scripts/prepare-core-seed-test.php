<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\DatabaseConfiguration;
use Tests\Integration\CoreSeedTestSchema;

require_once dirname(__DIR__) . '/private/src/Core/Database.php';
require_once dirname(__DIR__) . '/tests/Integration/CoreSeedTestSchema.php';

final class CoreSeedTestFixtureSetupException extends RuntimeException
{
}

final class CoreSeedTestFixtureBootstrap
{
    /**
     * @return array<int, array{key: string, checksum: string, contents: string}>
     */
    private static function migrationFiles(string $migrationDirectory): array
    {
        $files = [];
        foreach (range(1, 8) as $sequence) {
            $matches = glob(sprintf('%s/%04d_*.sql', $migrationDirectory, $sequence));
            if (!is_array($matches) || count($matches) !== 1) {
                throw new CoreSeedTestFixtureSetupException('The local migration inventory is incomplete.');
            }
            $path = $matches[0];
            $contents = file_get_contents($path);
            if (!is_string($contents) || trim($contents) === '') {
                throw new CoreSeedTestFixtureSetupException('A required migration source is unreadable.');
            }
            $files[$sequence] = [
                'key' => basename($path),
                'checksum' => hash('sha256', $contents),
                'contents' => $contents,
            ];
        }

        if (!hash_equals(CoreSeedTestSchema::APPROVED_0007_SHA256, $files[7]['checksum'])) {
            throw new CoreSeedTestFixtureSetupException('The fixed migration 0007 source fingerprint changed.');
        }

        return $files;
    }

    /**
     * @param array<int, array{key: string, checksum: string, contents: string}> $migrationFiles
     * @return array<string, array<string, mixed>>
     */
    private static function verifiedSourceLedger(PDO $source, array $migrationFiles): array
    {
        $statement = $source->query(
            'SELECT id, migration_key, batch_no, checksum_sha256, execution_ms, status, '
            . 'error_message, applied_by, applied_at FROM schema_migrations ORDER BY id',
        );
        if ($statement === false) {
            throw new CoreSeedTestFixtureSetupException('The source migration ledger could not be read.');
        }
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== count(CoreSeedTestSchema::EXPECTED_SOURCE_MIGRATION_SEQUENCES)) {
            throw new CoreSeedTestFixtureSetupException('The source must have exactly migrations 0001 through 0007 applied.');
        }

        $ledgerByKey = [];
        $normalizedRows = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new CoreSeedTestFixtureSetupException('The source migration ledger is malformed.');
            }
            $normalizedRow = [];
            foreach ($row as $column => $value) {
                if (!is_string($column)) {
                    throw new CoreSeedTestFixtureSetupException('The source migration ledger is malformed.');
                }
                $normalizedRow[$column] = $value;
            }
            $normalizedRows[] = $normalizedRow;
            $key = $normalizedRow['migration_key'] ?? null;
            $checksum = $normalizedRow['checksum_sha256'] ?? null;
            if (
                !is_string($key)
                || !is_string($checksum)
                || !isset($normalizedRow['status'])
                || $normalizedRow['status'] !== 'applied'
                || isset($ledgerByKey[$key])
            ) {
                throw new CoreSeedTestFixtureSetupException('The source migration ledger is malformed.');
            }
            $ledgerByKey[$key] = $normalizedRow;
        }

        $expectedSourceKeys = [];
        foreach (CoreSeedTestSchema::EXPECTED_SOURCE_MIGRATION_SEQUENCES as $sequence) {
            $migration = $migrationFiles[$sequence];
            $expectedSourceKeys[] = $migration['key'];
            $row = $ledgerByKey[$migration['key']] ?? null;
            if (
                !is_string($row['checksum_sha256'] ?? null)
                || !hash_equals($migration['checksum'], $row['checksum_sha256'])
            ) {
                throw new CoreSeedTestFixtureSetupException('The source migration ledger does not match local sources.');
            }
        }
        foreach ($normalizedRows as $index => $sourceRow) {
            $sequence = CoreSeedTestSchema::EXPECTED_SOURCE_MIGRATION_SEQUENCES[$index];
            if (
                ($sourceRow['migration_key'] ?? null) !== $migrationFiles[$sequence]['key']
                || !is_numeric($sourceRow['id'] ?? null)
                || (int) $sourceRow['id'] !== $sequence
            ) {
                throw new CoreSeedTestFixtureSetupException('The source migration ledger order is not canonical.');
            }
        }
        if (
            count($ledgerByKey) !== count($expectedSourceKeys)
            || isset($ledgerByKey[$migrationFiles[8]['key']])
        ) {
            throw new CoreSeedTestFixtureSetupException('The source ledger must omit migration 0008.');
        }

        return $ledgerByKey;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function schemaObjects(PDO $connection, string $schema): array
    {
        $statement = $connection->prepare(
            'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.tables WHERE TABLE_SCHEMA = :schema_name',
        );
        if ($statement === false) {
            throw new CoreSeedTestFixtureSetupException('Schema objects could not be inspected.');
        }
        $statement->execute([':schema_name' => $schema]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $objects = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new CoreSeedTestFixtureSetupException('Schema objects could not be inspected.');
            }
            $object = [];
            foreach ($row as $column => $value) {
                if (!is_string($column)) {
                    throw new CoreSeedTestFixtureSetupException('Schema objects could not be inspected.');
                }
                $object[$column] = $value;
            }
            $objects[] = $object;
        }

        return $objects;
    }

    private static function assertNoProceduresOrTriggers(PDO $connection, string $schema): void
    {
        foreach ([
            'SELECT COUNT(*) FROM information_schema.routines WHERE ROUTINE_SCHEMA = :schema_name',
            'SELECT COUNT(*) FROM information_schema.triggers WHERE TRIGGER_SCHEMA = :schema_name',
            'SELECT COUNT(*) FROM information_schema.events WHERE EVENT_SCHEMA = :schema_name',
        ] as $query) {
            $statement = $connection->prepare($query);
            if ($statement === false) {
                throw new CoreSeedTestFixtureSetupException('Schema objects could not be inspected.');
            }
            $statement->execute([':schema_name' => $schema]);
            if ((int) $statement->fetchColumn() !== 0) {
                throw new CoreSeedTestFixtureSetupException('Unexpected routine, trigger or event exists in a fixture schema.');
            }
        }
    }

    private static function assertCurrentSchema(PDO $connection, string $expectedSchema): void
    {
        $statement = $connection->query('SELECT DATABASE()');
        if ($statement === false || $statement->fetchColumn() !== $expectedSchema) {
            throw new CoreSeedTestFixtureSetupException('A database connection selected an unexpected schema.');
        }
    }

    private static function assertCanonicalSchemaCollation(PDO $connection, string $schema): void
    {
        $statement = $connection->prepare(
            'SELECT DEFAULT_COLLATION_NAME FROM information_schema.schemata WHERE SCHEMA_NAME = :schema_name',
        );
        if ($statement === false) {
            throw new CoreSeedTestFixtureSetupException('A database schema could not be verified.');
        }
        $statement->execute([':schema_name' => $schema]);
        if ($statement->fetchColumn() !== DatabaseConfiguration::REQUIRED_COLLATION) {
            throw new CoreSeedTestFixtureSetupException('A database schema does not use the canonical collation.');
        }
    }

    /**
     * @param array<string, array<string, mixed>> $sourceLedger
     */
    private static function copyLedgerRowsOneThroughSix(PDO $target, array $sourceLedger): void
    {
        $insert = $target->prepare(<<<'SQL'
INSERT INTO schema_migrations
  (id, migration_key, batch_no, checksum_sha256, execution_ms, status, error_message, applied_by, applied_at)
VALUES
  (:id, :migration_key, :batch_no, :checksum_sha256, :execution_ms, :status, :error_message, :applied_by, :applied_at)
SQL);
        if ($insert === false) {
            throw new CoreSeedTestFixtureSetupException('The test migration ledger could not be prepared.');
        }

        foreach (array_slice(CoreSeedTestSchema::EXPECTED_SOURCE_MIGRATION_SEQUENCES, 0, 6) as $sequence) {
            $key = sprintf('%04d_', $sequence);
            $matches = array_filter(
                array_keys($sourceLedger),
                static fn (string $ledgerKey): bool => str_starts_with($ledgerKey, $key),
            );
            if (count($matches) !== 1) {
                throw new CoreSeedTestFixtureSetupException('A source migration ledger row is missing.');
            }
            $migrationKey = array_values($matches)[0];
            $row = $sourceLedger[$migrationKey];
            $requiredColumns = [
                'id',
                'migration_key',
                'batch_no',
                'checksum_sha256',
                'execution_ms',
                'status',
                'error_message',
                'applied_by',
                'applied_at',
            ];
            $parameters = [];
            foreach ($requiredColumns as $column) {
                if (!array_key_exists($column, $row)) {
                    throw new CoreSeedTestFixtureSetupException('A source migration ledger row is incomplete.');
                }
                $parameters[':' . $column] = $row[$column];
            }
            $insert->execute($parameters);
        }
    }

    /**
     * @param array<int, array{key: string, checksum: string, contents: string}> $migrationFiles
     */
    private static function applyMigrationEight(PDO $target, array $migrationFiles): void
    {
        $target->exec($migrationFiles[8]['contents']);
        self::assertCurrentSchema($target, CoreSeedTestSchema::TEST_SCHEMA);
    }

    /**
     * @param array<int, array{key: string, checksum: string, contents: string}> $migrationFiles
     */
    private static function recordMigrationEight(PDO $target, array $migrationFiles): void
    {
        $insert = $target->prepare(<<<'SQL'
INSERT INTO schema_migrations
  (id, migration_key, batch_no, checksum_sha256, execution_ms, status, error_message, applied_by)
VALUES
  (8, :migration_key, 1, :checksum_sha256, 0, 'applied', NULL, 'fixture:prepare-core-seed-test')
SQL);
        if ($insert === false) {
            throw new CoreSeedTestFixtureSetupException('Migration 0008 history could not be recorded.');
        }
        $insert->execute([
            ':migration_key' => $migrationFiles[8]['key'],
            ':checksum_sha256' => $migrationFiles[8]['checksum'],
        ]);
    }

    /**
     * @param array<string, array<string, mixed>> $sourceLedger
     * @param array<int, array{key: string, checksum: string, contents: string}> $migrationFiles
     */
    private static function createStructureAndHistory(
        PDO $source,
        PDO $target,
        array $sourceLedger,
        array $migrationFiles,
    ): void {
        foreach (CoreSeedTestSchema::SOURCE_TABLES_IN_COPY_ORDER as $table) {
            $statement = $source->query(sprintf('SHOW CREATE TABLE `%s`', $table));
            if ($statement === false) {
                throw new CoreSeedTestFixtureSetupException('A verified source table definition could not be read.');
            }
            $row = $statement->fetch(PDO::FETCH_NUM);
            $createSql = $row[1] ?? null;
            if (
                !is_string($createSql)
                || !str_starts_with($createSql, 'CREATE TABLE `' . $table . '`')
                || str_contains($createSql, CoreSeedTestSchema::SOURCE_SCHEMA)
            ) {
                throw new CoreSeedTestFixtureSetupException('A source table definition is not safe to copy.');
            }
            $target->exec($createSql);
            self::assertCurrentSchema($target, CoreSeedTestSchema::TEST_SCHEMA);
        }

        self::applyMigrationEight($target, $migrationFiles);
        if (!$target->beginTransaction()) {
            throw new CoreSeedTestFixtureSetupException('The test migration history transaction could not start.');
        }
        try {
            self::copyLedgerRowsOneThroughSix($target, $sourceLedger);
            self::recordMigrationEight($target, $migrationFiles);
            if (!$target->commit()) {
                throw new CoreSeedTestFixtureSetupException('The test migration history could not be committed.');
            }
        } catch (Throwable $exception) {
            if ($target->inTransaction()) {
                $target->rollBack();
            }
            throw $exception;
        }

        $statement = $target->query('SELECT migration_key FROM schema_migrations ORDER BY id');
        if ($statement === false) {
            throw new CoreSeedTestFixtureSetupException('The test migration history could not be verified.');
        }
        $actualKeys = $statement->fetchAll(PDO::FETCH_COLUMN);
        $expectedKeys = [];
        foreach (CoreSeedTestSchema::EXPECTED_TEST_MIGRATION_SEQUENCES as $sequence) {
            $expectedKeys[] = $migrationFiles[$sequence]['key'];
        }
        if (
            $actualKeys !== $expectedKeys
            || in_array($migrationFiles[7]['key'], $actualKeys, true)
        ) {
            throw new CoreSeedTestFixtureSetupException('The test history must contain 0001–0006 and 0008, with 0007 absent.');
        }
    }

    private static function verifyEmptySchema(PDO $connection, string $schema): void
    {
        if (self::schemaObjects($connection, $schema) !== []) {
            throw new CoreSeedTestFixtureSetupException(
                'The disposable target must contain no pre-existing tables, views or other table objects.',
            );
        }
        self::assertNoProceduresOrTriggers($connection, $schema);
        self::assertCanonicalSchemaCollation($connection, $schema);
    }

    /**
     * @param array<int, array{key: string, checksum: string, contents: string}> $migrationFiles
     * @return array<string, array<string, mixed>>
     */
    private static function verifyEmptySource(PDO $source, array $migrationFiles): array
    {
        $objects = self::schemaObjects($source, CoreSeedTestSchema::SOURCE_SCHEMA);
        $actualTables = [];
        foreach ($objects as $object) {
            $tableName = $object['TABLE_NAME'] ?? null;
            if (!is_string($tableName) || ($object['TABLE_TYPE'] ?? null) !== 'BASE TABLE') {
                throw new CoreSeedTestFixtureSetupException('The source schema contains an unexpected object.');
            }
            $actualTables[] = $tableName;
        }
        $expectedTables = CoreSeedTestSchema::SOURCE_TABLES_IN_COPY_ORDER;
        sort($actualTables);
        sort($expectedTables);
        if ($actualTables !== $expectedTables) {
            throw new CoreSeedTestFixtureSetupException('The source schema table inventory is not the expected migrated schema.');
        }
        self::assertNoProceduresOrTriggers($source, CoreSeedTestSchema::SOURCE_SCHEMA);
        self::assertCanonicalSchemaCollation($source, CoreSeedTestSchema::SOURCE_SCHEMA);

        foreach (CoreSeedTestSchema::SOURCE_TABLES_IN_COPY_ORDER as $table) {
            if ($table === 'schema_migrations') {
                continue;
            }
            $statement = $source->query(sprintf('SELECT COUNT(*) FROM `%s`', $table));
            if ($statement === false || (int) $statement->fetchColumn() !== 0) {
                throw new CoreSeedTestFixtureSetupException('The source development schema contains application data.');
            }
        }

        return self::verifiedSourceLedger($source, $migrationFiles);
    }

    public static function run(): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new CoreSeedTestFixtureSetupException('Fixture preparation is CLI-only.');
        }
        if (getenv('APP_ENV') !== 'local') {
            throw new CoreSeedTestFixtureSetupException('Fixture preparation requires APP_ENV=local.');
        }

        $sourceConfiguration = Database::configurationFromEnvironment();
        if (
            $sourceConfiguration->name !== CoreSeedTestSchema::SOURCE_SCHEMA
            || !$sourceConfiguration->isLocalHost()
        ) {
            throw new CoreSeedTestFixtureSetupException(
                'Fixture preparation requires loopback DB_HOST and DB_NAME=shared_web_template_dev.',
            );
        }
        $targetConfiguration = new DatabaseConfiguration(
            $sourceConfiguration->host,
            $sourceConfiguration->port,
            CoreSeedTestSchema::TEST_SCHEMA,
            $sourceConfiguration->user,
            $sourceConfiguration->password,
            $sourceConfiguration->charset,
            $sourceConfiguration->collation,
        );
        if (
            $targetConfiguration->name !== CoreSeedTestSchema::TEST_SCHEMA
            || !$targetConfiguration->isLocalHost()
        ) {
            throw new CoreSeedTestFixtureSetupException('Fixture preparation target verification failed.');
        }

        $source = Database::runtimeConnection($sourceConfiguration);
        $target = Database::runtimeConnection($targetConfiguration);
        self::assertCurrentSchema($source, CoreSeedTestSchema::SOURCE_SCHEMA);
        self::assertCurrentSchema($target, CoreSeedTestSchema::TEST_SCHEMA);

        $versionStatement = $source->query('SELECT VERSION()');
        $version = $versionStatement === false ? false : $versionStatement->fetchColumn();
        if (!is_string($version)) {
            throw new CoreSeedTestFixtureSetupException('The local MySQL server version could not be verified.');
        }
        Database::assertSupportedMySqlVersion($version);

        self::verifyEmptySchema($target, CoreSeedTestSchema::TEST_SCHEMA);
        $migrationDirectory = dirname(__DIR__) . '/database/migrations';
        $migrationFiles = self::migrationFiles($migrationDirectory);
        $sourceLedger = self::verifyEmptySource($source, $migrationFiles);
        self::createStructureAndHistory($source, $target, $sourceLedger, $migrationFiles);
    }
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

try {
    CoreSeedTestFixtureBootstrap::run();
    printf(
        "[ OK ] Disposable core-seed fixture prepared in %s; history is 0001–0006 plus 0008, with 0007 absent.\n",
        CoreSeedTestSchema::TEST_SCHEMA,
    );
} catch (CoreSeedTestFixtureSetupException $exception) {
    fwrite(STDERR, sprintf("Fixture preparation stopped: %s\n", $exception->getMessage()));
    exit(1);
} catch (Throwable) {
    fwrite(
        STDERR,
        "Fixture preparation failed; inspect the local schemas manually. No schema objects were removed.\n",
    );
    exit(1);
}
