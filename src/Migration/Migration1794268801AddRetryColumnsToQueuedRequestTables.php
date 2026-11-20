<?php declare(strict_types=1);

namespace Klaviyo\Integration\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1794268801AddRetryColumnsToQueuedRequestTables extends MigrationStep
{
    private const TABLES = [
        'klaviyo_job_cart_request',
        'klaviyo_job_started_checkout_request',
    ];

    public function getCreationTimestamp(): int
    {
        return 1794268801;
    }

    public function update(Connection $connection): void
    {
        foreach (self::TABLES as $table) {
            if (!$this->hasColumn($connection, $table, 'attempts')) {
                $connection->executeStatement(
                    \sprintf('ALTER TABLE `%s` ADD COLUMN `attempts` INT UNSIGNED NOT NULL DEFAULT 0', $table)
                );
            }

            if (!$this->hasColumn($connection, $table, 'next_attempt_at')) {
                $connection->executeStatement(
                    \sprintf('ALTER TABLE `%s` ADD COLUMN `next_attempt_at` DATETIME(3) NULL', $table)
                );
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return (bool) $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column',
            ['table' => $table, 'column' => $column]
        );
    }
}
