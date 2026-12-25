<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'bfsgradar:widerrufe', description: 'Lists stored revocation requests / Listet gespeicherte Widerrufe')]
class WiderrufeCommand extends Command
{
    private const SPALTEN = ['id', 'eingang', 'vorname', 'nachname', 'email', 'vertrag', 'kommentar', 'mail_kunde', 'mail_shop'];

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('offen', null, InputOption::VALUE_NONE, 'Only without acknowledgement, exit code 1 if there are any / Nur ohne Eingangsbestätigung, Exit-Code 1, wenn es welche gibt')
            ->addOption('csv', null, InputOption::VALUE_NONE, 'Print as CSV / Als CSV ausgeben')
            ->addOption('erledigt', null, InputOption::VALUE_REQUIRED, 'ID you acknowledged yourself / ID, deren Eingangsbestätigung Sie selbst gesendet haben')
            ->addOption('loeschen-aelter-als', null, InputOption::VALUE_REQUIRED, 'Delete requests older than this number of days / Widerrufe löschen, die älter sind als diese Zahl von Tagen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (($id = $input->getOption('erledigt')) !== null) {
            if (!preg_match('/^[0-9a-f]{32}$/', (string) $id)) {
                $io->error('Invalid ID. / Ungültige ID.');

                return self::INVALID;
            }
            $n = $this->connection->executeStatement("UPDATE bfsgradar_widerruf SET mail_kunde = 'erledigt' WHERE id = UNHEX(:id)", ['id' => $id]);
            $n ? $io->success('Marked as acknowledged. / Als bestätigt markiert.') : $io->error('Not found or already marked. / Nicht gefunden oder schon markiert.');

            return $n ? self::SUCCESS : self::FAILURE;
        }

        if (($tage = $input->getOption('loeschen-aelter-als')) !== null) {
            if (!ctype_digit((string) $tage) || (int) $tage < 1) {
                $io->error('Please enter a number of 1 or more. / Bitte eine Zahl ab 1 angeben.');

                return self::INVALID;
            }
            $n = Protokoll::loeschen($this->connection, (int) $tage);
            $io->success($n . ' deleted. / Widerrufe gelöscht: ' . $n);

            return self::SUCCESS;
        }

        $offen = (bool) $input->getOption('offen');
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, eingang, vorname, nachname, email, vertrag, kommentar, mail_kunde, mail_shop FROM bfsgradar_widerruf'
            . ($offen ? " WHERE mail_kunde IN ('offen', 'fehler')" : '') . ' ORDER BY eingang DESC'
        );
        $zone = new \DateTimeZone('Europe/Berlin');
        foreach ($rows as &$r) {
            $r['eingang'] = (new \DateTimeImmutable($r['eingang'], new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d H:i:s T');
        }
        unset($r);

        if ($input->getOption('csv')) {
            $f = fopen('php://temp', 'r+');
            fputcsv($f, self::SPALTEN, ';', '"', '');
            foreach ($rows as $r) {
                // Führende Formelzeichen entschärfen, sonst führt eine Tabellenkalkulation Eingaben von Besuchern aus.
                fputcsv($f, array_map(static fn ($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $r), ';', '"', '');
            }
            rewind($f);
            $output->write((string) stream_get_contents($f), false, OutputInterface::OUTPUT_RAW);
        } elseif ($rows === []) {
            $io->success($offen ? 'No requests without acknowledgement. / Keine Widerrufe ohne Eingangsbestätigung.' : 'No revocation requests stored yet. / Noch keine Widerrufe gespeichert.');
        } else {
            foreach ($rows as $r) {
                $io->definitionList(...array_map(static fn (string $k, $v): array => [$k => OutputFormatter::escape((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', (string) $v))], array_keys($r), $r));
            }
        }

        return $offen && $rows !== [] ? self::FAILURE : self::SUCCESS;
    }
}
