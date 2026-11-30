<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;

final readonly class CoreSeeder
{
    public function run(PDO $pdo): void
    {
        require_once __DIR__ . '/0001_seed_languages_and_rbac.php';
        require_once __DIR__ . '/0002_seed_settings_menus_and_translations.php';

        (new Seed0001LanguagesAndRbac())->run($pdo);
        (new Seed0002SettingsMenusAndTranslations())->run($pdo);
    }
}
