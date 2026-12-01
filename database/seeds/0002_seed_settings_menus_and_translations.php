<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;
use RuntimeException;

/**
 * Seed 0002: Site settings, default navigation and localized seed entries.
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
SELECT :setting_key, :setting_group, :setting_value, :value_type, :is_public
WHERE NOT EXISTS (SELECT 1 FROM `site_settings` WHERE `setting_key` = :existing_setting_key)
SQL);
        if ($stmtSetting === false) {
            throw new RuntimeException('Could not prepare core setting inserts.');
        }

        foreach ($settings as [$key, $group, $val, $type, $pub]) {
            $stmtSetting->execute([
                ':setting_key' => $key,
                ':setting_group' => $group,
                ':setting_value' => $val,
                ':value_type' => $type,
                ':is_public' => $pub,
                ':existing_setting_key' => $key,
            ]);
        }

        $insertMenu = $pdo->prepare(<<<'SQL'
INSERT INTO `menus` (`slug`, `location_code`, `is_active`)
SELECT :slug, :location_code, :is_active
WHERE NOT EXISTS (SELECT 1 FROM `menus` WHERE `slug` = :existing_slug)
SQL);
        if ($insertMenu === false) {
            throw new RuntimeException('Could not prepare the default menu insert.');
        }
        $insertMenu->execute([
            ':slug' => 'primary-nav',
            ':location_code' => 'header',
            ':is_active' => 1,
            ':existing_slug' => 'primary-nav',
        ]);

        $menuStatement = $pdo->prepare(
            'SELECT `id` FROM `menus` WHERE `slug` = :slug LIMIT 1',
        );
        if ($menuStatement === false) {
            throw new RuntimeException('Could not prepare the default menu lookup.');
        }
        $menuStatement->execute([':slug' => 'primary-nav']);
        $menuIdValue = $menuStatement->fetchColumn();
        $menuId = is_numeric($menuIdValue) ? (int) $menuIdValue : 0;
        if ($menuId < 1) {
            throw new RuntimeException('The default menu could not be found after its insert.');
        }

        $rootStatement = $pdo->prepare(<<<'SQL'
SELECT `id` FROM `menu_items`
WHERE `menu_id` = :menu_id AND `parent_id` IS NULL AND `url_path` = :url_path
ORDER BY `id`
SQL);
        if ($rootStatement === false) {
            throw new RuntimeException('Could not prepare the root menu lookup.');
        }
        $rootStatement->execute([':menu_id' => $menuId, ':url_path' => '/']);
        $rootCandidates = $rootStatement->fetchAll(PDO::FETCH_COLUMN);
        if (count($rootCandidates) > 1) {
            throw new SeedException(
                'AMBIGUOUS_MENU_ROOT',
                'Multiple root menu candidates exist; core seed made no menu changes.',
            );
        }

        if ($rootCandidates === []) {
            $insertRoot = $pdo->prepare(<<<'SQL'
INSERT INTO `menu_items` (`menu_id`, `parent_id`, `url_path`, `target_window`, `sort_order`, `is_active`)
SELECT :menu_id, NULL, :url_path, :target_window, :sort_order, :is_active
WHERE NOT EXISTS (
  SELECT 1 FROM `menu_items`
  WHERE `menu_id` = :existing_menu_id AND `parent_id` IS NULL AND `url_path` = :existing_url_path
)
SQL);
            if ($insertRoot === false) {
                throw new RuntimeException('Could not prepare the default root menu insert.');
            }
            $insertRoot->execute([
                ':menu_id' => $menuId,
                ':url_path' => '/',
                ':target_window' => '_self',
                ':sort_order' => 1,
                ':is_active' => 1,
                ':existing_menu_id' => $menuId,
                ':existing_url_path' => '/',
            ]);

            $rootStatement->execute([':menu_id' => $menuId, ':url_path' => '/']);
            $rootCandidates = $rootStatement->fetchAll(PDO::FETCH_COLUMN);
            if (count($rootCandidates) > 1) {
                throw new SeedException(
                    'AMBIGUOUS_MENU_ROOT',
                    'Multiple root menu candidates exist; core seed made no menu changes.',
                );
            }
            if ($rootCandidates === []) {
                throw new RuntimeException('The default root menu item was not inserted unambiguously.');
            }
        }
        if (!is_numeric($rootCandidates[0])) {
            throw new RuntimeException('The default root menu item identifier is malformed.');
        }
        $itemId = (int) $rootCandidates[0];

        $labels = [
            ['tr', 'Ana Sayfa', 'Ana Sayfa'],
            ['en', 'Home', 'Home'],
            ['ku-kmr', 'Rûpela Sereke', 'Rûpela Sereke'],
            ['ku-zza', 'Pelê Serekî', 'Pelê Serekî'],
            ['ku-ckb', 'دەستپێک', 'دەستپێک'],
        ];
        $stmtLabel = $pdo->prepare(<<<'SQL'
INSERT INTO `menu_item_translations` (`menu_item_id`, `locale_code`, `label`, `title_attr`)
SELECT :menu_item_id, :locale_code, :label, :title_attr
WHERE NOT EXISTS (
  SELECT 1 FROM `menu_item_translations`
  WHERE `menu_item_id` = :existing_menu_item_id AND `locale_code` = :existing_locale_code
)
SQL);
        if ($stmtLabel === false) {
            throw new RuntimeException('Could not prepare default menu translations.');
        }
        foreach ($labels as [$loc, $lbl, $title]) {
            $stmtLabel->execute([
                ':menu_item_id' => $itemId,
                ':locale_code' => $loc,
                ':label' => $lbl,
                ':title_attr' => $title,
                ':existing_menu_item_id' => $itemId,
                ':existing_locale_code' => $loc,
            ]);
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
SELECT :locale_code, :domain_name, :translation_key, :translation_value
WHERE NOT EXISTS (
  SELECT 1 FROM `translation_entries`
  WHERE `locale_code` = :existing_locale_code
    AND `domain_name` = :existing_domain_name
    AND `translation_key` = :existing_translation_key
)
SQL);
        if ($stmtTr === false) {
            throw new RuntimeException('Could not prepare default translation entries.');
        }
        foreach ($translations as [$loc, $dom, $key, $value]) {
            $stmtTr->execute([
                ':locale_code' => $loc,
                ':domain_name' => $dom,
                ':translation_key' => $key,
                ':translation_value' => $value,
                ':existing_locale_code' => $loc,
                ':existing_domain_name' => $dom,
                ':existing_translation_key' => $key,
            ]);
        }
    }
}
