#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Core\Database;
use App\Database\MigrationException;
use App\Database\MigrationRunner;
use App\Database\PdoMigrationConnection;

require_once dirname(__DIR__) . '/private/src/Core/Database.php';
require_once dirname(__DIR__) . '/private/src/Database/MigrationRunner.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

try {
    $configuration = Database::configurationFromEnvironment();
    $applicationEnvironment = getenv('APP_ENV');
    $connection = Database::migrationConnection(
        $configuration,
        is_string($applicationEnvironment) ? $applicationEnvironment : null,
    );
    $runner = new MigrationRunner(
        new PdoMigrationConnection($connection),
        dirname(__DIR__) . '/database/migrations',
    );
    $result = $runner->run(MigrationRunner::APPROVED_SCHEMA);

    printf(
        "Migration check complete: %d applied, %d already applied.\n",
        count($result->applied),
        count($result->alreadyApplied),
    );
} catch (MigrationException $exception) {
    fwrite(STDERR, sprintf("Migration stopped [%s]: %s\n", $exception->reason, $exception->getMessage()));
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Migration stopped; check local configuration and database availability. Credentials are not displayed.\n");
    exit(1);
}
