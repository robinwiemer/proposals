# proposals

Eigenständige deutschsprachige Angebotsverwaltung mit Laravel 12, PHP 8.2, MySQL (alternativ SQLite), Blade, Tailwind, Alpine.js, Tiptap und SortableJS. Die Anwendung läuft lokal unter **http://proposals:8888**. MAMP muss dazu gestartet sein.

## Start auf diesem Mac

```bash
cd /Users/robinwiemer/Sites/apps/proposals
bin/proposals dev
```

Das startet den Scheduler. Mit `Ctrl+C` wird er beendet. Die Oberfläche nutzt die bereits gebauten Dateien in `public/build`; dafür muss kein Vite-Server laufen. Für Änderungen an CSS und JavaScript: `bin/proposals dev --assets`.

MAMP-Host: `proposals`, Port `8888`, PHP `8.2`, Document Root `/Users/robinwiemer/Sites/apps/proposals/public`. Nur `public` darf als Webverzeichnis freigegeben sein. MAMP-Änderungen mit „Speichern“ übernehmen. Auf diesem Mac sind Apache und MySQL erforderlich. Die Anwendung verwendet die eigene MySQL-Datenbank `proposals` und den ausschließlich dafür berechtigten Benutzer `proposals_app`. Die Verbindung erfolgt über `/Applications/MAMP/tmp/mysql/mysql.sock`, da MAMPs MySQL-TCP-Zugang deaktiviert ist. Die Zugangsdaten stehen nur in `.env`. Die lokale Node-Version in `.tools` ist optional und wird von `bin/proposals` automatisch verwendet; andernfalls muss Node 22.12+ oder 24 installiert sein.

## Erstinstallation auf einem anderen Rechner

PHP benötigt die Erweiterungen **GD** und **EXIF**, damit Kamera-Fotos im PDF genauso ausgerichtet werden wie im Browser. Composer prüft diese Voraussetzungen bei der Installation. Die Ausrichtung wird nur für den PDF-Export in einer temporären privaten Datei korrigiert; das gemeinsame Originalbild bleibt erhalten.

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan proposals:admin name@firma.de --name="Dein Name"
npm ci
npm run build
```

Die `.env.example` verwendet für eine unabhängige Erstinstallation weiterhin SQLite. Für MySQL vor `migrate` eine eigene Datenbank und einen Benutzer anlegen und `DB_CONNECTION=mysql`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` sowie je nach Umgebung `DB_SOCKET` oder Host/Port setzen.

`APP_URL` muss der tatsächlichen Adresse entsprechen. SQLite verwendet `database/database.sqlite`; bei einer Kopie ohne Datenbank zunächst eine leere Datei dort anlegen. `storage` und `bootstrap/cache` müssen für PHP beschreibbar sein. Nicht erneut `key:generate` auf einer bestehenden Installation ausführen: Der Schlüssel wird auch für verschlüsselte Empfängerlinks und Nachweisdaten benötigt.

Es gibt keine öffentliche Registrierung. Weitere Mitarbeiter lädt ein Administrator unter **Team** ein. Optional erzeugt `bin/proposals artisan db:seed --class=DemoSeeder` klar als Demo markierte Kunden und Angebote mit fiktiven Adressen. Der Demo-Seeder versendet keine E-Mails und ist wiederholbar.

## Ein Angebot abschließen

1. Unter **Kunden** ein Unternehmen mit Ansprechpartner anlegen.
2. **Neues Angebot** wählen, Kunden, Titel und eine Vorlage auswählen.
3. Im Editor Titelbild, Abschnitte, Texte, Bilder, Videos und Preistabellen bearbeiten. **Titelbild** verwendet dieselbe Datei für Browser und PDF; ein Bildwechsel gilt für beide Ansichten. Abschnitte und Blöcke sind über den Griff verschiebbar. Änderungen werden automatisch gespeichert.
4. Mit **Vorschau** Preise, Pakete und optionale Leistungen ausprobieren. Die Vorschau erfasst keine Öffnungen und ermöglicht keine Annahme.
5. Unter **Weiter zum Teilen** den Dokumentstand veröffentlichen. Einen Unterzeichner und bei Bedarf zusätzliche Leser anlegen. Jeden persönlichen Link kopieren oder einen E-Mail-Versand starten.
6. Der Unterzeichner wählt Leistungen und Mengen, stimmt ausdrücklich zu und unterschreibt mit Namen oder Zeichnung. Erst nach der Unterschrift steht der PDF-Download für Empfänger zur Verfügung, sofern er im veröffentlichten Branding aktiviert war. Vorher erscheinen keine Download-Schaltflächen; direkte PDF-Aufrufe über Kundenlinks sind ebenfalls gesperrt. Interne PDF-Vorschauen bleiben zur Prüfung verfügbar.

