<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;

final readonly class SeedVersion0001 implements CoreSeedVersion
{
    public function run(PDO $pdo): void
    {
        (new Seed0001LanguagesAndRbac())->run($pdo);
        (new Seed0002SettingsMenusAndTranslations())->run($pdo);
    }
}
