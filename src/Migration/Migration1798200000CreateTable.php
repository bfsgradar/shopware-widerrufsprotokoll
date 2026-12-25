<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1798200000CreateTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798200000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `bfsgradar_widerruf` (
    `id` BINARY(16) NOT NULL PRIMARY KEY,
    `sales_channel_id` BINARY(16) NULL,
    `eingang` DATETIME(3) NOT NULL COMMENT 'UTC',
    `vorname` TEXT NULL,
    `nachname` TEXT NULL,
    `email` TEXT NULL,
    `vertrag` TEXT NULL,
    `kommentar` LONGTEXT NULL,
    `mail_kunde` VARCHAR(16) NOT NULL DEFAULT 'offen' COMMENT 'offen, uebergeben, fehler, erledigt',
    `mail_shop` VARCHAR(16) NOT NULL DEFAULT 'offen',
    INDEX `idx_eingang` (`eingang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
