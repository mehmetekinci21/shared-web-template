<?php

declare(strict_types=1);

namespace Tests\Integration;

final class CoreSeedTestSchema
{
    public const string SOURCE_SCHEMA = 'shared_web_template_dev';
    public const string TEST_SCHEMA = 'shared_web_template_seed_test';
    public const string APPROVED_0007_SHA256 = '996d10e08d3a2292cc1b46eada3d6ee11d1b71ffe1a3ffe74ce61283d18b4c80';

    /** @var list<int> */
    public const array EXPECTED_TEST_MIGRATION_SEQUENCES = [1, 2, 3, 4, 5, 6, 8];

    /** @var list<int> */
    public const array EXPECTED_SOURCE_MIGRATION_SEQUENCES = [1, 2, 3, 4, 5, 6, 7];

    /**
     * Parent-first order copied from the approved 0007 inventory.
     *
     * @var list<string>
     */
    public const array SOURCE_TABLES_IN_COPY_ORDER = [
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

    /**
     * @var list<string>
     */
    public const array APPLICATION_TABLES = [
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
        'core_seed_ledger',
    ];
}
