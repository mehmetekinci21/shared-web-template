<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\RequestException;
use App\Core\Response;
use App\Core\Router;
use App\Core\Database;
use App\Core\DatabaseConfiguration;
use App\Database\MigrationConnection;
use App\Database\MigrationException;
use App\Database\MigrationRunner;
use App\Database\PdoMigrationConnection;
use SharedWebTemplate\Seeds\CoreSeeder;
use SharedWebTemplate\Seeds\SeedException;
use SharedWebTemplate\Seeds\SeedLock;
use Tests\Integration\CoreSeedTestSchema;

require_once dirname(__DIR__, 2) . '/private/src/Core/Request.php';
require_once dirname(__DIR__, 2) . '/private/src/Core/Response.php';
require_once dirname(__DIR__, 2) . '/private/src/Core/Router.php';
require_once dirname(__DIR__, 2) . '/private/src/Core/Database.php';
require_once dirname(__DIR__, 2) . '/private/src/Database/MigrationRunner.php';
require_once dirname(__DIR__, 2) . '/database/seeds/core_seed.php';
require_once dirname(__DIR__, 2) . '/database/seeds/0001_seed_languages_and_rbac.php';
require_once dirname(__DIR__, 2) . '/database/seeds/0002_seed_settings_menus_and_translations.php';
require_once dirname(__DIR__) . '/Integration/CoreSeedTestSchema.php';

/** @throws RuntimeException */
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @throws RuntimeException */
function same(mixed $expected, mixed $actual, string $message): void
{
    check($expected === $actual, $message);
}

