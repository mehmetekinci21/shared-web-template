<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;
use RuntimeException;
use Throwable;

final class SeedException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

interface SeedLock
{
    public function acquire(PDO $pdo): void;

    public function release(PDO $pdo): void;
}

interface CoreSeedVersion
{
    public function run(PDO $pdo): void;
}

final readonly class PdoSeedLock implements SeedLock
{
    private const string LOCK_NAME = 'app_core_seed_lock';
    private const int LOCK_TIMEOUT_SECONDS = 15;

    public function acquire(PDO $pdo): void
    {
        $statement = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout_seconds)');
        if ($statement === false) {
            throw new SeedException('SEED_LOCK_FAILED', 'Could not prepare the core seed lock.');
        }
        $statement->execute([
            ':lock_name' => self::LOCK_NAME,
            ':timeout_seconds' => self::LOCK_TIMEOUT_SECONDS,
        ]);
        $acquired = $statement->fetchColumn();
        if ($acquired !== 1 && $acquired !== '1') {
            throw new SeedException('SEED_LOCK_FAILED', 'Could not acquire the core seed lock.');
        }
    }

    public function release(PDO $pdo): void
    {
        $statement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
        if ($statement === false) {
            throw new SeedException('SEED_LOCK_RELEASE_FAILED', 'Could not prepare core seed lock release.');
        }
        $statement->execute([':lock_name' => self::LOCK_NAME]);
        $released = $statement->fetchColumn();
        if ($released !== 1 && $released !== '1') {
            throw new SeedException('SEED_LOCK_RELEASE_FAILED', 'Core seed lock release was not confirmed.');
        }
    }
}

final readonly class CoreSeeder
{
    public const string VERSION = '0001';

    /**
     * Append a new version with its own immutable implementation and source files.
     * The checksum covers this entry's version ID, class, ordered source-file names and raw bytes.
     * It intentionally excludes this dispatcher and other version entries: never edit an applied
     * entry or its files, and never add prior steps to a later implementation. Dispatcher behavior
     * is frozen; a future runner-protocol change needs a separate versioned implementation included
     * in that new version's source files, while earlier dispatch behavior remains unchanged. Applied
     * versions are skipped and must never be replayed.
     *
     * @var array<string, array{source_files: list<string>, class: class-string<CoreSeedVersion>}>
     */
    private const array VERSIONS = [
        '0001' => [
            'source_files' => [
                '0001_seed_languages_and_rbac.php',
                '0002_seed_settings_menus_and_translations.php',
                '0001_seed_version.php',
            ],
            'class' => SeedVersion0001::class,
        ],
    ];

    public function __construct(
        private ?SeedLock $lock = null,
    ) {
    }

    public function run(PDO $pdo): void
    {
        $lock = $this->lock ?? new PdoSeedLock();
        $lock->acquire($pdo);

        $transactionStarted = false;
        $failure = null;
        try {
            if (!$pdo->beginTransaction()) {
                throw new SeedException('SEED_TRANSACTION_FAILED', 'Could not start the core seed transaction.');
            }
            $transactionStarted = true;
            $ledgerStatement = $pdo->prepare(
                'SELECT seed_version, source_checksum_sha256 FROM core_seed_ledger ORDER BY seed_version',
            );
            if ($ledgerStatement === false) {
                throw new SeedException('SEED_LEDGER_READ_FAILED', 'Could not prepare core seed ledger lookup.');
            }
            $ledgerStatement->execute();
            $ledgerRows = $ledgerStatement->fetchAll(PDO::FETCH_ASSOC);
            $appliedVersions = [];
            foreach ($ledgerRows as $row) {
                if (!is_array($row)) {
                    throw new SeedException('SEED_LEDGER_INVALID', 'Core seed ledger returned a malformed row.');
                }
                $version = $row['seed_version'] ?? null;
                $checksum = $row['source_checksum_sha256'] ?? null;
                if (
                    !is_string($version)
                    || !isset(self::VERSIONS[$version])
                    || !is_string($checksum)
                    || preg_match('/\A[a-f0-9]{64}\z/D', $checksum) !== 1
                    || isset($appliedVersions[$version])
                ) {
                    throw new SeedException('SEED_LEDGER_INVALID', 'Core seed ledger contains an unknown or malformed entry.');
                }
                $appliedVersions[$version] = $checksum;
            }

            foreach (self::VERSIONS as $version => $definition) {
                $checksum = $this->sourceChecksum(
                    $version,
                    $definition['class'],
                    $definition['source_files'],
                );
                if (isset($appliedVersions[$version])) {
                    if (!hash_equals($checksum, $appliedVersions[$version])) {
                        throw new SeedException(
                            'SEED_CHECKSUM_MISMATCH',
                            sprintf(
                                'Applied core seed version %s changed; add a new version before changing defaults.',
                                $version,
                            ),
                        );
                    }
                    continue;
                }

                foreach ($definition['source_files'] as $sourceFile) {
                    require_once __DIR__ . DIRECTORY_SEPARATOR . $sourceFile;
                }
                $versionClass = $definition['class'];
                (new $versionClass())->run($pdo);

                $insertLedger = $pdo->prepare(<<<'SQL'
INSERT INTO core_seed_ledger (seed_version, source_checksum_sha256)
VALUES (:seed_version, :source_checksum_sha256)
SQL);
                if ($insertLedger === false) {
                    throw new SeedException('SEED_LEDGER_WRITE_FAILED', 'Could not prepare core seed ledger insert.');
                }
                $insertLedger->execute([
                    ':seed_version' => $version,
                    ':source_checksum_sha256' => $checksum,
                ]);
            }

            if (!$pdo->commit()) {
                throw new SeedException('SEED_TRANSACTION_FAILED', 'Core seed transaction could not be committed.');
            }
            $transactionStarted = false;
        } catch (Throwable $exception) {
            $failure = $exception;
            if ($transactionStarted && $pdo->inTransaction()) {
                try {
                    if (!$pdo->rollBack()) {
                        throw new RuntimeException('Rollback returned false.');
                    }
                } catch (Throwable $rollbackFailure) {
                    $failure = new SeedException(
                        'SEED_ROLLBACK_FAILED',
                        'Core seed failed and its transaction rollback could not be confirmed.',
                        $rollbackFailure,
                    );
                }
            }
        }

        try {
            $lock->release($pdo);
        } catch (Throwable $releaseFailure) {
            $failure = new SeedException(
                'SEED_LOCK_RELEASE_FAILED',
                $failure === null
                    ? 'Core seed completed but lock release could not be confirmed.'
                    : 'Core seed failed and lock release could not be confirmed.',
                $failure ?? $releaseFailure,
            );
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * @param list<string> $sourceFiles
     */
    private function sourceChecksum(string $version, string $versionClass, array $sourceFiles): string
    {
        $context = hash_init('sha256');
        hash_update($context, $version . "\0" . $versionClass . "\0");

        foreach ($sourceFiles as $filename) {
            $contents = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . $filename);
            if (!is_string($contents)) {
                throw new SeedException('SEED_SOURCE_UNAVAILABLE', 'A core seed source file could not be read.');
            }
            hash_update($context, $filename . "\0" . $contents . "\0");
        }

        return hash_final($context);
    }
}