Die Platzhalter `{{kunde}}`, `{{kontakt}}`, `{{angebot}}` und `{{absender}}` werden beim Veröffentlichen ersetzt. `kontakt` bezeichnet den ersten Kundenkontakt; die persönliche E-Mail nutzt den jeweiligen Empfängernamen. Vorlagen und Bibliotheksbausteine werden beim Einfügen kopiert. Spätere Vorlagenänderungen wirken sich nicht auf bestehende Angebote aus.

Unter **Dokument → Schriftgröße** skaliert ein Regler Texte und Überschriften in allen Sektionen gemeinsam von **80 bis 140 %**, einschließlich Preisen und Unterschriftsbereich. Die Schriftgrößen auf dem Titelbild bleiben unverändert. Die Vorschau reagiert direkt; die Einstellung gilt auch im PDF und wird aus Vorlagen in neue Angebote übernommen. **100 %** entspricht der bisherigen Darstellung. Bestehende Angebote haben ihre eigene Einstellung, veröffentlichte Stände behalten ihre gespeicherte Größe. Größere Schrift kann zusätzliche PDF-Seiten erzeugen.

Angebote lassen sich in der Angebotsliste über das Papierkorb-Symbol oder in den Details über **Angebot löschen** nach Bestätigung endgültig entfernen. Das gilt für alle Status einschließlich archivierter und angenommener Angebote. Dabei werden auch Dokumentstände, Empfängerlinks, Aktivitäten, Versandaufträge und vorhandene Unterschriftsnachweise gelöscht. Kunden, Vorlagen und gemeinsam verwendete Bilder bleiben erhalten. Noch ausstehende Versandjobs für das gelöschte Angebot werden beim Verarbeiten übersprungen. **Archivieren** bleibt als umkehrbare Alternative verfügbar.

Die Vorlage **Musikproduktion · Michael-Paul-Design** übernimmt die Studiofotos, das Logo, Roboto-Schriften, gelbe Titelbänder und anthrazitfarbene Textflächen aus dem bereitgestellten PDF. Acht bearbeitbare Abschnitte enthalten die Referenztexte, Beispielpreise und Geschäftsbedingungen; Kundennamen werden über Platzhalter eingesetzt. Die frühere Unterschrift und Annahmedaten sind nicht enthalten. Unter **Dokument → Design** lässt sich das Studio-Design auswählen; Textfarbe und Blocklayout sind pro Baustein einstellbar. Titelbild und Logo lassen sich unabhängig austauschen. Der PDF-Export verwendet lokale Bilddateien und eingebettete Schriften.

Kundenlinks und Vorschauen beginnen mit einem Vollbild-Cover. **Angebot öffnen** führt zum ersten Abschnitt und blendet das Menü mit den Inhaltsabschnitten ein. Das Titelbild ist kein Menüpunkt. Im Browser zeigt die Studio-Vorlage das vollständige Mischpultfoto mit heller Schrift, im PDF wird dieselbe Bilddatei in das weiße Titelblatt mit schräger Fotokante eingesetzt. Die Schräge entsteht im PDF-Layout. Bestehende Studio-Dokumente verwenden das bereits enthaltene Originalfoto als gemeinsames Titelbild, ohne ihre veröffentlichten Inhalte zu verändern. Wird das Titelbild entfernt, zeigen beide Ansichten die gewählte Hintergrundfarbe. Bereits gespeicherte getrennte Bilder werden beim nächsten Bearbeiten auf das zuletzt gewählte Browser-Bild zusammengeführt. Direktlinks auf Abschnitte oder die Unterschrift öffnen den Inhalt unmittelbar.

