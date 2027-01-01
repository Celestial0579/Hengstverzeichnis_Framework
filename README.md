# Hengstverzeichnis_Framework

**Status: ✅ Stable** — stabile Releases seit v0.2.0; das jeweils aktuelle Release samt Änderungsübersicht steht unter [Releases](../../releases) und im [CHANGELOG](CHANGELOG.md). Die Versionierung folgt `0.y.z` nach SemVer, Breaking Changes bleiben also jederzeit möglich. Feedback und Fehlermeldungen über [Issues](../../issues) sind ausdrücklich erwünscht. Sicherheitsrelevante Funde bitte **nicht** öffentlich melden, siehe [SECURITY.md](SECURITY.md).

Es wird versucht ein Open Source Framework für die Nachverfolgung von Blutlinien in der Pferdezucht zu erstellen. Ziel ist es ein Framework bereitzustellen, welches alle Usecases abdeckt, die für das IGF Hengstverzeichnis und vergleichbare Zuchtverzeichnisse nötig sind.

## Dokumentation

- **Entwicklerdokumentation** (Architektur, Datenmodell, Sicherheitskonzept, lokale Entwicklung): [`docs/`](docs/README.md)
- **Installation, Administration & Benutzerhandbuch**: [GitHub Wiki](../../wiki)
- **Änderungen zwischen Releases**: [CHANGELOG.md](CHANGELOG.md), vollständige Artefakte unter [Releases](../../releases)

## Schnellstart (Docker)

```bash
git clone https://github.com/Celestial0579/Hengstverzeichnis_Framework.git
cd Hengstverzeichnis_Framework
./docker-start.sh
```

