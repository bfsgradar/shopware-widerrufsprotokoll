<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: AufraeumTask::class)]
final class AufraeumTaskHandler extends ScheduledTaskHandler
{
    private const MINDESTENS_TAGE = 30;

    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly SystemConfigService $config,
        private readonly Connection $connection,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $tage = $this->config->getInt('BfsgradarWiderrufsprotokoll.config.retentionDays');
        // Ohne ausdrückliche Einstellung oder bei einem unplausiblen Wert wird nichts gelöscht.
        if (!$this->config->getBool('BfsgradarWiderrufsprotokoll.config.autoDelete') || $tage < self::MINDESTENS_TAGE) {
            return;
        }
        Protokoll::loeschen($this->connection, $tage);
    }
}
