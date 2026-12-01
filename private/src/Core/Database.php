<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

final readonly class DatabaseConfiguration
{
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
            || preg_match('/\Autf8mb4_[A-Za-z0-9_]+\z/D', $collation) !== 1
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

        return self::connect($configuration, true);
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