Für eine neue Installation nach Anlage eines Administrators: `bin/proposals artisan proposals:install-studio-template`. Der Befehl legt die Vorlage und private Bilddateien an; eine bereits vorhandene gleichnamige Vorlage wird nicht überschrieben. Optional ordnet `--user=ID` die Bilder einem bestimmten aktiven Teammitglied zu. Die Quelldateien liegen in `resources/templates/studio`; die vollständigen Latin-Schriften für PDFs in `resources/fonts/studio`.

## Dokumentstände und Preise

Der Dokumenttyp lässt sich beim Anlegen und im Editor unter **Dokument** wählen. Bei Verträgen entfallen Angebotswert, Preistabellen und Preissummen im Unterschriftsbereich, in der Kundenansicht und im PDF. Änderungen am Typ werden mit dem nächsten veröffentlichten Stand sichtbar.

- Unter **Einstellungen → Menü im Proposal** können ein eigenes Menülogo hochgeladen sowie Menüschrift, Hintergrund, Textfarbe und die beiden Farben für aktive Menüpunkte angepasst werden. Das Menülogo ist unabhängig vom Unternehmens- und Titelblattlogo; es kann ersetzt oder entfernt werden. Ohne Menülogo erscheint der Firmenname. Die Farbfelder unterstützen Farbwähler und Hex-Eingabe; die Menüvorschau zeigt Logo und Gestaltung direkt. Gespeicherte Anpassungen gelten beim nächsten Laden für alle Kundenlinks und Vorschauen. Titelblatt, PDF und gespeicherte Dokumentstände behalten ihre bisherigen Logos.
- Unter **Einstellungen → Navigation im Angebot** lässt sich **Durchscrollen zwischen Abschnitten erlauben** ein- und ausschalten. Nach dem Vollbild-Einstieg zeigt die Kundenansicht standardmäßig den im Menü gewählten Abschnitt; innerhalb langer Abschnitte bleibt Scrollen möglich. Bei aktiviertem Durchscrollen sind alle Inhaltsabschnitte gemeinsam sichtbar. Die Einstellung gilt beim nächsten Laden auch für bestehende Kundenlinks und Vorschauen. Veröffentlichte Inhalte, Unterschriften und vollständige PDF-Exporte bleiben unverändert.
- Automatisches Speichern nutzt eine Versionsnummer. Bei einer parallelen Änderung wird der Speichervorgang mit einem sichtbaren Konflikt gestoppt; ein Neuladen erfolgt nur nach ausdrücklicher Bestätigung im Editor.
- Der Kundenlink zeigt ausschließlich den zuletzt veröffentlichten Stand einschließlich Branding, Kundendaten, Inhalten, Währung und Ablaufdatum. Nach Änderungen ausdrücklich **Aktualisierung veröffentlichen** wählen. Ein sofortiger Entzug ist über Widerruf oder Archivierung möglich.
- Bei Annahme werden Version, Auswahl, Endbeträge, Name, Empfängeradresse, Zustimmung, Zeitpunkt, Unterschriftsart sowie verschlüsselte IP-Adresse und Browserangabe gespeichert. SHA-256-Prüfsummen mit stabil sortierten Objektfeldern verbinden Dokument und Annahmenachweis; die Reihenfolge von Abschnitten und Positionen bleibt dabei erhalten. Alte Versionen können nicht unterschrieben werden; mehrfache Übermittlung derselben Annahme erzeugt keine zweite Unterschrift.
- Angenommene Angebote sind gesperrt. Die Aktion **Duplizieren** erstellt einen unabhängigen Entwurf aus dem angenommenen Inhalt. Abgelaufene Angebote lassen sich über einen neuen veröffentlichten Stand verlängern; abgelehnte Angebote über eine Kopie neu aufsetzen.
- Preise werden verbindlich auf dem Server mit Dezimalarithmetik berechnet. Menge × Einzelpreis, anschließend Positionsrabatt, dann Rundung auf Cent (HALF_UP). Die Steuer wird je gerundeter Position berechnet und ebenfalls auf Cent gerundet. Einmalige, monatliche und jährliche Summen bleiben getrennt. Festbetragsrabatte gelten für die gesamte Position. Katalogbeträge werden in der Dokumentwährung übernommen; es findet keine Währungsumrechnung statt.
- Dashboard-Werte berücksichtigen einmalige Bruttobeträge in EUR; wiederkehrende Beträge sind in den jeweiligen Angeboten separat sichtbar. Die Abschlussquote ist angenommen / (angenommen + abgelehnt).
- Betrachtungszeiten sind Näherungswerte: sichtbare, aktive Abschnitte werden in Intervallen erfasst. Ausbleibendes Tracking ist kein Beleg dafür, dass ein Angebot nicht gelesen wurde.

