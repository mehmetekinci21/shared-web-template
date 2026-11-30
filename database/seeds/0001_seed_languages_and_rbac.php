<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;

/**
 * Seed 0001: TR, EN, KU lehceleri (Kurmanci, Zazaki, Sorani) ve RBAC rolleri/izinleri.
 */
final readonly class Seed0001LanguagesAndRbac
{
    public function run(PDO $pdo): void
    {
        $languages = [
            ['tr', 'tr', null, 'Türkçe', 'Turkish', 'ltr', null, 1, 1, 10],
            ['en', 'en', null, 'English', 'English', 'ltr', 'tr', 0, 1, 20],
            ['ku-kmr', 'ku', 'kmr', 'Kurmancî', 'Kurdish (Kurmanji)', 'ltr', 'tr', 0, 1, 30],
            ['ku-zza', 'ku', 'zza', 'Zazakî (Kirmanckî)', 'Kurdish (Zazaki)', 'ltr', 'ku-kmr', 0, 1, 40],
            ['ku-ckb', 'ku', 'ckb', 'کوردیی ناوەندی (سۆرانی)', 'Kurdish (Sorani)', 'rtl', 'ku-kmr', 0, 1, 50],
            ['de', 'de', null, 'Deutsch', 'German', 'ltr', 'en', 0, 0, 60],
            ['fr', 'fr', null, 'Français', 'French', 'ltr', 'en', 0, 0, 70],
            ['ru', 'ru', null, 'Русский', 'Russian', 'ltr', 'en', 0, 0, 80],
            ['es', 'es', null, 'Español', 'Spanish', 'ltr', 'en', 0, 0, 90],
            ['ar', 'ar', null, 'العربية', 'Arabic', 'rtl', 'en', 0, 0, 100],
        ];

        $stmtLang = $pdo->prepare(<<<'SQL'
INSERT INTO `languages`
  (`code`, `language_group`, `dialect_code`, `name_native`, `name_english`, `text_direction`, `fallback_locale_code`, `is_default`, `is_active`, `sort_order`)
VALUES
  (:code, :language_group, :dialect_code, :name_native, :name_english, :text_direction, :fallback_locale_code, :is_default, :is_active, :sort_order)
ON DUPLICATE KEY UPDATE
  `language_group` = VALUES(`language_group`),
  `dialect_code` = VALUES(`dialect_code`),
  `name_native` = VALUES(`name_native`),
  `name_english` = VALUES(`name_english`),
  `text_direction` = VALUES(`text_direction`),
  `fallback_locale_code` = VALUES(`fallback_locale_code`),
  `is_active` = VALUES(`is_active`),
  `sort_order` = VALUES(`sort_order`);
SQL);

        foreach ($languages as [$code, $group, $dialect, $native, $english, $dir, $fallback, $isDef, $isAct, $sort]) {
            $stmtLang->execute([
                ':code' => $code,
                ':language_group' => $group,
                ':dialect_code' => $dialect,
                ':name_native' => $native,
                ':name_english' => $english,
                ':text_direction' => $dir,
                ':fallback_locale_code' => $fallback,
                ':is_default' => $isDef,
                ':is_active' => $isAct,
                ':sort_order' => $sort,
            ]);
        }

        $roles = [
            ['viewer', 'rbac.role.viewer', 'rbac.role.viewer.desc', 10, 1],
            ['author', 'rbac.role.author', 'rbac.role.author.desc', 20, 1],
            ['editor', 'rbac.role.editor', 'rbac.role.editor.desc', 30, 1],
            ['moderator', 'rbac.role.moderator', 'rbac.role.moderator.desc', 40, 1],
            ['admin', 'rbac.role.admin', 'rbac.role.admin.desc', 60, 1],
            ['super_admin', 'rbac.role.super_admin', 'rbac.role.super_admin.desc', 80, 1],
            ['system_admin', 'rbac.role.system_admin', 'rbac.role.system_admin.desc', 100, 1],
        ];

        $stmtRole = $pdo->prepare(<<<'SQL'
INSERT INTO `roles` (`slug`, `name_key`, `description_key`, `hierarchy_level`, `is_system`)
VALUES (:slug, :name_key, :description_key, :hierarchy_level, :is_system)
ON DUPLICATE KEY UPDATE
  `name_key` = VALUES(`name_key`),
  `description_key` = VALUES(`description_key`),
  `hierarchy_level` = VALUES(`hierarchy_level`),
  `is_system` = VALUES(`is_system`);
SQL);

        foreach ($roles as [$slug, $nameKey, $descKey, $hierarchy, $isSys]) {
            $stmtRole->execute([
                ':slug' => $slug,
                ':name_key' => $nameKey,
                ':description_key' => $descKey,
                ':hierarchy_level' => $hierarchy,
                ':is_system' => $isSys,
            ]);
        }

        $permissions = [
            ['system.manage', 'system', 'rbac.perm.system.manage'],
            ['rbac.manage', 'rbac', 'rbac.perm.rbac.manage'],
            ['languages.manage', 'i18n', 'rbac.perm.languages.manage'],
            ['settings.manage', 'settings', 'rbac.perm.settings.manage'],
            ['menus.manage', 'menus', 'rbac.perm.menus.manage'],
            ['legal.manage', 'legal', 'rbac.perm.legal.manage'],
            ['media.read', 'media', 'rbac.perm.media.read'],
            ['media.write', 'media', 'rbac.perm.media.write'],
            ['media.private.read', 'media', 'rbac.perm.media.private.read'],
            ['pages.read', 'pages', 'rbac.perm.pages.read'],
            ['pages.write', 'pages', 'rbac.perm.pages.write'],
            ['pages.publish', 'pages', 'rbac.perm.pages.publish'],
            ['posts.read', 'posts', 'rbac.perm.posts.read'],
            ['posts.write', 'posts', 'rbac.perm.posts.write'],
            ['posts.publish', 'posts', 'rbac.perm.posts.publish'],
            ['content.soft_delete', 'content', 'rbac.perm.content.soft_delete'],
            ['content.hard_delete', 'content', 'rbac.perm.content.hard_delete'],
            ['users.manage', 'users', 'rbac.perm.users.manage'],
            ['roles.assign', 'rbac', 'rbac.perm.roles.assign'],
            ['events.read', 'events', 'rbac.perm.events.read'],
            ['events.write', 'events', 'rbac.perm.events.write'],
            ['forms.read', 'forms', 'rbac.perm.forms.read'],
            ['forms.manage', 'forms', 'rbac.perm.forms.manage'],
            ['redirects.manage', 'redirects', 'rbac.perm.redirects.manage'],
            ['audit.read', 'audit', 'rbac.perm.audit.read'],
        ];

        $stmtPerm = $pdo->prepare(<<<'SQL'
INSERT INTO `permissions` (`slug`, `resource_group`, `description_key`)
VALUES (:slug, :resource_group, :description_key)
ON DUPLICATE KEY UPDATE
  `resource_group` = VALUES(`resource_group`),
  `description_key` = VALUES(`description_key`);
SQL);

        foreach ($permissions as [$slug, $group, $descKey]) {
            $stmtPerm->execute([
                ':slug' => $slug,
                ':resource_group' => $group,
                ':description_key' => $descKey,
            ]);
        }

        $pdo->exec(<<<'SQL'
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug = 'super_admin';
SQL);

        $pdo->exec(<<<'SQL'
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
INNER JOIN `permissions` p ON p.slug IN (
  'pages.read', 'pages.write', 'pages.publish',
  'posts.read', 'posts.write', 'posts.publish',
  'events.read', 'events.write',
  'media.read', 'media.write', 'menus.manage'
)
WHERE r.slug = 'editor';
SQL);
    }
}
