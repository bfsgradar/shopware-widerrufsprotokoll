# Widerrufsprotokoll für Shopware 6

Shopware 6 bringt seit 6.7.9.0 ein Formular für den elektronischen Widerruf (§ 356a BGB) mit, führt aber **keine Liste der Widerrufe**. Scheitert der Mailversand, sieht der Kunde trotzdem eine Erfolgsmeldung, und der Händler erfährt nichts davon ([Shopware-Issue 24700](https://github.com/shopware/shopware/issues/24700), [unser Test](https://bfsgradar.de/ratgeber/widerrufsbutton-onlineshop?utm_source=github#shopware-mailausfall)). Dieses kleine Plugin schließt die Lücke:

1. **Jeder Widerruf wird gespeichert, bevor Shopware die Mails verschickt**: Name, E-Mail-Adresse, Vertragsnummer, Kommentar, Eingangszeit.
2. **Warnung in der Administration** (Glocke), wenn die Eingangsbestätigung an den Kunden oder die Mail an den Shop scheitert.
3. **Liste in der Administration** unter Einstellungen → Erweiterungen → Widerrufe (seit 1.1.0), mit Filter und „Als bestätigt markieren“.
4. **Liste und CSV** auf der Kommandozeile, mit Exit-Code für Cronjobs.
5. **Automatisches Löschen** nach Ihrer Frist (seit 1.2.0, ab Werk aus): Erweiterungen → Meine Erweiterungen → Konfigurieren.

![Liste der Widerrufe in der Shopware-Administration mit Eingang, Name, Vertragsnummer, Kommentar und Stand der Bestätigung (Testdaten)](docs/liste.png)

*English: Shopware's built-in revocation form does not keep a list of requests, and a failed mail goes unnoticed. This plugin stores every request before the mails are sent, shows an Administration notification when a mail fails, lists all requests in the Administration and on the command line, and can delete old requests automatically (off by default). English and German; notifications use German if the system language is German, otherwise English.*

*Not tested: asynchronous mail queues.*

## Einbau

```bash
composer require bfsgradar/shopware-widerrufsprotokoll
bin/console plugin:refresh
bin/console plugin:install --activate BfsgradarWiderrufsprotokoll
bin/console cache:clear
```

Update von einer älteren Version: `composer update bfsgradar/shopware-widerrufsprotokoll`, `bin/console plugin:refresh`, `bin/console plugin:update BfsgradarWiderrufsprotokoll`, `bin/console assets:install`, `bin/console cache:clear`.

Ohne Composer: Dateien nach `custom/plugins/BfsgradarWiderrufsprotokoll/` kopieren, dann ab `plugin:refresh` weiter. Den Button selbst schalten Sie in den Stammdaten ein, er ist ab Werk aus: [Anleitung](https://bfsgradar.de/ratgeber/widerrufsbutton-onlineshop?utm_source=github#shopware)

## Benutzen

```bash
bin/console bfsgradar:widerrufe                            # alle Widerrufe, Zeiten für Deutschland
bin/console bfsgradar:widerrufe --offen                    # ohne verschickte Eingangsbestätigung; Exit-Code 1, wenn es welche gibt
bin/console bfsgradar:widerrufe --csv > widerrufe.csv      # Semikolon, UTF-8
bin/console bfsgradar:widerrufe --erledigt=<ID>            # Bestätigung selbst gesendet
bin/console bfsgradar:widerrufe --loeschen-aelter-als=1095 # Tage; Frist nach Ihrem Löschkonzept
```

`mail_kunde` und `mail_shop`: `offen` (Shopware hat keinen Versand gemeldet, z. B. weil der Flow abgeschaltet ist), `uebergeben` (an den Mailserver oder die Warteschlange übergeben), `fehler`, `erledigt` (von Hand bestätigt).

## Grenzen

- `uebergeben` heißt nicht zugestellt. Bei asynchronem Mailversand meldet das Plugin spätere Fehler der Warteschlange **nicht**.
- Warnung und Liste sehen Benutzer mit dem Recht, Bestellungen zu lesen. Zum Markieren braucht es das Recht, Bestellungen zu bearbeiten.
- Bei `offen` ohne Fehler kommt keine Warnung. Lassen Sie deshalb `--offen` täglich per Cronjob laufen.
- Das Plugin verschickt selbst keine Mails und ändert das Formular nicht. Kann es nicht speichern, läuft der Widerruf trotzdem normal weiter; der Fehler steht in `var/log/BfsgradarWiderrufsprotokoll-<Datum>.log`, ohne Kundendaten.
- Das automatische Löschen gilt für alle Verkaufskanäle, braucht mindestens 30 Tage Frist und laufende geplante Aufgaben (Scheduled Tasks) in Shopware. Es löscht auch Widerrufe ohne Eingangsbestätigung.
- Die Tabelle `bfsgradar_widerruf` enthält Kundendaten. Nehmen Sie sie in Datenschutzhinweise und Löschkonzept auf. Beim Deinstallieren wird sie gelöscht, außer Sie behalten die Daten (`--keep-user-data`). Es werden keine Daten an uns oder Dritte übertragen.

Getestet am 26.12.2026 mit Shopware 6.7.16.0, 6.7.17.0 und 6.7.17.1 und PHP 8.2, synchroner Mailversand; die Seite in der Administration im Browser mit 6.7.17.0. Benötigt mindestens 6.7.16, weil ältere Versionen die nötigen Angaben zur Mail nicht liefern. Zuerst in einer Testumgebung einrichten. MIT-Lizenz, keine Rechtsberatung.