Anfragebegrenzungen für Kundenlinks zählen getrennt: Seiten, Tracking und Preisauswahl teilen sich 180 Aufrufe pro Minute und IP. Bilder einschließlich Menülogo haben einen eigenen Zähler mit 600 Abrufen pro Minute, Empfängerlink und IP sowie einer zusätzlichen Obergrenze von 1800 pro Minute und IP. Dadurch blockieren Tracking, wiederholte Seitenaufrufe oder andere Leser hinter derselben IP keine normalen Bildabrufe. Unterschreiben, Ablehnen und PDF-Download haben jeweils eigene Zähler mit 10 Versuchen pro Minute, Empfängerlink und IP sowie einer zusätzlichen Obergrenze von 60 pro Minute und IP. Das Lesen eines Angebots verbraucht keine Unterschriftsversuche. Bei tatsächlicher Überschreitung zeigt die Anwendung einen deutschen Hinweis mit Wartezeit an.

Das Menülogo wird bereits beim Öffnen des Dokuments geladen. Seine geschützte Adresse löst das jeweils aktuelle Menülogo auf, sodass auch eine bereits geöffnete Seite nach einem Logowechsel keine veraltete Bildadresse verwendet. Dokumentbilder verwenden relative Adressen auf derselben Domain; eine interne HTTP-Adresse hinter einem HTTPS-Proxy führt dadurch nicht zu blockierten Bildern. Hochgeladene Logos behalten in Editor, Vorschau, Kundenansicht und PDF ihre Originalfarben, auch auf dem Studio-Titelbild.

## E-Mails

Standardmäßig ist `MAIL_MAILER=log` gesetzt. **Testversand** bedeutet, dass die E-Mail ausschließlich nach `storage/logs/laravel.log` geschrieben wird. Das gilt auch für Einladungen und Passwortzurücksetzungen. Einladungslinks werden zusätzlich direkt in der Teamansicht bereitgestellt.

Die Anwendung verschickt E-Mails direkt beim Absenden des Formulars und zeigt das Ergebnis sofort an. Eine erfolgreiche SMTP-Übergabe bestätigt noch keine Zustellung ins Postfach. Ein fehlgeschlagener Versuch kann aus den Dokumentdetails erneut gestartet werden. Alte Queue-Aufträge werden nicht automatisch nachgesendet. Widerrufene, archivierte oder abgelaufene Links werden nicht versendet.

