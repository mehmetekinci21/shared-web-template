<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

final readonly class DatabaseConfiguration
{
    public const string REQUIRED_COLLATION = 'utf8mb4_0900_ai_ci';

    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        public string $password,
        public string $charset,
        public string $collation,
    ) {
        if (
            $host === ''
            || preg_match('/\A[A-Za-z0-9.:-]+\z/D', $host) !== 1
            || $port < 1
            || $port > 65_535
            || preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $name) !== 1
            || $user === ''
            || strcasecmp($user, 'root') === 0
            || str_contains($user, "\0")
            || str_contains($password, "\0")
            || $charset !== 'utf8mb4'
            || $collation !== self::REQUIRED_COLLATION
        ) {
            throw new RuntimeException('Database configuration is invalid.');
        }
    }

    public function dsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->name,
            $this->charset,
        );
    }

    public function isLocalHost(): bool
    {
        return in_array(strtolower($this->host), ['localhost', '127.0.0.1', '::1'], true);
    }
}

final class Database
{
    public const string APPROVED_MIGRATION_SCHEMA = 'shared_web_template_dev';

    /**
     * @param array<string, string>|null $environment Optional process-environment seam for tests.
     */
    public static function configurationFromEnvironment(?array $environment = null): DatabaseConfiguration
    {
        $values = [];
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET', 'DB_COLLATION'] as $name) {
            $value = self::environmentValue($name, $environment);
            if ($value === null) {
                throw new RuntimeException('Required database configuration is missing.');
            }
            $values[$name] = $value;
        }

        $port = filter_var($values['DB_PORT'], FILTER_VALIDATE_INT);
        if ($port === false) {
            throw new RuntimeException('Database configuration is invalid.');
        }

        return new DatabaseConfiguration(
            $values['DB_HOST'],
            $port,
            $values['DB_NAME'],
            $values['DB_USER'],
            $values['DB_PASS'],
            $values['DB_CHARSET'],
            $values['DB_COLLATION'],
        );
    }

    public static function runtimeConnection(DatabaseConfiguration $configuration): PDO
    {
        return self::connect($configuration, false);
    }

    public static function migrationConnection(
        DatabaseConfiguration $configuration,
        ?string $applicationEnvironment,
    ): PDO
    {
        self::assertApprovedMigrationTarget($configuration, $applicationEnvironment);

        $connection = self::connect($configuration, true);
        try {
            $version = self::fetchSingleString($connection, 'SELECT VERSION()');
            self::assertSupportedMySqlVersion($version);

            $grantStatement = $connection->query('SHOW GRANTS FOR CURRENT_USER()');
            if ($grantStatement === false) {
                throw new RuntimeException('Migration database preflight failed.');
            }
            $grantRows = $grantStatement->fetchAll(PDO::FETCH_COLUMN);
            $grants = [];
            foreach ($grantRows as $grantRow) {
                if (!is_string($grantRow)) {
                    throw new RuntimeException('Migration database preflight failed.');
                }
                $grants[] = $grantRow;
            }
            self::assertMigrationGrantScope($grants);
        } catch (Throwable) {
            throw new RuntimeException('Migration database preflight failed.');
        }

        return $connection;
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function connectionOptions(bool $forMigrations): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            \Pdo\Mysql::ATTR_MULTI_STATEMENTS => $forMigrations,
        ];
    }

    public static function assertApprovedMigrationTarget(
        DatabaseConfiguration $configuration,
        ?string $applicationEnvironment,
    ): void {
        if (
            $applicationEnvironment !== 'local'
            || !$configuration->isLocalHost()
        ) {
            throw new RuntimeException('Migrations are restricted to an explicitly local database target.');
        }

        if ($configuration->name !== self::APPROVED_MIGRATION_SCHEMA) {
            throw new RuntimeException('Migrations require the approved local development schema.');
        }
    }

    public static function assertSupportedMySqlVersion(string $version): void
    {
        if (
            str_contains(strtolower($version), 'mariadb')
            || preg_match('/\A([0-9]+)\.([0-9]+)\.[0-9]+/', $version, $matches) !== 1
            || (int) $matches[1] < 8
            || ((int) $matches[1] === 8 && (int) $matches[2] < 4)
        ) {
            throw new RuntimeException('Migrations require MySQL 8.4 or newer.');
        }
    }

    /**
     * @param list<string> $grants
     */
    public static function assertMigrationGrantScope(array $grants): void
    {
        $allowedPrivileges = ['ALTER', 'CREATE', 'INSERT', 'REFERENCES', 'SELECT'];
        $grantedPrivileges = [];
        $usageGrantFound = false;

        foreach ($grants as $grant) {
            $grant = trim($grant);
            if (stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('Migration account privileges are invalid.');
            }
            if (preg_match('/\AGRANT\s+USAGE\s+ON\s+\*\.\*\s+TO\s+.+\z/iD', $grant) === 1) {
                if ($usageGrantFound) {
                    throw new RuntimeException('Migration account privileges are invalid.');
                }
                $usageGrantFound = true;
                continue;
            }

            if (
                preg_match(
                    '/\AGRANT\s+([A-Z][A-Z ,]*)\s+ON\s+`shared_web_template_dev`\.\*\s+TO\s+.+\z/iD',
                    $grant,
                    $matches,
                ) !== 1
            ) {
                throw new RuntimeException('Migration account privileges are invalid.');
            }

            $privileges = array_map('trim', explode(',', strtoupper($matches[1])));
            if (in_array('', $privileges, true)) {
                throw new RuntimeException('Migration account privileges are invalid.');
            }
            foreach ($privileges as $privilege) {
                if (!in_array($privilege, $allowedPrivileges, true)) {
                    throw new RuntimeException('Migration account privileges are invalid.');
                }
                $grantedPrivileges[$privilege] = true;
            }
        }

        if (
            !$usageGrantFound
            || count($grantedPrivileges) !== count($allowedPrivileges)
        ) {
            throw new RuntimeException('Migration account privileges are invalid.');
        }
        foreach ($allowedPrivileges as $privilege) {
            if (!isset($grantedPrivileges[$privilege])) {
                throw new RuntimeException('Migration account privileges are invalid.');
            }
        }
    }

    private static function connect(DatabaseConfiguration $configuration, bool $forMigrations): PDO
    {
        try {
            $connection = new PDO(
                $configuration->dsn(),
                $configuration->user,
                $configuration->password,
                self::connectionOptions($forMigrations),
            );
            $connection->exec(
                'SET NAMES ' . $configuration->charset . ' COLLATE ' . $configuration->collation,
            );
            $connection->exec("SET time_zone = '+00:00'");

            return $connection;
        } catch (Throwable) {
            throw new RuntimeException('Database connection or session initialization failed.');
        }
    }

    private static function fetchSingleString(PDO $connection, string $query): string
    {
        $statement = $connection->query($query);
        if ($statement === false) {
            throw new RuntimeException('Migration database preflight failed.');
        }

        $value = $statement->fetchColumn();
        if (!is_string($value)) {
            throw new RuntimeException('Migration database preflight failed.');
        }

        return $value;
    }

    /**
     * @param array<string, string>|null $environment
     */
    private static function environmentValue(string $name, ?array $environment): ?string
    {
        if ($environment !== null) {
            return array_key_exists($name, $environment) ? $environment[$name] : null;
        }

        $value = getenv($name);

        return is_string($value) ? $value : null;
    }
}
