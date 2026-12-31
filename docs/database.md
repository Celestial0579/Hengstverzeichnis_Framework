# Datenmodell

MySQL/MariaDB, `InnoDB`, durchgängig `utf8mb4_unicode_ci`. Initiales Schema:
[`database/schema.sql`](../database/schema.sql). Laufende Schema-Änderungen
werden zusätzlich idempotent in `App\Service\SchemaMigrator`
([src/Service/SchemaMigrator.php](../src/Service/SchemaMigrator.php))
nachgezogen — automatisch beim Verbindungsaufbau über
`Database::ensureSchemaUpToDate()` oder explizit per
`SchemaMigrator::run()`, siehe
[Schema-Migration](#schema-migration-versioniert-idempotent) und
[architecture.md](architecture.md#datenbank-zugriff-srcdatabasephp).

## Entity-Overview

```
horses ──sire_id──┐
   │  ──dam_id─────┤→ horses (Selbstreferenz: Vater/Mutter)
   │  ──breeding_station_id──→ breeding_stations
   │
   ├──< horse_registrations   (weitere Lebensnummern je Pferd, #246)
   │
   └──< horse_persons >── persons
                              (m:n über horse_persons, mit Rolle)

users            (eigenständig, Admin-Bereich Login)
groups / user_groups / group_permissions
                  (Gruppen-/Berechtigungssystem, einziges Rechtemodell)
api_keys          (benutzergebundene, rechtebegrenzte API-Schlüssel)
plugins           (aktivierte Plugins inkl. Versions-/Inhalts-Fingerabdruck)
addon_repos       (konfigurierte Addon-Store-Quellen samt Katalog-Cache)
settings          (Key/Value: Branding, SMTP, System-Einstellungen,
                   feature_visibility__<key>, Cron-/Backup-/Digest-Status)
password_resets   (Einmal-Tokens für "Passwort vergessen")
email_2fa_codes   (Einmalcodes des zweiten Faktors per E-Mail, #354)
horse_media       (Fotos und Video-Links je Pferd, #339)
login_attempts    (Rate-Limiting: Login, Login je IP, 2FA, Backup-Code,
                   Passwort-Reset, Registrierung, DSGVO-Formular)
api_guest_requests (Zähler für API-Abrufe ohne Schlüssel, je Anschluss und Minute)
gdpr_requests     (öffentliches DSGVO-Kontaktformular)
audit_logs        (Revisionssicheres Protokoll aller sicherheitsrelevanten Aktionen)
```

## Tabellen im Detail

### `horses`
Zentrale Entität: ein Pferd (i. d. R. Hengst, Modell ist aber generisch).

- `ueln` – Unique Equine Life Number, eindeutig (deutsche/Haupt-UELN)
- `foreign_ueln` – UELN im Ursprungsland, falls abweichend.
  **Kompatibilitätsfeld seit #246**: weitere Nummern leben in
  `horse_registrations` (siehe unten); das Admin-Formular befüllt
  `foreign_ueln` nicht mehr, CSV-Import und API-Ausgabe nutzen es weiterhin,
  die Anzeige fällt darauf zurück, solange die Kindtabelle für ein Pferd
  leer ist
- `sire_id`/`dam_id` – FK auf `horses.id`, `ON DELETE SET NULL`, sobald
  Vater/Mutter als eigener Datensatz existiert und verknüpft ist
- `sire_name`/`sire_ueln`, `dam_name`/`dam_ueln` – "Platzhalter"-Felder für
  noch **nicht verknüpfte** Eltern (nur Name/UELN als Freitext bekannt).
  Das Merge-/Match-Tool (`HorseController::matches()`) schlägt anhand dieser
  Platzhalter mögliche Verknüpfungen mit existierenden Datensätzen vor.
- `breeding_station_id` (FK) und `breeding_station` (doppelt belegt: bei
  gesetzter `breeding_station_id` die denormalisierte Kopie des
  Stationsnamens, sonst Freitext z. B. aus dem CSV-Import)
- `is_published` – **das** Sichtbarkeitsflag: nur `1` erscheint im
  öffentlichen Katalog, auf der Detailseite und in der API. Bewusst
  unabhängig vom Lebenszyklus-`status`; neue Pferde sind per Default
  unveröffentlicht. Veröffentlichen erfordert das `publish`-Recht
  (einzeln im Formular oder als Massen-Aktion in der Admin-Liste).
- `sex` – `stallion` | `mare` | `gelding` | `NULL` (= unbekannt, Altbestand).
  Grundlage der Geschlechts-Validierung der Abstammung (#166): `sire_id`
  darf auf keine Stute zeigen, `dam_id` auf keinen Hengst/Wallach; Pferde
  ohne Geschlechtsangabe bestehen jede Prüfung (#165)
- `breed` – Rasse als Freitext, bewusst keine normierte Rasseliste (#163)
- `birth_date` – vollständiges Geburtsdatum (#188), führend wenn gesetzt:
  `birth_year` wird dann serverseitig daraus abgeleitet. `birth_year` bleibt
  eigenständig befüllbar (Altbestand kennt oft nur das Jahr) und ist die
  Filter-/Plugin-Schnittstelle
- `birth_date_precision` – `day` | `year`, Vorgabe `day` (#379). Sagt, wie
  genau `birth_date` gemeint ist. `year` heißt: Nur das Jahr ist bekannt,
  Monat und Tag sind Platzhalter — in dieser Branche ist das der 1. Januar.
  Im Altbestand traf das **887 von 1885** Pferden bei 11 Februargeburten;
  Fjordpferde fohlen im Frühjahr, das ist keine Häufung, sondern eine
  Konvention.

  Das Datum bleibt dabei **gespeichert**: Es ist der Wert, den die Quelle
  liefert, und wer ihn leert, holt ihn sich beim nächsten Abgleich zurück —
  und verliert die Pferde, die wirklich am 1. Januar geboren sind. Nur die
  öffentliche Anzeige richtet sich nach der Genauigkeit.

  **Es gibt kein Backfill.** Welche 1.-Januar-Zeile ein Platzhalter ist und
  welche eine echte Neujahrsgeburt, kann nur die jeweilige Instanz
  entscheiden. Vorgabe `day` heißt deshalb: Ein Bestand sieht nach dem Update
  aus wie vorher. `birth_year` bleibt unabhängig davon die Filter- und
  Plugin-Schnittstelle
- `height_cm` – Stockmaß in cm (#188), plausibler Bereich 50–250
- `status` – `active` | `inactive`; seit dem Status-Split (#188) **nur noch
  der Zuchtstatus**, rein informativ, steuert die öffentliche Sichtbarkeit
  **nicht**. Der frühere Enum-Wert `deceased` wurde per Migration in
  `is_deceased = 1` + `status = 'inactive'` überführt
- `is_deceased`/`death_year` – Lebensstatus (#188), unabhängig vom
  Zuchtstatus: ein Tier kann verstorben und zu Lebzeiten dennoch `active`
  geführt sein. Ein gesetztes `death_year` impliziert `is_deceased = 1`
  (serverseitig normalisiert); `death_year < birth_year` wird abgelehnt
- `deleted_at` – Soft-Delete (Papierkorb), `NULL` = aktiv
- `deactivated_at` / `deactivated_reason` – **Sperre**, seit #358 ein eigener
  Zustand neben `deleted_at`. Bis v0.8 war beides dieselbe Spalte: Was der Code
  „deaktiviert" nannte, war der Papierkorb — eine Sperre liess sich damit weder
  begründen noch gezielt aufheben. `deactivated_reason` ist ein stabiler
  Schlüssel (z. B. `dormant_no_factor_no_email`), kein Freitext.
- `unprotected_since` – Fristanker für die 180-Tage-Regel (#358): seit wann
  steht das Konto ohne zweiten Faktor **und** ohne E-Mail da? `NULL` = derzeit
  nicht in diesem Zustand. `created_at` taugt dafür nicht — wer einem alten
  Konto die Adresse entzieht, wäre sonst sofort überfällig, und wer eine
  hinterlegt, bekäme die Frist nie zurückgesetzt.
- `email` – seit #348 **optional** (`NULL` erlaubt). `UNIQUE` bleibt; MariaDB
  lässt beliebig viele `NULL` zu.
- `pending_email` / `pending_email_token` / `pending_email_expires_at` –
  beantragte, noch **nicht gültige** Adresse aus der Selbstbedienung (#357).
  Gespeichert wird nur der SHA-256-Abdruck des Tokens (Muster
  `password_resets`), Frist 48 Stunden. Bis zur Bestätigung gilt die
  bisherige Adresse — sonst trüge sich ein Angreifer mit übernommener Sitzung
  eine eigene ein und bekäme damit den Passwort-Reset-Weg. Jeder
  Passwortwechsel (alle vier Wege), eine Adressänderung durch die Verwaltung
  und der „2FA Reset" leeren die drei Spalten (Audit M16,
  `KontoSicherheit::ADRESSANTRAG_LEEREN` bzw. `adressantragVerwerfen()`). Die
  Übernahme ist ein bedingtes `UPDATE` auf Token, Frist und aktives Konto;
  nur `rowCount() = 1` gilt als Erfolg (Audit N53, `App\Service\AdressWechsel`).
  Die Adresse eines Kontos im Papierkorb gilt als vergeben — der
  `UNIQUE`-Index auf `email` zählt es mit (Audit N52).

### Generierte Suchspalten (`horses`, `horse_media`)

Seit `SCHEMA_VERSION` 34 (#507, #509) tragen zwei Tabellen Spalten, die die
Datenbank selbst aus einer anderen Spalte berechnet:

| Spalte | Ausdruck | Wofür |
|---|---|---|
| `horses.name_soundex` | `SOUNDEX(name)` | Dubletten-Vorauswahl: gleiches Klangbild |
| `horses.name_prefix3` | `LEFT(name, 3)` | Dubletten-Vorauswahl: gleicher Namensanfang |
| `horses.image_basename` | Dateiname aus `image_url` | Referenzprüfung vor dem Löschen einer Bilddatei |
| `horse_media.file_basename` | Dateiname aus `file_name` | dieselbe Prüfung |

„Dateiname" heißt: ohne Pfad, Query und Fragment — das, was die Auslieferung
tatsächlich auflöst (`HorseImagePath::datei()`).

**Warum generiert:** Die Abfragen verglichen bisher eine Funktion auf der
Spalte (`SOUNDEX(p.name) = …`, `SUBSTRING_INDEX(…) IN (…)`). Darauf greift
kein Index, jede Prüfung las die ganze Tabelle. Eine generierte Spalte lässt
sich indizieren und kann nicht veralten — eine gewöhnliche Spalte müsste jeder
Schreibweg nachführen, auch CSV-Import, Zusammenführen und Direktimporte.

**Warum unsichtbar (`INVISIBLE`):** `SELECT *` liefert die Spalten nicht.
`DatabaseDumper` baut seine `INSERT`-Zeilen aus `SELECT *`; eine sichtbare
generierte Spalte stünde dort mit Wert, und das Zurückspielen scheiterte.
So bleiben Sicherung, Export und jeder Code, der eine Zeile liest und wieder
schreibt, unberührt. Wer die Spalten braucht, nennt sie beim Namen — und
schreibt nie in sie.

**Nur auf MariaDB.** MySQL kennt unsichtbare Spalten erst ab 8.0.23 und
schreibt sie in `SHOW CREATE TABLE` als `/*!80023 INVISIBLE */`. Solche
Kommentare weist der Dump-Prüfer des Addons `datenmigration` ab; eine Instanz
auf MySQL könnte ihren eigenen Export nicht mehr einspielen. In `schema.sql`
stehen die Spalten deshalb in `/*M!100303 … */` (führt nur MariaDB aus), und
der Migrator legt sie nur auf MariaDB an. Auf MySQL laufen die Abfragen auf
dem bisherigen Weg ohne Index.

**Regel für künftige generierte Spalten:** immer `VIRTUAL INVISIBLE` und nur
auf MariaDB, in `schema.sql` wie im Migrator (Schritt 26c zeigt das Muster).
Abfragen, die sie nutzen, brauchen einen Rückfall für den Fall, dass sie
fehlen (SQLSTATE `42S22`): zwischen Update und Migration, nach dem
Zurückspielen einer älteren Tabelle und auf MySQL.

### `horse_registrations`
Weitere Lebensnummern / Registriernummern je Pferd (#246):
Doppel-/Mehrfachregistrierung in mehreren Zuchtbüchern plus
Altbestands-Kennungen — mehr als zwei Nummern pro Pferd sind real
(die frühere `' / '`-Verkettung im 50-Zeichen-Feld `foreign_ueln` hat
Nummern abgeschnitten). `horse_id` (FK, `ON DELETE CASCADE`),
`registration_number` (max. 50 Zeichen, indiziert für die Suche),
`sort_order` für stabile Reihenfolge. `horses.ueln` bleibt die
Primärnummer und wird hier nicht dupliziert. Die Migration zerlegt
bestehende `foreign_ueln`-Verkettungen einmalig in Einzelzeilen
(`foreign_ueln` selbst bleibt unangetastet). Öffentliche Suche, API-Suche
und die Platzhalter-Auflösung des `PedigreeBuilder` finden Pferde auch
über diese Nummern.

### `horse_persons`
m:n-Verknüpfung zwischen Pferd und Person mit Rolle (`breeder`, `owner`,
`keeper`) und optionalem Zeitraum (`from_year`/`until_year`). Ein Pferd kann
also z. B. mehrere Besitzer über die Zeit hinweg haben. `person_id` ist
`NULL`-fähig (Zuordnung kann auch nur über eine Deckstation erfolgen,
`breeding_station_id`/`breeding_station_text` auf dieser Tabelle).
`ON DELETE CASCADE` auf beide Richtungen.

Wie alle Schema-Änderungen doppelt gepflegt: im Ersteinrichtungs-Schema
`database/schema.sql` **und** idempotent in
`App\Service\SchemaMigrator` für bestehende Installationen.

### `persons`
Züchter/Besitzer/Halter. Strukturierte Felder seit #188: `street`,
`house_number`, `postal_code`, `city`, `state` (Bundesland/Kanton, seit #256,
Freitext), `country` (Freitext, auch Kürzel wie
`NO`) und `email`; `contact_info` bleibt als Freitext-Restfeld (z. B. Telefon).
`membership_status` (Mitgliedsstatus beim Verband, Freitext) ist seit v0.9.0
ausgedient: Der Kern zeigt es nicht mehr an und nimmt es nicht mehr entgegen,
die Spalte bleibt nur noch bis zum darauffolgenden Release stehen, damit die
Bestandswerte gesichert werden können (#349). Geführt wird die Angabe jetzt
vom Addon `mitgliedsstatus`.
**Öffentlich (und im Plugin-Hook-Payload) erscheinen nur `city`, `state`
und `country`** – Straße, Hausnummer, PLZ und E-Mail sind
Admin-only. Die Trennlinie ist nicht die Feldanzahl, sondern: zustellbare
Angaben bleiben intern, grobe geografische Verortung ist öffentlich. `is_published`
(Default `0` = unveröffentlicht): nur veröffentlichte Personen erscheinen
auf öffentlichen Seiten, in Filterlisten und in der API. `deleted_at` für
Soft-Delete. Wird über die DSGVO-Verwaltung ggf. anonymisiert (Name wird
durch `"Anonymisierte Person (#<id>)"` ersetzt, `contact_info` und **alle**
strukturierten PII-Felder werden `NULL`) statt
zwingend gelöscht, um bestehende `horse_persons`-Zuordnungen (Provenienz der
Zuchtdaten) zu erhalten. Die DSGVO-Personensuche findet Personen auch über
die `email`-Spalte.

### `breeding_stations`
Deckstationen/Gestüte als eigenständige Entität (Name, Kontakt, Adresse).
Strukturierte Anschrift seit #256: `street`, `house_number`, `postal_code`,
`city`, `state`, `country`. Das alte Freitextfeld `address` bleibt bestehen und
wird **nicht** automatisch zerlegt – der Bestand ist real mehrzeilig
(`"Weideweg 1\n24000 Kiel"`), eine Zerlegung wäre geraten (dieselbe
Entscheidung wie bei den Personendaten in #188). Angezeigt wird `address`
deshalb weiterhin, solange die Einzelfelder leer sind; das Admin-Formular hält
es bearbeitbar, damit Altbestand von Hand übertragen und danach geleert werden
kann. Anders als bei Personen ist hier die **gesamte** Anschrift öffentlich –
eine Deckstation ist eine Geschäftsadresse, keine Privatperson.
`is_published` (Default `0` = unveröffentlicht): unveröffentlichte Stationen
liefern auf `/station?id=` eine 404, und sämtliche `station_*`-Felder auf
der Pferde-Detailseite (inkl. der an Plugins übergebenen) sind dann `null`.
`deleted_at` für Soft-Delete.

### `users`
Admin-Bereich-Accounts. Rechte ergeben sich ausschließlich aus der
Gruppenmitgliedschaft (`groups`/`user_groups`/`group_permissions`, siehe
[security.md](security.md#autorisierung)) – es gibt keine Rollen-Spalte mehr.
Angemeldet wird mit `username` **oder** `email` (#348) – neue Benutzernamen
dürfen deshalb kein `@` enthalten, sonst wäre die Kennung mehrdeutig.
`email` ist seit v0.9 **NULL-bar**: Konten ohne Bearbeitungs- oder
Veröffentlichungsrechte dürfen ohne Adresse geführt werden (die Regel steht in
`App\Permission\EmailRequirement`). `UNIQUE` bleibt – MariaDB lässt beliebig
viele `NULL` zu, aber nur *einen* Leerstring; „keine Adresse" wird deshalb
konsequent als `NULL` gespeichert.

Zweite Faktoren: TOTP (`totp_secret`, `totp_enabled`) und Einmalcode per
E-Mail (`email_2fa_enabled`, #354). Welche ein Konto hat, beantwortet
ausschließlich `App\Security\SecondFactors`; die Speicherung bleibt bewusst
beim Material des jeweiligen Verfahrens, damit Schalter und Geheimnis nicht
auseinanderlaufen. Die 2FA-**Pflicht** ist **pro Gruppe konfigurierbar**
(`groups.require_2fa`); zwingend bleibt sie für `admin`-Mitglieder und
Benutzer ohne Gruppe. `backup_codes` enthält ausschließlich
`password_hash()`-Hashes der Einmal-Codes, nie Klartext. Weitere Spalten:
`session_version` (invalidiert bestehende Sessions bei Passwortänderung),
`last_totp_timeslice` (TOTP-Replay-Schutz),
`email_verification_token`/`-_expires_at` (Selfservice-Registrierung; ein
unbestätigtes Konto löscht die Cron-Aufgabe `users.purge_unverified` 9 Tage
nach `created_at`, Audit N54).
`totp_secret` ist `VARCHAR(255)` und hält den AES-256-GCM-Chiffretext aus
`Crypto::encrypt()` (Base64, 60 Zeichen bei 16 Zeichen Klartext, 76 bei 32).
Ältere Migrationen legten die Spalte mit `VARCHAR(64)` an; SCHEMA_VERSION 24
gleicht sie an `schema.sql` an und verschlüsselt danach verbliebene
Klartext-Secrets (Datenschritt `totp_klartext_verschluesseln`, Audit N8 –
ohne `APP_KEY` bleibt er offen).
`must_change_password` erzwingt eine Passwortänderung beim nächsten Login:
für neu angelegte Konten und, seit Audit N13, wenn die Verwaltung das
Passwort eines **anderen** Kontos neu setzt (nicht beim eigenen). Der Zwang
greift nach dem zweiten Faktor (`LoginSession::establish()`). `deleted_at` für Soft-Delete,
`deactivated_at`/`deactivated_reason`/`unprotected_since` für die Sperre und
die 180-Tage-Regel (#358).

### `password_resets`
Einmal-Token (`token`, `expires_at`) für den "Passwort vergessen"-Flow,
15 Minuten gültig (siehe `AuthController`/`Mailer::sendPasswordResetEmail`).

### `horse_media`
Fotos und Video-Links je Pferd (#339) — seit v0.9 im Kern, vorher das Addon
`galerie`. `type` ∈ {`image`, `video`}; ein Bild trägt `file_name` (denselben
Wert wie `horses.image_url`, also `/uploads/horses/<datei>` — ein Speicherort,
keine Adresse), ein Video eine http(s)-URL.

`is_main` markiert das **Hauptbild** — genau eines, sobald das Pferd Bilder
hat; `App\Service\HorseMedia::syncMainImage()` stellt das nach jeder Änderung
her (ohne Kennzeichnung gewinnt das Bild, dessen Dateiname `horses.image_url`
entspricht, danach die Sortierung; Audit N69). `horses.image_url` bleibt sein
Träger und wird daraus nachgeführt — Katalogkarte, Admin-Liste,
Startseite, JSON-API und drei Addons lesen weiterhin die Spalte. Eine eigene
Kennzeichnung statt `sort_order = 0`, weil Reihenfolge und Hauptbild
verschiedene Fragen sind: Wer umsortiert, will nicht zwangsläufig das
Hauptbild wechseln.

Dateien: Das Löschen eines Bilds und das endgültige Löschen eines Pferds
entfernen die Datei samt Vorschaubildern, sobald kein Medium und kein Pferd
(auch keines im Papierkorb) sie mehr über den Dateinamen referenziert
(`HorseMedia::verwaisteDateienEntfernen()`, Audit N59/N68). Gefragt wird über
die generierten Spalten `file_basename` und `horses.image_basename` (siehe
„Generierte Suchspalten"). Ein
`horses.image_url` ohne Medienzeile (Bestand aus v0.8 ohne Addon `galerie`)
holt der Datenschritt `339b_hauptbild_backfill` nach, und HorseMedia übernimmt
es vor jeder Medienaktion selbst (Audit M40).

Ausgeliefert wird ausschliesslich über `/media/horse-media` mit denselben
Sichtbarkeitsregeln wie das Hauptbild. Fremdschlüssel auf `horses` mit
`ON DELETE CASCADE`.

### `email_2fa_codes`
Einmalcodes des zweiten Faktors per E-Mail (#354). Primärschlüssel
`(user_id, purpose)` – je Vorgang gibt es genau *einen* gültigen Code, ein neu
angeforderter löst den alten ab. `purpose` trennt den Anmeldefaktor (`login`)
vom Probecode beim Einschalten (`setup`). Gespeichert wird nur
`code_hash` (`password_hash()`), dazu `expires_at` und `attempts`;
Fremdschlüssel auf `users` mit `ON DELETE CASCADE`.

### `login_attempts`
Fehlversuchs-Log für `RateLimiter` (siehe [security.md](security.md)),
`type` ∈ {`login`, `login_ip`, `login_net`, `login_konto`, `login_entsperrmail`, `2fa`,
`2fa_email_send`, `backup`, `force_pw_change`, `password_reset`,
`password_reset_to`, `registration`, `verify_resend`, `dsgvo_attempt`,
`dsgvo_request`, `profile_*`} — Plugins können eigene `type`-Werte ergänzen,
höchstens 20 Zeichen (`RateLimiter::MAX_TYPE_LENGTH`, sonst
`InvalidArgumentException`) —, mit `identifier` und `ip_address`. IP-Zähler
führen bei IPv6 das /64 als `identifier` (`2001:db8:1:2::/64`), `ip_address`
die volle Adresse. `password_reset_to` zählt nur einen SHA-256-Abdruck der
Empfängeradresse (`mail:<hash>`).
Beim Login ist der `identifier` seit #348 `uid:<id>|<ip>`, sobald das Konto
gefunden wurde, sonst `kennung:<normalisiert>|<ip>`: Der Zähler hängt am
Konto, nicht an der Schreibweise, sonst gäbe die zweite gültige Kennung
doppelt so viele Versuche.

### `api_guest_requests`
Zähler von `App\Api\GuestLimit` für Abrufe von `/api/v1` ohne Schlüssel (#168,
SCHEMA_VERSION 35): `client` (IPv4-Adresse oder IPv6-/64), `window_start`
(Beginn der Minute, Unix-Zeit), `hits`. Der erste Abruf einer Minute löscht alle
älteren Zeilen.

### `gdpr_requests`
Öffentliches DSGVO-Kontaktformular (`request_type` ∈ {`info`, `deletion`}).
Wird im Admin-Bereich unter „DSGVO“ bearbeitet (`status`: `pending` →
`processed`/`rejected`, `admin_notes` für interne Vermerke).

### `audit_logs`
Append-only Protokoll aller sicherheits-/datenrelevanten Aktionen
(`category` z. B. `horses`, `auth`, `security`, `trash`, `email`, `settings`).
Wird von `AuditLogger::log()` aus praktisch jedem schreibenden Controller
heraus befüllt. Siehe [security.md](security.md#audit-log).

`ip_address` wird nach 90 Tagen geleert (tägliche Aufgabe
`audit_logs.ip_cleanup`, Tiefenaudit T21), der Eintrag bleibt.

**Weitere Ausnahme vom Append-only-Prinzip: die DSGVO-Pseudonymisierung**
(Audit N45, Entscheidung D18). Beim Anonymisieren oder Löschen eines Kontakts
über `/admin/gdpr` ersetzt `AuditLogger::kontaktPseudonymisieren()` in den
Einträgen, die über ihre Kennung am Kontakt hängen, den Namens- bzw.
Notizteil durch `[DSGVO entfernt]` und Adressen des Kontakts in der Kategorie
`email` durch `[Adresse]`. Erfasste Formate: `Kontakt ID {id}: …`, die
Merge-Einträge (`Quelle ID … (…) -> Ziel ID … (…)`, nur die Seite des
Kontakts), aus der Zeit vor #336 `Person ID {id}: …` und `Deckstation ID
{alte id}: …` (über `contact_id_map`) sowie die Notiz einer
Dubletten-Entscheidung (`contact a/b: label (Notiz)`). Das Ereignis (wer, wann,
welche Kennung) und `created_at` bleiben. Neue Einträge zu Kontakten tragen
seit Audit N45 ohnehin nur Kennungen.

### `settings`
Generisches Key/Value-Store für Branding (`site_name`, `primary_color`,
`secondary_color`, `site_logo` - Pfad zum hochgeladenen Logo, `logo_url` nur
als Legacy-Fallback für ältere Installationen) sowie SMTP-/Mail-Konfiguration
(`mail_driver`, `smtp_host`, `smtp_pass` verschlüsselt via `Crypto`, …) und
sonstige Systemeinstellungen — u. a. `feature_visibility__<key>`
(Sichtbarkeit von Plugin-Zusatzfunktionen), `cron_last_run__<name>`,
Backup-/Digest-Konfiguration (Zugangsdaten verschlüsselt), `update_channel`,
`registration_enabled`/`registration_default_group`,
`pedigree_name_unpublished`/`embed_horse_detail`, `language`,
`tracking_code`, `trusted_proxies`/`tracking_domains` (liest schon
`config/config.php`, siehe `App\Service\GemeinsameEinstellungen`) und
`base_url`. Wird bei jedem Request in
`BaseController::__construct()` komplett geladen. Außerdem liegt hier
`schema_version` — der zuletzt vollständig migrierte Schema-Stand (#213,
siehe [Schema-Migration](#schema-migration-versioniert-idempotent)), dazu
`schema_migration_status` (offener oder gescheiterter Lauf) und je
Einmal-Datenschritt ein Marker `migration_<key>`.

`install_epoch` ist die Installationsepoche (Audit M24,
`App\Service\InstallEpoch`): ein Zufallswert, den `SetupController::provision()`
(nach dem Schema-Import, beide Einrichtungswege) und jeder Werksreset
(`SystemReset::truncateAll()`) neu würfeln. Jede Anmeldung und jede halbe
Anmeldung während der 2FA merkt ihn sich in der Sitzung; weicht er ab, verwirft
der `BaseController`-Konstruktor die Identität. So gilt eine vor einem Reset
oder einer Neueinrichtung ausgestellte Sitzung nie für ein neues Konto mit
derselben ID. Bestandsinstallationen erhalten den Wert über den Datenschritt
`installationsepoche` (SCHEMA_VERSION 25, `INSERT IGNORE`, überschreibt nie).
Der Wert ist kein Geheimnis, gehört aber zu genau einer Installation: nicht
manuell in eine andere Instanz kopieren. Ein manuelles Neuwürfeln beendet alle
Anmeldungen.

## Schema-Migration (versioniert, idempotent)

Es gibt **kein klassisches Migrationssystem** (kein `up()`/`down()` pro
Version). Stattdessen leben alle Migrationsschritte — einzeln idempotent
per `SHOW COLUMNS`/`SHOW TABLES`/`SHOW INDEX` bzw.
`CREATE TABLE IF NOT EXISTS` abgesichert — gesammelt in
`App\Service\SchemaMigrator` (#230). Zwei Aufrufwege, EINE Quelle:

- **Automatisch:** `Database::ensureSchemaUpToDate()` delegiert beim ersten
  Verbindungsaufbau pro Request an `SchemaMigrator::run($pdo, true)`. Über
  den in `settings.schema_version` persistierten Stand (#213) kostet das im
  Normalfall genau eine Abfrage; die Schritte laufen nur nach einem Update
  mit erhöhter `SchemaMigrator::SCHEMA_VERSION` (bzw. beim Setup) einmal.
  Das zweite Argument schaltet die Drosselung ein (siehe unten).
- **Explizit:** `SchemaMigrator::run($pdo): array` für Restore-/Import-Wege
  (z. B. ein Datenmigrations-Addon), die nach dem Einspielen eines Dumps
  einer **älteren** Kern-Version das Schema ohne `shell_exec` heben müssen.
  Rückgabe ist die Liste der tatsächlich durchgeführten Schritte (leer =
  nichts zu tun), z. B. für ein Import-Protokoll. `storedVersion($pdo)` /
  `isUpToDate($pdo)` beantworten vorab, ob Migrationen ausstehen.
  `php database/migrate.php` ist nur ein dünner CLI-Wrapper um diese Klasse.

**Reihenfolge bei Restore/Instanz-Umzug: Restore → Migration → App.** Erst
den Dump einspielen, dann `SchemaMigrator::run()` (bzw.
`php database/migrate.php`) laufen lassen, erst danach die App wieder
bedienen — der eingespielte Dump bringt seinen alten
`settings.schema_version`-Stand mit, der Lauf hebt das Schema und stempelt
den neuen Stand. Wer den Schritt auslässt, verliert nichts Dauerhaftes: Der
nächste Verbindungsaufbau der App holt die Migration automatisch nach — aber
erst dann, und bis dahin liefe die App gegen das alte Schema.

**Disziplin bei Schema-Änderungen** (siehe Kommentar an
`SchemaMigrator::SCHEMA_VERSION`): Jede Änderung wird doppelt gepflegt — in
`database/schema.sql` (Ersteinrichtung) **und** als idempotenter Schritt in
`SchemaMigrator::migrate()` (Bestandsinstallationen) — und erhöht zwingend
`SCHEMA_VERSION`, sonst sehen Bestandsinstallationen sie nie.
`tests/Integration/SchemaMigratorTest.php` prüft die Drift-Freiheit beider
Quellen: Auf einem frisch importierten `schema.sql` darf ein Lauf nur noch
den Versionsstempel setzen.

**Rechte-Seeds laufen genau einmal** (Audit M22/N18). Ein Seed in
`group_permissions` läuft immer über `$dataStep` mit einem Marker in
`settings` (`migration_66_standardrechte_seed`,
`migration_293_gastrecht_personenseite`). Ob eine Bestandsinstallation ihn
schon erhalten hat, entscheiden der Stand vor der Migration
(`schema_version`, von `run()` an `migrate()` übergeben) und ein
struktureller Befund vom Anfang des Laufs (etwa: steht das Kontaktschema
schon, gibt es `persons.is_breeder` schon). Nie aus dem Rechtebestand selbst:
Ein fehlendes Recht kann ein Admin bewusst entzogen haben, und ein Update darf
es nicht zurückbringen. Stand 0 allein ist kein Beweis für einen Altstand,
er entsteht auch bei einem Restore oder Settings-Import ohne
`schema_version`. Künftige Seeds folgen demselben Muster – so auch
`migration_rechte_intern_lesen` (SCHEMA_VERSION 26, Audit M10/M13): Er gibt
Gruppen mit `horses.view`/`contacts.view` einmalig das passende `internal`,
nur für Stände 1–25 (bzw. 0 ohne Kontaktschema), und lässt admin, public,
`registration_default_group` und `plugin_mitglieder_konten_gruppe` aus.
Nach einem Werksreset (Stand 0, Kontaktschema steht, `group_permissions`
bleibt) vermerkt er nur.

**Sperre gegen parallele Läufe** (Audit N75). `run()` serialisiert sich über
`GET_LOCK('hv_schema_' + MD5(Datenbankname))` und prüft den Stand nach Erhalt
der Sperre erneut – wer gewartet hat, findet die Arbeit meist erledigt vor.
Beim ersten Lauf einer neuen Version warten parallele Requests bis zu 30 s;
danach wirft `run()` „Schema-Migration läuft bereits in einem anderen
Prozess“ (`Database` verschluckt das, `migrate.php` zeigt es an). Ein
Wiederholungslauf des impliziten Wegs wartet gar nicht. Liefert der Server
kein Ergebnis (Galera, Proxy ohne `GET_LOCK`), läuft die Migration wie
bisher ohne Sperre. Ein verschachtelter `run()` im selben Prozess (etwa über
`AuditLogger` → `Database::getInstance()` während `migrate.php` läuft) kehrt
sofort zurück.

**Offene Datenschritte, Status und Drosselung** (Audit N76). Kann ein
Datenschritt nicht abschließen (Beispiel: `storage/horses` für #366 nicht
anlegbar) oder scheitert eine Tabellenanlage, wird `schema_version` **nicht**
hochgesetzt. Der Zustand steht in `settings.schema_migration_status` als JSON
`{zustand, von, ziel, zeit, meldungen[]}` (`zustand` = `offen` oder
`fehler`, höchstens 10 Meldungen zu je 500 Zeichen); eine geworfene Ausnahme
landet dort als `fehler`. Das Admin-Dashboard zeigt Administratoren den
Hinweis „Datenbank-Migration unvollständig“ bzw. „… gescheitert“, solange
`ziel` über `schema_version` liegt. Der implizite Weg versucht es frühestens
nach 15 Minuten (`offen`) bzw. 60 Sekunden (`fehler`) erneut
(`SchemaMigrator::WIEDERHOLEN_NACH`); `php database/migrate.php` läuft sofort.
Ein erfolgreicher Lauf stempelt den Stand und löscht den Status.

`php database/migrate.php` endet mit **Exit-Code 0** (erledigt), **1**
(Fehler, auch „läuft bereits“) oder **2** mit `[UNVOLLSTÄNDIG]` (Datenschritte
offen, Stand nicht gestempelt).

**Vertrag für Datenschritte** (`$dataStep($key, $arbeit)` in `migrate()`).
`$arbeit($vermerke, $offen)` – Closures ohne Parameter bleiben gültig.

| Ergebnis | Wirkung |
|---|---|
| Rückgabe `array` | erledigt: Marker `migration_<key>` in `settings`, Zeilen in die Schrittliste |
| Rückgabe `null` ohne `$offen` | „nicht zuständig“ (etwa Setup-Fall): kein Marker, der nächste Lauf fragt erneut |
| `return $offen('…')` | „zuständig, aber nicht fertig“: kein Marker, kein Versionsstempel, Status `offen` |
| Ausnahme | Status `fehler`, weitergeworfen mit Präfix „Datenschritt <key>: “ |

- `$vermerke()` schreibt den Marker sofort. Nicht idempotente Schritte rufen
  es **innerhalb ihrer Transaktion vor `commit()`** auf, damit Daten und Marker
  atomar sind (Audit M41: Daten festgeschrieben, Marker nicht – jeder weitere
  Lauf hing).
- Ein Schritt, der ein Teilergebnis still verschluckt (leeres `catch`), darf
  keinen Marker setzen, sondern meldet sich über `$offen`.
- Jeder Block in `migrate()`, der Daten ändert und nicht über den
  Versionsstempel hinaus idempotent ist, wird ein `$dataStep`. Seit
  SCHEMA_VERSION 23 gilt das auch für das Leeren von `password_resets`
  (`migration_318_reset_token_klartext`, nur für Bestände von vor v0.7.1).
- Fehler beim Anlegen einer Tabelle (`$createTable`) melden sich als offen
  unter `tabelle:<name>`.

**`persons_pre_contacts` bleibt bis auf Weiteres** (Audit N78). Beim
direkten Sprung aus v0.7 ist die Tabelle die einzige Quelle des
Mitgliedsstatus: `contacts` hatte die Spalte `membership_status` nie, die
Werte stehen nur hier (gleiche IDs). Das Addon `mitgliedsstatus` ab 1.1.0
übernimmt sie von dort, solange der Marker
`migration_395_membership_status_faellt` fehlt; bis dahin zeigt das
Dashboard Admins einen Hinweis (`App\Service\MitgliedsstatusAltbestand`).
Ein künftiges Entfernen der Alttabellen darf erst laufen, wenn
`MitgliedsstatusAltbestand::offen()` 0 ergibt; eine Pseudonymisierung muss
`id` und `membership_status` bis dahin stehen lassen.

**Die Alttabellen werden DSGVO-seitig mitgeführt** (Audit M23,
`App\Service\KontaktDsgvo`). DSGVO-Löschung und endgültiges Löschen aus dem
Papierkorb entfernen die Altzeilen des Kontakts (Personen ID-treu und über
`contact_id_map`, Stationen über `contact_id_map`), die DSGVO-Anonymisierung
anonymisiert sie schemagetrieben (`name` wird der Anonymname, NULL-fähige
Spalten – auch `membership_status` – werden `NULL`, NOT-NULL-Textspalten `''`;
`id` und die Kennzeichen bleiben). Mit dem obigen Vertrag verträgt sich das:
Eine Personen-Altzeile wird außerhalb eines DSGVO-Falls nur gelöscht, wenn kein
lebender Kontakt mehr an ihr hängt – dann zählt sie für
`MitgliedsstatusAltbestand::offen()` und das Addon ohnehin nicht mehr (beide
lesen per JOIN auf `contacts`). Die Auskunft (Art. 15) zeigt die Altkopie unter
`/admin/gdpr/legacy-copy?id=…`. Alte Sicherungen enthalten die Tabellen weiter;
ein Werksreset leert sie (`SystemReset`).

**Datenschritt `dsgvo_nachfuehrung`** (SCHEMA_VERSION 28, Entscheidung D18:
gezielt rückwirkend). Einmalig, in EINER Transaktion samt Marker, idempotent,
nach den #336-Schritten (stehen `persons`/`breeding_stations` noch, meldet er
sich offen):

1. Kontakte, die im `gdpr`-Protokoll als anonymisiert bzw. endgültig gelöscht
   stehen (`Person ID {id}` seit #135) oder den Anonymnamen tragen: Namenskopie
   am Pferd (Anonymname bzw. NULL), Merge-Reste, wörtliche
   Deckstations-Freitexte neben einer verknüpften Station, Dubletten-Notizen,
   Altkopien und ihre Protokolleinträge – wie bei einer neuen DSGVO-Aktion.
   Existiert ein Kontakt trotz Protokolleintrag und trägt er nicht den
   Anonymnamen, bleibt er unberührt (Meldung „übersprungen“).
2. Altkopien, an denen kein Kontakt mehr hängt (seit der Umstellung hart
   gelöscht). `database/rollback-336.php` holt sie danach nicht mehr zurück.
3. Einmalcodes (`Anmeldecode 123456` → `Anmeldecode ******`) und E-Mail-Adressen
   (→ `[Adresse]`) in allen Einträgen der Kategorie `email` (Audit N17).

Historische Einträge existierender, nicht DSGVO-bearbeiteter Kontakte bleiben
unverändert (Umfang b, nicht c). Namenskopien am Pferd, deren Verknüpfung
schon früher auf NULL ging, lassen sich nicht sicher von importiertem Freitext
unterscheiden und bleiben stehen (Prüfabfrage im CHANGELOG).

**Rückweg #336** (`php database/rollback-336.php`). Ohne Argument prüft das
Skript nur und zählt, was verloren ginge: nach der Migration angelegte
Kontakte und Zuordnungen ohne Rückschreibziel („über Kreuz“, etwa ein
Stationskontakt als Besitzer, Audit N40). Mit `--ich-weiss` rollt es zurück;
gibt es Zuordnungen ohne Rückschreibziel, zusätzlich mit
`--zuordnungen-verwerfen`. Vorbedingungen, geprüft vor jeder Änderung:

- Keine andere Tabelle zeigt per Fremdschlüssel auf `contacts` – das Addon
  **mitgliedsstatus** vorher deinstallieren.

Der Prüfmodus warnt mit `[WARNUNG] n Altkopie(n) gehören zu inzwischen
gelöschten, m zu anonymisierten Kontakten` (Audit M23); mit `--ich-weiss`
gleicht das Skript vor Schritt 1 über `KontaktDsgvo::nachholen()` ab, damit
DSGVO-Fälle nicht zurückkehren.
- `horse_persons.contact_id`/`station_contact_id` stehen noch.

Vor dem ersten Schritt setzt das Skript `var/wartung.lock` **ohne
Prozesskennung und mit Migrationssperre** (Audit N39). Der Marker verfällt
nicht von selbst, und `SchemaMigrator::run()` wirft, solange er liegt – sonst
machte der nächste Request den Rückweg sofort rückgängig. Er bleibt nach
Erfolg wie nach einem Fehler stehen. Danach: alte Version (v0.7.x) von Hand
einspielen, **dann** `var/wartung.lock` löschen. Wer auf der aktuellen
Fassung bleiben will, löscht den Marker gleich; der nächste Request führt
#336 erneut aus.

## Soft-Delete / Papierkorb

`horses`, `persons`, `breeding_stations` und `users` besitzen alle eine
`deleted_at`-Spalte. Löschen setzt nur den Timestamp; `TrashController`
verwaltet Wiederherstellung und endgültiges Löschen:

- **Admins** können jederzeit endgültig löschen bzw. den Papierkorb leeren.
- **Nicht-Admins mit `delete`-Recht** dürfen nur Objekte endgültig löschen,
  die seit **> 30 Tagen** im Papierkorb liegen (Aufbewahrungsfrist als
  Sicherheitsnetz gegen versehentliches Löschen).
- Benutzerkonten (`users`) können nur von Admins wiederhergestellt/gelöscht
  werden.
- `/admin/trash` zeigt je Bereich 50 Einträge pro Seite. Jeder Bereich blättert
  für sich (`page_horses`, `page_contacts`, `page_users`, etwa
  `/admin/trash?page_horses=2`). „Papierkorb leeren“ wirkt auf alle Seiten.

Alle regulären `SELECT`-Abfragen in Controllern filtern konsequent
`WHERE deleted_at IS NULL`.