/** @var list<array{string, Closure(): void}> $tests */
$tests = [];
$tests[] = ['JSON parsing and null distinction', static function (): void {
    $jsonRequest = new Request('post', '/api/v1/items', [], [], 'application/json; charset=utf-8', '{"name":"test"}');
    same('POST', $jsonRequest->method(), 'Request methods must be normalized.');
    check($jsonRequest->hasJsonBody(), 'A JSON object must be marked present.');
    check($jsonRequest->jsonBody() instanceof stdClass, 'JSON objects must remain objects.');

    $emptyRequest = new Request('POST', '/api/v1/items');
    check(!$emptyRequest->hasJsonBody(), 'An empty body must not be a JSON body.');
    same(null, $emptyRequest->jsonBody(), 'An empty body accessor returns null.');

    $nullRequest = new Request('POST', '/api/v1/items', [], [], 'application/json', 'null');
    check($nullRequest->hasJsonBody(), 'JSON null must be distinguished from an empty body.');
    same(null, $nullRequest->jsonBody(), 'JSON null must decode to null.');
}];
$tests[] = ['URL-encoded parsing', static function (): void {
    $request = new Request(
        'POST',
        '/api/v1/items?source=query',
        [],
        [],
        'application/x-www-form-urlencoded',
        'title=hello+world&enabled=1',
    );
    same('query', $request->query()['source'] ?? null, 'URI query parameters must be represented.');
    same('hello world', $request->form()['title'] ?? null, 'URL-encoded values must be parsed.');
    same('1', $request->form()['enabled'] ?? null, 'URL-encoded scalar values must be preserved.');
}];
$tests[] = ['Stable request parsing errors', static function (): void {
    foreach (
        [
            ['application/json', '{', 400, 'INVALID_JSON'],
            ['multipart/form-data; boundary=unit', 'file=x', 415, 'UNSUPPORTED_MEDIA_TYPE'],
        ] as [$contentType, $body, $status, $code]
    ) {
        try {
            new Request('POST', '/api/v1/items', [], [], $contentType, $body);
            throw new RuntimeException('Invalid request input was accepted.');
        } catch (RequestException $exception) {
            same($status, $exception->httpStatus, 'Request errors must use stable statuses.');
            same($code, $exception->errorCode, 'Request errors must use stable codes.');
        }
    }

    try {
        new Request('POST', '/api/v1/items', [], [], 'application/json', '12345', 4);
        throw new RuntimeException('An oversized body was accepted.');
    } catch (RequestException $exception) {
        same(413, $exception->httpStatus, 'Oversized bodies must use 413.');
        same('PAYLOAD_TOO_LARGE', $exception->errorCode, 'Oversized bodies must use a stable code.');
    }
}];
$tests[] = ['Bounded request stream reading ignores Content-Length', static function (): void {
    $originalServer = $_SERVER;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/v1/items';
    $_SERVER['CONTENT_TYPE'] = 'application/json';
    $_SERVER['CONTENT_LENGTH'] = '1';

    $stream = fopen('php://memory', 'r+');
    if ($stream === false) {
        throw new RuntimeException('Unable to create an in-memory stream.');
    }

    fwrite($stream, '{"long":"body"}');
    rewind($stream);

    try {
        Request::fromGlobals(4, $stream);
        throw new RuntimeException('An oversized streamed body was accepted.');
    } catch (RequestException $exception) {
        same('PAYLOAD_TOO_LARGE', $exception->errorCode, 'The body limit must be authoritative.');
        same(5, ftell($stream), 'The body reader must consume no more than limit + 1 bytes.');
    } finally {
        fclose($stream);
        $_SERVER = $originalServer;
    }
}];
$tests[] = ['Response envelope, empty objects, headers and encoding failures', static function (): void {
    $response = Response::success(['status' => 'ok']);
    $envelope = json_decode($response->body());
    check($envelope instanceof stdClass, 'The response envelope must be a JSON object.');
    same(true, $envelope->ok, 'Success responses must set ok=true.');
    check($envelope->meta instanceof stdClass, 'Empty meta must serialize as an object.');
    same(null, $envelope->error, 'Success responses must set error=null.');
    same('application/json; charset=utf-8', $response->headers()['Content-Type'] ?? null, 'JSON content type is required.');
    same('no-store', $response->headers()['Cache-Control'] ?? null, 'Responses must not be cached.');
    same('nosniff', $response->headers()['X-Content-Type-Options'] ?? null, 'nosniff is required.');
    same('no-referrer', $response->headers()['Referrer-Policy'] ?? null, 'Referrer-Policy is required.');
    same(
        "default-src 'none'; frame-ancestors 'none'",
        $response->headers()['Content-Security-Policy'] ?? null,
        'The API CSP must match the contract.',
    );

    $error = json_decode(Response::error(400, 'INVALID_JSON', 'Invalid JSON request body.')->body());
    check($error instanceof stdClass && $error->error->fields instanceof stdClass, 'Empty error fields must serialize as an object.');

    try {
        Response::success(NAN);
        throw new RuntimeException('JSON encoding failure was silently accepted.');
    } catch (JsonException) {
        // Expected: encoding errors must remain explicit.
    }
}];
$tests[] = ['Exact routing, 404, 405 Allow and HEAD', static function (): void {
    $router = new Router();
    $calls = 0;
    $router->map('GET', '/api/v1/health', static function () use (&$calls): Response {
        $calls++;
        return Response::success(['status' => 'ok']);
    });
    $router->map('POST', '/api/v1/write', static fn (Request $request): Response => Response::success(null));

    $get = $router->dispatch(new Request('GET', '/api/v1/health'));
    same(200, $get->status(), 'GET must dispatch to its exact route.');
    same(1, $calls, 'A matching handler must run once.');

    $head = $router->dispatch(new Request('HEAD', '/api/v1/health'));
    same(200, $head->status(), 'HEAD must use the GET route status.');
    same('', $head->body(), 'HEAD responses must be bodyless.');
    same($get->headers(), $head->headers(), 'HEAD must preserve GET response headers.');
    same(2, $calls, 'HEAD must invoke the GET handler once.');

    $missing = $router->dispatch(new Request('GET', '/api/v1/missing'));
    same(404, $missing->status(), 'Unknown paths must return 404.');
    same('', $router->dispatch(new Request('HEAD', '/api/v1/missing'))->body(), 'Unknown HEAD paths must be bodyless.');

    $wrongMethod = $router->dispatch(new Request('POST', '/api/v1/health'));
    same(405, $wrongMethod->status(), 'Known paths with an unsupported method must return 405.');
    same('GET, HEAD', $wrongMethod->headers()['Allow'] ?? null, '405 must include the supported methods.');
    $headMethodError = $router->dispatch(new Request('HEAD', '/api/v1/write'));
    same(405, $headMethodError->status(), 'HEAD without a GET route must remain method-not-allowed.');
    same('', $headMethodError->body(), 'HEAD method errors must be bodyless.');
}];
$tests[] = ['Database configuration validation and connection modes', static function (): void {
    $environment = [
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_NAME' => 'shared_web_template_dev',
        'DB_USER' => 'migration_user',
        'DB_PASS' => '',
        'DB_CHARSET' => 'utf8mb4',
        'DB_COLLATION' => DatabaseConfiguration::REQUIRED_COLLATION,
    ];
    $configuration = Database::configurationFromEnvironment($environment);
    same('shared_web_template_dev', $configuration->name, 'Database name must use DB_NAME.');
    same(
        'utf8mb4_0900_ai_ci',
        $configuration->collation,
        'Database configuration must require the canonical MySQL 8.4 collation.',
    );
    Database::assertSupportedMySqlVersion('8.4.13');
    Database::assertSupportedMySqlVersion('9.0.0');
    foreach (['8.3.8', '10.11.6-MariaDB', 'unknown'] as $unsupportedVersion) {
        $rejected = false;
        try {
            Database::assertSupportedMySqlVersion($unsupportedVersion);
        } catch (RuntimeException) {
            $rejected = true;
        }
        check($rejected, 'Migration preflight must reject unsupported database versions.');
    }

    $validMigrationGrants = [
        'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
        'GRANT ALTER, CREATE, INSERT, REFERENCES, SELECT ON `shared_web_template_dev`.* TO `migration_user`@`localhost`',
    ];
    Database::assertMigrationGrantScope($validMigrationGrants);
    foreach (
        [
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT ALTER, CREATE, INSERT, REFERENCES, SELECT ON *.* TO `migration_user`@`localhost`',
            ],
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT ALTER, CREATE, INSERT, REFERENCES, SELECT ON `other_schema`.* TO `migration_user`@`localhost`',
            ],
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT ALTER, CREATE, DROP, INSERT, REFERENCES, SELECT ON `shared_web_template_dev`.* TO `migration_user`@`localhost`',
            ],
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT CREATE, INSERT, REFERENCES, SELECT ON `shared_web_template_dev`.* TO `migration_user`@`localhost`',
            ],
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT ALTER, CREATE, INSERT, REFERENCES, SELECT ON `shared_web_template_dev`.* TO `migration_user`@`localhost` WITH GRANT OPTION',
            ],
            [
                'GRANT USAGE ON *.* TO `migration_user`@`localhost`',
                'GRANT `migration_role`@`localhost` TO `migration_user`@`localhost`',
                'GRANT ALTER, CREATE, INSERT, REFERENCES, SELECT ON `shared_web_template_dev`.* TO `migration_user`@`localhost`',
            ],
        ] as $invalidGrantSet
    ) {
        $rejected = false;
        try {
            Database::assertMigrationGrantScope($invalidGrantSet);
        } catch (RuntimeException) {
            $rejected = true;
        }
        check($rejected, 'Migration preflight must reject global, extra, missing, or role privileges.');
    }

    $ledgerSql = (new ReflectionClass(PdoMigrationConnection::class))
        ->getReflectionConstant('CREATE_LEDGER_SQL')
        ->getValue();
    check(
        str_contains($ledgerSql, 'COLLATE=utf8mb4_0900_ai_ci'),
        'A fresh migration ledger must use the canonical collation.',
    );
    same(
        false,
        Database::connectionOptions(false)[\Pdo\Mysql::ATTR_MULTI_STATEMENTS],
        'Runtime connections must disable multi-statements.',
    );
    same(
        true,
        Database::connectionOptions(true)[\Pdo\Mysql::ATTR_MULTI_STATEMENTS],
        'Only the migration connection may enable multi-statements.',
    );
    same(false, Database::connectionOptions(false)[PDO::ATTR_EMULATE_PREPARES], 'Emulated prepares must remain disabled.');
    same(PDO::ERRMODE_EXCEPTION, Database::connectionOptions(true)[PDO::ATTR_ERRMODE], 'PDO errors must throw.');

    foreach (
        [
            array_diff_key($environment, ['DB_PASS' => true]),
            array_replace($environment, ['DB_PORT' => '3306;host=elsewhere']),
            array_replace($environment, ['DB_NAME' => 'other-schema']),
            array_replace($environment, ['DB_USER' => 'root']),
            array_replace($environment, ['DB_CHARSET' => 'utf8; DROP TABLE users']),
            array_replace($environment, ['DB_COLLATION' => 'utf8mb4_unicode_ci']),
        ] as $invalidEnvironment
    ) {
        $rejected = false;
        try {
            Database::configurationFromEnvironment($invalidEnvironment);
        } catch (RuntimeException $exception) {
            $rejected = true;
            check(
                !str_contains($exception->getMessage(), 'DB_PASS'),
                'Configuration errors must not reveal credential configuration names.',
            );
        }
        check($rejected, 'Invalid database configuration must fail explicitly.');
    }

    $local = new DatabaseConfiguration(
        'localhost',
        3306,
        'shared_web_template_dev',
        'user',
        '',
        'utf8mb4',
        DatabaseConfiguration::REQUIRED_COLLATION,
    );
    Database::assertApprovedMigrationTarget($local, 'local');
    foreach (
        [
            [
                new DatabaseConfiguration(
                    'db.example.invalid',
                    3306,
                    'shared_web_template_dev',
                    'user',
                    '',
                    'utf8mb4',
                    DatabaseConfiguration::REQUIRED_COLLATION,
                ),
                'local',
            ],
            [$local, 'production'],
        ] as [$target, $environmentName]
    ) {
        try {
            Database::migrationConnection($target, $environmentName);
            throw new RuntimeException('An unsafe connection target reached PDO.');
        } catch (RuntimeException $exception) {
            check(
                str_contains($exception->getMessage(), 'Migrations'),
                'Migration connection must reject unsafe targets before connecting.',
            );
        }
    }

    foreach (
        [
            [
                new DatabaseConfiguration(
                    'db.example.invalid',
                    3306,
                    'shared_web_template_dev',
                    'user',
                    '',
                    'utf8mb4',
                    DatabaseConfiguration::REQUIRED_COLLATION,
                ),
                'local',
            ],
            [$local, 'production'],
            [
                new DatabaseConfiguration(
                    '127.0.0.1',
                    3306,
                    'other_schema',
                    'user',
                    '',
                    'utf8mb4',
                    DatabaseConfiguration::REQUIRED_COLLATION,
                ),
                'local',
            ],
        ] as [$target, $environmentName]
    ) {
        try {
            Database::assertApprovedMigrationTarget($target, $environmentName);
            throw new RuntimeException('An unsafe migration target was accepted.');
        } catch (RuntimeException $exception) {
            check(
                str_contains($exception->getMessage(), 'Migrations'),
                'Unsafe migration targets must fail with a generic safe message.',
            );
        }
    }
}];
$tests[] = ['Migration CLI fails closed without environment configuration', static function (): void {
    $projectRoot = dirname(__DIR__, 2);
    $process = proc_open(
        [PHP_BINARY, $projectRoot . '/scripts/migrate.php'],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $projectRoot,
        [],
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the isolated migration CLI check.');
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    same(1, $exitCode, 'The migration CLI must fail when configuration is absent.');
    same('', $stdout, 'The migration CLI must not report success without configuration.');
    same(
        'Migration stopped; check local configuration and database availability. Credentials are not displayed.',
        trim($stderr),
        'The migration CLI must return a generic credential-safe failure.',
    );
}];
$tests[] = ['Core seed integration rejects the main schema and non-loopback hosts before connecting', static function (): void {
    $projectRoot = dirname(__DIR__, 2);
    foreach (
        [
            [
                'DB_HOST' => '127.0.0.1',
                'DB_NAME' => 'shared_web_template_dev',
            ],
            [
                'DB_HOST' => '192.0.2.10',
                'DB_NAME' => 'shared_web_template_seed_test',
            ],
        ] as $target
    ) {
        $environment = [
            'APP_ENV' => 'local',
            'DB_HOST' => $target['DB_HOST'],
            'DB_PORT' => '3306',
            'DB_NAME' => $target['DB_NAME'],
            'DB_USER' => 'test_user',
            'DB_PASS' => 'unit-test-placeholder',
            'DB_CHARSET' => 'utf8mb4',
            'DB_COLLATION' => DatabaseConfiguration::REQUIRED_COLLATION,
        ];
        $process = proc_open(
            [PHP_BINARY, $projectRoot . '/tests/Integration/core-seed.php'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $projectRoot,
            $environment,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start the isolated seed integration guard check.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        same(1, $exitCode, 'Unsafe integration targets must be rejected before connecting.');
        same('', $stdout, 'Rejected integration targets must not report a passing test.');
        check(
            str_contains((string) $stderr, 'loopback DB_HOST, and the exact disposable schema name'),
            'The integration entrypoint must explain its target restriction without connecting.',
        );
    }
}];
$tests[] = ['Core seed fixture bootstrap rejects non-source and non-loopback targets before connecting', static function (): void {
    $projectRoot = dirname(__DIR__, 2);
    foreach (
        [
            [
                'DB_HOST' => '127.0.0.1',
                'DB_NAME' => 'shared_web_template_seed_test',
            ],
            [
                'DB_HOST' => '192.0.2.10',
                'DB_NAME' => 'shared_web_template_dev',
            ],
        ] as $target
    ) {
        $environment = [
            'APP_ENV' => 'local',
            'DB_HOST' => $target['DB_HOST'],
            'DB_PORT' => '3306',
            'DB_NAME' => $target['DB_NAME'],
            'DB_USER' => 'test_user',
            'DB_PASS' => 'unit-test-placeholder',
            'DB_CHARSET' => 'utf8mb4',
            'DB_COLLATION' => DatabaseConfiguration::REQUIRED_COLLATION,
        ];
        $process = proc_open(
            [PHP_BINARY, $projectRoot . '/scripts/prepare-core-seed-test.php'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $projectRoot,
            $environment,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start the isolated fixture bootstrap guard check.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        same(1, $exitCode, 'Unsafe fixture bootstrap targets must be rejected before connecting.');
        same('', $stdout, 'Rejected fixture bootstrap targets must not report success.');
        check(
            str_contains((string) $stderr, 'Fixture preparation requires loopback DB_HOST and DB_NAME=shared_web_template_dev.'),
            'The bootstrap must restrict reads to loopback shared_web_template_dev before connecting.',
        );
    }
}];
$tests[] = ['Migration inventory ordering, checksums, gaps, duplicates and safe paths', static function (): void {
    $directory = sys_get_temp_dir() . '/migration-inventory-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create a temporary migration directory.');
    }

    try {
        file_put_contents($directory . '/0001_first.sql', "CREATE TABLE a (id INT);\n");
        file_put_contents($directory . '/0002_second-step.sql', "CREATE TABLE b (id INT);\n");
        $existingMigrations = MigrationRunner::discoverMigrations(
            dirname(__DIR__, 2) . '/database/migrations',
        );
        same(
            [
                '0001_create_schema_migrations_and_languages.sql',
                '0002_create_rbac_users_and_sessions.sql',
                '0003_create_settings_menus_and_legal.sql',
                '0004_create_media_locations_pages_and_blocks.sql',
                '0005_create_posts_events_cards_and_forms.sql',
                '0006_create_revisions_audit_logs_and_redirects.sql',
                '0007_convert_collation_to_utf8mb4_0900_ai_ci.sql',
                '0008_create_core_seed_ledger.sql',
            ],
            array_map(static fn ($migration): string => $migration->key, $existingMigrations),
            'The six immutable migrations, guarded 0007, and seed-ledger 0008 must be discoverable contiguously.',
        );
        foreach ($existingMigrations as $migration) {
            same(
                hash_file('sha256', $migration->path),
                $migration->checksum,
                'Each repository migration checksum must cover its raw bytes.',
            );
        }
        $migrations = MigrationRunner::discoverMigrations($directory);
        same(2, count($migrations), 'Both ordered migration files must be discovered.');
        same('0001_first.sql', $migrations[0]->key, 'Migrations must sort by numeric order.');
        same(hash('sha256', "CREATE TABLE a (id INT);\n"), $migrations[0]->checksum, 'Checksum must hash raw file bytes.');

        file_put_contents($directory . '/0004_fourth.sql', "CREATE TABLE c (id INT);\n");
        expectMigrationReason(
            'MIGRATION_INVENTORY_INVALID',
            static fn (): array => MigrationRunner::discoverMigrations($directory),
            'Sequence gaps must fail.',
        );
        unlink($directory . '/0004_fourth.sql');
        file_put_contents($directory . '/0001_duplicate.sql', "SELECT 2;\n");
        expectMigrationReason(
            'MIGRATION_INVENTORY_INVALID',
            static fn (): array => MigrationRunner::discoverMigrations($directory),
            'Duplicate numeric order must fail.',
        );
        unlink($directory . '/0001_duplicate.sql');
        file_put_contents($directory . '/not-ordered.sql', "SELECT 3;\n");
        expectMigrationReason(
            'MIGRATION_INVENTORY_INVALID',
            static fn (): array => MigrationRunner::discoverMigrations($directory),
            'Malformed SQL filenames must fail.',
        );
        unlink($directory . '/not-ordered.sql');
        file_put_contents($directory . '/0003_not-sql.txt', "SELECT 3;\n");
        expectMigrationReason(
            'MIGRATION_INVENTORY_INVALID',
            static fn (): array => MigrationRunner::discoverMigrations($directory),
            'Numbered migration files with a non-SQL extension must fail.',
        );
        unlink($directory . '/0003_not-sql.txt');

        $outside = sys_get_temp_dir() . '/outside-migration-' . bin2hex(random_bytes(6)) . '.sql';
        file_put_contents($outside, "SELECT 4;\n");
        if (symlink($outside, $directory . '/0003_link.sql')) {
            expectMigrationReason(
                'MIGRATION_INVENTORY_INVALID',
                static fn (): array => MigrationRunner::discoverMigrations($directory),
                'Symlinked migrations must fail.',
            );
            unlink($directory . '/0003_link.sql');
        }
        unlink($outside);
    } finally {
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}];
$tests[] = ['Forward migration 0008 adds only the versioned core seed ledger', static function (): void {
    $migrationPath = dirname(__DIR__, 2) . '/database/migrations/0008_create_core_seed_ledger.sql';
    $migrationSql = file_get_contents($migrationPath);
    check(is_string($migrationSql), 'Migration 0008 must be readable.');
    check(
        str_contains($migrationSql, 'CREATE TABLE IF NOT EXISTS `core_seed_ledger`')
        && str_contains($migrationSql, '`seed_version` VARCHAR(32) NOT NULL')
        && str_contains($migrationSql, '`source_checksum_sha256` CHAR(64) NOT NULL')
        && str_contains($migrationSql, 'ENGINE=InnoDB'),
        'Migration 0008 must define an InnoDB version/checksum ledger.',
    );
    check(
        !str_contains($migrationSql, 'shared_web_template_dev')
        && !str_contains($migrationSql, 'shared_web_template_seed_test'),
        'Migration 0008 must not introduce or broaden a fixed-target guard.',
    );
}];
$tests[] = ['Core seed records a version-scoped checksum and never replays an applied version', static function (): void {
    $pdo = new SeedTestPdo();
    $lock = new RecordingSeedLock();
    $seeder = new CoreSeeder($lock);

    $seeder->run($pdo);
    same(1, count($pdo->ledgerRows), 'The first successful seed must record its version.');
    same('0001', $pdo->ledgerRows[0]['seed_version'] ?? null, 'The first seed version must be explicit.');
    check(
        is_string($pdo->ledgerRows[0]['source_checksum_sha256'] ?? null)
        && preg_match('/\A[a-f0-9]{64}\z/D', $pdo->ledgerRows[0]['source_checksum_sha256']) === 1,
        'The successful version must store a SHA-256 source checksum.',
    );
    $checksumContext = hash_init('sha256');
    hash_update($checksumContext, '0001' . "\0" . SharedWebTemplate\Seeds\SeedVersion0001::class . "\0");
    foreach ([
        '0001_seed_languages_and_rbac.php',
        '0002_seed_settings_menus_and_translations.php',
        '0001_seed_version.php',
    ] as $sourceFile) {
        $source = file_get_contents(dirname(__DIR__, 2) . '/database/seeds/' . $sourceFile);
        check(is_string($source), 'Every versioned implementation source must be readable.');
        hash_update($checksumContext, $sourceFile . "\0" . $source . "\0");
    }
    same(
        hash_final($checksumContext),
        $pdo->ledgerRows[0]['source_checksum_sha256'],
        'The version checksum must cover only its manifest identity and ordered implementation sources.',
    );
    check(in_array(99, $pdo->rootCandidates, true), 'A root item must be inserted when no candidate exists.');
    $firstWriteCount = count($pdo->committedWrites);
    check($firstWriteCount > 20, 'The first version must execute the expected seed inserts.');
    foreach ($pdo->committedWrites as $write) {
        $sql = $write['sql'];
        check(
            !str_contains(strtoupper($sql), 'ON DUPLICATE KEY UPDATE')
            && !preg_match('/\b(?:UPDATE|DELETE)\s+/i', $sql),
            'Core seed writes must not update or delete existing rows.',
        );
        if (str_starts_with(ltrim($sql), 'INSERT INTO `') && !str_contains($sql, 'core_seed_ledger')) {
            check(
                str_contains($sql, 'NOT EXISTS'),
                'Natural-key defaults must be insert-only: ' . substr($sql, 0, 100),
            );
        }
    }

    $seeder->run($pdo);

    same($firstWriteCount, count($pdo->committedWrites), 'An applied seed version must not execute inserts again.');
    same(1, count($pdo->ledgerRows), 'A repeated call must not duplicate the version ledger.');
    same(2, $lock->acquireCount, 'Each run must obtain the seed serialization lock.');
    same(2, $lock->releaseCount, 'Each completed run must release the seed serialization lock.');
}];
$tests[] = ['Core seed uses insert-only statements and retains a single root menu candidate', static function (): void {
    $pdo = new SeedTestPdo();
    $pdo->menuId = 24;
    $pdo->rootCandidates = [777];

    (new CoreSeeder(new RecordingSeedLock()))->run($pdo);

    same([777], $pdo->rootCandidates, 'A single existing root ID must remain unchanged.');
    check(
        !array_filter(
            $pdo->committedWrites,
            static fn (array $write): bool => str_contains($write['sql'], 'INSERT INTO `menu_items`'),
        ),
        'An existing root item must not be deleted or recreated.',
    );
    $rootTranslationWrites = array_values(array_filter(
        $pdo->committedWrites,
        static fn (array $write): bool => str_contains($write['sql'], 'INSERT INTO `menu_item_translations`'),
    ));
    same(5, count($rootTranslationWrites), 'The seed should attempt one insert-only translation per default locale.');
    foreach ($rootTranslationWrites as $write) {
        same(777, $write['parameters'][':menu_item_id'] ?? null, 'Missing labels must be attached to the existing menu item ID.');
        check(str_contains($write['sql'], 'WHERE NOT EXISTS'), 'Menu translations must only be inserted when absent.');
    }
    foreach ($pdo->committedWrites as $write) {
        check(
            !preg_match('/\b(?:UPDATE|DELETE)\s+/i', $write['sql']),
            'Core seed SQL must not update or delete administrator data.',
        );
    }
}];
$tests[] = ['Core seed ambiguity rolls back inserts and preserves ambiguous menu data', static function (): void {
    $pdo = new SeedTestPdo();
    $pdo->rootCandidates = [61, 62];
    $lock = new RecordingSeedLock();

    try {
        (new CoreSeeder($lock))->run($pdo);
        throw new RuntimeException('Ambiguous root-menu candidates must fail explicitly.');
    } catch (SeedException $exception) {
        same('AMBIGUOUS_MENU_ROOT', $exception->reason, 'Ambiguous root candidates must have a stable failure reason.');
    }

    same(false, $pdo->inTransaction(), 'Ambiguity must roll back the seed transaction.');
    same([], $pdo->committedWrites, 'Failed version inserts must not be committed.');
    same([], $pdo->ledgerRows, 'A failed seed must not record a successful version.');
    same([61, 62], $pdo->rootCandidates, 'Ambiguous root candidates must not be deleted or replaced.');
    same(1, $lock->acquireCount, 'The seed lock must be acquired before applying the version.');
    same(1, $lock->releaseCount, 'The seed lock must be released after rollback.');
}];
$tests[] = ['Core seed lock release failures are surfaced', static function (): void {
    $pdo = new SeedTestPdo();
    $lock = new RecordingSeedLock();
    $lock->releaseFails = true;

    try {
        (new CoreSeeder($lock))->run($pdo);
        throw new RuntimeException('An unconfirmed core seed lock release was reported as success.');
    } catch (SeedException $exception) {
        same('SEED_LOCK_RELEASE_FAILED', $exception->reason, 'Lock release errors must remain explicit.');
    }

    same(1, $lock->releaseCount, 'The lock must be released once after the transaction.');
}];
$tests[] = ['Core seed fails closed when an applied version checksum differs from current sources', static function (): void {
    $pdo = new SeedTestPdo();
    $seeder = new CoreSeeder(new RecordingSeedLock());
    $seeder->run($pdo);
    same(1, count($pdo->ledgerRows), 'The first run must record the source checksum.');
    $originalWriteCount = count($pdo->committedWrites);
    $pdo->ledgerRows[0]['source_checksum_sha256'] = str_repeat('0', 64);

    try {
        $seeder->run($pdo);
        throw new RuntimeException('An applied seed with a changed source checksum must fail closed.');
    } catch (SeedException $exception) {
        same('SEED_CHECKSUM_MISMATCH', $exception->reason, 'A checksum mismatch must use a stable failure reason.');
    }

    same($originalWriteCount, count($pdo->committedWrites), 'Checksum mismatch must not execute or commit seed writes.');
    same(str_repeat('0', 64), $pdo->ledgerRows[0]['source_checksum_sha256'], 'Checksum mismatch must not rewrite the ledger.');
}];
$tests[] = ['Core seed test fixture history excludes fixed-target migration 0007', static function (): void {
    same(
        [1, 2, 3, 4, 5, 6, 8],
        CoreSeedTestSchema::EXPECTED_TEST_MIGRATION_SEQUENCES,
        'The disposable test history must contain 0001–0006 and 0008 only.',
    );
    check(
        !in_array(7, CoreSeedTestSchema::EXPECTED_TEST_MIGRATION_SEQUENCES, true),
        'Fixed-target migration 0007 must never be applied to the disposable schema.',
    );
    $migrationPath = dirname(__DIR__, 2) . '/database/migrations/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql';
    same(
        CoreSeedTestSchema::APPROVED_0007_SHA256,
        hash_file('sha256', $migrationPath),
        'The fixture contract must pin and preserve migration 0007 without running it.',
    );
    $migrationSql = file_get_contents($migrationPath);
    check(is_string($migrationSql), 'Migration 0007 must remain readable.');
    preg_match_all(
        '/ALTER TABLE `shared_web_template_dev`\.`([^`]+)` CONVERT/',
        $migrationSql,
        $matches,
    );
    same(
        CoreSeedTestSchema::SOURCE_TABLES_IN_COPY_ORDER,
        $matches[1] ?? null,
        'The structure-copy inventory must stay aligned with the immutable parent-first 0007 table inventory.',
    );
    $bootstrap = file_get_contents(dirname(__DIR__, 2) . '/scripts/prepare-core-seed-test.php');
    check(is_string($bootstrap), 'The guarded fixture bootstrap must be readable.');
    check(
        !preg_match('/\bDROP\s+(?:DATABASE|TABLE|VIEW)\b/i', $bootstrap)
        && !str_contains($bootstrap, 'CREATE DATABASE'),
        'Fixture preparation must never drop objects or provision a database.',
    );
}];
$tests[] = ['Migration 0007 covers exactly 34 source tables in parent-first order', static function (): void {
    $projectRoot = dirname(__DIR__, 2);
    $migrationDirectory = $projectRoot . '/database/migrations';
    $expectedSourceTables = [
        'schema_migrations',
        'languages',
        'translation_entries',
        'roles',
        'permissions',
        'role_permissions',
        'users',
        'user_roles',
        'user_sessions',
        'site_settings',
        'menus',
        'menu_items',
        'menu_item_translations',
        'legal_documents',
        'legal_document_translations',
        'user_consents',
        'media_assets',
        'locations',
        'location_translations',
        'pages',
        'page_translations',
        'page_blocks',
        'page_block_translations',
        'posts',
        'post_translations',
        'events',
        'event_translations',
        'cards',
        'card_translations',
        'form_definitions',
        'form_submissions',
        'record_revisions',
        'audit_logs',
        'url_redirects',
    ];
    $expectedConversionOrder = [
        'schema_migrations',
        'languages',
        'roles',
        'permissions',
        'menus',
        'legal_documents',
        'locations',
        'form_definitions',
        'url_redirects',
        'translation_entries',
        'role_permissions',
        'users',
        'site_settings',
        'user_sessions',
        'user_roles',
        'media_assets',
        'menu_items',
        'legal_document_translations',
        'menu_item_translations',
        'user_consents',
        'location_translations',
        'pages',
        'page_translations',
        'page_blocks',
        'page_block_translations',
        'posts',
        'post_translations',
        'events',
        'event_translations',
        'cards',
        'card_translations',
        'form_submissions',
        'record_revisions',
        'audit_logs',
    ];

    same(34, count($expectedSourceTables), 'The approved source schema inventory must contain 34 tables.');
    $sourceTables = [];
    $foreignKeys = [];
    foreach (range(1, 6) as $sequence) {
        $matches = glob(sprintf('%s/%04d_*.sql', $migrationDirectory, $sequence));
        check(is_array($matches) && count($matches) === 1, 'Each immutable migration must exist exactly once.');
        $contents = file_get_contents($matches[0]);
        check(is_string($contents), 'Immutable migration source must be readable.');
        preg_match_all(
            '/CREATE TABLE IF NOT EXISTS `([^`]+)`/i',
            $contents,
            $createMatches,
            PREG_OFFSET_CAPTURE,
        );
        foreach ($createMatches[0] as $index => $createMatch) {
            $tableName = $createMatches[1][$index][0];
            $start = $createMatch[1];
            $nextStart = $createMatches[0][$index + 1][1] ?? strlen($contents);
            $tableDefinition = substr($contents, $start, $nextStart - $start);
            preg_match_all('/REFERENCES `([^`]+)`/i', $tableDefinition, $referenceMatches);
            foreach ($referenceMatches[1] as $referencedTable) {
                $foreignKeys[] = [$tableName, $referencedTable];
            }
            $sourceTables[] = $tableName;
        }
    }

    same($expectedSourceTables, $sourceTables, 'The six immutable migrations must declare the exact approved 34-table inventory.');

    $conversionFile = $migrationDirectory . '/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql';
    $conversionSql = file_get_contents($conversionFile);
    check(is_string($conversionSql), 'Migration 0007 must be readable.');
    check(
        str_contains($conversionSql, 'ALTER DATABASE `shared_web_template_dev`'),
        'Migration 0007 must target only the fixed approved local schema.',
    );
    $statementsSql = preg_replace('/--[^\r\n]*/', '', $conversionSql);
    check(is_string($statementsSql), 'Migration 0007 statements must be readable.');
    $statements = array_values(array_filter(array_map('trim', explode(';', $statementsSql))));
    same(37, count($statements), 'Migration 0007 must contain only the schema change, FK guards, and 34 table conversions.');
    same(
        'ALTER DATABASE `shared_web_template_dev` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci',
        preg_replace('/\s+/', ' ', $statements[0]),
        'Migration 0007 must set the approved schema default and collation.',
    );
    check(
        str_contains($conversionSql, 'SET FOREIGN_KEY_CHECKS = 0;')
        && str_contains($conversionSql, 'SET FOREIGN_KEY_CHECKS = 1;'),
        'Migration 0007 must disable and re-enable foreign-key checks.',
    );
    same('SET FOREIGN_KEY_CHECKS = 0', $statements[1], 'Migration 0007 must disable FK checks before conversions.');
    same('SET FOREIGN_KEY_CHECKS = 1', $statements[36], 'Migration 0007 must re-enable FK checks after conversions.');
    preg_match_all(
        '/ALTER TABLE `shared_web_template_dev`\.`([^`]+)` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;/i',
        $conversionSql,
        $conversionMatches,
    );
    same(34, count($conversionMatches[1]), 'Migration 0007 must convert exactly 34 tables.');
    same(
        $expectedSourceTables,
        array_values(array_intersect($expectedSourceTables, $conversionMatches[1])),
        'Migration 0007 must cover the exact source table inventory with no omissions.',
    );
    same(
        $expectedConversionOrder,
        $conversionMatches[1],
        'Migration 0007 must use the approved parent-first conversion order.',
    );

    $conversionIndexes = array_flip($conversionMatches[1]);
    foreach ($foreignKeys as [$childTable, $parentTable]) {
        if ($childTable !== $parentTable) {
            check(
                $conversionIndexes[$parentTable] < $conversionIndexes[$childTable],
                'Foreign-key parents must be converted before their dependent tables.',
            );
        }
    }
}];
$tests[] = ['Migration runner lock lifecycle, ledger checks and partial DDL failure', static function (): void {
    $directory = sys_get_temp_dir() . '/migration-runner-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create a temporary migration directory.');
    }

    try {
        $firstSql = "CREATE TABLE example (id INT);\nINSERT INTO example VALUES (1);\n";
        $secondSql = "ALTER TABLE example ADD COLUMN label VARCHAR(20);\n";
        file_put_contents($directory . '/0001_first.sql', $firstSql);
        file_put_contents($directory . '/0002_second.sql', $secondSql);
        $inventory = MigrationRunner::discoverMigrations($directory);
        $validLedger = [
            ledgerRow($inventory[0], 'applied', 1),
        ];

        $successful = new FakeMigrationConnection([], true);
        $successful->tableRows = [];
        $result = (new MigrationRunner($successful, $directory))->run();
        same(2, count($result->applied), 'Pending migrations must be applied in order.');
        same(1, $successful->ledgerCreateCount, 'An empty approved schema must initialize the migration ledger.');
        same([$firstSql, $secondSql], $successful->migrationSql, 'Migration SQL must be executed as raw whole files.');
        same('app_migration_lock', $successful->lockNames[0] ?? null, 'The prescribed advisory lock must be acquired.');
        same(15, $successful->lockTimeout, 'The advisory lock must use a 15 second timeout.');
        same(1, $successful->releaseCount, 'An acquired lock must be released.');
        same(
            ['applied', 'applied'],
            array_column($successful->ledgerWrites, ':status'),
            'Successful steps must be recorded applied.',
        );

        $alreadyApplied = new FakeMigrationConnection($validLedger);
        $resumeResult = (new MigrationRunner($alreadyApplied, $directory))->run();
        same([$inventory[0]->key], $resumeResult->alreadyApplied, 'Validated ledger entries must be skipped.');
        same([$inventory[1]->key], $resumeResult->applied, 'Only the next pending migration may run.');

        $checksumMismatch = new FakeMigrationConnection($validLedger);
        $checksumMismatch->ledgerRows[0]['checksum_sha256'] = str_repeat('0', 64);
        expectMigrationReason(
            'CHECKSUM_MISMATCH',
            static fn (): mixed => (new MigrationRunner($checksumMismatch, $directory))->run(),
            'Applied checksums must be verified.',
        );
        same(1, $checksumMismatch->releaseCount, 'Ledger validation failures must release the acquired lock.');

        $unknownLedger = new FakeMigrationConnection([
            array_replace($validLedger[0], ['migration_key' => '0999_unknown.sql']),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($unknownLedger, $directory))->run(),
            'Unknown ledger entries must stop execution.',
        );

        $outOfOrderLedger = new FakeMigrationConnection([
            ledgerRow($inventory[1], 'applied', 1),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($outOfOrderLedger, $directory))->run(),
            'Applied ledger rows must be a contiguous ordered prefix.',
        );

        $duplicateLedger = new FakeMigrationConnection([
            $validLedger[0],
            $validLedger[0],
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($duplicateLedger, $directory))->run(),
            'Duplicate ledger entries must stop execution.',
        );

        $unknownStatusLedger = new FakeMigrationConnection([
            array_replace($validLedger[0], ['status' => 'pending']),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($unknownStatusLedger, $directory))->run(),
            'Unknown ledger statuses must stop execution.',
        );

        $failedLedger = new FakeMigrationConnection([
            ledgerRow($inventory[0], 'failed', 1),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_FAILED',
            static fn (): mixed => (new MigrationRunner($failedLedger, $directory))->run(),
            'Failed ledger states must stop execution.',
        );

        $malformedLedger = new FakeMigrationConnection([
            array_replace($validLedger[0], ['batch_no' => 'bad']),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($malformedLedger, $directory))->run(),
            'Malformed ledger values must stop execution.',
        );

        $malformedTimestampLedger = new FakeMigrationConnection([
            array_replace($validLedger[0], ['applied_at' => 'not-a-datetime']),
        ]);
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($malformedTimestampLedger, $directory))->run(),
            'Malformed ledger timestamps must stop execution.',
        );

        $untrackedTables = new FakeMigrationConnection([]);
        $untrackedTables->tableRows = [['table_name' => 'users']];
        expectMigrationReason(
            'MIGRATION_LEDGER_INVALID',
            static fn (): mixed => (new MigrationRunner($untrackedTables, $directory))->run(),
            'A non-empty schema without a migration ledger must stop execution.',
        );

        $lockFailure = new FakeMigrationConnection([], false);
        expectMigrationReason(
            'MIGRATION_LOCK_FAILED',
            static fn (): mixed => (new MigrationRunner($lockFailure, $directory))->run(),
            'A failed lock acquisition must stop execution.',
        );
        same(0, $lockFailure->releaseCount, 'A lock that was not acquired must not be released.');

        $ddlFailure = new FakeMigrationConnection([], true, 1);
        expectMigrationReason(
            'MIGRATION_FAILED',
            static fn (): mixed => (new MigrationRunner($ddlFailure, $directory))->run(),
            'A DDL failure must be explicit and must not retry.',
        );
        same(1, count($ddlFailure->migrationSql), 'A failed DDL step must not be retried.');
        same(
            'failed',
            $ddlFailure->ledgerWrites[0][':status'] ?? null,
            'A failed migration must not be marked applied.',
        );
        same(1, $ddlFailure->releaseCount, 'DDL failures must still release the acquired lock.');

        $releaseFailure = new FakeMigrationConnection([], true);
        $releaseFailure->releaseSucceeds = false;
        expectMigrationReason(
            'MIGRATION_LOCK_RELEASE_FAILED',
            static fn (): mixed => (new MigrationRunner($releaseFailure, $directory))->run(),
            'An unconfirmed lock release must be explicit.',
        );

        $ledgerWriteFailure = new FakeMigrationConnection([], true);
        $ledgerWriteFailure->ledgerWriteSucceeds = false;
        expectMigrationReason(
            'MIGRATION_LEDGER_WRITE_FAILED',
            static fn (): mixed => (new MigrationRunner($ledgerWriteFailure, $directory))->run(),
            'A migration must not report success when its ledger write is unconfirmed.',
        );
        same(1, $ledgerWriteFailure->releaseCount, 'Ledger write failures must still release the acquired lock.');

        $projectRoot = dirname(__DIR__, 2);
        $actualMigrationDirectory = $projectRoot . '/database/migrations';
        $conversionSql = file_get_contents(
            $actualMigrationDirectory . '/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql',
        );
        check(is_string($conversionSql), 'The approved collation migration must be readable for guard tests.');
        preg_match_all(
            '/^ALTER TABLE `shared_web_template_dev`\.`([A-Za-z0-9_]+)` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;$/m',
            $conversionSql,
            $conversionMatches,
        );
        $collationTables = [];
        foreach ($conversionMatches[1] ?? [] as $tableName) {
            check(is_string($tableName), 'The collation migration table names must be valid strings.');
            $collationTables[] = $tableName;
        }
        $collationTableRows = array_map(
            static fn (string $tableName): array => ['table_name' => $tableName],
            $collationTables,
        );

        $emptyCollationTarget = new FakeMigrationConnection([], true);
        $emptyCollationTarget->tableRows = [];
        $emptyCollationTarget->collationTableRows = $collationTableRows;
        $collationResult = (new MigrationRunner($emptyCollationTarget, $actualMigrationDirectory))->run();
        same(8, count($collationResult->applied), 'The fixed-scope target may apply all eight contiguous migrations.');
        same(8, count($emptyCollationTarget->migrationSql), 'All eight approved migrations must run once.');

        $populatedCollationTarget = new FakeMigrationConnection([], true);
        $populatedCollationTarget->tableRows = [];
        $populatedCollationTarget->collationTableRows = $collationTableRows;
        $populatedCollationTarget->populatedTables = ['users'];
        expectMigrationReason(
            'COLLATION_TARGET_NOT_EMPTY',
            static fn (): mixed => (new MigrationRunner($populatedCollationTarget, $actualMigrationDirectory))->run(),
            'Migration 0007 must stop before DDL if any application table contains rows.',
        );
        same(6, count($populatedCollationTarget->migrationSql), 'An occupied target must stop before migration 0007.');
        same(6, count($populatedCollationTarget->ledgerWrites), 'The empty-target guard must not mark 0007 failed.');

        $unexpectedTableTarget = new FakeMigrationConnection([], true);
        $unexpectedTableTarget->tableRows = [];
        $unexpectedTableTarget->collationTableRows = [...$collationTableRows, ['table_name' => 'unrelated_table']];
        expectMigrationReason(
            'COLLATION_MIGRATION_SCOPE_INVALID',
            static fn (): mixed => (new MigrationRunner($unexpectedTableTarget, $actualMigrationDirectory))->run(),
            'Migration 0007 must reject an unexpected table before DDL.',
        );
        same(6, count($unexpectedTableTarget->migrationSql), 'An unexpected table must stop before migration 0007.');

        $tamperedDirectory = sys_get_temp_dir() . '/migration-integrity-' . bin2hex(random_bytes(6));
        if (!mkdir($tamperedDirectory, 0700)) {
            throw new RuntimeException('Unable to create a temporary migration integrity directory.');
        }
        try {
            foreach (range(1, 6) as $sequence) {
                $sourceFiles = glob(sprintf('%s/%04d_*.sql', $actualMigrationDirectory, $sequence));
                check(is_array($sourceFiles) && count($sourceFiles) === 1, 'Immutable source migrations must be present.');
                check(
                    copy($sourceFiles[0], $tamperedDirectory . '/' . basename($sourceFiles[0])),
                    'Immutable source migrations must be copied into the integrity fixture.',
                );
            }
            $tamperedSql = $conversionSql . "\nSELECT 1;\n";
            check(
                file_put_contents(
                    $tamperedDirectory . '/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql',
                    $tamperedSql,
                ) !== false,
                'The tampered migration fixture must be written.',
            );
            $tamperedMigration = new FakeMigrationConnection([], true);
            $tamperedMigration->tableRows = [];
            expectMigrationReason(
                'COLLATION_MIGRATION_SCOPE_INVALID',
                static fn (): mixed => (new MigrationRunner($tamperedMigration, $tamperedDirectory))->run(),
                'Migration 0007 must reject any changed statement set before execution.',
            );
            same(6, count($tamperedMigration->migrationSql), 'A changed migration 0007 must not execute.');

            check(
                rename(
                    $tamperedDirectory . '/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql',
                    $tamperedDirectory . '/0007_renamed.sql',
                ),
                'The migration integrity fixture must be renamed.',
            );
            $renamedMigration = new FakeMigrationConnection([], true);
            $renamedMigration->tableRows = [];
            expectMigrationReason(
                'COLLATION_MIGRATION_SCOPE_INVALID',
                static fn (): mixed => (new MigrationRunner($renamedMigration, $tamperedDirectory))->run(),
                'Migration 0007 must not bypass its guard through a filename change.',
            );
            same(6, count($renamedMigration->migrationSql), 'A renamed migration 0007 must not execute.');
        } finally {
            foreach (new FilesystemIterator($tamperedDirectory, FilesystemIterator::SKIP_DOTS) as $entry) {
                unlink($entry->getPathname());
            }
            rmdir($tamperedDirectory);
        }
    } finally {
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}];

final class SeedTestPdo extends PDO
{
    /**
     * @var list<array{seed_version: string, source_checksum_sha256: string}>
     */
    public array $ledgerRows = [];

    /** @var list<int> */
    public array $rootCandidates = [];

    /** @var list<array{sql: string, parameters: array<string, mixed>}> */
    public array $committedWrites = [];

    public int $menuId = 11;

    private bool $transaction = false;

    /** @var list<int> */
    private array $rootsAtTransactionStart = [];

    /** @var list<array{seed_version: string, source_checksum_sha256: string}> */
    private array $pendingLedgerRows = [];

    /** @var list<array{sql: string, parameters: array<string, mixed>}> */
    private array $pendingWrites = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SeedTestStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        if ($this->transaction) {
            return false;
        }
        $this->transaction = true;
        $this->rootsAtTransactionStart = $this->rootCandidates;
        $this->pendingLedgerRows = [];
        $this->pendingWrites = [];

        return true;
    }

    public function commit(): bool
    {
        if (!$this->transaction) {
            return false;
        }
        array_push($this->ledgerRows, ...$this->pendingLedgerRows);
        array_push($this->committedWrites, ...$this->pendingWrites);
        $this->transaction = false;

        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->transaction) {
            return false;
        }
        $this->rootCandidates = $this->rootsAtTransactionStart;
        $this->pendingLedgerRows = [];
        $this->pendingWrites = [];
        $this->transaction = false;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    public function executePrepared(string $sql, array $parameters): array
    {
        $normalizedSql = strtoupper(ltrim($sql));
        if (str_starts_with($normalizedSql, 'SELECT SEED_VERSION')) {
            return $this->ledgerRows;
        }
        if (str_starts_with($normalizedSql, 'SELECT `ID` FROM `MENUS`')) {
            return [['id' => $this->menuId]];
        }
        if (str_starts_with($normalizedSql, 'SELECT `ID` FROM `MENU_ITEMS`')) {
            return array_map(
                static fn (int $id): array => ['id' => $id],
                $this->rootCandidates,
            );
        }

        if (!$this->transaction) {
            throw new RuntimeException('Seed SQL was executed outside the fake transaction.');
        }
        $this->pendingWrites[] = ['sql' => $sql, 'parameters' => $parameters];
        if (str_starts_with($normalizedSql, 'INSERT INTO CORE_SEED_LEDGER')) {
            $version = $parameters[':seed_version'] ?? null;
            $checksum = $parameters[':source_checksum_sha256'] ?? null;
            if (!is_string($version) || !is_string($checksum)) {
                throw new RuntimeException('The fake seed ledger received malformed values.');
            }
            $this->pendingLedgerRows[] = [
                'seed_version' => $version,
                'source_checksum_sha256' => $checksum,
            ];
        }
        if (str_starts_with($normalizedSql, 'INSERT INTO `MENU_ITEMS`') && $this->rootCandidates === []) {
            $this->rootCandidates[] = 99;
        }

        return [];
    }
}

final class SeedTestStatement extends PDOStatement
{
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    public function __construct(
        private readonly SeedTestPdo $pdo,
        private readonly string $sql,
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->rows = $this->pdo->executePrepared($this->sql, $params ?? []);

        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(
                static fn (array $row): mixed => array_values($row)[0] ?? false,
                $this->rows,
            );
        }

        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->rows === []) {
            return false;
        }
        $values = array_values($this->rows[0]);

        return $values[$column] ?? false;
    }
}

