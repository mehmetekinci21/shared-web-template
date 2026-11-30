<?php

declare(strict_types=1);

namespace SharedWebTemplate\Seeds;

use PDO;

final readonly class DemoSeeder
{
    public function run(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
INSERT INTO `posts` (
  `uuid`, `slug`, `status`, `published_at`, `is_demo`
) VALUES (
  '11111111-1111-4111-8111-111111111111',
  'welcome',
  'published',
  CURRENT_TIMESTAMP(6),
  1
) ON DUPLICATE KEY UPDATE
  `status` = VALUES(`status`),
  `is_demo` = VALUES(`is_demo`);
SQL);

        $postStatement = $pdo->prepare(
            "SELECT `id` FROM `posts` WHERE `uuid` = :uuid LIMIT 1"
        );
        $postStatement->execute([':uuid' => '11111111-1111-4111-8111-111111111111']);
        $postIdValue = $postStatement->fetchColumn();
        $postId = is_numeric($postIdValue) ? (int) $postIdValue : 0;

        if ($postId < 1) {
            return;
        }

        $rows = [
            ['tr', 'Hoş Geldiniz', 'Hazır PHP 8.5 ve MySQL 8.4 demo içeriği.', 'Sistem hazır.'],
            ['en', 'Welcome', 'Ready PHP 8.5 and MySQL 8.4 demo content.', 'System ready.'],
            ['ku-kmr', 'Bi Xêr Hatin', 'Naveroka demo ya PHP 8.5 û MySQL 8.4.', 'Sîstem amade ye.'],
            ['ku-zza', 'Şima Xêr Ameyî', 'Naverokê demo yê PHP 8.5 û MySQL 8.4.', 'Sîstem hazir o.'],
            ['ku-ckb', 'بەخێر بێن', 'ناوەڕۆکی دێمۆی PHP 8.5 و MySQL 8.4.', 'سیستەم ئامادەیە.'],
        ];

        $statement = $pdo->prepare(<<<'SQL'
INSERT INTO `post_translations` (
  `post_id`, `locale_code`, `title`, `excerpt`, `body_markdown`
) VALUES (
  :post_id, :locale_code, :title, :excerpt, :body_markdown
) ON DUPLICATE KEY UPDATE
  `title` = VALUES(`title`),
  `excerpt` = VALUES(`excerpt`),
  `body_markdown` = VALUES(`body_markdown`);
SQL);

        foreach ($rows as [$locale, $title, $excerpt, $body]) {
            $statement->execute([
                ':post_id' => $postId,
                ':locale_code' => $locale,
                ':title' => $title,
                ':excerpt' => $excerpt,
                ':body_markdown' => $body,
            ]);
        }
    }
}