Das Skript legt beim ersten Aufruf automatisch eine `.env` an (inkl.
generiertem `DB_PASS`/`DB_ROOT_PASS`/`APP_KEY`) und startet die Container. Die App ist
danach unter `http://localhost:8080` erreichbar. Details, Alternativen ohne
Docker sowie die vollautomatische Ersteinrichtung siehe Abschnitt
[Konfiguration](#konfiguration) unten und [docs/development.md](docs/development.md).

Für den produktiven Betrieb ohne lokalen Build steht das bei jedem Release
automatisch gebaute Image unter `ghcr.io/celestial0579/hengstverzeichnis_framework`
bereit. **Für den produktiven Betrieb wird ein fester Versions-Tag empfohlen**
(`:0.9.0`), nicht `:latest`: Wer `latest` fährt, bekommt jede neue Hauptversion
ungefragt, samt der Schema-Migration, die dazugehört. `latest` folgt
ausschliesslich der höchsten stabilen Version (`vX.Y.Z`) — eine Beta
verschiebt es nicht, ein Patch-Release einer älteren Linie auch nicht.

**Pflicht-Volumes**, auch in einer eigenen Compose-Datei (Vorlage:
[`docker-compose.yml`](docker-compose.yml)): `uploads_data`
(`/var/www/html/public/uploads`), `plugins_data` (`/var/www/html/plugins`)
und `horses_data` (`/var/www/html/storage/horses`, die Pferdefotos). Das
`VOLUME` für `storage/horses` im Image ist nur ein Rückfall: Ohne benanntes
Volume entsteht ein anonymes, das jedes Neuerstellen des Containers
(Watchtower, `docker compose down && up`) verwaist zurücklässt und das
`docker volume prune` löscht. Fehlt `horses_data`, zeigt das Admin-Dashboard
einen Hinweis samt Rettungsweg. Die Upload-Schutzregeln kommen im Image aus
`docker/apache-uploads.conf`; `.htaccess`-Dateien im Volume `uploads_data`
wertet das Image nicht aus.
Klassisches Shared-Hosting ohne Docker nutzt stattdessen das bereinigte
Source-Zip aus den [Releases](../../releases) (siehe
[docs/releasing.md](docs/releasing.md) und Variante B unten).

**Datenbank:** MariaDB **ab 10.5.2** oder MySQL **ab 8.0**. Die
Schemamigration nutzt `ALTER TABLE … RENAME INDEX` (MariaDB 10.5.2) und
`REGEXP_REPLACE` (MySQL 8.0); auf älteren Servern bricht sie mitten im Lauf
ab. Geprüft wird in der CI gegen MariaDB 11 – bei Shared-Hostern lohnt vor
der Installation ein Blick auf die angebotene Version.

## Bereits umgesetzt

- Öffentlich zugängliches Verzeichnis mit Suche, Filtern (u. a. nach Geschlecht
  und Rasse) und Blutlinien-/Pedigree-Ansicht
- Pferde-, Personen- und Deckstationsverwaltung (CRUD) inkl. Geschlechts-/
  Rassefeld mit serverseitiger Abstammungs-Validierung sowie Papierkorb
  (Soft-Delete) mit Plugin-Hooks für abhängige Daten
- Veröffentlichungs-Workflow: öffentliche Sichtbarkeit (`is_published`) ist vom
  Lebenszyklus-Status entkoppelt, mit Einzel- und Massen-Veröffentlichung und
  eigenem `publish`-Recht je Modul
- Automatische Blutlinien-Verknüpfung mit Match-/Merge-Vorschlagswerkzeug,
  CSV-Massenimport
- Multiuserfähige Benutzerverwaltung über ein frei konfigurierbares
  Gruppen-/Berechtigungssystem (Matrix Modul × Aktion; eingebaute Gruppen
  `admin`, `editor` und `public` für Gäste) samt optionaler
  Selfservice-Registrierung
- Anmeldung mit Benutzername **oder** E-Mail-Adresse; die Adresse ist nur für
  Konten mit Bearbeitungs- oder Veröffentlichungsrechten Pflicht (#348)
- Zweiter Faktor wahlweise als **Passkey** (WebAuthn/FIDO2 — Fingerabdruck,
  Gesicht, Geräte-PIN oder Sicherheitsschlüssel, #353), Authentikator-App
  (TOTP) oder Einmalcode per E-Mail (#354). Der Passkey ist der einzige der
  drei, der gegen Phishing trägt: Er ist an die Domain gebunden und lässt sich
  auf einer nachgebauten Seite nicht verwenden. Dazu konfigurierbare Pflicht
  pro Gruppe, optional Microsoft Entra ID SSO, Session-Hardening,
  Rate-Limiting, revisionssicheres Audit-Log
- JSON-API mit benutzergebundenen, rechtebegrenzten API-Schlüsseln
- Foto- und Videopflege je Pferd (Hauptbild, Reihenfolge, Bildunterschrift),
  Auslieferung ausschliesslich über eine zugriffsgeschützte Route
- Plugin-System mit Hooks, eigenem Addon-Store und Referenz-Plugin
- Zeitgesteuerte Aufgaben (Cron/Scheduler), automatische externe Backups
  (S3/WebDAV/FTPS, optional inkl. hochgeladener Dateien), E-Mail-Digest,
  Auto-Update mit Pflicht-Backup
- **Integritätsprüfung und Selbstreparatur** (#403): Die Installation vergleicht
  ihre Kern-Dateien gegen die Prüfsummen der ausgelieferten Fassung und meldet
  jede Abweichung im Adminbereich; fehlende oder veränderte Kern-Dateien lassen
  sich von dort wiederherstellen. Grundlage ist eine ausdrückliche Einteilung
  des Verzeichnisbaums in Kern, Betreiber-Daten und Laufzeit — ein Update fasst
  nur den Kern an, und gelöscht wird ausschliesslich mit Nachweis
- Mehrsprachigkeit (Deutsch/Englisch)
- DSGVO-Kontaktformular inkl. Verwaltung (Anonymisierung/Löschung) im Admin-Bereich
- Impressum & Datenschutzinformationen
- Docker-Deployment sowie klassisches Shared-Hosting über Setup-Wizard

## Bekannte Einschränkungen

- **Automatisierte Testsuite** (PHPUnit, siehe [docs/development.md](docs/development.md#tests)) läuft dreistufig in CI bei jedem PR: Unit-Tests der reinen Logik ohne DB, Integrationstests (Schema, Backups, Scheduler, Pedigree) gegen eine echte Testdatenbank, sowie HTTP-Funktionstests gegen eine automatisch gestartete Instanz — inzwischen 71 Funktionstest-Klassen von Login/2FA über API-Schlüssel, Benutzerverwaltung, Gruppen-Berechtigungen, DSGVO-Verwaltung und Papierkorb bis zu Plugin-Hooks und Abstammungs-Validierung. Ergänzend läuft nächtlich ein Browser-basierter End-to-End-Parcours (siehe [tests/e2e/](tests/e2e/)) sowie manuelle/geskriptete Smoke-Tests vor Releases, siehe [CHANGELOG.md](CHANGELOG.md).

Fehlt dir eine Funktion oder stößt du auf einen Bug? Bitte über [Issues](../../issues) melden.

## Konfiguration

Die Datenbankverbindung und sicherheitsrelevante Werte werden in [`config/config.php`](config/config.php) geladen. Es gibt zwei unterstützte Wege, die App zu konfigurieren — sie können auch gemischt werden, da Umgebungsvariablen immer Vorrang vor `config/db_config.php` haben.

### Variante A: Mit Umgebungsvariablen (empfohlen für Docker/VPS)

Diese Variante braucht keine `config/db_config.php` und funktioniert zuverlässig, solange die Variablen dem PHP-Prozess tatsächlich vererbt werden (z. B. über `docker run --env-file`, `docker-compose.yml` unter `env_file:`, oder eine systemd-Unit mit `Environment=`). Bei klassischem Shared-Hosting mit Apache + PHP-FPM funktioniert das oft **nicht zuverlässig** (siehe Hinweis unten) — dort eher Variante B nutzen.

| Variable        | Pflicht | Default            | Beschreibung |
|------------------|:---:|---------------------|--------------|
| `DB_HOST`        | –  | `127.0.0.1`          | DB-Host oder Unix-Socket-Pfad (beginnt mit `/`). `127.0.0.1` und `::1` sind reines TCP; wer den lokalen Socket meint, trägt `localhost` oder den Pfad ein |
| `DB_PORT`        | –  | `3306`               | DB-Port |
| `DB_NAME`        | –  | `hengstverzeichnis`  | Datenbankname |
| `DB_USER`        | ✅ | –                    | DB-Benutzername |
| `DB_PASS`        | ✅ | –                    | DB-Passwort |
| `DB_SSL`         | –  | `false`              | `true`/`1` aktiviert SSL/TLS zur DB |
| `DB_SSL_VERIFY`  | –  | `true`, sobald `DB_SSL_CA` gesetzt ist, sonst `false` | Server-Zertifikat der DB verifizieren. Ohne Prüfung ist die Verbindung zwar verschlüsselt, aber nicht authentifiziert – eine hinterlegte CA-Datei bliebe wirkungslos |
| `DB_SSL_CA`      | –  | –                    | Pfad zur CA-Datei, falls `DB_SSL=true`. Ohne Angabe gilt der Zertifikatsspeicher des Systems; gibt es keinen, scheitert die Verbindung, statt unverschlüsselt zu laufen |
| `APP_KEY`        | ✅ | –                    | 32-Byte-Hex-Schlüssel (AES-256-GCM) für verschlüsselte Werte (u. a. SMTP-Passwort, TOTP-Secrets) |
| `BACKUP_KEY`     | – (empfohlen mit externen Backups) | – (Sicherungen unverschlüsselt, Warnung unter Admin → Backups) | Eigener Schlüssel (mindestens 32 Zeichen, nicht der `APP_KEY`), mit dem jede externe Sicherung vor dem Hochladen verschlüsselt wird. **Zusätzlich außerhalb des Servers aufbewahren**, ohne ihn lässt sich keine davon öffnen. Siehe [docs/security.md](docs/security.md) |
| `APP_URL`        | – (dringend empfohlen) | – | Feste Basis-URL der Instanz für Links in Mails. **Ohne `APP_URL`, `TRUSTED_HOSTS` und Stamm-URL (Admin → Systemeinstellungen) werden Passwort-Reset-, Verifizierungs- und Adressbestätigungs-Mails nicht verschickt**, Selbstregistrierung und Adressänderung sind gesperrt (Schutz vor Reset-Link-Poisoning, siehe `docs/security.md`). Die Stamm-URL in den Systemeinstellungen hat Vorrang. Ohne sie und ohne `base_url` binden Passkeys an den geprüften Host der Anfrage — ein späterer Wechsel auf einen anderen Hostnamen macht so registrierte Passkeys unbrauchbar (siehe `docs/security.md`, „Passkeys“) |
| `APP_ENV`        | –  | `production`, sobald die Instanz konfiguriert ist (DB-Env-Variablen oder `db_config.php`); `development` nur im unkonfigurierten Checkout | `production` deaktiviert Fehlerausgaben im Browser. Protokolliert wird in **beiden** Betriebsarten alles (`error_log`) |
| `TRUSTED_PROXIES`| –  | – (kein Proxy vertraut) | Kommagetrennte Liste vertrauenswürdiger Reverse-Proxy-IPs/-Netze, siehe unten |
| `TRACKING_DOMAINS`| – | – (kein Tracking) | Kommagetrennte Liste von `https://`-Origins (Matomo/Google Analytics o. Ä.), die in der Content-Security-Policy freigeschaltet werden. Alternative ohne Env-Var: Admin → Systemeinstellungen. |
| `TRUSTED_HOSTS`  | –  | – (Host-Header nur syntaktisch geprüft; keine Token-Links ohne feste Stamm-URL) | Kommagetrennte Liste erlaubter Hostnamen (führender Punkt = beliebige Subdomain). Ohne feste Stamm-URL bilden Token-Links in Mails den Host nur aus dieser Allowlist |
| `OIDC_ISSUER_URL` / `OIDC_CLIENT_ID` / `OIDC_CLIENT_SECRET` | – | – (SSO deaktiviert) | Aktivieren zusammen den generischen OIDC-Login (Authentik, Keycloak, …) per Discovery; `OIDC_PROVIDER_LABEL` benennt den Login-Button. Siehe [docs/security.md](docs/security.md) |
| `ENTRA_TENANT_ID` / `ENTRA_CLIENT_ID` / `ENTRA_CLIENT_SECRET` | – | – (SSO deaktiviert) | Microsoft-Kurzform des SSO-Logins (feste Entra-Endpunkte, ohne Discovery); `OIDC_*` hat bei vollständiger Konfiguration Vorrang |
| `OIDC_TRUST_IDP_MFA` / `OIDC_MFA_AMR_VALUES` / `OIDC_MFA_ACR_VALUES` | – | aus / `mfa` / leer | SSO-Logins verlangen wie der Passwort-Login den lokalen zweiten Faktor bzw. dessen Einrichtung. `OIDC_TRUST_IDP_MFA=1` lässt ihn nur entfallen, wenn das ID-Token MFA über `amr` oder `acr` (kommagetrennte Werte) nachweist; gilt in beiden SSO-Modi. Siehe [docs/security.md](docs/security.md) |

Neuen `APP_KEY` generieren:
```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

#### Ersteinrichtung ganz ohne Wizard (optional)

Zusätzlich zu den DB-Variablen können folgende optionale Variablen gesetzt werden, um auch den ersten Admin-Account automatisch anzulegen:

| Variable | Pflicht | Beschreibung |
|---|:---:|---|
| `SITE_NAME` | – | Name des Verbands / der Seite |
| `ADMIN_USERNAME` | – | Benutzername des ersten Admin-Accounts (kein `@`, höchstens 50 Zeichen, kein reservierter Name wie `admin`, `root`, `administrator`) |
| `ADMIN_EMAIL` | – | E-Mail-Adresse des ersten Admin-Accounts |
| `ADMIN_PASSWORD` | – | Passwort des ersten Admin-Accounts (mind. 8 Zeichen, kein Beispielpasswort wie `change-me`) |

Sind **alle vier** zusätzlich zur Datenbankverbindung und `APP_KEY` gesetzt, wird der Setup-Wizard komplett übersprungen: Beim ersten Aufruf wird das Schema importiert und der Admin-Account angelegt. Danach leitet die App auf `/login` weiter — **dort meldet sich der Betreiber mit `ADMIN_USERNAME` oder `ADMIN_EMAIL` und `ADMIN_PASSWORD` an** und richtet anschließend die verpflichtende Zwei-Faktor-Authentifizierung ein. Der erste Aufruf selbst meldet niemanden an: Wer auch immer `/setup` zuerst aufruft, bekommt keine Sitzung für das neue Konto.

**Sobald eine `ADMIN_*`-Variable gesetzt ist, müssen alle gültig sein** — ebenso die Datenbankverbindung, `SITE_NAME` und `APP_KEY`. Andernfalls zeigt `/setup` eine Fehlerseite (HTTP 503) mit den zu korrigierenden Variablen, aber **kein Formular**. Ein Rückfall auf den Wizard würde sonst dem ersten beliebigen Besucher das Anlegen des Admin-Kontos anbieten.

Empfehlung: Nach der Einrichtung die `ADMIN_*`-Zeilen aus der `.env` entfernen, den Container mit `docker compose up -d` neu erstellen und das Passwort im Profil ändern. Die Werte stehen im Klartext in der Datei und in der Container-Umgebung, und die App erzwingt für diesen Admin keinen Passwortwechsel (Begründung bei `SetupController::provision()`).

Ohne `ADMIN_*` (etwa nur `SITE_NAME` oder nur die Datenbankverbindung) zeigt der Wizard nur noch die Abschnitte an, die noch nicht über Env-Variablen feststehen — so kann z. B. nur noch der erste Admin-Account manuell angelegt werden, ohne versehentlich bereits korrekte DB-/Verbandseinstellungen zu überschreiben.

Beispiel `.env` für Docker (mit vollautomatischer Ersteinrichtung):
```env
DB_HOST=db
DB_PORT=3306
DB_NAME=hengstverzeichnis
DB_USER=hengst_user
DB_PASS=<eigener Zufallswert>
DB_ROOT_PASS=<eigener Zufallswert, nur für den db-Container>
APP_KEY=<generierter 64-stelliger Hex-Wert>
APP_ENV=production

SITE_NAME=Mein Verband
ADMIN_USERNAME=verbandsadmin
ADMIN_EMAIL=admin@example.org
ADMIN_PASSWORD=<eigenes, starkes Passwort>
```

`DB_PASS` und `DB_ROOT_PASS` sind für `docker-compose.yml` Pflicht und brauchen eigene Zufallswerte, etwa aus `openssl rand -hex 16`. In `.env.example` sind sie bewusst leer: `./docker-start.sh` trägt beim Anlegen der `.env` welche ein, wer die Datei von Hand kopiert, setzt sie selbst. Fehlt ein Wert, bricht `docker compose` ab. Früher galt still das Root-Passwort `root`, und eine unveränderte Kopie von `.env.example` setzte `change-me` für das App-Konto und `change-me-too` für Root. Der App-Container bekommt `DB_ROOT_PASS` leer, nur der Dienst `db` erhält den Wert (GHSA-58h6-g9mx-7ffr).

### Variante B: Ohne Umgebungsvariablen (Setup-Wizard, klassisches Webhosting)

Ohne gesetzte Umgebungsvariablen und ohne vorhandene `config/db_config.php` leitet die App beim ersten Aufruf automatisch auf `/setup` weiter. Dort werden DB-Zugangsdaten über ein Formular eingegeben; beim Absenden erzeugt die App `config/db_config.php` (inkl. eines frisch generierten `app_key` sowie `app_env => 'production'`, damit keine PHP-Fehlerdetails an Besucher ausgegeben werden) und legt den ersten Admin-Account an.

Voraussetzung: Der Webserver-Prozess braucht Schreibrechte auf den Ordner `config/` (nicht nur auf die Datei), sonst schlägt das Schreiben fehl. Die Datei wird atomar geschrieben – erst eine temporäre Datei im selben Ordner, dann Umbenennen; daneben entsteht die Sperrdatei `config/.db_config.lock`. Bei gesetztem Sticky-Bit (Docker-Image) muss `db_config.php` dem PHP-Benutzer gehören, was der Fall ist, wenn der Assistent sie angelegt hat. Sonst scheitert das Speichern von Systemeinstellungen sicher mit einer Fehlermeldung, die Datei bleibt unverändert.

Der Assistent fragt außerdem die **Stamm-URL** ab (öffentliche Adresse der Instanz, ausgeblendet bei gesetztem `APP_URL`). Sie steht in den Links der Passwort-Reset-Mails; ohne sie werden diese Mails nicht verschickt. Lokale und private Adressen werden wie in den Systemeinstellungen abgelehnt – für Testinstallationen das Feld leer lassen oder `APP_URL` setzen.

`config/db_config.php` enthält Klartext-Secrets und ist bewusst in `.gitignore` eingetragen — sie darf **niemals** committet werden.

### Reverse Proxy & Client-IP-Erkennung

Läuft die App hinter einem Reverse Proxy oder Load Balancer (nginx, Traefik, Cloudflare, ein weiterer Docker-Container o. ä.), sieht PHP standardmäßig nur die IP des Proxys als `REMOTE_ADDR` — nicht die des echten Clients. Der Proxy meldet die echte Client-IP über `X-Forwarded-For` und das Protokoll (http/https) über `X-Forwarded-Proto`.

**Diese Header werden nur ausgewertet, wenn die unmittelbar verbindende Gegenstelle explizit über `TRUSTED_PROXIES` als vertrauenswürdig gelistet ist.** Ohne das würde jeder Client diese Header selbst gefälscht mitschicken können, um z. B. IP-basiertes Rate-Limiting beim Login zu umgehen oder Audit-Logs zu fälschen — deshalb ist der Default "kein Proxy vertraut", auch wenn ein `X-Forwarded-For`-Header ankommt.

```env
# Einzelne IP(s) und/oder CIDR-Netze, kommagetrennt
TRUSTED_PROXIES=10.0.0.5
TRUSTED_PROXIES=172.16.0.0/12,10.0.0.5
```

**Ohne zuverlässige Umgebungsvariablen** (klassisches Webhosting, siehe Variante B
oben, wo Env-Variablen oft nicht ankommen) lässt sich derselbe Wert alternativ
unter **Admin → Systemeinstellungen → „Vertrauenswürdige Reverse-Proxy-IPs"**
setzen — wird dann in der Datenbank gespeichert (Tabelle `settings`) und gilt für
alle Exemplare der Anwendung, auch nach einem neuen Image. Eine gesetzte
Umgebungsvariable hat weiterhin immer Vorrang vor diesem Wert. Dasselbe gilt für
die Tracking-Domains.

- **Ist die Datenbank nicht erreichbar, wird keinem Proxy geglaubt**, außer die
  Umgebungsvariable ist gesetzt.
- Stand der Wert bisher in `config/db_config.php`, wird er beim ersten Aufruf
  einmalig in die Datenbank übernommen. Danach zählt die Zeile in der Datei nicht
  mehr und kann gelöscht werden. Nach einem Werksreset würde ein noch
  vorhandener Altwert erneut übernommen.
- Im Container ohne eingebundene `db_config.php` verschwindet die Datei schon beim
  Wechsel auf das neue Image. Beide Werte vorher notieren und danach einmal neu
  eintragen.

Von Hand, etwa wenn ein falscher Wert die Anmeldung stört (gilt ab dem nächsten
Aufruf; ein leerer Wert heißt „keinem Proxy vertrauen“):

```sql
INSERT INTO settings (setting_key, setting_value) VALUES ('trusted_proxies', '10.0.0.5')
  ON DUPLICATE KEY UPDATE setting_value = '10.0.0.5';
```

Typische Werte:
- Reverse Proxy als eigener Container im selben Docker-Netzwerk: das Docker-Bridge-Subnetz (z. B. `172.16.0.0/12` für den Standard-Bridge-Bereich, oder das projektspezifische Subnetz — mit `docker network inspect` prüfen) oder die feste Container-IP
- Externer Reverse Proxy/Load Balancer: dessen öffentliche oder interne IP
- Cloudflare o. ä.: die vom Anbieter veröffentlichten IP-Bereiche

Betrifft: Client-IP in `AuditLogger`/`RateLimiter` (Login-Rate-Limiting, Audit-Log) sowie die HTTPS-Erkennung für sichere Session-Cookies und die automatische `APP_URL`-Ermittlung.

### Gesundheitsseite (`/health`)

Für Lastverteiler und Container. Sie braucht keine Anmeldung, legt keine Sitzung an
und fragt kurz die Datenbank:

| Antwort | Status | Bedeutung |
|---|---|---|
| `ok` | 200 | Die Anwendung läuft und erreicht ihre Datenbank |
| `nicht ok` | 503 | Die Datenbank antwortet nicht. Die Ursache steht nur im Fehlerprotokoll |

Im **Wartungsmodus** bleibt die Antwort `ok`, solange die Datenbank antwortet: Das
Exemplar ist gesund, und ein Neustart mitten in der Wartung würde schaden. Besucher
sehen trotzdem die Hinweisseite. Nur während ein Update gerade Dateien
zurückrollt, kommt `nicht ok`.

Von Hand prüfen:

```bash
curl -i http://localhost:8080/health
docker compose ps          # Spalte STATUS: healthy / unhealthy
```

`docker-compose.yml` fragt die Seite alle 30 Sekunden ab. Wer eine eigene
Compose-Datei hat, übernimmt den Abschnitt `healthcheck` des Dienstes `app`.

### Priorität & Rotation

Ist sowohl eine Umgebungsvariable als auch `config/db_config.php` vorhanden, gewinnt die Umgebungsvariable pro Einzelwert. Beim Rotieren von `DB_PASS` oder `APP_KEY`: Anwendung danach neu starten, damit die neuen Werte geladen werden. Ein neuer `APP_KEY` macht bereits verschlüsselte Werte (SMTP-Passwort, TOTP-Secrets) unlesbar — diese müssen anschließend neu gesetzt bzw. neu eingerichtet werden. Ein nicht lesbares TOTP-Secret wird fail-closed abgelehnt (Audit-Log „TOTP-Secret nicht lesbar“): Betroffene melden sich per Backup-Code an, die Verwaltung setzt ihre 2FA zurück.

## Lizenz & Copyright

Copyright © 2026 Tim Heyne — lizenziert unter der [AGPL-3.0](LICENSE).

Die Anwendung zeigt im Footer neben dem Copyright des jeweiligen Betreibers
(Inhalte/Daten der Installation) den Autorenvermerk des Frameworks an. Dieser
Vermerk ist Teil der „Appropriate Legal Notices" im Sinne von § 5(d) AGPL-3.0
und bleibt in abgeleiteten Installationen erhalten.
