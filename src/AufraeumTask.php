<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/** Täglich: alte Widerrufe löschen, aber nur, wenn der Händler das in den Einstellungen eingeschaltet hat. */
class AufraeumTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'bfsgradar_widerruf.cleanup';
    }

    public static function getDefaultInterval(): int
    {
        return self::DAILY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