Für echten Versand in `.env` beispielsweise:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.dein-anbieter.de
MAIL_PORT=587
MAIL_USERNAME=dein-benutzer
MAIL_PASSWORD="dein-passwort"
MAIL_FROM_ADDRESS=angebote@deine-firma.de
MAIL_FROM_NAME="Deine Firma"
```

TLS, Port und Zugangsdaten richten sich nach dem Anbieter (für implizites TLS z. B. `MAIL_SCHEME=smtps`, Port 465). Danach `bin/proposals artisan config:clear` ausführen. Absender und Antwortadresse in den Firmeneinstellungen passend setzen.

Für den lokalen Scheduler kann `bin/proposals artisan schedule:work` einzeln gestartet werden. Im Serverbetrieb lässt sich der Scheduler per Cron (`* * * * * php /pfad/artisan schedule:run`) ausführen. Die lokale Adresse `proposals:8888` ist für externe Empfänger nicht erreichbar. Für externe Nutzung sind eine erreichbare HTTPS-Adresse und ein entsprechend gesetztes `APP_URL` erforderlich.

## Privater S3-Speicher

Der S3-Treiber `league/flysystem-aws-s3-v3` ist in `composer.json` und `composer.lock` enthalten. Neue Uploads und die Studio-Vorlage verwenden `FILESYSTEM_DISK`. Jedes Bild speichert seinen Speicherort in `assets.disk`; die Migration ordnet vorhandene Bilder weiterhin `local` zu. Titelbild, Menülogo, Inhaltsbilder und geschützte Empfängerlinks verwenden diese Zuordnung.

Für den Bucket die Umgebungsvariablen der Hosting-Plattform verwenden oder in `.env` konfigurieren:

```dotenv
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=dein-access-key
AWS_SECRET_ACCESS_KEY=dein-secret-key
AWS_DEFAULT_REGION=eu-central-1
AWS_BUCKET=dein-privater-bucket
AWS_ENDPOINT=null
AWS_USE_PATH_STYLE_ENDPOINT=false
AWS_S3_ACL=private
```

Für S3-kompatible Anbieter deren HTTPS-Endpunkt und Region eintragen; Path-Style nur aktivieren, wenn der Anbieter dies verlangt. Temporäre AWS-Zugangsdaten werden über `AWS_SESSION_TOKEN` unterstützt. Bei AWS-Buckets mit deaktivierten ACLs `AWS_S3_ACL=bucket-owner-full-control` verwenden. Der Bucket bleibt privat; öffentliche Bucket-URLs und ein Storage-Symlink sind nicht erforderlich. Die Anwendung benötigt Lese-/Schreibzugriff auf `assets/` und die Berechtigung, vorhandene Objekte zu prüfen; zum Bereinigen fehlgeschlagener Uploads auch Löschzugriff. Siehe [Laravel-Dateispeicher](https://laravel.com/docs/12.x/filesystem) und [AWS Object Ownership](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html).

Beim Deployment nach Übernahme der Konfiguration:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
```

Bestehende lokale Bilder werden nicht automatisch hochgeladen. Auf dem System, das die Quelldateien und die zugehörige Datenbank besitzt, lässt sich der Wechsel vorbereiten und anschließend ausführen:

```bash
bin/proposals artisan proposals:copy-assets --from=local --to=s3
bin/proposals artisan proposals:copy-assets --from=local --to=s3 --apply
```

Ohne `--apply` zeigt der Befehl nur die Anzahl. Mit `--apply` kopiert er die Bilder, prüft den Inhalt per SHA-256 und ändert erst dann die Speicherzuordnung. Unterschiedliche vorhandene Zieldateien werden nicht überschrieben. Quelldateien bleiben erhalten; unterbrochene Läufe können wiederholt werden. Für einen Rückwechsel `--from=s3 --to=local` verwenden. Vor dem Entfernen eines alten Servers müssen alle noch lokal zugeordneten Bilder übertragen sein. Angebotsstände und Annahmenachweise werden dabei nicht umgeschrieben.

Angebotsdaten und Unterschriften bleiben in der Datenbank. PDFs werden beim Abruf erzeugt: Private S3-Bilder werden dafür als Streams in kurzlebige lokale Dateien unter `storage/app/private/pdf-tmp` geschrieben und nach dem Rendern entfernt. Dieses Verzeichnis muss auf dem Anwendungsserver schreibbar sein; Dompdf benötigt keinen öffentlichen oder direkten Netzwerkzugriff auf den Bucket.

Für die Browseransicht hält die Anwendung S3-Bilder bis zu 24 Stunden in einem privaten Dateicache unter `storage/framework/cache/asset-images`. Dadurch entfällt bei weiteren Abrufen der Weg zum Bucket; die bereits gespeicherte Dateigröße vermeidet außerdem eine zusätzliche S3-Metadatenabfrage. Die Originale bleiben im Bucket. Ist der temporäre Cache nicht lesbar oder beschreibbar, wird das Bild direkt aus dem Speicher ausgeliefert. Ein fehlgeschlagener oder unvollständiger Download wird einmal wiederholt; unvollständige Bilder werden nicht zwischengespeichert. Anmeldung beziehungsweise Empfängerlink und Bildzuordnung werden weiterhin bei jedem Abruf geprüft; die Browserantwort bleibt `private, no-store`. Bei einer Änderung der Speicherzuordnung oder des Bucket-Ziels wird ein neuer Cache-Eintrag verwendet. Der Cache kann mit `bin/proposals artisan cache:clear asset_images` vollständig entfernt werden und baut sich beim nächsten Abruf wieder auf.

