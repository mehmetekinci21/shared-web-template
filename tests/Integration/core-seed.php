<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\DatabaseConfiguration;
use SharedWebTemplate\Seeds\CoreSeeder;
use SharedWebTemplate\Seeds\SeedException;
use Tests\Integration\CoreSeedTestSchema;

require_once dirname(__DIR__, 2) . '/private/src/Core/Database.php';
require_once dirname(__DIR__, 2) . '/database/seeds/core_seed.php';
require_once dirname(__DIR__, 2) . '/database/seeds/0001_seed_languages_and_rbac.php';
require_once dirname(__DIR__, 2) . '/database/seeds/0002_seed_settings_menus_and_translations.php';
require_once __DIR__ . '/CoreSeedTestSchema.php';

$applicationTables = CoreSeedTestSchema::APPLICATION_TABLES;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$pdo = null;
$safeToClean = false;
$failure = null;

try {
    $configuration = Database::configurationFromEnvironment();
    $applicationEnvironment = getenv('APP_ENV');
    if (
        $applicationEnvironment !== 'local'
        || $configuration->name !== CoreSeedTestSchema::TEST_SCHEMA
        || !in_array(strtolower($configuration->host), ['localhost', '127.0.0.1', '::1'], true)
    ) {
        throw new RuntimeException(
            'Integration test requires APP_ENV=local, a loopback DB_HOST, and the exact disposable schema name.',
        );
    }

    $pdo = new PDO(
        $configuration->dsn(),
        $configuration->user,
        $configuration->password,
        Database::connectionOptions(false),
    );
    $versionStatement = $pdo->query('SELECT VERSION()');
    if ($versionStatement === false) {
        throw new RuntimeException('Could not verify the local MySQL version.');
    }
    $version = $versionStatement->fetchColumn();
    if (!is_string($version)) {
        throw new RuntimeException('Could not verify the local MySQL version.');
    }
    Database::assertSupportedMySqlVersion($version);

    $schemaStatement = $pdo->query('SELECT DATABASE()');
    if ($schemaStatement === false || $schemaStatement->fetchColumn() !== CoreSeedTestSchema::TEST_SCHEMA) {
        throw new RuntimeException('Connected database did not match the approved disposable test schema.');
    }

    $expectedMigrations = [];
    foreach (CoreSeedTestSchema::EXPECTED_TEST_MIGRATION_SEQUENCES as $sequence) {
        $matches = glob(sprintf(
            '%s/database/migrations/%04d_*.sql',
            dirname(__DIR__, 2),
            $sequence,
        ));
        if (!is_array($matches) || count($matches) !== 1) {
            throw new RuntimeException('The local migration inventory is incomplete.');
        }
        $expectedMigrations[basename($matches[0])] = hash_file('sha256', $matches[0]);
    }
    $migrationSevenMatches = glob(sprintf(
        '%s/database/migrations/0007_*.sql',
        dirname(__DIR__, 2),
    ));
    if (!is_array($migrationSevenMatches) || count($migrationSevenMatches) !== 1) {
        throw new RuntimeException('The local fixed-target migration 0007 source could not be verified.');
    }
    $forbiddenMigrationSevenKey = basename($migrationSevenMatches[0]);
    if (isset($expectedMigrations[$forbiddenMigrationSevenKey])) {
        throw new RuntimeException('The test migration history must not include fixed-target migration 0007.');
    }
    $migrationStatement = $pdo->query(
        'SELECT migration_key, checksum_sha256, status FROM schema_migrations ORDER BY id',
    );
    if ($migrationStatement === false) {
        throw new RuntimeException('The test schema migration ledger could not be read.');
    }
    $migrationRows = $migrationStatement->fetchAll(PDO::FETCH_ASSOC);
    if (count($migrationRows) !== count($expectedMigrations)) {
        throw new RuntimeException('The disposable schema must have migrations 0001–0006 and 0008 only.');
    }
    $appliedMigrationKeys = [];
    foreach ($migrationRows as $row) {
        $migrationKey = $row['migration_key'] ?? null;
        $migrationChecksum = $row['checksum_sha256'] ?? null;
        if (
            !is_string($migrationKey)
            || $migrationKey === $forbiddenMigrationSevenKey
            || !isset($expectedMigrations[$migrationKey])
            || !is_string($migrationChecksum)
            || !is_string($expectedMigrations[$migrationKey])
            || !hash_equals($expectedMigrations[$migrationKey], $migrationChecksum)
            || ($row['status'] ?? null) !== 'applied'
        ) {
            throw new RuntimeException('The test schema migration history does not match local sources.');
        }
        $appliedMigrationKeys[] = $migrationKey;
    }
    $expectedMigrationKeys = array_keys($expectedMigrations);
    sort($expectedMigrationKeys);
    sort($appliedMigrationKeys);
    if (
        $appliedMigrationKeys !== $expectedMigrationKeys
        || in_array($forbiddenMigrationSevenKey, $appliedMigrationKeys, true)
    ) {
        throw new RuntimeException('Migration 0007 must be absent; test history must be exactly 0001–0006 plus 0008.');
    }

    $tableStatement = $pdo->prepare(
        'SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = :schema_name',
    );
    if ($tableStatement === false) {
        throw new RuntimeException('Could not inspect the disposable test schema.');
    }
    $tableStatement->execute([':schema_name' => CoreSeedTestSchema::TEST_SCHEMA]);
    $actualTables = $tableStatement->fetchAll(PDO::FETCH_COLUMN);
    sort($actualTables);
    $expectedTables = [...$applicationTables, 'schema_migrations'];
    sort($expectedTables);
    if ($actualTables !== $expectedTables) {
        throw new RuntimeException('The disposable schema table inventory is not the expected migrated schema.');
    }

    foreach ($applicationTables as $table) {
        $countStatement = $pdo->query(sprintf('SELECT COUNT(*) FROM `%s`', $table));
        if ($countStatement === false || (int) $countStatement->fetchColumn() !== 0) {
            throw new RuntimeException('The disposable schema contains pre-existing application or seed data.');
        }
    }
    $safeToClean = true;

    $pdo->beginTransaction();
    $insertMenu = $pdo->prepare(
        "INSERT INTO menus (slug, location_code, is_active) VALUES ('primary-nav', 'test-ambiguity', 0)",
    );
    if ($insertMenu === false) {
        throw new RuntimeException('Could not prepare ambiguity fixture.');
    }
    $insertMenu->execute();
    $ambiguousMenuId = (int) $pdo->lastInsertId();
    $insertRoot = $pdo->prepare(<<<'SQL'
INSERT INTO menu_items (menu_id, parent_id, url_path, target_window, sort_order, is_active)
VALUES (:menu_id, NULL, '/', '_self', :sort_order, :is_active)
SQL);
    if ($insertRoot === false) {
        throw new RuntimeException('Could not prepare ambiguous root fixtures.');
    }
    foreach ([[11, 0], [12, 1]] as [$sortOrder, $active]) {
        $insertRoot->execute([
            ':menu_id' => $ambiguousMenuId,
            ':sort_order' => $sortOrder,
            ':is_active' => $active,
        ]);
    }
    $ambiguousIds = $pdo->query(
        "SELECT id FROM menu_items WHERE menu_id = {$ambiguousMenuId} ORDER BY id",
    );
    if ($ambiguousIds === false) {
        throw new RuntimeException('Could not read ambiguity fixtures.');
    }
    $originalAmbiguousIds = $ambiguousIds->fetchAll(PDO::FETCH_COLUMN);
    $pdo->commit();

    try {
        (new CoreSeeder())->run($pdo);
        throw new RuntimeException('Multiple root candidates were accepted.');
    } catch (SeedException $exception) {
        if ($exception->reason !== 'AMBIGUOUS_MENU_ROOT') {
            throw $exception;
        }
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM languages')->fetchColumn() !== 0) {
        throw new RuntimeException('Ambiguous menu failure did not roll back seed inserts.');
    }
    $afterAmbiguousFailure = $pdo->query(
        "SELECT id FROM menu_items WHERE menu_id = {$ambiguousMenuId} ORDER BY id",
    );
    if ($afterAmbiguousFailure === false || $afterAmbiguousFailure->fetchAll(PDO::FETCH_COLUMN) !== $originalAmbiguousIds) {
        throw new RuntimeException('Ambiguous menu candidates were deleted or replaced.');
    }
    $deleteAmbiguityMenu = $pdo->prepare('DELETE FROM menus WHERE id = :menu_id');
    if ($deleteAmbiguityMenu === false) {
        throw new RuntimeException('Could not prepare ambiguity fixture cleanup.');
    }
    $deleteAmbiguityMenu->execute([':menu_id' => $ambiguousMenuId]);

    $pdo->beginTransaction();
    $pdo->exec(<<<'SQL'
INSERT INTO languages
  (code, language_group, dialect_code, name_native, name_english, text_direction, fallback_locale_code, is_default, is_active, sort_order)
VALUES
  ('tr', 'tr', NULL, 'Administrator Turkish', 'Admin Turkish', 'ltr', NULL, 1, 0, 77)
SQL);
    $pdo->exec(
        "INSERT INTO roles (slug, name_key, description_key, hierarchy_level, is_system) "
        . "VALUES ('viewer', 'administrator.viewer', 'administrator.role', 17, 0)",
    );
    $pdo->exec(
        "INSERT INTO permissions (slug, resource_group, description_key) "
        . "VALUES ('system.manage', 'administrator', 'administrator.permission')",
    );
    $pdo->exec(
        "INSERT INTO site_settings (setting_key, setting_group, setting_value, value_type, is_public) "
        . "VALUES ('site.default_locale', 'administrator', 'administrator setting', 'string', 0)",
    );
    $pdo->exec(
        "INSERT INTO menus (slug, location_code, is_active) "
        . "VALUES ('primary-nav', 'administrator-menu', 0)",
    );
    $menuId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO menu_items (menu_id, parent_id, url_path, target_window, sort_order, is_active) "
        . "VALUES ({$menuId}, NULL, '/', '_blank', 27, 0)",
    );
    $rootId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO menu_items (menu_id, parent_id, url_path, target_window, sort_order, is_active) "
        . "VALUES ({$menuId}, {$rootId}, '/administrator-child', '_self', 8, 1)",
    );
    $childId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO menu_item_translations (menu_item_id, locale_code, label, title_attr) "
        . "VALUES ({$rootId}, 'tr', 'Administrator home', 'Admin home'), "
        . "({$childId}, 'tr', 'Administrator child', NULL)",
    );
    $pdo->exec(
        "INSERT INTO translation_entries (locale_code, domain_name, translation_key, translation_value) "
        . "VALUES ('tr', 'common', 'app.brand', 'Administrator brand')",
    );
    $pdo->commit();

    $seeder = new CoreSeeder();
    $seeder->run($pdo);
    if ((int) $pdo->query('SELECT COUNT(*) FROM languages')->fetchColumn() !== 10) {
        throw new RuntimeException('First seed run did not insert the missing language rows.');
    }
    $initialAdminValues = [
        ["SELECT name_native FROM languages WHERE code = 'tr'", 'Administrator Turkish'],
        ["SELECT text_direction FROM languages WHERE code = 'tr'", 'ltr'],
        ["SELECT name_key FROM roles WHERE slug = 'viewer'", 'administrator.viewer'],
        ["SELECT hierarchy_level FROM roles WHERE slug = 'viewer'", 17],
        ["SELECT resource_group FROM permissions WHERE slug = 'system.manage'", 'administrator'],
        ["SELECT description_key FROM permissions WHERE slug = 'system.manage'", 'administrator.permission'],
        ["SELECT setting_value FROM site_settings WHERE setting_key = 'site.default_locale'", 'administrator setting'],
        ["SELECT setting_group FROM site_settings WHERE setting_key = 'site.default_locale'", 'administrator'],
        ["SELECT location_code FROM menus WHERE slug = 'primary-nav'", 'administrator-menu'],
        ["SELECT is_active FROM menus WHERE slug = 'primary-nav'", 0],
        ["SELECT target_window FROM menu_items WHERE id = {$rootId}", '_blank'],
        ["SELECT sort_order FROM menu_items WHERE id = {$rootId}", 27],
        ["SELECT label FROM menu_item_translations WHERE menu_item_id = {$rootId} AND locale_code = 'tr'", 'Administrator home'],
        ["SELECT label FROM menu_item_translations WHERE menu_item_id = {$childId} AND locale_code = 'tr'", 'Administrator child'],
        ["SELECT translation_value FROM translation_entries WHERE locale_code = 'tr' AND domain_name = 'common' AND translation_key = 'app.brand'", 'Administrator brand'],
    ];
    foreach ($initialAdminValues as [$query, $expected]) {
        $actual = $pdo->query($query);
        $actualValue = $actual === false ? false : $actual->fetchColumn();
        $matches = is_numeric($expected)
            ? is_numeric($actualValue) && (int) $actualValue === (int) $expected
            : $actualValue === $expected;
        if (!$matches) {
            throw new RuntimeException('The first seed run overwrote pre-existing administrator data.');
        }
    }
    if ((int) $pdo->query("SELECT COUNT(*) FROM menu_items WHERE menu_id = {$menuId} AND parent_id IS NULL AND url_path = '/'")->fetchColumn() !== 1) {
        throw new RuntimeException('The existing root menu candidate was duplicated.');
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM menu_item_translations WHERE menu_item_id = ' . $rootId)->fetchColumn() !== 5) {
        throw new RuntimeException('Only missing root translations should have been inserted.');
    }
    if (
        (int) $pdo->query("SELECT id FROM menu_items WHERE menu_id = {$menuId} AND url_path = '/'")->fetchColumn() !== $rootId
        || (int) $pdo->query("SELECT id FROM menu_items WHERE parent_id = {$rootId} AND url_path = '/administrator-child'")->fetchColumn() !== $childId
    ) {
        throw new RuntimeException('The existing root menu ID or child was replaced.');
    }

    $pdo->exec("UPDATE languages SET name_native = 'Edited Turkish' WHERE code = 'tr'");
    $pdo->exec("UPDATE roles SET name_key = 'edited.viewer' WHERE slug = 'viewer'");
    $pdo->exec("UPDATE permissions SET description_key = 'edited.permission' WHERE slug = 'system.manage'");
    $pdo->exec("UPDATE site_settings SET setting_value = 'edited setting' WHERE setting_key = 'site.default_locale'");
    $pdo->exec("UPDATE menus SET location_code = 'edited-menu', is_active = 0 WHERE slug = 'primary-nav'");
    $pdo->exec("UPDATE menu_item_translations SET label = 'Edited home' WHERE menu_item_id = {$rootId} AND locale_code = 'tr'");
    $pdo->exec("UPDATE translation_entries SET translation_value = 'Edited brand' WHERE locale_code = 'tr' AND domain_name = 'common' AND translation_key = 'app.brand'");
    $permissionId = (int) $pdo->query("SELECT id FROM permissions WHERE slug = 'system.manage'")->fetchColumn();
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'super_admin'")->fetchColumn();
    $deleteGrant = $pdo->prepare('DELETE FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id');
    if ($deleteGrant === false) {
        throw new RuntimeException('Could not prepare role permission removal fixture.');
    }
    $deleteGrant->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);

    $seededCounts = [];
    foreach ([
        'languages',
        'roles',
        'permissions',
        'role_permissions',
        'site_settings',
        'menus',
        'menu_items',
        'menu_item_translations',
        'translation_entries',
    ] as $table) {
        $seededCounts[$table] = (int) $pdo->query(sprintf('SELECT COUNT(*) FROM `%s`', $table))->fetchColumn();
    }
    $seeder->run($pdo);
    foreach ($seededCounts as $table => $count) {
        if ((int) $pdo->query(sprintf('SELECT COUNT(*) FROM `%s`', $table))->fetchColumn() !== $count) {
            throw new RuntimeException('A completed seed version inserted duplicate natural-key rows.');
        }
    }
    if (
        (int) $pdo->query("SELECT id FROM menu_items WHERE id = {$rootId} AND url_path = '/'")->fetchColumn() !== $rootId
        || (int) $pdo->query("SELECT id FROM menu_items WHERE id = {$childId} AND parent_id = {$rootId}")->fetchColumn() !== $childId
        || $pdo->query("SELECT label FROM menu_item_translations WHERE menu_item_id = {$childId} AND locale_code = 'tr'")->fetchColumn() !== 'Administrator child'
    ) {
        throw new RuntimeException('A seed rerun changed the retained root ID, child or child translation.');
    }

    $preservedValues = [
        ["SELECT name_native FROM languages WHERE code = 'tr'", 'Edited Turkish'],
        ["SELECT name_key FROM roles WHERE slug = 'viewer'", 'edited.viewer'],
        ["SELECT description_key FROM permissions WHERE slug = 'system.manage'", 'edited.permission'],
        ["SELECT setting_value FROM site_settings WHERE setting_key = 'site.default_locale'", 'edited setting'],
        ["SELECT location_code FROM menus WHERE slug = 'primary-nav'", 'edited-menu'],
        ["SELECT label FROM menu_item_translations WHERE menu_item_id = {$rootId} AND locale_code = 'tr'", 'Edited home'],
        ["SELECT translation_value FROM translation_entries WHERE locale_code = 'tr' AND domain_name = 'common' AND translation_key = 'app.brand'", 'Edited brand'],
    ];
    foreach ($preservedValues as [$query, $expected]) {
        $actual = $pdo->query($query);
        if ($actual === false || $actual->fetchColumn() !== $expected) {
            throw new RuntimeException('A seed rerun overwrote administrator-edited metadata.');
        }
    }
    $remainingGrant = $pdo->prepare(
        'SELECT COUNT(*) FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id',
    );
    if ($remainingGrant === false) {
        throw new RuntimeException('Could not prepare role permission preservation check.');
    }
    $remainingGrant->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);
    if ((int) $remainingGrant->fetchColumn() !== 0) {
        throw new RuntimeException('A removed default role permission was recreated after its version was applied.');
    }
    if ((int) $pdo->query("SELECT is_active FROM menus WHERE slug = 'primary-nav'")->fetchColumn() !== 0) {
        throw new RuntimeException('The administrator menu active state was overwritten.');
    }

    printf(
        "[ OK ] Core seed integration passed in %s (first run, ambiguity, preservation, duplicate prevention).\n",
        CoreSeedTestSchema::TEST_SCHEMA,
    );
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    if ($safeToClean && $pdo instanceof PDO) {
        try {
            $pdo->beginTransaction();
            foreach ([
                'role_permissions',
                'menu_item_translations',
                'menu_items',
                'menus',
                'site_settings',
                'translation_entries',
                'permissions',
                'roles',
                'languages',
                'core_seed_ledger',
            ] as $table) {
                $pdo->exec(sprintf('DELETE FROM `%s`', $table));
            }
            $pdo->commit();
        } catch (Throwable $cleanupFailure) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failure = new RuntimeException('Disposable seed test data cleanup failed.', 0, $cleanupFailure);
        }
    }
}

if ($failure !== null) {
    fwrite(STDERR, sprintf("Core seed integration failed: %s\n", $failure->getMessage()));
    exit(1);
}
