<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\MailTemplate\Service\Event\MailErrorEvent;
use Shopware\Core\Content\MailTemplate\Service\Event\MailSentEvent;
use Shopware\Core\Content\RevocationRequest\Event\RevocationRequestEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Speichert den Widerruf, bevor Shopware die Mails verschickt, und merkt sich, was aus den Mails wurde.
 * Fehler in diesem Plugin dürfen den Widerruf des Kunden nie verhindern: Sie werden nur protokolliert.
 */
class Protokoll implements EventSubscriberInterface, ResetInterface
{
    private ?string $id = null;

    private string $email = '';

    private string $vertrag = '';

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $notificationRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            RevocationRequestEvent::EVENT_NAME => ['speichern', 10000],
            MailSentEvent::class => 'mailUebergeben',
            MailErrorEvent::class => 'mailFehler',
        ];
    }

    public function reset(): void
    {
        $this->id = null;
        $this->email = $this->vertrag = '';
    }

    public function speichern(RevocationRequestEvent $event): void
    {
        $this->reset();
        try {
            $d = $event->getRevocationRequestFormData();
            $text = static fn (string $k): string => \is_scalar($d[$k] ?? null) ? (string) $d[$k] : '';
            $zeit = ($d['submitTime'] ?? null) instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($d['submitTime']) : new \DateTimeImmutable();
            $id = Uuid::randomHex();
            $this->connection->insert('bfsgradar_widerruf', [
                'id' => Uuid::fromHexToBytes($id),
                'sales_channel_id' => Uuid::fromHexToBytes($event->getSalesChannelId()),
                'eingang' => $zeit->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'vorname' => $text('firstName'),
                'nachname' => $text('lastName'),
                'email' => $text('email'),
                'vertrag' => $text('contractNumber'),
                'kommentar' => $text('comment'),
            ]);
            $this->id = $id;
            $this->email = mb_strtolower($text('email'));
            $this->vertrag = $text('contractNumber');
        } catch (\Throwable $e) {
            $this->logger->error('Widerrufsprotokoll: Widerruf nicht gespeichert: ' . $e::class);
        }
    }

    public function mailUebergeben(MailSentEvent $event): void
    {
        if ($this->id === null || $event->getEventName() !== RevocationRequestEvent::EVENT_NAME) {
            return;
        }
        $this->status($event->getRecipients(), 'uebergeben');
    }

    public function mailFehler(MailErrorEvent $event): void
    {
        if ($this->id === null || $event->getEventName() !== RevocationRequestEvent::EVENT_NAME) {
            return;
        }
        $empfaenger = $event->getData()['recipients'] ?? null;
        $kunde = $this->status(\is_array($empfaenger) ? $empfaenger : [], 'fehler');
        $this->warnen($kunde, $event->getContext());
    }

    /**
     * @param array<string, mixed> $empfaenger Adresse => Name
     */
    private function status(array $empfaenger, string $status): bool
    {
        $kunde = \in_array($this->email, array_map(static fn ($a): string => mb_strtolower((string) $a), array_keys($empfaenger)), true);
        try {
            $this->connection->update('bfsgradar_widerruf', [$kunde ? 'mail_kunde' : 'mail_shop' => $status], ['id' => Uuid::fromHexToBytes((string) $this->id)]);
        } catch (\Throwable $e) {
            $this->logger->error('Widerrufsprotokoll: Status nicht gespeichert: ' . $e::class);
        }

        return $kunde;
    }

    private function warnen(bool $kunde, Context $context): void
    {
        // Die Vertragsnummer kommt vom Besucher und landet in der Administration: nur harmlose Zeichen, begrenzte Länge.
        $nr = mb_substr((string) preg_replace('/[^\p{L}\p{N} ._\/#-]/u', '', $this->vertrag), 0, 40);
        $text = $kunde
            ? 'Widerruf zu Vertrag ' . $nr . ': Die Eingangsbestätigung an den Kunden wurde nicht verschickt. Bitte selbst senden (§ 356a Abs. 4 BGB). Angaben: Einstellungen > Erweiterungen > Widerrufe'
            : 'Widerruf zu Vertrag ' . $nr . ' ist eingegangen, die Mail an den Shop wurde aber nicht verschickt. Angaben: Einstellungen > Erweiterungen > Widerrufe';
        try {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->notificationRepository->create([[
                'id' => Uuid::randomHex(), 'status' => 'error', 'message' => $text, 'adminOnly' => false, 'requiredPrivileges' => ['order:read'],
            ]], $c));
        } catch (\Throwable $e) {
            $this->logger->error('Widerrufsprotokoll: Hinweis in der Administration nicht angelegt: ' . $e::class);
        }
    }
}