JPEG-Titelbilder verwenden in der Browseransicht eine ebenfalls privat zwischengespeicherte, progressive JPEG-Kopie mit maximal 1920 Pixeln an der längsten Seite. Die Kameraausrichtung bleibt erhalten; kleinere Dateien werden nicht hochskaliert. Bei ungeeigneten Bildern oder zu wenig Arbeitsspeicher wird das Original ausgeliefert. Das Titelbild wird frühzeitig mit hoher Priorität geladen, während Bilder in den Inhaltsabschnitten erst bei Bedarf laden. Originaldateien, PDF-Qualität und veröffentlichte Dokumentstände werden dadurch nicht verändert.

## Prüfungen

```bash
bin/proposals check
```

Der Befehl führt die Laravel-Tests mit separater In-Memory-Datenbank aus, prüft Editor und Kundenansicht in JSDOM und erstellt einen produktiven Vite-Build. Die Tests decken den Ablauf von Kundenanlage bis zum unterschriebenen PDF, Rollen, Einladungen, Passwortzurücksetzung, private Medien, Preisberechnung, Konflikte, veraltete Versionen, Ablauf/Widerruf, Versandfehler und eingefrorene Annahmen ab. DOM-Tests prüfen Tiptap, Abschnittswechsel, Preispositionen, Speichern, Konflikte, Zusatzleistungen und Zustimmung. JSDOM ersetzt keine visuelle Prüfung in einem echten Browser.

Testartefakte liegen ausschließlich unter `storage/app/test-fixtures`. Auf macOS lassen sich die PDF-Seiten visuell rendern:

```bash
swift -module-cache-path /tmp/proposals-swift-cache tests/Frontend/render-pdf.swift \
  storage/app/test-fixtures/signed.pdf storage/app/test-fixtures/signed
```

## Daten und Sicherung

Aktive Datenbank auf diesem Mac: MySQL `proposals`. Daten konsistent über MAMP/phpMyAdmin oder `mysqldump --single-transaction` sichern. Private Bilder liegen je nach `assets.disk` unter `storage/app/private` oder im konfigurierten Bucket. Datenbank, Bilddateien sowie Anwendungsschlüssel und Konfiguration aus `.env` gemeinsam sichern. Temporäre Dateien unter `pdf-tmp` gehören nicht zur dauerhaften Bildablage. Die bisherige SQLite-Datenbank bleibt als Rückfallkopie erhalten und wird nicht mehr aktualisiert; die zusätzliche Sicherung von SQLite und alter `.env` liegt unter `storage/app/private/backups/mysql-switch-20261020-144756`. Es gibt bewusst keinen öffentlichen Storage-Symlink. Dokumentbilder werden nur nach Anmeldung oder über einen gültigen Empfängerlink ausgeliefert.

Die technische Nachweisspeicherung ist eine einfache elektronische Annahme, kein externer Identitäts- oder Zertifikatsdienst. Die Anwendung enthält keine SaaS-Abrechnung, Mandantenverwaltung, Zahlungen, CRM-Integrationen, Word-Import, Freigabeketten, Mehrfachunterschriften oder gleichzeitiges gemeinsames Editieren.

## Referenzen

Eigenes Branding und eigene Vorlageninhalte; öffentliche Bedienmuster aus den [Better-Proposals-Anleitungen](https://betterproposals.io/learn/articles-and-guides), dem [Erstellungsablauf](https://help.betterproposals.io/en/articles/1822518-creating-a-new-document-proposal), [Paketen und Zusatzleistungen](https://help.betterproposals.io/en/articles/5020230-selling-packages-and-optional-items) und [Änderungen nach dem Versand](https://help.betterproposals.io/en/articles/1921972-editing-a-document-after-it-is-sent). Technische Grundlage: [Laravel 12](https://laravel.com/docs/12.x) und [Dompdf](https://github.com/dompdf/dompdf). Die eingeloggte Originaloberfläche wurde nicht kopiert oder ausgelesen.
