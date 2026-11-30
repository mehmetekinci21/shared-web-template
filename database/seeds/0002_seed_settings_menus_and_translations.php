<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;

/**
 * Seed 0002: Site ayarlari, varsayilan ana menu ve cok dilli ceviri kayitlari.
 */
final readonly class Seed0002SettingsMenusAndTranslations
{
    public function run(PDO $pdo): void
    {
        $settings = [
            ['site.default_locale', 'i18n', 'tr', 'string', 1],
            ['site.fallback_locale', 'i18n', 'en', 'string', 1],
            ['site.supported_locales', 'i18n', '["tr","en","ku-kmr","ku-zza","ku-ckb"]', 'json', 1],
            ['hosting.public_target', 'hosting', 'html_public', 'string', 0],
            ['hosting.private_target', 'hosting', 'private', 'string', 0],
            ['build.bundler', 'build', 'esbuild-binary', 'string', 0],
            ['quality.phpstan_level', 'quality', '10', 'int', 0],
        ];

        $stmtSetting = $pdo->prepare(<<<'SQL'
INSERT INTO `site_settings` (`setting_key`, `setting_group`, `setting_value`, `value_type`, `is_public`)
VALUES (:setting_key, :setting_group, :setting_value, :value_type, :is_public)
ON DUPLICATE KEY UPDATE
  `setting_group` = VALUES(`setting_group`),
  `setting_value` = VALUES(`setting_value`),
  `value_type` = VALUES(`value_type`),
  `is_public` = VALUES(`is_public`);
SQL);

        foreach ($settings as [$key, $group, $val, $type, $pub]) {
            $stmtSetting->execute([
                ':setting_key' => $key,
                ':setting_group' => $group,
                ':setting_value' => $val,
                ':value_type' => $type,
                ':is_public' => $pub,
            ]);
        }

        $pdo->exec(<<<'SQL'
INSERT INTO `menus` (`slug`, `location_code`, `is_active`)
VALUES ('primary-nav', 'header', 1)
ON DUPLICATE KEY UPDATE
  `location_code` = VALUES(`location_code`),
  `is_active` = VALUES(`is_active`);
SQL);

        $menuStatement = $pdo->prepare(
            "SELECT `id` FROM `menus` WHERE `slug` = :slug LIMIT 1"
        );
        $menuStatement->execute([':slug' => 'primary-nav']);
        $menuIdValue = $menuStatement->fetchColumn();
        $menuId = is_numeric($menuIdValue) ? (int) $menuIdValue : 0;
        if ($menuId > 0) {
            $pdo->exec("DELETE FROM `menu_items` WHERE `menu_id` = {$menuId} AND `url_path` = '/';");
            $pdo->exec("INSERT INTO `menu_items` (`menu_id`, `parent_id`, `url_path`, `target_window`, `sort_order`, `is_active`) VALUES ({$menuId}, NULL, '/', '_self', 1, 1);");
            $itemId = (int) $pdo->lastInsertId();

            if ($itemId > 0) {
                $labels = [
                    ['tr', 'Ana Sayfa', 'Ana Sayfa'],
                    ['en', 'Home', 'Home'],
                    ['ku-kmr', 'Rûpela Sereke', 'Rûpela Sereke'],
                    ['ku-zza', 'Pelê Serekî', 'Pelê Serekî'],
                    ['ku-ckb', 'دەستپێک', 'دەستپێک'],
                ];
                $stmtLabel = $pdo->prepare(<<<'SQL'
INSERT INTO `menu_item_translations` (`menu_item_id`, `locale_code`, `label`, `title_attr`)
VALUES (:menu_item_id, :locale_code, :label, :title_attr)
ON DUPLICATE KEY UPDATE
  `label` = VALUES(`label`),
  `title_attr` = VALUES(`title_attr`);
SQL);
                foreach ($labels as [$loc, $lbl, $title]) {
                    $stmtLabel->execute([
                        ':menu_item_id' => $itemId,
                        ':locale_code' => $loc,
                        ':label' => $lbl,
                        ':title_attr' => $title,
                    ]);
                }
            }
        }

        $translations = [
            ['tr', 'common', 'app.brand', 'Paylaşımlı Web Şablonu'],
            ['en', 'common', 'app.brand', 'Shared Web Template'],
            ['ku-kmr', 'common', 'app.brand', 'Şablona Webê ya Hevpar'],
            ['ku-zza', 'common', 'app.brand', 'Şablonê Webî yo Pêşî'],
            ['ku-ckb', 'common', 'app.brand', 'قاڵبی هاوبەشی وێب'],
        ];

        $stmtTr = $pdo->prepare(<<<'SQL'
INSERT INTO `translation_entries` (`locale_code`, `domain_name`, `translation_key`, `translation_value`)
VALUES (:locale_code, :domain_name, :translation_key, :translation_value)
ON DUPLICATE KEY UPDATE
  `translation_value` = VALUES(`translation_value`);
SQL);

        foreach ($translations as [$loc, $dom, $k, $v]) {
            $stmtTr->execute([
                ':locale_code' => $loc,
                ':domain_name' => $dom,
                ':translation_key' => $k,
                ':translation_value' => $v,
            ]);
        }
    }
}