final class RecordingSeedLock implements SeedLock
{
    public int $acquireCount = 0;

    public int $releaseCount = 0;

    public bool $releaseFails = false;

    public function acquire(PDO $pdo): void
    {
        $this->acquireCount++;
    }

    public function release(PDO $pdo): void
    {
        $this->releaseCount++;
        if ($this->releaseFails) {
            throw new SeedException('SEED_LOCK_RELEASE_FAILED', 'Synthetic seed lock release failure.');
        }
    }
}

/**
 * @param Closure(): mixed $operation
 */
function expectMigrationReason(string $reason, Closure $operation, string $message): void
{
    try {
        $operation();
    } catch (MigrationException $exception) {
        same($reason, $exception->reason, $message);

        return;
    }

    throw new RuntimeException($message);
}

/**
 * @return array<string, mixed>
 */
function ledgerRow(App\Database\MigrationFile $migration, string $status, int $batch): array
{
    return [
        'migration_key' => $migration->key,
        'batch_no' => $batch,
        'checksum_sha256' => $migration->checksum,
        'execution_ms' => 1,
        'status' => $status,
        'error_message' => $status === 'failed' ? 'manual inspection required' : null,
        'applied_by' => 'test',
        'applied_at' => '2026-12-01 00:00:00.000',
    ];
}

