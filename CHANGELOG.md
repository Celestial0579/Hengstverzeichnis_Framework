# Changelog

Alle nennenswerten Änderungen an diesem Projekt werden in dieser Datei
dokumentiert. Das Format orientiert sich an
[Keep a Changelog](https://keepachangelog.com/de/1.1.0/), die Versionierung
an [Semantic Versioning](https://semver.org/lang/de/) (solange `0.y.z`:
Breaking Changes sind jederzeit möglich).

## [Unreleased]

### Behoben
- **Links und Überschriften aus Markdown im dunklen Design lesbar.** Sie trugen
  auf Startseite, Pferdeseite und in den Rechtstexten die dunkle Markenfarbe
  auf dunklem Grund (Kontrast 1,7:1).

## [0.9.6] – 2027-01-01

Fassung 0.9.5 wurde nicht veröffentlicht, ihre Änderungen stehen hier.

Schema-Schritt 35 läuft von selbst, die Kern-Linie bleibt 0.9. **Vor dem Update
prüfen, wer Container ohne eingebundene `config/db_config.php` betreibt:**
Vertrauenswürdige Proxys und Tracking-Domains dort vorher notieren (siehe
Geändert). Wer das Addon `datenmigration` nutzt, aktualisiert es auf 1.3.7,
bevor er etwas importiert. Sonst kommen die Proxys des alten Servers mit.

### Hinzugefügt

- **Addons können Adressen in der JSON-API mitbringen.** `apiRoutes()` meldet
  sie an, sie liegen immer unter `/api/v1/addons/<slug>/`. Schlüssel und Recht
  prüft der Kern vorher, die Beschreibung steht in `/api/openapi`, solange das
  Addon eingeschaltet ist. Anleitung mit Beispiel in
  `docs/plugin-development.md`.
- **`/api/v1` antwortet auch ohne Schlüssel**, und zwar mit dem, was die Website
  Besuchern ohne Anmeldung zeigt. Es gilt die Gruppe „Gast (Öffentlich)“; hat
  sie das Recht nicht, kommt `401 guest_access_off`. Höchstens 120 Abrufe je
  Minute und 50 Einträge je Seite, dazu `ETag` und `304`. Kontaktliste,
  Zeitreihen und die Adressen ohne Version verlangen weiter einen Schlüssel.
  **Schema-Schritt 35** (neue Tabelle `api_guest_requests`, läuft von selbst).
  Hinter einem Reverse-Proxy `TRUSTED_PROXIES` setzen, sonst teilen sich alle
  Besucher die Grenze.
- `/api/v1/horses/{id}/contacts`: Züchter, Besitzer, Halter und Deckstationen
  eines Pferds mit ihrer `id`, nur veröffentlichte und nur mit Namen.
- `/api/v1/horses` und `/api/v1/horses/{id}`: `sire` und `dam` tragen ihre
  `id`. Das einzelne Pferd hat zusätzlich `description`, `castration_date` und
  `registrations`. Die Adressen ohne Version sind unverändert.
- **Gesundheitsseite `/health`** für Lastverteiler und Container: `ok` (200)
  oder `nicht ok` (503), je nachdem, ob die Datenbank antwortet. Ohne
  Anmeldung, ohne Sitzung, ohne Einzelheiten; der Wartungsmodus zählt nicht als
  Störung. `docker-compose.yml` nutzt sie als `healthcheck`. Eigene
  Compose-Dateien müssen den Abschnitt selbst übernehmen.

### Geändert

- **Vertrauenswürdige Proxys und Tracking-Domains stehen in der Datenbank**
  statt in `config/db_config.php`. Sie gelten damit für alle Exemplare und
  überleben ein neues Image. Vorhandene Werte werden beim ersten Aufruf
  übernommen, `TRUSTED_PROXIES` und `TRACKING_DOMAINS` aus der Umgebung gewinnen
  weiter immer. Ist die Datenbank nicht erreichbar, wird keinem Proxy geglaubt.
  **Container ohne eingebundene `db_config.php`:** Die Datei verschwindet schon
  beim Wechsel auf dieses Image, also vor der Übernahme. Beide Werte vorher unter
  Admin → Systemeinstellungen notieren und danach einmal neu eintragen.
- Das Pferdeformular lädt nicht mehr alle Kontakte. Züchter, Besitzer und
  Deckstation werden gesucht (ab 2 Zeichen, höchstens 50 Treffer), der gewählte
  Kontakt bleibt stehen. Die Suche braucht JavaScript.
- Der Papierkorb zeigt je Bereich 50 Einträge pro Seite.

### Sicherheit

- `spomky-labs/cbor-php` auf 3.5.2. Verschachtelte CBOR-Daten konnten die
  Passkey-Anmeldung lange rechnen lassen und viel Speicher belegen (mittel).
- `/api/v1/contacts/{id}`: Die alte Freitext-Anschrift (`address`) ist `null`,
  sobald Straße, Hausnummer oder PLZ gepflegt sind, wie auf der Kontaktseite.
  Bisher gab die API auch eine überholte Anschrift heraus. Schlüssel mit
  `contacts.internal` bekommen sie weiter.
- `/api/v1/horses/{id}/contacts`: `origin_country` steht nur noch da, wenn weder
  Name noch Station genannt sind, wie auf der Pferdeseite. Gilt auch mit Schlüssel.
- Die Grenze ohne Schlüssel zählt auch bei gleichzeitigen Abrufen genau, nach
  einem Deadlock der Datenbank wird erneut gezählt.
- E2E-Nachtlauf und Sicherheits-Scan: `unclecode/crawl4ai` und
  `kalilinux/kali-rolling` sind per Digest festgenagelt, ein Test prüft das für
  alle fremden Images. Der Parcours läuft nicht mehr als root und ohne
  zusätzliche Rechte. Die Anwendung selbst ist nicht betroffen.

### Dokumentation

- `docs/api.md`: Anleitung mit geprüftem Beispiel, wie eine neue API-Adresse
  und ein eigenes Recht für Schlüssel dazukommen.

## [0.9.4] – 2026-12-31

**Sicherheitsfreigabe zu GHSA-qc6v-rqwv-jc52.** Kein Schema-Schritt gegenüber
0.9.3, Kern-Linie bleibt 0.9. Vor dem Update nur prüfen, wer ohne Docker über
den Unix-Socket mit der Datenbank verbunden ist: Dann muss `localhost` oder der
Socket-Pfad in `config/db_config.php` stehen (siehe Sicherheit). Bei Docker
genügt `docker compose pull && docker compose up -d`.

**Zweierlei vorher wissen:** Die erste Cron-Ausführung nach dem Update leert die
IP-Adressen in allen Protokolleinträgen, die älter als 90 Tage sind. Das lässt
sich nicht zurücknehmen. Und wer Sicherungen auf einen WebDAV-Server ohne TLS
legt, muss dort auf `https://` umstellen.

### Hinzugefügt

- **JSON-API beschrieben nach OpenAPI 3.1** unter `/api/openapi`, ohne
  Schlüssel abrufbar. Ein Test hält jede echte Antwort gegen die Datei.
- **API-Fassung 1 unter `/api/v1`** für Apps: `/horses` (alle Filter des
  Katalogs), `/horses/filters`, `/horses/{id}`, `/horses/{id}/pedigree`,
  `/horses/{id}/media`, `/contacts`, `/contacts/{id}` und `/stats`. Fehler
  kommen dort immer als JSON nach RFC 9457, unbrauchbare Angaben ergeben `400`
  statt einer ungefilterten Liste, Listen haben höchstens 100 Einträge je
  Seite. `/api/horses`, `/api/horses/show` und `/api/stats` antworten
  unverändert; den Umstieg beschreibt `docs/api.md`.
- Private Kontaktdaten nicht freigegebener Kontakte gibt die API nur mit einem
  Schlüssel heraus, bei dem „Kontakte → Intern lesen“ einzeln angehakt ist.
  „Alle meine Rechte“ genügt nicht.
- Inhalte sind maschinenlesbar für KI-Training und Text- und Data-Mining
  gesperrt: Vorbehalt in `robots.txt`, `ai.txt`, `/.well-known/tdmrep.json`
  und in den Kopfzeilen `tdm-reservation` und `X-Robots-Tag`. `robots.txt`
  sperrt zusätzlich Firmendaten-Sammler wie CompanySpotter und weitere
  KI-Crawler. Suchmaschinen bleiben erlaubt. Wer das nicht will, passt diese
  Dateien und `public/.htaccess` an.
- Systemeinstellung „Unveröffentlichte Vorfahren im Stammbaum mit Name und
  Lebensnummer nennen“ (`pedigree_name_unpublished`, Standard aus). Der Ast
  endet dann nicht mehr beim ersten unveröffentlichten Pferd. Es gibt keinen
  Link und keine weiteren Angaben; Addons und die API bekommen den Baum wie
  bisher.
- Systemeinstellung „Pferdeseite in der Einbettung im Rahmen öffnen“
  (`embed_horse_detail`, Standard aus). Wirkt nur mit freigegebener Domain
  (`EMBED_ALLOWED_DOMAINS`).

### Behoben

- Dunkles Design: Statusfarben in Pferdeliste, Kontakten, Import, Backup-,
  Digest- und Update-Seite kommen aus den Theme-Farben statt aus festen hellen
  Tönen (#545).
- Addon-Update: War ein Addon in den zwei Sekunden vor dem Update noch in
  Gebrauch, richtete der Kern es mit dem alten Code ein, den OPcache noch
  hielt. Neue Tabellen fehlten dann, bis jemand das Addon von Hand aus- und
  wieder einschaltete. Der alte Code wird jetzt vorher verworfen.
- HEAD-Anfragen bekommen dieselbe Antwort wie GET statt 404, etwa von
  Überwachungen und Linkprüfern. Bestätigungslinks, Cron und Addon-Seiten sind
  ausgenommen, damit eine bloße Prüfung nichts auslöst.
- Pferde- und Kontaktseiten nennen den Seitennamen jetzt auch im Titel des
  Browser-Tabs, wie alle anderen Seiten.
- Auf dem Telefon lassen sich Start- und Pferdeseite nicht mehr seitlich
  verschieben: Die Leiste über dem Stammbaum bricht um, die Überschrift der
  Startseite passt sich der Breite an.
- Alle Seiten nutzen die ganze Fensterbreite statt höchstens 1200 px. Breite
  Listen wie die Kontakte müssen am Rechner nicht mehr seitlich gescrollt
  werden; Formulare und Texte behalten ihre Lesebreite und stehen mittig.

### Geändert

- `mariadb:11` in `docker-compose.yml`, `security/compose.scan.yml` und
  `.github/workflows/tests.yml` zusammen: derselbe MariaDB-Stand 11.8.9, aber
  der Build des Images vom 20.11.2026 statt dem vom 11.11. Major-Sprünge von
  mariadb schlägt Dependabot nicht mehr vor: `mariadb:13` ist eine
  Rolling-Reihe, ausgeliefert bleibt die LTS-Reihe 11.8 (#553).

### Sicherheit

- **Passkeys: mitgelieferte Bibliotheken erneuert.** `web-auth/webauthn-lib`
  5.3.20, `spomky-labs/cbor-php` 3.5.1, `spomky-labs/pki-framework` 1.7.0 und
  `symfony/serializer` 8.2.3 beheben gemeldete Sicherheitslücken. Vorhandene
  Passkeys bleiben gültig.
- **`php:8.5-apache`: PHP 8.5.12 → 8.5.14** mit 33 CVE-markierten
  Korrekturen. Den Kern betreffen vor allem zwei Speicherfehler im
  Apache-Modul (CVE-2026-151113, CVE-2026-150630), das Umgehen der
  MySQL-Maskierung mit dem Zeichensatz gb18030 (CVE-2026-151070) und zwei
  Fehler in der Sitzungsverwaltung (CVE-2026-126714, CVE-2026-115560).
- **Anmeldung: Entsperrlink per Mail statt nur einer Rechenaufgabe.** Nach zehn
  Fehlversuchen gegen ein Konto in 15 Minuten genügte eine Rechenaufgabe, die
  auch ein Skript löst. Konten mit bestätigter E-Mail-Adresse brauchen dann
  zusätzlich einen Link aus einer Mail. Ausgesperrt wird niemand: Der Link gilt
  24 Stunden, „Passwort vergessen“ gibt den Browser ebenfalls frei, und ohne
  Adresse oder ohne Mailversand bleibt es bei der Rechenaufgabe.
- **Externe Sicherungen lassen sich verschlüsseln.** Mit dem neuen
  `BACKUP_KEY` geht jede Sicherung nur noch verschlüsselt an S3, FTPS oder
  WebDAV. Ohne den Schlüssel ändert sich nichts, *Admin → Backups* warnt dann.
  Öffnen mit `php database/backup-entschluesseln.php <datei>`. **Den Schlüssel
  unbedingt auch außerhalb des Servers aufbewahren.**
- **IP-Adressen im Protokoll nur noch 90 Tage.** Eine tägliche Cron-Aufgabe
  leert sie in älteren Einträgen, der Eintrag selbst bleibt. Der erste Lauf
  nach dem Update betrifft alle älteren Einträge und lässt sich nicht
  zurücknehmen.
- **Die Gruppe „Administrator“ lässt sich dem letzten Admin-Konto nicht mehr
  entziehen**, auch nicht, wenn sich zwei Admins im selben Moment gegenseitig
  die Rechte nehmen. Das Benutzerformular speichert außerdem alles oder nichts.
- **WebDAV-Sicherungen nur noch über `https://`.** Unverschlüsselt geht es nur
  noch zur eigenen Maschine, sonst gingen Passwort und Datenbank im Klartext
  übers Netz.
- **Nach der Ersteinrichtung bleibt `/setup` geschlossen**, auch wenn es kein
  Admin-Konto mehr gibt; das letzte Admin-Konto lässt sich nicht löschen. Den
  Rückweg beschreibt `docs/security.md`.
- Anmeldeversuche mit unbekannter Kennung stehen nur noch als Prüfwert in der
  Datenbank, und die Tabelle leert sich nach sieben Tagen.
- Der Rückweg eines unterbrochenen Updates wird nur geladen, wenn das Update
  aus dem Admin-Bereich eingeschaltet ist. Im Docker-Abbild ist es das nicht.
- `security/compose.scan.yml`: kein Rückfallwert `scan-root` mehr für das
  MariaDB-Root-Passwort der Scan-Instanz; `DB_ROOT_PASS` muss gesetzt sein
  (wie schon `DB_PASS`). `run-security-scan.sh` setzt beides immer auf
  Zufallswerte, es ändert sich nur der Start der Datei ohne das Skript (#543).
- **Datenbankverbindung: kein stiller Wechsel zu einem anderen lokalen Server**
  (GHSA-qc6v-rqwv-jc52, mittel). Der Rückfall auf den Unix-Socket greift nur
  noch bei `DB_HOST=localhost` und nur, wenn dort kein Server geantwortet hat
  (`2002`, `2003`, `2006`). Bisher galt er auch für `127.0.0.1` und `::1` und
  nach jedem Fehler, etwa einer abgelehnten Anmeldung oder gescheitertem TLS.
  `/tmp/mysql.sock` wird nicht mehr versucht, ebenso kein Socket, der ein
  symbolischer Link ist oder in einem für alle beschreibbaren Verzeichnis
  liegt. **Vor dem Update prüfen:** Wer `127.0.0.1` eingetragen hat (oder
  `DB_HOST` weglässt, dann gilt `127.0.0.1`) und nur über den Socket verbunden
  war, trägt jetzt `localhost` oder den Socket-Pfad ein.

## [0.9.3] – 2026-11-18

**Sicherheitsfreigabe zu GHSA-58h6-g9mx-7ffr.** Geändert haben sich nur
`docker-compose.yml`, `.env.example`, `./docker-start.sh` und die Doku, an der
App selbst nichts. Kein Schema-Schritt gegenüber 0.9.2, Kern-Linie bleibt 0.9.
Vor dem Update die `.env` prüfen: Fehlt `DB_ROOT_PASS` oder steht dort noch
`change-me-too`, oder steht `DB_PASS` noch auf `change-me`, die Passwörter wie
unten beschrieben ändern. Danach genügt
`docker compose pull && docker compose up -d`.

### Sicherheit

- **Docker-Compose: keine bekannten Datenbank-Passwörter mehr, Root-Passwort
  nicht mehr im App-Container** (GHSA-58h6-g9mx-7ffr, niedrig). Fehlte
  `DB_ROOT_PASS`, setzte `docker-compose.yml` bisher still das
  MariaDB-Root-Passwort `root`. Jetzt bricht `docker compose` mit einer
  Meldung ab, ebenso ohne `DB_PASS`. Auch `.env.example` lässt `DB_PASS` und
  `DB_ROOT_PASS` jetzt leer: Eine unveränderte Kopie setzte bisher die
  öffentlich bekannten Beispielwerte `change-me` (App-Konto) und
  `change-me-too` (Root) und bricht nun ebenfalls ab. `./docker-start.sh`
  erzeugt die Werte wie bisher. Außerdem gab `env_file: .env` das
  Root-Passwort an den App-Container weiter, obwohl die App es nie liest.
  Dort kommt es jetzt leer an. Das Beispiel in der README nennt
  `DB_ROOT_PASS` jetzt. Betreiber mit eigener Compose-Datei ergänzen den Wert
  in ihrer `.env`. MariaDB wertet das Root-Passwort nur beim ersten Start
  eines leeren Volumes aus. Wer bisher ohne `DB_ROOT_PASS` oder mit einer
  unveränderten Kopie von `.env.example` lief, hat in der Datenbank deshalb
  weiter das Root-Passwort `root` bzw. `change-me-too`. Es lässt sich im
  db-Container mit `ALTER USER` ändern; denselben Wert dann als
  `DB_ROOT_PASS` eintragen. Steht in der `.env` noch `DB_PASS=change-me`, hat
  auch das App-Konto (`DB_USER`, Standard `hengst_user`) dieses Passwort:
  einen neuen Wert als `DB_PASS` eintragen, ihn im db-Container mit
  `ALTER USER` setzen und den App-Container mit `docker compose up -d` neu
  erstellen.

## [0.9.2] – 2026-11-16

**Die erste Fassung der 0.9.2 ohne Vorabsuffix.** Was in `v0.9.2-beta.1`
entstanden ist, gilt ab hier als freigegeben; das veröffentlichte Image hat
den Rauchtest bestanden. Das Docker-Image läuft nicht mehr als root
(#538). Port, Volumes und Port-Mapping bleiben, ein Update per
`docker compose pull && docker compose up -d` genügt. Kein Schema-Schritt
gegenüber 0.9.1, Kern-Linie bleibt 0.9.

### Sicherheit

- **Docker-Image: kein Prozess läuft mehr als root** (#538, niedrig bis
  mittel). Bisher lief der Apache-Hauptprozess als root und gab nur die
  Worker an `www-data` ab. Das Image setzt jetzt `USER www-data`; Apache,
  PID-Datei, Sperrdatei und Logs gehören `www-data`. Der Code bleibt für den
  Web-Prozess nicht beschreibbar. `docker-compose.yml` gibt zusätzlich alle
  Linux-Capabilities ab (`cap_drop: ALL`), setzt `no-new-privileges` und
  `net.ipv4.ip_unprivileged_port_start=0`, damit der Prozess Port 80 ohne
  root binden darf.

  **Für Betreiber:** Port, Volumes und Port-Mapping ändern sich nicht, ein
  Update per `docker compose pull && docker compose up -d` oder Watchtower
  genügt. Wer den Container mit eigener Konfiguration betreibt (Kubernetes,
  `docker run`, andere Laufzeiten), braucht zwei Dinge: Der Container-Netzwerk-
  Namensraum muss Port 80 für Nicht-root erlauben (Docker und Podman tun das
  ab Werk, sonst `net.ipv4.ip_unprivileged_port_start=0` setzen, in
  Kubernetes über `securityContext.sysctls`), und eigene Bind-Mounts, in die
  die Anwendung schreibt, müssen `www-data` (UID 33) gehören. Die neue
  `docker-compose.yml` verlangt ein Image ab diesem Release. `read_only` ist
  nicht vorgegeben, weil der Setup-Assistent `config/db_config.php` anlegt.
  Der Rauchtest (`tests/docker/image-smoke.sh`) prüft jetzt, dass kein Prozess
  als root läuft.

## [0.9.1] – 2026-11-15

**Die erste Fassung der 0.9.1 ohne Vorabsuffix.** Was in `v0.9.1-beta.1` und
`v0.9.1-beta.2` entstanden ist, gilt ab hier als freigegeben. Die Abschnitte
darunter beschreiben es im Einzelnen. Neu gegenüber `v0.9.1-beta.2` ist der
Punkt in diesem Abschnitt.

> **Für Betreiber, die von 0.9.0 kommen:** `SCHEMA_VERSION` steigt von 20 auf
> 34. Die Migration läuft beim ersten Request nach dem Update von selbst, ein
> Schema-Stand lässt sich aber nicht zurückrollen: vor dem Update sichern (das
> In-Place-Update tut das selbst). `DB_SSL=true` ohne `DB_SSL_CA` verschlüsselt
> jetzt wirklich (GHSA-jpw7-6m4r-v92q); gegen einen Server ohne TLS gibt es
> einen Verbindungsfehler statt Klartext. Für SSO muss der Identity-Provider
> PKCE für vertrauliche Clients zulassen (Entra ID, Keycloak und Authentik tun
> das ab Werk).

Keine Anpassung an den Addons nötig: Die Kern-Linie bleibt 0.9.

### Sicherheit

- **SSO-Login (OIDC/Entra): PKCE und nonce gegen eingeschleuste Codes**
  (GHSA-g8jp-xvcw-m27p, niedrig). Der Code-Flow nutzte nur `state`. Damit
  ist zwar der Redirect-Endpunkt gegen CSRF geschützt, nicht aber gegen das
  Einschleusen eines Codes nach RFC 9700, Abschnitt 2.1.1. Wer den
  Autorisierungscode eines anderen erbeutete, konnte ihn in einem eigenen
  Flow einlösen und wurde als dieses Konto angemeldet. Lokale zweite Faktoren
  galten dabei weiter (Audit N9). Jetzt schickt jeder Flow in beiden Modi
  eine PKCE-`code_challenge` (S256) und einen `nonce` mit. Der Token-Tausch
  legt den `code_verifier` vor, und das ID-Token muss den `nonce` dieser
  Session tragen. Login-Versuche, die vor dem Update begonnen haben, müssen
  einmal neu gestartet werden.

## [0.9.1-beta.2] – 2026-11-15

Zweite Vorabversion der 0.9.1. Sie bringt den Fix für GHSA-jpw7-6m4r-v92q:
`DB_SSL` ohne CA-Datei verschlüsselt jetzt wirklich, die CLI-Skripte beachten
die TLS-Einstellungen, und der Rückfall auf lokale Sockets gilt nur noch für
den eigenen Rechner. Wer `DB_SSL=true` gegen einen Server ohne TLS gesetzt
hat, bekommt nach dem Update einen Verbindungsfehler statt einer
unverschlüsselten Verbindung. Kein Schema-Schritt gegenüber 0.9.1-beta.1.

### Sicherheit

- **`DB_SSL` ohne CA-Datei verschlüsselte nicht** (GHSA-jpw7-6m4r-v92q).
  `pdo_mysql` fordert TLS nur an, wenn eine CA-Datei, ein CA-Verzeichnis,
  Schlüssel, Zertifikat oder Cipher gesetzt ist; der Prüfschalter allein
  genügt nicht. Mit `DB_SSL=true` und leerem `DB_SSL_CA` lief die Verbindung
  deshalb still im Klartext, auch mit `DB_SSL_VERIFY=true`. Ohne CA-Datei gilt
  jetzt der Zertifikatsspeicher des Systems; gibt es keinen, scheitert der
  Aufbau mit einer Meldung. Dazu:
  - `database/migrate.php` und `database/rollback-336.php` verbinden über
    `Database::neueVerbindung()` und beachten damit `DB_SSL`, `DB_SSL_CA` und
    `DB_SSL_VERIFY`; bisher verbanden sie sich immer ohne TLS.
  - Der Rückfall auf lokale Unix-Sockets gilt nur noch, wenn der eigene
    Rechner eingestellt ist (`localhost`, `127.0.0.1`, `::1`). Bei jedem
    anderen Host wechselte die Anwendung sonst still auf eine lokale Datenbank
    mit denselben Zugangsdaten.

  **Für Betreiber:** Wer `DB_SSL=true` gegen einen Server ohne TLS gesetzt
  hat, bekommt jetzt einen Verbindungsfehler statt einer unverschlüsselten
  Verbindung.

## [0.9.1-beta.1] – 2026-11-15

Erste Vorabversion der 0.9.1. Sie sammelt alles seit 0.9.0: Sicherheits- und
Abhängigkeitsupdates, Reparaturen aus den Prüfungen von September bis November
und die Performance-Befunde #507 bis #509.

**Schema-Änderung in einer Patch-Version:** `SCHEMA_VERSION` steigt von 20 auf
34. Die Migration läuft beim ersten Request nach dem Update von selbst. Neu
sind unter anderem vier generierte, unsichtbare Suchspalten mit Index
(`horses.name_soundex`, `name_prefix3`, `image_basename`,
`horse_media.file_basename`); sie entstehen nur auf MariaDB, ohne sie laufen
die bisherigen Abfragen weiter. Ein Schema-Stand lässt sich nicht
zurückrollen: vor dem Update sichern (das In-Place-Update tut das selbst).

Keine Anpassung an den Addons nötig: Die Kern-Linie bleibt 0.9.

### Sicherheit

- **Basis-Images und Laufzeit-Abhängigkeiten auf dem Stand der
  Sicherheitsupdates.** Die per Digest festgenagelten Images waren zehn bis
  vierzehn Wochen alt, und zwei Laufzeitpakete hatten offene Advisories:
  - `php:8.5-apache`: PHP 8.5.10 → 8.5.12. Dazwischen liegt 8.5.11 mit elf
    CVE-markierten Korrekturen, unter anderem in der TLS-Hostnamenprüfung
    (CVE-2026-91769, CVE-2026-91767), im HTTP-Stream-Wrapper (CVE-2026-91766,
    CVE-2026-93682) und in MySQLnd (CVE-2025-1218) – also in den Wegen, über
    die der Kern Sicherungsziele, SMTP, OIDC und die Datenbank anspricht.
    Dazu die Debian-Sicherheitsupdates des Basis-Images seit Ende August.
  - `mariadb:11` in `docker-compose.yml`: 11.8.8 → 11.8.9, das laut
    Versionshinweisen 24 CVEs behebt (zwei davon mit CVSS 9.9). Der Digest
    stand seit dem Festnageln am 08.08. unverändert: Dependabots
    `docker`-Ökosystem erfasst das Dockerfile, aber keine Compose-Dateien.
  - `composer:2` (nur Bau-Stufe): 2.10.3 → 2.11.2. Dazwischen liegen mehrere
    Sicherheitskorrekturen, unter anderem GHSA-c968-33g3-wh7p (Paketnamen
    konnten das `vendor/`-Verzeichnis verlassen) und GHSA-jhfp-4ppm-crmm
    (Befehlsausführung über eine Transportoption aus `composer.lock`).
  - `symfony/serializer` 8.1.7 → 8.1.11 (CVE-2026-118515, CVE-2026-121623,
    CVE-2026-122053) und `web-auth/webauthn-lib` 5.3.9 → 5.3.12 (drei
    Advisories niedriger Schwere in 5.3.10, strengere Prüfung der
    Passkey-Antworten in 5.3.11). Der Kern nutzt die betroffenen Teile nach
    Durchsicht nicht – der Passkey-Serializer registriert keinen
    `DataUriNormalizer` und kennt keine Datei-Typen, den Metadatendienst
    verwendet der Kern nicht –, die Pakete liegen aber im Anmeldepfad.
  - Die übrigen Laufzeitpakete aus dem Unterbau der Passkey-Bibliothek auf
    dem aktuellen Stand ihrer Linie: die Symfony-Komponenten `clock`,
    `property-access`, `property-info`, `string`, `type-info` und `uid`
    (8.1.9 bis 8.1.11), die Polyfills (1.43), `deprecation-contracts` 3.8.1,
    `phpdocumentor/reflection-common` 2.2.1 und `type-resolver` 2.1.0,
    `phpstan/phpdoc-parser` 2.4.1, `webmozart/assert` 2.5.0. Kein
    Hauptversionssprung, kein neues Paket. Zurückgestellt sind nur
    `doctrine/deprecations` 1.2.0 und `paragonie/constant_time_encoding`
    3.1.4: Beide sind jünger als die Schonfrist von 7 Tagen, die für
    Dependabot gilt.

  **Für Betreiber:** Wirksam wird das erst mit einem neuen Image. Das
  veröffentlichte `:latest` (0.9.0) enthält noch PHP 8.5.9. Wer aus dem
  Quellbaum baut: `docker compose build --pull && docker compose up -d`. Wer
  die mitgelieferte `docker-compose.yml` nutzt, holt mit `docker compose pull
  db && docker compose up -d db` das neue MariaDB-Image; die Daten im Volume
  `db_data` bleiben dabei erhalten.

- **Veröffentlichungs-Veto ließ sich durch einen abgebrochenen
  Speichervorgang umgehen** (Audit N49). Beim Speichern eines Pferds wurde
  `is_published = 1` festgeschrieben, bevor die Addons über
  `horse.publish_blockers` Einwände erheben konnten. Brach das Speichern
  dazwischen ab, etwa durch ein Jahr „70000“ in einer Zuordnungszeile, blieb
  das Pferd ungeprüft öffentlich. Damit ließ sich auch die Freigabe-Grenze
  eines Addons wie `plausibilitaetspruefung` umgehen. Das Häkchen wird jetzt
  erst gesetzt, wenn kein Einwand vorliegt: beim Anlegen, beim Bearbeiten
  und neu auch im CSV-Import. Jahresangaben in Zuordnungszeilen außerhalb
  von 1600 bis zum Folgejahr werden wie beim Todesjahr verworfen. Ein
  bereits veröffentlichtes Pferd bleibt beim Speichern vorläufig
  veröffentlicht (unverändert); das Veto prüft es am Ende erneut.

- **Docker: Die Schutzregeln für `public/uploads` kamen bei
  Bestandsinstallationen nie an** (Audit N41; #262, #366, #367).
  `public/uploads` ist das Volume `uploads_data`, und Docker füllt ein Volume
  nur beim ersten Start aus dem Image. Die `.htaccess` darin blieb auf dem
  Stand der Erstinstallation:
  - Auf Installationen aus 0.7.x stand dort weiter die Referer-Regel, die das
    eigene Logo mit 403 beantwortete (#367).
  - Die harte Sperre `public/uploads/horses/.htaccess` (#366) fehlte im Image
    ganz, weil `.dockerignore` sie ausschloss. Liegengebliebene Altfotos waren
    damit statisch abrufbar, auch die depublizierter Pferde.

  Das Image bringt die Regeln jetzt als Apache-Konfiguration mit
  (`docker/apache-uploads.conf`, aktiviert als `zz-uploads`):
  `AllowOverride None` für `/uploads`, kein Skript, Punktdateien gesperrt,
  Einbettungsschutz für Bilder und eine harte Sperre für `/uploads/horses/`.
  Das gilt unabhängig vom Inhalt des Volumes; eine eingeschleuste `.htaccess`
  im Volume kann keinen PHP-Handler mehr einschalten. Ein Test hält die
  Endungsliste von Konfiguration und `public/uploads/.htaccess` gleich.
- **Fotos verraten nicht mehr, wo sie aufgenommen wurden** (Audit M21).
  Hochgeladene Pferdefotos und das Verbandslogo wurden bisher unverändert
  gespeichert und an jeden Besucher ausgeliefert, samt GPS-Position,
  Aufnahmezeit, Kameramodell und Seriennummer. Damit ließ sich zum Beispiel
  die Hofadresse eines Besitzers ablesen, dessen Kontakt gar nicht öffentlich
  ist. Der Kern entfernt beim Upload jetzt EXIF-, XMP- und IPTC-Daten,
  Kommentare, eingebettete Vorschaubilder und angehängte Daten wie
  Bewegungsfotos und HDR-Zusatzbilder aus JPEG, PNG, WebP und GIF, bevor die
  Datei abgelegt wird. Farbprofil und Ausrichtung bleiben erhalten. GD ist
  dafür nicht nötig (neue Klasse `App\Service\BildMetadaten`). Uploads,
  deren Dateiaufbau sich nicht lesen lässt, werden abgelehnt; beim Logo
  bleibt dann das bisherige.

  **Betreiber:** Das Update (`SCHEMA_VERSION` 29) bereinigt einmalig auch
  alle vorhandenen Fotos in `storage/horses` und im Altort
  `public/uploads/horses` sowie das Logo. Die Originale werden dabei
  umgeschrieben – **vorher eine Sicherung ziehen**. Im Web arbeitet der
  Schritt höchstens 20 Sekunden je Aufruf und setzt beim nächsten Versuch
  (nach 15 Minuten) hinter dem gemerkten Stand fort; schneller geht es mit
  `php database/migrate.php`, das ohne Zeitgrenze läuft. Nicht lesbare
  Altdateien bleiben unverändert und stehen im Fehlerprotokoll
  (`BildMetadaten: nicht lesbar …`). **Sicherungen und
  Datenmigrations-Archive von vor dem Update enthalten die Metadaten
  weiterhin**; nach dem Zurückspielen solcher Dateien den Marker
  `migration_bildmetadaten_entfernen` in `settings` löschen und
  `php database/migrate.php` ausführen. Vorschaubilder gedrehter oder
  umgeschriebener Fotos werden verworfen und neu erzeugt.

- **Gewechselte oder depublizierte Hauptbilder blieben bis zu einem Jahr im
  Cache** (Audit M14). Die Bildadresse hing nur an der Pferde-ID, wurde aber
  ein Jahr lang als `public` zwischengespeichert. Nach einem Wechsel des
  Hauptbilds sahen Besucher und Redakteure weiter das alte Foto; hinter einem
  CDN oder Proxy-Cache blieb das Foto eines depublizierten Pferds sogar für
  jeden abrufbar. Die Adressen tragen jetzt eine Version (`&v=…`), die sich
  mit dem Foto ändert. Ein Jahr lang cacht nur noch der Browser, und nur bei
  passender Version. Gemeinsame Zwischenspeicher fragen nach spätestens fünf
  Minuten wieder nach (`s-maxage=300`), Adressen ohne Version gelten fünf
  Minuten.

  **Betreiber:** Ein vorgeschalteter Cache muss `s-maxage` beachten; Regeln,
  die eine feste Edge-TTL erzwingen, heben den Schutz auf (siehe
  `docs/security.md`). Proxies fragen häufiger nach (304 über PHP), und alle
  Browser laden die Fotos nach dem Update einmal neu.
- **Addon-Store: Schutz vor Archivbomben aus fremden Repositories** (Audit
  N16). Bisher war nur die heruntergeladene, komprimierte Größe begrenzt
  (20 MB). Ein Repository mit vielen Pfaden auf denselben Null-Blob konnte
  deshalb schon beim bloßen Anzeigen des Katalogs Gigabytes nach `/tmp`
  entpacken, denn PHP entpackt ein `.tar.gz` bereits beim Öffnen
  vollständig. Jetzt wird das Archiv gestreamt und begrenzt entpackt.
  Archive mit mehr als 100 MB entpackt oder mehr als 10.000 Einträgen lehnt
  der Store mit Begründung ab; eine abgeschnittene Datei wird als beschädigt
  erkannt. Temporäre Arbeitsverzeichnisse (`hengst_addon_*`) werden auch
  dann entfernt, wenn eine Anfrage an `max_execution_time` scheitert.

  **Für Betreiber:** Das offizielle Addons-Repository liegt weit unter den
  Grenzen (rund 3 MB, 300 Einträge). Fremd-Repositories oberhalb der
  Grenzen lassen sich nicht mehr durchsuchen oder installieren; die Meldung
  im Store nennt den Grund. Im Spitzenwert braucht ein Store-Abruf bis zu
  etwa 220 MB freien Platz in `sys_get_temp_dir()`. Reste früherer
  Abbrüche (`/tmp/hengst_addon_*`) können einmalig von Hand gelöscht
  werden.

- **Deinstallieren mit Datenlöschung führte Code nie freigegebener oder
  veränderter Addons aus** (Audit N15). Die Aufräumroutine eines Addons
  (`uninstall()`) lief auch für Addons, die nie aktiviert wurden oder deren
  Code seit der Freigabe ausgetauscht war; wer Schreibzugriff auf `plugins/`
  hatte, bekam so seinen Code über einen Admin-Klick ausgeführt. Sie läuft
  jetzt nur noch in zwei Fällen: Ein aktiviertes Addon hat im selben Aufruf
  die Ladeprüfung bestanden, oder ein deaktiviertes Addon ist exakt
  unverändert gegenüber seiner letzten Freigabe (voller Fingerabdruck; eine
  erhöhte Versionsnummer genügt hier bewusst nicht). Sonst wird nur
  abgearbeitet, was das Addon in seiner `plugin.json` angibt. Die
  Bestätigungsseite sagt vorher, ob Code des Addons ausgeführt wird.

  **Für Betreiber:** Bei nie aktivierten, veränderten oder inkompatiblen
  Addons, bei Addons, die vor diesem Release deaktiviert wurden, und bei
  deaktivierten Addons, die ein Kern-Update seitdem aktualisiert hat,
  entfällt die eigene Aufräumroutine (etwa zurückgesetzte Captcha-Auswahl,
  Zählerstände). Soll sie laufen, das Addon vor dem Deinstallieren
  aktivieren.
- **Die Schutzdateien unter `public/uploads` kamen per Update nie an**
  (Audit N19). Das In-Place-Update übersprang `public/uploads`
  vollständig, auch `public/uploads/.htaccess` und
  `public/uploads/horses/.htaccess`. Auf aktualisierten Installationen
  fehlten deshalb die harte Sperre des statischen Wegs zu Pferdefotos (#366)
  und die Korrektur der Referer-Regel (#367), die in der Altfassung falsch
  herum wirkte.

  Beide Dateien gehören jetzt zum Kern: Updates liefern sie aus, die
  Integritätsprüfung prüft und repariert sie. Ein Migrationsschritt
  (`SCHEMA_VERSION` 31) legt sie auf Bestandsinstallationen einmalig an bzw.
  ersetzt bekannte Altfassungen – auch dann, wenn sie per FTP im ASCII-Modus
  hochgeladen wurden und andere Zeilenenden haben. Eine vom Betreiber
  geänderte Fassung bleibt stehen, wird gemeldet und erscheint in der
  Integritätsprüfung als „geändert“. Lässt sich eine Datei nicht schreiben,
  meldet sich der Schritt offen und wird wiederholt; bis dahin zeigt die
  Integritätsprüfung sie als „fehlt“ und kann sie reparieren. Meldet die
  Pferdefoto-Verschiebung (#366) liegengebliebene Fotos, sagt sie jetzt
  ausdrücklich, wenn `public/uploads/horses/.htaccess` fehlt.

- **Zusammenführen von Kontakten konnte private Kontaktdaten veröffentlichen**
  (Audit M9). War der behaltene Kontakt für die Veröffentlichung seiner
  Kontaktdaten freigegeben, der aufgegebene aber nicht, wanderten
  Ansprechpartner, Anschrift, E-Mail und Telefonnummern des aufgegebenen
  Datensatzes in die leeren Felder. Damit standen sie ohne Einwilligung auf
  der öffentlichen Kontaktseite und auf den Pferdeseiten, auf denen der
  Kontakt als Deckstation genannt ist. Die Vorschau hatte das Gegenteil
  zugesichert.

  In dieser Konstellation werden diese Felder jetzt nicht mehr ergänzt. Die
  Freigabe des behaltenen Kontakts bleibt unverändert. Die Erfolgsmeldung
  nennt, wie viele Angaben zurückgehalten wurden; sie bleiben bis zum Leeren
  des Papierkorbs am aufgegebenen Datensatz. Die Vorschau zeigt, ob der
  aufgegebene Datensatz freigegeben ist, und die Zielauswahl, welche Kontakte
  ihre Kontaktdaten öffentlich zeigen. Das Audit-Log nennt nur die
  Feldnamen, keine Werte. Die Liste der freigabepflichtigen Felder steht
  jetzt an einer Stelle (`ContactController::RELEASE_GATED_FIELDS`); die
  öffentliche Kontaktseite benutzt sie mit. Der Redirect nach dem
  Zusammenführen trägt zusätzlich `merged_withheld` – das betrifft nur
  Skripte oder Tests, die die Adresse exakt vergleichen.

- **Passwort-Reset-Links ließen sich über den Host-Header umlenken** (Audit
  M6). Ohne gesetzte Stamm-URL, `APP_URL` oder `TRUSTED_HOSTS` bildete eine
  frisch eingerichtete Instanz die Links in Reset-, Verifizierungs- und
  Adressbestätigungsmails aus dem Host-Header der Anfrage. Ein Angreifer
  konnte so mit `POST /forgot-password` und `Host: evil.example` ein
  gültiges Reset-Token auf seine eigene Domain leiten. Diese Mails werden
  ohne feste Stamm-URL jetzt **nicht mehr verschickt** (neue Klasse
  `App\Security\BaseUrl`). Selbstregistrierung und Adressänderung melden in
  diesem Fall vorab, dass sie derzeit nicht möglich sind, statt ein Konto
  oder einen Antrag anzulegen, der nie bestätigt werden kann.
  `/forgot-password` antwortet unverändert. Die DSGVO-Benachrichtigung an
  die Admins kommt weiterhin, aber ohne absoluten Link. Jede Verweigerung
  steht im Audit-Log („E-Mail-Versand verweigert (keine feste Stamm-URL)“),
  und das Admin-Dashboard zeigt eine rote Warnung. Der
  Einrichtungsassistent fragt die Stamm-URL ab und prüft sie wie die
  Systemeinstellungen; lokale und private Adressen werden abgelehnt (für
  Testinstallationen das Feld leer lassen oder `APP_URL` setzen). Die
  Env-Ersteinrichtung verlangt `APP_URL` bewusst nicht, empfiehlt es aber
  dringend (`.env.example`, README, Hinweis im Server-Log).
  **Bestehende Installationen ohne Stamm-URL:** Bitte unter Admin >
  Systemeinstellungen die Stamm-URL eintragen oder `APP_URL` bzw.
  `TRUSTED_HOSTS` setzen, sonst kommen keine Reset-Mails mehr an.

- **Entzogene Rechte kamen mit einem Update zurück** (Audit M22, N18). Zwei
  Standardrechte-Seeds im Schema-Migrator haben aus dem aktuellen
  Rechtebestand geschlossen, ob sie schon gelaufen waren. Dadurch haben sie
  bewusst entzogene Rechte wieder eingesetzt:
  - Wer allen Gruppen sämtliche Leserechte entzogen hatte, etwa für eine rein
    interne Instanz, bekam beim nächsten Update mit Schemaänderung
    `horses.view` für die Gruppe „Gast“ zurück. Die Gruppe „Editor“ erhielt
    wieder die vollen Pferde- und Kontaktrechte. Der öffentliche Katalog war
    damit ohne Hinweis wieder offen.
  - Beim Update von v0.7.x hat die Migration das Gast-Recht `persons.view`
    wieder eingesetzt, auch wenn ein Admin es entzogen hatte. Die
    Zusammenlegung zu `contacts` (#336) machte daraus `contacts.view`. Nicht
    angemeldete Besucher sahen damit die Kontaktseiten unter `/kontakt` mit
    zugeordneten Pferden und, wo `contact_public` gesetzt ist, auch mit
    Telefon, E-Mail und Anschrift. Der Kommentar im Code behauptete das
    Gegenteil.

  Beide Seeds laufen jetzt genau einmal und halten das in `settings` fest
  (`migration_66_standardrechte_seed`,
  `migration_293_gastrecht_personenseite`). Maßgeblich sind der Schema-Stand
  vor dem Update und der vorgefundene Tabellenaufbau, nicht der
  Rechtebestand. Upgrades von Ständen vor v0.4.0 (ohne Leserecht) bzw. vor
  v0.6.0 (ohne Personenseite) erhalten die Vorgaben weiterhin, genau einmal.
  Bestehende Installationen werden beim Update nur markiert, an ihren Rechten
  ändert sich nichts. `SCHEMA_VERSION` steigt auf 22, die Migration läuft
  beim nächsten Seitenaufruf.

  **Wer schon von v0.7.x aktualisiert hat** und der Gruppe „Gast
  (Öffentlich)“ damals `persons.view` entzogen hatte, sollte unter
  „Gruppen & Berechtigungen“ (`/admin/groups`) prüfen, ob die Gruppe beim
  Bereich Kontakte das Leserecht (`contacts.view`) hat, und das
  Recht bei Bedarf entfernen. Automatisch geht das nicht: Aus dem Bestand ist
  nicht erkennbar, ob das Recht bewusst vergeben oder durch den Fehler
  eingesetzt wurde. Auch der Rückweg `database/rollback-336.php` würde in
  diesem Fall das fälschlich gesetzte `persons.view` wiederherstellen; das
  Archiv `migration_336_rechte_vorher` in `settings` enthält dann einen
  Eintrag `{"module":"persons","action":"view"}` für die Gast-Gruppe, der
  vor dem Rückweg zu entfernen ist.

- **Die vollautomatische Ersteinrichtung gibt dem ersten Besucher keine
  Admin-Sitzung mehr** (Audit H2). Mit `ADMIN_*` in der Umgebung richtete
  schon ein beliebiger erster Aufruf von `/setup` die Instanz ein – und der
  Aufrufer bekam dabei die Sitzung des neuen Admin-Kontos, ohne das Passwort
  zu kennen. Er konnte seinen eigenen zweiten Faktor einrichten und den
  Betreiber aussperren. Dasselbe galt nach jedem Werksreset.

  Jetzt legt der erste Aufruf nur das vorgegebene Konto an und leitet auf
  `/login` weiter. Angemeldet wird mit `ADMIN_USERNAME` oder `ADMIN_EMAIL`
  und `ADMIN_PASSWORD`, danach folgt die 2FA-Einrichtung.

  Zweite Lücke derselben Art: Ein ungültiger `ADMIN_*`-Wert – etwa das
  bisherige README-Beispiel `ADMIN_USERNAME=admin`, ein reservierter Name –
  fiel still auf den Wizard zurück, und der bot dem ersten Besucher das
  Admin-Formular an. **Sobald eine `ADMIN_*`-Variable gesetzt ist, müssen
  jetzt alle gültig sein** (dieselben Regeln wie beim normalen Anlegen, dazu
  kein Beispielpasswort wie `change-me`), ebenso Datenbankverbindung,
  `SITE_NAME` und `APP_KEY`. Sonst zeigt `/setup` eine Fehlerseite ohne
  Formular (HTTP 503), und `POST /setup` ist gesperrt. Fehlerdetails der
  Datenbank stehen nur noch im Server-Log.

  **Für Betreiber:** Betrifft nur noch nicht eingerichtete Instanzen. Eigene
  Provisionierungsskripte, die sich auf `GET /setup` → `/2fa/setup`
  verlassen, brauchen einen Login-Schritt. Wer bisher das README-Beispiel
  (`admin` / `change-me-too`) verwendet hat, muss es vor einer erneuten
  Einrichtung ersetzen.

- **Dependabot führt Laufzeit-Abhängigkeiten nicht mehr selbst zusammen**
  (Audit N5). Seit #353 liefert der Kern `web-auth/webauthn-lib` samt rund 30
  Folgepaketen im Passkey-Anmeldepfad aus, als `vendor/` im Zip und im
  Docker-Image. Der Auto-Merge-Workflow unterschied bisher nur Major- von
  anderen Updates. Updates dieser Bibliotheken kamen so ohne Durchsicht nach
  `main`. Automatisch zusammengeführt werden jetzt nur noch GitHub-Actions,
  Docker-Basisimages und Entwicklungsabhängigkeiten (`require-dev`), jeweils
  Patch und Minor. Bei Composer gilt das zusätzlich nur, wenn der Laufzeitteil
  von `composer.lock` unverändert bleibt. Alles andere wartet auf ein
  manuelles Review, auch jedes Ökosystem, das der Workflow nicht kennt. Die
  überholten „dev-only“-Hinweise in `.github/dependabot.yml`, `tests.yml` und
  `docs/development.md` sind korrigiert.

- **TOTP-Secret fail-closed** (Audit N8). Ließ sich ein gespeichertes
  TOTP-Secret nicht entschlüsseln, etwa nach einem Wechsel des `APP_KEY`,
  wurde bisher still der Chiffretext als Secret verwendet. Wer einen
  Datenbank-Dump besaß, konnte daraus gültige Codes berechnen. Jetzt wird die
  Prüfung abgelehnt (Anmeldung, Step-up, Neuerzeugung der Backup-Codes) und
  im Audit-Log als „TOTP-Secret nicht lesbar“ vermerkt; das Update-Protokoll
  nennt die Zahl betroffener Konten. Betroffene melden sich per Backup-Code
  an, die Verwaltung setzt ihre 2FA zurück. Unverschlüsselte Altbestände im
  Base32-Format gelten bis zum nächsten Minor-Release weiter und werden beim
  Update verschlüsselt.
- **Fremdregistrierungen blockieren Adressen nicht mehr dauerhaft** (Audit
  N54). Wer ein Konto auf eine fremde E-Mail-Adresse registriert, kann sie
  nur noch bis zur automatischen Bereinigung belegen. Ein Passwort-Reset
  durch den Inhaber des Postfachs übernimmt das Konto.

- **Passkey hinzufügen verlangt eine frische Bestätigung** (Audit M15).
  Bisher genügte eine angemeldete Sitzung, um einen eigenen Passkey
  anzuhängen, der als vollwertiger zweiter Faktor gilt. Damit ließ sich die
  Schranke aus #112 umgehen, auch bei Administratoren mit
  Authentikator-App. Hat ein Konto bereits einen zweiten Faktor, verlangt das
  Hinzufügen jetzt Passwort und diesen Faktor (Freigabe 10 Minuten), ebenso
  das Entziehen eines Passkeys und das Einschalten des Mailcodes. Nach dem
  Hinzufügen geht ein Hinweis an die hinterlegte Adresse.
- **Mailcode ausschalten und E-Mail-Adresse ändern verlangen bei Konten mit
  zweitem Faktor dieselbe Bestätigung** (Audit M17). Wer Sitzung und Passwort
  hatte, konnte bisher auf zwei Wegen das Konto an sich binden:
  - den Mailcode abschalten und danach ohne Nachweis eine eigene
    Authentikator-App einrichten, oder
  - die Adresse und damit den Mailcode-Faktor auf ein eigenes Postfach
    umtragen.

  Mailcode-Konten bestätigen mit einem Code an die bisherige Adresse. Nach
  einer Adressänderung geht ein Hinweis an die alte Adresse.
- **Die Bestätigung richtet sich nach dem Faktor, den das Konto hat** (Audit
  N10). Passkey-Konten bestätigen mit dem Passkey statt mit einem Mailcode.
  Ein Mailcode zählt nur noch, wenn er Faktor des Kontos ist und das Konto
  kein TOTP hat. Probecodes gibt es nur noch für Konten, die den Mailcode
  nutzen oder einschalten dürfen. Passkey-Konten ohne E-Mail-Adresse kommen
  wieder an neue Backup-Codes. Beim ersten Passkey entstehen Backup-Codes,
  falls es noch keine gibt.
- **Ein offener Antrag auf eine neue E-Mail-Adresse überlebt keinen
  Passwortwechsel mehr** (Audit M16). Ihn verwerfen jetzt:
  - ein selbst geändertes Passwort
  - ein Reset per Link
  - ein erzwungener Wechsel
  - eine Neusetzung oder Adressänderung durch die Verwaltung
  - „2FA Reset“

  Bisher konnte ein Angreifer einen vorbereiteten Antrag nach der
  Incident-Response noch bestätigen und das Konto über „Passwort vergessen“
  übernehmen.
- **„2FA Reset“ entfernt jetzt auch Passkeys und beendet alle Sitzungen des
  Kontos** (Audit N60). Bisher blieben die Passkeys stehen: Der Benutzer
  blieb ausgesperrt, ein gestohlener Passkey blieb gültig, und eine noch
  offene Sitzung konnte nach dem Reset ohne Nachweis einen eigenen Faktor
  einrichten. Die API-Schlüssel des Kontos werden dabei widerrufen – bei einem
  nur verlorenen Gerät muss der Benutzer sie neu anlegen. Die Benutzerliste
  zeigt Passkeys an und bietet den Reset auch für Konten an, die nur einen
  Passkey haben.

- **Brute-Force-Zähler sind jetzt atomar** (Audit M20). Bisher prüfte der
  Kern erst die Zahl der Fehlversuche, dann Passwort oder Code, und buchte
  den Fehlversuch zuletzt. Parallel gestartete Anfragen sahen dazwischen alle
  denselben alten Stand; so ließ sich ein Vielfaches der erlaubten Versuche
  für Passwort, TOTP-, Mail- und Backup-Code erzwingen. Anmeldung, zweiter
  Faktor samt Step-up (auch per Passkey), erzwungener Passwortwechsel,
  „Passwort vergessen“, Registrierung, DSGVO-Formular und der Versand von
  Mail- und Bestätigungscodes buchen den Versuch jetzt zuerst und zählen
  danach (`RateLimiter::reserveAttempt()`). Auch der Zähler je Mailcode wird
  vor der Prüfung gebucht.
- **IPv6: Rate-Limits zählen je /64-Präfix** (Audit M7). Wer ein IPv6-Netz
  besitzt, konnte bisher jede Anfrage von einer neuen Adresse schicken, und
  keine IP-Grenze griff. Adressen aus demselben /64 teilen sich jetzt einen
  Zähler (`ClientIp::rateLimitKey()`), auch in den Formularen der Addons.
  Die Anmeldung hat bei IPv6 zusätzlich eine Stufe je /48 (100 Fehlversuche
  in 15 Minuten).
- **Kontoweite Bremse statt Sperre** (Audit M7). Nach zehn Fehlversuchen
  gegen dasselbe Konto in 15 Minuten, gleich von welchen Adressen, verlangt
  die Anmeldung zusätzlich die Spam-Schutz-Abfrage (neuer Kontext
  „Anmeldung“; empfohlen wird ein Proof-of-Work-Anbieter wie Altcha). Das
  Konto wird dabei nie gesperrt, der Schutz gegen Aussperren aus #115 bleibt
  erhalten.
- **„Passwort vergessen“ zusätzlich je Empfänger begrenzt** (Audit M7):
  höchstens drei Reset-Mails je Adresse und Stunde. Die Antwort bleibt in
  jedem Fall gleich, und die Adresse wird dafür nur als Hash gespeichert.
- **Einmal-Nachweise werden nur einmal verbraucht** (Audit N43). Ein
  Backup-Code ließ sich mit parallelen Anfragen mehrfach einlösen, und eine
  laufende Einlösung konnte einen gerade neu erzeugten Codesatz mit dem alten
  überschreiben. Beim TOTP-Code ließ sich der gespeicherte Zeitschlitz
  senken. Backup-Codes, TOTP-Zeitschlitze (Anmeldung und Step-up) und
  Mailcodes werden jetzt per Vergleich mit dem gelesenen Stand verbraucht.

- **SSO: kein Ausweichen mehr auf `preferred_username` im generischen
  OIDC-Modus** (Audit M19). Lieferte der Identity-Provider keinen oder einen
  leeren `email`-Claim, meldete der SSO-Login bisher das lokale Konto an,
  dessen Adresse im `preferred_username` stand – auch wenn der Provider
  ausdrücklich `email_verified=false` meldete. Bei Keycloak und Authentik ist
  dieser Wert der frei wählbare oder änderbare Benutzername: Ein beliebiger
  IdP-Benutzer ohne hinterlegte Adresse konnte sich so als lokaler
  Administrator anmelden. Im generischen Modus zählt jetzt nur noch ein
  `email`-Claim mit `email_verified: true`. Ein ausdrückliches
  `email_verified=false` (auch JSON-null) führt in beiden Modi immer zur
  Ablehnung. Der Rückfall auf den UPN bleibt nur im ENTRA-Modus, weil dort
  der Tenant die Namen vergibt.
- **SSO-Anmeldungen umgingen lokale zweite Faktoren** (Audit N9). Nach dem
  SSO-Login entstand die Sitzung ohne Prüfung von TOTP, Passkey oder
  Mailcode; auch die 2FA-Pflicht für Administratoren und die der Gruppen
  griffen nicht, obwohl die Gruppenverwaltung sie zusagte. SSO-Logins
  durchlaufen jetzt dieselbe Faktorweiche wie der Passwort-Login und räumen
  eine bestehende Anmeldung einer anderen Identität in derselben Sitzung
  ab. Im Audit-Log sind sie gekennzeichnet (Provider, `iss`, `sub`, Art des
  zweiten Faktors).

- **Alte Sitzungen gelten nach einem Werksreset oder einer Neueinrichtung
  nicht mehr für neue Konten** (Audit M24).
  - Bisher vergab der Reset die Benutzer-IDs wieder ab 1. Eine noch offene
    Sitzung eines früheren Benutzers galt danach für das neu angelegte Konto
    mit derselben ID, beim Setup-Admin bis hin zu vollen
    Administratorrechten. Das betraf auch halbe Anmeldungen während der 2FA
    und den Passkey-Zwischenschritt, ebenso ein Setup mit „Datenbank
    überschreiben“ oder mit neuer Datenbank.
  - Jede Installation trägt jetzt eine zufällige Installationskennung
    (`settings.install_epoch`). Setup (Assistent und Umgebungsvariablen) und
    Werksreset erzeugen sie neu, jede Anmeldung merkt sie sich, und Sitzungen
    mit abweichender Kennung werden verworfen.
  - Zusätzlich laufen die Nummern von Benutzern, Pferden und Kontakten nach
    einem Reset weiter.

- **Gesperrte Sitzungen behalten auf öffentlichen Seiten keine
  Mitgliederrechte mehr** (Audit N14).
  - Betroffen waren Sitzungen gelöschter oder deaktivierter Konten und
    Sitzungen nach einem Passwortwechsel. Sie galten weiter für
    Zusatzfunktionen mit Sichtbarkeit „Mitglieder“ (`FeatureGate`) und für
    Seiten, die nur Berechtigungen prüfen.
  - Alle Stellen nutzen jetzt dieselbe Sitzungsprüfung
    (`App\Service\LoginSession`). Gruppenabfragen
    (`GroupMembership::isAdmin()`, `groupIds()`, `hasPermission()`)
    berücksichtigen nur noch aktive Konten.

- **„Lesen“ gab in der Verwaltung alle Kontaktdaten und unveröffentlichte
  Pferde preis** (Audit M10, M13). Das Recht `view` für Pferde und Kontakte
  steuerte zugleich die öffentliche Sichtbarkeit und den vollen Lesezugriff
  im Verwaltungsbereich. Jedes Konto einer Gruppe mit „Lesen“, etwa der
  Standardgruppe der Selbstregistrierung, las in `/admin/contacts` E-Mail,
  Telefon, Anschrift, Ansprechpartner und Notiz aller Kontakte, auch der
  unveröffentlichten, und sah in `/admin/horses`, `/admin/horses/search` und
  bei den Pferdefotos alle unveröffentlichten Pferde.
  - „Lesen“ öffnet im Verwaltungsbereich jetzt nur noch den veröffentlichten
    Bestand, ohne private Kontaktdaten (E-Mail, Telefon, Mobil, Straße, PLZ,
    Freitext-Anschrift, Ansprechpartner, Notiz). Suche und Filter laufen
    dann nicht über diese Felder.
  - Unveröffentlichtes und private Daten sehen nur Gruppen mit dem neuen
    Recht „Intern lesen“ (`horses.internal`, `contacts.internal`) oder mit
    Bearbeiten, Löschen oder Veröffentlichen.
  - `/admin/horses` zeigt Namensvorschläge und Filter für Züchter, Besitzer,
    Halter und Deckstation nur noch mit `contacts.view`, ohne interne
    Kontakt-Einsicht nur für veröffentlichte Kontakte. Bisher genügte
    `horses.view`, und die Liste enthielt auch unveröffentlichte Personen.
  - „Intern lesen“ kann der Gast-Gruppe nicht vergeben werden.

  **Migration (`SCHEMA_VERSION` 26):** Jede Gruppe, die bisher „Lesen“ für
  Pferde oder Kontakte hatte, bekommt einmalig „Intern lesen“ und behält so
  ihre Sicht. Ausgenommen sind Administrator, Gast, die Standardgruppe der
  Selbstregistrierung und die Zielgruppe des Addons mitglieder-konten
  (`plugin_mitglieder_konten_gruppe`); das Migrationsprotokoll nennt sie.
  **Bitte prüfen Sie danach unter „Gruppen & Berechtigungen“, welche Gruppen
  das Recht behalten sollen** – besonders Gruppen, die „Lesen“ nur bekommen
  hatten, damit angemeldete Mitglieder den Katalog sehen; das ist jetzt nicht
  mehr nötig (siehe „Geändert“). Wer eine der ausgenommenen Gruppen für
  vertraute Mitarbeiter nutzt, trägt „Intern lesen“ dort nach. Nach einem
  Werksreset oder einem Restore ohne `schema_version` vergibt die Migration
  nichts.

- **Der Katalog beachtet das Gast-Recht „Kontakte → Lesen“** (Audit M18).
  Wer der Gast-Gruppe `contacts.view` entzog, blendete Züchter, Besitzer und
  Deckstationen zwar auf der Pferdeseite aus. `/katalog` zeigte sie aber
  weiter: auf jeder Karte, beim Nachladen, in den Vorschlagslisten der Filter
  (sogar ohne `horses.view`) und über die Kontaktfilter als Namens-Orakel.
  Ohne das Recht bleiben die Namen jetzt auf Karten und beim Nachladen leer.
  Die Vorschlagslisten und die Felder Züchter/Besitzer entfallen, und die
  Filter Züchter, Besitzer, Halter und Deckstation sowie der Kontaktteil der
  allgemeinen Suche treffen nichts mehr; Freitext-Stationen ohne Datensatz
  treffen weiter. **Eingebettete Kataloge mit einem solchen Vorfilter zeigen
  dann „Keine Treffer“ samt Hinweis.** Katalog, Pferdeseite und Kontaktseite
  prüfen das Recht jetzt an einer Stelle
  (`PublicController::kontakteSichtbar()`).

- **JSON-API: Kontaktnamen nur noch mit `contacts.view`** (Audit N7).
  `breeder`, `owner` und `breeding_station` sind `null`, wenn dem Schlüssel
  „Kontakte → Lesen“ fehlt, beim Besitzer oder im Scope. Die Feldmenge
  bleibt gleich, und der reine Freitext einer Deckstation ohne Verknüpfung
  bleibt erhalten. **Eine Anbindung, deren Schlüssel nur „Pferde → Lesen“
  trägt, bekommt die Namen nicht mehr.** Dafür einen neuen Schlüssel mit
  beiden Rechten ausstellen; `/api-keys` weist darauf hin.

- **Pferdeseite: Ort und Website ausgeblendeter Kontakte** (Audit N11). Ohne
  `contacts.view` verschwand zwar der Name einer Person. Ort, Bundesland,
  Land und der Link auf ihre Website standen aber weiter da, sobald die Zeile
  zusätzlich eine Freitext-Deckstation oder ein Herkunftsland trug. Die
  Angaben erreichen jetzt weder die Seite noch den Hook
  `horse.detail_sections`; dort sind ohne das Recht auch `contact_id` und
  `station_contact_id` `null`.

- **Die Farb- und Rassenliste verrät keine unveröffentlichten Pferde mehr**
  (Audit N12). Die Auswahllisten des Katalogs enthielten Werte aller Pferde,
  auch der zurückgehaltenen, und wurden sogar ohne `horses.view` geladen. Sie
  enthalten jetzt nur Werte veröffentlichter Pferde und entfallen ohne das
  Recht.

  **Migration (`SCHEMA_VERSION` 27):** Die Indizes `idx_horses_color` und
  `idx_horses_breed` bekommen `is_published` als dritte Spalte, damit die
  Liste ein reiner Indexzugriff bleibt (#221; gemessen auf 50.000 Pferden:
  95,6 ms ohne, 0,5 ms mit erweitertem Index). Das Update baut die beiden
  Indizes einmalig online neu auf, je Index mit einem einzigen
  `ALTER TABLE`.
- **DSGVO-Löschung und -Anonymisierung ließen Deckstationsnamen zurück**
  (Audit M11). Beim Speichern eines Pferds übernimmt der Kern den Namen der
  Deckstation als Kopie in den Pferdedatensatz. Nach dem endgültigen Löschen
  eines Kontakts (DSGVO oder Papierkorb) wurde diese Kopie zum öffentlichen
  Freitext: Katalog, Detailseite, Deckstationssuche und `/api/horses`
  zeigten sie an, auch bei nie veröffentlichten Kontakten. Nach einer
  Anonymisierung stand der alte Name weiter klein unter „Anonymisierte
  Person (#…)“. Die Kopie wird jetzt in derselben Transaktion geleert bzw.
  auf den anonymisierten Namen gesetzt. Das gilt auch für Pferde, die nach
  einem Zusammenführen noch den Namen des aufgegebenen Kontakts trugen – sie
  zeigen jetzt den Namen der tatsächlich verknüpften Station.
  Deckstations-Freitexte neben einer verknüpften Station, die wörtlich einem
  bekannten Namen des Kontakts entsprechen (auch einem früheren, laut
  Protokoll), werden ebenfalls geleert. Abweichender Freitext bleibt als
  Pferdehistorie stehen, Schreibvarianten eines Namens werden nicht
  erkannt. Die öffentliche Detailseite zeigt unter einer verknüpften
  Deckstation keine abweichende Namenskopie mehr.

  Kopien aus **früheren** Papierkorb-Löschungen, deren Verknüpfung schon auf
  NULL steht, lassen sich nicht sicher von importiertem Freitext
  unterscheiden und bleiben stehen. Prüfabfrage für Betreiber:
  `SELECT id, name, breeding_station FROM horses WHERE breeding_station_id IS
  NULL AND breeding_station IS NOT NULL;` – bei Bedarf von Hand leeren.

- **Die automatische Personensuche der DSGVO-Verwaltung war unbegrenzt**
  (Audit M12). Eine anonyme Anfrage mit einem Ein-Buchstaben-Namen ließ
  `/admin/gdpr` nahezu jeden Kontakt samt Lösch-Schaltflächen ausgeben, bei
  größeren Beständen bis zum Speicherabbruch – und die Seite ist der einzige
  Ort, an dem sich Anfragen bearbeiten lassen. Der Abgleich beginnt jetzt
  erst ab drei Zeichen, bei kürzerem Namen über die E-Mail-Adresse.
  Platzhalter wie `%` und `_` werden wörtlich genommen, auch in der
  manuellen Suche. Je Anfrage erscheinen höchstens 50 Treffer, mit Hinweis
  auf die manuelle Suche.

- **Die stillgelegten Alttabellen der Kontaktlisten-Umstellung (#336)
  blieben von DSGVO-Aktionen unberührt** (Audit M23).
  `persons_pre_contacts` und `breeding_stations_pre_contacts` behielten
  Name, Anschrift, E-Mail, Telefon und Mitgliedsstatus. Sie wanderten in
  jede Sicherung, und `database/rollback-336.php` hätte sie zurückgeholt.
  Löschung (DSGVO wie Papierkorb) und Anonymisierung erfassen die Altkopie
  jetzt mit; bei der Anonymisierung bleibt die Zeile mit ihrer Kennung
  stehen, alle Angaben einschließlich des Mitgliedsstatus werden geleert.
  Für Auskunftsanfragen zeigt die DSGVO-Verwaltung die Altkopie an (neue
  Admin-Seite `/admin/gdpr/legacy-copy`, die manuelle Suche liefert
  zusätzlich `has_legacy_copy`). Der Rückweg warnt im Prüfmodus und gleicht
  vor dem Zurückrollen erneut ab.

- **Kontaktnamen im Audit-Log** (Audit N45). Anlegen, Ändern, Papierkorb und
  Zusammenführen von Kontakten sowie Dubletten-Entscheidungen schrieben
  Klarnamen bzw. Freitext-Notizen ins Protokoll. Über die Kennung im Namen
  „Anonymisierte Person (#…)“ ließ sich ein anonymisierter Datensatz damit
  wieder zuordnen. Das Protokoll speichert jetzt nur noch Kennungen
  (Dubletten-Entscheidungen: „(Notiz hinterlegt)“). Bei einer
  DSGVO-Löschung oder -Anonymisierung werden Namensangaben in früheren
  Einträgen zu diesem Kontakt durch „[DSGVO entfernt]“ ersetzt, E-Mail-
  Adressen des Kontakts im Mail-Protokoll durch „[Adresse]“.
  Dubletten-Entscheidungen zum Kontakt werden gelöscht (Löschung) bzw. ihre
  Notiz geleert (Anonymisierung). Addons erfahren davon über zwei neue Hooks
  (siehe „Geändert“).

- **Einmaliger DSGVO-Abgleich des Bestands beim Update** (Audit M11, M23,
  N45, N17; `SCHEMA_VERSION` 28, Datenschritt `dsgvo_nachfuehrung`). Gezielt
  rückwirkend, nicht vollständig:
  - Kontakte, die im DSGVO-Protokoll als anonymisiert bzw. gelöscht stehen
    oder den Anonymnamen tragen, werden nachgezogen wie bei einer neuen
    DSGVO-Aktion (Namenskopien, Dubletten-Notizen, Altkopien, Protokoll).
  - Altkopien (#336) endgültig gelöschter Kontakte – DSGVO wie Papierkorb –
    werden entfernt. **`database/rollback-336.php` holt diese Datensätze
    danach nicht mehr zurück.** Die Altkopien bestehender Kontakte samt
    Mitgliedsstatus bleiben unberührt (Vertrag mit dem Addon
    `mitgliedsstatus`, Audit N78).
  - Im Mail-Protokoll (Kategorie `email`) werden Anmeldecodes
    (`Anmeldecode ******`) und E-Mail-Adressen (`[Adresse]`) in allen
    Einträgen maskiert. Neue Mail-Einträge enthalten Adresse und Betreff
    ohnehin nicht mehr (Audit N17, siehe „Keine Einmalcodes und
    Empfängeradressen mehr im Audit-Log“).
  - Historische Protokolleinträge existierender, nicht DSGVO-bearbeiteter
    Kontakte bleiben unverändert.
  - **Bereits erstellte Sicherungen (lokal, S3, WebDAV, FTPS) und extern
    exportierte Protokolle bleiben unverändert** und enthalten die alten
    Angaben weiter, bis sie nach ihrer Aufbewahrungsfrist verfallen.

  Das Update läuft in einer Transaktion; auf großen `audit_logs`-Tabellen
  bedeutet die Maskierung einen Durchlauf über die Kategorie `email`. Das
  Migrationsprotokoll nennt die Zahlen.

- **Keine Einmalcodes und Empfängeradressen mehr im Audit-Log** (Audit
  N17). Der Mailversand protokolliert nur noch den Mail-Typ und eine
  Empfängerreferenz: `Typ: anmeldecode, Empfänger: Benutzer #12` bzw. für
  Adressen ohne Konto (Station, DSGVO-Antragsteller, Kontakt) eine
  pseudonyme Kurzreferenz `extern:<12 Hexzeichen>` (HMAC über die Adresse,
  Schlüssel aus `APP_KEY` abgeleitet). Betreff und Adresse fallen weg, und
  Adressen in Serverantworten („550 5.1.1 <max@verein.de> …“) werden durch
  „[Adresse]“ ersetzt. Bisher standen dort unter anderem die Anmeldecodes
  des E-Mail-Faktors im Klartext, und E-Mail-Adressen überdauerten jede
  DSGVO-Löschung. Auch der Eintrag „Kontohinweis nicht zugestellt“
  (Kategorie `security`) nennt die alte Adresse nur noch als Referenz. Alte
  Einträge maskiert der Datenschritt `dsgvo_nachfuehrung` (siehe oben);
  eine eigene Schemaänderung gibt es nicht.

- **Änderungen an den Mail-/SMTP-Einstellungen werden protokolliert**
  (Audit N6). Das Audit-Log („Mail-Einstellungen aktualisiert“, Kategorie
  `settings`) vermerkt die geänderten Werte als Alt → Neu (Treiber, Host,
  Port, Verschlüsselung, Benutzer, Absender, Benachrichtigungsempfänger)
  und ob das Passwort geändert wurde. Das Passwort selbst wird weder im
  Klartext noch verschlüsselt protokolliert. Eine Umleitung über ein
  fremdes Mail-Relay wird damit nachvollziehbar.

- **CI-Werkzeuge aktualisiert, Stau bei den Dependabot-Updates aufgelöst.**
  Betroffen war nur die CI, nicht die ausgelieferte Anwendung.
  - `.github/pre-commit-requirements.txt`: `pre-commit` 4.6.2 → 4.7.0,
    `virtualenv` 21.7.4 → 21.15.5, `filelock` 3.32.3 → 4.2.9, dazu
    `python-discovery` 1.9.4, `platformdirs` 4.14.5, `nodeenv` 1.12.0,
    `identify` 2.6.20, `distlib` 0.4.4 und neu `packaging` 26.3. Damit sind
    die 31 offenen Dependabot-Meldungen des Repositories (11 davon „hoch“)
    erledigt, und Scorecard „Vulnerabilities“ steht nicht mehr auf 0. Erzeugt
    mit `pip-compile`, alle Hashes zusätzlich gegen PyPI geprüft. Der
    Aufruf in `pre-commit-requirements.in` trägt jetzt
    `--uploaded-prior-to=P7D`: dieselbe Schonfrist von 7 Tagen, die für
    Dependabot gilt.
  - CodeQL-Actions 4.38.1 → 4.39.3. Dependabot hob `init`, `autobuild` und
    `analyze` einzeln; seit 4.38.2 bricht CodeQL bei gemischten Versionen ab.
    Die drei PRs vom 06.10. blieben deshalb rot und offen, und zusammen mit
    zwei weiteren war die Grenze von fünf offenen Action-PRs erreicht. Die
    CodeQL-Actions steigen jetzt als Gruppe (`.github/dependabot.yml`).
  - `harden-runner` 2.21.0 → 2.22.3, `setup-php` 2.37.2 → 2.40.0,
    `setup-python` und `setup-node` 7.0.0 → 7.1.0, `upload-artifact`
    7.0.1 → 7.0.2, `scorecard-action` 2.4.4 → 2.5.0, `docker/login-action`
    4.6.0 → 4.7.0 – jeweils per Commit-SHA.
  - ESLint 10.8.0 → 10.14.0 (`.pre-commit-config.yaml`); das Semgrep-Image
    der CI von einem Stand aus dem Juli auf 1.183.0.
  - E2E-Nachtlauf (`tests/e2e`): Browser-Image `unclecode/crawl4ai`
    0.9.2 → 0.9.5, `python:3.12-slim` 3.12.13 → 3.12.16,
    `mailpit` auf 1.33.0, `cryptography` 50.0.0 → 50.0.2, `pycparser` 3.12,
    `wsgidav` 4.3.5 → 4.4.0 (härtet u. a. das XML-Parsing und schließt ein
    Wettlauffenster beim `PUT` unter Sperre), `json5` 0.17.3, `markupsafe`
    3.0.4, `more_itertools` 11.2.1. `passlib` und `bcrypt` entfallen: `wsgidav`
    braucht sie seit 4.4.0 nicht mehr. Diese Umgebung läuft nicht in der
    PR-CI; geprüft ist, dass sich beide Paketlisten für das Helfer-Image
    (CPython 3.12) mit Hash-Prüfung auflösen lassen.
  - Dependabot erfasst jetzt auch `docker-compose.yml` (Ökosystem
    `docker-compose`); der MariaDB-Digest dort war nie nachgezogen worden.
  - Zurückgestellt, weil jünger als 7 Tage: `harden-runner` 2.22.4,
    `docker/login-action` 4.8.0, `softprops/action-gh-release` 3.0.4,
    Semgrep 1.184.0, `mailpit` 1.33.1 sowie `virtualenv` 21.15.6, `filelock`
    4.2.10 und `python-discovery` 1.9.5.
  - **Kein Update möglich:** `minio/minio` und `minio/mc`, das S3-Ziel des
    E2E-Nachtlaufs. Das Upstream-Projekt ist archiviert, die Images sind von
    Docker Hub entfernt. Der festgenagelte Stand lässt sich auf einem frischen
    Host nicht mehr ziehen; hier braucht es einen Ersatz, kein Update.

### Entfernt

- **Spalte `contacts.membership_status`** (#395). Seit v0.9.0 (#349) zeigte
  der Kern das Feld nicht mehr an und nahm es nicht mehr entgegen; die Angabe
  führt das Addon `mitgliedsstatus`. Die Spalte stand ein Release lang weiter
  da, damit die Übernahme ins Addon laufen konnte. Das Update entfernt sie
  (`SCHEMA_VERSION` 21). **Vorhandene Werte gehen dabei verloren, wenn die
  Instanz die Spalte in `contacts` führte (0.8/0.9) und das Addon
  `mitgliedsstatus` sie nicht vorher übernommen hat.** Wer direkt von v0.7
  hebt, verliert nichts: Die Werte bleiben im stillgelegten Altbestand
  `persons_pre_contacts`, und `mitgliedsstatus` ab 1.1.0 übernimmt sie nach
  dem Update.

### Behoben

- **Gescheiterter Verbindungsaufbau zur Datenbank hinterließ keine Spur**
  (#521). Im Produktivbetrieb endete der Fall in einem blanken `die()`: kein
  Eintrag im Fehlerprotokoll, HTTP 200, auf der Kommandozeile Exit-Code 0. Für
  eine Überwachung, für den Cron-Aufruf von `/cron/run` und für
  Deploy-Skripte sah die Instanz gesund aus. Jetzt steht die Ursache in jeder
  Umgebung im Fehlerprotokoll (sie nennt Benutzer und Host, kein Passwort),
  die Antwort trägt `503`, und ein Kommandozeilen-Prozess endet mit
  Exit-Code 1. Der Text an den Besucher ist unverändert.

- **TLS zur Datenbank: Deprecation bei jedem Verbindungsaufbau** (#520). Die
  TLS-Optionen liefen über `PDO::MYSQL_ATTR_SSL_CA` und
  `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT`; beide sind seit PHP 8.5 veraltet.
  Mit `DB_SSL=true` schrieb jede Anfrage eine bis zwei Zeilen ins
  Fehlerprotokoll, im Entwicklungsmodus stand die Meldung vor der ersten
  Kopfzeile. Anwendung und Einrichtung bauen die Optionen jetzt an einer
  Stelle (`Database::tlsOptionen()`) mit den Konstanten aus `Pdo\Mysql`.
  Kann der PDO-Treiber eine verlangte Zertifikatsprüfung nicht einschalten
  (`pdo_mysql` ohne `mysqlnd`), scheitert der Verbindungsaufbau, statt die
  Einstellung still wegzulassen.

- **Ein gescheitertes Uploads-Archiv verdrängte intakte Archive aus der
  Aufbewahrung.** Nach einem Teilfehler lief die Rotation trotzdem für alle
  Arten. Bei WebDAV/FTPS kann ein abgebrochener Upload ein Fragment am Ziel
  hinterlassen – es zählte als neuestes Objekt und verdrängte das älteste
  intakte Archiv; nach wenigen solchen Läufen bestand die Aufbewahrung nur
  noch aus Fragmenten. Die gescheiterte Art rotiert jetzt in diesem Lauf
  nicht, die Dumps weiterhin. Scheitert das Aufräumen des Fragments, steht
  das im Audit-Log.

- **Anmeldung unter der kontoweiten Bremse: Fehlseite ohne neue
  Sicherheitsabfrage.** Nach gelöster Aufgabe und vertipptem Passwort fehlte
  auf der Fehlseite das Aufgabenfeld. Der nächste Versuch scheiterte dann auch
  mit richtigem Passwort an „zusätzliche Sicherheitsabfrage nötig“ und kostete
  erneut eine Buchung im IP-Zähler. Jede Fehlseite unter der Bremse bringt
  jetzt eine frische Aufgabe und die Kennung mit, auch die Meldung
  „E-Mail-Adresse nicht bestätigt“.

- **Geburtsjahr ohne Bereichsprüfung.** Ein Geburtsjahr außerhalb von 1600
  bis zum Folgejahr (etwa `66000`) lief im Pferdeformular erst nach dem
  Bild-Upload in einen Datenbankfehler (HTTP 500, verwaiste Bilddatei). Es
  wird jetzt wie Todesjahr und Stockmaß zu „leer“.

- **Gleichnamige Pferde doppelt oder gar nicht im Katalog.** Katalog, API und
  Pferdeliste der Verwaltung sortierten seitenweise nur nach dem Namen;
  gleichnamige Pferde hatten keine feste Reihenfolge, und beim Blättern oder
  Nachladen tauchte eines auf zwei Seiten auf, ein anderes auf keiner. Die
  Kennung ist jetzt zweites Sortierkriterium.

- **Nach `database/rollback-336.php` blieb der Index
  `idx_horse_persons_contact` dauerhaft einspaltig.** Der Rückweg setzte den
  Marker von Schritt #412 nicht zurück; der erneute Lauf legte den Index
  schmal an und übersprang die Verbreiterung. Der Rückweg entfernt den Marker
  jetzt mit.

- **Datenbank-Mindestversion dokumentiert.** Die Migration braucht
  MariaDB ab 10.5.2 (`RENAME INDEX`) bzw. MySQL ab 8.0 (`REGEXP_REPLACE`);
  bisher stand nur „MySQL/MariaDB“ in der Dokumentation. Auf älteren Servern
  brach das Update mitten im Lauf ab. README und `docs/README.md` nennen die
  Grenze jetzt.

- **Hauptfoto aus v0.8 ging ohne Galerie-Addon bei der nächsten
  Medienaktion verloren** (#339, Audit M40). Die Übernahme der Galerie in den
  Kern legte für ein vorhandenes Pferdefoto (`horses.image_url`) nur dann eine
  Medienzeile an, wenn das Addon `galerie` installiert war. Ohne Addon kannte
  die Medienliste das Foto nicht. Wer danach ein Video hinzufügte und wieder
  löschte, leerte das Katalogbild; ein neu hochgeladenes oder als Hauptbild
  gewähltes Foto ersetzte es ungefragt. Das Update holt die fehlenden Zeilen
  einmalig nach (Datenschritt `339b_hauptbild_backfill`, `SCHEMA_VERSION` 32),
  die Fotos stehen danach als „★ Hauptbild“ in der Medienliste. Zusätzlich
  übernimmt der Kern ein solches Foto vor jeder Medienaktion selbst. Fotos,
  die durch den Fehler bereits aus dem Katalog verschwunden sind, stellt das
  Update nicht wieder her.

- **Ein gelöschtes Hauptbild blieb als Datei liegen** (Audit N68). Beim
  Löschen des Hauptbilds blieben Original und Vorschaubilder in
  `storage/horses` und damit in jeder Sicherung, obwohl der Löschdialog das
  Entfernen zusagt. Die Datei wird jetzt entfernt, nachdem das Katalogbild auf
  das nächste Foto umgestellt ist. Das Speichern des Pferdeformulars schreibt
  das Katalogbild nicht mehr mit und kann damit nicht mehr auf ein gerade
  gelöschtes Foto zurückspringen.

- **Nach dem Löschen des Hauptbilds fehlte die Kennzeichnung des
  Nachfolgers** (Audit N69). Das nachgerückte Foto erschien auf der
  Detailseite doppelt, die Medienliste zeigte kein „★ Hauptbild“, und das
  nächste hochgeladene Foto wurde ungefragt zum Katalogbild.
  `HorseMedia::syncMainImage()` kennzeichnet jetzt genau das angezeigte Foto
  als Hauptbild, genau eines je Pferd. Bestände mit diesem Fehler korrigiert
  das Update (Schritt 339b), ohne dass sich das angezeigte Bild ändert.

- **Endgültig gelöschte Pferde hinterließen ihre Fotos** (Audit N59).
  Endgültiges Löschen und Leeren des Papierkorbs entfernten nur die
  Datenbankzeilen. Fotos und Vorschaubilder werden jetzt mit entfernt, soweit
  kein anderes Pferd (auch keines im Papierkorb) und kein anderes Medium sie
  noch nutzt; verglichen wird über den Dateinamen. Entfernt wird erst nach dem
  Commit und nach dem Hook `horse.deleted` – Plugins finden die Dateien dort
  noch vor (dokumentiert in `docs/plugin-development.md`). Die
  Bestätigungsdialoge im Papierkorb sagen das jetzt.

  **Für Betreiber:** Keine Konfigurationsänderung. Das Update führt einmalig
  den Datenschritt 339b aus; das Protokoll meldet ihn mit „Hauptbild (#339)“,
  sofern es etwas nachzutragen gab. Auf Instanzen, die aus v0.8 oder älter
  ohne Galerie-Addon aktualisiert wurden, erscheint das bisherige Katalogfoto
  danach in der Medienliste; die öffentliche Anzeige bleibt gleich. Das
  Löschen eines Hauptbilds sowie endgültiges Löschen und Leeren im Papierkorb
  entfernen Fotos jetzt unwiderruflich aus `storage/horses` und dem alten
  `public/uploads/horses` – Wiederherstellen nur noch aus einer Sicherung.
  Das Hauptbild ändert sich ausschließlich über den Medienbereich. Dateien,
  die vor diesem Update verwaist sind (gelöschte Hauptbilder, endgültig
  gelöschte Pferde, durch den M40-Fehler aus dem Katalog verschwundene Fotos,
  Fotos nach einem Werksreset), bleiben liegen; ein Werkzeug zum Aufräumen
  mit Trockenlauf folgt gesondert. Addons sind nicht betroffen.

- **Bestätigung eines veralteten Bildes mit 304** (Audit N50). Bei einer
  bedingten Anfrage genügte ein passendes `If-Modified-Since`, auch wenn das
  mitgesendete ETag nicht passte. Zeigte die Adresse wieder auf eine ältere
  Datei, behielt der Browser das falsche Bild. Jetzt entscheidet wie in
  RFC 9110 vorgesehen das ETag, wenn eines gesendet wird. ETag-Listen,
  schwache ETags (`W/`) und `*` werden erkannt.

- **Halb geschriebene Vorschaubilder** (Audit N80). Vorschaubilder entstehen
  jetzt in einer temporären Datei und werden erst vollständig an ihren Platz
  verschoben. Bereits abgeschnittene oder leere Vorschaubilder werden
  erkannt und neu erzeugt.

- **Gedrehte Vorschaubilder** (Audit N81). Hochformatfotos von Handys und
  Kameras lagen in Katalog, Detailseite, Verwaltungsliste und Galerie quer,
  sobald die Vorschaubilder eingeschaltet waren. Die Vorschau berücksichtigt
  jetzt die gespeicherte Ausrichtung des Fotos.
- **Audit-Log-Flut, solange ein Addon auf erneute Freigabe wartete**
  (Audit N63). Jede Seitenanfrage, auch von anonymen Besuchern und
  Crawlern, schrieb einen Eintrag „Plugin-Code seit Aktivierung geändert“
  bzw. „Plugin-Update ohne Release-Herkunft“. Bei geändertem Code wurde
  außerdem jedes Mal der SHA-256 über alle Addon-Dateien neu berechnet.
  Jetzt wird der beobachtete Stand in der Tabelle `plugins` vermerkt (neue
  Spalten `pending_reason`, `pending_marker`; `SCHEMA_VERSION` 30).
  Protokolliert wird nur noch der Übergang, ein weiterer Eintrag folgt erst
  bei einem anderen Stand. Der Fingerabdruck wird erst bei einer weiteren
  Änderung neu berechnet. Wie bisher wird ein solches Addon erst nach der
  Freigabe geladen, und die Freigabe selbst bleibt unangetastet.

  **Für Betreiber:** Die Migration läuft automatisch und legt zwei
  nullable Spalten an; scheitert sie, laden Addons trotzdem (dann mit dem
  alten Log-Verhalten). Direkt nach dem Update erscheint für jedes bereits
  wartende Addon genau ein Eintrag. Der Details-Text der beiden Einträge
  ist neu („Wird nicht geladen, bis ein Admin es über /admin/plugins erneut
  freigibt. Einmalig protokolliert …“) - wer im Audit-Log auf den alten
  Text „Wurde für diesen Request nicht geladen“ filtert, muss umstellen.

- **/admin/plugins lieferte HTTP 500, wenn ein Manifest-Feld kein Text war**
  (Audit N84), etwa `"description": {"de": …, "en": …}`. Dann ließ sich
  kein Addon mehr über die Oberfläche verwalten. Jetzt werden
  Anzeigefelder nur noch als Text ausgegeben. Das gilt auch für die
  Deinstallationsseite, den Store und die Update-Übersicht.

- **Nach einem Addon-Update lief die Einrichtung der alten Version** (Audit
  M35). Beim Update über `/admin/updates` und beim Mitziehen der Addons
  während eines Kern-Updates rief der Kern `install()` im selben Aufruf auf,
  in dem der alte Addon-Code schon geladen war. Neue Tabellen oder Spalten
  einer Addon-Version entstanden deshalb erst, wenn jemand das Addon von Hand
  deaktivierte und wieder aktivierte; bis dahin endeten Zugriffe mit
  SQL-Fehlern. Jetzt läuft `install()` der neuen Version beim ersten
  Seitenaufruf nach dem Update, genau einmal, auch wenn mehrere Aufrufe
  gleichzeitig eintreffen; auch der Audit-Eintrag „Plugin automatisch
  aktualisiert“ entsteht nur noch einmal. Deaktivierte Addons richten sich
  bei der nächsten Aktivierung ein.

  **Für Betreiber:** Der erste Seitenaufruf nach einem Addon-Update kann
  spürbar länger dauern. Beim Update auf dieses Release führt der alte Kern
  noch einmal das alte `install()` aus (harmlos); der neue Kern holt
  `install()` im nächsten Aufruf nach.

- **„Deinstallieren“ ließ das Addon stehen** (Audit N62). Die
  Bestätigungsseite versprach, das Addon verschwinde aus der Übersicht.
  Tatsächlich blieben Code und Verwaltungseintrag stehen, und jedes
  Kern-Update lud das Addon neu herunter und führte seine Einrichtung aus;
  gelöschte Tabellen entstanden dabei leer wieder. Deinstallieren entfernt
  jetzt in beiden Varianten, auch bei „Daten behalten“, das Verzeichnis
  `plugins/<slug>` und den Verwaltungseintrag – auch bei von Hand kopierten
  Addons. Ist das Verzeichnis eine Verknüpfung, wird nur die Verknüpfung
  entfernt; ein Mountpunkt bleibt mit Warnung stehen. Die Löschroutine
  verfolgt auch für die Verzeichnisse aus dem Datenregister keinen Symlink
  auf oberster Ebene mehr.

  **Für Betreiber:** Der Webserver-Benutzer braucht Schreibrecht auf
  `plugins/`; fehlt es, bleibt der Code liegen, und das Protokoll sagt es.
  **Addons, die vor diesem Release „deinstalliert“ wurden, liegen noch da
  und werden weiter mitaktualisiert. Bitte bei Bedarf erneut
  deinstallieren.**

- **Das Deinstallationsprotokoll wurde nie angezeigt** (Audit N51).
  Warnungen wie „Sicherung fehlgeschlagen – trotzdem gelöscht“ oder „NICHT
  gelöscht: …“ standen nur im Audit-Log. Nach der Deinstallation erscheint
  das Protokoll jetzt einmalig unter `/admin/plugins`, Warnungen sind
  hervorgehoben.
- **Anmeldecode-Einträge im Audit-Log standen unter „SYSTEM“** (Audit N64).
  Wird dem Audit-Log nur eine Benutzer-ID übergeben, lädt es den
  Benutzernamen jetzt nach (aus der Sitzung, wenn sie diesem Benutzer
  gehört, sonst aus der Datenbank; unbekannte ID: „Unbekannt“). Bisher
  erschien der Versand eines Mailcodes als Aktion des Systems und fehlte
  beim Filtern nach dem Benutzer. Ältere Einträge bleiben unverändert.

- **DSGVO-Benachrichtigung ging bei leerem Empfängerfeld verloren** (Audit
  N71). Ein geleertes Feld „Empfänger E-Mail für DSGVO-Benachrichtigungen“
  fällt jetzt wie vorgesehen auf die Absenderadresse bzw. den SMTP-Benutzer
  zurück (nur gültige Adressen). Fehlt eine gültige Adresse, steht
  „DSGVO-Benachrichtigung nicht versendet“ im Audit-Log, statt die Mail
  still an eine leere Adresse oder an `admin@example.com` zu schicken. Ein
  fehlgeschlagener Versand wird als „DSGVO-Benachrichtigung fehlgeschlagen“
  mit der Nummer der Anfrage protokolliert (ohne Name und Adresse). Der
  Antragsteller sieht weiterhin die normale Bestätigung, denn die Anfrage
  ist gespeichert. **Betreiber:** Nach dem Update im Audit-Log nach
  „DSGVO-Benachrichtigung“ suchen und ggf. unter Admin > Mail-Einstellungen
  einen Empfänger eintragen; offene Anfragen stehen unter `/admin/gdpr`.

- **SMTP-Abbrüche wurden nicht protokolliert** (Audit N71). Bricht der
  Versand vor der Übergabe der Nachricht ab (Verbindung, Begrüßung, EHLO,
  STARTTLS, TLS-Handshake, Anmeldung, Absender, Empfänger, DATA), steht
  jetzt „SMTP Fehler: Abbruch bei <Schritt>“ mit Host und Serverantwort im
  Audit-Log, ohne Empfängeradresse und ohne die gesendeten Anmeldedaten.
  `Mailer::send()` lehnt einen leeren Empfänger mit dem Eintrag „E-Mail-
  Versand abgelehnt (kein Empfänger)“ ab.

- **Speichern eines Pferds entfernte Eltern und Kontakte, die im
  Papierkorb lagen** (Audit M34). Die Auswahllisten des Formulars kannten
  nur aktive Datensätze; eine Verknüpfung auf einen Elternteil oder
  Kontakt im Papierkorb kam leer zurück und wurde beim Speichern gelöscht.
  Solche Verknüpfungen bleiben jetzt erhalten und erscheinen als „(im
  Papierkorb)“, nur in der Zeile, in der sie stehen. Neu setzen lassen sich
  Datensätze aus dem Papierkorb nicht („Nicht gespeichert: Das gewählte
  Elterntier liegt im Papierkorb.“). Eine Eltern-ID, die es nicht mehr
  gibt, führt zu einer Meldung statt zu einer Fehlerseite. Eine erhaltene
  Deckstation im Papierkorb wird nicht erneut in die Stationsangabe am
  Pferd kopiert.

  Hinweis für Betreiber: Im Bearbeitungsformular sind damit die Namen von
  Kontakten im Papierkorb sichtbar, die dem Pferd bereits zugeordnet sind.
  Per DSGVO endgültig gelöschte Kontakte betrifft das nicht.
- **Match-Werkzeug und automatische Verknüpfung umgingen die
  Abstammungsprüfungen** (Audit N47). Beide prüfen jetzt wie das Formular
  Geschlecht, Alter und Vater ≠ Mutter, dazu überall Stammbaum-Zyklen (auch
  ohne Geburtsjahre). Vorschläge mit unmöglichem Alter bleiben sichtbar,
  „Jetzt verknüpfen“ ist dort gesperrt. Ein Pferd im Papierkorb wird über
  einen veralteten Match-Tab nicht mehr verändert, und eine unvollständige
  Anfrage meldet keinen Erfolg mehr. Die automatische Verknüpfung beim
  Anlegen und Speichern lässt solche Fälle als Platzhalter im
  Match-Werkzeug stehen.
- **Fehlerseite bei doppelter UELN oder zu langen Eingaben** (Audit N48).
  Anlegen und Bearbeiten melden jetzt verständlich, wenn eine UELN schon
  vergeben ist (auch an ein Pferd im Papierkorb; Groß-/Kleinschreibung
  zählt nicht) oder ein Feld zu lang ist. Ein beim Anlegen hochgeladenes
  Foto bleibt dabei nicht mehr verwaist liegen. Das Formular nennt die
  Feldgrenzen, Eltern-UELN haben höchstens 15 Zeichen. Der CSV-Import
  erkennt doppelte UELN jetzt auch bei abweichender Schreibweise, gegen
  den Bestand genau so, wie die Datenbank vergleicht; scheitert ein Import
  dennoch an einer doppelten UELN, nennt die Meldung den Grund.
- **„Endgültig löschen“ traf auch bereits wiederhergestellte Datensätze**
  (Audit N57). Aus einem veralteten Tab ließ sich ein inzwischen
  wiederhergestelltes Pferd, ein aktiver Kontakt oder ein aktives
  Benutzerkonto endgültig löschen, auch das eigene an der Selbstlöschsperre
  vorbei. Gelöscht wird jetzt nur noch, was tatsächlich im Papierkorb liegt;
  das wird in der Lösch-Transaktion unter Zeilensperre erneut geprüft, auch
  beim Leeren des Papierkorbs. Sonst erscheint „Nicht gelöscht: Das Element
  liegt nicht (mehr) im Papierkorb“. Nicht-Admins erhalten diese Meldung
  auch für aktive Datensätze, statt des Hinweises auf die 30-Tage-Frist.
- **Endgültiges Löschen eines Elterntiers löschte die Abstammungsangabe
  aller Nachkommen** (Audit N58). Name und UELN werden jetzt als Freitext
  in die Nachkommen übernommen (auch in Nachkommen im Papierkorb), sodass
  sich die Verknüpfung über das Match-Werkzeug oder ein neu angelegtes
  Pferd mit derselben UELN wiederherstellen lässt. Vorhandener Freitext
  bleibt stehen; eine UELN über 15 Zeichen passt nicht in die
  Freitext-Spalte und entfällt. Der Papierkorb nennt die Zahl der
  Nachkommen vorher (Zeile und Bestätigungsdialog), das Audit-Log danach.

  Hinweis für Addons: `horse.before_delete` mit `$permanent = true` kann
  feuern, ohne dass gelöscht wird (inzwischen wiederhergestellt);
  `horse.deleted` feuert nur für tatsächlich gelöschte Pferde, deren
  Nachkommen dann bereits den Freitext tragen. Die Signaturen bleiben
  unverändert.
- **Farbfilter lieferte zusätzliche Farben** (Audit N70). Die Auswahl
  „Braun“ im Katalog und in der Admin-Pferdeliste zeigte auch alle Pferde mit
  „Dunkelbraun“ oder „Braunschimmel“, weil der Filter nach Teiltexten suchte;
  `%` und `_` wirkten dabei als Jokerzeichen. Er vergleicht jetzt exakt,
  Groß- und Kleinschreibung spielen weiterhin keine Rolle. Der Parameter
  `color` der API sucht bewusst unverändert nach Teiltexten.
  **Betreiber:** Handgebaute Links und bereits verteilte Einbettungs-Schnipsel
  (Addon embed-widget) mit Teilfarben wie `q_color=braun` treffen
  „Dunkelbraun“ nicht mehr, Teilwerte wie `brau` treffen gar nichts. Solche
  Schnipsel bitte auf den genauen Farbwert umstellen.
- **Stammbaum zeigte einen falschen Vorfahren** (Audit N73). War ein
  Elternteil nur per Name und UELN hinterlegt und das Pferd mit dieser UELN
  unveröffentlicht, setzte die öffentliche Seite ein gleichnamiges, aber
  anderes Pferd als Vorfahren ein, samt dessen Ahnen. Eine hinterlegte UELN
  hat jetzt Vorrang, die Suche nach dem Namen ignoriert Pferde mit
  abweichender UELN, und ein mehrdeutiger Name wird nicht mehr aufs
  Geratewohl aufgelöst. Admin- und öffentlicher Baum bestimmen dasselbe
  Pferd; bei mehreren Pferden mit derselben Nummer gilt das älteste
  (kleinste ID). In den genannten Fällen erscheint der Platzhalter mit Name
  und UELN, auch im Admin-Bereich und in den Berechnungen der Addons
  (Inzuchtkoeffizient, Pedigree-Export, Genealogie-Vergleich,
  Anpaarungs-Empfehlung).
  **Betreiber:** Inzuchtkoeffizienten in Altbeständen mit unverknüpften,
  gleichnamigen Vorfahren können sich ändern. Solche Vorfahren lassen sich
  über die Verknüpfung im Pferdeformular (Vater/Mutter bzw.
  Verknüpfungsvorschlag) eindeutig zuordnen. Bis das Addon
  anpaarungs-empfehlung nachgezogen ist, können seine Werte in diesen
  Randfällen von inzuchtkoeffizient abweichen.
- **`/katalog` mit Array-Parametern endete mit Fehler 500** (Audit N87).
  Adressen wie `/katalog?search[]=x`, wie sie Scanner und Crawler aufrufen,
  lösten einen Fehler und einen Logeintrag aus. Die Katalogseite zeigt jetzt
  nur noch geprüfte Filterwerte an; `embed`, `page` und fremde Parameter
  gelten nicht mehr als aktiver Filter.
- **Eingebetteter Katalog (`?embed=1`): Pferdeprofil ließ sich nicht
  öffnen** (Audit N88). Ein Klick auf „Profil ansehen“ lud die Pferdeseite in
  den Rahmen. Diese Seite darf aber nicht fremd eingebettet werden, der
  Browser zeigte deshalb eine Fehlermeldung. Links aus der Einbettung öffnen
  jetzt auf der obersten Ebene (`<base target="_top">`), auch solche, die
  Addons über `catalog.card_sections` beisteuern. Filter, Blättern und
  Zurücksetzen bleiben im Rahmen und behalten die Einbettungsansicht, auch
  ohne JavaScript und nach dem Neuladen. Der Knopf „Filter zurücksetzen“
  erscheint in der Einbettung nicht mehr ohne aktiven Filter.
  **Betreiber:** Auf der einbettenden Seite verlässt der Besucher mit dem
  Klick auf ein Profil diese Seite. Das gilt auch für die Admin-Vorschau des
  Addons embed-widget. Pferdeseiten bleiben bewusst nicht einbettbar.
- **Kontaktseite nannte eine zu hohe Pferdezahl** (Audit N89). Der Hinweis
  „Es werden nur die ersten … Pferde angezeigt“ zeigte bei gekürzten Listen
  das Neunfache der angezeigten Pferde (1800 statt 200).
- **Eine DSGVO-Aktion auf einen nicht mehr vorhandenen Kontakt meldete
  Erfolg** und schloss die Anfrage ab (Audit M11). Jetzt erscheint eine
  Fehlermeldung, und die Anfrage bleibt offen. Scheitert eine DSGVO-Aktion,
  wird sie vollständig zurückgenommen und als „fehlgeschlagen“ gemeldet
  (Protokoll nur mit Kennungen). Der Bearbeitungsvermerk nennt, was
  bereinigt wurde.
- Die manuelle Personensuche der DSGVO-Verwaltung nannte „ab 2 Zeichen“,
  verlangt aber seit #318 drei.
- **Docker: Ein Update konnte Pferdefotos aus dem Volume holen und beim
  nächsten Neuerstellen des Containers verlieren** (Audit M31; #366, #339).
  Zwei Migrationsschritte haben Dateien aus `public/uploads` (Volume
  `uploads_data`) nach `storage/horses` verschoben, ohne zu prüfen, ob dort
  ein Volume hängt:
  - `366_pferdefotos_aus_dem_webroot` für die Pferdefotos,
  - `339_galerie_uebernahme` für die Bilder des früheren Galerie-Addons aus
    `public/uploads/plugin_galerie`.

  Wer das Image mit einer eigenen Compose-Konfiguration ohne `horses_data`
  betreibt, typischerweise mit Watchtower, hatte die Fotos danach nur noch
  im Container-Dateisystem. Beim nächsten Neuerstellen waren sie weg.

  Im Container (neue Variable `HV_CONTAINER=1`) verschieben beide Schritte
  jetzt nur noch, wenn `storage/horses` in einem eigenen benannten Volume
  oder Bind-Mount liegt; ein anonymes Volume zählt nicht. Sonst bleiben die
  Dateien, wo sie sind, und werden weiter ausgeliefert. Der Schritt meldet
  sich als offen, das Admin-Dashboard zeigt „Datenbank-Migration
  unvollständig“ und zusätzlich einen Hinweis samt Rettungsweg. Ist das
  Volume eingebunden, holt der nächste Migrationslauf (spätestens nach 15
  Minuten, sofort per `php database/migrate.php`) die Verschiebung nach.
  Das Image legt für `storage/horses` außerdem ein Volume an, damit neue
  Fotos ohne Compose-Anpassung nicht mehr im Container-Dateisystem landen.
  Außerhalb des Images (Shared Hosting, VPS) ändert sich nichts.

  > **⚠️ Vor dem Update, wer das Image ohne `horses_data` betreibt:** Liegen
  > seit v0.8.0 Fotos im Container, gehen sie beim Wechsel auf ein neues Image
  > verloren, wenn sie nicht vorher gesichert werden. Watchtower vorher
  > anhalten, dann prüfen und sichern:
  >
  > ```bash
  > docker compose exec app sh -c 'grep -q " /var/www/html/storage/horses " /proc/self/mountinfo && echo VOLUME || echo KEIN-VOLUME'
  > docker compose cp app:/var/www/html/storage/horses ./horses-sicherung
  > ```
  >
  > Danach ergänzen:
  >
  > - `- horses_data:/var/www/html/storage/horses` unter `volumes:` des
  >   Dienstes `app`,
  > - `horses_data:` im obersten `volumes:` (siehe `docker-compose.yml` im
  >   Repository).
  >
  > Dann `docker compose pull && docker compose up -d` ausführen und die
  > Fotos zurückspielen:
  >
  > ```bash
  > docker compose cp ./horses-sicherung/. app:/var/www/html/storage/horses/
  > docker compose exec app chown -R www-data:www-data /var/www/html/storage/horses
  > ```
  >
  > Wer sie schon verloren hat: Jede Sicherung unter `/admin/backups` enthält
  > sie unter `uploads/horses/`. Achtung: `docker volume prune` löscht anonyme
  > Volumes, auch eines mit Fotos.

- **Docker: Wartungsmodus und Addon `datenmigration` funktionierten im
  Container nicht** (Audit N38). `var/` gehörte im Image `root`. Der
  Wartungsmodus (#232) konnte seinen Marker nicht schreiben, die
  Datenmigration weder Archive noch Sicherungs-Dumps ablegen.

  `var/` ist jetzt wie `storage/` für den Webserver beschreibbar. Es liegt
  bewusst in keinem Volume, damit ein hängender Wartungs-Marker ein
  Neuerstellen des Containers nicht überlebt. Einen hängenden Marker entfernt
  `docker compose exec app rm var/wartung.lock`. Den Sicherungs-Dump der
  Datenmigration nach dem Import mit
  `docker compose cp app:/var/www/html/var/datenmigration ./` herausholen;
  `docker-compose.yml` enthält dafür auch eine auskommentierte Volume-Zeile.
- **Zwei Update-Läufe gleichzeitig** (Audit M44). Der empfohlene minütliche
  Cron konnte `performUpdate()` mehrfach parallel starten, solange der erste
  Lauf noch mit Pflicht-Backup und Download beschäftigt war. Die Folgen:
  doppelte Backups, die ältere, intakte Sicherungen verdrängten, ein erneut
  eingespielter Kern, doppelte Mails und ein Wartungsmodus, den der zuerst
  fertige Lauf dem anderen mitten im Kopieren entfernte.

  Update, Reparatur aus der Integritätsprüfung und manuelles Addon-Update
  laufen jetzt unter einer exklusiven Sperre (`var/update.lock`, flock).
  Ein zweiter Lauf bricht sofort ab, noch vor dem Backup; das automatische
  Update überspringt still und schreibt einen Audit-Eintrag („Automatisches
  Update übersprungen: läuft bereits“). Ein Lauf, der noch die alte Version
  geladen hat, während auf der Platte schon die neue liegt, spielt nichts
  erneut ein. Jeder Lauf hebt nur seinen eigenen Wartungsmarker auf. Auf
  Dateisystemen ohne flock läuft das Update wie bisher weiter, mit Warnung
  im Audit-Log.

- **Ein Abbruch mitten im Einspielen hinterließ einen Mischstand** (Audit
  M45). Zeit- oder Speicherlimit, ein Kompilierfehler oder ein vom Webserver
  beendeter Prozess übersprangen den Rückweg. Weil `config/config.php` früh
  kopiert wurde, hielt sich die Installation danach für aktuell. Jetzt gilt:
  - Während Update und Reparatur gibt es kein Zeitlimit, und ein
    geschlossenes Browserfenster bricht sie nicht ab.
  - Der Rückweg wird fortlaufend in `var/update-journal/` festgehalten,
    jeweils bevor eine Datei angefasst wird. Die Sicherungskopien liegen
    dort statt im System-Temp.
  - Nach einem fatalen Fehler wird noch im selben Prozess zurückgerollt.
  - Nach einem harten Abbruch rollt der nächste Aufruf zurück, noch bevor
    die Anwendung startet (ganz oben in `public/index.php`). Das gelingt
    auch, wenn `vendor/` nur halb kopiert war. Notfalls geht es von Hand:
    `php var/update-journal/rueckweg.php`.
  - `config/config.php` und die Solliste `KERN-SHA256SUMS.txt` werden
    zuletzt kopiert.

  `/admin/updates` zeigt einen abgebrochenen Lauf an. Das automatische
  Update versucht dieselbe Version danach nicht mehr selbständig, sondern
  benachrichtigt die Admins einmalig; von Hand lässt sie sich weiter
  einspielen. Ein erfolgreiches Update entfernt den Hinweis.

- **Der Wartungsmodus blieb nach einem fatalen Fehler dauerhaft stehen**
  (Audit N72). Unter PHP-FPM, mod_php und LSAPI lebt der Worker nach einem
  Fatal Error weiter. Die Prüfung über seine Prozesskennung hielt den Marker
  deshalb für belegt, und jede Anfrage bekam 503. Der Marker wird jetzt beim
  Prozessende aufgeräumt. Ob sein Inhaber noch lebt, entscheidet eine vom
  Betriebssystem gehaltene Dateisperre (`var/wartung.inhaber`) statt der
  PID. Von Hand gesetzte Marker (`touch var/wartung.lock`), die
  Migrationssperre des Rückwegs #336 und Marker ohne Prozesskennung (etwa
  vom Addon `datenmigration`) verfallen weiterhin nie.
- **Sicherung erfasst jetzt die Ablagen der Addons** (Audit N27). „Hochgeladene
  Dateien mitsichern“ sicherte nur `public/uploads` und die Pferdefotos. Was
  Addons unter `storage/` ablegen, etwa die Gesundheitsdokumente von
  gesundheitstests unter `storage/plugin_gesundheitstests`, fehlte. Der Dump
  enthielt die Einträge, die Dateien fehlten, und das fiel erst beim
  Zurückspielen auf. Das Uploads-Archiv nimmt jetzt die Verzeichnisse auf,
  die Addons in ihrem Datenregister (`owns.directories`) deklarieren, auch
  bei deaktivierten Addons. Die Sicherung vor einer Deinstallation mit
  „Daten löschen“ enthält die zu löschenden Verzeichnisse immer: bei
  ausgeschalteter Upload-Option als eigenes Objekt
  `backups/addondaten-<Zeitstempel>.tar.gz`, das getrennt von Dumps und
  Uploads-Archiven rotiert. Das Protokoll der Deinstallation nennt die Zahl
  („inkl. 1 Addon-Verzeichnis“).

  **Für Betreiber:** Mit aktiver Upload-Option wird das Uploads-Archiv um die
  Addon-Ablagen größer. Die neuen Einträge stehen im Archiv unter `storage/…`,
  **relativ zur Installationswurzel**; wer von Hand zurückspielt, entpackt
  sie dort (die Einträge `uploads/…` wie bisher nach `public/`). Ältere
  Archive enthalten keine `storage/`-Einträge. Deinstallationen mit
  Datenlöschung laden auch bei ausgeschalteter Upload-Option ein kleines
  Zusatzobjekt `addondaten-…` hoch; die Aufbewahrungsanzahl gilt dafür
  getrennt. Wer Addon-Ablagen bisher separat gesichert hat (Hinweis im
  README von gesundheitstests), kann das mit dieser Version einstellen.

- **Die Deinstallations-Rückfrage behauptete pauschal „rückstandsfrei“**
  (Audit M30). Hatte ein Addon kein Datenregister, versprach die Seite ein
  rückstandsfreies Entfernen, und das Protokoll meldete „Daten gelöscht“ -
  die Tabellen blieben trotzdem stehen. Jetzt sagt die Seite nur, was der
  Kern weiß: dass das Addon erklärt, nichts anzulegen, oder dass es kein
  Register hat und der Kern nichts mit seinem Namen gefunden hat. Tabellen
  `plugin_<slug>*` und Verzeichnisse `storage/plugin_<slug>*`, die nicht im
  Register stehen, erscheinen als Warnung und im Protokoll als „NICHT
  gelöscht (nicht im Datenregister des Addons)“. Gelöscht wird weiterhin nur,
  was das Addon selbst deklariert.

  **Für Betreiber:** Erscheint die Warnung, bleiben die genannten Tabellen
  oder Verzeichnisse auch mit „Daten löschen“ stehen und müssen bei Bedarf
  von Hand entfernt werden. Abweichend benannte Tabellen erkennt die Prüfung
  nicht; maßgeblich bleibt das Register des Addons (für gesundheitstests,
  verkaufsboerse, zuchtschau-ergebnisse, titel-praemierungen und
  statistik-dashboard mit den aktuellen Addon-Versionen nachgetragen).

- **Sicherungen großer Bestände brachen nach 30 Sekunden ab** (Audit M37).
  Unter Apache ohne eigene php.ini (etwa im mitgelieferten Docker-Image)
  gilt ein Zeitlimit von 30 Sekunden Rechenzeit, und das Komprimieren eines
  gewachsenen Bildbestands dauerte länger. Der Lauf endete mit einem Fatal
  Error, halbfertige Zwischendateien blieben in /tmp liegen, und „Jetzt
  sichern“ endete auf einer Fehlerseite. Die Sicherung hebt das Zeitlimit
  jetzt für ihren Request selbst auf und läuft weiter, wenn der Browser die
  Verbindung schließt – bei jedem Aufruf, also auch beim Pflicht-Backup vor
  einem Update und vor dem Löschen der Daten eines Addons. Zwischendateien
  werden auch nach einem Abbruch entfernt; verwaiste `hv-backup-sql-*`- und
  `hv-backup-uploads-*`-Dateien im System-Temp-Verzeichnis, die älter als
  ein Tag sind, räumt der nächste Lauf weg. Unter PHP-FPM begrenzt
  `request_terminate_timeout` weiterhin.

- **Abgeschnittene Sicherungen galten als erfolgreich** (Audit M43). Lief
  das Temp-Verzeichnis oder das Kontingent während des Schreibens voll,
  meldete PHP den Fehler im gzip-Modus nicht. Das unvollständige Archiv wurde
  hochgeladen und als „Erfolgreich“ angezeigt, und die Rotation löschte
  dafür eine intakte ältere Sicherung. Jede Zwischendatei wird jetzt vor dem
  Hochladen geprüft: die geschriebenen Bytes sowie der gzip-Abschluss mit
  Prüfsumme (neue Klasse `App\Service\CheckedFileWriter`, genutzt vom
  SQL-Dump und von `TarArchive`). Eine defekte Datei gilt als Fehlschlag,
  sie wird nicht hochgeladen, und es wird nichts rotiert.

- **Fehler beim Erstellen einer Sicherung blieben unsichtbar, und ein Problem
  mit dem Uploads-Archiv verhinderte auch die Datenbanksicherung** (Audit
  N65). Scheiterte der Dump oder das Uploads-Archiv, zeigte /admin/backups
  weiter den letzten erfolgreichen Lauf an. Außerdem wurde der fertige
  Datenbank-Dump verworfen, sobald das Archiv scheiterte. Die Datenbank wird
  jetzt zuerst gesichert und hochgeladen, erst danach das Uploads-Archiv.
  Scheitert nur das Archiv, zeigt /admin/backups „⚠ Nur Datenbank gesichert“
  mit dem Grund. Jeder andere Fehler erscheint als „✗ Fehlgeschlagen“. Ein
  abgebrochener Upload zu WebDAV oder FTPS wird am Ziel wieder entfernt,
  damit er in der Rotation keine intakte Sicherung verdrängt. Es läuft
  jetzt höchstens eine Sicherung zur Zeit: Ein zweiter Lauf („Jetzt
  sichern“, Pflicht-Backup vor einem Update) wartet bis zu 30 Sekunden und
  bricht dann mit „Es läuft bereits eine Sicherung“ ab. Auf Datenbanken
  ohne `GET_LOCK` (etwa Percona XtraDB Cluster im Modus ENFORCING) läuft die
  Sicherung ohne diese Sperre und lässt ein halb hochgeladenes Objekt am
  Ziel stehen.

- **Zeitstempel verschoben sich beim Zurückspielen einer Sicherung um ein bis
  zwei Stunden** (Audit N66). Der Dump schrieb Zeitstempel in der Zeitzone
  des Webservers, etwa +02:00 im Sommer, ohne sie anzugeben. Beim Einspielen
  auf einem anderen Server oder zu einer anderen Jahreszeit lagen
  `created_at`, `updated_at` und die Zeiten im Audit-Log daneben. Der Dump
  schreibt Zeitstempel jetzt in UTC und setzt die Zeitzone beim Einspielen
  selbst. Außerdem liest er alle Tabellen aus einem gemeinsamen
  Datenbankstand, deshalb verweist eine Sicherung nicht mehr auf Datensätze,
  die erst während des Laufs angelegt wurden.

- **WebDAV: Alte Sicherungen wurden bei prozentkodierter Adresse nie
  gelöscht** (Audit N82). Enthielt die WebDAV-Adresse kodierte Zeichen, etwa
  `max%40verein.de` bei Nextcloud oder `%20` bei Ordnern mit Leerzeichen,
  fand die Aufbewahrungsrotation keine Sicherungen und löschte nichts, bis
  das Kontingent voll war. **Hinweis für Betreiber:** Beim ersten Lauf nach
  dem Update löscht die Rotation einmalig alle aufgelaufenen Sicherungen über
  der eingestellten Anzahl. Wer sie behalten will, sichert sie vorher weg.
  Passt die Antwort des Servers gar nicht zur eingetragenen Adresse (etwa
  hinter einem Reverse-Proxy mit Pfadumschreibung), steht das jetzt bei
  jedem Lauf im Audit-Log („Backup-Aufbewahrungsrotation fehlgeschlagen“),
  statt dass still nichts gelöscht wird.

- **Lang laufende Cron-Aufgaben starteten jede Minute parallel neu** (Audit
  M38). Ein externes Backup, das länger als eine Minute dauerte, wurde bei
  jedem weiteren Aufruf von `/cron/run` erneut gestartet. Die Folgen waren
  volle Temp-Verzeichnisse, belegte Worker und doppelte Digest- und
  Update-Mails. Jede Aufgabe läuft jetzt unter einer Datenbanksperre
  (`GET_LOCK`, neuer Dienst `App\Service\DbLock`), und ihr Zeitstempel wird
  vor dem Lauf gesetzt. Fällige Aufgaben, die gerade ein anderer Aufruf
  ausführt, werden übersprungen und erscheinen in der Antwort von
  `/cron/run` unter `skipped`. Wo `GET_LOCK` nicht nutzbar ist (etwa Percona
  XtraDB Cluster mit `pxc_strict_mode=ENFORCING`), laufen die Aufgaben nur
  mit dem vorgezogenen Zeitstempel; in einem Galera-Cluster wirkt die Sperre
  je Knoten.

- **Eine abstürzende Cron-Aufgabe legte alle folgenden still** (Audit M39).
  Nach einem Fatal Error (etwa Speicher erschöpft) begann bisher jeder
  Cron-Aufruf wieder mit derselben Aufgabe. Update-Prüfung, automatische
  Sicherheitsupdates, Digest und die Deaktivierung ungeschützter Konten
  liefen dann nie mehr. Jetzt gilt eine Aufgabe schon beim Start als
  gelaufen. Abbrüche werden im Audit-Log („Cron-Aufgabe abgebrochen: …“)
  und unter `/admin/cron` festgehalten, und die übrigen Aufgaben laufen beim
  nächsten Aufruf. Nach einem Absturz läuft die Aufgabe erst nach ihrem
  Intervall wieder, nicht mehr minütlich; in Produktion antwortet
  `/cron/run` dann weiter mit HTTP 500. Cron-Aufrufe laufen ohne
  PHP-Zeitlimit und brechen nicht mehr ab, wenn der aufrufende Client
  auflegt (`App\Helper\LongRunning`). Ein manueller Lauf unter `/admin/cron`
  gibt vorher die Session frei und blockiert die übrigen Admin-Tabs nicht
  mehr.

- **Lange Aufgaben- und Funktionsnamen aus Addons** (Audit N74). Namen über
  35 Zeichen (Cron) bzw. 30 Zeichen (Zusatzfunktionen) sprengten die Spalte
  `settings.setting_key`, Funktionsnamen über 42 Zeichen die Spalte
  `group_permissions.module`. Im Strict-Mode scheiterten dann der Cron-Lauf,
  das Speichern der Systemeinstellungen oder der Gruppenrechte. Überlange
  Schlüssel werden jetzt intern auf einen Hash gekürzt (neuer Helfer
  `App\Helper\BoundedKey`), alle bestehenden Schlüssel bleiben unverändert.
  Dasselbe gilt für Captcha-Kontexte über 33 Zeichen.

- **Ein sehr großes Digest- oder Backup-Intervall legte die ganze
  Installation lahm** (Audit N67). Ein Wert wie `9999999999999999` Stunden
  ließ die Umrechnung in Sekunden überlaufen, und jeder Request endete mit
  einem Fehler – auch die Admin-Seite, auf der sich der Wert hätte
  korrigieren lassen. Intervalle sind jetzt auf 1 bis 8760 Stunden (ein
  Jahr) begrenzt, beim Speichern und beim Lesen; bereits gespeicherte
  Riesenwerte heilen damit ohne Eingriff. Ein Fehler beim Anmelden einer
  Kern-Cron-Aufgabe landet im PHP-Fehlerprotokoll und blockiert die
  Anwendung nicht mehr.

- **Zusammenführen ließ alte Adressen und Addon-Daten zurück** (Audit M33).
  Die Zuordnung alter Personen- und Stationskennungen (`contact_id_map`)
  blieb am aufgegebenen Kontakt hängen. `/person?id=` und `/station?id=`
  lieferten deshalb sofort „nicht gefunden“, und beim Leeren des Papierkorbs
  verschwand die Zuordnung ganz. Sie zieht jetzt in derselben Transaktion
  auf den behaltenen Kontakt um; die Vorschau kündigt das an, und das
  Audit-Log nennt die Zahl. Wird der aufgegebene Datensatz aus dem
  Papierkorb geholt, bleiben die Kennungen beim behaltenen. Außerdem werden
  Quelle und Ziel während des Zusammenführens gesperrt: Zwei gleichzeitige
  Vorgänge in Gegenrichtung können nicht mehr beide Datensätze in den
  Papierkorb legen, der zweite endet mit „ungültige Auswahl“.

  **Hinweis für Betreiber:** Vor diesem Update zusammengeführte Kontakte
  werden nicht nachträglich repariert. Liegt der aufgegebene Datensatz noch
  im Papierkorb, lassen sich seine alten Kennungen vor dem Leeren von Hand
  umhängen:
  `UPDATE contact_id_map SET contact_id = <Ziel> WHERE contact_id = <Quelle>`.
  Die beiden Kennungen stehen im Audit-Log unter „Kontakte
  zusammengeführt“.

- **Speichern oder Kopieren der Rechtematrix löschte still die Rechte nicht
  geladener Addons** (Audit N46). Betroffen waren deaktivierte, inkompatible
  und auf Freigabe wartende Addons, auch deren Aktionen an Kernmodulen. Die
  Matrix ersetzt jetzt nur Rechte, die sie kennt; die übrigen bleiben
  erhalten und stehen als „Nicht registrierte Rechte“ bei der Gruppe. Beim
  Kopieren werden ruhende Rechte der Quelle nicht übertragen (die Seite nennt
  ihre Zahl) und lösen auch keine Adresspflicht aus. Nicht-Lese-Rechte an der
  Gast-Gruppe entfernt das Speichern weiterhin. Das Audit-Log nennt die
  hinzugefügten und entfernten Rechte („+horses.publish, −contacts.edit“).
  Ein doppelt gesendetes Recht führt nicht mehr zu „Speichern
  fehlgeschlagen“.
- **Angemeldete Konten ohne eigenes „Lesen“ sahen einen leeren Katalog** und
  bekamen auf Pferde-, Kontakt- und Bildseiten den Fehler 404, obwohl Gäste
  dieselben Seiten sahen (Audit N61).
- **Zwei geschützte Formulare auf einer Seite stören sich nicht mehr**
  (Audit N3). Die eingebaute Rechenaufgabe lag in einem einzigen Platz der
  Sitzung. Standen zwei Formulare mit Spam-Schutz auf einer Seite, etwa
  Deckanfrage und Verkaufsbörse auf einer Hengstseite, überschrieb das zweite
  beim Rendern die Aufgabe des ersten. Das erste scheiterte beim Absenden
  dann immer mit „Rechenaufgabe nicht richtig gelöst“. Jetzt hat jeder
  Formular-Kontext seinen eigenen Platz (`captcha_challenges`).
  - Keine Schemaänderung.
  - Je Sitzung bleiben höchstens zehn Kontext-Aufgaben offen
    (`Captcha::MAX_CONTEXTS`), abgelaufene fallen beim nächsten Rendern weg.
  - Das Eingabefeld heißt weiter `captcha`, seine ID ist jetzt
    `captcha-<kontext>` (z. B. `captcha-dsgvo`, `captcha-login`). Ohne
    Kontext bleibt die ID `captcha`.
  - Laufende Sitzungen brechen beim Update nicht ab: Fehlt die Aufgabe im
    Kontext-Platz, gilt die im bisherigen gemeinsamen Platz.
- **Ersteinrichtung mit Unix-Socket als Datenbank-Host schlug fehl** (Audit
  N55). Ein Socketpfad wie `/var/run/mysqld/mysqld.sock` in `DB_HOST` oder
  im Formular wurde als TCP-Host behandelt. Einrichtung, laufender Betrieb
  und die Skripte `database/migrate.php` und `database/rollback-336.php`
  bauen die Verbindung jetzt über denselben Helfer `Database::buildDsn()`.
- **`config/db_config.php` konnte beim Speichern der Systemeinstellungen
  verloren gehen** (Audit N56). Die Datei wurde erst gekürzt und dann
  beschrieben; bei voller Platte blieben eine leere Datei und ein verlorener
  `APP_KEY` zurück. Jetzt wird zuerst eine temporäre Datei mit den Rechten
  0600 im selben Verzeichnis geschrieben und diese dann atomar umbenannt.
  Schlägt das fehl, bleibt die alte Datei unverändert. Gleichzeitige
  Speichervorgänge überschreiben sich nicht mehr gegenseitig, und
  unveränderte Werte werden nicht neu geschrieben.
- **Tote Links im Hinweis „Sprache fehlt“** (Audit N83). Dashboard und
  Systemeinstellungen verwiesen auf `/admin/system` und `/admin/addon-store`.
  Die Links führen jetzt zu den Systemeinstellungen und zum Addon-Store; ein
  Test prüft alle `/admin/…`-Links der Views gegen die registrierten Routen.
- **Logo-Upload meldete Erfolg, obwohl die Datei verworfen wurde** (Audit
  N85). Das Formular bot SVG an, der Server lehnt SVG aus Sicherheitsgründen
  aber ab. SVG wird nicht mehr angeboten. Abgelehnte, zu große oder
  gescheiterte Uploads führen zu einer Fehlermeldung
  (`?error=logo_type|logo_size|logo_upload`), die übrigen
  Branding-Einstellungen werden trotzdem gespeichert.

- **Mitgliedsstatus beim Sprung von v0.7 nicht übernehmbar** (Audit N78).
  Eine v0.7-Instanz konnte das Addon `mitgliedsstatus` nicht vor dem Update
  installieren. Danach fand das Addon die Spalte nicht mehr und schloss die
  Übernahme ohne Ergebnis ab. Das Dashboard weist Admins jetzt auf nicht
  übernommene Werte im Altbestand hin (mit Link in den Addon-Store), die
  Migration meldet sie. `persons_pre_contacts` bleibt bis auf Weiteres
  erhalten, eine künftige Bereinigung berücksichtigt solche Werte.
  - Keine Schemaänderung, `SCHEMA_VERSION` bleibt unverändert.
  - Maßgeblich ist das Fehlen des Markers
    `migration_395_membership_status_faellt`: Den setzt das Update nur, wenn
    es die Spalte in `contacts` tatsächlich gelöscht hat. Instanzen, die über
    0.8/0.9 kamen, sehen den Hinweis deshalb nicht - ihr Altbestand ist der
    womöglich überholte Stand der #336-Umstellung.
  - **Für Addon-Autoren:** Der Kern liest die Addon-Einstellung
    `plugin_mitgliedsstatus_uebernahme` (Felder `grund`, `quelle`); die Regel
    steht in `App\Service\MitgliedsstatusAltbestand`.

- **Nach einem Werksreset erbten neue Konten Rechte alter Konten** (#451).
  Der CLI-Reset `php database/reset.php` leerte `user_groups` nicht. Weil
  `TRUNCATE users` die Benutzer-IDs wieder bei 1 beginnen lässt, bekam ein
  neu angelegtes Konto die Gruppen des alten Kontos mit derselben ID, bis hin
  zu Administratorrechten. Beim Nachprüfen fiel auf, dass auch der Reset über
  die Oberfläche `api_keys`, `user_passkeys`, `email_2fa_codes`,
  `horse_media` und `match_labels` stehen ließ: Ein alter API-Schlüssel oder
  Passkey hätte danach zum neuen Konto gehört.

  Beide Reset-Wege nutzen jetzt dieselbe Tabellenliste
  (`App\Service\SystemReset`). Ein Test leitet aus `database/schema.sql` ab,
  dass jede Tabelle mit einem Fremdschlüssel auf eine geleerte Tabelle
  mitgeleert wird.

- **Mails ohne Verbandsnamen** (#452). War das Feld „Verbandsname" leer
  gespeichert, standen Betreffzeilen wie „Passwort zurücksetzen - " im
  Postfach. Der Rückfall auf „Hengstverzeichnis" greift jetzt auch beim
  Leerstring.

- **Statusänderungen an DSGVO-Anfragen fehlten im Audit-Log** (#453). Wer
  eine Anfrage erledigt oder abgelehnt hat und wann, ist jetzt nachvollziehbar.
  Der Notiztext selbst wird nicht protokolliert, nur dass es einen gibt.

- **Der nächtliche Testlauf meldete einen Fehler, wo keiner war** (#424). Die
  Functional-Suite hat die 300-Sekunden-Grenze erreicht, die Composer für
  Kindprozesse setzt: 383 Tests über HTTP, gemessene 4:58. Auf den
  CI-Runnern bleibt sie knapp darunter, auf einem gewöhnlichen Host nicht
  mehr. Gemeldet wurde „Functional gescheitert" — dabei war kein einziger
  Test fehlgeschlagen, der Lauf wurde mitten drin abgeschnitten.

  `config.process-timeout` steht jetzt im Repo auf 1800. Bewusst nicht auf 0:
  Ein hängender Test soll weiterhin abbrechen, nur nicht ein Lauf, der
  ordentlich durchläuft.

- **Eine falsche Versionsangabe in einer Fehlermeldung**, die Betreiber zu
  sehen bekommen: Fehlt `vendor/autoload.php`, sagte die Meldung „Seit v0.10
  braucht die Anwendung die mitgelieferten Abhängigkeiten". Es ist seit
  v0.9.0.

- **`:latest` zeigt nur noch auf die höchste stabile Version** (Audit N37).
  Bisher setzte der Release-Lauf das Docker-Tag für jede Version ohne
  Vorabsuffix, auch für ein Patch-Release einer älteren Linie und für einen
  erneuten Lauf eines alten Tags. Installationen mit `:latest` und Watchtower
  wären dadurch unbemerkt auf älteren Code zurückgefallen, gegen ein bereits
  migriertes Schema, das sich nicht zurückrollen lässt. Der Release-Lauf
  vergleicht das Tag jetzt mit der höchsten Version der Form `vX.Y.Z`. Nur
  wenn es diese ist, wandern `:latest` und die GitHub-Kennzeichnung „Latest
  release“. Tags aus der Zeit vor dieser Änderung bringen ihre alte
  Workflow-Fassung mit und sollten nicht erneut laufen; wie man `latest`
  notfalls zurücksetzt, steht in `docs/releasing.md`.

- **Update aus v0.7 blieb unter MySQL 8 dauerhaft hängen** (Audit M41). Die
  Kontaktlisten-Übernahme (#336) meldete nach dem Kopieren namensgleiche
  Kontakte mit einer Abfrage, die unter `ONLY_FULL_GROUP_BY` scheitert. Die
  Kontakte waren da schon festgeschrieben, der Merker aber nicht. Jeder
  weitere Lauf brach deshalb ab, Katalog und Pferdeseiten lieferten Fehler.
  - Die Abfrage ist jetzt standardkonform.
  - Der Merker wird zusammen mit den Daten geschrieben.
  - Bereits hängende Installationen erkennen die abgeschlossene Übernahme
    und laufen weiter.

- **Verwaiste Deckstationsverweise blockierten die Kontaktlisten-Migration**
  (Audit M42).
  - Verweise auf endgültig gelöschte Deckstationen, und auf Kontakte, die in
    der Zwischenzeit gelöscht wurden, werden jetzt geleert.
  - Sie stehen mit Pferd und alter ID im Update-Protokoll und im Audit-Log.
  - Wer schon festhing: Deckstationen, die in dieser Zeit gespeichert wurden,
    werden nicht mehr falsch umgeschlüsselt; zweifelhafte Pferde werden zur
    Prüfung genannt.
  - In dieser Zeit ausgestellte API-Schlüssel laufen beim Nachholen nicht
    mehr ab.

- **„Wird erneut versucht“ stimmte nicht** (Audit N76). Konnte ein
  Datenschritt nicht abschließen, etwa das Verschieben der Pferdefotos
  (#366), galt die Migration trotzdem als erledigt.
  - Jetzt bleibt der Schema-Stand stehen, und der Kern versucht es alle 15
    Minuten erneut, nach einem Fehler jede Minute.
  - Das Admin-Dashboard zeigt offene und gescheiterte Migrationen an.
  - Gescheiterte Tabellenanlagen und nicht entfernbare Altspalten werden
    nicht mehr still übergangen.
  - `SCHEMA_VERSION` 23 holt liegen gebliebene Schritte nach.

- **Parallele Migrationsläufe** (Audit N75). Mehrere gleichzeitige Requests
  konnten die Migration parallel ausführen und Deckstationen doppelt
  umschlüsseln. Die Migration ist jetzt über eine Datenbanksperre
  serialisiert.

- **Indexumbau #412 nach einem Abbruch nicht fortsetzbar** (Audit N77). Der
  Schritt setzt jetzt aus jedem Zwischenzustand fort.

- **Rückweg #336 wurde sofort wieder rückgängig gemacht** (Audit N39).
  `database/rollback-336.php` setzt jetzt einen Wartungsmodus, der nicht von
  selbst verfällt und die Migration sperrt.

- **Rückweg #336 verlor Zuordnungen still** (Audit N40).
  - Zuordnungen „über Kreuz“ werden vorab gezählt; ohne
    `--zuordnungen-verwerfen` bricht das Skript ab.
  - Vor dem Löschen wird jede Zuordnung geprüft.
  - Ein erneuter Aufruf rechnet Deckstationen nicht doppelt um.
  - Fremdschlüssel anderer Tabellen auf `contacts` (etwa vom Addon
    mitgliedsstatus) werden vorab erkannt, statt die Datenbank in einem nicht
    fortsetzbaren Zwischenzustand zu hinterlassen.

- **Passkey als einziger zweiter Faktor führte in eine Sackgasse** (Audit
  N42). Nach dem Passwort landeten solche Konten auf der Mailcode-Seite und
  bekamen einen Code für einen gar nicht aktivierten Faktor, der dann
  abgelehnt wurde. Die Anmeldung nutzt jetzt die zentrale Faktorweiche:
  Passkey vor Authentikator-App vor Mailcode. Einen Mailcode gibt es nur noch,
  wenn er der gewählte Faktor des Kontos ist.
- **Passkeys stürzten ohne gesetzte Basis-URL ab (HTTP 500)** (Audit M36).
  Registrierung und Anmeldung riefen eine nicht vorhandene Methode auf, und
  dahinter bekam der WebAuthn-Serializer die Signaturalgorithmen statt der
  Attestation-Formate – keine Zeremonie ließ sich überhaupt starten. Ohne
  `base_url`/`APP_URL` gilt jetzt der geprüfte Host der Anfrage. Ist keiner
  bestimmbar, kommt eine verständliche Meldung (HTTP 503), und das Audit-Log
  nennt den Grund. **Hinweis:** Wird `base_url` später auf einen anderen
  Hostnamen gesetzt, sind so registrierte Passkeys nicht mehr nutzbar.
- **Endlosschleife beim Login von Administratoren ohne Authentikator-App**
  (Audit M32). Betroffen waren Konten mit Mailcode oder Passkey, die
  Administrator wurden, und Admins, die ihre eigene 2FA zurücksetzten und
  einen Passkey behielten. Die Anmeldung sprang dauerhaft zwischen Faktorseite
  und `/2fa/setup` hin und her. Nach bestandenem zweitem Faktor führt sie
  jetzt wie vorgesehen durch die Einrichtung der App; der Hinweis auf der
  Seite bleibt auch nach einem falschen Code stehen.
- **„Abbrechen“ auf der Passkey-Seite zeigte „Seite nicht gefunden“** (Audit
  N86). Der Knopf meldet jetzt per POST mit CSRF-Token ab und führt zurück zur
  Anmeldung.
- **Abgelaufener Bestätigungslink der Selbstregistrierung war eine
  Sackgasse** (Audit N54). Wer sich mit korrektem Passwort anmeldet, bekommt
  automatisch einen aktuellen Link, höchstens dreimal am Tag. Ein
  Passwort-Reset per Mail-Link bestätigt die Adresse ebenfalls. Der Rat
  „registrieren Sie sich erneut“ entfällt aus den Meldungen – er scheiterte
  an der belegten Adresse.

- **Ein doppelt aufgerufener Bestätigungslink konnte die E-Mail-Adresse
  löschen** (Audit N53). Das Token wird jetzt atomar verbraucht.
- **Fehlerseite statt Meldung bei bereits vergebener Adresse oder vergebenem
  Benutzernamen** (Audit N52), bei der Bestätigung einer neuen Adresse im
  Profil und beim Bearbeiten in der Benutzerverwaltung. Konten im Papierkorb
  zählen bei der Prüfung mit – ihre Adresse ist erst nach dem endgültigen
  Löschen wieder frei.
- **Die Sperre beim erzwungenen Passwortwechsel griff nie** (Audit M8). Der
  Zählertyp `force_password_change` war mit 21 Zeichen länger als die Spalte
  `login_attempts.type` (20 Zeichen). Das Buchen scheiterte still, und das
  bisherige Passwort ließ sich unbegrenzt raten. Nach fünf Fehlversuchen ist
  das Formular jetzt für 15 Minuten gesperrt.

- **Der Werksreset ließ Addon-Daten stehen** (Audit N79).
  - Verkaufsanzeigen, Deckanfragen mit Namen und E-Mail-Adressen Dritter und
    weitere Addon-Daten überlebten den Reset und hingen sich an neue Pferde
    und Konten. Kaufanfragen zu einem neuen Pferd gingen so an den früheren
    Verkäufer.
  - Der Reset leert jetzt alle Addon-Tabellen (`plugin_*`, auch die
    deinstallierter Addons mit behaltenen Daten), den Altbestand
    `persons_pre_contacts`/`breeding_stations_pre_contacts` aus #336 und die
    Anmeldeversuche (`login_attempts`). Der Audit-Eintrag des Resets nennt die
    geleerten Tabellen, `php database/reset.php` ihre Anzahl.
  - Der Hinweistext nennt, was erhalten bleibt: Audit-Log, Benutzergruppen
    samt Berechtigungen, installierte Addons, Addon-Quellen und hochgeladene
    Dateien.

- **Sporadische Abmeldung beim Laden vieler Bilder** (Audit N44).
  Bildanfragen durchliefen die volle Anmeldeschranke samt
  Sitzungs-ID-Rotation, parallel laufende Anfragen konnten die Sitzung durch
  eine leere ersetzen. Bildanfragen (`/media/horse-image`,
  `/media/horse-media`) prüfen die Sitzung jetzt nach derselben Regel, aber
  ohne Rotation und Weiterleitung. Eine ungültige Sitzung wird dort wie ein
  Gast behandelt.

### Geändert

- **Eigene Datenbankverbindung für Addons: `Database::neueVerbindung()`**
  (#519). Ein Import oder Rückweg braucht eine Verbindung neben der
  geteilten: Er verstellt Sitzungsvariablen, und eine abgebrochene Anweisung
  nähme die geteilte Verbindung für den Rest der Anfrage mit. Der Kern bot
  dafür nichts an; das Addon `datenmigration` baute DSN, TLS-Optionen und
  Zeitzone nach. `neueVerbindung(array $zusatzOptionen = [])` liefert jetzt
  eine weitere Verbindung mit den Einstellungen der Instanz – ohne
  Schema-Migration und mit einer `PDOException` als Fehlerfall in jeder
  Umgebung. `getInstance()` baut seine Verbindung über denselben Weg.
  `PDO::ATTR_PERSISTENT` lehnt die Methode ab. Beschrieben in
  `docs/plugin-development.md`, Abschnitt „Eigene Datenbankverbindung“.

- **Mehrere Mails über eine SMTP-Verbindung: `Mailer::inEinerSitzung()`**
  ([Addons #223](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/223)).
  Jede Mail baute ihre eigene Verbindung auf – TCP, STARTTLS, Anmeldung,
  Abbau. Wer viele Mails in einem Vorgang verschickt, klammert sie jetzt:
  Die Verbindung bleibt offen, jede weitere Mail kostet nur noch die
  Übergabe. Lehnt der Server eine einzelne Mail ab, bleibt die Verbindung
  bestehen; scheitert der Aufbau zweimal in Folge, schlagen die übrigen
  Mails sofort fehl, statt je 15 Sekunden abzuwarten. Der Digest nutzt die
  Klammer bereits. An einzelnen Mails ändert sich nichts.

  **Für Addons:** `inEinerSitzung(callable $versand)` reicht den Mailer
  hinein und den Rückgabewert heraus; alle `send…()`-Methoden arbeiten darin
  wie sonst. Beispiel in `docs/plugin-development.md`, Abschnitt „E-Mails
  versenden".

- **Papierkorb leeren: ein Protokoll-Durchgang je Charge.** Für jeden
  gelöschten Kontakt suchte die Bereinigung die Namen im Audit-Log einzeln
  (ein Scan über die Kontakt-Kategorien je Kontakt, `details` ist nicht
  indizierbar) und fragte `information_schema` nach den Alttabellen. Bei 500
  Kontakten je Charge lief das in die Zeitgrenze – mit Zeilensperren auf
  `contacts`. Jetzt liest eine Charge das Protokoll einmal in Abschnitten,
  die Alttabellen einmal; das Leeren hebt zudem das Zeitlimit auf.

- **Katalog: Vorschlagslisten begrenzt, Personenliste nur einmal.** Die
  Listen für Züchter/Besitzer und Deckstationen hatten kein `LIMIT`, und die
  Personenliste stand zweimal im Markup (bei 10.000 Kontakten rund 1,8 MB je
  Seitenaufruf). Beide Felder teilen sich jetzt eine Liste (`person_list`),
  jede Liste hat höchstens 1.000 Einträge. Die Felder bleiben Freitext.

- **Dubletten-Assistent (`/admin/matches`): Suchfeld statt Komplettliste.**
  Die manuelle Auswahl gab je Platzhalter den gesamten Pferdebestand als
  Auswahlliste aus – bis zu 50-mal pro Seite. Sie nutzt jetzt die
  Pferdesuche (`/admin/horses/search`). Der Endpunkt kennt dafür den Filter
  `elternteil=sire|dam`: geschlechtsfremde Pferde fallen heraus, Pferde ohne
  Geschlechtsangabe bleiben wählbar.

- **Index für die `/api/stats`-Zeitreihen** (`idx_horses_created`,
  `SCHEMA_VERSION` 33). `horses.created` und `horses.published` liefen als
  Full Scan über `horses`.

- **Bilder löschen: Referenzprüfung über einen Index** (#507,
  `SCHEMA_VERSION` 34). Bevor der Kern eine Bilddatei entfernt, prüft er, ob
  ein Medium oder ein Pferd sie noch führt. Der Dateiname stand dafür als
  SQL-Ausdruck in der `WHERE`-Klausel: Jede einzelne Medien-Löschung las
  `horse_media` und `horses` vollständig, das Leeren des Papierkorbs je
  Charge mehrfach. `horse_media.file_basename` und `horses.image_basename`
  tragen den Dateinamen jetzt als generierte, indizierte Spalte. Verglichen
  wird weiterhin der Dateiname, nicht der Spaltenwert –
  `uploads/horses/x.jpg` zählt neben `/uploads/horses/x.jpg` als dieselbe
  Referenz.

- **Dubletten-Assistent: Vorauswahl über Indizes** (#509, `SCHEMA_VERSION`
  34). Die Vorauswahl der Kandidaten verglich `SOUNDEX(name)` und
  `LEFT(name, 3)` in einem ODER – je Platzhalter las die Datenbank alle
  Pferde, dreimal je Aufruf von `/admin/matches` und bei jedem Digest-Lauf.
  Bei 10.000 Pferden mit vielen offenen Elternangaben waren das zweistellige
  Sekunden. Sie läuft jetzt über `ueln`, `foreign_ueln`, `name` und die neuen
  generierten Spalten `horses.name_soundex` und `horses.name_prefix3`: ein
  paar Indexzugriffe je Platzhalter. Gefunden werden dieselben Paare, mit
  einer Ausnahme: `%` und `_` in einem Namen wirkten bisher als Jokerzeichen
  (ein Pferd namens „A_" passte auf jeden Platzhalter mit A) und zählen jetzt
  als das, was dasteht.

- **Metadaten der Bestandsfotos: Durchlauf über die Primärschlüssel** (#508).
  Der Bestandsschritt aus `SCHEMA_VERSION` 29 suchte die nächsten 200 Dateien
  über den sortierten Dateinamen einer `UNION` beider Tabellen – je Charge
  las und sortierte die Datenbank den ganzen Bestand, nach jeder
  Unterbrechung durch das Zeitlimit erneut. Er läuft jetzt erst über
  `horse_media`, dann über `horses`, je über den Primärschlüssel. Der Cursor
  `bildmetadaten_cursor` nennt Tabelle und ID (`m:1234`); steht nach dem
  Update noch ein Cursor im alten Format da, beginnt der Schritt von vorn –
  bereinigte Dateien bleiben dabei unverändert.

  **Für Betreiber und Addons:** Die vier neuen Spalten sind unsichtbar
  (`INVISIBLE`). `SELECT *` liefert sie nicht, Sicherung und Datenexport
  bleiben, wie sie waren; geschrieben wird in sie nie. Es gibt sie nur auf
  MariaDB. Auf MySQL legt weder die Neuinstallation noch das Update sie an –
  dort schriebe der Server sie in einer Form in den Export, die das Addon
  `datenmigration` beim Einspielen abweist –, und die drei Abfragen laufen
  wie bisher. An den Mindestfassungen ändert sich nichts.


- **Bildadressen tragen eine Version** (Audit M14). `image_url` in
  `/api/horses` und die Adressen aus `App\Helper\MediaUrl` enden jetzt auf
  `&v=<12 hex>`. Behandeln Sie die Adresse als undurchsichtig.
  `MediaUrl::horseMediaImage()` nimmt optional den Dateinamen als dritten
  Parameter und liefert dann ebenfalls eine versionierte Adresse; neu sind
  `MediaUrl::version()` und `MediaUrl::versionPasst()`. Für Addons, die Fotos
  am Upload vorbei ablegen (Importe), gibt es
  `App\Service\BildMetadaten::bestandBereinigen($pdo)`, und
  `App\Helper\AtomicFile` hat `ersetzen()` (Inhalt von einem Schreiber, mit
  optionalem Prüfer) und `resteEntfernen()` dazubekommen.
- **`description` und `author` in `plugin.json` müssen Text sein** (Audit
  N84). Ein anderer Typ macht das Manifest ungültig: Das Addon erscheint mit
  Begründung als „Ungültiges Manifest“, wird nicht geladen und vom
  Addon-Store nicht angeboten. Die offiziellen Addons sind nicht betroffen.

  **Für Betreiber:** Ein bereits aktiviertes Drittanbieter-Addon mit einem
  solchen Feld wird nach dem Update nicht mehr geladen; einen
  Deaktivieren-Knopf gibt es dann nicht, die Deinstallation bleibt möglich.
  Nach einer Korrektur des Manifests muss das Addon unter `/admin/plugins`
  erneut freigegeben werden, weil sich sein Code seit der Freigabe
  geändert hat.

- **Deaktivieren eines Addons lässt seine letzte Freigabe stehen** (Audit
  N15). Version und Fingerabdruck bleiben in der Tabelle `plugins`; sie
  dienen bei einer späteren Deinstallation als Nachweis, dass der vorliegende
  Code der freigegebene ist. Für den Betrieb unsichtbar. Das Addon
  `datenmigration` exportiert für deaktivierte Addons damit die zuletzt
  freigegebene Version; deinstallierte Addons fehlen im Export.
- **`install()` eines Addons kann in jedem Seitenaufruf laufen** (Audit
  M35), auch ohne Anmeldung, jeweils vor `register()`. Addon-Entwickler:
  siehe `docs/plugin-development.md`, Abschnitt zu `install()`; neu dort ist
  auch der Abschnitt, wann `uninstall()` läuft, und die dokumentierte API
  `PluginManager::uninstallHookPruefung()`.
- **Neues Format der Mail-Einträge im Audit-Log** (Audit N17). Einträge der
  Kategorie `email` lauten jetzt `Typ: <typ>, Empfänger: <referenz>` mit
  optionalen Zusätzen (`Host`, `Antwort`). Typen der Kern-Mails:
  `willkommen`, `dsgvo_benachrichtigung`, `passwort_reset`,
  `email_verifizierung`, `update_verfuegbar`, `auto_update`,
  `auto_update_blockiert`, `adressaenderung_bestaetigung`,
  `adressaenderung_hinweis`, `konto_hinweis`, `anmeldecode`,
  `admin_digest`; direkte `Mailer::send()`-Aufrufe (Addons, Testmail)
  erscheinen als `allgemein`. Suchen nach Empfängeradressen finden keine
  neuen Einträge mehr. Wer eine Adresse und `APP_KEY` kennt, kann ihre
  Referenz mit `Mailer::externeEmpfaengerReferenz()` gezielt nachrechnen;
  **ändert sich `APP_KEY`, ändern sich auch die Referenzen.** Neu und rein
  additiv sind die statischen Funktionen
  `Mailer::externeEmpfaengerReferenz(string $email, ?string $appKey = null)`,
  `Mailer::resolveAdminRecipient(array $config)` und
  `AuditLogger::adressenMaskieren(string $text)`. Die Signaturen von
  `Mailer::send()` und `AuditLogger::log()` bleiben gleich. Addon-Tests,
  die im Mail-Protokoll nach Adressen suchen, müssen auf die Referenz
  umgestellt werden (betrifft `DeckanfragePluginTest` im Addons-Repo).

- **Zeitpunkt der Veröffentlichung für Addons** (Audit N49): Während
  `horse.after_save` und `horse.publish_blockers` steht `is_published` noch
  auf dem bisherigen Wert (beim erstmaligen Veröffentlichen 0); gesetzt wird
  es erst danach. Die Signaturen bleiben unverändert, siehe
  `docs/plugin-development.md`. Nach unserer Prüfung liest kein Addon aus
  dem Addons-Repository den Wert an diesen Stellen.
- **CSV-Import mit „veröffentlichen“** (Audit N49): Jedes importierte Pferd
  durchläuft das Addon-Veto (`horse.publish_blockers`). Pferde mit Einwand
  werden importiert, bleiben aber unveröffentlicht und werden im Ergebnis
  mit Begründung aufgeführt; das Audit-Log nennt ihre Kennungen. Ein Import
  mit Häkchen dauert dadurch etwa so lange wie eine Massen-Veröffentlichung.
- **Neue Hooks `contact.anonymized` und `contact.erased` für Addons**
  (Audit N45). `contact.anonymized(int $contactId, array $vorher)` feuert
  nach einer DSGVO-Anonymisierung – dabei greift **kein**
  Fremdschlüssel-CASCADE, Addons müssen eigene Daten zum Kontakt selbst
  entfernen. `contact.erased(int $contactId, array $contact, string $anlass)`
  feuert nach **jedem** endgültigen Löschen, `$anlass` ist `dsgvo` oder
  `papierkorb`. Beide nach dem Commit. Siehe `docs/plugin-development.md`.
  Das Lehrbeispiel-Addon (`beispiel-erweiterungspunkte`) muss beide Hooks mit
  dem Framework-Bump belegen.
- **Das Audit-Log ist nicht mehr ausnahmslos unveränderlich** (Entscheidung
  D18). Die einzige Ausnahme ist die DSGVO-Pseudonymisierung von
  Namensangaben (und die einmalige Maskierung im Mail-Protokoll). Das
  Ereignis selbst – wer, wann, welche Kennung – bleibt erhalten.
- Beim endgültigen Löschen eines Kontakts aus dem Papierkorb verschwinden
  auch die als Kopie am Pferd gespeicherten Deckstationsnamen und die
  Altkopie aus der Kontaktlisten-Umstellung. Endgültig gelöscht wird nur
  noch, was unter Sperre tatsächlich im Papierkorb liegt (für Editoren
  zusätzlich älter als 30 Tage); ein inzwischen wiederhergestellter Kontakt
  bleibt erhalten, die Meldung lautet dann „nicht (mehr) im Papierkorb“.
- Die Merge-Zeile im Audit-Log lautet jetzt `Quelle ID {a} -> Ziel ID {b}: …`
  (ohne Namen in Klammern) – betrifft nur Auswertungen, die das Protokoll
  nach dem alten Format durchsuchen.
- `SCHEMA_VERSION` 28: keine Tabellenänderung, nur der einmalige
  DSGVO-Abgleich beim Update.
- **Docker-Image** (Audit M31, N38, N41):
  - Neue Umgebungsvariable `HV_CONTAINER=1`, sie kennzeichnet den
    Container-Betrieb. Abgeleitete Images erben sie, der Wert `0` schaltet
    die Volume-Prüfung ab.
  - `VOLUME /var/www/html/storage/horses` als letzte Anweisung. Ohne
    Compose-Eintrag entsteht damit ein anonymes Volume, das jedes
    Neuerstellen verwaist zurücklässt; Pflicht bleibt `horses_data`. Ein
    abgeleitetes Image kann das VOLUME nicht aufheben.
  - `var/` ist für `www-data` beschreibbar.
  - **`.htaccess`-Dateien im Volume unter `public/uploads` werden im
    offiziellen Image nicht mehr ausgewertet.** Wer eigene Regeln braucht,
    legt eine Apache-Konfiguration in ein abgeleitetes Image.
  - Lokal gebaute Images (`./docker-start.sh`, `docker compose up --build`)
    nehmen keine Laufzeitreste aus `var/`, `storage/logs/` und
    `storage/horses/` mehr mit; `public/uploads/horses/.htaccess` ist wieder
    im Image.
  - Neuer CI-Job „Docker-Image“ (`tests/docker/image-smoke.sh`, auch im
    Release-Gate): baut das Image und prüft Apache-Konfiguration, VOLUME,
    Schreibrechte auf `var/`, die Volume-Erkennung und die Upload-Sperren
    gegen ein Alt-Volume aus 0.7.x.
  - Das Verzeichnis `docker/` gehört nicht ins Shared-Hosting-Archiv.
- **`public/uploads/.htaccess` und `public/uploads/horses/.htaccess` werden
  bei Updates überschrieben** (Audit N19), wie `public/.htaccess`. Eigene
  Regeln gehören nach `public/.htaccess` oder in die Serverkonfiguration.
  Ist eine der Dateien nicht beschreibbar (etwa per FTP mit fremdem
  Eigentümer hochgeladen), bricht ein Update jetzt vorab mit „Datei ist
  nicht überschreibbar“ ab. Im Docker-Image wirken die Dateien nicht (dort
  gilt die Apache-Konfiguration des Images); der Migrationsschritt legt sie
  im Volume trotzdem an, damit die Integritätsprüfung stimmt.
- **Neue Laufzeitdateien in `var/`** (Audit M44, M45, N72): `update.lock`,
  `wartung.inhaber`, während eines Updates oder einer Reparatur
  `update-journal/` mit Sicherungskopien (bis etwa 50 MB mit `vendor/`,
  bisher im System-Temp) und `rueckweg.php`, nach einem Abbruch
  `update-abbruch.json`. `var/` muss für den Webserver beschreibbar sein –
  das war für den Wartungsmodus schon bisher nötig.
- **Wartungsmodus aus Werkzeugen** (Audit N72): Ein mit
  `Maintenance::enable()` gesetzter Marker fällt jetzt automatisch, wenn der
  setzende Prozess endet – auch bei einem CLI-Einzeiler. Wer den
  Wartungsmodus aus einem Skript heraus dauerhaft setzen will, nutzt
  `Maintenance::enableDauerhaft()` oder `touch var/wartung.lock`.
- **Für Addon-Entwickler** (Audit N72): `Maintenance::enable()` gibt ein
  Token zurück und ist im selben Prozess verschachtelbar;
  `Maintenance::disable(?string $token = null)` hebt nur den eigenen Marker
  auf. Aufrufe ohne Rückgabewert und ohne Argument funktionieren
  unverändert (das Addon `datenmigration` braucht keine Änderung). Neu sind
  `Maintenance::enableDauerhaft()` und `Maintenance::info()['token']`.
- **Sperre, Rückweg-Journal, Kopierreihenfolge und früher Rückweg-Haken
  greifen erst beim Update NACH dieser Version** (Audit M44, M45): Ein
  Update kopiert immer mit dem Code der gerade installierten Version. Das
  Update auf diese Version selbst ist noch ungeschützt. Die Schutzdateien
  kommen dagegen sofort über den Migrationsschritt.
- **Datenregister-API, additiv** (Audit M30, N27):
  `PluginManager::datenRegister()` und `deinstallationsVorschau()` liefern
  zusätzlich `deklariert`, die Vorschau außerdem `unregistriert`; neu ist
  `PluginDataRegistry::unregistrierteReste()`. `BackupService::run()` nimmt
  optional `$pflichtVerzeichnisse` an; Aufrufe ohne Argument verhalten sich
  wie bisher. Hilfetext der Sicherungseinstellungen und
  `docs/plugin-development.md` ergänzt: `owns.directories` wird gesichert
  und beim Deinstallieren gelöscht.

- **Aufbau des SQL-Dumps** (Audit N66). Der Dump enthält drei zusätzliche
  Anweisungen: im Kopf `SET @hv_dump_zeitzone = @@SESSION.time_zone;` und
  `SET time_zone = '+00:00';`, im Fuß `SET time_zone = @hv_dump_zeitzone;`
  (als `DatabaseDumper::ZEITZONE_*` veröffentlicht). Das Einspielen per
  `mysql < dump.sql` ergibt korrekte Zeitpunkte, die einspielende Sitzung
  steht danach wieder auf ihrer vorherigen Zeitzone. Wer Sicherungen mit
  eigenen Skripten prüft oder filtert, muss diese Anweisungen zulassen; die
  Positivliste des Addons `datenmigration` kennt sie bereits. Während des
  Dumps hält die Sicherung eine Lesetransaktion; gleichzeitige
  Schemaänderungen, etwa eine Addon-Installation, warten bis zu ihrem Ende.

- **Neuer Sicherungsstatus `partial`** (Audit N65): Die Datenbank ist
  gesichert, das Uploads-Archiv ist fehlgeschlagen. Eigenes Monitoring, das
  `backup_last_status` liest, muss den Wert kennen. Der Lauf gilt weiterhin
  als Fehler, das Pflicht-Backup vor einem Update bricht in diesem Fall also
  wie bisher ab – Abhilfe: die Ursache beheben (die Meldung nennt sie) oder
  „Hochgeladene Dateien mitsichern“ abschalten.

- `TarArchive::abort()` ist neu (rein additiv, für Fehlerpfade). Eine
  Konfigurationsänderung ist für dieses Paket nicht nötig, das
  Datenbankschema bleibt unverändert.

- **`/admin/cron` zeigt je Aufgabe das letzte Ergebnis** (Audit M39): ok,
  Fehler (mit Meldung), läuft, abgebrochen – auch „abgebrochen (ohne
  Rückmeldung beendet)“, wenn ein Worker per Kill oder
  `request_terminate_timeout` endete. Der Status steht in neuen
  `settings`-Zeilen `cron_status__<name>`. Die Spalte „Zuletzt ausgeführt“
  heißt jetzt **„Zuletzt gestartet“**: Der Zeitstempel ist der Start des
  Laufs, Intervalle zählen von Start zu Start. Die Antwort von `/cron/run`
  enthält zusätzlich `skipped` (Liste der Namen); `ran` enthält wie bisher
  nur ausgeführte Aufgaben. Die Weiterleitung nach einem manuellen Lauf
  trägt bei Bedarf `&skipped=N`.

- **Neue Scheduler-API für Addons** (Audit M38, M39):
  `Scheduler::forget($name)` entfernt alles, was der Scheduler zu einer
  Aufgabe gespeichert hat (für `uninstall()`), `Scheduler::runExclusive($name,
  $callback)` führt Code unter der Sperre einer Aufgabe aus. Addons sollen
  Einstellungsschlüssel nicht selbst zusammensetzen, sondern
  `FeatureRegistry::settingKey()` bzw. `Scheduler::forget()` verwenden.
  Bestehende Addons laufen unverändert weiter.

- **Neuer Hook `contact.merged` für Addons** (Audit M33). Er feuert nach dem
  erfolgreichen Zusammenführen, nach dem Commit, mit
  `(int $sourceId, int $targetId, array $source, array $target)` – die
  Quelle im Stand davor, das Ziel im Stand danach. Addons übertragen dort
  eigene Daten auf den behaltenen Kontakt, etwa das Opt-out gegen
  Kontaktanfragen, das bisher am aufgegebenen Datensatz verloren ging. Beim
  Zusammenführen feuert jetzt außerdem `contact.deleted` für den
  aufgegebenen Datensatz, direkt nach `contact.merged`. Wer auf
  `contact.deleted` hört, wird also auch dann gerufen. Siehe
  `docs/plugin-development.md`.

- **Öffentlich sehen Angemeldete mindestens, was die Gast-Gruppe sieht**
  (Audit N61). Startseite, Katalog, Pferde- und Kontaktseiten und
  Pferdefotos prüfen die Rechte der Gast-Gruppe als Untergrenze.
  Mitgliedergruppen brauchen dafür kein „Lesen“ mehr. Wer über die Anmeldung
  Inhalte ausblenden wollte, kann das nicht mehr; dafür ist die Gast-Gruppe
  zu beschränken. Gruppenmitgliedschaft, Verwaltungsrechte, API-Schlüssel
  und `hasPermission()` bleiben unverändert. Neu für Addons:
  `hasPublicPermission()` (`BaseController` und `GroupMembership`) und
  `hasInternalAccess()`.
- **„Intern lesen“ ist ein reines Leserecht** und verlangt keine
  E-Mail-Adresse (#348). Das gilt nur für `horses.internal` und
  `contacts.internal`; eine gleichnamige Addon-Aktion gilt weiter als
  schreibend.
- **Reine „Erstellen“-Konten** sehen ihre eigenen, noch unveröffentlichten
  Neuanlagen nicht mehr in den Verwaltungslisten.
- Die Einstellungen der Selbstregistrierung markieren Standardgruppen mit
  interner Einsicht oder Schreibrechten an Pferden oder Kontakten.
- Der Addon-Filter `horse.search_ids` bekommt in der Verwaltungsliste für
  Konten ohne interne Einsicht `$nurOeffentlich = true`. Die gemeinsame
  Pferdesuche (`/admin/horses/search`) liefert diesen Konten nur
  veröffentlichte Pferde – das betrifft auch die Pferdeauswahl der
  Rechner-Addons.
- **Für Addon-Autoren: `Captcha::issue()`, `verifyBuiltin()` und `clear()`
  nehmen einen Formular-Kontext** (Audit N3): `issue(?string $context = null)`,
  `verifyBuiltin(?string $input, ?string $context = null)`,
  `clear(?string $context = null)`. `renderField()` und `verify()` reichen
  ihren Kontext selbst durch. Ohne Kontext gilt der bisherige gemeinsame Platz,
  bestehende Aufrufe laufen unverändert weiter. Wer die Aufgabe selbst stellt
  (etwa ein Anbieter-Addon für seine Rückfall-Aufgabe) oder nach dem Honeypot
  `clear()` ruft, sollte den Kontext mitgeben - sonst teilen sich mehrere
  Formulare einer Seite weiter einen Platz. Tests, die die Aufgabe über
  `<label for="captcha">` aus dem HTML lesen, müssen `captcha-<kontext>`
  akzeptieren. Siehe docs/plugin-development.md.
- Das Verzeichnis `config/` muss für PHP beschreibbar sein, nicht nur die
  Datei `db_config.php`, damit Einstellungen atomar gespeichert werden
  können (Audit N56). Bei gesetztem Sticky-Bit (Docker-Image: `config/` ist
  `root:www-data 1775`) muss die Datei dem PHP-Benutzer gehören; das ist der
  Fall, wenn der Assistent sie angelegt hat. Hat der Betreiber sie als root
  angelegt, scheitert das Speichern von Trusted Proxies bzw.
  Tracking-Domains sicher mit „…_write_failed“, die Datei bleibt unverändert.
  Neu entsteht die Sperrdatei `config/.db_config.lock`.

- **`php database/migrate.php` endet mit Exit-Code 2**, wenn Datenschritte
  offen bleiben („[UNVOLLSTÄNDIG]“). Deploy-Skripte, die nur 0 erwarten,
  sehen das als Fehlschlag.
- **`database/rollback-336.php` lässt den Wartungsmodus aktiv.** Nach dem
  Einspielen der alten Version `var/wartung.lock` löschen. Installationen mit
  dem Addon mitgliedsstatus deinstallieren es vor dem Rückweg.
- Das Leeren von `password_resets` lief bisher bei jeder Migration. Jetzt ist
  es ein einmaliger Schritt, der nur Bestände von vor v0.7.1 betrifft. Offene
  Reset-Links bleiben beim Update gültig.
- Beim ersten Migrationslauf nach einem Update warten gleichzeitige Requests
  bis zu 30 Sekunden auf dessen Ende.
- Für Addon- und Werkzeugautoren: `Maintenance::enable()` und
  `SchemaMigrator::run()` haben je einen optionalen Parameter und bleiben
  rückwärtskompatibel. Ausnahmen aus Datenschritten tragen jetzt das Präfix
  „Datenschritt <key>: “.

- **Konten mit Passkey werden bei der Anmeldung zuerst zum Passkey
  geleitet**, auch wenn zusätzlich Authentikator-App oder Mailcode aktiv sind
  (Audit N42). Die anderen Verfahren bleiben auf der Seite als Ausweichweg
  erreichbar; den Mailcode gibt es dort auf Knopfdruck. Über eine ungesicherte
  Verbindung, auf der Passkeys nicht funktionieren, geht es direkt zum
  nächsten Verfahren.
- **„Abbrechen“ im laufenden Anmeldevorgang** führt auf `/login` statt auf
  die Startseite; das Audit-Log vermerkt „Anmeldevorgang abgebrochen“.
- **Neue tägliche Cron-Aufgabe `users.purge_unverified`** (Audit N54):
  Unbestätigte, selbstregistrierte Konten werden spätestens 9 Tage nach der
  Registrierung endgültig gelöscht; Benutzername und E-Mail-Adresse sind
  danach wieder frei. Admin-Gruppenmitglieder sind ausgenommen. Voraussetzung
  ist ein eingerichteter Cron. War ein solches Konto im Addon
  mitglieder-konten verknüpft, verschwindet die Verknüpfung mit (ON DELETE
  CASCADE). Die Bestätigungsmail nennt die Frist.
- **Schema-Version 24** (Audit N8): `users.totp_secret` wird auf älteren
  Installationen auf die Breite aus `schema.sql` (`VARCHAR(255)`) erweitert,
  und alte, unverschlüsselt gespeicherte TOTP-Secrets werden beim Update
  verschlüsselt. Ohne `APP_KEY` bleibt dieser Schritt offen
  (`migrate.php` endet dann mit Exit-Code 2).
- Die Texte `auth.email_not_verified` und `register.verification_invalid`
  (de/en) nennen den automatischen Neuversand. Neue Sprachschlüssel gibt es
  nicht; die Sprach-Addons sollten die beiden Werte nachziehen.
- Für Addon- und Werkzeugautoren: neu und additiv sind
  `TrustedHost::resolveHostname()`, `Totp::istKlartextSecret()`,
  `Totp::entschluesseleSecret()`, `Totp::secretAusSpeicher()` und
  `App\Service\EmailVerification`. `AuthController::nachErstemFaktor()` ist
  öffentlich, aber `@internal` (prüft kein Passwort).

- **Setzt die Verwaltung das Passwort eines anderen Kontos neu, muss es bei
  der nächsten Anmeldung geändert werden** (Audit N13), auch bei einer
  SSO-Anmeldung. So war es dokumentiert, umgesetzt war es nicht. Beim eigenen
  Konto entfällt der Zwang.
- **Bestätigung vor Faktor-Änderungen:** Konten mit zweitem Faktor bestätigen
  einmal Passwort und Faktor, bevor sie einen Passkey hinzufügen oder
  entziehen, den Mailcode ein- oder ausschalten oder die Adresse ändern; die
  Freigabe gilt 10 Minuten. Mailcode-Konten ohne Zugang zum bisherigen
  Postfach ändern ihre Adresse über die Verwaltung. SSO-Benutzer mit lokalem
  Faktor brauchen dafür ihr lokales Passwort („Passwort vergessen“ hilft).
- Neue Hinweis-Mails an die hinterlegte Adresse bei sicherheitsrelevanten
  Kontoänderungen: Passkey hinzugefügt, Mailcode ausgeschaltet, Adresse
  geändert (an die alte Adresse), 2FA durch die Verwaltung zurückgesetzt. Der
  Hinweis zu einer beantragten Adressänderung nennt, wie der Antrag
  abzubrechen ist. Scheitert der Versand, steht das im Audit-Log
  („Kontohinweis nicht zugestellt“).
- Die Bestätigungsseite `/2fa/reauth` ist direkt erreichbar
  (`?fuer=profil|passkeys|email|setup`) und führt nach der Bestätigung zur
  auslösenden Seite zurück. Mit Passkey ist sie auch ohne Code nutzbar
  (`POST /2fa/reauth/passkey/optionen`, `POST /2fa/reauth/passkey`).
- `/2fa/setup` und `/2fa/enable` prüfen eine bestehende Anmeldung jetzt wie
  jede geschützte Seite (Sitzungsversion, Sperre, Zwangswechsel).
- Der erzwungene Passwortwechsel heißt „Neues Passwort festlegen“ statt
  „Erstmals Passwort ändern“.
- Für Addon- und Werkzeugautoren: neu und additiv sind `App\Security\StepUp`,
  `App\Security\KontoSicherheit`, `App\Security\BackupCodes`,
  `App\Service\AdressWechsel` und `Mailer::sendKontoHinweis()`.
  `Passkeys::anmeldeOptionen()`/`anmeldungPruefen()` haben einen optionalen
  Parameter `$zweck`, `Passkeys::registrierungAbschliessen()` liefert jetzt
  die gespeicherte Bezeichnung und verlangt, dass die Zeremonie zum
  angemeldeten Konto gehört. Der Testhelfer `FunctionalTestCase` hat neue
  geschützte Methoden (`kontoIdNachName()`, `legeTestPasskeyAn()`,
  `stepUpMitTotp()`, `adminStepUp()`, `bekanntenMailcodeSetzen()`,
  `angemeldetOhneFaktor()`) – gleichnamige private Methoden in Unterklassen
  brechen mit einem Fatal Error ab.

- **IPv6-Clients aus demselben /64 teilen sich alle IP-Zähler** (Anmeldung,
  „Passwort vergessen“, Registrierung, DSGVO-Formular, Formulare der Addons),
  wie Geräte hinter einem IPv4-NAT. Bestehende Zählerstände unter voller
  IPv6-Adresse verfallen mit dem Update.
- **Mehr als drei Reset-Mails je Adresse und Stunde werden still verworfen.**
- **Neuer Captcha-Kontext „Anmeldung“** in den Systemeinstellungen. Er greift
  nur nach gehäuften Fehlversuchen; ein global gewählter Drittanbieter
  erscheint dann auch auf der Login-Seite und lässt sich für diesen Kontext
  umstellen.
- Die Kennzahl `login_attempts.created` der Stats-API zählt nur noch
  stehengebliebene Buchungen, also Fehlversuche; freigegebene Reservierungen
  erfolgreicher Anmeldungen verschwinden wieder.
- Für Addon-Entwickler: `RateLimiter` kennt zusätzlich `reserveAttempt()` und
  `releaseAttempt()`, `ClientIp` zusätzlich `rateLimitKey()`; die bisherigen
  Methoden bleiben unverändert. Zählertypen über 20 Zeichen oder ohne Inhalt
  lösen jetzt eine `InvalidArgumentException` aus, statt still nicht zu
  zählen. `reserveAttempt()` in einer offenen Transaktion löst eine
  `LogicException` aus. Neu ist `App\Security\OneTimeProofs`.
- Neuer Übersetzungsschlüssel `auth.login_captcha_required` – die
  Sprach-Addons brauchen ihn ab diesem Stand.

- **SSO, generischer OIDC-Modus: `email_verified: true` ist Pflicht**
  (Audit M19). Fehlt der Claim oder steht er auf `false`, wird die Anmeldung
  abgewiesen; der Grund steht im Audit-Log („SSO-Login abgewiesen“, ohne
  Adresse). Authentik sendet ab 2025.10 standardmäßig
  `email_verified: false` und braucht dann ein eigenes Scope-Mapping, siehe
  [docs/security.md](docs/security.md). Im ENTRA-Modus ändert sich nur der
  Fall „keine Adresse, aber `email_verified=false`“.
- **Lokale 2FA gilt auch nach SSO** (Audit N9). Konten mit lokalem zweiten
  Faktor werden nach dem Login beim Identity-Provider zusätzlich danach
  gefragt. Administratoren, Mitglieder von Gruppen mit 2FA-Pflicht und
  Konten ohne Gruppe, die noch keinen Faktor haben, richten beim ersten
  SSO-Login TOTP ein. Nach einem lokalen Faktor ist das Ziel `/admin` statt
  `/admin?sso=entra`.
- **Neue Einstellung `OIDC_TRUST_IDP_MFA`** (Standard: aus; auch als
  `oidc_trust_idp_mfa` in `db_config.php`). Ist sie gesetzt, entfällt der
  lokale zweite Faktor nach SSO, sofern das ID-Token MFA nachweist: über
  `amr` (Werte in `OIDC_MFA_AMR_VALUES`, Standard `mfa`; `pwd` zählt nie)
  oder über `acr` (Werte in `OIDC_MFA_ACR_VALUES`, Standard leer). Gilt im
  generischen und im ENTRA-Modus. Entra liefert `amr` im ID-Token nur als
  konfigurierten optionalen Claim.
- Der Audit-Eintrag „Benutzer eingeloggt“ trägt bei SSO den Zusatz
  „per SSO (…)“; die Aktion selbst bleibt gleich.

- **Einmalige Neuanmeldung nach dem Update** (Audit M24). Bestehende
  Sitzungen kennen die Installationskennung noch nicht und werden wie bei
  #113 einmal beendet, auch die des Admins, der das Update einspielt.

- **Nach einem Werksreset laufen die Nummern weiter** (Benutzer, Pferde,
  Kontakte, z. B. in `/horse?id=`; Audit N79). Der Reset leert per `DELETE`
  statt `TRUNCATE`, alte Audit-Log-Einträge bleiben damit eindeutig. Das neue
  Admin-Konto bekommt z. B. die ID 57 statt 1. Jeder Werksreset und jedes
  Setup beendet alle bestehenden Anmeldungen.

- **Bildabrufe verlängern die Inaktivitätsfrist nicht mehr** (Audit N44).

- **Neue Kern-API für Addons** (Audit M24, N14, N79):
  - `App\Service\LoginSession::currentUserId()` liefert die ID des gültig
    angemeldeten Benutzers oder `null`. Sie ist für Hooks und Routen ohne
    `checkAuth()` gedacht (in Controllern `$this->currentUserId()`), siehe
    `docs/plugin-development.md`. Dazu `validate()`, `forgetIdentity()` und
    `beginSecondFactor()`.
  - `App\Service\InstallEpoch::renew()` würfelt die Installationskennung neu
    und beendet damit alle Sitzungen.
  - `App\Plugin\PluginDataRegistry::PRAEFIX` ist öffentlich,
    `App\Service\SystemReset::tabellen()` nennt die Tabellen eines Resets.

- `SCHEMA_VERSION` 25: Bestandsinstallationen erhalten beim Update ihre
  Installationskennung (Datenschritt `installationsepoche`, überschreibt nie).

## [0.9.0] – 2026-08-27

**Die erste Fassung der 0.9er-Linie ohne Vorabsuffix.** Was in den sechs Betas
seit dem 21.08. entstanden ist, gilt ab hier als freigegeben; die Abschnitte
darunter beschreiben es im Einzelnen. Neu gegenüber `v0.9.0-beta.6` sind die
Punkte in diesem Abschnitt.

> **Für Betreiber, die von 0.8.x kommen:** Diese Version bringt brechende
> Änderungen mit und hebt das Datenbankschema von 12 auf 20. Die Anleitung
> dazu steht im Wiki unter *Upgrade von 0.8 auf 0.9* — bitte vorher lesen,
> besonders den Abschnitt zur Sicherung: Pferdefotos liegen seit 0.8 unter
> `storage/horses` und **nicht** mehr in `public/uploads`.

### Entfernt — angekündigte Fristen, die jetzt ablaufen

- **Die Hook-Aliasse `person.*` und `station.*` feuern nicht mehr** (#347).
  Sie liefen die 0.8-Linie über zusätzlich zu ihren `contact.*`-Gegenstücken,
  damit ein Addon aus der 0.7-Linie unverändert weiterlief;
  `docs/plugin-development.md` und `docs/kontaktliste-umstellung.md` haben ihr
  Ende für v0.9.0 angekündigt. **Ein Addon, das noch an ihnen hängt, wird ab
  jetzt nicht mehr gerufen** und muss auf `contact.*` umgestellt werden — die
  Argumente sind dieselben.

  Der Grund war nie Aufräumen: Seit `persons` und `breeding_stations` eine
  Tabelle sind (#336), bekäme ein Addon, das beide Paare registriert hat,
  denselben Datensatz zweimal. Kein offizielles Addon war betroffen.

  Mit der Auffächerung fällt auch die Hilfsmethode, die den Hook-Namen
  zusammensetzte. Ein zusammengesetzter Name ist für jeden statischen Leser
  unsichtbar — für den, der nach `contact.after_save` greppt, und für den
  Abdeckungstest im Addons-Repo, der aus dem Kern-Quelltext ausliest, welche
  Hooks es gibt. Hooks werden jetzt ausschliesslich als Literal ausgelöst.

- **Die alten POST-Feldnamen `person_id` und `breeding_station_id` werden am
  Pferdeformular nicht mehr angenommen** (#347, dieselbe Frist). Die Felder
  heissen seit #336 `contact_id` und `station_contact_id`. Wer die alten Namen
  noch sendet, schreibt ab jetzt ins Leere — angekündigt und gewollt: Eine
  Schnittstelle, die zwei Namen für dieselbe Sache dauerhaft annimmt, hat am
  Ende zwei Wahrheiten. Das gleichnamige Feld des Pferds selbst,
  `horses.breeding_station_id`, ist davon **nicht** betroffen.

- **Verschoben, nicht vergessen:** Die stillgelegten Alttabellen
  `persons_pre_contacts` und `breeding_stations_pre_contacts` sollten laut
  Code-Kommentar ebenfalls in v0.9.0 fallen. Sie bleiben bis **v0.10**. Mit
  ihnen stirbt `database/rollback-336.php`, der einzige Rückweg aus der
  Kontakt-Zusammenlegung — und diese Version ist die erste ohne Suffix, die
  die Umstellung an Bestände ausliefert, also genau der Zeitpunkt, zu dem der
  Rückweg am ehesten gebraucht wird. Der Kommentar und die betreibersichtbare
  Migrationsmeldung nennen jetzt v0.10 statt v0.9.0.

### Behoben

- **Die Datenschutz-Auskunft im Kontaktformular nannte ein Feld, das es nicht
  mehr gibt.** Der Kasten „Was von diesem Kontakt öffentlich wird" führte
  `Mitgliedsstatus` unter *Immer öffentlich* — das Freitextfeld ist mit #349
  entfallen. Eine falsche Angabe ausgerechnet dort, wo ein Betreiber
  nachliest, was er gerade freigibt.

- **`docker-compose.yml`: der `app`-Dienst hatte keinen Registry-Namen.**
  Damit liefen beide dort dokumentierten Update-Wege ins Leere —
  `docker compose pull` kann nur ziehen, was einen Namen hat, und Watchtower
  aktualisiert nur Container aus einem Registry-Image. `image:` ist jetzt
  gesetzt, `build: .` bleibt für die Entwicklung daneben.

- **Katalog-Filterlisten: die fehlende Indexlage nachgezogen** (#412). Die
  beiden Vorschlagslisten des öffentlichen Katalogs (Deckstation, Person)
  laufen bei jedem vollen Seitenaufruf. Seit der Zusammenlegung auf `contacts`
  (#336) sind daraus Mehr-Tabellen-Abfragen geworden, und die Auswahl der
  veröffentlichten Kontakte lief mangels passendem Index als Full Table Scan
  mit Filesort — auf der meistbesuchten Seite, mit dem Bestand wachsend.

  Zwei neue bzw. erweiterte Indizes (`contacts(is_published, deleted_at, name)`
  und `horse_persons(contact_id, horse_id)`) beheben das. Gemessen auf einer
  Kopie mit 10.000 Kontakten / 50.000 Pferden / 90.694 Rollenzuordnungen:

  | Abfrage | vorher | nachher |
  |---|---|---|
  | Deckstationen | 8,4 ms | 7,5 ms |
  | Personen | 133,3 ms | 89,9 ms |

  Auf einer kleinen Instanz (300 / 500 / 1.000): 0,30 → 0,27 ms bzw.
  1,45 → 0,47 ms. Beide Grössenordnungen gewinnen, keine verliert.

  **Die Abfragen selbst bleiben unangetastet, und einen Zwischenspeicher gibt
  es bewusst nicht.** Eine Umschreibung auf `EXISTS` war gemessen
  zweischneidig — auf der grossen Kopie 91 → 73 ms, auf der kleinen aber
  0,47 → 0,94 ms, also doppelt so teuer für die Mehrheit der Instanzen. Und
  ein Zwischenspeicher schied aus, weil diese Listen eine Sichtbarkeitsfläche
  sind: Wird ein Kontakt zurückgezogen (typischer Anlass: DSGVO-Widerspruch),
  muss sein Name sofort verschwinden, nicht nach Ablauf einer Frist.

  `SCHEMA_VERSION` steigt auf 20. Bestandsinstallationen ziehen die Indizes
  beim nächsten Start selbsttätig nach; der Schritt prüft die Spalten und
  nicht bloss den Namen, weil `idx_horse_persons_contact` schon vorher
  existierte — nur zu schmal.

### Betreiber-Dokumentation

- **Das Wiki stand auf dem Stand v0.4.0 vom 10.08.** — fünf Nebenversionen
  zurück. Es ist auf 0.9 nachgezogen: Passkeys, Integritätsprüfung und
  Selbstreparatur, die Einteilung des Verzeichnisbaums, Kontaktverwaltung,
  Galerie, Sprach-Addons und Vorschaubilder. Dazu eine neue Seite *Upgrade von
  0.8 auf 0.9*.

  Zwei Korrekturen wiegen schwerer als der Rest: Die Installationsanleitung
  verlangte **PHP 8.3**, das Framework braucht 8.5 — wer ihr folgte, richtete
  die falsche Umgebung ein. Und die Sicherungsanleitung nannte
  `public/uploads` als Ort der Pferdefotos; die liegen seit 0.8 unter
  `storage/horses`. Eine Sicherung nach dem alten Text enthielt **kein
  einziges Pferdefoto**.

### Dokumentation

- **Release-Anleitung: was `latest` bekommt, und was mit dem Altstand ist**
  (#409). Die Anleitung behauptete, jeder Release setze `<version>` **und**
  `latest`. Seit v0.9.0-beta.6 stimmt das nicht mehr: `latest` bekommt nur
  eine Version ohne Suffix. Dazu die Entscheidung zum Altstand, damit sie
  nicht bei der nächsten Freigabe neu getroffen werden muss — `latest` zeigt
  auf v0.9.0-beta.5 und bleibt dort, weil ein Rückhängen auf v0.8.0 für
  Installationen mit Watchtower ein Downgrade wäre und `SCHEMA_VERSION` sich
  nicht zurückrollen lässt. Der Zustand korrigiert sich mit dem ersten
  Release ohne Suffix; die Kontrolle dafür steht jetzt als Schritt in der
  Anleitung.

### Tests

Vier Zusicherungen, die es bisher nicht gab. Alle vier stammen aus einem
Fehler-Scan und sind einzeln durch Gegenproben belegt: Schutz entfernen, Test
muss rot werden.

- **Die Sende-Drossel für Anmeldecodes** (#411) war an keinem ihrer drei
  Endpunkte geprüft. Sie ist die einzige Barriere, die verhindert, dass die
  Fünf-Fehlversuche-Sperre durch schlichtes Nachfordern frischer Codes
  ausgehebelt wird — jede Neuausstellung setzt die Fehlversuchszählung
  zurück. Geprüft werden jetzt der Anmelde- und der Profilweg, der gemeinsame
  Topf beider (ein Zähler je Konto, nicht je Formular) und die eingestellten
  Grenzwerte selbst.

- **Die Ablehnungswege des Bild-Uploads** (#413): eine als `.png` benannte
  SVG-Datei und eine Datei über der 5-MB-Grenze. Beide müssen abgewiesen
  werden, ohne eine Medienzeile zu hinterlassen. Der Testserver setzt dafür
  jetzt dieselben PHP-Uploadgrenzen wie das offizielle Image (8M/12M) —
  sonst hinge der Grössenfall an der php.ini des jeweiligen Läufers.

- **Der Dekompressionsbomben-Schutz der Vorschaubilder** (#414). Ein Bild
  oberhalb der Pixel- oder Speichergrenze darf nicht einmal gelesen werden.
  Da ein abgewiesenes und ein nicht dekodierbares Bild dieselbe Antwort
  liefern, misst der Test das Speicher-Hochwasser — sonst wäre er auch ganz
  ohne Schutz grün.

- **Die Filter-Vorschlagslisten des Katalogs** (#412) waren komplett
  ungeprüft. Sie sind dieselbe Sichtbarkeitsfläche wie die Filter selbst: Ein
  Name, der dort steht, ist öffentlich, auch wenn kein Filter je darauf
  trifft.

## [0.9.0-beta.6] – 2026-08-24

Sechstes Beta der 0.9er-Linie. Zwei grosse Themen, und beide sind das
Ergebnis einer **adversarischen Prüfung**: Sechs unabhängige Prüfer haben den
fertigen Code angegriffen, jeder Fund musste anschliessend von einem zweiten
Durchgang widerlegt werden. Sechzehn haben das überstanden — fünf davon
schwer, darunter eine Anmeldung, die sich mit dem Passwort allein hätte
führen lassen.

> **Weiterhin Beta.** Die Freigabe der 0.9.0 entscheidet der Auftraggeber
> (siehe [Pipeline-Stufen](docs/releasing.md)).
>
> Auf GitHub steht `latest` unverändert auf v0.8.0. **Im Docker-Register
> zeigt `:latest` derzeit auf `v0.9.0-beta.5`.** Die Kanaltrennung für das
> Docker-Tag gab es bereits (`36a1c11`), sie wurde beim Auflösen des
> Beta-Branch-Modells versehentlich mitentfernt (`7f67477`) — sie gehörte zur
> Beta-*Version*, nicht zum Beta-*Branch*. Diese Version stellt sie **wieder
> her**; der Altstand wird in #409 entschieden.

### Neu — Passkeys

- **Passkeys (WebAuthn/FIDO2)** (#353). Anmelden mit Fingerabdruck, Gesicht,
  Geräte-PIN oder Sicherheitsschlüssel — als zweiter Faktor, verwaltbar im
  Profil, jederzeit einzeln entziehbar. Mehrere Passkeys je Konto sind
  ausdrücklich vorgesehen; der letzte verbleibende zweite Faktor lässt sich
  nicht über diesen Weg entfernen.

  Ein Passkey ist der einzige der drei Faktoren, der gegen Phishing trägt: Er
  ist an die Domain gebunden und lässt sich auf einer nachgebauten Seite gar
  nicht erst verwenden. Ein abgetippter Code schon. Deshalb steht er in der
  Reihenfolge vorn und wird beim Anmelden zuerst angeboten.

  **Die Spalte `users.passkeys` gab es seit Langem, die Funktion nicht** — sie
  wurde nirgends gelesen oder geschrieben und versprach etwas, das es nicht
  gab. Sie fällt jetzt; die Daten liegen in der neuen Tabelle `user_passkeys`.
  Der Migrationsschritt prüft vorher, dass sie unbelegt ist, und lässt sie
  andernfalls stehen.

- **Erste Laufzeit-Abhängigkeit: `web-auth/webauthn-lib`.** Bis v0.9 hatte der
  Kern keine. WebAuthn ist kryptografischer Code — CBOR, COSE, Attestation,
  Signaturprüfung —, und Fehler darin sind still: Sie fallen nicht als
  Ausnahme auf, sondern als eine Anmeldung, die durchgeht, obwohl sie es nicht
  sollte. Für alles andere gilt die Linie weiter; CSV, S3, WebDAV, FTPS,
  Übersetzungen, QR-Codes und Captcha bleiben selbst gebaut.

  Bei der Auswahl kam ein Kriterium hinzu, das vorher nicht auf der Liste
  stand: **Gibt es einen Weg, Lücken zu melden?** Der naheliegendste Treffer
  hatte weder SECURITY.md noch privates Reporting — und bei der Prüfung fand
  sich dort ein zu lockerer Origin-Vergleich.

  **Für Betreiber ändert sich nichts:** `vendor/` liegt dem Release-Archiv bei
  und wird im Docker-Image in einer eigenen Bau-Stufe erzeugt. Es braucht
  weiterhin kein Composer auf dem Webspace.
### Behoben — Nachbesserungen am Update-Abgleich (#403)

Alle vier aus einer adversarischen Prüfung des Codes von #404, jeder
Befund vorher reproduziert.

- **Leere Verzeichnisse wurden ohne jeden Beweis entfernt — und nirgends
  gemeldet.** Der Beweiszwang galt nur für Dateien; für Verzeichnisse prüfte
  der Abgleich lediglich „fehlt im Archiv" und „ist leer". Damit verschwand
  auch, was ein Betreiber selbst angelegt hatte: `public/.well-known/
  acme-challenge` etwa, der Webroot für certbot, der im Ruhezustand immer
  leer ist. Weg waren Besitzer, Rechte und ACL — und die nächste
  Zertifikatserneuerung schlug fehl. Ohne Protokolleintrag, weil der Zähler
  nur Dateien zählt.

  Ein Verzeichnis hat keine Prüfsumme. Der Beweis ist deshalb ein anderer:
  Es darf nur gehen, wenn **dieser Abgleich es geleert hat** — dann bestand
  es nachweislich aus unseren Dateien. Was übrig bleibt, wird gemeldet.

- **Die Unversehrtheitsprüfung meldete „heil" bei leerer Solliste.** Eine
  leere oder unparsebare `KERN-SHA256SUMS.txt` ergab „0 geprüft, keine
  Abweichung" samt grünem Kasten. Und das ist ausgerechnet die Lage, in der
  man hinsehen will: abgebrochener Upload, halb eingespieltes Update, volle
  Platte — oder jemand mit Schreibrecht, der die Liste einfach leert.

- **Die zweite Beweisquelle war in jedem echten Release wirkungslos.** Das
  Manifest der Installation wurde erst gelesen, nachdem `copyTree()` es mit
  dem des neuen Releases überschrieben hatte. Sie half also nur, wenn das
  Archiv gar kein Manifest mitbrachte — dann nicht, wenn sie gebraucht wird.

- **Zwei Pfade konnten auf dieselbe Sicherungskopie fallen.** `lang/a/b.php`
  und `lang/a__b.php` ergaben denselben flachen Namen; ein Rückrollen stellte
  die eine aus dem Inhalt der anderen wieder her — ohne Fehler, ohne Warnung.
  Nebenbei fällt damit die Längengrenze weg, an der tiefe Pfade scheiterten.


### Behoben

- **Ein Update ließ abgelöste Kerndateien liegen — zehn Sprachen fielen dabei
  auf den Stand von v0.8.0 zurück** (#403). Wer eine bestehende Installation
  über den In-Place-Weg von 0.8.0 auf 0.9.0 hob, bekam in zehn Sprachen die
  alten Übersetzungen, und alle in 0.9.0 neu hinzugekommenen Texte fielen auf
  Deutsch zurück — darunter die Galerie-Überschriften aus #339. Der
  Adminbereich meldete die Sprache dabei als korrekt installiert.

  Ursache waren zwei je für sich richtige Entscheidungen: `copyTree()` löscht
  nie, und `Translator::loadTable()` zieht eine Kerndatei dem Sprach-Addon
  ausdrücklich vor. Mit #344 wanderten zehn Sprachen aus `lang/` in Addons —
  die alten Kerndateien blieben liegen und gewannen.

  Neuinstallationen und der Docker-Weg waren nicht betroffen.

### Neu

- **Eine ausdrückliche Ordnung, wem welcher Teil des Baums gehört**
  (`src/Service/Baumordnung.php`, #403). Drei Arten — KERN (kommt aus dem
  Release), BETREIBER (Bilder, Zugänge, Addons) und LAUFZEIT (Protokolle,
  Ablagen). Sie löst `UpdateService::PROTECTED_PATHS` ab, das dieselbe
  Eigentumsfrage nur zur Hälfte beantwortet hat. Ein Pfad im Release ohne
  Eintrag macht die Testsuite rot.

- **Ein Update räumt in Kern-Verzeichnissen auf — aber nur mit Beweis.**
  Entfernt wird eine vorgefundene Datei nur, wenn ihre Prüfsumme in
  `ABGELOESTE-DATEIEN.txt` des Archivs steht; dann ist gezeigt, dass sie von
  uns stammt und niemand sie angefasst hat. Eine eigene Übersetzung in
  `lang/` oder ein `config.php.bak` bleiben damit unangetastet. Was sich nicht
  beweisen lässt, wird gemeldet statt still liegen gelassen.

- **Unversehrtheitsprüfung und Selbstreparatur des Codebaums**
  (`src/Service/Integritaet.php`, #403). Der Adminbereich vergleicht die
  Programmdateien mit dem Sollzustand des Releases und kann abweichende
  Dateien daraus wiederherstellen. Geprüft wird wahlweise gegen die
  **mitgelieferte** Liste (findet kaputte Uploads und halb eingespielte
  Updates) oder gegen die **veröffentlichte** (findet zusätzlich absichtliche
  Manipulation, weil der Sollwert außerhalb der Reichweite von jemandem liegt,
  der nur den Webspace hat). Das Ergebnis nennt immer, gegen welche.

  Wirkt erst ab dieser Version: Für ältere Stände gibt es keine Liste.

- **Zwei neue Release-Artefakte**: `KERN-SHA256SUMS.txt` und
  `ABGELOESTE-DATEIEN.txt`, erzeugt von `scripts/kern-manifest.php` aus der
  Git-Historie, im Zip und einzeln als Asset, beide mit SLSA-Provenance.

### Geändert

- **Ein fehlgeschlagenes Update räumt jetzt auch angelegte Verzeichnisse ab.**
  `copyTree()` hielt bis hierher nicht fest, welche Verzeichnisse neu waren;
  `rollback()` ließ deshalb ein leeres Gerüst stehen.

- **Der Audit-Logger unterscheidet „konnte gar nicht" von „hat nicht
  geklappt".** Ohne eingerichtete Datenbank — frische Installation, isolierter
  Test, CLI-Werkzeug ohne Konfiguration — gibt es nichts zu protokollieren,
  und das landet nicht mehr als Fehlschlag im Fehlerprotokoll. Eine
  eingerichtete, aber nicht erreichbare Datenbank wird unverändert gemeldet:
  Dann ist ein sicherheitsrelevantes Ereignis nicht revisionssicher
  festgehalten.

- **Der Verzeichnis-Stempel bleibt, wie er ist — und sagt jetzt Bescheid, wenn
  er teuer wird** (#400). Die Manipulationserkennung der Addons (#224) läuft
  bei jeder Anfrage über jede Datei jedes aktivierten Addons. Das war als
  mögliches Leistungsproblem gemeldet und ist nachgemessen worden:

  | Bestand | Dateien | Stempel | Anteil an der Anfrage |
  |---|---:|---:|---:|
  | Instanz mit 20 Addons | 60 | 0,38 ms | ~4 % |
  | alle 36 Addons | 126 | 0,98 ms | ~10 % |
  | 100 Dateien je Addon | 3 600 | 15,7 ms | mehr als der ganze Rest |

  Bei 4 % die Erkennung zu schwächen wäre ein schlechtes Geschäft — jeder
  Zwischenspeicher und jedes Prüfintervall schafft ein Fenster, in dem eine
  geänderte Datei als freigegeben gilt. Der naheliegende Verdacht, der Aufwand
  stecke im SPL-Iterator, wurde geprüft und **verworfen**: Eine Fassung mit
  `scandir`+`lstat`, die beweisbar byte-identische Stempel liefert, bringt
  1,02×–1,17×, und der Gewinn schrumpft mit wachsender Dateizahl gegen null.
  Die Kosten sind die Syscalls.

  Geändert hat sich deshalb nur eines: Ab 600 geprüften Dateien — dem
  Fünffachen des heutigen Gesamtbestands — steht ein Hinweis unter
  `/admin/plugins`, samt Schätzung und dem Hinweis, dass sie eine Untergrenze
  ist. Damit fällt es als benennbare Ursache auf und nicht als „die Seite ist
  langsam geworden".


## [0.9.0-beta.5] – 2026-08-23

Fünftes Beta der 0.9er-Linie und der bisher vollständigste Stand: zehn
Themen aus dem Meilenstein, dazu drei Nachträge (#379, #397 und ein
Nebenbefund aus #378).

> **Warum Beta und nicht 0.9.0.** Ein `v0.9.0` war am 22.08. kurzzeitig
> getaggt und ist zurückgezogen worden — die Freigabe war nicht abgesprochen.
> Null Downloads, keine Instanz betroffen. Der Stand hier ist derselbe plus
> die drei Nachträge; die Freigabe entscheidet der Auftraggeber.

**Drei Bruchstellen**, die eine bestehende Installation betreffen:

| Bruchstelle | was zu tun ist |
|---|---|
| **Galerie ist Kernmodul** (#339) | Das Addon `galerie` wird beim Update automatisch entfernt; seine Bilder wandern mit. |
| **Sprachen sind Addons** (#344) | Wer eine der zehn ausgelagerten Sprachen benutzt, installiert das passende Sprach-Addon — sonst fällt die Oberfläche auf Deutsch zurück. Der Adminbereich benennt die fehlenden Sprachen. |
| **Feld „Mitgliedsstatus" ist raus** (#349) | Wer die Werte behalten will, installiert das Addon `mitgliedsstatus`, **bevor** er auf die Version nach der 0.9er-Linie hebt. Die Spalte steht hier noch. |

Dazu die beiden Themen dieser Linie, die keinen Umstieg verlangen:
**Anmeldung mit E-Mail-Adresse und zweitem Faktor per E-Mail** (#348/#354),
und ein **durchgängig responsives Verhalten** in Kern (#345) und Addons
(Addons#129) — mit benannten Umbruchpunkten an einer Stelle statt zweier
verstreuter, und einem Lint, der beides festhält.

> Der passende Addons-Release ist `v0.9.0-beta.5`. Er verlangt einen Kern
> **ab 0.9.0-beta.5** dort, wo die Addons an den neuen Erweiterungspunkten
> hängen.

### Neu

- **Vorschaubilder für Pferdefotos — abschaltbar, Vorgabe aus** (#397).

  Bisher lieferte das Verzeichnis **überall das Originalfoto** aus und
  verkleinerte es nur per CSS: in der Medientabelle auf 64×64, in der
  Verwaltungsliste auf 45×45, auf der Galeriekachel auf 120 px. Ein Foto aus
  einer Handykamera hat 3–5 MB; eine Liste mit fünfzig Zeilen überträgt
  fünfzig davon, um Briefmarken daraus zu machen.

  Neu gibt es verkleinerte Fassungen in zwei Größen, erzeugt beim ersten
  Abruf und danach wiederverwendet. Betroffen sind Galeriekachel,
  Medientabelle, Verwaltungsliste, Katalogkarte und das Hero-Bild. **Die
  Lightbox zeigt weiterhin das Original** — sonst hätte die Verbesserung die
  Großansicht verschlechtert.

  **Der Betreiber entscheidet**, unter Systemeinstellungen →
  „Vorschaubilder für Pferdefotos". Vorgabe ist **aus**: Ein Update darf das
  Verhalten eines Bestands nicht ändern. Ohne den Schalter liefert dieselbe
  Adresse Byte für Byte dasselbe wie vorher.

  **Und es braucht die PHP-Erweiterung `gd`.** Die ist im offiziellen
  Docker-Image bewusst nicht enthalten — ein Bilddecoder liest fremde
  Binärdaten und ist damit zusätzliche Angriffsfläche. Fehlt sie, ist der
  Schalter sichtbar, aber gesperrt, und nennt den Grund. Wer die
  Vorschaubilder will, ergänzt `gd` im eigenen Image.

  Die Auslieferung geht durch **dieselbe Route mit denselben Prüfungen** wie
  das Original: Die Verkleinerung passiert erst *nach* Sichtbarkeits-,
  Rechte- und Referer-Prüfung. Eine Vorschau eines unveröffentlichten Pferds
  ist genauso wenig abrufbar wie dessen Original. Gelöschte Medien nehmen
  ihre Vorschaubilder mit.

  Jeder Fehlschlag endet beim Original — kein Bild, das nicht dekodierbar
  ist, kein Foto, das kleiner wäre als seine Vorschau, und keine Datei, deren
  Aufbau das Speicherlimit sprengen würde (Schranke bei 50 Megapixeln).

### Behoben

- **Eine Bildanfrage löschte die Sprachwahl des Besuchers** (#378,
  Nebenbefund).

  Die Bild-Kurzschlüsse in `public/index.php` überspringen den
  Plugin-Bootstrap absichtlich — sie holen einen Byte-Strom aus und laden
  dafür keine Addons. Seit #344 liegen aber zehn der zwölf Sprachen **in**
  Addons; auf diesem Weg kannte der Kern nur Deutsch und Englisch.

  Die Auswahlregel hielt jede Addon-Sprache deshalb für **deaktiviert** und
  entfernte die Wahl aus der Sitzung. Praktisch heißt das: Ein Besucher auf
  Niederländisch, dessen Browser ein einziges Pferdefoto nachlädt, sah die
  nächste Seite auf Deutsch. Betroffen war jeder außer `de`/`en`, es traf
  beide Kurzschlüsse, und der Grund war nirgends sichtbar.

  Die Bereinigung greift jetzt nur, wenn der vollständige Sprachbestand
  feststeht — `PluginManager::boot()` sagt das. **„Unbekannt" ist nicht
  „deaktiviert":** Auf einem bootstrap-freien Weg gilt der Rückfall nur für
  diesen einen Request. Eine wirklich abgeschaltete Sprache wird weiterhin
  aus der Sitzung geräumt (#198), nur eben dort, wo man das entscheiden kann.

### Neu

- **Das Geburtsdatum sagt jetzt, wie genau es gemeint ist** (#379).
  Neue Spalte `horses.birth_date_precision` (`day` | `year`, Vorgabe `day`),
  **SCHEMA_VERSION 18**.

  Der Anlass: `birth_date` trug im Altbestand bei **887 von 1885** Pferden den
  **1. Januar** — nicht als Geburtstag, sondern als Platzhalter für ein bloß
  bekanntes Jahr. Die Monatsverteilung schließt einen Zufall aus (888 im
  Januar gegen 11 im Februar; Fjordpferde fohlen im Frühjahr). Die
  Detailseite zeigte trotzdem „01.01.1976", wo „1976" die ehrliche Aussage
  wäre.

  **Es ist kein Datenfehler.** Der Platzhalter steckt schon in der
  Migrationsquelle, und die Crawler-Belege von rimondo und haststam tragen ihn
  selbst. Das Datum bleibt deshalb gespeichert — wer es leert, holt es sich
  beim nächsten Abgleich zurück und verliert nebenbei die Pferde, die
  wirklich am 1. Januar geboren sind. Geändert hat sich, was daraus gemacht
  wird.

  Wirksam an vier Stellen: öffentliche Detailseite (zeigt dann Geburts**jahr**
  statt Datum, samt Beschriftung), Admin-Formular (neues Auswahlfeld),
  CSV-Import (Spalte `birth_date_precision`, Werte `tag`/`jahr` oder
  `day`/`year`) und **JSON-API** (neues Feld `birth_date_precision` — ohne das
  reproduzierte jeder Konsument denselben Fehler).

  **Auch der Datumsbereichsfilter überspringt jetzt jahresgenaue Zeilen.** Das
  ist keine Feinheit: `birth_date_from`/`birth_date_to` sind über den
  öffentlichen Katalog erreichbar, das Eingabefeld gibt es nur im
  Adminbereich. Eine Abfrage vom 01.01.1976 bis zum 01.01.1976 lieferte sonst
  exakt die Platzhalter und sähe aus wie eine Aussage über Neujahrsgeburten.
  Wer jahrgenau sucht, nimmt `birth_year_from`/`birth_year_to`.

  **Es gibt kein Backfill, und das ist Absicht.** Welche 1.-Januar-Zeile ein
  Platzhalter ist und welche eine echte Neujahrsgeburt, kann nur die jeweilige
  Instanz entscheiden — eine Migration, die das rät, kennzeichnet echte
  Neujahrsgeburten falsch, unumkehrbar und ohne dass es jemandem auffiele.
  Vorgabe `day` heißt: **Ein Bestand sieht nach dem Update aus wie vorher.**
  Die Pflege ist eine bewusste Entscheidung je Datensatz.

  **Für Addon-Autoren:** Wer `birth_date` ausgibt, prüft `birth_date_precision`
  — sonst behauptet das Addon einen Tag, den keine Quelle hergibt.

### Entfernt

- **Das Feld „Mitgliedsstatus beim Verband" ist raus** (#349).

  Der Kern **zeigt es nicht mehr an**, **nimmt es nicht mehr entgegen** und
  **sucht nicht mehr darin**. Betroffen sind die öffentliche Kontaktseite, die
  Personenzeile der Pferdeseite, das Kontaktformular, die Freitextsuche, der
  Filter `q_membership` und die Spaltenliste des Hook-Payloads
  `horse.detail_sections`.

  Der Grund ist doppelt. Fachlich: Die Mitgliedschaft wird nicht mehr im
  Verzeichnis geführt — ein Feld, das dieselbe Aussage von Hand nachpflegt,
  wäre ab dem ersten Tag falsch. Und inhaltlich: Es war **Freitext ohne
  Vokabular** („z. B. Mitglied / Nichtmitglied NO"), nicht auswertbar, nicht
  zuverlässig gepflegt — und trotzdem **bedingungslos öffentlich**. „X ist
  kein Mitglied" ist eine Aussage über einen Menschen.

  **Die Fähigkeit verschwindet nicht, sie wandert.** Das Addon
  `mitgliedsstatus` (Addons#132) führt die Angabe mit fester Werteliste statt
  Freitext und mit einer Freigabe **je Kontakt** (Vorgabe: nicht öffentlich).
  Es übernimmt die Bestandswerte bei der Installation und legt Wortlaute, die
  es nicht eindeutig abbilden kann, einem Menschen zur Entscheidung vor,
  statt zu raten — `Nichtmitglied NO` ist in diesem Bestand ein Länderkürzel.

  **Was ein Betreiber jetzt tun muss:** Wer die Werte behalten will,
  installiert `mitgliedsstatus`, **bevor** er auf die Version nach v0.9.0
  hebt. Die Spalte `contacts.membership_status` steht in diesem Release
  **noch** in der Datenbank — genau dafür: damit die Übernahme ihre
  Eingangsgröße vorfindet und niemand vor vollendete Tatsachen gestellt wird.
  Sie fällt im darauffolgenden Release. Bis dahin wird sie weiterhin von der
  DSGVO-Anonymisierung mitgenullt; was in der Tabelle steht, ist
  personenbezogen, ob es ausgegeben wird oder nicht.

  **Für Addon-Autoren:** `membership_status` ist aus dem Payload von
  `horse.detail_sections` verschwunden. Wer die Angabe braucht, holt sie beim
  Addon — dessen Freigabe je Kontakt wäre über den Payload nicht nachzubilden.
  Im Addons-Repo verliert `zucht-suche` denselben Filter und dieselbe Spalte.

  **Eine Stelle war zu entscheiden und ist entschieden:** Die Angabe stand
  auch inline im Personenblock der Pferdeseite. Dort kommt ein Addon nicht
  heran — `horse.detail_sections` hängt Abschnitte hinten an, innerhalb der
  Personenzeile gibt es keinen Erweiterungspunkt. Einen einzurichten hiesse,
  die Freigabe des Addons an einer zweiten Stelle nachbauen zu müssen. Die
  Angabe erscheint dort deshalb **nicht mehr**; wer sie sucht, findet sie auf
  der Kontaktseite.

### Geändert

- **Responsives Verhalten: benannte Umbruchpunkte, Tabellen mit Bildlauf,
  Trefferflächen** (#345).

  Die Prüfung fand im Kern **zwei** echte Umbruchpunkte (700 px und 768 px),
  **17 Views mit Tabellen, davon 4 mit `overflow-x`**, und Layout überwiegend
  im `style`-Attribut — allein `admin_horse_form.php` mit 113 Vorkommen.

  Der eigentliche Befund ist der letzte Punkt: **Ein Inline-Style kann keine
  Media Query tragen.** Was dort steht, gilt auf jeder Bildschirmbreite gleich
  — es fehlten also nicht nur Umbruchpunkte, sondern die Stelle, an der sie
  hätten wirken können.

  Neu: ein benannter Satz Umbruchpunkte (480 / 768 / 1024 px) an einer Stelle,
  dazu die Hilfsklassen `.tabelle-scroll`, `.raster`, `.raster-eng` und
  `.aktionen`. **Jede** Tabelle im Kern hat jetzt einen waagerechten Bildlauf,
  kein Raster zählt mehr feste Spalten, und Bedienelemente sind unterhalb von
  480 px mindestens 44 px hoch.

  **Damit es eine Regel bleibt und keine Momentaufnahme:**
  `tests/Unit/Views/ResponsiveLintTest.php` hält die beiden Fälle fest, die
  erfahrungsgemäss brechen, und die PR-Prüfliste hat eine Zeile dazu. Der
  vorgefundene Zustand ist nicht durch eine falsche Entscheidung entstanden,
  sondern dadurch, dass niemand beim Hinzufügen der siebzehnten Tabelle an die
  erste dachte.

## [0.9.0-beta.4] – 2026-08-22

Drittes Beta der 0.9er-Linie: **Galerie im Kern** (#339) und **Sprachen als
Addons** (#344). Beides sind Bruchstellen mit Wirkung auf bestehende
Installationen — die Kästen unten lesen, bevor eingespielt wird.

> Der passende Addons-Release ist `v0.9.0-beta.4`: Er enthält die zehn
> Sprach-Addons und **nicht mehr** das Addon `galerie`.

### Neu

- **Zehn der zwölf Sprachen sind jetzt Addons** (#344). Im Kern bleiben
  **Deutsch** (Quellsprache) und **Englisch**; `cs`, `da`, `fi`, `fr`, `it`,
  `lb`, `nb`, `nl`, `pl` und `sv` wandern in je ein Addon `sprache-<code>`.

  Der Grund ist Pflegbarkeit, nicht Platz: Zwölf vollständige Sprachdateien
  mit je über dreihundert Schlüsseln machten **jeden neuen Text im Kern zu
  einer Übersetzungsaufgabe in elf Fremdsprachen**, bevor die Testsuite grün
  wurde.

  Neu im Kern ist der Erweiterungspunkt dafür: Ein Addon mit
  `lang/core/<code>.php` meldet eine Sprache für die Kern-Domäne an —
  Konvention statt Manifest-Pflicht, wie beim `lang/`-Verzeichnis für die
  eigenen Texte eines Addons. Den **Anzeigenamen liefert der Kern**, sonst
  stünde im Umschalter einmal „Nederlands" und einmal „Niederländisch". Was
  im Kern liegt, lässt sich von einem Addon nicht überschreiben.

### ⚠️ Wer nicht auf Deutsch oder Englisch läuft, braucht ein Addon

Nach dem Update ist die eingestellte Sprache nur noch wählbar, wenn das
passende Sprach-Addon installiert ist. **Stumm passiert das nicht:** Der
Umschalter bietet keine Sprache mehr an, die auf Deutsch zurückfiele, und der
Adminbereich sagt es — auf dem **Dashboard** und in den Systemeinstellungen,
mit Namen und dem Slug des fehlenden Addons. Dort steht auch je Sprache die
Abdeckung („nl: 287 von 302 Schlüsseln"), damit eine Übersetzung nicht
unbemerkt verrottet.

### Neu

- **Die Foto-/Video-Galerie ist Kernmodul** (#339). Bis v0.8 hatte `horses`
  genau ein `image_url`, und das Addon `galerie` brachte eine zweite Ablage
  für dasselbe mit: Ein Redakteur pflegte Fotos zu demselben Pferd an zwei
  Stellen im selben Formular — oben das Kernfeld, darunter die Galerie. Zwei
  Uploads, zwei Ablagen, zwei Ausliefer-Wege, zwei Vorstellungen davon, welches
  Bild das Hauptbild ist.

  Jetzt: mehrere Medien je Pferd mit Reihenfolge und Bildunterschrift, **ein
  ausgezeichnetes Hauptbild**, gepflegt direkt am Pferd. Ausgeliefert wird
  ausschliesslich über `/media/horse-media` — dieselben Sichtbarkeitsregeln wie
  für das Hauptbild, also auch `is_published`.

  `horses.image_url` **bleibt** und trägt weiterhin das Hauptbild, gefüllt aus
  der Galerie. Damit bleiben Katalogkarte, Admin-Liste, Startseite, JSON-API und
  die Addons `merkliste`, `qr-code` und `verkaufsboerse` unverändert gültig.

### ⚠️ Das Addon `galerie` wird beim Update entfernt

Beim Sprung auf diese Fassung wird es **deaktiviert und sein Verzeichnis
gelöscht**. Die Daten bleiben: Der Migrationsschritt `339_galerie_uebernahme`
holt Zeilen und Dateien vorher in den Kern, idempotent, und überspringt
Einträge, deren Datei fehlt — mit Meldung, nicht schweigend.

Dabei kam heraus, dass die dafür vorgesehene Mechanik gar nicht existierte:
`UpdateService::ABGELOESTE_ADDONS` stand seit v0.8 im Code, war ausführlich
kommentiert (»sie ist gebaut, dokumentiert und geprüft«) und wurde **nirgends
gelesen**. Jetzt gibt es sie wirklich, mit zwei Tests.

### Geändert

- Das Bearbeitungsformular eines Pferdes hat **kein eigenes Foto-Feld mehr** —
  der Medien-Abschnitt darunter übernimmt. Beim *Anlegen* bleibt es (das Pferd
  gibt es noch nicht) und wird zum Hauptbild.
- Nebenbefund: „Vorhandenes Foto entfernen" löschte die Datei unter
  `public/` + `image_url` — also im Webroot, wo seit #366 keine Pferdefotos mehr
  liegen. Die Spalte wurde geleert, die Datei blieb stehen. Der Zweig ist mit
  dem Feld entfallen.
- **`/admin/updates/run` prüft das Pflicht-Backup, bevor es die Release-Liste
  holt.** `performUpdate()` prüfte es immer schon als Erstes — im Controller
  lief die Release-Abfrage aber davor, und die geht ins Netz. Eine Installation
  ohne eingerichtetes Backup holte damit erst die Liste von GitHub, um danach
  an einer Bedingung zu scheitern, die ohne jeden Netzzugriff feststeht.

  Das ist **keine** Korrektur einer falschen Meldung: Antwortet GitHub nicht,
  *ist* die Release-Prüfung fehlgeschlagen, und „Release-Prüfung
  fehlgeschlagen" war zutreffend — es betrifft nur etwas anderes als das
  Backupziel. Gemeldet wird aber nur die zuerst gescheiterte Bedingung, und
  dafür ist das Backup die nützlichere: Sie hängt allein an der eigenen
  Konfiguration.

  Mitgenommen: Die Reihenfolge innerhalb von `performUpdate()` war bis dahin
  **nicht geprüft**. Der vorhandene Test veröffentlichte ein Release, also kam
  auch ohne den frühen Wächter am Ende `BackupService::run()` mit einer
  Meldung, in der ebenfalls „Backup" steht — er wäre grün geblieben, wenn der
  Wächter ersatzlos verschwände. Jetzt zeigt die Release-Quelle im Test ins
  Leere, und der Unterschied wird sichtbar.
- **Video-Links: nur YouTube und Vimeo, nur `https`.** Der erste Wurf des
  Kernmoduls prüfte nur das Schema — das Addon hatte längst eine Host-Allowlist
  und baute die URL aus den geprüften Teilen **neu**, statt die Eingabe
  durchzureichen. Eine Kern-Fassung, die schwächer prüft als das Addon, das sie
  ersetzt, ist der unangenehmste Fall beim Übernehmen: Die Oberfläche sieht
  gleich aus, und es fällt niemandem auf. Prüfung und Tests sind übernommen.
- `SCHEMA_VERSION` 16 → 17: Tabelle `horse_media`.

## [0.9.0-beta.3] – 2026-08-22

Ein reines Zwischen-Beta: **kein sichtbares neues Verhalten**. Es macht nur
den Weg frei für
[Addons#131](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/131)
(Mitglieder als Benutzer anlegen) — ein Addon kann eine Kern-Fassung nur
voraussetzen, die es gibt.

Der passende Addons-Release ist `v0.9.0-beta.2`; er gilt unverändert weiter
(`core_supported_max: "0.9"`).

### Geändert

- **Ein Benutzerkonto entsteht jetzt an genau einer Stelle** (#384):
  `App\Service\UserProvisioning`. Bis dahin steckte der Vorgang in
  `UserController::store()` — verwoben mit dem Formular, also nicht
  wiederverwendbar. Wer von woanders ein Konto anlegen wollte, musste ihn
  nachbauen und dabei jede einzelne Vorgabe treffen: `must_change_password`,
  die Adresspflicht nach Rechten, das `@`-Verbot im Benutzernamen, die
  reservierten Namen, die Filterung nicht zuweisbarer Gruppen, den
  Audit-Eintrag. Jede davon ist einzeln begründet und einzeln zu übersehen.

  Kein neues Verhalten: `store()` ist der erste Aufrufer und behält, was
  wirklich zum Formular gehört. Der Anlass ist
  [Addons#131](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/131).

## [0.9.0-beta.2] – 2026-08-21

Zweites Beta der 0.9er-Linie: der **Anmelde-Block** des Meilensteins. Es
fehlen noch #339 (Galerie im Kern), #344 (Sprach-Addons), #345 und #349.

> Der passende Addons-Release ist `v0.9.0-beta.2`. An der
> Kompatibilitätslinie ändert sich nichts (`core_supported_max: "0.9"`).

### ⚠️ Bruchstelle: das Anmeldeformular

Das Feld des Anmeldeformulars heisst nicht mehr `email`, sondern `kennung`, und
es ist kein `type="email"` mehr. Wer das Formular automatisiert bedient (eigene
Skripte, Monitoring-Checks), muss den Feldnamen anpassen. Für Menschen ändert
sich nichts ausser der Beschriftung.

### Neu

- **Anmeldung mit dem Benutzernamen oder der E-Mail-Adresse** (#348). Beides
  führt zum selben Konto; welches gemeint ist, entscheidet die Datenlage und
  nicht eine Weiche am `@`. Trifft eine Eingabe wegen eines Bestandsnamens
  **zwei** Konten, wird sie abgelehnt statt geraten — die Migration meldet
  solche Paare beim Update, damit sie auffallen, bevor jemand vor der Tür
  steht.

- **Die E-Mail-Adresse ist keine Pflichtangabe mehr** (#348) — für Konten
  **ohne** Bearbeitungs- oder Veröffentlichungsrechte. Genau dafür ist es
  gedacht: Verbandsmitglieder mit Einblick, Praktikanten, ein gemeinsames Konto
  für die Geschäftsstelle. Für die heute eine Adresse zu erfinden, ist der
  schlechteste aller Wege — sie ist entweder falsch oder gehört jemand anderem.

  Die Regel greift an **zwei** Stellen, nicht nur beim Anlegen: Auch die
  **Rechtevergabe** an eine Gruppe wird abgelehnt, wenn Mitglieder ohne Adresse
  darin sind, und nennt sie beim Namen. Ohne das wäre die Regel Zierde — eine
  Gruppe bekommt später ein Bearbeitungsrecht, und alle ihre Mitglieder haben
  eines.

- **Zweiter Faktor per E-Mail** (#354), als Wahlmöglichkeit neben TOTP.
  Sechsstelliger Einmalcode, zehn Minuten gültig, fünf Versuche, danach
  verbraucht. Einzurichten unter `/profil` — mit einem Probecode, der einmal
  richtig eingegeben werden muss: Eine falsch eingetragene Adresse sperrte das
  Konto sonst in genau dem Moment aus, in dem der Faktor scharf wird.

  **Er ist der schwächste der gängigen zweiten Faktoren** — wer das Postfach
  hat, hat den Faktor. Das steht so auf der Seite, und **für Administratoren
  ist er gesperrt**. Wird ein Konto später Administrator, verlangt die
  Anmeldung zusätzlich TOTP.

### Geändert

- **Der Anmelde-Zähler hängt am Konto, nicht an der Schreibweise.** Sonst hätte
  ein Angreifer seit #348 gegen dasselbe Konto zwei Töpfe: fünf Versuche über
  den Benutzernamen, fünf über die Adresse.

- **`RateLimiter` faltet Bezeichner mehrbyte-fähig.** Das bisherige
  `strtolower()` liess „MÜLLER" stehen, während die Datenbank es als „müller"
  fand — zwei Zähler für ein Konto. Betraf auch Adressen mit Umlauten und galt
  damit schon vor #348.

- **Der Admin-Reset der Zwei-Faktor-Anmeldung räumt jetzt *alle* Faktoren ab**,
  nicht nur TOTP. Ein übrig gebliebener Mailcode-Faktor liesse den Benutzer
  genau davor stehen, wovon der Reset ihn befreien soll.

- **Backup-Codes lassen sich mit jedem zweiten Faktor neu erzeugen**, nicht nur
  mit TOTP. Ein Konto, dessen einziger Faktor der Mailcode ist, käme sonst nie
  wieder an frische — und wäre nach dem letzten verbrauchten ausgesperrt,
  sobald einmal keine Mail ankommt.

- **Die Benutzerliste nennt das Verfahren beim Namen** (App/Mailcode) statt nur
  „Aktiv". Der Unterschied in der Stärke gehört sichtbar dorthin, wo jemand die
  Konten durchsieht.

- `SCHEMA_VERSION` 15 → 16: `users.email_2fa_enabled`, Tabelle
  `email_2fa_codes`.

### Aus der Codeprüfung dieser Runde

Vier Befunde einer adversarischen Durchsicht des eigenen Standes, alle vor dem
Merge behoben und je mit einer Gegenprobe belegt (Schutz raus → Test rot →
Schutz zurück):

- **Der Mailcode liess sich über die TOTP-Einrichtung umgehen.** `/2fa/setup`
  und `/2fa/enable` fragten nur `totp_enabled` ab — für ein Konto, dessen
  einziger Faktor der Mailcode ist, war die Step-up-Schranke aus #112 damit
  wirkungslos. Wer nur das Passwort kannte, holte sich dort ein frisches
  Secret und war angemeldet, mit den Backup-Codes des Opfers überschrieben.
  Beide Stellen fragen jetzt nach **jedem** Faktor; damit ein Mailcode-Konto
  trotzdem eine App nachrüsten kann, lässt sich der Step-up auch mit dem
  Mailcode führen.
- **Der Papierkorb war der dritte, unbewachte Zustandsübergang.** „Konto
  löschen → Gruppe Bearbeitungsrecht geben → Konto zurückholen" ergab ein
  aktives Konto mit Schreibrecht und ohne Adresse. Die Wiederherstellung
  prüft jetzt selbst.
- **`read` galt fälschlich als Schreibrecht.** Der Kern legt für jede
  Plugin-Zusatzfunktion `feature_<key>`/`read` an — eine reine Leseaktion. Die
  Adressregel kannte nur `view` und hätte damit in jeder Installation mit
  Addons genau den Fall abgelehnt, für den #348 gebaut wurde.
- **Ein Adresswechsel durch den Admin verwarf offene Mailcodes nicht.** Der
  Code im alten Postfach blieb zehn Minuten gültig.

## [0.9.0-beta.1] – 2026-08-21

Erstes Beta der 0.9er-Linie: der **Konten-Block** des Meilensteins „Konten,
Anmeldung, Responsives". Die übrigen Punkte (#348 Anmeldung über den
Benutzernamen, #354 zweiter Faktor per E-Mail, #339 Galerie im Kern, #344
Sprach-Addons, #345/#349) folgen in den nächsten Betas.

> **Alle Addons brauchen die Linie 0.9.** Ein Addon mit
> `core_supported_max: "0.8"` ist auf diesem Kern fail-closed unsichtbar — das
> ist die Kompatibilitätsmechanik, kein Fehler. Der passende Addons-Release ist
> `v0.9.0-beta.1`.

### ⚠️ Bruchstelle: API-Schlüssel

**Bestandsschlüssel laufen mit dem Update ab** (#340), ohne Übergangsfrist.
Laufende Anbindungen brechen ab, bis unter `/api-keys` ein neuer Schlüssel
ausgestellt und eingetragen ist. Das ist Absicht: Ein Schlüssel unbekannten
Alters, der unbegrenzt weiterläuft, ist genau der Zustand, den #340 beendet.

### Sicherheit

- **API-Schlüssel haben ein Pflicht-Ablaufdatum** (#340), höchstens zwei Jahre
  ab Ausstellung. Die Frist verlängert sich **nicht** durch Benutzung — sonst
  hielte gerade der vergessene, aber noch laufende Schlüssel sich selbst am
  Leben. Läuft einer in weniger als 30 Tagen ab, tragen die API-Antworten
  `X-Api-Key-Expires-In-Days`; danach antwortet die API mit demselben `401` wie
  auf einen unbekannten Schlüssel. Die Obergrenze ist serverseitig.

- **„Gesperrt" ist nicht mehr dasselbe wie „gelöscht"** (#358). Bis v0.8 war
  beides `users.deleted_at`; eine Sperre liess sich weder begründen noch
  gezielt aufheben. Jetzt `deactivated_at` mit eigenem Grund, geprüft an allen
  Türen — Login, Sitzung, die fünf 2FA-Zwischenschritte, SSO, API-Schlüssel,
  Digest- und Update-Empfänger.

  Dabei fielen **zwei Reset-Pfade** auf, die bis dahin **gar nicht** filterten,
  nicht einmal auf `deleted_at`: Ein Konto im Papierkorb konnte sich per Mail
  ein neues Passwort setzen lassen.

- **Konten ohne zweiten Faktor und ohne E-Mail werden nach 180 Tagen
  deaktiviert** (#358), nicht gelöscht. Täglich über `/cron/run`, Vorwarnung 14
  Tage vorher im Digest an die Administratoren — der Betroffene hat
  definitionsgemäss keine Adresse und ist nicht erreichbar. Zwei Schutzgurte:
  eine Karenz nach dem Update (sonst räumte der erste Lauf den Altbestand am
  selben Tag ab, bevor irgendwer die Vorwarnung sah) und das **letzte aktive
  Admin-Konto**, das nie deaktiviert wird.

### Neu

- **Profilseite `/profil`** (#357) für jeden angemeldeten Benutzer. Bis jetzt
  konnte niemand sein eigenes Passwort ändern — es blieb der Umweg über
  „Passwort vergessen" und eine Mail, und **Konten ohne Adresse hatten diesen
  Umweg nicht**. Dazu: Restzahl der Backup-Codes und Neuerzeugung (Passwort
  **und** TOTP), Adresse hinterlegen oder ändern mit Bestätigung, Verweis auf
  die API-Schlüssel.

  Der Passwortwechsel beendet **alle** Sitzungen des Kontos und widerruft alle
  API-Schlüssel — dasselbe wie der erzwungene Wechsel.

- **`users.email` ist optional** (Teil von #348, vorgezogen). Ohne das ist die
  180-Tage-Regel nicht prüfbar; sie handelt ja von Konten ohne Adresse.

### Migration

`SCHEMA_VERSION` 12 → 15. Läuft beim nächsten Seitenaufruf.

## [0.8.0] – 2026-08-21

Die stabile Fassung der 0.8er-Linie. Inhaltlich ist sie `0.8.0-beta.2` plus
die Befunde eines Code-Scans, der vor der Freigabe lief — die beiden
Vorabversionen bleiben unten dokumentiert.

### Sicherheit

- **Pferdefotos waren über den statischen Pfad weiterhin ohne
  Sichtbarkeitsprüfung abrufbar** (#366). Mit #262 kam
  `/media/horse-image` samt der Zusage, dass für Fotos dieselben Regeln
  gelten wie für die Detailseite. Die Dateien lagen aber weiter unter
  `public/uploads/horses/`, also **im Webroot**: `public/.htaccess` leitet nur
  bei `!-f` auf den Front Controller um, eine existierende Bilddatei erreicht
  ihn also nie. Wer den Dateinamen kannte — aus der API, aus einem
  Bestandslink, aus dem Bildindex einer Suchmaschine — bekam das Foto auch
  nach einer Depublikation weiter mit HTTP 200 ausgeliefert. Der Dateiname
  ändert sich dabei nicht.

  Die Ablage liegt jetzt unter `storage/horses/`, also außerhalb des
  Webroots — dasselbe, was das Addon `galerie` von Anfang an tut. Ein
  Migrationsschritt verschiebt vorhandene Dateien (kopieren, Inhalt
  vergleichen, erst dann die Quelle löschen); bis er durch ist, liefert die
  geprüfte Route sie weiter aus dem alten Verzeichnis. Zusätzlich sperrt ein
  `public/uploads/horses/.htaccess` den statischen Weg hart — auch für
  Instanzen, auf denen die Verschiebung nicht durchläuft.

  **Für Docker-Installationen:** `docker-compose.yml` bringt dafür ein neues
  Volume `horses_data` mit. Nach dem Image-Wechsel einmal
  `docker compose up -d` mit der neuen Datei fahren, **bevor** die Migration
  läuft — sonst landen die Fotos in einem Pfad ohne Volume.

- **`GET /api/horses` gab den rohen Speicherpfad als `image_url` aus**
  (#368). Alle Views des Kerns und die Addons waren auf
  `MediaUrl::horseImage()` umgestellt, die JSON-API nicht — ausgerechnet die
  Stelle, auf die die Begründungen in den Addons zeigen. Ein
  API-Schlüssel mit `horses.view` genügte, um für jedes veröffentlichte Pferd
  den Dateinamen einzusammeln; gültig bleiben musste er danach nicht.

  **Nicht abwärtskompatibel:** Das Feld liefert jetzt
  `/media/horse-image?id=42`. Der bisherige Wert war eine Adresse ohne
  Zugriffsprüfung.

### Behoben

- **Ein Update brach ab, wenn ein Release ein neues Verzeichnis in einem
  neuen Verzeichnis mitbrachte** (#365). Die Vorabprüfung meldete
  „Verzeichnis kann nicht angelegt werden", weil `is_writable()` für einen
  noch nicht existierenden Elternordner `false` liefert — das Update endete,
  bevor eine einzige Datei angefasst wurde, beim unbeaufsichtigten Lauf
  täglich erneut. Der Datei-Zweig kannte den Fall längst und fing ihn ab; der
  Verzeichnis-Zweig hatte denselben Wächter nicht.

- **Die Referer-Regel in `public/uploads/.htaccess` wirkte invers** (#367).
  mod_rewrite ersetzt `%{HTTP_HOST}` nur in der TestString-Hälfte einer
  `RewriteCond`, nicht im Muster — die Bedingung traf deshalb nie, und die
  negierte Fassung galt für **jeden** nicht leeren Referer. Abrufe von der
  eigenen Seite bekamen 403, während der einzige Fall, den die Regel bewusst
  durchlassen wollte, ungeprüft durchlief. Der Block ist mit #366 ersatzlos
  entfallen.

- **Das Platzhaltermuster `nn` schloss echte Kontakte aus der
  Dublettensuche aus** (#370). Geprüft wurde per `str_contains()`, also auf
  Teilstring: Zimmermann, Hermann, Bachmann, Johanna, Sonnenhof — im
  deutschsprachigen Zuchtwesen ein erheblicher Teil des Bestands — flogen aus
  dem Kandidatenfeld, und ihre Dubletten erschienen nirgends. Die Seite
  meldete „nichts gefunden". Verglichen wird jetzt wortweise, und die Zahl
  der übersprungenen Platzhalter steht auf der Seite.

- **Die Addon-Deinstallation war nicht erreichbar** (#373). Controller,
  Ansicht und Datenregister waren gebaut und geprüft, die beiden Routen in
  `public/index.php` fehlten: `GET` wie `POST` auf
  `/admin/plugins/uninstall` ergaben 404. Der einzige Weg im Kern, Addon-
  Nutzdaten auf Knopfdruck zu entfernen, war tot ausgeliefert. Die Routen
  sind nachgetragen, und die Addon-Verwaltung verlinkt sie jetzt auch.

- **`?note[]=x` an `/admin/matches/label` löste einen TypeError aus**
  (#376). Ein Nicht-String gilt jetzt als „keine Notiz".

### Geschwindigkeit

- **Die Kontakt-Dublettensuche rechnete bei jedem Seitenaufruf neu** (#369).
  Sie ist ein Kreuzprodukt: 800 Kontakte sind 319.600 Paare. Je Paar liefen
  acht Normalisierungen mit je zwei `preg_replace` — derselbe Name wurde rund
  800-mal neu normalisiert, in Summe über 2,5 Mio. Aufrufe. Gemessen kostete
  ein Aufruf von `/admin/matches` dadurch rund **4,3 s**, und zwar auch beim
  Blättern durch die Pferde-Vorschläge darüber.

  Drei Änderungen: Die Normalisierung läuft einmal je Kontakt. Ein
  **beweisbar verlustfreier** Vorfilter überspringt `similar_text()` für
  Paare, die die Schwelle rechnerisch nicht mehr erreichen können
  (`similar_text` kann höchstens `2*min(len)/(lenA+lenB)` liefern). Und das
  Ergebnis liegt in einem Zwischenspeicher, dessen Fingerabdruck über die
  **Inhalte** von `contacts` und `match_labels` gebildet wird — nicht über
  Zeitstempel, die nur sekundengenau sind und zwei Änderungen derselben
  Sekunde nicht auseinanderhalten könnten.

  Ergebnis: 1,3 s kalt, 0,001 s warm.

  Das im Befund vorgeschlagene Blocking über Anfangsbuchstaben und SOUNDEX
  wurde **nicht** umgesetzt: Es setzt mindestens 88 % Namensähnlichkeit
  voraus, was nur ohne Ort-Stützung gilt — mit Ort, PLZ und Land genügen rund
  46 %, und dort hätte es echte Dubletten verschluckt. Ein Test hält das
  gegen die vollständige Bewertung fest.

- **Der Addon-Suchfilter lief als `FIND_IN_SET` über eine ungedeckelte
  ID-Liste** (#371). Das ist nicht sargable: Der Primärschlüssel blieb
  ungenutzt, und für jede Kandidatenzeile wurde die komplette Zeichenkette
  tokenisiert. Jetzt steht dort eine echte `IN`-Liste, deren Platzhalterzahl
  sich allein aus der Array-Länge ergibt — das Sicherheitsversprechen der
  Suchklassen (kein Anfragewert gerät je in einen SQL-String) hält damit
  weiterhin, durchgesetzt über einen eigenen Typ, den der Signatur-Wächter
  in `HorseSearchSqlSafetyTest` zulässt.

- **Die öffentliche Kontaktseite las die Deckstations-Pferde per `OR`/`EXISTS`
  ohne Obergrenze** (#372). Das `OR` zwischen Spaltenvergleich und
  korrelierter Unterabfrage macht beide Indizes unbrauchbar — jeder Aufruf
  von `/kontakt?id=…` kostete einen Durchlauf über alle Pferde, und die Seite
  ist öffentlich und von jeder Pferdeseite verlinkt, wird also auch von
  Crawlern durchlaufen. Jetzt eine `UNION` (zwei Index-Zugriffe, entdoppelt
  zugleich) mit einer Obergrenze von 200 Zeilen je Liste; wird gekürzt, sagt
  die Seite es.

### Tests

- Vorher ungeprüft, jetzt festgenagelt: die Verweigerung der
  Massen-Veröffentlichung von Kontakten ohne `contacts.publish` (#374), die
  serverseitige Update-Sperre am **Endpunkt** statt nur als Funktion (#375),
  die art-abhängige Rechteprüfung von `/admin/matches/label` (#376) und der
  gesamte Deinstallationspfad inklusive `DROP TABLE` (#373).

- `ContactSuggestionFinder` hatte keinen einzigen Test — jetzt gibt es einen,
  der die Bewertung gegen ein Orakel ohne Vorfilter hält.

### Migration

`SCHEMA_VERSION` 11 → 12. Der Schritt verschiebt die Pferdefotos aus dem
Webroot; er ist markergeschützt und wiederholt sich nicht. Bleibt eine Datei
liegen (Rechte), wird **kein** Marker gesetzt: Sie wird weiter ausgeliefert,
ist statisch gesperrt, und der nächste Lauf nimmt sie sich erneut vor.

## [0.8.0-beta.2] – 2026-08-20

Die Update-Automatik sagt jetzt die Wahrheit — und hält an genau der einen
Stelle an, an der sie es soll.

### Der Grundsatz

**Updates laufen automatisch, so wie es die beiden Einstellungen vorgeben:**
der Kanal (stabil / beta) bestimmt, welche Releases überhaupt in Frage kommen,
die Reichweite (nur Patch-Versionen der laufenden Linie / jede neue Version)
bestimmt, was davon unbeaufsichtigt eingespielt wird.

**Aufsicht braucht genau ein Fall:** ein aktives Addon, das die neue Version
nicht unterstützt und für das auch im Addon-Store keine passende Fassung
liegt. Dann verschwindet eine Funktion, und niemand kann sie zurückholen.

Ausdrücklich **nicht** das Kriterium ist der Versionssprung. Ein Wechsel auf
eine neue Linie, für den passende Addon-Fassungen bereitliegen, ist
unproblematisch — die Addon-Phase zieht sie nach dem Kern von selbst mit.

### Behoben

- **Der unbeaufsichtigte Lauf prüfte keinen Addon-Zustand** (#362). Er sah
  ausschließlich die Versionslinie an. Dass ein Minor-Sprung mit der Vorgabe
  `patch_only` trotzdem ausblieb, war ein **Nebeneffekt** und keine
  Zusicherung: Es galt nur, weil `core_supported_max` zufällig ebenfalls auf
  Major.Minor läuft. Wer die Reichweite auf `any` stellte, hatte gar keinen
  Schutz — der Kern wurde getauscht, und alle Addons der alten Linie waren
  danach fail-closed unsichtbar.

  Genau dieser Zustand bestand nach v0.8.0-beta.1: Kern-Release draußen,
  Addons-Release der Linie 0.8 noch nicht.

- **Ein einzelner Klick konnte Addons ersatzlos abschalten** (#364). Der
  manuelle Knopf spielte jede Version mit einem gewöhnlichen
  Bestätigungsdialog ein — auch dann, wenn Addons dabei ihre Funktion
  verloren. Ein Dialog wird mit „OK" beantwortet, ohne gelesen zu werden; das
  ist seine Funktion im Alltag. Wo eine Funktion ersatzlos verschwindet, ist
  das zu wenig Reibung.

  Jetzt verlangt der Knopf in **genau diesem Fall**, dass die Zielversion
  abgetippt wird — dasselbe Muster wie beim Löschen von Addon-Daten (#338).
  Blockiert wird nicht: Der manuelle Weg ist gerade der Ausweg, den die
  Automatik verweigert. Durchgesetzt wird das **serverseitig**; das
  Eingabefeld macht die Hürde nur sichtbar.

- **Die Update-Seite sagte nicht, ob eine Version automatisch eingespielt
  wird** (#364). Nebeneinander standen „Nur Patch-Versionen der laufenden
  Linie" und „📦 Neue Version verfügbar: 0.8.0-beta.1" — und nichts verband
  die beiden. Der naheliegende Schluss („die Automatik erledigt das") war
  falsch, und das Überspringen ist bewusst stumm. Der Betreiber wartete auf
  ein Update, das nie kam.

  Die Version wird weiterhin **angezeigt** — würde die Seite Versionen
  außerhalb der Reichweite verbergen, erführe niemand je, dass eine neue Linie
  existiert. Was fehlte, war der Satz dazu.

- **Dieselbe Lücke in der Benachrichtigungs-Mail** (#364). Sie schrieb
  „*sofern* die Version in den gewählten Rahmen fällt, wird sie beim nächsten
  täglichen Lauf eingespielt" — eine Bedingung, die der Leser nicht auflösen
  kann. Jetzt steht dort das Ergebnis.

- **Die Einwände eines Addons gegen eine Veröffentlichung sah niemand**
  (#335). `HorseController` legte sie in der Sitzung ab, und **keine View las
  sie**. Der Bearbeiter sah „gespeichert", das Pferd blieb unveröffentlicht,
  und der Grund stand nirgends. Ein Veto, dessen Grund niemand erfährt, ist
  von einem Fehler nicht zu unterscheiden.

- **Vier Hooks fehlten in der Dokumentation** — `horse.publish_blockers`,
  `horse.search_ids`, `home.sections_top` und `home.sections_bottom`. Sie
  waren in beta.1 gebaut, aber nirgends beschrieben. Dazu die Anmeldung
  eigener Captcha-Kontexte (`captchaContexts()`).

- **Der Doku-Satz zu `captcha.verify` war schädlich.** Er las sich wie ein
  Einzelaufruf; tatsächlich ist es eine **Filterkette**, durch die jedes
  installierte Anbieter-Addon läuft. Wer nicht zuständig ist, muss den
  hereingereichten Wert **unverändert** zurückgeben — gibt er `null` zurück,
  löscht er das Urteil des zuständigen Addons, das vor ihm lief.

### Neu

- Der Betreiber erfährt von einer zurückgestellten Version — **einmal je
  Zielversion**, und die Nachricht nennt den **Ausweg**, nicht nur die Sperre:
  Addon aktualisieren · deaktivieren (die Daten bleiben) · entfernen (mit
  Vorschau, wie viele Datensätze das kostet) · bewusst trotzdem einspielen.

  Eine Meldung, die eine Sperre beschreibt, ohne den Ausweg zu nennen, erzeugt
  genau den Zustand, den sie verhindern soll: Die Instanz aktualisiert sich
  nicht mehr, und niemand weiß, wie er das ändert.

  Sie ist bewusst **keine** Fehlschlag-Meldung — es ist nichts fehlgeschlagen.

- Die Update-Seite zeigt je betroffenem Addon, **ob** es Ersatz gibt: „passende
  Fassung liegt im Store und wird beim Update mitgezogen" gegen „im Store liegt
  keine passende Fassung". Nur das zweite hält auf.

## [0.8.0-beta.1] – 2026-08-20

**Breaking Change.** `persons` und `breeding_stations` sind eine Kontaktliste
geworden. Addons der Linie 0.7 sind nach dem Update **fail-closed unsichtbar**,
bis ein Addons-Release der Linie 0.8 installiert ist — das ist gewollt und
nicht behebbar, ohne den Schutz aufzugeben (`core_supported_max` vergleicht
Major.Minor).

**Vor dem Update sichern.** Der Umbau fasst jeden Kontakt und jede Zuordnung
an. Ein Rückweg ist gebaut und einmal gegangen (`database/rollback-336.php`),
aber er kostet alles, was nach dem Update entstanden ist.

### Geändert (Breaking)

- **Eine Kontaktliste statt zweier Tabellen** (#336). `persons` und
  `breeding_stations` werden `contacts`. Was ein Kontakt für ein bestimmtes
  Pferd *ist* — Züchter, Halter, Besitzer, Deckstation — steht seitdem
  ausschließlich an der Zuordnung, nicht mehr in der Wahl der Tabelle.

  Der Anlass ist keine Aufräumlust: Beim Bereinigen der Deckstationsdaten
  blieben **134 Freitexte** übrig, bei denen „Deckstation oder Person?" nicht
  beantwortbar war — und die Frage ist es auch nicht, weil ein Hof, den zwei
  Privatleute betreiben, beides ist. Sie verschwindet nicht durch eine bessere
  Heuristik, sondern dadurch, dass man sie nicht mehr stellen muss.

  **Was mit dem Datenschutz passiert.** Bis v0.7 schützte die Trennung selbst:
  Die öffentliche Personenseite wählte eine Positivliste von Spalten, die
  Stationsseite ein `SELECT *`. Ab v0.8 ist der Schutz ein Feld je Datensatz —
  deshalb gilt für **alle** Kontakte die strengere der beiden Regeln:
  `contact_public` und `is_published` haben die Vorgabe 0, und kein öffentlicher
  Pfad macht `SELECT *` auf `contacts`. Migrierte Deckstationen behalten ihren
  Bestandswert; eine Migration darf nichts wegnehmen, was vorher da war.

  **Rechte wandern als Schnittmenge, nicht als Vereinigung.** Wer nur
  `persons.view` *oder* nur `breeding_stations.view` hatte, hat `contacts.view`
  **nicht**. Die andere Richtung hätte Gruppen Zugriff auf personenbezogene
  Daten gegeben, den sie nie hatten. Die alten Zeilen liegen als JSON in
  `settings.migration_336_rechte_vorher` — ohne sie wäre der Rechte-Teil der
  einzige unumkehrbare Schritt.

  **Namensgleiche Kontakte werden NICHT automatisch zusammengeführt.** Das
  Issue skizziert es so; es wird bewusst anders gemacht. Zusammenführen ist
  nicht umkehrbar, verschiebt Pferdezuordnungen und senkt die Sichtbarkeit des
  Ergebnisses stillschweigend. Die Migration meldet die Fälle stattdessen und
  übergibt sie einem Menschen.

  **`horse_persons` behält ZWEI Steckplätze**, entgegen der Skizze im Issue.
  Eine Zuordnungszeile sagt zwei Dinge gleichzeitig — wer (in der Rolle aus
  `role`) und wo (an welcher Deckstation); das Formular rendert je Zeile beide
  Auswahlen, und `role` kennt nur `breeder|owner|keeper`. Sie zusammenzulegen
  hätte „Besitzer P, an Station S, von 2010 bis 2015" auf die Hälfte reduziert.
  Aus `person_id` wird `contact_id`, aus `breeding_station_id` wird
  `station_contact_id`; beide zeigen auf `contacts`.

- **`contact_id_map` bleibt dauerhaft** (#336). Keine Migrationshilfe, sondern
  Teil des Schemas. Addons speichern Verweise auf Kontakte, und mindestens
  eines tut das ohne Fremdschlüssel — `plugin_kontaktanfrage_optout` hält
  `(target_type, target_id)`. Person 5 und Station 5 gab es beide; ohne diese
  Tabelle zeigte jede gespeicherte Zeile auf einen falschen Kontakt, und beim
  Opt-out hieße das: Wer Kontaktanfragen abbestellt hat, ist wieder erreichbar,
  und jemand anderes ist stumm geschaltet.

- **Alte Adressen leiten dauerhaft um.** `/person?id=` und `/station?id=`
  antworten mit 301 auf `/kontakt?id=`, aufgelöst über `contact_id_map` — die
  Adressen stehen in Suchmaschinen. Eine unbekannte Kennung liefert 404 und
  wird **nicht** auf den Katalog umgeleitet: Eine tote Kennung darf nicht wie
  ein Treffer aussehen.

- **Hook-Namen.** Neu sind `contact.detail_sections`, `contact.edit_sections`,
  `contact.after_save` und `contact.deleted` (#347). Die alten Namen `person.*`
  und `station.*` feuern in v0.8 **zusätzlich** mit denselben Argumenten und
  entfallen in v0.9.0. Ein Addon, das beide alten Paare registriert hat,
  bekommt seit dem Zusammenlegen denselben Datensatz zweimal — das ist der
  Grund, die Aliasse nicht dauerhaft zu führen.

### Hinzugefügt

- **Addon-Daten lassen sich beim Deinstallieren entfernen** (#338).
  Deaktivieren und Deinstallieren sind ab jetzt zwei Dinge: Deaktivieren ist
  umkehrbar und lässt alles stehen, Deinstallieren fragt nach den Daten. Bis
  v0.7 verschwand ein Addon aus der Übersicht und liess alles liegen — darunter
  Kontaktanfragen mit Namen und E-Mail-Adressen, während der Betreiber annahm,
  er sei sie los.

  Ein Addon erklärt in seiner `plugin.json` unter `owns`, was ihm gehört
  (Tabellen, Verzeichnisse, Einstellungsschlüssel). Der Kern zählt vor dem
  Löschen zusammen, was tatsächlich verschwände — `1.284 Datensätze`, nicht
  `3 Tabellen` — und erst danach kommt die Frage. Was die Prüfungen nicht
  durchlassen (fremde Tabellen, Verzeichnisse ausserhalb der Installation,
  geschützte Orte), wird nicht gelöscht und ausdrücklich angezeigt.

- **Ein Suchendpunkt für Pferde im Adminbereich** (#341) samt
  wiederverwendbarem Suchfeld (`/js/horse-search.js`). Sieben Addons brachten je
  eine eigene Kopie mit; nur eine davon maskierte die SQL-Platzhalter `%` und
  `_`, und keine behandelte den Wettlauf zwischen zwei schnellen Anfragen.

- **Erweiterungspunkte auf der Startseite** (#356): `home.sections_top` und
  `home.sections_bottom`. Ausgerechnet die meistbesuchte Seite hatte bis v0.7
  keinen einzigen.

- **Veto gegen das Veröffentlichen** (#335): Der Filter
  `horse.publish_blockers` lässt ein Addon verhindern, dass ein widersprüchlicher
  Datensatz öffentlich wird — **ohne** das Speichern anzutasten. Wer seine
  halbfertige Eingabe nicht speichern kann, kommt nie an den Punkt, an dem er
  den Widerspruch auflöst. `horse.before_save` bleibt deshalb ein `doAction`.

- **Captcha-Kontexte sind anmeldbar** (#351). Bis v0.7 kannte `$context` nur
  `'dsgvo'`; die öffentlichen Formulare dieses Systems liegen aber überwiegend
  in Addons. Ein unbekannter Kontext schaltet den Schutz **nicht** ab, sondern
  erzwingt den eingebauten — ein Tippfehler macht ein Formular höchstens
  strenger, nie ungeschützter.

  Der Betreiber wählt den Anbieter unter *Systemeinstellungen* je Formular. Das
  ist mehr als Bequemlichkeit: Im DSGVO-Formular machen Betroffene ihre Rechte
  aus Art. 15/17 geltend, und ihre IP-Adresse dabei an einen Drittanbieter zu
  übertragen ist ausgerechnet dort kaum zu rechtfertigen — anderswo dagegen
  schon.

- **Ein schmaler Weg zum Protokoll für Addons** (#352):
  `App\Plugin\PluginAudit::log()`. Die Kategorie ist der Slug, der Slug wird
  geprüft (ein Addon kann nicht unter fremdem Namen protokollieren), und der
  Bezug ist ein eigenes Argument — „Dokument gelöscht" ohne Angabe, welches,
  hilft hinterher niemandem.

- **Der Datenbank-Export kann eine Tabellenauswahl** (#342).
  `DatabaseDumper::dumpTo()` nimmt optional eine Positivliste; `null` bleibt
  „alles", weil das automatische Backup genau das braucht. Grundlage für einen
  Export, der nicht länger zwangsläufig Passwort-Hashes, 2FA-Geheimnisse und
  API-Schlüssel mitnimmt.

- **Dubletten lassen sich entscheiden, nicht nur annehmen** (#355). Bis v0.7
  konnte man einen Vorschlag verknüpfen — die Aussage „das sind zwei
  verschiedene Pferde" wurde nirgends gespeichert. Also erschien dasselbe Paar
  bei jedem Aufruf wieder, und der E-Mail-Digest zählte es dauerhaft als offen;
  wer einmal geprüft und verworfen hatte, prüfte beim nächsten Mal erneut.

  Jetzt trägt jedes Paar eine dauerhafte Entscheidung (*zusammengeführt* ·
  *verschieden* · *unklar*) mit Urheber, Zeitpunkt und optionalem Beleg.
  „Verschieden" blendet dauerhaft aus — und ist **widerrufbar**, denn eine
  falsch gesetzte Trennung darf nicht endgültig sein. Ein Label ändert nichts
  am Bestand; Zusammenführen bleibt eine Einbahnstraße mit Vorschau.

  Neu ist auch die Vorschlagssuche **für Kontakte** — die gab es für Personen
  nie und für Deckstationen erst recht nicht. Bei der Bereinigung enthielten
  41 Deckstationen acht Dubletten, die von Hand gefunden werden mussten: Im
  Produkt gab es keine Stelle, die sie zeigt. Platzhalter wie
  „Nichtmitglied NO" nehmen bewusst **nicht** teil — sie unterscheiden sich nur
  im Länderkürzel, und jede Ähnlichkeitsmetrik hielte sie für denselben Kontakt.

- **Suchfelder, die es längst hätte geben müssen** (#346): Halter-Rolle,
  Stockmaß, Todesjahr, Geburtsdatum und Beschreibung. Die Spalten gab es im
  Bestand seit Langem, durchsuchen ließ sich nichts davon. Dazu ein
  Erweiterungspunkt für Addon-Filter (`horse.search_ids`) — bewusst als
  **ID-Liste**, nicht als SQL-Ausschnitt: Die ganze Bauart dieser Klassen
  beruht darauf, dass kein Anfragewert je in einen SQL-String gerät, und ein
  Addon, das SQL beisteuern darf, macht diese Zusicherung dauerhaft zunichte.

- **`HV_TEST_PORT`**: Framework- und Addon-Testsuite benutzten denselben
  Testserver-Port und brachen sich gegenseitig ab. Der Abbruch bei belegtem
  Port bleibt — ein Lauf gegen eine fremde Instanz ist kein Ergebnis —, aber es
  gibt jetzt einen Ausweg, der nicht „warte, bis der andere fertig ist" heisst.

- **`HV_TEST_DB_PREFIX`**: Zwei Integrationstests legen Wegwerf-Datenbanken mit
  festen Namen an (`hengst_…`). In der CI ist das folgenlos, auf einem
  gemeinsam genutzten Entwicklungshost scheitern damit alle Tests der Klasse an
  fehlenden Rechten — und der naheliegende Ausweg (dem Benutzer die Rechte
  geben) verändert die Umgebung für alle und muss hinterher zurückgenommen
  werden. Ohne die Variable bleibt alles wie bisher.

### Behoben

- **Ohne Kontaktfreigabe stand der Ort zweimal untereinander** auf der
  öffentlichen Kontaktseite — einmal als Verortung, einmal als vermeintliche
  Anschrift. Die PLZ fehlt ohne Freigabe, die Adresszeile bestand dann allein
  aus dem Ort.

- **`contacts` konnte sich nicht selbst heilen.** Vor #336 hatte jede Spalte
  von `persons` und `breeding_stations` ihren eigenen Migrationsschritt —
  deshalb fing eine Installation, der eine Spalte abhandengekommen war, sich
  beim nächsten Lauf wieder ein. Für die neue Tabelle fehlte das Gegenstück,
  und `CREATE TABLE IF NOT EXISTS` ergänzt keine fehlende Spalte.

### Nicht enthalten

- **Sprachen als Sprach-Addons** (#344) ist nach v0.9.0 gewandert. Ein halber
  Stand wäre dort kein Teilziel, sondern ein Rückschritt: „Sprache aus `lang/`
  entfernt" heißt ohne den Addon-Unterbau schlicht, dass es die Sprache nicht
  mehr gibt — und das träfe genau die Benutzer, die kein Deutsch und kein
  Englisch lesen. Der Kern behält in v0.8.0 alle dreizehn Sprachen.

- **Galerie als Kernmodul** (#339) und der daran hängende Addon-Umbau
  (Addons#116) sind nach v0.9.0 gewandert. Die Mechanik, mit der ein
  Kern-Update ein abgelöstes Addon entfernen darf, ist gebaut und dokumentiert;
  `UpdateService::ABGELOESTE_ADDONS` ist aber **leer**. Ein Eintrag ohne den
  Kern-Ersatz wäre kein halbes Feature, sondern ein Schaden — das Update
  entfernte das Addon, und die Betreiber stünden ganz ohne Galerie da.

## [0.7.2] – 2026-08-20

Vier Fehlerbehebungen ohne Schemaänderung. Addons der Linie 0.7 laufen
unverändert weiter (`core_supported_max` vergleicht Major.Minor).

### Behoben

- **Katalog: Seitenzahl und Seitenwechsler stapelten sich beim Nachladen**
  (#337). `public/js/catalog-filter.js` blendet die serverseitige
  Seiten-Navigation aus, sobald JavaScript übernimmt — aber nur beim Start und
  nach einem Filterwechsel, der das Grid *ersetzt*. Der Nachlade-Pfad hängt die
  Server-Teilansicht an, und `public_catalog_cards.php` rendert ihren eigenen
  `[data-catalog-pagination]`-Block mit. Mit jeder nachgeladenen Seite kam damit
  ein weiterer Seitenwechsler mitten in die Kartenliste („2 / 5", Karten,
  „3 / 5", …). Das `hidden` vom Start galt nur für den Knoten, der damals da
  war; die Absicht stand längst als Kommentar im Code, nur der Nachlade-Pfad
  setzte sie nicht um.

- **Katalog: Kacheln ohne Bild standen 60 px höher** (#350).
  `public_catalog_cards.php` gab dem Bildfall 180 px und dem Platzhalter mit
  dem 🐴 nur 120 px. Der Textteil einer bildlosen Kachel begann dadurch weiter
  oben als bei jeder Kachel mit Foto — unten glich sich der Knopf über `flex`
  wieder an, Überschrift und Datenzeilen dazwischen blieben versetzt. Der
  Platzhalter hat jetzt dieselbe Höhe; die Überlegung aus #263 (feste Höhe,
  damit beim Nachladen kein Layout-Sprung entsteht) gilt für ihn genauso.

- **„bis heute" bei gestorbenen Pferden** (#334). Ein offenes `until_year` in
  den Personen-/Stationszeilen heißt „läuft noch". Bei einem gestorbenen Pferd
  behauptete das eine laufende Aufstallung: Für ein 2017 verstorbenes Pferd
  stand dort „Halter / Deckstation (2009 - heute)". An die Stelle tritt jetzt
  das Todesjahr, wenn es bekannt ist, sonst „?" — geraten wird nichts.

  Dazu die fehlende **Prüfung beim Speichern**: Für Geburts- und Todesjahr gab
  es sie längst (`death_before_birth`), für die Abstammung ebenso — für die
  Zeiträume in `horse_persons` fehlte das Gegenstück, und im Bestand standen
  dadurch Halterzeiträume, die *nach* dem Todesjahr beginnen. Ein solcher
  Zeitraum wird nun mit `period_after_death` abgelehnt.

- **Telefonnummern sind `tel:`-Links** (#359). Öffentlich gezeigte Nummern
  waren reiner Text; auf dem Telefon ließ sich damit nicht wählen, ohne sie
  abzuschreiben. Die E-Mail-Adresse in derselben Tabelle ist längst ein
  `mailto:`-Link, die Website ein geprüfter externer Link — nur das Telefon
  blieb Text. Der neue Helfer `App\Helper\TelUrl` macht die Nummer für das
  `href` maschinenlesbar.

  **Eine Landesvorwahl wird dabei nicht erfunden**: Aus einer führenden `0` ein
  `+49` zu machen wäre geraten, und der Bestand enthält Deckstationen unter
  anderem in Dänemark und Norwegen. Die geklammerte Null der internationalen
  Schreibweise (`+49 (0) 301 …`) entfällt dagegen — sie bedeutet genau das.
  Was keine eindeutige Nummer ist (Freitext, Zusätze wie „nur vormittags"),
  bleibt unverlinkter Text. Die Sichtbarkeit ändert sich nicht: verlinkt wird
  nur, was ohnehin schon öffentlich dasteht.

## [0.7.1] – 2026-08-19

Reine Fehlerbehebung: die vierzehn Befunde des Codescans vom 2026-08-18
(#309–#322). Keine neuen Funktionen, keine Schemaerweiterung über die eine
nachgeholte Spalte hinaus — Addons der Linie 0.7 laufen unverändert weiter
(`core_supported_max` vergleicht Major.Minor).

### Sicherheit

- **`/media/horse-image` verlangt eine gültige Sitzung** (#314). Die Route
  hob die `is_published`-Sperre allein anhand der Anwesenheit von
  `$_SESSION['user_id']` auf und rief `checkAuth()` an keiner Stelle auf.
  Damit galt hier keine der Sitzungsprüfungen des übrigen Backends:
  gelöschtes oder deaktiviertes Konto, `session_version` nach einem
  Passwortwechsel (#113), User-Agent-Fingerprint, Inaktivitäts-Timeout. Ein
  Angreifer mit einem gestohlenen Cookie flog auf `/admin/horses` sofort auf
  `/login`, konnte über diese Route aber weiter jedes Foto abrufen — auch
  die unveröffentlichter und nach DSGVO-Widerspruch depublizierter Pferde.

- **Zugriffsabhängige Bilder sind nicht mehr zwischenspeicherbar** (#315).
  Jede 200er-Antwort trug `Cache-Control: public, max-age=1 Jahr`. Für einen
  gemeinsamen Zwischenspeicher (nginx `proxy_cache`, Varnish, CDN) war die
  URL damit eine statische Ressource: Öffnete ein Redakteur die
  Bearbeitungsseite eines unveröffentlichten Pferds, lag dessen Foto danach
  ein Jahr im Cache und ging von dort an jeden Gast. Der unveröffentlichte
  Zweig trägt jetzt `private, no-store`.

- **Deckstationen im Personenblock von `/horse` folgen den Rechten** (#316).
  Die Zuordnungsabfrage holte `bs.name`/`bs.id` ein zweites Mal und war von
  den Guards aus #122/#151 nicht erfasst. Wer der Gast-Gruppe
  `breeding_stations.view` entzogen hatte, bekam auf `/station?id=7` korrekt
  404 — im Block „Zucht & Personen" stand die Station trotzdem, samt Link
  auf genau diese Seite. Zweiter Weg: Bei depublizierter Station fiel die
  Anzeige auf `horse_persons.breeding_station_text` zurück, wo bei Import und
  Formular derselbe Name noch einmal steht.

### Behoben

- **`persons.contact_public` fehlte nach dem Update dauerhaft** (#309,
  kritisch). `SchemaMigrator::migrate()` ergänzte die Spalte mit
  `AFTER is_breeder`, legte `is_breeder` aber erst rund 550 Zeilen später an
  — in derselben, strikt von oben nach unten laufenden Methode. Auf jeder
  Installation ohne `is_breeder` (schema_version < 6) scheiterte das ALTER,
  der Fehler wurde verschluckt, und `schema_version` wurde trotzdem auf 8
  gesetzt. Folge: jedes Speichern einer Person warf eine PDOException, die
  öffentliche Personenseite endete mit HTTP 500. Betroffen waren
  Bestandsinstallationen, die von 0.5.x direkt auf 0.7.0 gingen.

  `$addColumn` verschluckt Fehler jetzt nur noch bei der Existenzprüfung;
  steht die Tabelle nachweislich, schlägt ein Fehlschlag des ALTER nach oben
  durch und der Schritt wird beim nächsten Lauf wiederholt.
  `SCHEMA_VERSION` 8 → 9, damit betroffene Instanzen die Spalte nachziehen.

- **Personen-Merge verwarf Zuordnungen mit Deckstation oder Herkunftsland**
  (#310). Der Dublettenschlüssel verglich nur `horse_id`, `role`,
  `from_year` und `until_year`; was dadurch als „exaktes Doppel" galt, wurde
  hart gelöscht. Bei `role='breeder'` sind `from_year`/`until_year`
  zwangsläufig NULL — zwei Züchter-Zuordnungen desselben Pferds stimmten in
  allen vier Spalten also immer überein, und die Deckstation bzw. das
  Herkunftsland war nach dem Zusammenführen unwiederbringlich weg.

- **Pferde im Papierkorb waren weiter beschreibbar** (#322). Der
  Schreibschutz aus #296 kam für Personen und Deckstationen, der
  `HorseController` blieb unangetastet. Ein Speichern am gelöschten
  Datensatz setzte `is_published`, löschte über `remove_image` die Bilddatei
  physisch von der Platte und baute `horse_persons` und
  `horse_registrations` neu auf. Der Guard sitzt bewusst vor der
  Bildbehandlung — ein `AND deleted_at IS NULL` am UPDATE allein käme zu
  spät.

- **Zuordnungen werden atomar gespeichert** (#317). `saveHorsePersons()`
  löschte erst alle Zeilen und fügte sie dann einzeln neu ein. Schlug ein
  INSERT fehl, war das DELETE bereits festgeschrieben: Das Pferd stand ohne
  jede Zuordnung da, der Request endete mit 500, und weil die Ausnahme auch
  das Änderungs-Protokoll übersprang, blieb nicht einmal ein Hinweis darauf,
  dass es die Zuordnungen gab. Unbekannte `person_id`/`breeding_station_id`
  werden jetzt vor dem INSERT auf NULL gesetzt, DELETE und INSERTs stehen in
  einer Transaktion.

### Geändert

- **Pferdefotos laufen nicht mehr durch den kompletten Bootstrap** (#311).
  Eine Katalogseite zeigt 24 Karten und löste damit 24 zusätzliche
  PHP-Requests aus; jeder fuhr `PluginManager::boot()` (stat()et rekursiv
  jede Datei jedes aktivierten Plugins), `SetupController::needsSetup()` mit
  Dreifach-JOIN und die Registrierung der drei Cron-Aufgaben. Die
  Zugriffsentscheidung bleibt vollständig im `MediaController` — nur der
  Bootstrap entfällt. Die Sitzung wird ausserdem unmittelbar nach der
  Prüfung freigegeben statt erst beim Ausliefern.

- **Endlos-Nachladen im Katalog ohne wiederholtes `COUNT(*)`** (#320). Der
  Zähler lief über den dreifachen Selbst-JOIN bei jedem Scrollschritt,
  obwohl der Client die Zahl längst hat; beim Durchscrollen von 3200 Pferden
  sind das gut 130 Wiederholungen. Die Züchter-/Besitzernamen werden
  zusätzlich erst nach dem LIMIT aufgelöst statt über eine materialisierte
  Ableitung über den Gesamtbestand.

- **Merge-Formular mit gedeckelter Suche** (#312). `mergeForm()` holte den
  kompletten Personenbestand ohne LIMIT in ein `<select>` — bei 20.000
  Personen rund 1,1 MB Markup je Seitenaufruf. Jetzt Suchfeld über Name, Ort
  und PLZ mit 50 Treffern; die Maske sagt ausdrücklich, wenn sie kürzt.

- **DSGVO-Personensuche zweistufig** (#318). Erst die Präfixsuche, und nur
  wenn sie den Deckel nicht füllt, die teure Enthält-Suche; `horse_count`
  kommt als Unterabfrage statt aus JOIN und GROUP BY. Mindestlänge 2 → 3.

- **`/admin/updates` lädt nicht mehr das komplette Addon-Tarball** (#319).
  Der Katalog wird vom nächtlichen Lauf warm gehalten; wer den Stand sofort
  braucht, klickt „Katalog jetzt auffrischen". Ein fehlgeschlagener Abruf
  wird jetzt ebenfalls gestempelt — vorher versuchte es jeder Seitenaufruf
  erneut und hing bei nicht erreichbarem GitHub bis zu 20 s.

  Wie weit das reichte, zeigte sich beim Zusammenführen dieser Reihe: Die
  Functional-Suite selbst fiel auf `main` reproduzierbar mit
  `Operation timed out after 10002 milliseconds` auf `/admin/updates` um,
  und weil `php -S` einthreadig ist, riss die hängende Anfrage die
  nachfolgende gleich mit — einmal traf es sogar `/login`. Der synchrone
  Abruf machte damit nicht nur eine Anzeigeseite langsam, sondern die
  Testläufe des Repos von der Erreichbarkeit und Drosselung von GitHub
  abhängig.

- **Die drei Sperren der Update-Automatik in sinnvoller Reihenfolge** (#313).
  Die Container-Prüfung (`UPDATE_IN_PLACE=false`) stand hinter der
  Backup-Sperre und war damit praktisch unerreichbar: Der Betreiber einer
  Container-Installation bekam die Aufforderung, ein externes Backup
  einzurichten — und danach dieselbe Ablehnung aus einem anderen Grund.

### Tests

- Verweigerungsfälle, die bisher fehlten: CSRF und Löschrecht beim
  Personen-Merge (#321), CSRF, Admin-Pflicht und alle drei Sperren der
  Update-Automatik (#313). Jeder Ablehnungsfall belegt zusätzlich
  datenbankseitig, dass nichts geschrieben wurde — ein 403 sagt nur, was die
  Antwort war, nicht was vorher schon passiert ist.

## [0.7.0] – 2026-08-18

### Hinzugefügt


- **Suche und Seitenblättern in den drei Verwaltungslisten** (Pferde,
  Personen, Deckstationen). Bisher gab es dort gar keine Suche, und jede
  Liste lud den kompletten Bestand ohne `LIMIT` — in der Entwicklungsinstanz
  über 3200 Pferde auf einer Seite. Jetzt: ein allgemeiner Suchbegriff, ein
  aufklappbarer Block mit Detailfiltern und 50 Zeilen je Seite.

  Bei den **Pferden** sind es dieselben Filter wie im öffentlichen Katalog,
  denn beide nutzen seit dieser Änderung dieselben Bausteine — zwei Fassungen
  dieser Logik wären auseinandergelaufen, und die zurückbleibende wäre die mit
  den Sichtbarkeitsregeln gewesen. Es sind bewusst **zwei**:
  `App\Service\HorseSearchCriteria` liest die Anfrage und bindet die Werte,
  `App\Service\HorseSearchSql` erzeugt Klausel und JOINs und bekommt die
  Anfragewerte gar nicht erst zu sehen; über die Grenze geht nur ein
  `App\Service\HorseSearchCondition`. Eine Klasse, die beides täte, hielte den
  nächsten Missgriff („hier reicht doch schnell ein Spaltenname aus dem
  Request") stets in Reichweite. **Personen** lassen sich zusätzlich nach Ort,
  PLZ, Bundesland/Kanton, Land, E-Mail, Mitgliedsstatus und dem Kennzeichen
  „nur Züchter" filtern, **Deckstationen** nach Ansprechpartner und Anschrift.

  Der Unterschied zwischen beiden Kontexten hängt an einem einzigen Schalter:
  Der Katalog schränkt verknüpfte Personen, Stationen und Elterntiere überall
  auf `is_published = 1` ein (#121/#122/#151, sonst wäre der Filter ein
  Existenz-Orakel für depublizierte Namen), die Verwaltung tut das
  ausdrücklich nicht — wer freigeben soll, muss das Unveröffentlichte auch
  finden. Beide Hälften dieser Zusicherung sind getestet. Gelöschte
  Datensätze bleiben in beiden Fällen draußen, dafür gibt es den Papierkorb.

- **Menüpunkte aus Addons in der öffentlichen Navigation.** Neuer Filter
  `layout.nav_items`. Die Navigation war fest verdrahtet; ein Addon konnte
  sich nur über eine Dashboard-Kachel und Textlinks auf Detailseiten
  behelfen. Anlass ist die Zucht-Suche
  ([Addons #107](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/107)),
  die als eigener Menüpunkt „Zucht" neben dem Verzeichnis stehen soll.

  Anders als bei den `*_sections`-Hooks liefert ein Addon hier **keinen
  fertigen HTML-String**, sondern Daten, die der Kern prüft
  (`App\Helper\NavItems`): nur seiteneigene absolute Pfade, höchstens fünf
  Einträge, Beschriftung einzeilig und gekürzt. Abgewiesen werden
  `javascript:`, `data:`, fremde Domains, protokollrelative Adressen
  (`//fremd.example` — beginnt mit einem Schrägstrich, führt aber auf einen
  fremden Host), `..`, Backslashes und Steuerzeichen. Der Grund für die
  strengere Behandlung: Die Navigation steht auf jeder öffentlichen Seite,
  ein Fehler dort wirkt überall.

- **Kontaktdaten lassen sich je Datensatz freigeben.** Neu ist
  `contact_public` bei Personen und Deckstationen. Bei **Personen** ist die
  Vorgabe `0`: E-Mail, Telefon und Mobil bleiben intern, bis jemand sie
  ausdrücklich freigibt. Bei **Deckstationen** ist die Vorgabe `1`, denn dort
  waren Telefon und E-Mail seit jeher öffentlich (Geschäftsadresse) — eine
  Vorgabe von `0` hätte bestehende Angaben stillschweigend versteckt, und eine
  Migration darf nichts wegnehmen, was vorher da war.

  Der Unterschied zum Fehler aus #293 ist nicht das Ergebnis, sondern die
  Absicht: Dort wurde ein als „sonstige Kontaktinformationen" beschriftetes
  Freitextfeld **versehentlich** öffentlich gerendert. Hier entscheidet die
  Redaktion je Datensatz und sieht im Formular, was das bedeutet. Die
  Personenseite holt die Kontaktspalten auch nur dann aus der Datenbank —
  was gar nicht erst ankommt, kann niemand versehentlich ausgeben.

- **Zwei neue Erweiterungspunkte für Addons:** `person.detail_sections` und
  `station.detail_sections`, nach dem Muster von `horse.detail_sections`.
  Damit kann ein Addon auf der Personen- und der Deckstationsseite einen
  eigenen Abschnitt rendern — Anlass ist die geplante Kontaktanfrage
  ([Addons #106](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/106)),
  die ein Formular anbieten soll, **ohne** dass dafür eine Adresse öffentlich
  werden muss.

### Behoben


- Die Leiste „Alle / Veröffentlicht / Nicht veröffentlicht" baute ihre Links
  ohne die übrigen Parameter. Ein Klick warf damit alles weg, was der
  Benutzer vorher eingestellt hatte; jetzt reisen Suche und Seite mit — auch
  über die Massen-Veröffentlichung hinweg.

- **Die Update-Automatik warnt, wenn ihre Benachrichtigung nicht zugestellt
  werden kann.** „Wer automatisch einspielen lässt, muss erfahren, was
  passiert ist" war die Bedingung des Entwurfs aus 0.6.0 — geprüft wurde
  aber nie, ob überhaupt Mail rausgeht. Auf einer Instanz mit eingeschalteter
  Automatik und ohne SMTP-Konfiguration war die Bedingung damit formal
  erfüllt und praktisch wirkungslos: Ein Update liefe stumm durch, nachlesbar
  nur im Audit-Log. `/admin/updates` sagt das jetzt deutlich, mit
  ausdrücklichem Hinweis auf das unbemerkte Aktualisieren.

  Eine Ebene tiefer sitzt derselbe Fehler noch einmal: Der Transport kann
  stehen und die Mail trotzdem niemanden erreichen. Auf derselben Instanz
  zeigten drei von vier Admin-Konten auf `@migration.invalid` aus einer
  Altdatenmigration — eine Endung, die nach RFC 2606 reserviert und niemals
  zustellbar ist. `UpdateService::hasReachableAdminRecipient()` prüft das
  jetzt und meldet es getrennt vom Transport. Bewusst nur, was sich sicher
  sagen lässt: reservierte Endungen und offensichtlich kaputte Adressen. Ob
  eine plausible Adresse wirklich ankommt, weiß erst die Warteschlange des
  Mailservers — eine Prüfung, die das behauptete, wäre selbst wieder der
  Fehler, den sie finden soll.

  **Grenze beider Hinweise:** Sie stehen unter `/admin/updates` und helfen
  dem, der ohnehin nachsieht — nicht dem, der sich auf die Automatik
  verlässt.

- **Das Zusammenführen von Personen nennt sein Ergebnis.** Bisher stand dort
  nur „Aktion erfolgreich ausgeführt", die Zahlen allein im Audit-Log. Wer
  Quelle und Ziel vertauscht, verliert dank NULL-Fill zwar keine Daten — der
  überlebende Datensatz trägt dann aber den falschen Namen, und das fiel
  nirgends auf. Die Liste nennt jetzt umgehängte Zuordnungen, verworfene
  Doppel und ergänzte Felder; ab drei ergänzten Feldern weist sie
  ausdrücklich darauf hin, dass die Paarrichtung wahrscheinlich verdreht war.
  (Anlass: Bei einer Datenmigration auf diesem Host trug in vier von zehn
  Paaren ausgerechnet der aufgegebene Datensatz die Adresse.)

### Geändert

- `SCHEMA_VERSION` 7 → 8. Die Migration läuft beim nächsten Seitenaufruf.
- Referenz-Plugin und Beispiel in der Plugin-Dokumentation auf
  `core_supported_max: "0.7"`.

## [0.6.0] – 2026-08-17

### Hinzugefügt

- **Öffentliche Personenseite** `/person?id=N` (#293) als Gegenstück zu
  `/station`. Die Pferde-Detailseite verlinkt den Personennamen jetzt dorthin —
  beide Einträge sind vom Pferd aus anklickbar. Der Controller wählt die
  Spalten **einzeln** aus statt `SELECT *`: `persons` führt E-Mail, Telefon,
  Mobil, Straße und das interne `contact_info`, und was gar nicht erst in der
  View ankommt, kann auch niemand versehentlich ausgeben. Die Gast-Gruppe
  bekommt dafür `persons.view`; neue öffentliche Daten entstehen dadurch nicht.

- **Züchter-Kennzeichen** `persons.is_breeder` (#293) als Grundlage für eine
  spätere Zucht-Suche über Züchter und Deckstationen. Ausdrücklich **nicht**
  aus `horse_persons.role='breeder'` abgeleitet: Wer noch kein Pferd im
  Verzeichnis hat, wäre sonst nicht auffindbar, und wer *früher* gezüchtet hat,
  bliebe dauerhaft markiert. Das Kennzeichen sagt „züchtet heute", die
  Zuordnungen sagen „hat dieses Pferd gezüchtet".

- **Kontaktfelder für Personen** (#293): `phone`, `mobile` und `website`,
  analog `breeding_stations`. Telefon und Mobil sind zustellbar und damit
  intern wie die E-Mail-Adresse; die Website ist zur Veröffentlichung bestimmt.

- **Herkunftsland ohne bekannte Person** (#294): `horse_persons.origin_country`
  als dritte Gültigkeits-Alternative neben Person und Deckstation. Das
  Altsystem kannte „der Züchter ist nicht bekannt, aber er kam aus Norwegen" —
  ohne dieses Feld musste dafür eine **Platzhalter-Person** in der PII-Tabelle
  angelegt werden, die dann als echter Züchtername im Katalog erschien und
  durch DSGVO- und Papierkorb-Mechanik lief.

- **Personendubletten zusammenführen** (#297) unter `/admin/persons/merge`, mit
  Vorschau der betroffenen Zuordnungen. Die Reihenfolge ist der Kern und stand
  bisher nirgends: erst umhängen, **dann** die Quelle in den Papierkorb.
  Andersherum ist es ein stiller Datenverlust — `horse_persons.person_id` trägt
  `ON DELETE CASCADE`, und der Papierkorb löscht Personen hart.

- **Freitextfeld für Deckstationen im Pferdeformular** (#295). Es fehlte, und
  genau daran hing der Datenverlust unten.

- **Unbeaufsichtigte Update-Prüfung, Benachrichtigung und Installation**
  (#290, zweite Stufe aus #85). Bisher gab es Updates nur auf Knopfdruck; das
  ursprüngliche Feature-Issue hatte den periodischen Lauf über die
  Cron-Infrastruktur (#67) ausdrücklich als Folgeschritt vorgesehen, das
  Pflicht-Backup war dafür die genannte Voraussetzung. Zwei neue
  Scheduler-Aufgaben schließen das:

  - `update.check` (alle 3 Stunden) prüft Kern **und** Addons und
    benachrichtigt alle Admin-Konten per E-Mail — **einmal je Fund**, nicht
    bei jeder Prüfung erneut. Der gemeldete Stand wird mitgeführt, ein
    erledigtes Addon fällt automatisch heraus.
  - `update.auto_install` (höchstens einmal täglich) spielt ein Update
    unbeaufsichtigt ein und meldet Erfolg wie Fehlschlag sofort per E-Mail.
    Verwendet unverändert `performUpdate()` und damit dieselbe Reihenfolge
    wie der manuelle Knopf: Pflicht-Backup → Kern → Addons.

  Beides ist **Opt-in** — ohne Konfiguration ändert sich für bestehende
  Installationen nichts, wie bei Backup und Digest. Die Reichweite der
  Installation wählt der Betreiber: `nur Patch-Versionen der laufenden Linie`
  (Standard) oder `jede neuere Version`. Der zurückhaltende Standard ist
  Absicht — solange die Versionierung bei `0.y.z` steht, sind Breaking
  Changes laut Format dieser Datei jederzeit möglich. Automatisch
  installieren lässt sich nur zusammen mit der Benachrichtigung: ein stiller
  Codeaustausch auf einem Produktivsystem wäre genau der Vorgang, den
  niemand bemerkt, bis etwas fehlt.

  Ein Fund gilt erst dann als gemeldet, wenn tatsächlich eine E-Mail
  hinausging. Andernfalls wäre ein Ausfallfenster des Mailservers — oder ein
  Admin-Konto ohne hinterlegte Adresse — endgültig: Die Version stünde als
  erledigt im Merkzettel und würde auch nach Behebung der Ursache nie wieder
  gemeldet. Verschwundene Addon-Updates fallen unabhängig davon heraus.

- **Wartungsmodus während des Update-Einspielens.** `Maintenance` (#232)
  existierte bislang nur für das Datenmigrations-Addon und wurde vom Kern
  nirgends genutzt. Solange ein Update einen anwesenden Admin voraussetzte,
  war das folgenlos; bei einem unbeaufsichtigten Lauf kann jederzeit ein
  echter Besucher mitten in den Dateiaustausch geraten. Der Marker umschließt
  jetzt Dateiaustausch und Addon-Phase — Backup und Download bleiben bewusst
  außerhalb, damit das Fenster kurz bleibt. Ein `finally` stellt sicher, dass
  ein abgebrochenes Update die Installation nicht dauerhaft auf 503 nagelt.

### Behoben

- **Datenverlust: Jedes Speichern eines Pferds löschte Freitext-Zuordnungen**
  (#295). `saveHorsePersons()` löscht alle Zeilen und baut sie aus dem Request
  neu auf — das Formular rendert für `breeding_station_text` aber kein Feld,
  der Wert kam also nie zurück, und eine Zeile ohne Person und ohne Stations-ID
  galt als ungültig. Wer nur die Farbe änderte, verlor die Herkunftsangaben.
  Betroffen war praktisch der gesamte Importbestand (482 Zeilen bei 205
  Pferden in der Dev-Instanz), und die Angaben waren öffentlich sichtbar.

  Behoben in drei Teilen: Bestandstexte werden vor dem Löschen gelesen und
  wiederverwendet, wenn der Request den Schlüssel gar nicht enthält (ein
  übermittelter **Leerstring** löscht weiterhin bewusst); ein Marker
  `persons_present` trennt „dazu sage ich nichts" von „keine Zuordnungen" —
  bisher löschte **jeder** POST ohne `persons`-Block sämtliche Zuordnungen;
  und das Formular bekommt endlich ein Eingabefeld. Dazu ein Audit-Log: Der
  Vorgang konnte bis hierher spurlos Daten vernichten.

- **Das Freitextfeld `contact_info` stand öffentlich** (#293). Das
  Admin-Formular lud ausdrücklich ein, Telefonnummern hineinzuschreiben
  („Sonstige Kontaktinformationen (z. B. Telefon)"), und dasselbe Feld wurde
  auf der Pferde-Detailseite gerendert. Damit stand eine **zustellbare** Angabe
  auf der öffentlichen Seite der Trennlinie, die das Schema zwei Zeilen darüber
  selbst zieht. Geschützt hat allein `is_published`: Sobald eine Redaktion eine
  Person freigab, stand deren Telefonnummer öffentlich.

- **Website-Felder wurden ohne Protokollprüfung verlinkt** (#293,
  Nebenbefund). Sie gingen als `href` mit bloßem `htmlspecialchars()` hinaus —
  das kodiert den Attributwert, sagt aber nichts über das Protokoll, und
  `javascript:` übersteht es unverändert. Betroffen waren die öffentliche
  Stationsseite und die Admin-Stationsliste. Die Prüfung, die `Markdown` für
  Fließtext-Links längst anwendet, steht jetzt als `App\Helper\ExternalUrl` an
  einer Stelle.

- **Papierkorb-Datensätze ließen sich überschreiben** (#296). Eine in den
  Papierkorb gelegte Person blieb über die direkte URL bearbeitbar: Sie blieb
  gelöscht, bekam aber neue Werte, und die Oberfläche wies nicht darauf hin.
  Gelöst als **anzeigen ja, speichern nein** — ein Filter schon in der
  Abfrage hätte den DSGVO-Auskunftsweg gekappt, der bewusst auch weich
  gelöschte Treffer erreichbar hält. Deckstationen hatten dasselbe Muster.

- **Widersprüchliche Abstammung wurde gespeichert** (#298): ein Vater, der
  jünger ist als sein Fohlen, oder dasselbe Pferd als Vater **und** Mutter. Die
  Schwelle gab es bereits, nur an der falschen Stelle — beim automatischen
  Verknüpfen von Freitext-Eltern, nicht beim manuellen Setzen. Abgelehnt wird
  nur, was unmöglich ist; die 3–30-Jahre-Spanne bleibt eine Heuristik fürs
  Matching, denn früh oder spät deckende Tiere kommen vor.

- **Die Update-Seite zeigte veraltete Addon-Versionen** (#290). Die
  Addon-Tabelle unter `/admin/updates` liest ausschließlich den
  Katalog-Cache, aufgefrischt wurde der aber nur beim Aufruf des
  Addon-Stores. Wer den Store nie besuchte, sah dort beliebig lange einen
  alten Stand — verfügbare Addon-Updates erschienen schlicht nicht. Die
  Update-Seite frischt den Katalog des offiziellen Repos jetzt selbst auf
  (TTL-gesteuert, kein Netzzugriff bei frischem Cache).

- **Der 15-Minuten-Cache des Addon-Katalogs lief nie an.** Die TTL verglich
  ein von MySQL `NOW()` geschriebenes `cached_at` per PHP-`strtotime()` gegen
  `time()`. Laufen Datenbank und PHP in verschiedenen Zeitzonen — Container
  auf UTC, PHP auf `Europe/Berlin` ist der Normalfall —, liegt die Rechnung
  um genau diesen Versatz daneben und der Cache gilt **dauerhaft** als
  abgelaufen: Jeder Store-Aufruf lud den kompletten Tarball neu. Das Alter
  wird jetzt per `TIMESTAMPDIFF` in SQL bestimmt, wo beide Werte von
  derselben Uhr kommen — dasselbe Prinzip, nach dem `Scheduler` seine
  Fälligkeiten schon immer über Unix-Zeitstempel bestimmt.

- **Warum Addons nach einem Kern-Update fehlten, stand nirgends** (#290).
  Verweigert die Addon-Phase (etwa weil es zur neuen Kern-Linie noch kein
  Addon-Release gibt, #212), meldete die Update-Seite nur „N fehlgeschlagen";
  der Klartextgrund lag allein im Audit-Log. Er erscheint jetzt direkt in der
  Erfolgsmeldung, mit den betroffenen Addons, und der Audit-Log-Link ist auf
  die Kategorie `plugin` vorgefiltert.

- **`curl_close()` entfernt** (`UpdateService`, `EntraSsoController`,
  `OidcDiscovery`). Seit PHP 8.0 wirkungslos, seit 8.5 deprecated — und weil
  `phpunit.xml` auf `failOnDeprecation` steht, hätte jeder Test, der diese
  Pfade erstmals berührt, den Lauf rot gemacht. Genau das trat beim neuen
  Update-Integrationstest ein.

- **Datenbank und PHP rechnen jetzt in derselben Zeitzone.** Der Cache-Fehler
  oben war kein Einzelfall, sondern der sichtbare Teil einer Fehlerklasse:
  Über dreißig Stellen im Kern schreiben Zeitstempel per `NOW()`/`CURDATE()`
  in der Zeitzone des Datenbankservers, während jeder PHP-seitige Vergleich in
  der von `date.timezone` rechnet. Solange beide zufällig übereinstimmen,
  fällt nichts auf — im offiziellen Container tun sie das (php:8.5-apache und
  MariaDB stehen beide auf UTC), auf klassischem Hosting mit lokal
  eingestelltem PHP nicht.

  Nachweisbare zweite Auswirkung: Die Tagesstatistik (`/api/stats`) gruppiert
  mit `DATE(created_at)` in Datenbankzeit, bildet die Zeitraumgrenzen aber in
  PHP-Zeit. Fallen die Datumsgrenzen auseinander, landen frisch angelegte
  Datensätze im Kübel des Vortags — stillschweigend, es sieht wie ein
  Zählfehler aus. Reproduziert mit auseinanderlaufenden Zeitzonen; der
  vorhandene Test schlug dabei fehl, in der CI (Runner und Dienst-Container
  beide UTC) konnte er es nie zeigen.

  `Database::getInstance()` gleicht die Sitzungs-Zeitzone der Verbindung
  deshalb an PHP an. Gesetzt wird der numerische Versatz, nicht der Zonenname:
  Namen setzen die geladenen Zeitzonentabellen der Datenbank voraus, die in
  Containern und bei Hostern regelmäßig fehlen. Ein `SET time_zone`, das die
  Datenbank verweigert, ist bewusst nicht tödlich.

  **Für Bestandsinstallationen, deren Zeitzonen bisher auseinanderliefen:**
  Neue Zeitstempel entstehen ab dem Update in PHP-Zeit, bereits gespeicherte
  bleiben, wie sie sind. Betroffen sind praktisch nur kurzlebige Werte
  (Token- und Sitzungsfristen im Minutenbereich) — dort kann es einmalig zu
  einer verfrühten oder verspäteten Fälligkeit kommen. Wo beide Seiten schon
  vorher übereinstimmten, ändert sich nichts.

- **Ein liegengebliebener Wartungsmodus sperrte die Installation dauerhaft.**
  `performUpdate()` setzt den Marker und entfernt ihn im `finally` — bei einem
  harten Abbruch (`E_COMPILE_ERROR`, abgelaufenes `request_terminate_timeout`,
  getöteter Worker) läuft das nicht mehr. `Maintenance::guard()` beantwortete
  danach **jeden** Request mit 503, bewusst auch für Admins, ohne Höchstalter
  und ohne Notausgang außer dem Löschen der Datei per Shell. Seit das Update
  unbeaufsichtigt laufen kann, sitzt niemand mehr davor.

  `enable()` hinterlegt jetzt die Prozesskennung, und `guard()` räumt einen
  verwaisten Marker weg. Die Bedingungen sind streng, und alle drei müssen
  zutreffen: auswertbare Nutzlast **mit** Kennung, der Prozess läuft
  nachweislich nicht mehr, und der Marker ist älter als 15 Minuten. Eine
  laufende Arbeit verliert ihre Sperre damit nie — das wäre genau der Schaden,
  gegen den es den Wartungsmodus gibt —, und ein von Hand gesetzter Marker
  (`touch var/wartung.lock`, laut Dokumentation ein gültiger Weg) verfällt
  ebenfalls nie.

### Tests

- Neue Funktionstests zu allen oben genannten Fehlern, jeweils **gegengeprüft**
  (ohne die Korrektur fallen sie um) und, wo es darauf ankommt, mit der
  Gegenrichtung: Eine Validierung, die auch richtige Eingaben abweist, wäre
  schlimmer als gar keine.
- **Gast-Standardrechte an einer Stelle** (`GUEST_DEFAULT_PERMISSIONS`). Mehrere
  Tests ersetzen die Rechte der Gast-Gruppe und stellten danach eine
  hartkodierte Liste wieder her — beim Hinzukommen von `persons.view` fiel das
  neue Recht dabei heraus, und ein weit entfernter Test wurde rot.

- Neuer Integrationstest für den **vollständigen Update-Ablauf**
  (`tests/Integration/UpdateRunTest.php`): echtes Pflicht-Backup gegen den
  Fake-S3-Server, echter Download des Release-Zips über einen lokalen
  Fixture-Server, echte SHA256-Prüfung, echtes Anwenden in ein temporäres
  Zielverzeichnis. Bis hierher gab es für `performUpdate()` keinen einzigen
  Test — abgedeckt waren nur die Ablehnungsfälle.

- **Der Mailversand der Benachrichtigung wird wirklich durchgeführt**
  (`tests/Integration/UpdateNotificationMailTest.php`), nicht weggemockt. Die
  übrigen Tests laufen ohne Mail-Konfiguration und konnten deshalb nur den
  Verweigerungsfall zeigen — nie, ob im Erfolgsfall eine Mail entsteht, was
  darin steht und ob der Merkzettel danach richtig fortgeschrieben wird. Genau
  dort saß einer der beiden Fehler, die die Selbstprüfung dieses Zweigs
  gefunden hat.

  Abgedeckt sind **beide** Versandwege, weil beide im Einsatz sind: `smtp`
  gegen einen neuen `FakeSmtpServer` — mit echter TLS-Strecke, denn der Mailer
  lehnt unverschlüsselten Versand ab und prüft das Zertifikat vollständig,
  weshalb der Testserver eine eigene Zertifizierungsstelle mitbringt — und
  `mail` (PHPs `mail()`) über einen Unterprozess mit umgebogenem
  `sendmail_path`, das sich zur Laufzeit nicht setzen lässt. Mitgeprüft wird
  die Zusage „einmal je Fund": erster Lauf verschickt, zweiter schweigt, eine
  neuere Version wird wieder gemeldet.

- **Der Wartungsmodus ist über den echten HTTP-Weg geprüft**
  (`tests/Functional/MaintenanceModeTest.php`): Ein verwaister Marker wird
  weggeräumt und die Seite liefert wieder aus; der Marker eines **laufenden**
  Prozesses blockiert weiter, egal wie alt er ist; ein von Hand gesetzter
  Marker bleibt bestehen.

- **Die Testserver übernehmen die Zeitzone des Testprozesses.** Test und App
  teilen sich die Datenbank; laufen sie in verschiedenen Zeitzonen, schreibt
  der eine Zeitstempel, die der andere falsch liest — was sich nicht als
  Fehler zeigt, sondern etwa als unerklärlich abgelaufener Cache.
  `PhpBuiltInServer` und `AuxiliaryServer` reichen `date.timezone` deshalb an
  den Kindprozess durch.

## [0.5.2] – 2026-08-16

### Sicherheit

- **Die Stamm-URL verlangt ihr Protokoll, statt es zu ergänzen**
  (`AdminController::updateSystemSettings()`). Für Eingaben ohne Schema stand
  dort ein `'https://' . $baseUrl`. Geprüft wurde danach eine Zeichenkette,
  die zur Hälfte von der Anwendung selbst stammte — dieselbe Bauart, die hier
  schon einmal einen Fehler verdeckt hat. Das Formular verlangt das Protokoll
  ohnehin (`<input type="url">`, Beschriftung, Hilfetext); ergänzt wurde also
  nur für Anfragen, die das Formular umgehen.

  Nebenwirkung dieser Präfix-Logik war zugleich die einzige Begrenzung der
  zulässigen Protokolle: `FILTER_VALIDATE_URL` lässt `ftp://` und
  `javascript://` durch. Das Schema wird jetzt aus der **geprüften** Adresse
  gelesen und gegen eine Allowlist (`http`, `https`) gehalten; daran hängt
  auch die HTTP-Unverschlüsselt-Warnung. Zwei neue Funktionstests halten
  beides fest.

  Semgrep meldete die Zeile als `tainted-url-host` (SSRF, CWE-918). Die Regel
  hat **keine** `pattern-sanitizers` — keine nachgelagerte Prüfung kann sie
  erfüllen, nur das Nicht-mehr-Zusammensetzen. Damit ist der Scan über den
  gesamten Kern befundfrei: 0 Funde, 0 Unterdrückungen, über alle Schweregrade
  statt nur über `ERROR`.

- **Anfrageparameter werden validiert statt umgedeutet** (`PublicController::requestInt()`).
  Das Muster `(int)($_GET['x'] ?? n)` machte aus `"abc"` eine 0 und aus `"3x"`
  eine 3; der Standardwert galt nur für „fehlt", nicht für „unbrauchbar".
  `filter_var` mit `FILTER_VALIDATE_INT` lehnt ab, was keine Zahl **ist**.
  Betrifft die Katalog-Seitenzahl und die Geburtsjahr-Filter.
- **`base_url` speichert den geprüften Wert.** Die Prüfung lief auf
  `rtrim($baseUrl, '/')`, abgelegt wurde `$baseUrl` — geprüft und gespeichert
  waren zwei verschiedene Zeichenketten. Jetzt ist der Rückgabewert von
  `filter_var(..., FILTER_VALIDATE_URL)` die einzige Quelle.
- **Die einzige `nosemgrep`-Unterdrückung im Kern ist entfernt** — samt
  Ursache. Sie stand seit `4d37b67` an der JSON-Ausgabe des
  Katalog-Nachladens, weil die Taint-Analyse den `(int)`-Cast nicht als
  Bereinigung erkennt. Mit der Validierung oben entfällt der Grund: Der Scan
  ist ohne Ausnahme sauber. Eine Meldung abzuschalten behebt nichts — sie
  nimmt nur die Sicht darauf, dass dem Code die Bereinigung nicht anzusehen
  war.

### Geändert

- **`pre-commit` in der CI per Hash festgenagelt**
  (`.github/pre-commit-requirements.txt`, erzeugt mit
  `pip-compile --generate-hashes`). Ein unversioniertes `pip install` zieht
  bei jedem Lauf, was gerade neu ist — dann entscheidet der Zeitpunkt mit
  darüber, was geprüft wird. OpenSSF Scorecard meldete das als
  `Pinned-Dependencies`; es war eine Regression gegen die Pinning-Disziplin,
  die hier sonst überall gilt (Actions per SHA, Images per Digest).

  Eine Versionsangabe allein genügt dafür nicht — das ist gemessen, nicht
  vermutet: `pre-commit==4.6.2` stand bereits im Workflow, und Scorecard
  flaggte die Zeile im Lauf gegen `f562d3b` weiter, weil der Baum darunter
  (`virtualenv`, `pyyaml`, `identify`, …) offen blieb. `--require-hashes`
  schließt ihn: pip lehnt jedes Paket ab, dessen Hash nicht in der Datei
  steht, und verlangt, dass **alle** Abhängigkeiten aufgeführt sind. Die
  Datei wird gegen Python 3.12 — die Version des Runners — als installierbar
  geprüft, nicht nur gegen die des Entwicklungsrechners.

## [0.5.1] – 2026-08-16

### Sicherheit

- **Die Nachweise der 2FA-Einrichtung tragen jetzt die Konto-ID.** Zwei
  Session-Werte können ein Konto benennen und dabei auf verschiedene zeigen:
  `pending_2fa_user_id` (Faktor 1 des laufenden Logins) und `user_id` (eine
  bestehende Anmeldung). Die Step-up-Freigabe und das serverseitig
  vorbereitete Secret waren an keines von beiden gebunden, und die Prüfung
  bei aktiver 2FA fragte nur, **ob** eine Anmeldung besteht — nicht, für wen.
  - Welches Konto gemeint ist, beantwortet jetzt genau eine Stelle
    (`AuthController::twofaTargetUserId()`); `twofa_reauth` und `totp_setup`
    führen die Konto-ID mit und werden dagegen geprüft; bei aktiver 2FA muss
    die Sitzung als genau dieses Konto angemeldet sein.
  - Ein neuer Passwort-Login löst außerdem jede bestehende Anmeldung derselben
    Sitzung ab (`discardExistingSessionState()`) — zwei Identitäten
    nebeneinander sind der Zustand, aus dem solche Verwechslungen entstehen.
  - Neuer Funktionstest `TwoFaCrossAccountTest`: Der bestehende
    `TwoFaStepUpTest` prüfte ausschließlich Same-User-Fälle, die Lücke lag
    genau daneben.

- **`/force-password-change` läuft durch `checkAuth()`** — es war die einzige
  Backend-Route ohne diese Prüfung und damit der Rückweg aus der
  Session-Invalidierung (#113): Eine Sitzung, die überall sonst mit
  `session_expired` hinausflog, konnte dort ein neues Passwort setzen und sich
  die frische `session_version` selbst zurückschreiben. Zusätzlich verlangt
  der Wechsel jetzt das bisherige Passwort (eigener Rate-Limit-Zähler,
  Fehlversuche im Audit-Log) — dieselbe Begründung wie beim Step-up vor einer
  2FA-Änderung (#112). Neuer Funktionstest `ForcePasswordChangeGuardTest`.

- **SSO wertet `email_verified` aus.** Ein ausdrücklich als unbestätigt
  gemeldeter `email`-Claim wird verworfen, statt als Kontozuordnung zu gelten;
  bei einem Provider mit Selbstregistrierung genügte sonst ein dort angelegtes
  Konto mit der Adresse eines Administrators. Ein fehlender Claim bleibt
  akzeptiert (Entra ID sendet ihn für Geschäftskonten nicht). Der Rückfall auf
  `preferred_username` greift nur noch, wenn gar kein `email`-Claim vorliegt.

- **`APP_ENV` erkennt die Konfiguration über Umgebungsvariablen.** Der
  Produktions-Automatismus hing allein an der Existenz von
  `config/db_config.php`. Der in der README als Variante A beschriebene Weg -
  Konfiguration rein über `DB_*`-Umgebungsvariablen, also der Container-Betrieb -
  fiel damit auf `development` zurück: `display_errors` an, und der erste
  PDO-Fehler zeigte dem Besucher DSN samt Datenbankbenutzer. Jetzt gilt
  `production`, sobald die Instanz überhaupt konfiguriert ist. Zusätzlich
  `ENV APP_ENV=production` im Dockerfile.

- **In Produktion wird wieder protokolliert** (neu:
  `App\Service\ErrorHandler`). `error_reporting(0)` schaltete nicht nur die
  Anzeige ab, sondern auch das Logging - die Stufe ist die Maske für beides.
  Zusammen mit dem fehlenden Exception-Handler hinterließ eine unbehandelte
  `PDOException` eine leere Seite und **nirgends** einen Eintrag (OWASP A09).
  Jetzt: `error_reporting` immer `E_ALL`, `log_errors` immer an, nur
  `display_errors` hängt an der Umgebung; dazu ein Exception-Handler und eine
  Shutdown-Funktion für fatale Fehler, die nach `error_log()` schreiben (nicht
  in die Datenbank - sie kann der Ausfall sein) und eine schlichte 500-Seite
  ohne Details liefern.

- **Setup-Wizard prüft Datenbankname, Host und Port immer** (neu:
  `App\Security\DbIdentifier`). Die Namensprüfung hing am Zweig „DB-Abschnitt
  im Formular sichtbar", und der gilt schon als erledigt, sobald *irgendeine*
  der Variablen `DB_HOST`/`DB_USER`/`DB_PASS` gesetzt ist - `DB_NAME` zählt
  dabei nicht mit. Wer `DB_HOST` setzte, aber `DB_NAME` nicht, lieferte den
  Namen weiterhin ungeprüft aus dem Formular, und er landet interpoliert in
  `DROP DATABASE`/`CREATE DATABASE`. Host und Port werden neu geprüft, damit
  ein Semikolon keine weiteren DSN-Parameter anhängen kann.

- **`config/db_config.php` wird mit 0600 geschrieben.** Sie enthält
  DB-Passwort und `APP_KEY` im Klartext; mit dem Schlüssel lassen sich alle
  verschlüsselt abgelegten Geheimnisse entschlüsseln. `file_put_contents`
  legte sie mit 0644 an, auf geteiltem Webhosting also für jeden Systembenutzer
  lesbar.

- **`DB_SSL_VERIFY` ist standardmäßig an, sobald eine CA-Datei hinterlegt
  ist.** Zuvor war die Zertifikatsprüfung ohne ausdrückliches Zutun aus - eine
  angegebene CA blieb wirkungslos und die Verbindung verschlüsselt, aber nicht
  authentifiziert.

### Geändert (Betrieb)

- **PHP-Uploadgrenzen im Docker-Image angehoben** (`conf.d/zz-app.ini`).
  `upload_max_filesize` (2 MB) und `post_max_size` (8 MB) lagen **unter** der
  5-MB-Grenze, die die Anwendung selbst prüft: Ein 4-MB-Bild verwarf PHP,
  bevor der Code es sah - `$_FILES` kam leer an, und der Benutzer las „keine
  Datei ausgewählt". Die Grenze der Anwendung ist die verbindliche, PHP muss
  darüber liegen.
  - **Korrektur zum Prüfbericht:** Dort stand zusätzlich „OPcache im Image
    nicht aktiviert". Am laufenden Basis-Image nachgemessen stimmt das nicht -
    in `php:8.5-apache` ist OPcache fest einkompiliert und für die Web-SAPI
    bereits eingeschaltet (`opcache.enable=1`, `memory_consumption=128`,
    `max_accelerated_files=10000`, `revalidate_freq=2`). Die zunächst
    gesetzten Werte waren mit den Vorgaben identisch, und das dazugehörige
    `docker-php-ext-enable opcache` liess den Image-Bau sogar scheitern, weil
    es kein ladbares Modul dieses Namens gibt. Der Block ist wieder draussen.
    `memory_limit` und `max_execution_time` bleiben ebenfalls unangetastet -
    ein Zeitlimit von 60 Sekunden hätte Sicherung, Import und Update
    abgeschnitten.

- **`plugins/` ist ein Volume** in `docker-compose.yml`. Der dokumentierte
  Update-Weg (`docker compose pull && up -d`) nahm bisher jedes über den
  Addon-Store installierte Addon mit; die Datenbankzeilen blieben stehen, die
  Dateien nicht. Zu `config/db_config.php` steht jetzt dort, warum ein Volume
  über `config/` der falsche Weg wäre (es fröre `config.php` - also Code - auf
  dem Stand des ersten Starts ein) und wie man stattdessen gezielt die eine
  Datei einbindet.

- **Kern-Update prüft die Prüfsumme des Archivs, bevor es angewendet wird.**
  Das Update überschreibt den gesamten Codebaum - was durchkommt, läuft danach
  als PHP. Geprüft wird gegen die `SHA256SUMS.txt`, die der Release-Workflow
  ohnehin miterzeugt; fehlt die Datei oder der Eintrag zum Zip, wird nicht
  aktualisiert (fail-closed). Das ist eine Integritäts-, keine Echtheitsprüfung
  — Archiv und Prüfsumme stammen aus derselben Quelle —, fängt aber
  abgebrochene und unterwegs veränderte Downloads sowie zur Version
  unpassende Assets ab. Die Echtheit trägt weiterhin die TLS-Verbindung zur
  fest verdrahteten `api.github.com`-URL.

- **Der Updater spricht nur noch HTTPS**, auch nach einer Umleitung
  (`CURLOPT_PROTOCOLS_STR`/`CURLOPT_REDIR_PROTOCOLS_STR`). Zuvor konnte eine
  302 auf `http://` oder `file://` aus dem gesicherten Transport herausführen.
  In der Entwicklungsumgebung bleibt `http` erlaubt, weil die Funktionstests
  ihr Release-Fixture über einen lokalen `php -S` ohne TLS ausliefern.

- **`UPDATE_RELEASES_URL` greift nur noch in der Entwicklungsumgebung.** Die
  Variable ist ein Test-/Staging-Hilfsmittel; in Produktion bestimmt sie, woher
  der Code kommt, der die Installation überschreibt. Eine ignorierte
  Übersteuerung wird protokolliert, damit sie nicht still wirkungslos bleibt.

- **WebDAV folgt keinen Umleitungen mehr.** PHP hängt beim Folgen die gesetzten
  Header unverändert an die neue Anfrage — also auch den
  `Authorization`-Header mit den Basic-Zugangsdaten, und das an einen Host, den
  die Antwort des Servers bestimmt. Eine Umleitung fällt jetzt in die
  Statusprüfung und wird als Fehler gemeldet; ein dauerhaft umleitender Server
  gehört mit seiner Zieladresse in die Konfiguration.

- **FTPS: fehlende Zertifikatsprüfung benannt.** `ftp_ssl_connect()`
  verschlüsselt, prüft das Serverzertifikat aber nicht, und PHPs
  FTP-Erweiterung bietet dafür keine Einstellung — das ist nicht
  wegzuprogrammieren. Der Admin-Bereich weist am FTPS-Abschnitt jetzt darauf
  hin und empfiehlt WebDAV oder S3, wo beide das Zertifikat prüfen.

### Behoben

- **Ein abgebrochenes Kern-Update hinterlässt keinen Mischstand mehr.** Der
  Kopiervorgang lief additiv über die laufende Installation; brach er in der
  Mitte ab, blieben zwei Versionen nebeneinander liegen — und genau dieser
  Baum wird als Nächstes ausgeführt. Jetzt prüft eine Vorabprüfung erst alle
  Zielpfade, und ein Journal aus Sicherungskopien rollt zurück, was die
  Vorabprüfung nicht vorhersehen kann (volle Platte, entzogene Rechte mitten
  im Lauf). Neuer Test in `UpdateServiceTest`.

- **Keine Schrift mehr von einem fremden Host.** Jede Seite - auch die
  öffentliche, auch ohne Anmeldung - lud ein Stylesheet von
  `fonts.googleapis.com` und die Schriftdateien von `fonts.gstatic.com`. Damit
  meldete jeder Besucher IP-Adresse und aufgerufene Seite an einen Dritten
  (ohne Einwilligung nicht zulässig, und ein Zuchtverzeichnis führt
  Personendaten), die Darstellung hing an einem fremden Dienst, und ein
  kompromittiertes Font-CSS hätte über die dafür nötige `style-src`-Freigabe
  gewirkt. Die Schrift kommt jetzt aus dem System-Stack, den `--font-family`
  ohnehin schon als Rückfall führte; die Freigaben in der CSP entfallen. Wer
  die Inter-Typografie exakt behalten will, liefert die woff2-Dateien selbst
  aus.

- **Reset-Token liegen nur noch als SHA-256-Abdruck in der Datenbank.** Im
  Klartext war `password_resets` ein Vorrat gültiger Zugänge: Wer die Tabelle
  lesen kann - Leselücke, Sicherungskopie, Dump -, übernimmt in den 15 Minuten
  Gültigkeit jedes Konto, für das gerade ein Reset läuft. Bestehende Zeilen
  werden bei der Migration entfernt statt umgerechnet (Schema-Version 5).

- **`/forgot-password` verrät über die Antwortzeit nicht mehr, ob es das Konto
  gibt.** Die Antwort war zwar in beiden Fällen wortgleich, aber nur für ein
  vorhandenes Konto wurde eine SMTP-Verbindung aufgebaut - und die kostet ein
  Vielfaches. Die Antwortzeit liegt jetzt auf einer festen Untergrenze. Das
  deckelt die Auflösung, es beseitigt den Unterschied nicht: Braucht der
  Versand länger als die Untergrenze, ist er wieder messbar. Sauber wäre eine
  Warteschlange.

- **Der Konto-Zähler des Logins ist nicht mehr durch Leerzeichen umgehbar.**
  Der Bezeichner ist zusammengesetzt (`email|ip`), das angehängte Leerzeichen
  stand darin also mittendrin; der Zähler lief auf einen frischen Wert,
  während die Benutzersuche die Adresse dank PAD-SPACE-Collation unverändert
  fand. `RateLimiter` entfernt Whitespace jetzt vollständig, und die Adresse
  wird schon am Rand getrimmt.

- **Sicherheitsabfragen kommen ohne Inline-JavaScript aus.** Der Text wurde
  mit `addslashes()` in ein `onsubmit="return confirm('…')"` geschrieben -
  eine Maskierung, die Anführungszeichen kennt, aber keine Zeilenumbrüche. Ein
  Zeilenumbruch im Wert (etwa im Namen eines Plugins) beendete das
  JS-Stringliteral, der Handler war kaputt und die Abfrage vor dem Aktivieren
  fremden Codes verschwand ersatzlos. Jetzt trägt das Formular ein
  `data-confirm`-Attribut, das `public/js/confirm-submit.js` auswertet - alle
  23 Stellen umgestellt, `addslashes()` kommt im Code nicht mehr vor. Damit
  ist zugleich der letzte Inline-Handler aus den Views verschwunden.

### Behoben

- **`Markdown::parse()` zerlegte URLs mit Unterstrich oder Sternchen.** Die
  Kursiv- und Fett-Regeln liefen nach der Link-Regel über den gesamten Text,
  also auch über das gerade erzeugte `<a href="…">`, und schoben fertige Tags
  in den Attributwert (`href="http://a.com/<em>foo</em>bar"`); ein unpaariges
  Sternchen hinterließ ein hängendes `</em>` darin. Ein Ausbruch aus den
  Anführungszeichen war es nicht - `htmlspecialchars(ENT_QUOTES)` fängt die ab
  -, aber ein kaputter Link. Links werden jetzt vor Bold/Italic erzeugt und
  für deren Dauer durch einen Platzhalter geschützt; zusätzlich muss die URL
  als `http(s)`-URL durchgehen, sonst bleibt sie Text.

### Behoben (Performance)

- **Die Bildauslieferung serialisierte sich selbst.** `/media/horse-image`
  läuft durch den vollen Front-Controller, der für jeden Request eine Sitzung
  startet - und PHPs Standard-Sitzungsspeicher hält die Sitzungsdatei bis zum
  Ende des Requests exklusiv gesperrt. Eine Katalogseite fordert zwei Dutzend
  Bilder über diesen Endpunkt an; statt parallel ausgeliefert zu werden,
  reihten sie sich hintereinander auf. `session_write_close()` vor `readfile()`
  gibt das Schloss frei, sobald die Sichtbarkeitsprüfung durch ist.

- **Der Stammbaum-Cache wird nicht mehr bei jedem Aufruf weggeworfen.**
  `PedigreeBuilder::build()` leerte seine Memoisierung zu Beginn jedes
  Top-Level-Aufrufs, mit der Begründung, dass sonst „zwischen Requests/Tests
  veraltete Daten hängen bleiben" - zwischen Requests kann eine statische
  Eigenschaft das gar nicht. Innerhalb eines Requests kostete es: Die
  Detailseite baut einen Baum, Addons wie `inzuchtkoeffizient` oder
  `genealogie-vergleich` bauen im selben Request weitere über weitgehend
  dieselben Vorfahren, und jeder fing wieder bei null an. Für Tests und
  Import-/Migrationswege gibt es jetzt `PedigreeBuilder::resetCache()`.

- **Das Pferdeformular lädt die Eltern-Auswahl nicht mehr unbegrenzt.**
  „Neues Pferd" und „Pferd bearbeiten" holten die komplette `horses`-Tabelle
  (fünf Spalten je Zeile) und rendern sie zweimal als `<option>`-Liste, das
  Geschlecht erst in der Schleife in PHP gefiltert - bei jedem Aufruf, auch
  wenn niemand die Eltern anfasst. Jetzt gedeckelt; bereits gesetzte Eltern
  werden gezielt nachgeladen, damit die gespeicherte Zuordnung nicht still auf
  „kein Elternteil" zurückfällt.

### Geändert (Prüfkette)

- **pre-commit läuft jetzt in der CI** (`.github/workflows/pre-commit.yml`).
  `.pre-commit-config.yaml` war rein lokal: Wer die Hooks nicht installiert
  hatte - jeder frische Klon, jeder Beitrag von aussen -, umging gitleaks,
  shellcheck, eslint und die Whitespace-Prüflinge vollständig. Ein
  Geheimnis-Scanner, der nur dort läuft, wo ihn jemand eingerichtet hat, ist
  kein Gate, sondern eine Bitte. Der erste erzwungene Lauf hat prompt drei
  Dinge gefunden, die seit Langem unbemerkt lagen (siehe unten).

- **`eslint.config.js` ergänzt.** Der eslint-Hook ist auf v10 gepinnt; seit
  ESLint v9 ist `eslint.config.js` die einzige gesuchte Konfigurationsdatei,
  und es gab keine. Der Hook brach also bei jedem Lauf mit „couldn't find an
  eslint.config file" ab - ein Prüfschritt, der immer rot ist und den niemand
  ausführt, ist von einem, der nicht existiert, nicht zu unterscheiden. Die
  mitgelieferte Fremdbibliothek `public/js/qrcode.js` ist ausgenommen.

- **shellcheck-Funde behoben:** dreimal `A && B || C` in
  `security/checks/10-http-headers.sh` durch `if/else` ersetzt (bei dem
  Kurzmuster läuft C auch, wenn A wahr ist und B fehlschlägt), und die per
  `trap` aufgerufene `teardown()` in `security/run-security-scan.sh` als
  solche gekennzeichnet.

- **Nachlaufende Leerzeichen in 24 Dateien entfernt** - die Bereinigung, die
  der lokale Hook seit jeher gemacht hätte, wenn er gelaufen wäre.

### Sicherheit

- **`security/baseline/sqli-targets.txt` gefüllt.** Die Datei enthielt nur
  einen TODO-Kommentar, der Formular-Crawl aus `60-sqli.sh` findet aber nur,
  was in einem `<form>` steht. Die gesamte Katalogsuche läuft über
  Query-Parameter - also der öffentlich erreichbare, unauthentifizierte
  Lesepfad mit der grössten Angriffsfläche - und wurde vom wöchentlichen
  DAST-Lauf nie angefasst, der trotzdem „bestanden" meldete. Jetzt stehen die
  Filter des Katalogs, die Detail- und Medienrouten sowie die JSON-API-Endpunkte
  drin.

### Hinzugefügt

- **Zeitreihen-Endpunkt `GET /api/stats`** für externe Dashboards (#270).
  Bisher gab es keinerlei Metrik-Historie: `DigestService` liefert zwei
  Live-Zähler per E-Mail, `recordStatus()` speichert nur den letzten
  Schnappschuss, das Admin-Dashboard ist eine Momentaufnahme.
  - Acht Reihen über bereits vorhandene Zeitstempel (Pferdebestand und
    Veröffentlichungen, DSGVO-Anfragen, Audit-Ereignisse, Anmeldeversuche,
    API-Schlüssel, Benutzerkonten), gruppierbar nach Tag, Woche (ab Montag,
    ISO-8601) oder Monat. **Bewusst ohne neue Historien-Tabelle und ohne
    Sammel-Job**: Die Zeitstempel stehen längst in den Fachtabellen, eine
    zweite Ablage müsste befüllt, überwacht und aufgeräumt werden und wäre
    nach einem Rollback still unvollständig.
  - **Neues Recht `stats.view`** (Modul „Statistik-Schnittstelle", ohne
    eigene Oberfläche). Die Zahlen sind betriebsintern — ein Katalog-Schlüssel
    mit `horses.view` kommt hier nicht durch, sonst verrieten
    Login-Fehlversuche ihren Verlauf an jeden Katalog-Integrator. In keiner
    Standardgruppe vorbelegt, der Betreiber vergibt es bewusst.
  - **Lücken sind mit `0` gefüllt.** Sonst zieht Grafana eine Linie über die
    leeren Tage hinweg, und ein Tag ohne Ereignisse sieht aus wie ein Tag, den
    es nicht gab. Dazu ein Deckel von 1500 Kübeln je Antwort, geprüft **bevor**
    die Abfrage läuft — die Füllung erzeugt die Zeilen auch ohne Daten.
  - Ungültige Parameter werden **abgewiesen statt still durch Standardwerte
    ersetzt** (`2026-02-31` und `yesterday` gelten als ungültig): Ein Dashboard
    soll nach einem Tippfehler nichts anzeigen statt plausibler falscher
    Zahlen. `metric` und `interval` landen nie in SQL, sondern werden als
    Schlüssel in feste Definitionen nachgeschlagen.
  - Ohne `?metric=` liefert der Endpunkt den Katalog der verfügbaren Reihen,
    damit die Grafana-Datenquelle ohne Blick in die Doku einrichtbar ist.
  - Kein Prometheus-`/metrics`: Das brächte ein weiteres Composer-Paket und
    ein eigenes Auth-Modell neben dem vorhandenen Bearer-Mechanismus.
    Dokumentiert in `docs/api.md`, inklusive Einrichtung der
    Infinity-Datenquelle.

- **`frame-src` in der Content-Security-Policy**, mit `CAPTCHA_DOMAINS` als
  Erweiterungspunkt für einen externen CAPTCHA-Anbieter (Voraussetzung für ein
  Addon auf Basis der Hooks aus #258). Die Policy hatte bisher **überhaupt kein
  `frame-src`** — es griff der Rückfall auf `default-src 'self'`, und das
  Widget von Turnstile oder hCaptcha (beide rendern in einem iframe) wäre
  lautlos leer geblieben. `TRACKING_DOMAINS` hilft dabei nicht: Es erweitert
  `script-src`/`img-src`/`connect-src`, der Rahmen bliebe gesperrt, das Skript
  lüde und scheiterte danach.
  - Eigener Wert statt `TRACKING_DOMAINS`, weil es zwei verschiedene
    Entscheidungen sind: Wer Tracking zulässt, will damit nicht automatisch
    fremde Rahmen zulassen.
  - `frame-src` wird jetzt **ausdrücklich** gesetzt, auch ohne Konfiguration.
    Gleiche Wirkung wie der Rückfall, aber sichtbar — wer die Policy liest,
    sieht, dass fremde Rahmen gesperrt sind, statt den Fehler anderswo zu
    suchen.

- Katalog: nahtloses Nachladen statt Seitenwechsel (#264). Der bestehende
  AJAX-Pfad hängt die nächste Seite jetzt an, statt die Karten zu ersetzen.
  - **Der „Weitere Pferde laden"-Knopf ist die Bedienung**, der Scroll-Auslöser
    (`IntersectionObserver`) nur Bequemlichkeit obendrauf: Der Knopf ist per
    Tastatur erreichbar, meldet sich über `aria-live` und funktioniert auch,
    wo automatisches Nachladen nie auslöst.
  - **Ohne JavaScript ändert sich nichts**: Der Nachlade-Block bleibt
    ausgeblendet, die serverseitige Seiten-Navigation bleibt vollwertig. Sie
    wird erst ausgeblendet, wenn das Skript übernimmt — zwei Bedienelemente
    für dieselbe Sache nebeneinander wären widersprüchlich.
  - Die AJAX-Antwort führt jetzt `page`, `total_pages` und `has_more`; der
    Client muss `CATALOG_PER_PAGE` nicht nachbauen.
  - Die Adresszeile folgt der zuletzt geladenen Seite über `replaceState` —
    mit `pushState` bräuchte der Zurück-Knopf so viele Klicks, wie nachgeladen
    wurde, um die Seite überhaupt zu verlassen.
  - Vier neue Sprachschlüssel in **allen zwölf** mitgelieferten Sprachen.

- Minimal-Layout für einbettbare Ansichten und eine **Domain-Allowlist** für
  die Frame-Sperre (#260). Voraussetzung für ein Embed-Widget als Addon.
  - `?embed=1` am Katalog rendert `layout_embed.php`: ohne Kopfbereich,
    Navigation und Fußzeile, aber **mit** Theme-Variablen, `style.css` und dem
    Darkmode-FOUC-Fix — ein iframe erbt kein CSS von der einbettenden Seite,
    und er rendert eigenständig. Ohne Tracking-Code (er gehört nicht in eine
    fremde Seite hinein, deren Einwilligungsbanner nichts von ihm weiß) und
    mit `noindex`.
  - `BaseController::render()` und `PluginPage::render()` nehmen dafür ein
    `$embed`-Flag — der eigentliche Anwendungsfall sind Addon-Seiten.
  - **Neu: `EMBED_ALLOWED_DOMAINS`** (Env oder `db_config.php`, Muster wie
    `TRACKING_DOMAINS`). **Im Auslieferungszustand leer — dann bleibt die
    Frame-Sperre auch für Embed-Ansichten bestehen.** Das Minimal-Layout
    lockert von sich aus nichts; `?embed=1` ist eine Darstellungsfrage.

- DSGVO-Modul: manuelle Personenzuordnung, wenn die automatische Suche nichts
  findet (#266). Bisher waren die Anonymisieren-/Löschen-Schaltflächen in
  `if (!empty($req['matching_persons']))` verschachtelt — bei null Treffern gab
  es **keinen** Weg, die betroffene Person trotzdem zu finden, und die Anfrage
  blieb auf `pending` liegen. Der Automatch vergleicht wörtlich und scheitert
  schon an abweichender Schreibweise, einem Tippfehler oder einem geänderten
  Namen; bei einem Verfahren, dessen Zweck die Einhaltung gesetzlicher Fristen
  ist, ist das der ungünstigste Ausgang.
  - Neue Suche `/admin/gdpr/search-persons` (Admin-only, JSON) mit `LIKE` und
    Trefferdeckel 50 — ausdrücklich **kein** Auswahlfeld, das den kompletten
    Personenbestand lädt.
  - Die Suche findet auch **weich gelöschte** Datensätze und kennzeichnet sie:
    Sie sind aus der Oberfläche verschwunden, ihre personenbezogenen Daten
    stehen aber weiter in der Tabelle. Wer Löschung verlangt, hat auch auf
    diese Anspruch.
  - **Auskunftsanfragen** (Art. 15) bekommen erstmals überhaupt ein Matching —
    aber bewusst ohne Löschen/Anonymisieren, sondern mit dem Weg zum
    Datensatz. Auskunft ist nicht Löschung.

- Einbettungsschutz für Pferdefotos (#262). Sie werden jetzt über
  `/media/horse-image` ausgeliefert statt als statische Datei.
  - **`Cross-Origin-Resource-Policy: same-origin`** ist die eigentliche Sperre:
    Sie wird vom Browser durchgesetzt und ist von der einbettenden Seite nicht
    umgehbar — anders als ein Referer, den die einbettende Seite selbst
    bestimmt.
  - Eine **Referer-Prüfung** deckt die Clients ab, die CORP nicht kennen. Ein
    *leerer* Referer bleibt bewusst erlaubt, sonst bräche direktes Aufrufen
    einer Bild-URL, Lesezeichen und jeder Browser, der den Referer
    unterdrückt.
  - **Nebenbefund mit behoben:** Als statische Datei war ein Foto unabhängig
    von `is_published` abrufbar — das Bild eines unveröffentlichten Pferdes lag
    offen, sobald jemand die URL kannte. Jetzt gelten dieselben
    Sichtbarkeitsregeln wie für die Detailseite.
  - Bedingte Anfragen (`ETag`/`Last-Modified` → 304) und `Cache-Control` mit
    einem Jahr: Die Auslieferung über PHP kostet damit kein Browser-Caching.

- Neuer Filter-Hook `horse.edit_sections` (#255): das Admin-Gegenstück zu
  `horse.detail_sections`. Addons können damit einen eigenen Abschnitt in das
  Bearbeitungsformular eines Hengstes hängen und bekommen die `horse_id` aus
  dem Aufrufkontext — bisher gab es dafür keinen Weg, weshalb Addons eigene
  Verwaltungsseiten mit einer Auswahl über den gesamten Pferdebestand bauten
  (Anlass: Addons#87 lud dafür bei jedem Seitenaufruf alle Pferde als
  `<select>`). Der Hook feuert bewusst nur beim Bearbeiten, nicht beim Anlegen
  (dort gibt es noch keine ID), und die Abschnitte werden **außerhalb** des
  Kern-Formulars gerendert: Verschachtelte `<form>` sind ungültiges HTML, und
  ein Speichern über den Kern-POST liefe nur gegen `horses.edit` statt gegen
  die Berechtigung des Addons. Der Datenvertrag weicht deshalb bewusst von
  `horse.detail_sections` ab (roher Datensatz ohne Sichtbarkeitsfilter, ohne
  `station_*`-Felder, ohne `deleted_at`-Filter) — dokumentiert in
  `docs/plugin-development.md`, abgesichert durch
  `tests/Functional/HorseEditSectionsHookTest.php`.

- Bundesland/Kanton und strukturierte Deckstations-Adresse (#256,
  SCHEMA_VERSION 4). Bei DACH-weiten Zuchtdaten reichen Land und PLZ oft nicht,
  um Herkunft oder Zuständigkeit (Landesverband) einzuordnen.
  - `persons.state` als Freitext analog `country` — bewusst ohne
    ISO-3166-2-Prüfung und ohne Helfer-Analogon zu `CountryFlag`:
    Bundesland- und Kantonsnamen sind in DACH uneinheitlich geschrieben, eine
    Validierung würde mehr korrekte Eingaben ablehnen als falsche. Das Feld ist
    **öffentlich** wie `city`/`country` und damit auch im
    `horse.detail_sections`-Payload. Die Trennlinie im Datenmodell ist nicht die
    Feldanzahl, sondern die Art der Angabe: Was eine Sendung zustellbar macht
    (Straße, Hausnummer, PLZ, E-Mail), bleibt intern; die grobe geografische
    Verortung ist öffentlich. Ein Bundesland ist gröber als der ohnehin
    sichtbare Ort. Die DSGVO-Anonymisierung nullt es mit.
  - `breeding_stations` bekommt erstmals überhaupt eine strukturierte Anschrift
    (`street`, `house_number`, `postal_code`, `city`, `state`, `country`) —
    bisher gab es dort nur ein einziges Freitextfeld und nicht einmal ein
    `country`. Anders als bei Personen ist hier alles öffentlich: eine
    Deckstation ist eine Geschäftsadresse, keine Privatperson.
  - Das alte Freitextfeld `breeding_stations.address` **bleibt bestehen** und
    wird **nicht** automatisch zerlegt. Der Bestand ist real mehrzeilig
    (`"Weideweg 1\n24000 Kiel"`), eine Zerlegung wäre geraten — dieselbe
    Entscheidung wie bei den Personendaten in #188. Angezeigt wird der Freitext
    weiterhin, solange die Einzelfelder leer sind; ohne diesen Rückfall wäre
    beim Ausrollen die Anschrift jeder Bestandsstation schlagartig von der
    öffentlichen Seite verschwunden. Das Admin-Formular hält das Feld
    bearbeitbar, damit Altbestand übertragen und danach geleert werden kann.
    Die Erweiterung ist damit rein additiv — `station_address` bleibt
    unverändert Teil des dokumentierten Plugin-Payloads.
  - Der DSGVO-Test prüft die zu nullenden Felder jetzt anhand der tatsächlichen
    Spalten von `persons` statt anhand einer aufgezählten Liste. Eine Aufzählung
    prüft nur, was beim Schreiben des Tests bekannt war — genau so wäre `state`
    ungeprüft durchgerutscht, und eine Anonymisierungslücke meldet weiterhin
    Erfolg.

- Bot-/Spam-Schutz für das öffentliche DSGVO-Portal (#258, baut auf der
  Vorarbeit aus #254 auf). `POST /dsgvo` ist ohne Anmeldung erreichbar und löst
  je angenommener Anfrage eine Zeile in `gdpr_requests` **und** eine echte
  Benachrichtigungs-E-Mail an die Verwaltung aus; abgesichert war der Endpunkt
  bisher allein durch ein IP-Rate-Limit, das bei DB-Fehlern bewusst fail-open
  ist. Jetzt vier unabhängige Schichten: CSRF, zwei getrennte IP-Zähler
  (`dsgvo_attempt` 20/h bremst das Durchprobieren, `dsgvo_request` 3/h begrenzt
  angenommene Anfragen — getrennt, damit ein Tippfehler nicht das kleine
  Kontingent echter Anfragen aufbraucht), ein Honeypot-Feld und ein CAPTCHA.
  Die beiden letzten kommen ohne Datenbank aus und greifen deshalb genau dann
  weiter, wenn das Rate-Limit ausfällt.
  - Das CAPTCHA ist eine Rechenaufgabe, deren Lösung ausschließlich
    serverseitig in der Session liegt. Single-Use (auch ein Fehlversuch
    verbraucht die Aufgabe), 15 Minuten gültig, mindestens 3 Sekunden
    Ausfüllzeit, und **in Worten gestellt** („sieben plus fünf"), damit sie
    nicht per Zahlen-Regex aus dem HTML lösbar ist. Zahlwörter in allen zwölf
    Sprachen.
  - **Bewusst kein Drittanbieter als Standard:** Ausgerechnet auf dem Formular,
    mit dem Betroffene ihre Rechte aus Art. 15/17 DSGVO geltend machen, wäre
    die Übertragung von IP-Adresse und Browser-Fingerprint an einen weiteren
    Empfänger kaum zu rechtfertigen. Die eingebaute Aufgabe braucht weder
    Schlüssel noch Netzzugang noch eine CSP-Lockerung.

- Neue Erweiterungspunkte `captcha.providers`, `captcha.render` und
  `captcha.verify` (#258). Damit lässt sich ein Fremdanbieter (Cloudflare
  Turnstile, hCaptcha) als **Addon** nachrüsten, wenn ein Betreiber ihn
  ausdrücklich will — die Auswahl trifft der Admin unter Systemeinstellungen.
  Bisher gab es überhaupt keinen Hook auf einem öffentlichen Formular; ein
  CAPTCHA-Addon war schlicht nicht andockbar.
  Antwortet der gewählte Anbieter nicht — Addon deaktiviert, deinstalliert oder
  abgestürzt —, prüft der Kern wieder mit seiner eigenen Aufgabe. Weder
  fail-open (Formular ungeschützt) noch hartes Blockieren (Betroffene kämen
  nicht mehr an ihre Auskunft) wäre hier vertretbar; dass es diesen dritten Weg
  gibt, ist der Grund, den Standard im Kern zu halten statt ihn selbst zum
  Addon zu machen.

### Geändert

- Authentifizierung, Rechteprüfung und Antwortform der JSON-API liegen jetzt
  in `App\Controllers\JsonApiController`, von dem `ApiController` und der
  neue `StatsApiController` erben. Läge das Lesen des Bearer-Headers an zwei
  Stellen, käme eine spätere Härtung irgendwann nur an einer davon an.
  Verhalten von `/api/horses` unverändert.

- Ladeverhalten von Skripten, Stylesheets und Bildern optimiert (#263):
  - **Katalogbilder laden `lazy`**, ebenso die Vorschaubilder der
    Hengstverwaltung. Beide Stellen geben ihre Bildhöhe fest vor, es entsteht
    also kein Layout-Sprung. Das **Hero-Foto der Detailseite bleibt bewusst
    eager** und bekommt stattdessen `fetchpriority="high"`: Es ist dort das
    LCP-Element, `lazy` hätte die wahrgenommene Ladezeit verschlechtert.
  - **Die drei nicht-kritischen Skripte** (Katalogfilter, Pedigree-Zoom,
    Darkmode-Umschalter) liegen jetzt unter `public/js/` und werden mit
    `defer` geladen. Sie standen vorher als Inline-Blöcke im HTML — `defer`
    daran zu schreiben wäre wirkungslos geblieben, das Attribut gilt laut
    HTML-Standard nur für Skripte mit `src`. Nebeneffekt: Die Dateien werden
    jetzt über Seitenaufrufe hinweg vom Browser zwischengespeichert.
  - **Der Darkmode-FOUC-Fix bleibt unverändert inline und synchron im
    `<head>`** (#91) — er muss vor dem ersten Rendern laufen.
  - **Das Schriften-Stylesheet des Fremdhosts blockiert das Rendern nicht
    mehr** (`media="print"` + `onload`, mit `<noscript>`-Rückfall). `style.css`
    bleibt bewusst blockierend: asynchron geladen zeigte die Seite garantiert
    einmal ungestylt.

- `X-Frame-Options` wird nur noch von PHP gesetzt, nicht mehr zusätzlich in
  `public/.htaccess`. Der Header kann keine Allowlist ausdrücken (`ALLOW-FROM`
  ist zurückgezogen), die Freigabe läuft deshalb über CSP `frame-ancestors` —
  und Apache setzt seine `Header`-Direktiven nach PHP, hätte den für eine
  Embed-Antwort entfernten Header also wieder angefügt und die Freigabe still
  aufgehoben.

- Die Content-Security-Policy wird in `App\Security\ContentSecurityPolicy`
  aufgebaut statt als Literal in `config/config.php`. Es gibt jetzt zwei
  Fassungen, die sich in einer Direktive unterscheiden; zwei getrennte Literale
  wären die Bauart, die auseinanderdriftet.

- `public/uploads/.htaccess` setzt CORP und `nosniff` zusätzlich für den
  statischen Restweg (Bestandslinks, Addons, die den rohen Spaltenwert
  rendern). **Nur für Apache** — der eigentliche Schutz liegt bewusst im
  Anwendungscode, weil eine nginx-Installation von `.htaccess` nichts hat und
  die Testsuite (`php -S`) sie nicht auswertet.

- Fußzeile (#257): Betreiber- und Framework-Copyright stehen jetzt in zwei
  getrennten Blöcken, jedes unmittelbar über den Links, die zu ihm gehören —
  Betreiber-© über Impressum/Datenschutz/DSGVO (Angaben zur Instanz),
  Framework-© über Handbuch/Austausch/Fehlermeldung/Lizenz (Angaben zum
  Projekt). Vorher standen beide Copyrights zusammen in einer Zeile und ihre
  Links darunter, ohne erkennbare Zuordnung. Die inhaltliche Trennung war als
  bewusste Entscheidung schon dokumentiert (#199, § 13 UrhG / AGPL-3.0 § 5(d)),
  nur die Darstellung fasste beides zusammen. Die Tagline hängt am
  Framework-Block, weil sie das Projekt beschreibt und nicht die Installation.
  Rein visuell über Blockabstand gelöst, ohne Trennlinie und ohne Spalten —
  die brächten bei schmalen Viewports nur Umbruchprobleme. Keine neuen
  Übersetzungsschlüssel, keine Backend-Änderung.

### Behoben

- Der Testserver der Functional-Suite bricht jetzt ab, wenn sein Port schon
  belegt ist, statt still gegen die fremde Instanz zu testen. Der Port ist
  fest (8767), und die Addons-Suite startet über den vendorierten Kern
  denselben Server: Läuft eine zweite Suite an, während die erste lebt,
  kann `php -S` nicht binden - `proc_open()` lieferte trotzdem eine
  Ressource, und die Bereitschaftsprüfung sah nur, dass *irgendwer* auf dem
  Port antwortet. Die Suite lief dann komplett gegen die fremde Anwendung
  samt deren Datenbank. Das Fehlerbild führte in die Irre: `/login` statt
  `/2fa/setup` bei der Ersteinrichtung, danach "Table users doesn't exist"
  trotz frisch angelegter Datenbank - es sah nach einem Schema-Problem aus
  und war ein Portproblem. Jetzt ein klarer Abbruch mit Hinweis auf die
  Ursache und `ss -ltnp | grep 8767`; zusätzlich wird geprüft, ob der eigene
  Subprozess überhaupt noch läuft. Das zählt besonders für den nächtlichen
  `devhost-tests`-Lauf, der Framework, Addons und E2E binnen Minuten prüft
  und unbeaufsichtigt Issues meldet - "konnte nicht prüfen" und "geprüft,
  ist kaputt" sind verschiedene Aussagen.

- `ApiStatsTest::testRequiresAnApiKey` erzwingt die Ersteinrichtung, bevor es
  die 401-Antwort prüft. Ohne das antwortet eine frische Datenbank auf jede
  Route mit dem Setup-Redirect (302), und der rein anonyme Test war von der
  Ausführungsreihenfolge abhängig - im vollen Lauf grün, allein auf frischer
  Datenbank rot.

- `storage/logs/audit_errors.log` wird nicht mehr versioniert. `AuditLogger`
  fällt bei nicht erreichbarer Datenbank auf eine Datei zurück und schreibt
  dorthin — jeder Testlauf erzeugte dadurch einen Diff im Arbeitsverzeichnis,
  und die Repo-Fassung enthielt bereits 14 Zeilen Fehlermeldungen aus fremden
  Testläufen. Das Verzeichnis bleibt über `.gitkeep` versioniert, sein Inhalt
  nicht (dieselbe Bauart wie `var/` und `plugins/`).

- DSGVO-Formular meldete stille Datenverluste als Erfolg (#258): Ungültige
  Eingaben (fehlerhafte E-Mail-Adresse, unbekannter Anfrage-Typ) wurden
  verworfen, dem Absender aber trotzdem `?success=1` gemeldet — eine echte
  Betroffenen-Anfrage konnte so unbemerkt verlorengehen. Jetzt serverseitige
  Validierung inklusive Feldlängen, mit Fehlermeldung und **ohne Verlust der
  bereits eingegebenen Werte**: Eine lange Anfrage nach einem Rechenfehler noch
  einmal tippen zu müssen, ist der sicherste Weg, dass jemand sein
  Auskunftsrecht am Ende nicht wahrnimmt.

- Dark Mode: Kontrastverstöße auf der öffentlichen Oberfläche behoben
  (Regression seit v0.5.0, #248). `color-scheme` folgt jetzt dem Theme,
  damit Browser-eigene Bedienelement-Farben (UA-Buttontext) im Darkmode
  nicht mehr schwarz auf dunklen Theme-Flächen stehen (betraf Plugin-Buttons
  wie „☆ Merken" mit 1,44:1 und „QR-Code anzeigen" mit 1,26:1). Die
  Footer-Links nutzen wieder `--footer-link-color` statt der globalen
  Inhalts-Linkfarbe (Spezifität, im hellen Theme nur 1,8:1 auf der
  Markenfläche). Der E2E-Kontrast-Audit versteht zusätzlich moderne
  Farb-Serialisierungen (`color(srgb …)`, `oklab(…)` aus `color-mix`) und
  misst ohne CSS-Transitions - der gemeldete Wert 1,52 für
  `btn-nav-abgrenzung` war ein Messfehler des Audits (real ~8,6:1).


## [0.5.0] – 2026-08-11

### Hinzugefügt

- Wartungsmodus im Kern (#232): Werkzeuge (z. B. der Datenbank-Import des
  Addons `datenmigration`) können über `App\Service\Maintenance::enable($grund)`
  / `disable()` eine Marker-Datei `var/wartung.lock` setzen; ein früher Check
  im Bootstrap beantwortet dann jeden Request mit HTTP 503 samt `Retry-After`
  und schlichter, übersetzter Hinweisseite - vor Router und Datenbank, damit
  die Sperre auch bei halb eingespielter Datenbank greift. Admin-Sessions sind
  bewusst nicht ausgenommen (Begründung im Code, siehe `Maintenance::guard()`).
- Schema-Migration als aufrufbare Klasse `App\Service\SchemaMigrator` (#230):
  `run()` liefert die durchgeführten Schritte, `storedVersion()`/`isUpToDate()`
  machen den Stand abfragbar; `database/migrate.php` ist nur noch ein dünner
  CLI-Wrapper. Restore-/Import-Wege können Dumps älterer Kern-Versionen damit
  ohne `shell_exec` auf den aktuellen Stand heben.
- Streamender Datenbank-Dump `DatabaseDumper::dumpTo(callable)` (#231) mit
  konstantem Speicherbedarf; `dump(): string` bleibt als kompatibler Wrapper.
- Externes Backup kann Uploads mitsichern (#233): Opt-in-Einstellung
  "Hochgeladene Dateien mitsichern", tar(.gz)-Archiv von `public/uploads`
  über den neuen streamenden ustar-Schreiber `App\Service\TarArchive`,
  getrennte Aufbewahrungsrotation für `backup-*`/`uploads-*`.
- Streamender Datei-Upload in allen drei Backup-Zielen (#237):
  `BackupTarget::putObjectFromFile()` lädt Dump- und Uploads-Archive direkt
  aus der Datei (S3 Single-PUT mit `hash_file`-SHA256, FTPS `ftp_fput`,
  WebDAV über rohen TLS-Socket) - der Speicherbedarf der gesamten
  Backup-Kette ist damit unabhängig von der Instanzgröße.
- Kastrationsdatum als eigenes Sachdatum `horses.castration_date` (#239)
  samt Migrationsschritt, Formularfeld (nur bei Wallach eingeblendet) und
  Anzeige auf der Detailseite.
- Länderflaggen (#240): `App\Helper\CountryFlag` mappt Ländernamen
  (deutsch/englisch, tolerant) und ISO-Codes auf Flaggen-Emoji; Anzeige mit
  Tooltip neben Züchter/Besitzer/Halter auf der Pferde-Detailseite und in
  der Personenverwaltung.

### Geändert

- Öffentliche Pferde-Detailseite neu gegliedert (#242): Hero-Karte mit Foto
  (Platzhalter statt Layout-Sprung), Identitätszeile und zweispaltigem
  Steckbrief; danach thematische Karten Abstammung, Leistung & Auszeichnungen
  (Plugin-Sektionen), Zucht & Personen und Beschreibung. Die Deckstation
  steht im Steckbrief nur noch als Link, die Historie im Personen-Verlauf.

### Behoben

- Die CLI-Skripte `database/migrate.php`/`seed.php`/`reset.php` luden keine
  App-Klassen mehr (fehlender Autoloader) und waren damit unbenutzbar (#236).
- Schema-Drift beseitigt: `users.passkeys`, `plugins.dir_stamp`/`source`,
  `api_keys.issued_session_version` und vier `horses`-Indizes fehlten in
  `database/schema.sql`; ein neuer Drift-Test verhindert Wiederholung (#236).

## [0.4.1] – 2026-08-10

### Behoben

- Benutzerverwaltung: Ein (serverseitig korrekt verhinderter) Versuch, das
  eigene Konto zu löschen, meldete trotzdem „Aktion erfolgreich
  ausgeführt" - jetzt eigener Fehler-Redirect mit der Meldung „Das eigene
  Konto kann nicht gelöscht werden." (#228)

### Hinzugefügt

- Functional-Testklasse für die Benutzerverwaltung (sieben Abläufe:
  Anlegen/Validierung, Bearbeiten inkl. Gruppen, Soft-Delete mit
  Session-Ende, Selbstschutz, Zugriffsschutz/CSRF, 2FA-Reset) - die in der
  README dokumentierte Lücke „Noch nicht abgedeckt: Benutzerverwaltung"
  ist damit geschlossen (#227)

### Geändert

- README: Statuszeile zeitlos formuliert (verwies noch auf v0.2.0) und
  Testsuite-Beschreibung aktualisiert (#226, #227)

## [0.4.0] – 2026-08-10

Update-System denkt Addons mit (Übersicht, Warnungen, Autoupdate aus
Release-Tags, Pflicht-Obergrenze im Manifest), Plugin-Seiten rendern im
Haupt-Layout, zehn neue Sprachen samt Dropdown-Umschalter und wählbaren
aktiven Sprachen, kontrastsichere Footer-/Button-Farben, Framework-
Autorenvermerk, DDG-Korrektur und wählbare Digest-Empfängergruppen.
Dazu alle dreizehn Framework-Befunde des wöchentlichen Bug-Scans
(#212–#224): härteres Addon-Autoupdate, versionierte Schemapflege,
API-Schlüssel-Entzug beim Passwort-Reset und eine Reihe von Daten- und
Performance-Korrekturen.
**Enthält einen Breaking Change** (Pflichtfeld `core_supported_max` in
Addon-Manifesten, siehe unten) - die offiziellen Addons ziehen mit ihrem
Release v0.4.0 gleich.

### Hinzugefügt

- Empfängergruppen des E-Mail-Digests sind wählbar: Auf der
  Digest-Einstellungsseite lässt sich je Gruppe anhaken, wer den Bericht
  bekommt (Mehrfachauswahl, mindestens eine; Standard bleibt Admin +
  Editor, Bestandsinstallationen verhalten sich unverändert). Der
  „keine Empfänger"-Fehler nennt jetzt die konfigurierten Gruppen
- Zehn weitere Sprachen für die öffentlichen Seiten: Dänisch, Niederländisch,
  Französisch, Luxemburgisch, Italienisch, Tschechisch, Polnisch, Norwegisch
  (Bokmål), Schwedisch und Finnisch - jeweils der vollständige Schlüsselsatz
  aus `de.php` inkl. `format.date` je Locale; maschinell erstellte
  Erstübersetzungen, im Kopfkommentar als solche gekennzeichnet (#198)
- Sprachumschalter im Footer ist jetzt ein beschriftetes Dropdown (zwölf
  Sprachen mit Eigennamen, aktive Locale vorausgewählt, `<noscript>`-Knopf
  für Besucher ohne JavaScript); Mechanik unverändert `?lang=xx` +
  Session-Übernahme (#198)
- Vollständigkeits-Gate `tests/Unit/I18n/LocaleCompletenessTest.php`: jede
  registrierte Locale muss den kompletten `de.php`-Schlüsselsatz abdecken,
  Platzhaltermengen müssen übereinstimmen, `format.date` muss brauchbar
  sein, maschinelle Übersetzungen müssen gekennzeichnet sein; `lang/` und
  Registrierung dürfen nicht auseinanderlaufen (#198)
- Aktive Sprachen wählbar: In den Systemeinstellungen lässt sich je Sprache
  abschalten, ob sie im Sprachumschalter angeboten und per `?lang=`
  angenommen wird (Standard: alle; Deutsch als Quellsprache und die
  Standardsprache sind immer aktiv; die Sprachdateien bleiben
  installiert) (#198)
- `App\Plugin\PluginPage::render()`: Plugin-Seiten rendern im zentralen
  Haupt-Layout - mit Header, Navigation, Footer, Theme-Umschalter und den
  admin-konfigurierten Markenfarben, statt als eigenständige, unthemebare
  HTML-Dokumente. Das Referenz-Plugin nutzt den Dienst auf allen drei
  Seiten; neuer Doku-Abschnitt „Theming & Darkmode für Plugin-Seiten" in
  docs/plugin-development.md (inkl. Marker-Konvention für bewusste
  Ausnahmen wie Druckansichten); statischer Lint-Test verhindert den
  Rückfall des Demo-Plugins in eigenständige Dokumente (Addons#66)
- Addon-Autoupdate für das offizielle Repo (#197, Stufe 2): Beim
  Kern-Update werden die aus dem offiziellen Repo installierten Addons
  automatisch auf den zur Ziel-Linie passenden Release-Stand mitgezogen
  (Reihenfolge Pflicht-Backup → Kern → Addons; Addon-Fehler brechen das
  Kern-Update nicht ab und stehen im Audit-Log). Auf der Update-Seite
  lässt sich jedes Addon mit offenem Update einzeln innerhalb der
  laufenden Kern-Linie aktualisieren. Fremd-Repos bleiben ausdrücklich
  manuell; die Freigabe-Logik (Re-Approval) ist unverändert
- Addon-Store und Autoupdate lesen für das offizielle Repo den besten
  Release-Tag `vX.Y.z` zur Kern-Linie statt des Branch-HEAD (Fallback auf
  den Branch, solange kein passender Release existiert) - ein halb
  fertiger `main`-Stand kann nicht mehr auf Produktivinstanzen landen
  (#197, Stufe 3; Release-Prozess im Addons-Repo: Addons#65)
- Update-Seite denkt Addons mit (#197, Stufe 1): `/admin/updates` zeigt je
  installiertem Addon die Katalog-Version des offiziellen Repos (aus dem
  Store-Cache, netzwerkfrei) und die Kompatibilität - geprüft gegen die
  laufende UND gegen die Zielversion eines verfügbaren Kern-Updates; vor
  dem Einspielen warnt die Seite, welche aktiven Addons das Update
  deaktivieren würde. Das Dashboard zählt offene Addon-Updates an der
  Update-Kachel
- Neues optionales Manifestfeld `core_supported_max` ("Major.Minor"):
  höchste unterstützte Kern-Linie eines Addons. Läuft ein neuerer Kern,
  gilt das Addon als inkompatibel; die Angabe wird mit dem Addon-Autoupdate
  zur Pflicht (Formatprüfung greift schon jetzt). `core_compatibility`
  bleibt bewusst Ein-Operator-Format - Bereichs-Syntax wäre fail-closed
  inkompatibel (#197)
- Der bisher stumme Kompatibilitäts-Skip beim Plugin-Laden ist erklärbar:
  `/admin/plugins` nennt zum „Inkompatibel"-Badge jetzt die Begründung
  (z. B. „unterstützt höchstens Kern 0.3, geprüft gegen 0.4.0") (#197)
- `App\Helper\ColorContrast`: WCAG-Kontrastrechnung (Hex-Parsing, Ratio,
  `readableTextOn()`) für die admin-konfigurierbaren Markenfarben; von
  `layout.php` zur Laufzeit genutzt und per Unit-Test abgesichert, dass die
  gelieferte Textfarbe für jede Fläche ≥ 4,5:1 erreicht (#196)
- Kontrast-Gates: neuer Unit-Test rechnet die Theme-Defaults aus
  `style.css` nach (inkl. erzwungener Wortgleichheit der beiden
  Darkmode-Zwillingsblöcke), und der E2E-Parcours prüft Footer und
  Nav-Buttons zusätzlich gegen absolute WCAG-Schwellen in beiden Themes -
  der bisherige Dark-Audit war regressions-gescoped und für Farben blind,
  die in beiden Themes gleich sind; die `darkmode`-Phase läuft jetzt auch
  im E2E-Nachtlauf (#196)
- Footer zeigt neben dem Betreiber-Copyright den Autorenvermerk des
  Frameworks („Framework © 2026 Tim Heyne", verlinkt) - sichtbare
  Namensnennung nach § 13 UrhG und Teil der „Appropriate Legal Notices"
  der AGPL-3.0 (§ 5(d)); neuer Sprachschlüssel
  `footer.framework_copyright`, README um Lizenz-/Copyright-Abschnitt
  ergänzt (#199)
- Plugin-`install()`-Hook: Der PluginManager ruft eine öffentliche
  `install()`-Methode des Plugins bei der Aktivierung und nach einem
  Addon-Update auf - einmalige Einrichtung wie Tabellenanlage läuft damit
  nicht mehr in jedem Request (Addons#75)
- API-Schlüssel-Verwaltung im Benutzer-Formular: ausgestellte Schlüssel
  werden mit Label, Anzeige-Präfix, Ausstellungs- und letztem
  Nutzungszeitpunkt gelistet und lassen sich gesammelt widerrufen
  (auditiert) (#217)
- Functional-Absicherung der Katalog-Sichtbarkeitsgrenzen: Züchter-,
  Besitzer- und Deckstations-Filter können keine unveröffentlichten
  Personen/Stationen verraten, unveröffentlichte Pferde erscheinen weder
  im Katalog noch auf der Detailseite (#223)
- SSO-Negativtests: unbekannte, unbestätigte und soft-gelöschte Konten
  werden bei der Anmeldung über den Test-Identitätsanbieter nachweislich
  abgewiesen (#216)

### Geändert

- **Breaking:** `core_supported_max` ist jetzt Pflichtfeld in
  Addon-Manifesten - Manifeste ohne (gültige) Major.Minor-Angabe werden
  abgewiesen: Installation über Store und manuellen Weg verweigert, ein
  bereits installiertes Addon gilt als inkompatibel und wird nicht
  geladen (sichtbar mit Begründung statt still, #197). Die Manifeste des
  offiziellen Addons-Repos werden mit Addons#65 umgestellt
- **Breaking:** Manuell kopierte oder per Branch installierte Plugins
  benötigen nach einem Versionswechsel künftig die erneute Admin-Freigabe
  (bisher galt nur eine Inhaltsänderung bei gleicher Version als
  freigabepflichtig) (#212)
- Schemapflege ist versioniert (#213): Der Verbindungsaufbau vergleicht
  eine persistierte `schema_version` mit dem Code-Stand - stimmen sie
  überein, kostet das eine einzige Abfrage statt sämtlicher
  `ALTER`-/Index-Prüfungen je Request; Migrationen laufen nach einem
  Update genau einmal
- Blutlinien-Vorschlagssuche mit Vorfilter statt Kreuzprodukt (#215):
  Kandidaten kommen gezielt über neue Indizes auf `(deleted_at, sire_id)`
  bzw. `(deleted_at, dam_id)`; ein Test-Orakel belegt identische
  Vorschläge zur alten O(n²)-Logik
- Papierkorb-Leerung löscht chargenweise (ein `DELETE … WHERE id IN (…)`
  je 500er-Charge in einer Transaktion) statt Zeile für Zeile;
  `before_delete`-Hooks feuern unverändert je Pferd (#222)
- Katalog: Die vier Filter-Dropdown-Abfragen laufen nur noch beim vollen
  Seitenaufbau statt bei jedem AJAX-Filterschritt, und die
  `DISTINCT`-Listen für Farbe/Rasse nutzen neue Indizes statt Full Table
  Scans (#221)
- Plugin-Freigabeprüfung je Request über einen billigen
  Verzeichnis-Stempel (max. Änderungszeit, Dateianzahl, Gesamtgröße); der
  volle SHA-256-Fingerabdruck läuft nur noch bei Abweichung oder
  Freigabe - fail-closed wie bisher (#224)

### Behoben

- Impressum-Platzhalter verweist auf § 5 DDG statt auf das zum 14.05.2024
  außer Kraft getretene TMG; der Sprachschlüssel heißt jetzt
  `legal.impressum_section_ddg` (ein vom Betreiber gepflegtes
  `impressum_text` ist nicht berührt) (#200)
- Footer-Kontraste: Text-/Linkfarbe des Footers werden nicht mehr aus den
  beiden frei wählbaren Markenfarben kombiniert (im Extremfall 1,59:1),
  sondern aus abgeleiteten, kontrastsicheren Variablen - im hellen Theme aus
  der neu berechneten Textfarbe `--on-primary` (Weiß oder Schwarz, je nach
  Luminanz der Primärfarbe, garantiert ≥ 4,5:1), im Darkmode aus den
  Theme-Flächenfarben; Footer-Links sind zur Unterscheidung durchgängig
  unterstrichen (#196)
- Admin-Portal-Button: Insel-Stile (`.nav-btn-admin-*` inline in
  `layout.php`) entfernt und auf die gemeinsamen Button-Klassen
  (`.btn`/`.btn-secondary` plus neuer Modifier `.btn-nav`) zurückgeführt;
  Textfarbe kommt aus `--on-primary` statt hartem Weiß, der Rahmen hebt die
  Fläche im Darkmode ≥ 3:1 von der Kopfzeile ab (#196)
- Deckstations-Verknüpfung überlebt Personen-Speicherungen: Ein beim
  Bearbeiten geleerter Personen-Block setzt die verknüpfte Bestandsstation
  nicht mehr still zurück; entfernt wird sie nur noch ausdrücklich (#214)
- Plugin-Seiten respektieren die aktiven Sprachen: `?lang=` auf eine
  deaktivierte Locale wird zentral verworfen (eine Regel für
  `BaseController` und `PluginPage`) und nicht mehr in die Session
  übernommen; eine inaktiv gewordene Session-Locale fällt auf die
  Standardsprache zurück und wird bereinigt (#220)
- Addon-Überschreiben ist atomar: Die neue Fassung wird vollständig in ein
  Staging-Verzeichnis entpackt und erst dann per `rename` getauscht
  (Rollback bei Aktivierungsfehlern) - zuvor konnte ein fehlgeschlagener
  Kopiervorgang das alte Addon gelöscht zurücklassen (#219)

### Sicherheit

- Addon-Autoupdate installiert ausschließlich von Release-Tags des
  offiziellen Repos; der stille Fallback auf den Branch-HEAD entfällt
  (klare Fehlermeldung statt ungeprüftem Zwischenstand), installierte
  Quellen werden auf `owner/repo@tag` gepinnt (#212)
- API-Schlüssel verlieren beim Passwort-Reset ihre Gültigkeit: Jeder
  Schlüssel ist an die `session_version` seines Besitzers gekoppelt -
  dieselbe Entzugs-Kette, die bei einem Reset bestehende Sessions
  beendet (#217)
- Rechte-Kopie auf die öffentliche Gast-Gruppe filtert Schreib- und
  Verwaltungsrechte konsequent heraus - auch bei direkt manipulierten
  POSTs; die Oberfläche bietet das Kopieren für die Gast-Gruppe nicht
  mehr an (#218)

## [0.3.0] – 2026-08-09

Stammdaten-Ausbau für die IGFjordpferd-Migration (fehlende Felder des alten
Verzeichnisses) samt Status-Split, dazu Footer-Projektlinks, UI-/Doku-Pflege
und Supply-Chain-Härtung der E2E-Helfer. **Enthält einen Breaking Change**
(Status-Split, siehe unten) - bestehende Installationen migrieren beim ersten
Request automatisch.

### Hinzugefügt

- **Vollständiges Geburtsdatum, Stockmaß und Todesjahr** für Pferde (#188):
  `horses.birth_date` ist führend, wenn gesetzt - `birth_year` wird daraus
  abgeleitet und bleibt für Filter und Plugins erhalten. `horses.height_cm`
  (Stockmaß in cm, 50–250) und `horses.death_year` neu. Überall verfügbar:
  Admin-Formular, CSV-Import (neue Spalten `birth_date` [ISO oder TT.MM.JJJJ],
  `height_cm`, `deceased`, `death_year`; Alt-Wert `status=deceased` bleibt
  importierbar), JSON-API (`birth_date`, `height_cm`, `is_deceased`,
  `death_year` + neuer Filter `deceased=0|1`) und öffentliche Detailseite.
  Todesjahr vor Geburtsjahr wird serverseitig abgelehnt.
- **Strukturierte Personendaten** (#188): Straße, Hausnummer, PLZ, Ort, Land,
  E-Mail und Verbands-Mitgliedsstatus als eigene Felder; `contact_info`
  bleibt als Freitext-Restfeld. Öffentlich (und im `$horsePersons`-
  Hook-Payload) erscheinen nur Ort, Land und Mitgliedsstatus - E-Mail und
  Adresse bleiben Admin-only. Die DSGVO-Anonymisierung leert alle neuen
  Felder; die DSGVO-Personensuche findet Personen jetzt auch über die
  E-Mail-Spalte.

### Geändert

- Der Zuchtstatus im Pferde-Formular wird jetzt serverseitig gegen eine
  Whitelist geprüft (vorher ungeprüft übernommen).
- **Footer-Projektlinks** (#184, #185, #186, #187): Handbuch (Wiki),
  Diskussionen, Fehler melden (GitHub Issues) und Lizenz (AGPL-3.0) sind
  jetzt aus der laufenden App heraus verlinkt.
- Rasse-Platzhalter in Formular und Katalog-Filter auf „Fjordpferd"/„Fjord
  Horse" geändert (#183).

### Behoben

- **Admin-Menü-Hover ruckelte** (#181): `transition: all` animierte auch
  Layout-Eigenschaften (font-weight/padding) und erzwang
  Layout-Neuberechnung pro Mausbewegung - ersetzt durch explizite
  Property-Listen.
- Interne Issue-Verweise („(#48)" u. ä.) aus den Admin-Hilfetexten entfernt
  (#182) - Systemeinstellungen, Backup-, Digest-, Cron- und
  Gruppen-Verwaltung.
- Doku- und Wiki-Abgleich (#180): `docs/` nennt die kanonische
  `/horse`-Route und das „Verzeichnis"; das GitHub-Wiki wurde komplett auf
  den aktuellen Stand gehoben (inkl. der neuen Felder, Pedigree-Tiefe 3/6
  und der Sichtbarkeit über das Veröffentlichen-Flag).

### Sicherheit

- E2E-Helfer supply-chain-gehärtet (Scorecard Pinned-Dependencies):
  Basisimages per Digest, pip-Pakete inkl. transitiver Abhängigkeiten per
  `--require-hashes`, minio/mailpit im Helper-Compose per Digest gepinnt;
  checkout-Action in codeql.yml auf den überall verwendeten v7.0.1-SHA
  angeglichen.

### Breaking Changes

- **Status-Split** (#188): `horses.status` ist nur noch der **Zuchtstatus**
  (`active`/`inactive`); der Lebensstatus steht getrennt in
  `horses.is_deceased` + `horses.death_year` - ein Tier kann verstorben und
  zu Lebzeiten dennoch aktiv geführt sein. Die Migration überführt
  `status='deceased'` einmalig in `is_deceased=1, status='inactive'` und
  entfernt `deceased` aus dem Enum. Folgen: Das API-Feld `status` liefert
  nie mehr `deceased`; der API-Filter `status=deceased` wird ignoriert
  (neu: `deceased=0|1`). Der Katalogfilter `q_status=deceased` bleibt
  funktional und mappt auf `is_deceased=1`. Plugins, die `deceased` aus
  `status` lesen, müssen auf `is_deceased` umstellen (betroffen:
  katalog-export, statistik-dashboard im Addons-Repo).
- **Hook-Vertrag erweitert** (#188): `$horsePersons` enthält zusätzlich
  `city`, `country`, `membership_status` (bewusst NICHT E-Mail/Adresse);
  die `catalog.card_sections`-Teilmenge zusätzlich `birth_date`,
  `is_deceased`, `death_year`.

## [0.2.0] – 2026-08-09

Erstes stabiles Release. Gegenüber v0.2.0-beta.2 kamen die Kernattribute
Geschlecht und Rasse samt Abstammungs-Validierung, Lösch-Hooks für Plugins,
die kanonische `/horse`-Route, ein nächtlicher End-to-End-Testlauf sowie
Darkmode- und Barrierefreiheits-Korrekturen hinzu. Beide Repos
(Framework und Addons) stehen auf null offenen Issues; die volle Suite
(Unit/Integration/Functional) und der E2E-Parcours sind grün.

### Hinzugefügt

- **Geschlechts- und Rassefeld für Pferde** (#163, #165): `horses.sex`
  (`stallion`/`mare`/`gelding`, `NULL` = unbekannt — der Altbestand bleibt
  uneingeschränkt editierbar) und `horses.breed` (Freitext). Beide Felder im
  Admin-Formular, CSV-Import (Geschlechts-Aliasse `hengst`/`stute`/`wallach`,
  ungültige Angabe = Zeilenfehler), in der JSON-API, auf der öffentlichen
  Detailseite und als Katalogfilter (`q_sex`, `q_breed` inkl. AJAX-Pfad).
- **Abstammungs-Validierung** (#166, #167): Eltern-Auswahlfelder bieten nur
  rollen-passende Tiere an (Vater keine Stuten/Wallache, Mutter keine
  Hengste/Wallache); das Speichern und der Blutlinien-/Match-Assistent
  lehnen geschlechts-widrige Verknüpfungen serverseitig ab. Ein
  Datenqualitäts-Report unter `/admin/matches` listet Altbestand mit
  unpassendem Eltern-Geschlecht. Fehl-Aktionen werden auf
  `/admin/horses` und `/admin/matches` jetzt sichtbar gemeldet (die
  `?error=`-Codes wurden zuvor stumm verworfen).
- **Lösch- und Papierkorb-Hooks** (#164): `horse.before_delete`,
  `horse.trashed`, `horse.restored`, `horse.deleted` — jeweils mit dem
  kompletten Datensatz als Payload; auch das Papierkorb-Leeren feuert je
  Pferd. Damit können Plugins abhängige Daten (z. B. Verkaufs-Inserate)
  nachziehen; dokumentiert in `docs/plugin-development.md`.
- **Kanonische Route `/horse`** (#171): Die Detailseite läuft unter
  `/horse?id=…`; `/hengst` leitet **dauerhaft** per 301 mit
  Query-Passthrough weiter — gedruckte QR-Codes und exportierte PDFs mit
  alten URLs bleiben für immer gültig. Neuer Router-Helfer
  `Router::redirect()`.
- **Nächtlicher End-to-End-Testlauf** (#161, #162): `tests/e2e/` baut die
  App aus dem Dockerfile, fährt Wegwerf-Backup-Ziele (S3/WebDAV/FTPS) und
  mailpit hoch und prüft Store, Stammdaten, Ansichten, Filter, API,
  Backups, Mail, Cron und Update per Browser-Parcours — inklusive
  WCAG-Kontrast-Audit im Dark-Mode.

### Behoben

- **Dark-Mode-Kontrastfehler in den Kern-Ansichten** (#160): hartkodierte
  Farben auf Theme-Variablen umgestellt (`--success-fg`/`--warning-fg`/
  `*-soft-bg`/`--link-color`); öffentlicher Bereich und Admin ohne
  Dark-Regressionen (vorher 10 bzw. 30 Befunde).
- **Barrierefreiheit** (#169): Weißer Text auf der Sekundärfarbe `#18bc9c`
  erreichte nur 2,41:1 (WCAG-AA-Minimum 4,5:1). Flächen unter weißem Text
  (Button-Hover, Admin-Nav-Hover) nutzen jetzt die eigene Variable
  `--secondary-btn-bg` (`#0e7a66`, 5,26:1); die Markenfarbe bleibt überall
  sonst unverändert.
- **Katalog-Beschriftung** (#170): Der öffentliche Katalog heißt jetzt
  „Verzeichnis" (en: „Registry") statt „Hengstkatalog" — er führt alle
  Pferde, und die Trefferzahl „N Hengste gefunden" war bei gemischtem
  Bestand schlicht falsch (jetzt „N Pferde gefunden").
- **Docker-Betrieb** (#157, #158, #159): PHP-FTP-Extension im Image mit
  SSL gebaut (FTPS-Backups funktionieren im Container); In-Place-Update im
  Container bewusst abgeschaltet (`UPDATE_IN_PLACE=0`) — der Code bleibt
  `root`, nur Datenverzeichnisse sind `www-data`-schreibbar, aktualisiert
  wird über ein neues Image.

## [0.2.0-beta.2] – 2026-08-08

### Hinzugefügt

- Der SSO-Login funktioniert jetzt mit **jedem OIDC-Provider** (Authentik,
  Keycloak, …), nicht mehr nur mit Microsoft Entra ID: Neuer generischer
  Modus über `OIDC_ISSUER_URL`/`OIDC_CLIENT_ID`/`OIDC_CLIENT_SECRET`
  (+ optional `OIDC_PROVIDER_LABEL` für den Login-Button) mit
  OIDC-Discovery, Issuer-Gegenprüfung (RFC 8414) und `https://`-Pflicht
  (Loopback ausgenommen) — siehe `App\Security\OidcDiscovery` und
  [docs/security.md](docs/security.md). Die bisherigen `ENTRA_*`-Variablen
  funktionieren unverändert weiter (Microsoft-Kurzform mit festen
  Endpunkten); bei vollständiger `OIDC_*`-Konfiguration hat der generische
  Modus Vorrang. Die Routen bleiben `/auth/entra*`, bestehende
  Redirect-URIs bleiben gültig.

### Behoben

- `X-XSS-Protection` wird jetzt auch PHP-seitig mit `0` gesendet
  (`config/config.php`), identisch zur `public/.htaccess`: Der dortige
  OWASP-konforme Wert überschrieb unter Apache den PHP-Altwert
  `1; mode=block` — unter `php -S` (Tests, Entwicklung) ging der veraltete,
  selbst angreifbare Browser-Filter aber tatsächlich noch raus.
- Schema-Drift behoben: `horse_persons` (NULL-fähiges `person_id`,
  `breeding_station_id`, `breeding_station_text`) und die Tabelle
  `addon_repos` stehen jetzt auch im Ersteinrichtungs-Schema
  `database/schema.sql`, nicht mehr nur in
  `Database::ensureSchemaUpToDate()` — gemäß der eigenen
  Doppelpflege-Regel (docs/development.md). Zugleich den veralteten
  Kommentar im Schema korrigiert, der behauptete, die Gast-Gruppe `public`
  erhalte nie Berechtigungs-Zeilen (der Seed 60 Zeilen weiter unten vergibt
  ihr `horses.view`/`breeding_stations.view`).

### Geändert

- Dokumentation vollständig gegen den Code abgeglichen und auf den Ist-Stand
  gehoben. Die wichtigsten Korrekturen: kein Rollen-System mehr (README nannte
  noch „Rollen (Admin/Editor)"), 2FA ist pro Gruppe konfigurierbar statt
  global verpflichtend, Backup-Codes werden gehasht (nie als Klartext)
  gespeichert, PHP 8.5 statt 8.3, die Gast-Gruppe `public` erhält bewusst
  Leseberechtigungen und steuert darüber die öffentliche Sichtbarkeit
  (architecture.md/security.md behaupteten das Gegenteil), der Katalog
  paginiert serverseitig (der Performance-Hinweis zu `catalog.card_sections`
  war sachlich umgedreht), `PedigreeBuilder::build()` ist inkl. des für
  öffentliche Ausgaben zwingenden `publishedOnly`-Parameters dokumentiert,
  und database.md beschreibt jetzt `is_published`, das Gruppen-/API-Schema
  und die tatsächlichen Rate-Limiter-Typen. Die beiden Planungsdokumente
  (plugin-system-plan.md, user-groups-plan.md) sind als historisch markiert
  und benennen, wo die Umsetzung abweicht — verbindlich sind
  architecture.md/security.md/plugin-development.md.

- Der Datenvertrag der Plugin-Hooks `horse.detail_sections` und
  `catalog.card_sections` ist jetzt dokumentiert und durch einen Functional-Test
  festgenagelt (`tests/Functional/HorseDetailSectionsHookTest.php`): `$horse`,
  `$horsePersons` und `$pedigree` sind **öffentlich gefilterte** Daten, keine
  Roh-Datensätze. Insbesondere sind alle `station_*`-Felder gemeinsam `null`,
  wenn die Deckstation unveröffentlicht oder gelöscht ist oder der Gast-Gruppe
  `breeding_stations.view` fehlt — `$horse['breeding_station_id']` bleibt dabei
  gesetzt und taugt nicht als Indikator.
  - **Für Plugin-Autoren relevant:** Seit der Sichtbarkeitsverschärfung (#121/#122
    zusammen mit `breeding_stations.is_published`, Default `0`) sehen Plugins bei
    unveröffentlichten Stationen keine Stationsdaten mehr. Ein Plugin, das seinen
    Abschnitt daran knüpft, rendert für solche Pferde nichts — das ist die
    beabsichtigte Wirkung und kein Fehler (#151). Bisher war diese Zusicherung
    nirgends beschrieben.
  - Siehe [docs/plugin-development.md](docs/plugin-development.md),
    Abschnitt „Was in `$horse` und `$horsePersons` steht".

- **Breaking:** Die JSON-API (`GET /api/horses`, `GET /api/horses/show`) ist
  nicht mehr anonym erreichbar, sondern verlangt einen API-Schlüssel im
  Header `Authorization: Bearer <Schlüssel>` (ohne gültigen Schlüssel: `401`).
  Bestehende Einbindungen müssen einen Schlüssel hinterlegen. Bewusst kein
  `?api_key=`-Parameter, damit der Schlüssel nicht in Logs, `Referer`-Headern
  und Browser-History landet (analog zum Cron-Secret, #114).
  - Jeder angemeldete Benutzer verwaltet bis zu **5** eigene Schlüssel unter
    `/api-keys`. Der Klartextwert wird genau einmal angezeigt; gespeichert
    wird nur sein SHA-256-Hash. Widerruf wirkt sofort.
  - Ein Schlüssel darf **höchstens das, was sein Besitzer aktuell darf**
    (Schnittmenge aus dessen Rechten und dem Scope des Schlüssels) - verliert
    der Besitzer ein Recht, verliert es der Schlüssel im selben Moment mit.
    Ein Schlüssel kann bewusst auf **weniger** Rechte eingeschränkt werden.
  - Der Wildcard-CORS-Header (`Access-Control-Allow-Origin: *`) entfällt: ein
    Schlüssel gehört nicht in Browser-JavaScript. Serverseitige Aufrufe sind
    davon nicht betroffen. Antworten tragen zusätzlich `Cache-Control: no-store`.
  - Die Gast-Gruppe (`public`) steuert damit weiterhin den öffentlichen
    HTML-Katalog, aber nicht mehr die API.
  - Siehe [docs/api.md](docs/api.md).

### Behoben

- Der **Name** einer unveröffentlichten oder gelöschten Deckstation konnte
  öffentlich weiterhin erscheinen, obwohl ihre Kontaktdaten korrekt ausgeblendet
  waren (#122): `horses.breeding_station` ist bei verknüpfter Station eine
  denormalisierte Kopie des Stationsnamens, und Pferde-Detailseite, Katalogkarte
  und JSON-API zeigten sie als Fallback, sobald `station_name` fehlte. Die Kopie
  wird jetzt in allen drei Pfaden unterdrückt, sobald die Station öffentlich nicht
  sichtbar ist; freie Texteingaben ohne Stations-Datensatz (z. B. aus dem
  CSV-Import) bleiben unverändert erhalten. Ebenfalls geschlossen: Volltext- und
  Deckstations-Filter des Katalogs trafen auf diese Kopie und ließen sich so als
  Existenz-Orakel für Namen unveröffentlichter Stationen nutzen (#151).

- Qualitätssicherung: Zwei Prüfschritte meldeten Funde, ohne den Lauf rot zu
  machen - beide melden jetzt auch tatsächlich einen Fehler:
  - Der Semgrep-Schritt „Gate auf ERROR-Findings" lief mit Exit `0` durch,
    obwohl er Funde als `blocking` auswies (`semgrep scan` braucht dafür
    `--error`). Der als Pflicht-Check konfigurierte Job war deshalb grün,
    während im Security-Tab zwei ERROR-Funde offenstanden.
  - PHPUnit quittierte Deprecations, Notices und Warnings nur mit „OK, but
    there were issues!" - ohne Fundstelle und ohne roten Lauf. `phpunit.xml`
    nennt jetzt Datei und Zeile (`displayDetailsOnAllIssues`) und lässt die
    Suite daran scheitern (`failOnDeprecation` u. a.).
- Vier PHP-8.5-Deprecations in der Testsuite entfernt, die dadurch
  unbemerkt geblieben waren: `ReflectionMethod::setAccessible()` (ohne
  Wirkung seit PHP 8.1) und `curl_close()` (ohne Wirkung seit PHP 8.0).
- Sicherheit:
  - Die beiden vom Semgrep-Gate durchgelassenen Funde
    (`php.lang.security.injection.echoed-request`) sind bereinigt: Die
    Trefferzähler in den Erfolgsmeldungen von `/admin/cron` und
    `/admin/digest` gehen jetzt zusätzlich durch `htmlspecialchars()`, statt
    sich allein auf den `(int)`-Cast zu verlassen - damit folgt jede Ausgabe
    von Request-Daten im Projekt derselben Regel.
  - `persons.is_published` wird jetzt auf allen öffentlichen Routen erzwungen
    (#121): Katalog, Pferde-Detailseite und JSON-API zeigen nur noch
    veröffentlichte, nicht gelöschte Personen (inkl. der Filter
    `q_breeder`/`q_owner`, die zuvor als Existenz-Orakel für unveröffentlichte
    Namen dienten).
  - Kontaktdaten unveröffentlichter oder gelöschter Deckstationen erscheinen
    nicht mehr auf der öffentlichen Pferde-Detailseite; der Stationsblock wird
    zudem nur noch mit `breeding_stations.view`-Leseberechtigung gerendert -
    analog zur Stationsroute (#122).
  - Der erzwungene Passwortwechsel (`must_change_password`) ließ sich durch
    einen beliebigen Query-Parameter wie `?x=/force-password-change` umgehen -
    der Pfad wird jetzt exakt verglichen statt per `strpos()` über die rohe
    REQUEST_URI (#130).
  - `primary_color`/`secondary_color` werden strikt als Hex-Farbcodes
    validiert, statt CSS-Injection in den globalen `<style>`-Block zuzulassen
    (#136); fehlendes `addslashes()` im `confirm()`-Handler von
    `/admin/updates` ergänzt (#137).
- Datenintegrität:
  - Werksreset (`RESET`) leert jetzt auch `user_groups`, und
    `SetupController::needsSetup()` prüft gegen tatsächlich existierende
    Benutzer - zuvor machten verwaiste Gruppenzuordnungen die Installation
    nach einem Reset dauerhaft unbrauchbar (Setup gesperrt, Login unmöglich)
    (#118).
  - CSV-Import: RFC-4180-konforme, in Anführungszeichen eingebettete
    Zeilenumbrüche (Standard-Export von Excel/LibreOffice) werden korrekt als
    EIN Datensatz gelesen statt Geister-Pferde und stillen Datenverlust zu
    erzeugen (`fgetcsv()` über einen Stream statt zeilenweisem
    `str_getcsv()`) (#124). Der eigentliche Import läuft jetzt in einer
    Transaktion (vollständiges Rollback bei Fehlern, Session-Kopie bleibt für
    einen erneuten Versuch erhalten) und `description` hat eine validierte
    Obergrenze (#133).
  - Auto-Verknüpfung der Abstammung kann ein Pferd nicht mehr zu seinem
    eigenen Vater/seiner eigenen Mutter machen (`AND id != ?` in allen
    UPDATE-Statements); `linkMatch()` lehnt Selbst-Verknüpfung jetzt auch
    serverseitig ab, das Match-Tool schlägt direkte Nachkommen nicht mehr als
    Eltern vor, und der `PedigreeBuilder` bricht Zyklen in Altdaten sauber ab
    (#131).
  - Validierungsfehler beim Anlegen/Bearbeiten eines Benutzers löschen nicht
    mehr alle Gruppenzugehörigkeiten (Gruppen-Selectbox blieb im
    Fehler-Rerender leer); zusätzlich kann sich der eingeloggte Admin nicht
    mehr selbst die `admin`-Gruppe entziehen (#123).
  - Leere Absenderadresse in den Mail-Einstellungen bricht den Mailversand
    nicht mehr still (`?:` statt `??`, Fallback auf `smtp_user` greift jetzt)
    (#132).
  - Backup-Code-Login: leerer/kaputter `backup_codes`-Wert wird sauber als
    "keine Codes" behandelt statt `foreach` über `null` (#128).
  - DSGVO-Löschung und -Anonymisierung schreiben jetzt Audit-Log-Einträge
    (#135).
- Darstellung & Barrierefreiheit:
  - Darkmode: Text war über weite Teile der Oberfläche zu dunkel und damit
    kaum lesbar (#139). Ursache waren Farben, die nicht am Themenwechsel
    teilnahmen — Überschriften und der Seitentitel nutzten `--primary-color`
    direkt (1,4:1 auf dunklem Grund), Fließ- und Hinweistext in den Views
    waren als `#666`/`#888` fest verdrahtet (2,7:1), und neutrale
    Info-Kästen behielten ihre helle Fläche, während der geerbte Text hell
    wurde. Neu sind die Variablen `--primary-fg`, `--text-muted`,
    `--text-subtle`, `--surface-muted` und `--danger-fg`; alle Textrollen
    erreichen jetzt in beiden Themen mindestens WCAG 2.1 AA (4,5:1), die
    meisten AAA.
  - Getragen wurde der Fehler überwiegend von **Inline-Styles in den Views**,
    nicht vom Stylesheet: Rund 60 Überschriften setzten `color:
    var(--primary-color)` direkt im `style`-Attribut und übersteuerten damit
    die zentrale `h1, h2, h3`-Regel. Eine Korrektur allein in
    `style.css` hätte den sichtbaren Fehler nicht behoben.
  - `--primary-fg` wird im Darkmode per `color-mix()` aus der im Admin frei
    wählbaren Primärfarbe abgeleitet, statt einen festen Ersatzton zu setzen -
    geprüft für Blau, Grün und Rot (durchgängig über 7:1). Browser ohne
    `color-mix()` fallen auf einen statischen Wert zurück.
  - Die 2FA-Wiederherstellungscodes standen im Darkmode als heller Text auf
    fest weißem Grund (1,2:1) und waren praktisch unsichtbar — ausgerechnet
    die Codes, die man beim Einrichten abschreiben muss (#139).
  - Die zurückhaltenden Grautöne `#777` bis `#aaa` verfehlten das
    AA-Kriterium schon im hellen Theme (2,2:1 bis 4,5:1); ebenso das Warnrot
    `#dc3545` als reine Textfarbe (4,3:1). Die neuen abgestuften Variablen
    beheben das mit. Farbige Statusboxen, die Hintergrund und Text bewusst
    als Paar setzen, bleiben unverändert - ebenso der weiße Grund hinter dem
    2FA-QR-Code, den Authentikator-Apps zum Erkennen brauchen.

### Geändert

- Performance:
  - Indizes für `horses`, `persons`, `breeding_stations`, `horse_persons` und
    `users` ergänzt (`is_published`/`deleted_at`/`name`/`foreign_ueln`) - in
    `database/schema.sql` und als automatische Migration für
    Bestandsinstallationen (#120).
  - `PedigreeBuilder`: Memoisierung je Baum (gemeinsame Ahnen bei Linienzucht
    werden nur einmal abgefragt), kein verschwendeter Eltern-Lookup mehr auf
    der letzten Generation (Platzhalter jenseits `maxDepth` entfallen damit),
    `LOWER()`-Vergleich entfernt (Spalte ist ohnehin case-insensitiv,
    verhinderte aber jede Index-Nutzung) (#119).
  - Öffentlicher Katalog und JSON-API: Züchter/Besitzer werden aggregiert
    geladen statt über multiplizierende JOINs (ein Pferd mit mehreren
    Besitzern erzeugte mehrere identische Katalogkarten), plus echte
    SQL-Pagination (`LIMIT`/`OFFSET` + separate COUNT-Query) statt alles zu
    laden (#125).
  - `GdprController::index()`: Batch-Personensuche in einer Query statt 1+N
    Full Scans, Anfragenliste paginiert (#126).
  - Papierkorb-Badge: die vier `COUNT(*)`-Queries pro Seitenaufruf zu einer
    zusammengefasst (#134).

### Hinzugefügt

- Tests für zuvor ungetestete sicherheitskritische Pfade: Papierkorb-
  Berechtigungen inkl. 30-Tage-Frist und `type=user`-Sperre (#127),
  Backup-Code-Einmalverbrauch samt Rate-Limit (#128), Plugin-Wiederfreigabe
  nach Code-Änderung ohne Versionserhöhung (#129), DSGVO-Löschung/
  Anonymisierung inkl. 403 für Nicht-Admins (#135) sowie Stammbaum-Zyklen
  (#131).

- Weitere Backup-Ziele: FTPS und WebDAV (#93):
  - Neben Amazon S3 (bzw. S3-kompatiblen Diensten) können automatische
    Backups jetzt auch auf ein FTPS-Ziel (klassischer Hoster-Zugang) oder
    einen WebDAV-Server (z. B. eine vereinseigene Nextcloud-/ownCloud-
    Instanz) hochgeladen werden. Die Auswahl erfolgt in den
    Backup-Einstellungen (`/admin/backup`) über ein neues Dropdown, das die
    passenden Zugangsdaten-Felder einblendet.
  - `App\Service\WebDavClient` nutzt wie `App\Service\S3Client` reine
    PHP-Streams (kein curl nötig). `App\Service\FtpsClient` benötigt die
    PHP-`ftp`-Extension (jetzt im mitgelieferten `Dockerfile` enthalten) und
    verschlüsselt die Verbindung immer per TLS (`ftp_ssl_connect()`) - reines
    unverschlüsseltes FTP wird bewusst nicht angeboten.
  - Zugangsdaten (FTPS-Passwort, WebDAV-Passwort) werden wie das bestehende
    SMTP-/S3-Secret verschlüsselt in der Datenbank abgelegt.

- Barrierefreiheit (a11y) im öffentlichen Katalog verbessert (#51):
  - Alle Filterfelder in der Katalog-Suche (`/katalog`) haben jetzt über
    `for`/`id` korrekt zugeordnete `<label>`-Elemente statt rein visuell
    danebenstehendem Text - vorher gab es für Screenreader-Nutzer keine
    programmatische Verknüpfung. Die Volltextsuche erhält ein zusätzliches,
    visuell verstecktes Label (neue `.sr-only`-Utility-Klasse) statt sich
    allein auf den verschwindenden `placeholder` zu verlassen.
  - Dynamisch per AJAX aktualisierte Inhalte (Trefferanzahl im Katalog,
    Zoomstufe im Pedigree-Baum) sind jetzt als `aria-live="polite"`-Regionen
    markiert, damit Screenreader die Änderung automatisch ankündigen.
  - Icon-only Zoom-Buttons im Pedigree-Baum haben jetzt zusätzlich zum
    `title` ein `aria-label`, da `title` allein nicht zuverlässig von
    assistiven Technologien vorgelesen wird.
  - Das Vereinslogo im Header hat jetzt `alt=""` statt dem generischen Text
    "Logo" - der Vereinsname steht bereits als sichtbarer Text im selben
    Link, ein zusätzlicher Alt-Text würde doppelt vorgelesen.
  - Ein WCAG-AA-Kontrastverstoß (`#888` auf Weiß, ~3.5:1 statt der
    geforderten 4.5:1) in den Pedigree-Baum-Beschriftungen behoben.

- CSV-Bulk-Import für Pferde (#49, `/admin/import/horses`): Vorschau mit
  Validierung je Zeile (Pflichtfeld, Feldlängen, UELN-Eindeutigkeit
  innerhalb der Datei und gegen bestehende Pferde, gültiger Status,
  plausibles Geburtsjahr) vor dem tatsächlichen Import, fehlerhafte Zeilen
  werden übersprungen statt die gesamte Datei abzulehnen. Erkennt
  Komma/Semikolon als Trennzeichen automatisch und normalisiert
  nicht-UTF-8-Exporte älterer Excel-Versionen. Bewusst nur echtes CSV
  (kein natives .xlsx-Parsing) - konsistent mit der
  "keine externen Abhängigkeiten"-Philosophie des Kerns, jede
  Tabellenkalkulation kann als CSV exportieren. `App\Service\HorseCsvImporter`
  kapselt Parsing/Validierung, damit `preview()` und `commit()` exakt
  dieselbe Logik auf demselben, serverseitig zwischengespeicherten
  Rohinhalt anwenden. Importierte Pferde mit unaufgelöster Vater-/
  Mutter-Angabe lassen sich anschließend wie bei der manuellen Einzelanlage
  über das bestehende Blutlinien-Zusammenführen-Werkzeug verknüpfen. Die
  Veröffentlichung ist - konsistent mit der Entkopplung von Status/Sichtbarkeit
  (siehe unten) - eine bewusste Import-Entscheidung über eine eigene
  Checkbox (nur mit `horses.publish`): ohne Häkchen werden die Pferde
  unveröffentlicht angelegt und können später über die Massen-Veröffentlichung
  freigegeben werden.

- Darkmode (#91): Umschaltbares dunkles Farbschema für den öffentlichen
  Katalog und den Admin-Bereich, zentral über CSS-Variablen in
  `public/css/style.css` (`--bg-color`, `--text-color`, `--card-bg`, `--border-color`,
  `--header-bg`) - bestehende und künftige Views (inkl. Plugin-Views) werden
  automatisch mit umgeschaltet, ohne Doppelpflege. Standardmäßig richtet sich
  die Anzeige nach der Systemeinstellung des Browsers
  (`prefers-color-scheme`), ein manueller Umschalter im Header (🌙/☀️)
  überschreibt das in beide Richtungen und merkt sich die Wahl dauerhaft im
  `localStorage` des Browsers. Ein synchron im `<head>` laufendes Init-Script
  verhindert dabei ein kurzes Aufblitzen des falschen Farbschemas beim
  Seitenaufbau (FOUC). Farbige Status-Badges/Meldungsboxen mit fest
  codierten Inline-Styles (z. B. grüne "Erfolg"-Hinweise) bleiben bewusst
  unangetastet, da sie Hintergrund- und Textfarbe bereits als
  zusammengehöriges, unabhängig vom Seitenthema lesbares Paar setzen.

- Leseberechtigung (`view`) und generalisierte Veröffentlichen-Berechtigung
  (`publish`) als **Standard-Aktionen** für jedes Modul - Website- **und**
  Plugin-Funktionen (`App\Permission\PermissionRegistry::STANDARD_ACTIONS`).
  Die Leseberechtigung steuert, ob eine Gruppe einen Bereich sehen darf
  (Backend-Listen sowie - über die Gast-Gruppe - die öffentlichen Seiten).
  Admin erhält beide Rechte automatisch, Editor per Seed.
- Gast-Gruppe: die eingebaute Gruppe `public` gilt automatisch für nicht
  angemeldete Besucher und ist jetzt **normal editierbar**. Über ihre
  Lese-Rechte steuert ein Admin, welche Bereiche öffentlich sichtbar sind
  (z. B. `horses.view` entziehen → Katalog und `/api/horses` zeigen keine
  Pferde mehr). Neue/Plugin-Bereiche sind für Gäste fail-closed unsichtbar,
  bis sie bewusst freigeschaltet werden.
- Eigenständiges Veröffentlicht-Flag (`horses.is_published`), **entkoppelt**
  vom Lebenszyklus-Status (`active`/`inactive`/`deceased`): nur veröffentlichte
  Pferde erscheinen im öffentlichen Katalog/API, der Status ist rein informativ
  und beeinflusst die Sichtbarkeit nicht mehr. Bestehende `status='active'`-
  Pferde werden beim Upgrade automatisch auf veröffentlicht migriert.
- Veröffentlichung jetzt auch für **Personen** und **Deckstationen** (neues
  `is_published`-Flag je Tabelle, analog zu Pferden): unveröffentlichte
  Stationen sind öffentlich nicht mehr erreichbar (`/station?id=` → 404) und
  unveröffentlichte Personen/Stationen erscheinen nicht in den Katalog-Filter-
  listen. Bestehende Datensätze werden beim Upgrade auf veröffentlicht migriert,
  neu angelegte starten unveröffentlicht. Personen-/Stations-Formular erhalten
  dafür - wie das Pferde-Formular - eine „Öffentlich sichtbar“-Checkbox (nur mit
  `publish`-Recht).
- Massen-Veröffentlichung in den Admin-Listen für Pferde, Personen und
  Deckstationen: Filter „Alle / Veröffentlicht / Nicht veröffentlicht“,
  Zeilen-Auswahl per Checkbox (inkl. „alle auswählen“) sowie die Aktionen
  „Veröffentlichen“ und „Veröffentlichung zurücknehmen“ für die Auswahl (nur
  mit `publish`-Recht, CSRF-geschützt). Neue Endpunkte
  `POST /admin/horses|persons|breeding-stations/publish`.

- Öffentliche Read-only-JSON-API für Katalogdaten (#47): `GET /api/horses`
  (Liste, filterbar/paginierbar) und `GET /api/horses/show?ueln=...`
  (Einzelpferd). Liefert ausschließlich Felder, die bereits über den
  öffentlichen HTML-Katalog einsehbar sind, bewusst ohne
  Authentifizierung/API-Key. Siehe [docs/api.md](docs/api.md).
- Neuer Plugin-Filter-Hook `catalog.card_sections` (#97): Erweiterungspunkt
  für zusätzlichen Inhalt je Karte im öffentlichen Katalog (z. B. ein
  "Merken"-Button), analog zu `horse.detail_sections` auf der Detailseite.
  Läuft für beide Rendering-Pfade des Katalogs (normal + AJAX-Filterung), da
  beide dieselbe `public_catalog_cards.php` nutzen. Siehe
  [docs/plugin-development.md](docs/plugin-development.md).

- Addon-Store (`/admin/plugins/store`, siehe
  [docs/plugin-system-plan.md](docs/plugin-system-plan.md), Abschnitt 2.7):
  listet Plugins aus dem offiziellen
  [Hengstverzeichnis_Addons](https://github.com/Celestial0579/Hengstverzeichnis_Addons)-Repo
  sowie beliebigen, per GitHub-Link hinzugefügten weiteren Repos
  (`App\Service\GithubAddonRepository`, `App\Controllers\AddonStoreController`)
  und installiert eine gewählte Version direkt nach `plugins/<slug>/` -
  entspricht dem bisherigen manuellen `cp -r`-Workflow, nur automatisiert.
  Installieren aktiviert ein Plugin dabei **nie** automatisch, das bleibt
  weiterhin ein separater, bewusster Schritt unter „Plugins verwalten“.
- i18n-Gerüst für Mehrsprachigkeit (#48): `App\I18n\Translator` mit
  Array-basierten Sprachdateien (`lang/de.php`, `lang/en.php`) statt
  `gettext`, dynamisches `<html lang>`, admin-konfigurierbare
  Standardsprache (`/admin/system-settings`) sowie Session-basierter
  Sprachumschalter im Footer für einzelne Besucher. Plugins können über ein
  eigenes `lang/<locale>.php`-Verzeichnis automatisch eine eigene,
  kollisionsfreie Übersetzungs-Domain registrieren (siehe
  [docs/plugin-development.md](docs/plugin-development.md), Abschnitt
  „Mehrsprachigkeit“) - demonstriert im Referenz-Plugin unter
  `docs/examples/demo-plugin/`.
- Vollständige Übersetzung (DE/EN) aller öffentlich erreichbaren Seiten
  (#48): Startseite, Hengstkatalog samt Filtern und asynchroner
  Ergebnisliste, Pferde- und Deckstation-Detailseiten inkl. interaktivem
  Stammbaum, Impressum/Datenschutz/DSGVO-Anfrageformular sowie der gesamte
  nicht angemeldete Auth-Flow (Login, 2FA-Verifikation, Passwort vergessen/
  zurücksetzen) und die Fehlerseiten 403/404/500. Der Admin-Bereich bleibt
  bewusst deutsch (siehe [docs/architecture.md](docs/architecture.md),
  Abschnitt „Mehrsprachigkeit / i18n“).
- `App\Service\PedigreeBuilder`: Pedigree-Baum-Aufbau (bisher private Logik
  in `PublicController::horseDetail()`) als eigenständiger, statischer
  Dienst extrahiert und für Plugins direkt aufrufbar gemacht — u. a.
  Voraussetzung für einen Inzuchtkoeffizienten-Rechner mit größerer
  Generationstiefe als die öffentliche Detailseite. Der `horse.detail_sections`-
  Filter erhält zusätzlich den bereits berechneten Baum als vierten,
  rückwärtskompatiblen Parameter (siehe
  [docs/plugin-development.md](docs/plugin-development.md)).
- Erweiterte Generationstiefe im Stammbaum der öffentlichen Pferde-
  Detailseite (#53): der interaktive Umschalter reicht jetzt bis zur
  6. Generation (Urururgroßeltern) statt bisher maximal 4
  (Urgroßeltern), aufbauend auf `App\Service\PedigreeBuilder`.
- Grundlegende Cron-/Scheduler-Infrastruktur (#67): `App\Service\Scheduler`
  als Registry für periodisch auszuführende Aufgaben, Voraussetzung für
  künftige Kern-Features wie automatisierte externe Backups (#59) und einen
  E-Mail-Digest für Admins/Editoren (#52). Zwei Auslösewege - ein durch ein
  admin-generiertes Secret geschützter externer Endpunkt (`/cron/run`, für
  System-Cron) sowie ein manueller Auslöser im neuen Admin-Bereich
  `/admin/cron` für Betreiber ohne Zugriff auf einen System-Cron. Aktuell
  ohne konkret registrierte Aufgaben (siehe
  [docs/architecture.md](docs/architecture.md), Abschnitt
  „Cron-/Scheduler-Infrastruktur“).
- Automatisierte externe Backups (#59): periodische Sicherung der Datenbank
  an einen S3-kompatiblen Speicher (AWS S3, MinIO, Hetzner Object Storage
  o. Ä.) als Kernfunktion, aufbauend auf der neuen Cron-/Scheduler-
  Infrastruktur (#67). `App\Service\DatabaseDumper` erzeugt den Dump als
  reine PHP-Alternative zu `mysqldump`, `App\Service\S3Client` signiert den
  Upload selbst mit AWS Signature Version 4 ohne AWS-SDK/Composer-
  Laufzeitabhängigkeit. Konfigurierbar unter `/admin/backups`
  (Zugangsdaten, Intervall, Aufbewahrungsanzahl/Rotation, manueller
  Testlauf) - siehe [docs/architecture.md](docs/architecture.md), Abschnitt
  „Automatisierte externe Backups“. Enthält bewusst nur die Datenbank, keine
  hochgeladenen Dateien.
- Optionaler E-Mail-Digest für Admins/Editoren (#52): periodische
  Zusammenfassung offener Blutlinien-Match-/Merge-Vorschläge und bald
  ablaufender Papierkorb-Fristen, aufbauend auf der Cron-/Scheduler-
  Infrastruktur (#67). Wird nur versendet, wenn tatsächlich etwas zu
  berichten ist. `App\Service\MatchSuggestionFinder` (aus
  `HorseController` extrahiert, unverändertes Verhalten) sorgt dafür, dass
  Digest und Admin-Match-Seite dieselbe Anzahl sehen. Konfigurierbar unter
  `/admin/digest` (Aktivierung, Intervall, manueller Testlauf) - siehe
  [docs/architecture.md](docs/architecture.md), Abschnitt „E-Mail-Digest
  für Admins/Editoren“.

### Behoben

- Functional-Test-Suite hängte sich reproduzierbar in einer späten Testklasse
  auf (#102): Der `php -S`-Testserver (`tests/Support/PhpBuiltInServer.php`,
  ebenso `FakeS3Server.php`) leitete stdout/stderr in Pipes um, die nie
  ausgelesen wurden. Über die volle Suite lief deren Kernel-Buffer durch die
  Access-Logs voll, woraufhin der Single-Worker-Server beim nächsten Schreiben
  blockierte und alle folgenden Requests in den Timeout liefen. Die Ausgabe
  geht jetzt in eine Logdatei (blockiert nie). Der zuvor als Workaround
  entfernte Regressionstest (`ApiHorsesTest::testDeletedHorseIsNeverExposed`)
  ist damit wieder aktiv und prüft zusätzlich, dass ein gelöschtes Pferd auch
  über `GET /api/horses/show` nicht mehr sichtbar ist.

## [0.2.0-beta.1] – 2026-08-05

### Hinzugefügt

- Plugin-/Erweiterungssystem (#56): Zusatzfunktionen lassen sich jetzt über
  lokal in `plugins/` abgelegte Plugins ergänzen, ohne Kern-Dateien zu
  ändern. Manifest-Validierung samt Kompatibilitätsprüfung, Hook-/Filter-
  System mit try/catch-Isolation je Aufruf, Admin-UI zum Aktivieren/
  Deaktivieren (`/admin/plugins`), erste Erweiterungspunkte (`horse.before_save`/
  `horse.after_save`, `horse.detail_sections`, `admin.dashboard_tiles`) sowie
  optionale, zwingend unter `/plugin/<slug>/...` laufende Plugin-Routen.
  Siehe [docs/plugin-development.md](docs/plugin-development.md).
- Gruppen-/Berechtigungssystem (#66): Admin-konfigurierbare Rechtevergabe je
  Modul × Aktion (Erstellen/Bearbeiten/Löschen/Veröffentlichen) für Pferde,
  Personen und Deckstationen. Drei feste Gruppen (Admin mit stets allen
  Rechten, Editor standardmäßig wie bisher, Öffentlich/Gäste ohne
  Möglichkeit für schreibende Rechte) sowie beliebig viele eigene Gruppen,
  denen Benutzer im Benutzer-Formular zugeordnet werden können. Verwaltung
  unter `/admin/groups`. Siehe [docs/user-groups-plan.md](docs/user-groups-plan.md).
- Plugins können jetzt eigene Berechtigungen im Gruppen-/Berechtigungssystem
  registrieren (`permissions()`-Methode): entweder eine neue Aktion an einem
  bestehenden Modul (z. B. eine "Exportieren"-Berechtigung für Pferde) oder
  ein komplett neues eigenes Modul. Siehe
  [docs/plugin-development.md](docs/plugin-development.md), Abschnitt
  „Berechtigungen“.
- Plugins erhalten jetzt eine eindeutige, versionsgebundene Kennung
  (Manifest-Version + SHA-256-Fingerabdruck über den Plugin-Ordner) statt
  sich allein über den Verzeichnisnamen zu identifizieren. Verhindert, dass
  unter demselben Slug ausgetauschter Code stillschweigend unter einer alten
  Freigabe weiterläuft. Reguläre Updates (neue Versionsnummer im Manifest)
  werden automatisch akzeptiert und unterbrechen den Betrieb nicht; bleibt
  die Version gleich, weicht aber der Code ab, wird das Plugin nicht
  geladen, bis ein Admin es unter `/admin/plugins` mit einem Klick erneut
  freigibt - nicht-destruktiv, es geht dabei nie Konfiguration verloren.
  Siehe [docs/plugin-development.md](docs/plugin-development.md), Abschnitt
  „Update-Erkennung“.

### Geändert

- Rollensystem entfernt (#66): `users.role` (früher `admin`/`editor`) gibt es
  nicht mehr - Gruppen (`groups`/`user_groups`/`group_permissions`) sind jetzt
  das EINZIGE Rechtesystem. Administrator-Status ergibt sich ausschließlich
  aus Mitgliedschaft in der eingebauten Gruppe `admin` (bisher hart über
  `users.role` codiert), die dafür jetzt wie jede andere Gruppe im
  Benutzer-Formular zuweisbar ist. Die "Rolle"-Spalte in der
  Benutzerverwaltung wurde durch eine "Gruppen"-Spalte ersetzt. Bestehende
  Installationen: Beim ersten Verbindungsaufbau nach dem Update übernimmt
  eine automatische, einmalige Migration alle bisherigen `role='admin'`- und
  `role='editor'`-Benutzer unverändert in die entsprechende Gruppe, bevor die
  Spalte entfernt wird - keine manuelle Aktion nötig.
- Gruppen-/Berechtigungssystem (#66): Gruppenmitgliedschaft ist jetzt für
  jede Gruppe außer `admin` ausschließlich explizit (Security-by-Design) -
  auch die eingebaute `editor`-Gruppe wird nicht mehr automatisch anhand der
  Benutzerrolle zugewiesen, sondern muss wie jede eigene Gruppe im
  Benutzer-Formular bewusst angehakt werden. Neue Gruppen und neue Benutzer
  starten dadurch standardmäßig ohne jede Berechtigung (wie `public`) statt
  implizit mit den Editor-Standardrechten. `editor` bleibt als Komfort-Gruppe
  mit denselben Rechten wie bisher bestehen, ist aber kein automatischer
  Standard mehr. Bestehende Installationen: Editoren behalten beim Update
  automatisch ihre bisherigen Rechte (einmalige, dauerhaft abgesicherte
  Migration). Siehe [docs/user-groups-plan.md](docs/user-groups-plan.md),
  Abschnitt 10.

## [0.1.0-beta.1] – 2026-08-04

Erstes öffentliches Beta-Release. Nach internem Testdurchlauf (inkl.
frischem Docker-Setup-Smoke-Test: Auto-Provisionierung, erzwungenes
2FA-Setup, Pferd anlegen, öffentlicher Katalog, Audit-Log) freigegeben.

### Enthalten

- Öffentlicher Hengstkatalog mit Suche, Filtern und Blutlinien-/Pedigree-Ansicht
- Pferde-, Personen- und Deckstationsverwaltung (CRUD) mit Soft-Delete/Papierkorb
  (Aufbewahrungsfrist für Editoren, Admins können sofort endgültig löschen)
- Automatische Blutlinien-Verknüpfung inkl. Match-/Merge-Vorschlagswerkzeug
  (auch für fast identische Namen und Cross-UELN-Fälle)
- Multiuserfähige Benutzerverwaltung mit Rollen (Admin/Editor)
- Verpflichtende 2FA (TOTP, lokal generierter QR-Code, 10 Backup-Codes)
- Session-Hardening (Anti-Hijacking, Inaktivitäts-Timeout, ID-Rotation),
  CSRF-Schutz auf allen zustandsändernden Routen
- Datenbankgestütztes Rate-Limiting (Login/2FA/Backup-Codes)
- Verschlüsselung sensibler Werte (AES-256-GCM: SMTP-Passwort, TOTP-Secrets)
- Revisionssicheres, unlöschbares Audit-Log (dauerhaft gespeichert, Standardansicht zeigt die letzten 30 Tage)
- DSGVO-Kontaktformular inkl. Verwaltung (Anonymisierung/Löschung) im Admin-Bereich
- Impressum & Datenschutzinformationen
- Branding-Einstellungen (Site-Name, Farben, Logo), SMTP-Konfiguration mit
  Testversand, System-Reset mit Erhalt des Audit-Logs
- Security-Header inkl. Content-Security-Policy
- Trusted-Proxy-Konfiguration für korrekte Client-IP-/HTTPS-Erkennung hinter
  Reverse Proxies
- Zwei unterstützte Deployment-Wege: Docker/Docker Compose (Apache + PHP 8.3
  + MariaDB) und klassisches Shared-Hosting über Setup-Wizard
- Vollautomatische Ersteinrichtung per Umgebungsvariablen (optional, ohne Wizard)
- Entwicklerdokumentation (`docs/`) und Benutzer-/Admin-Dokumentation (Wiki)

### Bekannte Einschränkungen

- EntraID SSO ist noch nicht implementiert
- Trackingfähigkeit für Weblinks ist noch nicht implementiert
- Keine automatisierte Testsuite, keine CI-Pipeline
- CSP erlaubt aktuell noch `'unsafe-inline'` für Skripte/Styles (siehe
  [docs/security.md](docs/security.md))

[0.2.0]: ../../releases/tag/v0.2.0
[0.2.0-beta.1]: ../../releases/tag/v0.2.0-beta.1
[0.1.0-beta.1]: ../../releases/tag/v0.1.0-beta.1
