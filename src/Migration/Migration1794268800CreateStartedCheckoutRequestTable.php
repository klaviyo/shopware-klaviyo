<?php declare(strict_types=1);

namespace Klaviyo\Integration\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1794268800CreateStartedCheckoutRequestTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794268800;
    }

    public function update(Connection $connection): void
    {
        $sql = <<<SQL
        CREATE TABLE IF NOT EXISTS `klaviyo_job_started_checkout_request` (
            `id`                 BINARY(16)   NOT NULL,
            `sales_channel_id`   BINARY(16)   NOT NULL,
            `serialized_request` LONGTEXT     NOT NULL,
            `created_at`         DATETIME(3)  NOT NULL,
            `updated_at`         DATETIME(3)  NULL,
            PRIMARY KEY (`id`),
            INDEX `odklin_klaviyo_job_started_checkout_request_created_at_idx` (`created_at`),
                CONSTRAINT `fk.klaviyo_job_started_checkout_request.sales_channel_id`
                    FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`)
                    ON DELETE CASCADE
                    ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
        $connection->executeStatement($sql);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