final class FakeMigrationConnection implements MigrationConnection
{
    /** @var list<array<string, mixed>> */
    public array $ledgerRows;

    /** @var list<array<string, mixed>> */
    public array $tableRows = [['table_name' => 'schema_migrations']];

    /** @var list<array<string, mixed>> */
    public array $collationTableRows = [];

    /** @var list<string> */
    public array $populatedTables = [];

    /** @var list<array<string, int|string|null>> */
    public array $ledgerWrites = [];

    /** @var list<string> */
    public array $migrationSql = [];

    /** @var list<string> */
    public array $lockNames = [];

    public int $lockTimeout = 0;

    public int $releaseCount = 0;

    public int $ledgerCreateCount = 0;

    public bool $releaseSucceeds = true;

    public bool $ledgerWriteSucceeds = true;

    private int $migrationCalls = 0;

    private int $tableInventoryReadCount = 0;

    /**
     * @param list<array<string, mixed>> $ledgerRows
     */
    public function __construct(
        array $ledgerRows,
        private readonly bool $lockSucceeds = true,
        private readonly ?int $failOnMigrationNumber = null,
    ) {
        $this->ledgerRows = $ledgerRows;
    }

    public function fetchAllPrepared(string $sql, array $parameters = []): array
    {
        if (str_contains($sql, 'GET_LOCK')) {
            $this->lockNames[] = (string) ($parameters[':lock_name'] ?? '');
            $this->lockTimeout = (int) ($parameters[':timeout_seconds'] ?? 0);

            return [['lock_acquired' => $this->lockSucceeds ? 1 : 0]];
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            $this->releaseCount++;

            return [['lock_released' => $this->releaseSucceeds ? 1 : 0]];
        }
        if (str_contains($sql, 'information_schema.tables')) {
            $this->tableInventoryReadCount++;

            return $this->tableInventoryReadCount === 1 ? $this->tableRows : $this->collationTableRows;
        }
        if (
            preg_match(
                '/\ASELECT 1 AS row_exists FROM `shared_web_template_dev`\.`([A-Za-z0-9_]+)` LIMIT 1\z/',
                $sql,
                $matches,
            ) === 1
        ) {
            return in_array($matches[1], $this->populatedTables, true)
                ? [['row_exists' => 1]]
                : [];
        }
        if (str_contains($sql, 'FROM schema_migrations')) {
            return $this->ledgerRows;
        }

        throw new RuntimeException('Unexpected prepared query in test double.');
    }

    public function executePrepared(string $sql, array $parameters = []): int
    {
        if (!str_contains($sql, 'INSERT INTO schema_migrations')) {
            throw new RuntimeException('Unexpected prepared write in test double.');
        }
        $this->ledgerWrites[] = $parameters;

        return $this->ledgerWriteSucceeds ? 1 : 0;
    }

    public function executeMigrationSql(string $sql): void
    {
        $this->migrationCalls++;
        $this->migrationSql[] = $sql;
        if ($this->migrationCalls === $this->failOnMigrationNumber) {
            throw new RuntimeException('Synthetic DDL failure');
        }
    }

    public function createMigrationLedger(): void
    {
        $this->ledgerCreateCount++;
    }
}

$passed = 0;
foreach ($tests as [$name, $test]) {
    $test();
    $passed++;
    printf("[ OK ] %s\n", $name);
}

printf("Passed %d focused unit tests.\n", $passed);
