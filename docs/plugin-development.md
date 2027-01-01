# Plugin-Entwicklung

Diese Seite beschreibt das Plugin-/Erweiterungssystem aus Entwicklersicht:
Manifest-Format, verfügbare Hooks, Routen-Konvention und die tatsächlichen
Sicherheitsgrenzen. Für die Umsetzungsplanung/Architekturentscheidungen
siehe [plugin-system-plan.md](plugin-system-plan.md); für die
allgemeine Kern-Architektur siehe [architecture.md](architecture.md).

Plugins leben **nicht** im Kern-Repository (`plugins/` ist absichtlich in
`.gitignore` eingetragen, nur `plugins/.gitkeep` wird versioniert) — sie
werden separat gepflegt und lokal in `plugins/<slug>/` abgelegt.

**Installation über den Addon-Store:** Statt der unten beschriebenen
manuellen `cp -r`-Installation kann ein Admin Plugins auch direkt über
**Admin → Plugins verwalten → 🛒 Addon-Store durchsuchen**
(`/admin/plugins/store`) aus dem offiziellen
[Hengstverzeichnis_Addons](https://github.com/Celestial0579/Hengstverzeichnis_Addons)-Repo
oder einem beliebigen selbst hinzugefügten GitHub-Repo installieren - siehe
[plugin-system-plan.md](plugin-system-plan.md), Abschnitt 2.7. Auch dabei
gilt unverändert: Installieren legt den Code nur unter `plugins/<slug>/` ab,
aktiviert ihn aber nicht - die Aktivierung bleibt der bewusste, separate
Schritt unten auf dieser Seite. Grenzen des Stores (Schutz vor
Archivbomben, Audit N16): höchstens 20 MB Download, 100 MB entpackt und
10.000 Einträge (Dateien und Verzeichnisse) je Repository-Archiv - größere
Repositories lehnt der Store mit Begründung ab.

## Schnellstart: Referenz-Plugin ausprobieren

```bash
cp -r docs/examples/demo-plugin plugins/demo-plugin
```

Danach unter **Admin → Plugins verwalten** (`/admin/plugins`) aktivieren.
Das Referenz-Plugin (`docs/examples/demo-plugin/Plugin.php`) demonstriert
die Hooks `admin.dashboard_tiles`, `horse.detail_sections`,
`horse.edit_sections` und `horse.after_save`, das Registrieren einer eigenen
Route sowie `permissions()` und `features()` — nicht jedoch
`horse.before_save` und `catalog.card_sections` (deren Signaturen stehen in
der Tabelle unten).

## Verzeichnisstruktur eines Plugins

```
plugins/<slug>/
  plugin.json      Manifest (Pflicht)
  Plugin.php         Einstiegspunkt (Pflicht, Dateiname konfigurierbar über "entry")
  openapi.json       Beschreibung eigener API-Adressen (nur mit apiRoutes())
  ...                 Beliebige weitere Dateien, vom Plugin selbst verwaltet
```

`<slug>` ist gleichzeitig der Verzeichnisname, das `slug`-Feld im Manifest
und der Bezeichner in der Datenbank-Tabelle `plugins` (Aktivierungsstatus).
Erlaubt sind Kleinbuchstaben, Ziffern und Bindestriche (`^[a-z0-9][a-z0-9-]*$`).

## Manifest (`plugin.json`)

```json
{
    "slug": "demo-plugin",
    "name": "Demo-Plugin",
    "version": "1.0.0",
    "core_compatibility": ">=0.1.0-beta.1",
    "core_supported_max": "0.9",
    "description": "Kurzbeschreibung, wird im Admin-Bereich angezeigt.",
    "author": "...",
    "hooks": ["horse.after_save", "horse.detail_sections", "admin.dashboard_tiles"],
    "entry": "Plugin.php"
}
```

| Feld | Pflicht | Beschreibung |
|---|:---:|---|
| `slug` | ✅ | Muss exakt dem Verzeichnisnamen entsprechen. |
| `name` | ✅ | Anzeigename im Admin-Bereich. |
| `version` | ✅ | Frei wählbar (z. B. SemVer). Bei jedem Update **muss** sie sich ändern - siehe Abschnitt "Update-Erkennung" unten, sonst wird ein reguläres Update fälschlich als verdächtige Änderung erkannt. |
| `core_compatibility` | ✅ | Vergleichsausdruck gegen `CORE_VERSION` (siehe unten). |
| `core_supported_max` | ✅ | Höchste unterstützte Kern-Linie als `"Major.Minor"` (z. B. `"0.4"`). **Pflicht** seit dem Addon-Autoupdate (#197): Manifeste ohne (gültige) Angabe werden abgewiesen - Installation und Laden verweigert, fail-closed. Läuft ein neuerer Kern als angegeben, gilt das Plugin als inkompatibel (wird nicht geladen); die Update-Seite prüft die Angabe zusätzlich gegen die **Ziel**version eines anstehenden Kern-Updates und warnt vor dem Einspielen. |
| `description` | – | Anzeigetext im Admin-Bereich. Text (String); ein anderer Typ (z. B. ein Objekt `{"de": …, "en": …}`) macht das Manifest ungültig. |
| `author` | – | Anzeigetext im Admin-Bereich. Text (String); ein anderer Typ macht das Manifest ungültig. |
| `hooks` | – | Rein deklarativ/informativ - zeigt Admins vor der Aktivierung, was das Plugin laut Selbstauskunft tut. Wird **nicht** technisch erzwungen. |
| `permissions` | – | Ebenfalls rein deklarativ/informativ (Selbstauskunft wie `hooks`). Tatsächlich registriert werden Berechtigungen ausschließlich über die `permissions()`-Methode der Plugin-Klasse, siehe Abschnitt „Berechtigungen". |
| `entry` | – | PHP-Datei mit der Plugin-Klasse, relativ zum Plugin-Verzeichnis. Default: `Plugin.php`. |

### Kompatibilitätsprüfung (`core_compatibility`)

Format: optionaler Operator (`>=`, `<=`, `>`, `<`, `=`) gefolgt von einer
Versionsnummer, ausgewertet mit PHP `version_compare()` gegen die im Kern
definierte Konstante `CORE_VERSION` (aktuell `0.2.0`, siehe
`config/config.php`). Ohne Operator wird exakte Übereinstimmung geprüft.

**Bewusst genau EIN Operator + eine Version** - Bereichs-Syntax wie
`">=0.3.0, <0.4.0"` ist ungültig und würde fail-closed als inkompatibel
gewertet. Die Obergrenze ist deshalb das eigene Feld `core_supported_max`
(siehe Tabelle oben): abwärtskompatibel, ältere Kern-Versionen ignorieren
es einfach.

Ein Plugin, dessen Manifest fehlerhaft ist oder dessen
`core_compatibility`-/`core_supported_max`-Angaben nicht zur laufenden
Kern-Version passen, wird beim Scan übersprungen (in `/admin/plugins`
sichtbar als "Ungültiges Manifest"/"Inkompatibel", seit #197 mit
Begründung) und lässt sich nicht aktivieren. Die Update-Seite
(`/admin/updates`) zeigt zusätzlich je Addon, ob es zur Zielversion eines
anstehenden Kern-Updates passt.

**Hinweis zur Beta-Phase:** `version_compare()` behandelt Suffixe wie
`-beta.1` als Vorabversion (niedriger als die reine Versionsnummer ohne
Suffix). `>=0.1.0` wäre gegen `0.1.0-beta.1` daher `false`. Solange der Kern
sich im Beta-Stadium befindet, den Suffix in `core_compatibility` mit
angeben (z. B. `>=0.1.0-beta.1`).

### Update-Erkennung: eindeutige Kennung pro Plugin-Version

Ein Plugin wird nicht allein über seinen Verzeichnisnamen (Slug) identifiziert
- bei Aktivierung speichert `App\Plugin\PluginManager` zusätzlich die
Manifest-`version` und einen SHA-256-Fingerabdruck über den **gesamten**
Plugin-Ordner (`installed_version`/`content_hash` in der Tabelle `plugins`).
Bei jedem folgenden Request wird das verglichen:

- **Neue Versionsnummer im Manifest** → wird **nur dann** automatisch als
  reguläres Update akzeptiert (Freigabe wandert auf die neue Version/den
  neuen Fingerabdruck), wenn die gespeicherte Herkunft des Plugins
  (`plugins.source`) auf einen **unveränderlichen Release-Tag** zeigt -
  Muster `owner/repo@vX.Y.z` (Framework-Issue #212). Das ist der Normalfall
  für Plugins, die über den Addon-Store bzw. das Addon-Update aus einem
  Release eingespielt wurden; deren Updates verlieren dadurch **nie** ihre
  Aktivierung. Für **manuell kopierte** Plugins (`source` leer) und Stände
  aus einem **Branch** (`owner/repo@main` oder ohne Ref) gilt ein
  Versionswechsel dagegen fail-closed als freigabepflichtig: Das Plugin wird
  nicht geladen, bis ein Admin die neue Version unter `/admin/plugins`
  bestätigt - sonst wäre das bloße Erhöhen der Manifest-Version ein
  trivialer Umweg um die gesamte Fingerabdruck-Kette.
- **Gleiche Versionsnummer, aber abweichender Code** → wird als verdächtig
  behandelt (Code wurde unter demselben Slug ausgetauscht, ohne ein
  reguläres Update mit neuer Versionsnummer zu sein). Das Plugin wird für
  diesen Request **nicht geladen**, bis ein Admin es unter `/admin/plugins`
  über den Button "Mit bisherigem Status erneut freigeben" bestätigt.

Solange ein Plugin auf die erneute Freigabe wartet, protokolliert das
Audit-Log den Übergang **einmal je beobachtetem Stand** („Plugin-Code seit
Aktivierung geändert“ bzw. „Plugin-Update ohne Release-Herkunft“), nicht bei
jedem Request (Audit N63). Dazu vermerkt der Kern Grund und Stand in
`plugins.pending_reason`/`plugins.pending_marker`; ändert sich der Code
erneut, folgt genau ein weiterer Eintrag. Beim ersten erfolgreichen Laden
(nach der Freigabe, nach einem Auto-Accept aus einem Release-Tag oder wenn
der Code auf den freigegebenen Stand zurückgedreht wurde) wird der Vermerk
gelöscht. Randfall: Stimmt ein zurückgedrehter Stand in höchster `filemtime`,
Dateianzahl und Gesamtgröße exakt mit dem zuvor als abweichend vermerkten
überein, bleibt das Plugin gesperrt, bis ein Klick es wieder freigibt.

**Deshalb: Bei jeder inhaltlichen Änderung am Plugin-Code die `version` im
Manifest erhöhen** - sonst zeigt `/admin/plugins` nach dem nächsten Request
fälschlich "Code geändert - erneute Freigabe nötig" an, obwohl es sich um
ein gewolltes Update handelt. Und: Plugins über Releases (Tags `vX.Y.z`)
ausliefern, nicht über Branch-Stände - nur dann laufen Updates ohne erneuten
Freigabe-Klick durch.

**Performance-Detail** (Framework-Issue #224, für Plugin-Entwickler ohne
Handlungsbedarf): Der SHA-256 über alle Dateien wird nicht mehr bei jedem
Request berechnet. Beim Freigeben wird zusätzlich ein billiger
Verzeichnis-Stempel (`plugins.dir_stamp`: höchste `filemtime`, Dateianzahl,
Gesamtgröße) gespeichert; stimmt er beim Bootstrap überein, entfällt das
Hashen komplett. Jede Abweichung führt weiterhin zum vollen
Fingerabdruck-Vergleich - an den Freigabe-Regeln oben ändert das nichts.

**Nicht-destruktive Garantie:** Die Erkennung einer verdächtigen Änderung
verändert nie die Freigabe in der `plugins`-Zeile (`enabled`,
`installed_version`, `content_hash`, `dir_stamp`, `source`), löscht die
Zeile nicht und fasst weder zugewiesene Berechtigungen (`group_permissions`)
noch sonstige Konfiguration an - sie markiert das Plugin nur als "nicht
laden" und schreibt den Wartevermerk (`pending_reason`/`pending_marker`,
siehe oben). Ein
Bug in der Fingerabdruck-Berechnung kann daher höchstens fälschlich diese
Markierung auslösen, nie Daten zerstören; die Wiederherstellung ist immer
ein einzelner Klick.

## Plugin-Klasse (`Plugin.php`)

Konvention: Die Datei definiert eine Klasse `Plugin` im Namespace
`Plugin\<StudlySlug>` — der Slug wird dafür in StudlyCase umgewandelt
(`demo-plugin` → `DemoPlugin`, `mein_plugin` → `MeinPlugin`).

```php
<?php
namespace Plugin\DemoPlugin;

use App\Plugin\HookManager;

class Plugin {
    public function register(HookManager $hooks): void {
        // Hooks hier registrieren (siehe unten)
    }

    // Optional: eigene Routen (siehe Abschnitt "Routen")
    public function routes(): array {
        return [];
    }
}
```

Beide Methoden sind optional — ein Plugin, das nur `routes()` ohne
`register()` implementiert (oder umgekehrt), ist gültig.

`App\Plugin\PluginManager` lädt die Datei einmalig **pro Request** über
`require_once` und instanziiert die Klasse ohne Konstruktor-Argumente.
Ein Fehler beim Laden (fehlende Datei, fehlende Klasse, Exception in
`register()`/`routes()`) wird abgefangen, im Audit-Log protokolliert
(Kategorie `plugin`) und verhindert **nicht** den Bootstrap der übrigen
Anwendung — betrifft aber ausschließlich dieses eine Plugin für den
gesamten Request (kein partieller Erfolg innerhalb eines Plugins).

## Installation & Migrationen: `install()`

Braucht ein Plugin einmalige Einrichtungsarbeiten — typischerweise das
Anlegen eigener Tabellen — implementiert es dafür eine öffentliche
`install()`-Methode (Addons-Issue #75):

```php
public function install(): void {
    \App\Database::getInstance()->exec("CREATE TABLE IF NOT EXISTS `plugin_demo_notes` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `note` TEXT NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
```

Der Kern ruft `install()` auf:

- bei jeder **(Re-)Aktivierung** über `/admin/plugins`
  (`PluginManager::setEnabled(..., true)`), und
- im **ersten Seitenaufruf, der eine aktualisierte Version lädt** und sie
  übernimmt (neue Manifest-Version aus einem Release-Tag, siehe
  `PluginManager::loadEnabledPlugins()`). Das geschieht innerhalb von
  `boot()`, **vor** `register()` dieses Addons und vor `register()` später
  geladener Addons. Treffen mehrere Aufrufe gleichzeitig ein, führt genau
  einer `install()` aus (bedingtes `UPDATE` auf `plugins.installed_version`).

Der Update-Aufruf selbst (`/admin/updates`, Kern-Update) ruft `install()`
**nicht** mehr auf: Dort ist noch die alte Plugin-Klasse geladen, und
`require_once` lädt die neue nicht nach — `install()` liefe mit dem alten
Code (Audit M35). Ein **deaktiviertes** Addon, das ein Kern-Update
mitgezogen hat, richtet sich erst bei der nächsten Aktivierung ein.

Daraus folgt der Vertrag:

- **Keine Session, kein angemeldeter Benutzer.** Der erste Aufruf nach einem
  Update kann ein beliebiger, auch anonymer Seitenaufruf sein (oder ein
  API-/Cron-Aufruf). `install()` darf nur Datenbank und Dateisystem
  voraussetzen.
- **Hilfsklassen oben in `Plugin.php` einbinden**, nicht erst in
  `register()` — `install()` läuft vor `register()`.
- **Lange `ALTER TABLE` vermeiden** oder in kleine Schritte teilen: Sie
  blockieren den ersten Seitenaufruf nach dem Update und über den
  Metadata-Lock auch parallele Zugriffe auf die Tabelle.
- **`install()` muss idempotent sein.** Der Hook garantiert "mindestens
  einmal nach Installation/Update", nicht "genau einmal" —
  `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN` hinter einer
  `SHOW COLUMNS`-Prüfung usw. sind das richtige Muster (analog zu
  `Database::runMigrations()` im Kern).
- **Fehler brechen die Admin-Aktion nicht ab.** Eine Exception in
  `install()` wird abgefangen und im Audit-Log (Kategorie `plugin`)
  protokolliert; Aktivierung bzw. Update bleiben bestehen. Ein
  fehlgeschlagenes `install()` wird **nicht** automatisch wiederholt —
  nachholen lässt es sich durch Deaktivieren und erneutes Aktivieren.
- **`register()` führt kein DDL mehr aus.** `register()` läuft im Bootstrap
  **jedes** Requests — ein `CREATE TABLE IF NOT EXISTS` dort ist ein echtes
  DDL-Statement gegen den Datenbank-Server bei jeder Anfrage, inklusive
  kurzem Schema-Lock (Addons-Issue #75 hat das quantifiziert: sechs Plugins
  × jeder Katalog-AJAX-Request). Schema-Arbeit gehört in `install()`.
- **Bestands-Plugins** von vor diesem Hook dürfen übergangsweise ihren
  marker-geführten Fallback behalten (Marker-Datei im Plugin-Verzeichnis,
  `is_file()`-Prüfung vor dem DDL in `register()`) — er kostet nur noch
  einen `stat()`-Aufruf pro Request. Neue Plugins implementieren direkt
  `install()`.

Wie alle Plugin-Methoden ist `install()` optional — ein Plugin ohne eigene
Datenhaltung braucht sie nicht.

## Verfügbare Hooks (Phase 1)

Registrierung über `$hooks->addAction(...)` (reagieren, kein Rückgabewert)
oder `$hooks->addFilter(...)` (Wert entgegennehmen, verändert zurückgeben).
Jeder einzelne Hook-Aufruf läuft in eigener try/catch-Isolation (siehe
`App\Plugin\HookManager`) — eine Exception in einem Callback wird geloggt
und bricht nur diesen einen Aufruf ab, nie den restlichen Request.

| Hook | Typ | Wann | Signatur |
|---|---|---|---|
| `horse.before_save` | Action | Direkt vor `INSERT`/`UPDATE` in `HorseController::store()`/`update()` | `function(?int $horseId, array $postData): void` — `$horseId` ist `null` beim Anlegen |
| `horse.after_save` | Action | Direkt nach dem erfolgreichen Speichern (inkl. Personen-/Match-Verknüpfung) | `function(int $horseId, array $postData, bool $isNew): void` — `is_published` steht zu diesem Zeitpunkt noch auf dem bisherigen Wert (beim Anlegen 0); gesetzt wird es erst danach, wenn `horse.publish_blockers` keine Einwände liefert (Audit N49). Der gewünschte Wert steht in `$postData['is_published']` |
| `horse.before_delete` | Action | Direkt vor dem Verschieben in den Papierkorb (`$permanent = false`) **und** direkt vor dem endgültigen Löschen (`$permanent = true`, auch beim Papierkorb-Leeren je Pferd) | `function(int $horseId, array $horse, bool $permanent): void` — `$horse` ist der komplette Datensatz; bei `$permanent = true` die letzte Gelegenheit, ihn zu lesen. Kann das Löschen nicht blockieren (HookManager-Isolation, wie `horse.before_save`). Endgültig gelöscht wird nur, was dann noch im Papierkorb liegt (Audit N57): Wurde das Pferd zwischenzeitlich wiederhergestellt, kann `$permanent = true` gefeuert haben, ohne dass ein Löschen und `horse.deleted` folgen |
| `horse.trashed` | Action | Nach dem Verschieben in den Papierkorb (Soft-Delete, `deleted_at` gesetzt) | `function(int $horseId, array $horse): void` — `$horse` ist der Stand VOR dem Soft-Delete. Hier abhängige Plugin-Daten deaktivieren (z. B. Inserate), der FK-`ON DELETE CASCADE` greift beim Soft-Delete nicht |
| `horse.restored` | Action | Nach der Wiederherstellung aus dem Papierkorb | `function(int $horseId, array $horse): void` — `$horse` ist der aktuelle Stand (mit `deleted_at = NULL`) |
| `horse.deleted` | Action | Nach dem endgültigen Löschen (einzeln wie beim Papierkorb-Leeren, je Pferd) | `function(int $horseId, array $horse): void` — `$horse` ist der letzte Stand vor dem `DELETE`; abhängige Zeilen mit FK-`ON DELETE CASCADE` sind zu diesem Zeitpunkt bereits weg. Feuert nur für tatsächlich gelöschte Pferde (Audit N57). Nachkommen tragen zu diesem Zeitpunkt Name und UELN des Pferds als Freitext (`sire_name`/`sire_ueln` bzw. `dam_*`, UELN nur bis 15 Zeichen); ihr `sire_id`/`dam_id` ist bereits `NULL` (Audit N58). Die Bilddateien des Pferds (Fotos samt Vorschaubildern in `storage/horses`) liegen während des Hooks noch vor - ein Plugin, das sie archivieren will, findet sie über `App\Helper\HorseImagePath::datei($horse['image_url'])`; die Medienzeilen (`horse_media`) sind per CASCADE bereits weg. Erst NACH allen `horse.deleted`-Handlern entfernt der Kern die Dateien, die kein anderes Pferd (auch keines im Papierkorb) und kein anderes Medium mehr nutzt (Audit N59). Ein Handler kann das nicht verhindern |
| `horse.detail_sections` | Filter | Beim Rendern der öffentlichen Pferde-Detailseite | `function(array $sections, array $horse, array $horsePersons, ?array $pedigree): array` — jedes Element ist ein fertiger HTML-String, wird **unescaped** ausgegeben. `$pedigree` ist der bereits berechnete 6-Generationen-Baum (siehe `App\Service\PedigreeBuilder` unten), `null` falls das Pferd nicht gefunden wurde. Zum Inhalt von `$horse`/`$horsePersons` siehe [Was in `$horse` und `$horsePersons` steht](#was-in-horse-und-horsepersons-steht--und-wann-felder-null-sind) |
| `catalog.card_sections` | Filter | Beim Rendern jeder einzelnen Karte im öffentlichen Katalog (`src/Views/public_catalog_cards.php`) — sowohl im normalen als auch im AJAX-Filterpfad, da beide dieselbe View nutzen | `function(array $sections, array $horse): array` — jedes Element ist ein fertiger HTML-String, wird **unescaped** ausgegeben, direkt vor dem "Profil ansehen"-Button eingefügt. Läuft für jede sichtbare Karte einzeln, siehe Performance-Hinweis unten. `breeder_name`, `owner_name` und `station_name` sind `null`, wenn der Besucher `contacts.view` nicht hat (Audit M18); ebenso die Namenskopie in `breeding_station` bei gesetzter `breeding_station_id`. `$horse` unterliegt denselben Sichtbarkeitsfiltern, siehe [Was in `$horse` und `$horsePersons` steht](#was-in-horse-und-horsepersons-steht--und-wann-felder-null-sind) |
| `horse.edit_sections` | Filter | Beim Rendern des Admin-Bearbeitungsformulars eines Hengstes (`HorseController::edit()`) | `function(array $sections, array $horse): array` — jedes Element ist ein fertiger HTML-String, wird **unescaped** ausgegeben. Feuert **nur beim Bearbeiten**, nicht beim Anlegen. `$horse` ist hier der **rohe** Datensatz, siehe Warnkasten unten |
| `contact.detail_sections` | Filter | Beim Rendern der öffentlichen Kontaktseite (`/kontakt?id=`) | `function(array $sections, array $contact, array $horsesByRole, array $stationHorses): array` — jedes Element ist ein fertiger HTML-String, wird **unescaped** ausgegeben. `$contact` enthält **nur die öffentlichen Spalten**; `email`/`phone`/`mobile`/`street`/`house_number`/`postal_code`/`address`/`contact_person` sind ausschließlich dann gesetzt, wenn der Datensatz sie per `contact_public` freigibt, sonst fehlen die Schlüssel ganz. `contact_info` fehlt immer. `$horsesByRole` ist nach Rolle gruppiert (`breeder`, `owner`, `keeper`), `$stationHorses` sind die Pferde, die diesen Kontakt als Deckstation nennen |
| `contact.edit_sections` | Filter | Beim Rendern des Admin-Bearbeitungsformulars eines Kontakts (`ContactController::edit()`) | `function(array $sections, array $contact): array` — jedes Element ist ein fertiger HTML-String, wird **unescaped** ausgegeben und **außerhalb** des Kern-Formulars gerendert (verschachtelte `<form>` wären ungültig). Feuert nur beim Bearbeiten, nicht beim Anlegen. Damit kann ein Addon eigene Angaben am Datensatz pflegen — etwa ein Opt-out für Kontaktanfragen —, **ohne** dass der Kern dafür eine Spalte mitbringt |
| `contact.after_save` | Action | Nach Anlegen oder Ändern eines Kontakts (#347) | `function(int $contactId, array $postData, bool $isNew): void` |
| `contact.deleted` | Action | Beim Verschieben eines Kontakts in den Papierkorb (#347) | `function(int $contactId, array $contact): void` — feuert beim Verschieben, nicht erst beim endgültigen Löschen; der Fremdschlüssel-CASCADE greift dort noch nicht (Lage wie `horse.trashed`). Feuert auch für den aufgegebenen Datensatz beim Zusammenführen, direkt nach `contact.merged` |
| `contact.merged` | Action | Nach dem Commit von `ContactController::merge()` (Audit M33) | `function(int $sourceId, int $targetId, array $source, array $target): void` — `$source` ist der aufgegebene Datensatz im Stand **vor** dem Zusammenführen, `$target` der behaltene im Stand **danach**. Der Kern hat `horse_persons`, die Deckstations-Verweise und `contact_id_map` bereits umgehängt. Eigene Daten an `$sourceId` muss das Addon hier auf `$targetId` übertragen, sonst entfernt sie der FK-CASCADE beim Leeren des Papierkorbs. Schutzangaben (Opt-out, Widerspruch) restriktiv zusammenführen, Freigaben **nicht** übertragen — sie gelten dem Datensatz, dem sie erteilt wurden. Danach feuert `contact.deleted` für `$sourceId`. Ein Fehler im Callback macht nichts rückgängig. Auf älteren Kernen feuert der Hook nie; das Addon muss ohne ihn korrekt bleiben |
| `contact.anonymized` | Action | Nach dem Commit einer DSGVO-Anonymisierung über `/admin/gdpr` (Audit N45) | `function(int $contactId, array $vorher): void` — `$vorher` ist der Datensatz im Stand **vor** der Anonymisierung (für den Abgleich eigener Daten, nicht zum Speichern). Der Kontakt bleibt bestehen, **kein Fremdschlüssel-CASCADE greift** — eigene personenbezogene Daten zu `$contactId` (Status, Zuordnungen zu Fremdsystemen, Freitext) muss das Addon hier selbst löschen. Ins Protokoll gehört nur „Kontakt #id“. Ein Fehler im Callback macht nichts rückgängig. Auf älteren Kernen feuert der Hook nie |
| `contact.erased` | Action | Nach dem Commit jedes **endgültigen** Löschens eines Kontakts (Audit N45) | `function(int $contactId, array $contact, string $anlass): void` — `$anlass` ist `'dsgvo'` (Löschverlangen über `/admin/gdpr`) oder `'papierkorb'` (endgültig löschen bzw. Papierkorb leeren, je gelöschtem Kontakt). `$contact` ist die zuletzt gelesene Zeile; die CASCADE-Zeilen (`horse_persons`, `contact_id_map`, Addon-Tabellen mit FK) sind **schon weg**. Gedacht für Addon-Daten **ohne** Fremdschlüssel, die sonst als Waisen liegen blieben. Beim Anlass `'dsgvo'` auch Kopien und Freitexte zum Menschen entfernen. Ein Fehler im Callback macht nichts rückgängig |
| `horse.publish_blockers` | Filter | Nach dem Speichern eines Pferds, bevor das Veröffentlichungs-Häkchen gilt (#335) | `function(array $gruende, int $horseId, array $horse): array` — jeder zurückgegebene String ist ein Einwand und verhindert **nur** die Veröffentlichung, nicht das Speichern. Läuft **nach** dem Speichern gegen den persistierten Stand, denn die Zuordnungen in `horse_persons` entstehen erst nach dem INSERT. Startwert ist die leere Liste: Ein abgestürztes Addon darf keine Veröffentlichung blockieren, sonst könnte niemand den Grund beheben. Beim **De**publizieren greift der Filter ausdrücklich nicht. Feuert beim Speichern im Formular, bei der Massen-Veröffentlichung und im CSV-Import (je importiertem Pferd, wenn „veröffentlichen“ angehakt ist; dann ohne `horse_persons`-Zeilen). Während des Aufrufs steht `is_published` im Datensatz noch auf dem bisherigen Wert (beim erstmaligen Veröffentlichen 0); gesetzt wird es erst ohne Einwand (Audit N49) |
| `horse.search_ids` | Filter | Beim Aufbau der Pferdesuche, öffentlich wie im Adminbereich (#346) | `function(?array $ids, array $request, bool $nurOeffentlich): ?array` — eine **Liste von Pferde-IDs**, auf die eingeschränkt wird, ausdrücklich **kein** SQL-Ausschnitt: Die Suchklassen beruhen darauf, dass kein Anfragewert je in einen SQL-String gerät. `null` = „ich habe nichts beizutragen"; ein **leeres Array** = „keine Treffer". Beides auf dasselbe abzubilden hieße, dass ein Addon „nichts passt" nicht sagen kann. **Setze ein LIMIT**: Die Liste wird als `h.id IN (…)` gebunden und wandert damit in jede Katalog- und Adminabfrage; eine ungedeckelte Liste über den halben Bestand kostet bei jedem Nachladeschritt erneut. Der Kern deckelt erst bei 60.000 Kennungen, und das nur, weil MySQL nicht mehr Werte binden kann (#371). `$nurOeffentlich = true` heißt „Sichtbarkeitsgrenzen des Katalogs“ – seit Audit M13 auch in der Verwaltungsliste `/admin/horses` für Konten ohne interne Einsicht (`horses.internal`, `edit`, `delete` oder `publish`) |
| `home.sections_top` · `home.sections_bottom` | Filter | Beim Rendern der Startseite, über bzw. unter der Pferdeliste (#356) | `function(array $sections, array $featuredHorses): array` — jedes Element ist ein fertiger HTML-String und wird **unescaped** ausgegeben. Zwei Punkte statt eines: Was etwas bewirbt, gehört nach oben; was Zusatzinformationen nachreicht, darunter |
| `person.detail_sections` · `station.detail_sections` · `person.edit_sections` · `station.edit_sections` · `person.after_save` · `station.after_save` · `person.deleted` · `station.deleted` | — | **ENTFALLEN mit v0.9.0** | Diese Aliasse feuerten in der 0.8-Linie zusätzlich zu ihren `contact.*`-Gegenstücken, damit ein Addon aus der 0.7-Linie unverändert weiterlief. Sie feuern **nicht mehr**. Wer noch an ihnen hängt, wird nicht mehr gerufen und muss auf `contact.*` umstellen — die Argumente sind dieselben. Der Grund, sie nicht dauerhaft zu führen: Seit `persons` und `breeding_stations` eine Tabelle sind (#336), bekäme ein Addon, das beide Paare registriert hat, denselben Datensatz zweimal |
| `captcha.providers` | Filter | Beim Aufbau der Anbieterauswahl in den Systemeinstellungen und bei jeder Prüfung | `function(array $providers): array` — Slug => Anzeigename. Der eingebaute Anbieter `builtin` ist immer enthalten und lässt sich **nicht** überschreiben |
| `captcha.render` | Filter | Beim Rendern eines geschützten öffentlichen Formulars, wenn der Admin diesen Anbieter gewählt hat | `function(string $html, string $provider, string $context): string` — fertiges Formular**fragment**, wird **unescaped** ausgegeben. `$provider` ist der gewählte Slug (nur reagieren, wenn er der eigene ist), `$context` ist die angemeldete Formularkennung (Kern: `'dsgvo'`, `'register'`, `'login'` – Letzteres nur als kontoweite Bremse nach gehäuften Fehlversuchen; Addons melden eigene an, siehe unten) |
| `captcha.verify` | Filter | Beim Absenden eines geschützten Formulars, vor jeder Verarbeitung | `function(?string $verdict, string $provider, string $context, array $input): ?string` — eine der Konstanten `Captcha::OK`/`WRONG`/`EXPIRED`/`TOO_FAST`, oder `null` für „nicht zuständig" |
| `admin.dashboard_tiles` | Filter | Beim Rendern des Admin-Dashboards | `function(array $tiles): array` — jedes Element: `['url' => string, 'label' => string, 'icon' => string]` |
| `layout.nav_items` | Filter | Beim Rendern **jeder** öffentlichen Seite, inklusive Plugin-Seiten über `PluginPage::render()` | `function(array $items): array` — jedes Element wie bei den Dashboard-Kacheln: `['url' => string, 'label' => string, 'icon' => string]`. Ergänzt Menüpunkte in der öffentlichen Navigation, hinter „Verzeichnis" und vor dem Anmelde-Knopf. Siehe den Kasten unten — die Einträge werden geprüft, nicht bloß escaped |

**Was `layout.nav_items` annimmt — und was es wegwirft.** Die Navigation steht
auf *jeder* öffentlichen Seite; ein Fehler dort wirkt überall. Anders als bei
den `*_sections`-Hooks liefert ein Addon hier deshalb **keinen fertigen
HTML-String**, sondern Daten, die der Kern prüft
(`App\Helper\NavItems::sanitize()`):

- Die `url` muss ein **seiteneigener absoluter Pfad** sein: `/plugin/zucht-suche`
  oder `/plugin/zucht-suche?art=stationen`. Abgelehnt werden `javascript:`,
  `data:`, absolute Fremd-URLs, protokollrelative Adressen (`//fremd.example` —
  beginnt mit einem Schrägstrich, führt aber auf einen fremden Host), relative
  Pfade, `..`, Backslashes und Steuerzeichen.
- Das `label` wird auf eine Zeile gebracht und auf 40 Zeichen gekürzt; ohne
  Beschriftung entfällt der Eintrag. Ein fehlendes `icon` wird zu `🧩`.
- Höchstens **5** Einträge insgesamt über alle Addons hinweg. Wer mehr braucht,
  baut eine eigene Übersichtsseite und verlinkt die.

Ein verworfener Eintrag verschwindet still — er ist ein Programmierfehler des
Addons, kein Zustand, über den ein Besucher etwas erfahren müsste. Beim
Entwickeln also darauf achten, dass der Pfad mit `/` beginnt.

Der Kern markiert den aktiven Eintrag selbst, verglichen wird nur der Pfad
ohne Query — `?art=stationen` bleibt derselbe Menüpunkt.

**Performance-Hinweis zu `catalog.card_sections`:** Der Filter läuft einmal
pro gerenderter Karte der aktuellen Katalogseite — der Katalog paginiert
serverseitig (24 Karten je Seite, #125), pro Request sind es also höchstens
24 Aufrufe. Teure Callbacks (z. B. eigene DB-Abfragen je Pferd) summieren
sich trotzdem; Daten für alle Pferde einer Seite besser vorab in einer
einzigen Abfrage laden statt im Callback selbst zu queryen.

**Achtung, `$horse` ist hier schmaler als bei `horse.detail_sections`:**
Die Katalog-Query liefert eine feste Spaltenteilmenge (`id`, `name`, `ueln`,
`foreign_ueln`, `birth_year`, `birth_date`, `birth_date_precision`, `color`,
`status`, `is_deceased`, `death_year`, `image_url`,
`breeding_station`, `station_name`, verknüpfte/unverknüpfte Elternnamen,
`breeder_name`, `owner_name`). Insbesondere fehlen `description`,
`sire_id`/`dam_id` und sämtliche Stations-Kontaktfelder
(`station_contact`/`address`/`phone`/`email`/`website`). Der Abschnitt
„Was in `$horse` … steht" unten beschreibt den vollen Satz der
**Detailseite**; für Katalogkarten gilt nur diese Teilmenge.

**Fotos:** `image_url` ist der gespeicherte Dateiwert, keine Adresse. Für
ein `<img>` immer `\App\Helper\MediaUrl::horseImage($horse)` (bzw.
`horseMediaImage($id, $groesse, $dateiname)` für weitere Medien) nehmen. Die
Adresse trägt eine Version (`&v=…`), die sich mit dem Foto ändert, und ist
als undurchsichtig zu behandeln: nicht zerlegen, nicht aus der ID nachbauen,
nicht exakt vergleichen. Nur mit passender Version darf der Browser das Bild
ein Jahr lang zwischenspeichern. Addons, die Fotos am Upload vorbei in die
Ablage legen (Importe), rufen danach
`\App\Service\BildMetadaten::bestandBereinigen($pdo)` auf (per
`method_exists` absichern), damit GPS- und Kameradaten entfernt werden.

**Achtung, `horse.edit_sections` funktioniert anders als alle anderen
Abschnitts-Hooks — in drei Punkten:**

1. **`$horse` ist der rohe Datensatz.** Er kommt aus
   `SELECT * FROM horses WHERE id = ?` — es sind **keine** Sichtbarkeitsfilter
   angewandt, es gibt **keine** `station_*`-Felder (die Abfrage hat keinen Join),
   und `deleted_at` wird nicht gefiltert: Der Hook feuert auch für ein Pferd im
   Papierkorb, das über `/admin/horses/edit?id=…` weiterhin erreichbar ist.
   Der Abschnitt „Was in `$horse` … steht" unten beschreibt die **öffentliche**
   Seite und gilt hier ausdrücklich **nicht**.
2. **Der Abschnitt steht außerhalb des Kern-Formulars.** Ein Plugin bringt
   deshalb sein **eigenes** `<form>` mit eigener POST-Route und eigener
   `requirePermission()`-Prüfung mit. Der Speichern-Knopf des Kerns speichert
   Plugin-Felder **nicht** mit. Das ist Absicht: Verschachtelte `<form>` sind
   ungültiges HTML, und ein Speichern über den Kern-POST liefe nur gegen
   `horses.edit` — nie gegen die Berechtigung des Plugins.
3. **Auf einer Seite gibt es dadurch zwei Speichern-Knöpfe.** Wer oben die
   Stammdaten ändert und dann unten den Knopf des Plugins drückt, verliert die
   Stammdaten-Änderung. Beschrifte den eigenen Knopf deshalb nicht mit
   „Speichern", sondern mit der konkreten Handlung („Auszeichnung hinzufügen"),
   und weise im Abschnitt darauf hin, dass Änderungen oben zuerst zu speichern
   sind.

Da der Abschnitt hinter Login und `horses.edit` steht, wiegt die
Escaping-Verantwortung hier **schwerer** als auf der öffentlichen Seite, nicht
leichter: Ein XSS trifft dort Redakteure und Administratoren mit vollen Rechten.
**Zu den `captcha.*`-Hooks:** Sie sind der Weg, einen Fremdanbieter
(Cloudflare Turnstile, hCaptcha) als Addon nachzurüsten. Der Kern bringt eine
eigene Rechenaufgabe mit und behält sie als Standard - siehe
[security.md](security.md), Abschnitt „DSGVO-Portal", zur Begründung.

Drei Dinge, auf die ein solches Addon achten muss:

- **Der eigene Slug ist zu prüfen.** Alle drei Filter laufen für jeden
  Anbieter; ein Callback, der `$provider` ignoriert, würde auch dann antworten,
  wenn der Admin einen anderen Anbieter gewählt hat.
- **`captcha.verify` ist eine FILTERKETTE, kein Einzelaufruf.** Das ist der
  Punkt, an dem die naheliegende Lesart schadet: Es läuft **jedes**
  installierte Anbieter-Addon, nacheinander, jeweils auf dem Ergebnis des
  vorherigen. Wer nicht zuständig ist, muss den **hereingereichten Wert
  unverändert zurückgeben** — nicht `null`. Gibt ein unzuständiges Addon
  stumpf `null` zurück, löscht es das Urteil des zuständigen, das vor ihm lief,
  und der Kern fällt auf seine eingebaute Aufgabe zurück, die der Besucher nie
  zu sehen bekam.

  ```php
  public function verify(?string $verdict, string $provider, string $context, array $input): ?string {
      if ($provider !== 'mein-anbieter') {
          return $verdict;   // NICHT null - siehe oben
      }
      return $this->pruefe($input) ? Captcha::OK : Captcha::WRONG;
  }
  ```

  Nur die vier definierten Urteile gelten als Antwort; alles andere (auch
  `true`) behandelt der Kern als „nicht geantwortet". Der Startwert der Kette
  ist `null`, und das ist Absicht: Der `HookManager` verschluckt eine Exception
  im Callback und behält den vorherigen Wert — ein abgestürztes Addon liefert
  damit `null` und niemals versehentlich ein `OK`.
- **Antwortet niemand, prüft der Kern selbst.** Ein deaktiviertes oder
  abgestürztes Addon lässt das Formular also weder ungeschützt noch sperrt es
  Betroffene aus. Ein Addon darf sich deshalb nicht darauf verlassen, dass sein
  Widget die einzige Hürde ist.

### Eigene Formulare anmelden (#351)

Bis v0.7 kannte der Kern genau einen Kontext (`'dsgvo'`). Die öffentlichen
Formulare dieses Systems liegen aber überwiegend in Addons — genau die, die
Spam bekommen, konnten den Unterbau nicht nutzen. Ein Addon meldet seine
Formulare deshalb an:

```php
public function captchaContexts(): array {
    return ['kontaktanfrage' => 'Kontaktanfrage an einen Kontakt'];
}
```

Der Betreiber wählt daraufhin unter *Systemeinstellungen* **je Formular**, ob
und womit geschützt wird. Das ist mehr als Bequemlichkeit: Im DSGVO-Formular
machen Betroffene ihre Rechte aus Art. 15/17 geltend, und ihre IP-Adresse
dabei an einen Drittanbieter zu übertragen ist ausgerechnet dort kaum zu
rechtfertigen — anderswo dagegen schon.

Ein **nicht angemeldeter** Kontext schaltet den Schutz nicht ab, sondern
erzwingt den eingebauten und wird protokolliert: Ein Tippfehler im
Kontextnamen macht ein Formular höchstens strenger, nie ungeschützter.

**Den Kontext überall mitgeben (Audit N3).** Die eingebaute Rechenaufgabe
liegt je Kontext in einem eigenen Platz der Sitzung. Nur so bleiben zwei
Formulare auf derselben Seite (etwa Deckanfrage und Verkaufsbörse auf einer
Hengstseite) unabhängig lösbar. Ein Addon gibt deshalb an JEDER Stelle
denselben Kontext an:

```php
// Rendern und Prüfen - beide reichen den Kontext selbst weiter.
$html  .= Captcha::renderField($settings, 'deckanfrage');
$urteil = Captcha::verify($settings, 'deckanfrage', $_POST);

// Nach dem Honeypot oder einem stillen Abbruch nur die eigene Aufgabe verwerfen.
Captcha::clear('deckanfrage');
```

Ein **Anbieter-Addon**, das die Rechenaufgabe des Kerns als Rückfall mit
ausgibt, stellt und prüft sie mit dem `$context` aus `captcha.render` bzw.
`captcha.verify`:

```php
$frage  = Captcha::issue($context);                        // in captcha.render
$urteil = Captcha::verifyBuiltin($input['captcha'] ?? null, $context); // in captcha.verify
```

Auch eine eigene Aufgabe des Addons gehört je Kontext in die Sitzung, und
die DOM-IDs des Fragments brauchen den Kontext im Namen. Sonst kollidieren
zwei Widgets auf einer Seite genauso.

Ohne Kontext (`issue()`, `verifyBuiltin($input)`, `clear()`) gilt weiter der
alte gemeinsame Platz. Bestehende Addons laufen damit unverändert, teilen
sich aber einen Platz mit allen anderen Formularen ohne Kontext. Findet der
Kern beim Prüfen mit Kontext dort keine Aufgabe, nimmt er die aus dem
gemeinsamen Platz. So bleibt die ohne Kontext gestellte Rückfall-Aufgabe
eines älteren Anbieter-Addons lösbar, auch wenn dessen Prüfung abstürzt und
der Kern übernimmt. Je Sitzung bleiben höchstens `Captcha::MAX_CONTEXTS`
(10) Kontext-Aufgaben offen.

Das eingebaute Feld heißt immer `captcha`, seine ID ist `captcha-<kontext>`.
Tests, die die Aufgabe aus dem HTML lesen, suchen also
`<label for="captcha-deckanfrage">` statt `<label for="captcha">`.

Das gerenderte Fragment wird **in das bestehende Formular** eingesetzt. Ein
Addon kann keine vorgeschaltete Prüfseite und keinen zweiten Schritt erzwingen -
und sollte das auch nicht wollen: Der Besucher füllt ein Formular aus und
schickt es in einem Zug ab.

Braucht das Widget eine gelockerte Content-Security-Policy (externes Skript,
`<iframe>`), reicht es nicht, es zu rendern: Die Policy in `config/config.php`
kennt `default-src 'self'` und kein `frame-src`, der Browser blockiert das
Widget sonst lautlos. Die Origins gehören als `captcha_domains` in
`config/db_config.php` (siehe `SetupController::writeDbConfigValue()`) oder
in die Umgebungsvariable `CAPTCHA_DOMAINS`.

**Wichtig zu `horse.before_save`:** Da ein fehlgeschlagener Hook-Aufruf den
Kern-Workflow nicht blockieren darf (siehe Sicherheitsmodell unten), kann
ein Plugin über diesen Hook **kein** Speichern verhindern — er eignet sich
für Nebenwirkungen (z. B. Logging, externe Benachrichtigung vorbereiten),
nicht für blockierende Validierung. Blockierende serverseitige Validierung
bleibt bewusst Aufgabe des Kerns bzw. eines eigenen, expliziten
Erweiterungspunkts (bisher nicht Teil von Phase 1).

Weitere Hooks werden nach Bedarf ergänzt (siehe
[plugin-system-plan.md](plugin-system-plan.md), Phase 2) — Vorschläge gerne
als Issue.

### Was in `$horse` und `$horsePersons` steht — und wann Felder `null` sind

`horse.detail_sections` und `catalog.card_sections` erhalten **öffentlich
gefilterte** Daten, keine Roh-Datensätze: Die Sichtbarkeitsregeln aus #121/#122
sind bereits angewandt, bevor der Filter läuft. Ein Plugin darf sich deshalb nie
darauf verlassen, dass ein Feld gesetzt ist, nur weil der Datensatz im
Admin-Bereich gepflegt ist. Ein fehlendes Feld ist kein Fehler, sondern die
Zusicherung, dass diese Angabe öffentlich nicht gezeigt werden darf — ein Plugin
darf sie dann auch nicht per eigener Abfrage nachladen und ausgeben.

> **Wer `birth_date` ausgibt, prüft `birth_date_precision`** (#379). Steht
> dort `year`, ist nur das Jahr bekannt und Monat/Tag sind Platzhalter — in
> dieser Branche der 1. Januar, im Altbestand bei knapp der Hälfte aller
> Pferde. Ein Addon, das das Rohdatum rendert, behauptet einen Tag, den keine
> Quelle hergibt. `birth_year` ist die Angabe, die immer stimmt.

**`$horse`** enthält alle Spalten von `horses` (siehe `database/schema.sql`) plus
die Deckstationsfelder `station_name`, `station_contact`, `station_address`,
`station_phone`, `station_email`, `station_website` sowie seit #256 die
strukturierte Anschrift `station_street`, `station_house_number`,
`station_postal_code`, `station_city`, `station_state`, `station_country`.
`station_address` bleibt das alte Freitextfeld und wird **nicht** automatisch
zerlegt — bei Bestandsstationen steht die Anschrift weiterhin dort und die
Einzelfelder sind leer. Wer die Adresse ausgibt, nimmt deshalb die Einzelfelder
und fällt auf `station_address` zurück, wenn sie leer sind (so macht es auch
`src/Views/public_station_detail.php`). Seit dem Status-Split
(#188) enthält `$horse['status']` nur noch den Zuchtstatus
(`active`/`inactive`) und nie mehr `deceased` — der Lebensstatus steht in
`$horse['is_deceased']`/`$horse['death_year']`. Alle sechs `station_*`-Felder
sind **gemeinsam** `null`, wenn

- die verknüpfte Deckstation unveröffentlicht ist (`is_published = 0` — neu
  angelegte Stationen sind das per Default),
- die Deckstation im Papierkorb liegt (`deleted_at IS NOT NULL`),
- oder der Besucher `contacts.view` nicht besitzt – weder selbst noch über
  die Gast-Gruppe (dann fehlen sie auch bei veröffentlichter Station).

`$horse['breeding_station_id']` bleibt in allen drei Fällen gesetzt und ist
deshalb **kein** Indikator dafür, dass Stationsdaten vorliegen.
`$horse['breeding_station']` ist doppelt belegt: bei gesetzter
`breeding_station_id` ist es die denormalisierte Kopie des Stationsnamens und
wird in den drei Fällen oben ebenfalls auf `null` gesetzt; ohne
`breeding_station_id` ist es freier Text (z. B. aus dem CSV-Import) und bleibt
immer erhalten.

**`$horsePersons`** enthält die Zeilen aus `horse_persons` (`role`, `from_year`,
`until_year`, `contact_id`, `station_contact_id`, `breeding_station_text`, `origin_country`) plus `person_name`,
`city`, `state`, `country`, `website`, `station_name`,
`station_id`. Von den Personenfeldern (#188, `state` seit #256, Kontaktfelder
seit #293) sind das **bewusst die einzigen vier** im Payload: `email`, `phone`,
`mobile`, `street`, `house_number`, `postal_code` und das Freitextfeld
`contact_info` werden nie mitgeliefert — sie sind Admin-only, und ein Plugin
darf sie auch nicht per eigener Abfrage öffentlich machen.

> **Änderung in 0.6.0 (#293):** `contact_info` ist aus dem Payload **entfallen**,
> `website` ist neu hinzugekommen. Das Freitextfeld wurde bis dahin öffentlich
> ausgegeben, obwohl das Admin-Formular ausdrücklich zu Telefonnummern darin
> einlud — also zu genau den zustellbaren Angaben, die nach der Trennlinie unten
> intern gehören. Plugins, die `contact_info` aus dem Payload lesen, müssen
> angepasst werden; einen Ersatz gibt es bewusst nicht.

> **Ergänzung in 0.6.0 (#294):** `origin_country` ist neu. Es hält die Aussage
> „Person unbekannt, Herkunft bekannt" fest und ist damit das einzige Feld
> einer Zeile, die weder Person noch Deckstation trägt. Es gehört zur **Zeile**,
> nicht zur Person, ist also kein personenbezogenes Datum und öffentlich.

Die Trennlinie ist dabei nicht die Feldanzahl, sondern die Art der Angabe: Was
eine Sendung zustellbar macht, bleibt intern; die grobe geografische Verortung
ist öffentlich. Deshalb gehört `state` (Bundesland/Kanton) auf die öffentliche
Seite — es ist gröber als der ohnehin sichtbare Ort. Bei Deckstationen gilt das
nicht: Deren Anschrift ist vollständig öffentlich, weil eine Deckstation eine
Geschäftsadresse ist und keine Privatperson.

Dabei gilt:

- `person_name`/`city`/`state`/`country`/`website` sind `null`,
  wenn die Person unveröffentlicht oder gelöscht ist (#121);
- `membership_status` stand bis v0.8 mit im Payload und ist mit #349
  **ersatzlos entfallen**. Ein Addon, das die Angabe braucht, holt sie beim
  Addon `mitgliedsstatus` — dessen Freigabe je Kontakt wäre über den Payload
  nicht nachzubilden;
- `station_name`/`station_id` sind `null`, wenn die Station unveröffentlicht oder
  gelöscht ist (#122);
- ohne `contacts.view` (Audit N11) sind `person_name`, `city`, `state`,
  `country`, `website`, `contact_id`, `station_name`, `station_id` **und**
  `station_contact_id` in jeder Zeile `null` – Ort und Website gehören zur
  Person und fallen mit ihr, auch wenn die Zeile wegen einer
  Freitext-Station oder eines Herkunftslands erhalten bleibt;
- Zeilen, bei denen danach weder `person_name` noch `station_name` noch der
  Freitext `breeding_station_text` übrig bleibt, sind gar nicht erst enthalten.
  `$horsePersons` kann also leer sein, obwohl im Admin-Bereich Personen zugeordnet
  sind — und die Indizes sind neu durchnummeriert, entsprechen also **nicht** den
  `horse_persons.id`-Werten.

**`$pedigree`** enthält nur veröffentlichte Vorfahren; unveröffentlichte
erscheinen als namenlose Platzhalterknoten (siehe `App\Service\PedigreeBuilder`).

**Muster:** immer das konkret benötigte Feld prüfen, nie die Verknüpfung.

```php
public function addDetailSection(array $sections, array $horse, array $horsePersons, ?array $pedigree): array {
    // richtig: prüft das Feld, das tatsächlich gebraucht wird
    if (empty($horse['station_email'])) {
        return $sections; // Station unveröffentlicht, gelöscht oder für Gäste gesperrt
    }

    // falsch: breeding_station_id ist auch dann gesetzt, wenn die Station
    // öffentlich gar nicht sichtbar ist
    // if (empty($horse['breeding_station_id'])) { ... }

    return $sections;
}
```

Diese Zusicherungen sind Teil des Hook-Vertrags und in
`tests/Functional/HorseDetailSectionsHookTest.php` festgenagelt; sie ändern sich
nicht ohne Eintrag in [CHANGELOG.md](../CHANGELOG.md).

## Wiederverwendbarer Dienst: `App\Service\PedigreeBuilder`

Die Pedigree-Baum-Logik hinter `horse.detail_sections`' viertem Parameter
steht Plugins auch unabhängig vom Hook zur Verfügung — z. B. für einen
Inzuchtkoeffizienten-Rechner, der eine größere Generationstiefe braucht als
die öffentliche Detailseite serverseitig lädt (dort fest 6, per UI bis zu
dieser Tiefe umschaltbar), oder für einen Pedigree-Export mit eigener
Aufbereitung:

```php
$tree = \App\Service\PedigreeBuilder::build($horseId, $maxDepth, $publishedOnly);
```

- `$horseId`: ID des Wurzel-Pferdes (`?int`, `null`/`0` liefert `null` zurück).
- `$maxDepth`: gewünschte Generationstiefe (Standard `4`, kann von Plugins
  frei gewählt werden — unabhängig von der öffentlichen Seite).
- `$publishedOnly` (Standard `false`): **zwingend `true` für jede öffentliche
  Ausgabe oder darauf aufbauende Berechnung.** Nur dann erscheinen
  unveröffentlichte Vorfahren als anonyme Platzhalter statt mit Namen — der
  Default `false` liefert den ungefilterten Baum und ist ausschließlich für
  berechtigungsgeschützte Backoffice-Funktionen gedacht. Ein Plugin, das den
  Parameter auf einer öffentlichen Route weglässt, leakt unveröffentlichte
  Pferde.
- Rückgabe: verschachteltes Array pro Knoten mit `id`, `name`, `ueln`,
  `birth_year`, `color`, `depth`, `is_placeholder`, `sire`, `dam` (jeweils
  wieder derselbe Knoten-Typ oder `null`), oder `null` insgesamt, wenn kein
  passendes Pferd existiert.
- Auflösung von Sire/Dam: primär über `sire_id`/`dam_id`, sonst Fallback auf
  eine Suche nach `sire_ueln`/`sire_name` bzw. `dam_ueln`/`dam_name` gegen
  UELN/Fremd-UELN/Name anderer Pferde-Datensätze. Bleibt der Fallback
  erfolglos, wird ein synthetischer Platzhalter-Blattknoten erzeugt
  (`id => null`, `is_placeholder => true`). Platzhalter jenseits von
  `$maxDepth` werden nicht mehr erzeugt — die frühere
  `depth = $maxDepth + 1`-Besonderheit ist bewusst entfallen (siehe
  Klassen-Docblock von `PedigreeBuilder`).
- Führt bei jedem Aufruf eigene DB-Abfragen aus (kein Caching) — bei
  wiederholtem Zugriff auf denselben Baum im selben Request ggf. selbst
  zwischenspeichern.

## Routen

Ein Plugin kann über eine optionale `routes()`-Methode zusätzliche
HTTP-Routen registrieren:

```php
public function routes(): array {
    return [
        [
            'method' => 'GET',           // 'GET' oder 'POST'
            'path' => '/hello',           // relativ zum Plugin
            'callback' => [self::class, 'helloPage'],
        ],
    ];
}

public function helloPage(): void {
    \App\Plugin\PluginPage::render('Mein Addon', '<div class="card"><h1>Hallo!</h1></div>');
}
```

**Der Pfad wird zwingend unter `/plugin/<slug>/...` registriert** — der
Präfix wird von `App\Plugin\PluginManager` selbst vorangestellt, unabhängig
davon, welchen Pfad das Plugin angibt. Ein Plugin kann dadurch **nie** eine
Kern-Route überschreiben oder sich als Kernfunktionalität ausgeben. Aus dem
Beispiel oben wird also `/plugin/<slug>/hello`.

Callbacks folgen derselben Konvention wie Kern-Routen: `[KlassenName::class,
'methode']` (Klassen-**Name als String**, keine Objekt-Instanz). Der
zentrale `Router` instanziiert pro Request eine frische Instanz dieser
Klasse und ruft die Methode auf — ein Callback der Form `[$this, 'methode']`
würde **nicht** die zur Registrierungszeit aktive Plugin-Instanz verwenden,
sondern eine neu erzeugte.

**Zugriffsschutz für eigene Routen ist Aufgabe des Plugins.** Route-Handler
laufen durch denselben `Router::dispatch()` wie Kern-Routen, aber **nicht**
automatisch durch `checkAuth()`/`requireAdmin()`. Soll eine Plugin-Route nur
für angemeldete Benutzer oder nur für Admins erreichbar sein, muss der
Handler das selbst prüfen — z. B. indem die Route-Klasse von
`App\Controllers\BaseController` erbt und im Konstruktor `checkAuth()`/
`requireAdmin()` aufruft, genau wie ein Kern-Controller:

```php
namespace Plugin\DemoPlugin;

use App\Controllers\BaseController;

class AdminPage extends BaseController {
    public function __construct() {
        parent::__construct();
        $this->checkAuth();
        $this->requireAdmin();
    }

    public function show(): void {
        $this->render(/* ... */);
    }
}
```

## Adressen in der JSON-API (#168)

Ein Addon kann seine Daten auch Programmen anbieten, etwa einer App. Dafür
braucht es vier Dateien. Das Beispiel ist ein vollständiges Addon mit dem Slug
`api-beispiel`; ein Test führt es genau so aus. Für ein eigenes Addon Slug,
Namespace und Namen ersetzen.

**1. `plugin.json`** ist das [Manifest](#manifest-pluginjson):

```json
{
    "slug": "api-beispiel",
    "name": "API-Beispiel",
    "version": "1.0.0",
    "core_compatibility": ">=0.9.0",
    "core_supported_max": "0.9",
    "description": "Liefert Programmen das Alter eines Pferds.",
    "author": "...",
    "entry": "Plugin.php"
}
```

**2. `Plugin.php`** meldet die Adresse an:

```php
<?php
namespace Plugin\ApiBeispiel;

class Plugin {
    public function apiRoutes(): array {
        require_once __DIR__ . '/Api.php';
        return [
            [
                'path' => '/horses/{id}/age',
                'permission' => ['horses', 'view'],
                'callback' => [Api::class, 'age'],
            ],
        ];
    }
}
```

**3. `Api.php`** beantwortet sie:

```php
<?php
namespace Plugin\ApiBeispiel;

use App\Controllers\JsonApiController;
use App\Database;

class Api extends JsonApiController {
    public function age(int $id): void {
        $this->requirePublishedHorse($id);

        $stmt = Database::getInstance()->prepare('SELECT birth_year FROM horses WHERE id = ?');
        $stmt->execute([$id]);
        $jahr = $stmt->fetchColumn();
        $this->respondJson(['data' => ['age' => $jahr ? (int)date('Y') - (int)$jahr : null]]);
    }
}
```

**4. `openapi.json`** beschreibt sie:

```json
{
  "paths": {
    "/horses/{id}/age": {
      "get": {
        "operationId": "getAge",
        "summary": "Alter eines Pferds",
        "description": "Nötige Rechte des Schlüssels: horses.view.",
        "parameters": [
          { "name": "id", "in": "path", "required": true, "schema": { "type": "integer", "minimum": 1 } }
        ],
        "responses": {
          "200": {
            "description": "Das Alter in Jahren.",
            "content": { "application/json": { "schema": {
              "type": "object", "required": ["data"],
              "properties": { "data": { "$ref": "#/components/schemas/Age" } }
            } } }
          },
          "404": {
            "description": "Nicht vorhanden oder nicht veröffentlicht.",
            "content": { "application/problem+json": { "schema": { "$ref": "#/components/schemas/Problem" } } }
          }
        }
      }
    }
  },
  "components": {
    "schemas": {
      "Age": {
        "type": "object", "required": ["age"],
        "properties": { "age": { "type": ["integer", "null"] } }
      }
    }
  }
}
```

Die Dateien kommen in den Ordner `plugins/api-beispiel/`. Nach dem Aktivieren
unter `/admin/plugins` antwortet ab Kern 0.9.5
`/api/v1/addons/api-beispiel/horses/42/age`. Zum Ausprobieren siehe
[api.md](api.md#schritt-für-schritt-ausprobieren).

### Was der Kern übernimmt

- **Die Adresse** beginnt immer mit `/api/v1/addons/<slug>`. Deshalb kann sie
  nie mit einer des Kerns oder eines anderen Addons zusammenstoßen.
- **Das Recht** ist geprüft, bevor die Methode läuft: am Schlüssel oder, ohne
  Schlüssel, an der Gruppe „Gast (Öffentlich)“, wie auf der Website. Es ist
  ein vorhandenes (`horses.view`, `contacts.view`) oder ein eigenes aus
  [`permissions()`](#berechtigungen-66), und es ist Pflicht. Ohne Schlüssel
  bremst der Kern auch zu viele Abrufe.
- **Nur `GET`.** Die API liest, sie ändert nichts.
- **Ist das Addon abgeschaltet**, antwortet die Adresse mit
  `404 unknown_address` und fehlt in `/api/openapi`.
- **`/api/openapi`** enthält die Beschreibung aller aktiven Addons. `401` und
  `403` ergänzt der Kern, und eigene Schemas sowie die `operationId` bekommen
  den Slug davor (`ApiBeispiel_Age`). Auf Schemas des Kerns wie `Problem` darf
  die Datei verweisen.

### Was das Addon selbst beachten muss

- Nur ausgeben, was die Website ohne Anmeldung zeigt. Bei Pferden zuerst
  `requirePublishedHorse($id)` aufrufen.
- Blendet das Addon etwas auf der Website für Gäste aus
  ([`features()`](#zusatzfunktionen-mit-admin-konfigurierbarer-sichtbarkeit-57)),
  ein eigenes Recht als `permission` nehmen, das Gäste nicht haben.
- Private Kontaktdaten nie ausgeben. Namen von Kontakten nur, wenn sie
  veröffentlicht sind **und** `$this->apiCan('contacts', 'view')` gilt.
- Spalten einzeln nennen, nie `SELECT *`.
- Die Klasse in eine eigene Datei legen und erst in `apiRoutes()` laden, wie im
  Beispiel. Ältere Kerne rufen `apiRoutes()` nicht auf, dort läuft das Addon
  dann ohne API weiter. `core_compatibility` muss dafür nicht steigen.
- Adressen und Felder bleiben, wie sie sind; dazukommen dürfen neue. Es gelten
  die [Regeln von `/api/v1`](api.md#regeln-von-apiv1). Für Listen gibt es
  `readPage()` und `respondPage()`, für Parameter `checkQuery()`.

| Was passiert | Ursache |
|---|---|
| `404 unknown_address` bei aktivem Addon | Der Eintrag in `apiRoutes()` ist unvollständig: `path` muss mit `/` beginnen und darf nur Kleinbuchstaben, Ziffern, Bindestriche und `{id}` enthalten, `permission` braucht Modul und Aktion, die Klasse muss von `JsonApiController` erben und die Methode öffentlich sein. |
| Adresse geht, fehlt aber in `/api/openapi` | `openapi.json` fehlt, ist kein gültiges JSON, beschreibt nicht alle Adressen oder verweist ins Leere. Der Grund steht im PHP-Fehlerprotokoll. |
| `403 forbidden` | Dem Schlüssel fehlt das Recht aus `permission`. |
| `401 guest_access_off` | Ohne Schlüssel abgerufen, und die Gast-Gruppe hat das Recht nicht. |
| `500 internal_error` | Fehler in der Methode, steht im PHP-Fehlerprotokoll. |

## Theming & Darkmode für Plugin-Seiten (Addons#66)

**Plugin-Seiten rendern im zentralen Haupt-Layout** über
`App\Plugin\PluginPage::render(string $title, string $contentHtml)`. Der
Dienst lädt Einstellungen und Locale (Plugin-Routen laufen ohne
`BaseController`) und bindet `src/Views/layout.php` ein - die Seite bekommt
damit automatisch:

- Header, Navigation, Footer und den **Theme-Umschalter** (hell/dunkel),
- die **admin-konfigurierten Markenfarben** (`--primary-color`/
  `--secondary-color` samt abgeleiteter kontrastsicherer Varianten),
- Schriftart, zentrale CSS-Variablen und die gemeinsamen Klassen aus
  `public/css/style.css`.

Regeln für das Inhalts-HTML:

1. **Kein eigenständiges Dokument** ausgeben (kein `<!DOCTYPE>`, `<head>`,
   `<body>`) - nur das Inhaltsfragment; `$title` landet escaped im
   `<title>`, dynamische Werte im Fragment escaped das Plugin selbst mit
   `htmlspecialchars()`.
2. **Gemeinsame Klassen statt eigener Stile**: `.card` für Inhaltsblöcke,
   `.btn`/`.btn-secondary` für Schaltflächen, `.form-group`/`.form-control`
   für Formulare. Eigenes CSS nur für tatsächlich addon-spezifische
   Geometrie (Raster, Thumbnails o. Ä.).
3. **Farben ausschließlich über die Theme-Variablen** (`var(--text-color)`,
   `var(--card-bg)`, `var(--surface-muted)`, `var(--border-radius)`, ...,
   siehe `:root` in `public/css/style.css`) - nie rohe Hex-Werte, sonst
   bricht der Darkmode oder die Markenfarbe des Betreibers.
4. **Dokumentierte Ausnahmen**: Druckansichten dürfen bewusst hell und
   theme-unabhängig sein (`@media print`), Overlay-Scrims dürfen fest
   abdunkeln. Solche Stellen tragen einen Marker-Kommentar
   `/* theming-ausnahme: <grund> */`, damit sie von Prüfwerkzeugen nicht
   als Verstoß gewertet werden.

Das Referenz-Plugin (`docs/examples/demo-plugin/`) zeigt das Muster auf
allen drei Seiten. Die früheren eigenständigen HTML-Dokumente der
Beispielseiten waren die Vorlage der Theming-Drift in den offiziellen
Addons (Addons#66) - neue Plugins nicht mehr daran orientieren.

## Berechtigungen (#66)

Ein Plugin kann über eine optionale `permissions()`-Methode eigene Aktionen
im Gruppen-/Berechtigungssystem registrieren — entweder als **neue Aktion an
einem bestehenden Modul** (Kern oder ein anderes Plugin) oder als **komplett
neues, eigenes Modul**:

```php
public function permissions(): array {
    return [
        // Neue Aktion am bestehenden Kern-Modul "horses" - erscheint als
        // zusätzliche Checkbox "Exportieren" unter "Pferde" in der
        // Berechtigungsmatrix unter /admin/groups.
        ['module' => 'horses', 'action' => 'export', 'label' => 'Exportieren'],

        // Alternativ: komplett neues, eigenes Modul (module_label nötig,
        // da das Modul noch nicht existiert).
        ['module' => 'demo-plugin', 'action' => 'access', 'label' => 'Nutzen', 'module_label' => 'Demo-Plugin'],
    ];
}
```

Jeder Eintrag braucht `module`, `action` und `label` (Anzeigetext der
Aktion); `module_label` ist nur relevant, wenn `module` noch nicht existiert
- bei einem bereits vorhandenen Modul (Kern oder anderes Plugin) wird es
ignoriert.

**Standard-Aktionen `view` und `publish`:** Jedes Modul - Kern **wie Plugin** -
erhält automatisch die beiden Standard-Aktionen `view` (Lesen: darf den Bereich
sehen) und `publish` (Veröffentlichen), siehe
`App\Permission\PermissionRegistry::STANDARD_ACTIONS`. Ein Plugin muss diese
also **nicht** selbst registrieren; sie erscheinen für sein eigenes Modul
ebenso als Checkboxen unter `/admin/groups`. Möchte das Plugin eine eigene
Beschriftung, kann es `view`/`publish` mit eigenem `label` registrieren (greift
nur, wenn es das zuerst tut - "wer zuerst registriert, gewinnt", siehe unten).
Die **Durchsetzung** bleibt Aufgabe des Plugins: Öffentliche Ausgaben über die
Gast-Gruppe (`public`) gaten – ab dieser Kernversion mit
`$this->hasPublicPermission('<modul>','view')` (in Hooks ohne Controller
`\App\Permission\GroupMembership::hasPublicPermission($userId, '<modul>', 'view')`).
Damit sehen angemeldete Mitglieder mindestens, was Gäste sehen (Audit N61);
mit `hasPermission()` sähe ein Mitglied ohne eigenes `view` weniger als ein
Gast. Das Veröffentlichen eigener Inhalte bleibt bei
`hasPermission('<modul>','publish')`.

**Interne Einsicht in Kernbestände** (Audit M10/M13): `horses.view` bzw.
`contacts.view` heißt im Verwaltungsbereich nur „veröffentlichter Bestand,
ohne private Kontaktdaten“. Wer als Addon unveröffentlichte Pferde oder
private Kontaktdaten zeigt oder verarbeitet (Rechner, Verwaltungsabschnitte),
prüft zusätzlich `$this->hasInternalAccess('horses')` bzw.
`GroupMembership::hasInternalAccess($userId, 'contacts')` (Admin, `internal`,
`edit`, `delete` oder `publish`). `horses.internal`/`contacts.internal`
zählen für die Adresspflicht als Leserecht; eine eigene Aktion `internal`
an einem Addon-Modul nicht. Für
öffentliche Ableitungen/Berechnungen auf Basis von Pferdedaten immer den
`publishedOnly`-Modus nutzen (`PedigreeBuilder::build(..., true)`), damit keine
unveröffentlichten Daten durchsickern.

**Sicherheits-Leitplanke ("wer zuerst registriert, gewinnt"):** Existiert die
Kombination aus `module` und `action` bereits (egal ob aus dem Kern oder
einem zuvor geladenen Plugin), wird die neue Registrierung stillschweigend
ignoriert. Ein Plugin kann dadurch **nie** die Bedeutung einer bestehenden
Berechtigung umdefinieren (z. B. `horses`/`delete` anders belegen) - es kann
nur neue, bisher unbenutzte Kombinationen ergänzen. Siehe
`App\Permission\PermissionRegistry::registerAction()`.

**Die Registrierung selbst schaltet nichts frei** - sie sorgt nur dafür,
dass ein Admin die neue Aktion überhaupt in der Berechtigungsmatrix sehen
und einer Gruppe zuweisen kann (Standard: keiner Gruppe zugewiesen, also
fail-closed wie jede andere Berechtigung, siehe unten). Die eigentliche
Durchsetzung ist weiterhin Aufgabe des Plugins selbst - im eigenen Hook
oder der eigenen Route genau wie ein Kern-Controller `hasPermission()`/
`requirePermission()` aufrufen:

```php
class ExportController extends \App\Controllers\BaseController {
    public function __construct() {
        parent::__construct();
        $this->checkAuth();
        $this->requirePermission('horses', 'export');
    }

    public function export(): void {
        // ...
    }
}
```

Das Referenz-Plugin (`docs/examples/demo-plugin/Plugin.php`) demonstriert
das vollständig: registriert `horses.export`, und die Route
`/plugin/demo-plugin/export-preview` ist nur erreichbar, wenn die aktuelle
Gruppe diese Berechtigung besitzt.

## Zusatzfunktionen mit admin-konfigurierbarer Sichtbarkeit (#57)

Für Funktionen, die sich an Besucher bzw. Vereins-/Verbandsmitglieder richten
(z. B. der Verpaarungsrechner aus Hengstverzeichnis_Addons), gibt es neben den
Backend-Berechtigungen ein eigenes Konzept: **Zusatzfunktionen**, deren
Sichtbarkeit der Admin pro Installation umschaltet — „Öffentlich" (jeder
Besucher) oder „Nur für Gruppen mit Leseberechtigung" (ausschließlich
angemeldete Benutzer, deren Gruppe die zugehörige Leseberechtigung besitzt;
Admin-Mitglieder immer).

Registrierung über die optionale `features()`-Methode der Plugin-Klasse:

```php
public function features(): array {
    return [
        [
            'key' => 'verpaarungsrechner',          // a-z, 0-9, '-', '_'
            'label' => 'Verpaarungsrechner',        // Anzeigetext in der Admin-UI
            'default_visibility' => 'members',      // optional, Default 'members'
        ],
    ];
}
```

Die Registrierung bewirkt zweierlei:

- Die Funktion erscheint unter **Admin → Systemeinstellungen** mit dem
  Sichtbarkeits-Umschalter (gespeichert als Setting
  `FeatureRegistry::settingKey($key)`, bis 30 Zeichen Schlüssellänge
  `feature_visibility__<key>`, darüber gehasht). Solange der Admin nichts wählt, gilt
  `default_visibility` — Standard ist `members` (fail-closed: neue
  Premium-Funktionen erscheinen nicht ungefragt öffentlich).
- In der Berechtigungsmatrix unter **Admin → Gruppen** erscheint automatisch
  das Modul `FeatureRegistry::permissionModule($key)` (bis 42 Zeichen
  `feature_<key>`, darüber gehasht) mit der Aktion `read` („Sehen/Nutzen"), die pro
  Gruppe zuweisbar ist. Hinweis: In der Matrix unter `/admin/groups`
  erscheinen für das Modul zusätzlich die Standard-Aktionen `view` und
  `publish`, die jedes Modul automatisch erhält — für die
  Feature-Sichtbarkeit ausgewertet wird nur `read`.

Die **Durchsetzung** ist — wie bei normalen Berechtigungen — Aufgabe des
Plugins selbst, in der eigenen (typischerweise öffentlichen, also ohne
`checkAuth()` erreichbaren) Route bzw. im eigenen Hook:

```php
if (!\App\Permission\FeatureGate::isVisible('verpaarungsrechner', $this->settings)) {
    $this->renderForbidden('Diese Zusatzfunktion ist Mitgliedern vorbehalten.');
}
```

`FeatureGate::isVisible()` ist fail-closed: unbekannte Funktionen sind nie
sichtbar, ohne Anmeldung gibt es bei `members` keinen Zugriff, und DB-Fehler
führen zu „nicht sichtbar". Die Anmeldung prüft `FeatureGate` selbst, nach
derselben Regel wie `checkAuth()` (siehe unten): Eine Sitzung eines
gelöschten oder deaktivierten Kontos oder eine nach einem Passwortwechsel
gilt als nicht angemeldet.

### Wer ist angemeldet?

In Hooks und Routen **ohne** `checkAuth()` nicht `$_SESSION['user_id']` lesen,
sondern `\App\Service\LoginSession::currentUserId()` (in Controllern:
`$this->currentUserId()`). Die rohe ID steht auch in Sitzungen, die
`checkAuth()` längst verworfen hätte - gelöschtes oder deaktiviertes Konto,
Passwortwechsel, fremder Browser, abgelaufen. `currentUserId()` wendet
dieselbe Regel an, liefert dann `null` und verwirft die Identität, leitet aber
nicht weiter und rotiert die Sitzungs-ID nicht - die Seite rendert für einen
Gast weiter.

```php
$userId = \App\Service\LoginSession::currentUserId();
if ($userId !== null && \App\Permission\GroupMembership::hasPermission($userId, 'mein_modul', 'view')) {
    // …
}
```

`GroupMembership::isAdmin()`, `groupIds()` und `hasPermission()` liefern für
gelöschte oder deaktivierte Konten ohnehin keine Rechte mehr. Für die
öffentliche Sicht gibt es `GroupMembership::hasPublicPermission($userId, …)`
(Gast-Rechte als Untergrenze), für Unveröffentlichtes
`GroupMembership::hasInternalAccess($userId, $modul)`.

Ein Werksreset (Admin → System-Einstellungen bzw. `php database/reset.php`)
leert alle Tabellen mit dem Präfix `plugin_`
(`App\Plugin\PluginDataRegistry::PRAEFIX`), auch die deinstallierter Addons.
`install()` muss danach mit leeren Tabellen zurechtkommen; die Einträge in
`plugins` bleiben stehen. Das Referenz-Plugin demonstriert das Muster mit
dem Feature `demo-premium` und der öffentlichen Route
`/plugin/demo-plugin/premium`.

## Mehrsprachigkeit (i18n, #48)

Der Kern übersetzt UI-Texte über `App\I18n\Translator` - flache,
Array-basierte Sprachdateien statt `gettext`, passend zur
"keine externen Abhängigkeiten"-Philosophie. Ein Plugin kann sich daran
anhängen, **ohne** eine Manifest-Angabe zu benötigen: Legt es ein eigenes
`lang/<locale>.php`-Verzeichnis an, wird dieses beim Laden automatisch unter
seinem Slug als eigene Übersetzungs-Domain registriert (Konvention, analog
zum Default-Entry `Plugin.php`):

```
plugins/<slug>/
  lang/
    de.php    // return ['detail_heading' => '...', ...];
    en.php
```

Verwendung im Plugin-Code:

```php
\App\I18n\Translator::t('detail_heading', [], 'demo-plugin');

// Mit Platzhaltern ({name} wird ersetzt):
\App\I18n\Translator::t('greeting', ['name' => $horseName], 'demo-plugin');
```

- **Domain = Plugin-Slug.** Verhindert Kollisionen zwischen Kern-Schlüsseln
  (Domain `core`, reserviert) und den Schlüsseln verschiedener Plugins -
  jedes Plugin hat seinen eigenen flachen Schlüsselraum.
- **"Wer zuerst registriert, gewinnt"** bei doppelter Domain-Registrierung,
  analog zu `PermissionRegistry::registerAction()`.
- **Fehlender Schlüssel:** `Translator::t()` gibt in diesem Fall den
  Schlüssel selbst zurück (nie eine leere Zeichenkette) - fehlende
  Übersetzungen fallen beim Testen sofort optisch auf, statt lautlos zu
  verschwinden.
- **Verfügbar ist, wozu es eine Datei gibt** (`Translator::getAvailableLocales()`).
  Der Kern bringt seit v0.9.0 nur noch `de` (Quellsprache) und `en` mit; die
  Namen aller bekannten Sprachen kennt er weiterhin
  (`Translator::knownLocales()`), aber eine Sprache erscheint erst im
  Umschalter, wenn ihre Datei da ist.

### Ein Addon bringt eine SPRACHE für den Kern mit (#344)

Der Abschnitt oben beschreibt den einen Fall: ein Addon bringt **seine eigenen
Texte** mit. Seit v0.9.0 gibt es den umgekehrten — ein Addon bringt eine
**zusätzliche Sprache für die Kern-Domäne** mit. Auch das ist Konvention statt
Manifest-Pflicht:

```
plugins/sprache-nl/
  lang/
    core/
      nl.php    // der VOLLSTÄNDIGE Schlüsselsatz des Kerns
```

Jede `<code>.php` unter `lang/core/` wird beim Laden als Sprache für die
Kern-Domäne angemeldet (`Translator::registerCoreLocale()`).

- **Den Anzeigenamen liefert der Kern**, nicht das Addon. Sonst stünde im
  Umschalter einmal „Nederlands" und einmal „Niederländisch". Für eine
  Sprache, die der Kern nicht kennt, darf das Addon einen Namen mitgeben.
- **Was im Kern liegt, gewinnt.** `de.php` und `en.php` lassen sich von einem
  Addon nicht überschreiben.
- **Fehlende Schlüssel fallen auf Deutsch zurück** — sichtbar bleibt Text, nie
  ein leerer Platz. Das ist bequem und gefährlich zugleich: Eine unvollständige
  Übersetzung sieht nicht nach einem Fehler aus. Deshalb zeigt der
  Adminbereich je Sprache die Abdeckung („nl: 287 von 302 Schlüsseln"), und
  das Addons-Repo prüft die Vollständigkeit in
  `tests/Unit/SprachAddonVollstaendigkeitTest.php`.
- **Ein Sprach-Addon bringt eine Sprache mit und sonst nichts** — keine Hooks,
  keine Routen, keine Berechtigungen, keine Tabellen.
- **Fehlt das Addon**, ist die Sprache nicht wählbar, und der Adminbereich
  sagt es: auf dem Dashboard und in den Systemeinstellungen. Eine Oberfläche,
  die nach einem Update stumm auf Deutsch fällt, ist das Erste, was ein
  Benutzer bemerkt, und das Letzte, was jemand im Protokoll sucht.

Das Referenz-Plugin (`docs/examples/demo-plugin/`) demonstriert dies
vollständig: `lang/de.php`/`lang/en.php` sowie deren Nutzung in
`addDetailSection()`.

## Masse und kleine Bildschirme (#345, Addons#129)

Für **Farben** steht weiter oben, dass sie über Theme-Variablen laufen. Für
**Masse** gilt seit v0.9.0 dasselbe Prinzip, und der Grund ist derselbe: Ein
Addon liefert sein Fragment **in** eine Kernseite. Was dort überläuft, sprengt
nicht nur das Fragment, sondern die ganze Seite — und der Betreiber sucht den
Fehler im Kern.

**Ein Inline-Style kann keine Media Query tragen.** Was im `style`-Attribut
steht, gilt auf jeder Bildschirmbreite gleich.

Der Kern bringt dafür Klassen mit, damit nicht jedes Addon seine eigenen
erfindet:

| Klasse | wofür |
|---|---|
| `.tabelle-scroll` | Behälter um jede `<table>` |
| `.raster` | Raster, das sich selbst umbricht (min. 240 px je Spalte) |
| `.raster-eng` | dasselbe für schmale Zellen (min. 150 px) |
| `.aktionen` | Reihe von Knöpfen, die umbricht statt überzulaufen |

Zwei Regeln sind im Addons-Repo als Test festgehalten
(`tests/Manifest/PluginThemingLintTest.php`):

- **Jede Tabelle braucht einen Bildlauf-Behälter.**
- **Kein Raster zählt feste Spalten.** `grid-template-columns: 1fr 1fr` heisst
  auf 360 px zwei Felder von je rund 150 Pixeln — benutze
  `repeat(auto-fit, minmax(…, 1fr))`.

**Keine eigenen Umbruchpunkte.** Ein Addon, das seine eigene `@media`-Regel
mitbringt, baut einen zweiten Satz neben dem des Kerns, und zwei Sätze laufen
auseinander, sobald einer geändert wird. Ein Raster mit `auto-fit` braucht
ohnehin keinen.

## Sicherheitsmodell — was durchgesetzt wird und was nicht

**Technisch durchgesetzt vom Kern, nicht vom Plugin umgehbar:**
- CSRF-Prüfung und Rollenprüfung (`checkAuth()`/`requireAdmin()`) bleiben
  zentral in `Router`/`BaseController` verankert. Alle oben dokumentierten
  Hooks sitzen in Controller-Methoden **nach** diesen Prüfungen — ein
  Plugin-Hook läuft nie, ohne dass sie bereits durchlaufen wurden.
- Fehler in einem Hook-Callback (Exception oder `Error`, z. B. `TypeError`)
  werden pro Aufruf isoliert abgefangen (siehe `HookManager`) und
  protokolliert, statt den Request abzubrechen.
- Plugin-Routen können ausschließlich unter `/plugin/<slug>/...` liegen
  (erzwungen durch `PluginManager`, siehe oben) und daher nie eine
  Kern-Route überschreiben. Dasselbe gilt in der JSON-API für
  `/api/v1/addons/<slug>/...`; dort prüft der Kern auch das Recht.
- Ein Plugin wird **nie automatisch geladen** — nur wenn ein Administrator
  es zuvor explizit unter `/admin/plugins` aktiviert hat (Tabelle `plugins`).
- Über `permissions()` registrierte Aktionen können bestehende Berechtigungen
  (Kern oder anderes Plugin) nicht überschreiben oder umdefinieren ("wer
  zuerst registriert, gewinnt", siehe Abschnitt "Berechtigungen").

**Nicht technisch erzwungen — bewusstes Vertrauen bei der Aktivierung:**
- PHP bietet ohne zusätzliche Abhängigkeiten (die der Kern bewusst
  vermeidet) kein Prozess-Sandboxing. Ein aktiviertes Plugin läuft im
  selben PHP-Prozess wie der Kern und hat technisch vollen Zugriff auf
  `Database::getInstance()`, das Dateisystem und beliebigen PHP-Code.
- Das `hooks`-Feld im Manifest ist reine Selbstauskunft, keine
  Sicherheitsgrenze — es wird nicht geprüft, ob ein Plugin sich tatsächlich
  nur auf die deklarierten Hooks beschränkt.
- Fatale PHP-Parse-Fehler in der Plugin-Datei selbst lassen sich in PHP
  grundsätzlich nicht per try/catch abfangen. `PluginManager` lädt
  Plugin-Dateien deshalb einzeln in try/catch um `require_once`, was einen
  Parse-Fehler zur Ladezeit selbst zwar nicht "catchen" kann (das ist eine
  PHP-Grenze), aber verhindert, dass ein Fehler beim Instanziieren/
  Registrieren eines Plugins andere Plugins am Laden hindert.

**Konsequenz für Admins:** Nur Plugins aus vertrauenswürdiger Quelle
aktivieren — die Aktivierung selbst ist der eigentliche Sicherheits-
Kontrollpunkt, nicht eine technische Sandbox danach. Die Admin-UI
(`/admin/plugins`) weist beim Aktivieren entsprechend darauf hin.

## Datenhaltung eigener Plugin-Tabellen

Eigene Tabellen legt ein Plugin im `install()`-Hook an — siehe den
Abschnitt [Installation & Migrationen: `install()`](#installation--migrationen-install)
oben. Der frühere Weg (`CREATE TABLE IF NOT EXISTS` direkt in `register()`)
ist überholt: Er führte das DDL bei **jedem** Request aus (Addons-Issue #75)
und soll in neuen Plugins nicht mehr verwendet werden.

### Eigene Datenbankverbindung (#519)

`Database::getInstance()` ist die eine, geteilte Verbindung der Anfrage: Über
sie laufen Seitenaufbau, Audit-Log und die Sperren von `DbLock`. Für fast
alles ist sie die richtige. Zwei Dinge gehören nicht auf sie:

- **Sitzungszustand verstellen** — `SET FOREIGN_KEY_CHECKS = 0`, `SET NAMES`,
  `SET time_zone`, wie es ein eingespielter Dump tut. Der Zustand bliebe an
  der geteilten Verbindung hängen.
- **Anweisungen, die die Verbindung kosten können** — ein zu großes Paket
  (1153) oder „server has gone away“ (2006) beendet die Verbindung, und die
  geteilte lässt sich in der laufenden Anfrage nicht neu aufbauen.

Dafür gibt es `Database::neueVerbindung()`:

```php
$db = \App\Database::neueVerbindung([
    \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false, // weitere PDO-Optionen, optional
]);
```

Die Verbindung hat dieselben Einstellungen wie die geteilte: Zugangsdaten,
TLS (`DB_SSL`, `DB_SSL_CA`, `DB_SSL_VERIFY`), Ausnahmen als Fehlermodus,
assoziative Zeilen, echte Prepared Statements und die Sitzungs-Zeitzone von
PHP. Sie gehört dem Aufrufer und endet, wenn er sie loslässt. Anders als bei
`getInstance()`:

- Es läuft **keine Schema-Migration**.
- Ein Fehlschlag ist immer eine `PDOException`, auch im Produktivbetrieb — das
  Addon entscheidet, was daraus wird.
- Zusätzliche Optionen ergänzen oder überschreiben die Grundoptionen. Die
  TLS-Einstellungen der Instanz lassen sich darüber nicht ändern, und
  `PDO::ATTR_PERSISTENT` wird abgelehnt.

Die Verbindung nicht selbst nachbauen (`new PDO(…)` mit `DB_HOST` und den
übrigen Konstanten): Ein Nachbau kennt die TLS-Einstellungen und die
Zeitzonenregel des Kerns nur zum Zeitpunkt des Abschreibens.

Ein Addon, das auch auf älteren Kernen laufen soll, fragt vorher
`method_exists(\App\Database::class, 'neueVerbindung')`.

## Gemeinsame Pferdesuche (#341)

Sieben Addons brachten bis v0.7 je eine eigene Pferdesuche mit — eigene
JSON-Route, eigene Abfrage, eigener JavaScript-Block. Sieben Kopien derselben
Sache und sieben Stellen, an denen ein Fehler einzeln behoben werden müsste.
Zwei davon maskierten die SQL-Platzhalter `%` und `_` nicht, und **keine**
behandelte den Wettlauf zwischen zwei schnell aufeinanderfolgenden Anfragen:
Tippt jemand zügig, kann die Antwort auf „Ro" **nach** der Antwort auf „Roga"
eintreffen und die Liste wieder verschlechtern.

Seit v0.8 gibt es beides einmal im Kern.

### Endpunkt

```
GET /admin/horses/search?q=<mindestens 2 Zeichen>
                        &geschlecht=stallion|mare|gelding   (optional)
                        &rolle=breeder|owner|keeper         (optional)
                        &nur_mit_farbe=1                    (optional)
```

Antwort: `[{"id": 42, "label": "Rogar S (DE1, 2010)"}]` — **nur** diese zwei
Felder. Ein Suchendpunkt ist eine bequeme Stelle, um an Daten zu kommen; was
hier nicht ausgeliefert wird, kann auch nicht abfließen.

Verlangt eine gültige Sitzung und `horses.view`. Höchstens 50 Treffer: Ohne
diesen Deckel wäre `?q=a` ein Ein-Klick-Vollexport des Pferdebestands über
einen Endpunkt, der für eine Auswahlliste gedacht ist.

### Suchfeld

```html
<input class="hv-pferdesuche" data-ziel="pferd_id" data-geschlecht="stallion">
<select name="pferd_id" id="pferd_id"></select>
<script src="/js/horse-search.js"></script>
```

| Attribut | Bedeutung |
|---|---|
| `data-ziel` | **Pflicht.** Die `id` des `<select>`, das befüllt wird |
| `data-geschlecht` | `stallion` · `mare` · `gelding` — für Formulare, die nur Väter oder nur Mütter anbieten |
| `data-rolle` | `breeder` · `owner` · `keeper` — nur Pferde mit einer Zuordnung dieser Rolle |
| `data-nur-mit-farbe` | `1` — nur Pferde mit erfasster Farbe (Farbvererbung) |
| `data-endpunkt` | Andere Suchadresse mit derselben Antwortform, Standard `/admin/horses/search` |
| `data-auswahl-behalten` | `1` — ein schon gewählter Eintrag bleibt beim Suchen gewählt, auch ohne Treffer; Enter schickt das Formular nicht ab |

Später eingefügte Felder verdrahtet `HvPferdesuche.verdrahten(element)`.

Die Datei entprellt Tastendrucke, verwirft veraltete Antworten und leert die
Liste bei einem Fehler — **sie lässt die alte Auswahl nicht stehen**, denn eine
Liste, die zu einem früheren Suchbegriff gehört, sieht aus wie ein Ergebnis.
Ausnahme: `data-auswahl-behalten`.

### Kontakte im Pferdeformular

`GET /admin/horses/contact-search?q=<mindestens 2 Zeichen>` liefert Kontakte
in derselben Form, höchstens 50, nur `id` und Name, ohne Papierkorb. Verlangt
`horses.create` oder `horses.edit` — wie das Formular, das bisher alle Kontakte
als Liste enthielt.

Von Hand: im Pferdeformular mindestens zwei Buchstaben des Namens in „Kontakt
suchen“ tippen, dann darunter den Treffer wählen. Der bisher gewählte Kontakt
bleibt gewählt, bis ein anderer oder der leere Eintrag gewählt wird.

## Zeitgesteuerte Aufgaben (Scheduler)

Ein Addon meldet periodische Arbeit in seiner `register()`-Methode beim
Scheduler des Kerns an. Ausgelöst wird sie über den Cron-Aufruf des
Betreibers (`/cron/run`) oder manuell unter `/admin/cron`:

```php
use App\Service\Scheduler;

public function register($hooks): void {
    Scheduler::register('mein-addon.aufraeumen', 86400, [Aufraeumen::class, 'lauf']);
}
```

Was der Kern dabei zusichert (Audit M38, M39):

- **Nie parallel zu sich selbst.** Jede Aufgabe läuft unter einer
  Datenbanksperre. Ruft der System-Cron minütlich auf und dauert der Lauf
  länger, wird die Aufgabe übersprungen, statt ein zweites Mal zu starten.
  Wo die Plattform keine Sperre erlaubt, schützt nur der vorgezogene
  Zeitstempel.
- **Der Zeitstempel wird vor dem Callback gesetzt.** Das Intervall zählt von
  Start zu Start.
- **Ohne PHP-Zeitlimit.** Lange Läufe brechen nicht nach
  `max_execution_time` ab; SMTP- und HTTP-Aufrufe brauchen deshalb eigene
  Timeouts.
- **Fehler bleiben bei der Aufgabe.** Eine Ausnahme landet im Audit-Log und
  unter `/admin/cron`, die übrigen Aufgaben laufen weiter. Ein Fatal Error
  beendet zwar den Request, die Aufgabe ist dann aber als abgebrochen
  vermerkt und steht beim nächsten Aufruf nicht wieder vorn.
  `retryOnFailure: true` setzt nach einer Ausnahme den alten Zeitstempel
  zurück, nach einem Fatal Error nicht.

**Namen** dürfen beliebig lang sein. Ab 36 Zeichen (Zeitstempel) bzw.
38 Zeichen (Status) wird der Einstellungsschlüssel intern gehasht – in der
Datenbank ist er dann nicht mehr lesbar. Setzen Sie Schlüssel deshalb nie
selbst zusammen:

- **Deinstallation:** `Scheduler::forget('mein-addon.aufraeumen')` entfernt
  Zeitstempel und Status. Für Addons, die auch ältere Kerne unterstützen:
  `if (method_exists(Scheduler::class, 'forget')) { … } else { bisheriges DELETE }`.
- **Zusatzfunktionen:** `FeatureRegistry::settingKey($key)` und
  `FeatureRegistry::permissionModule($key)` statt `'feature_visibility__' . $key`.

`Scheduler::runExclusive('mein-addon.aufraeumen', $fn)` führt Code unter der
Sperre der Aufgabe aus, etwa einen „Jetzt ausführen“-Knopf im eigenen
Admin-Bereich. Rückgabe `false` heißt: Die Aufgabe läuft gerade, `$fn` wurde
nicht aufgerufen. Der Zeitstempel bleibt dabei unberührt.

## Deinstallation: das Datenregister `owns` (#338)

Bis v0.7 verschwand ein deaktiviertes Addon aus der Übersicht und **liess
alles liegen**, was es je angelegt hatte: Tabellen, hochgeladene Dateien,
Einstellungen. Darunter Kontaktanfragen mit Namen und E-Mail-Adressen. Der
Betreiber nahm an, er sei sie los.

Seit v0.8 sind **Deaktivieren und Deinstallieren zwei verschiedene Dinge**.
Deaktivieren ist umkehrbar und lässt alles stehen — man tut es, um einen
Fehler einzugrenzen. Deinstallieren fragt nach den Daten.

Damit die Rückfrage etwas Konkretes zeigen kann, erklärt ein Addon in seiner
`plugin.json`, was ihm gehört:

```json
"owns": {
    "tables":      ["plugin_galerie_media"],
    "directories": ["storage/plugin_galerie"],
    "settings":    ["plugin_galerie_max_size"]
}
```

Der Kern zählt daraus vor dem Löschen zusammen, was tatsächlich verschwände —
`1.284 Datensätze, 512 Dateien`, nicht `3 Tabellen`. Erst danach kommt die
Frage.

**Jede Tabelle, die `install()` anlegt, und jede eigene Ablage gehören ins
Register** (Audit M27, M30). Was fehlt, bleibt bei „Daten löschen“ stehen.
Tabellen mit Fremdschlüssel stehen **vor** ihrer Elterntabelle: Der Kern
löscht per `DROP TABLE` in der Reihenfolge des Registers, ohne
`FOREIGN_KEY_CHECKS=0`. Ein Addon, das nichts anlegt, erklärt das mit einem
leeren Register (`"owns": {}`) — sonst kann die Rückfrage nur sagen, dass es
nichts erklärt hat.

`owns.directories` wirkt an zwei Stellen (Audit N27):

- **Sicherung.** „Hochgeladene Dateien mitsichern“ nimmt die Verzeichnisse
  aller entdeckten Addons (auch deaktivierter) ins Uploads-Archiv auf, unter
  ihrem Pfad relativ zur Installationswurzel (`storage/plugin_galerie/…`).
- **Deinstallation mit „Daten löschen“.** Die Sicherung davor enthält die zu
  löschenden Verzeichnisse immer — ist die Upload-Option aus, als eigenes
  Objekt `addondaten-<Zeitstempel>` mit eigener Rotation. Danach werden sie
  gelöscht.

Was nicht im Register steht, aber den Namen des Addons trägt (Tabellen
`plugin_<slug>` bzw. `plugin_<slug>_*`, Verzeichnisse `storage/plugin_<slug>*`,
Bindestriche im Slug als `_`), zeigt die Rückfrage als Warnung, und das
Protokoll vermerkt es als `NICHT gelöscht (nicht im Datenregister des
Addons)`. Gelöscht wird es nicht: Ein Name ist keine Eigentumserklärung.
Die Prüfung ist nur ein Hinweis — abweichend benannte Tabellen findet sie
nicht.

### Warum deklarativ und nicht nur eine `uninstall()`-Methode

Weil der Betreiber **vor** dem Löschen sehen soll, was verschwindet — und
dafür muss man es aufzählen können, ohne Code des Addons auszuführen. Eine
Methode könnte man nur aufrufen und hoffen.

Eine `uninstall()`-Methode gibt es trotzdem zusätzlich, für alles, was sich
nicht aufzählen lässt (etwa eigene Zeilen in einer Kern-Tabelle). Sie läuft
**vor** dem Register:

```php
public function uninstall(): void {
    // Nur aufräumen, was sich nicht deklarieren lässt.
    $db = \App\Database::getInstance();
    $db->exec("DELETE FROM audit_logs WHERE category = 'mein-addon'");
}
```

#### Wann `uninstall()` läuft — und wann nicht (Audit N15)

`uninstall()` läuft nur bei **„Daten löschen“** und nur, wenn der Code des
Addons der freigegebene ist. Die Deinstallation ist kein Weg, Code
auszuführen, den der Kern sonst nicht laden würde
(`PluginManager::uninstallHookPruefung()`):

| Zustand des Addons | `uninstall()` läuft? |
|---|---|
| aktiviert und im selben Aufruf geprüft geladen | ja |
| aktiviert, aber „muss erneut freigegeben werden“ | nein |
| deaktiviert, Code exakt gleich der letzten Freigabe (voller SHA-256) | ja |
| deaktiviert, Code seitdem verändert — **auch** mit erhöhter Version und Release-Herkunft, etwa nach einem Kern-Update | nein |
| nie aktiviert, deaktiviert vor Einführung dieser Regel (keine gespeicherte Freigabe), fehlerhaftes oder inkompatibles Manifest | nein |

Deaktivieren lässt dafür die letzte Freigabe (Fingerabdruck) in der
Datenbank stehen. Läuft `uninstall()` nicht, arbeitet der Kern nur das
Datenregister ab; das Protokoll und vorher schon die Bestätigungsseite sagen
das. Ausweg für den Betreiber: das Addon vorher aktivieren. Für Addons
heisst das: **Alles, was sich deklarieren lässt, gehört ins Register** —
`uninstall()` ist ein Zusatz, auf den sich ein Addon nicht verlassen kann.

#### Was Deinstallieren sonst noch tut (Audit N62)

In **beiden** Varianten, auch bei „Daten behalten“, entfernt der Kern
anschliessend den Addon-Code `plugins/<slug>` und die Zeile in der Tabelle
`plugins`. Ohne diese Zeile (und damit ohne Herkunft) zieht ein Kern-Update
das Addon nicht mehr mit. Das Verzeichnis wird zuerst per `rename()`
beiseitegelegt und dann gelöscht:

- Ist `plugins/<slug>` eine **Verknüpfung** (Entwickler-Setup), wird nur die
  Verknüpfung entfernt; ihr Ziel bleibt unangetastet. Verknüpfungen **im**
  Addon-Verzeichnis werden ebenfalls nicht verfolgt.
- Ist es ein **Mountpunkt** oder fehlen Schreibrechte auf `plugins/`, bleibt
  der Code liegen, und das Protokoll meldet eine WARNUNG. Die Zeile wird
  trotzdem entfernt.

Das Protokoll erscheint nach der Deinstallation einmalig unter
`/admin/plugins` (Audit N51). Die Präfixe `WARNUNG` und `NICHT gelöscht`
werden dort als Fehler, `HINWEIS` als Hinweis hervorgehoben.

Für Verwaltungsoberflächen und Addons, die auf der Deinstallation aufbauen,
gilt die API von `App\Plugin\PluginManager`:

| Methode | Zweck |
|---|---|
| `uninstall(string $slug, bool $datenLoeschen): string[]` | Deinstallation wie oben, liefert das Protokoll. Den Request danach beenden — das Addon-Verzeichnis ist weg. |
| `uninstallHookPruefung(string $slug): array{laeuft: bool, grund: string}` | Läuft beim Löschen `uninstall()`? Ohne Seiteneffekt, lädt keinen Addon-Code. `grund` ist unescaped. |
| `deinstallationsVorschau(string $slug)` / `datenRegister(string $slug)` | Was „Daten löschen“ entfernen würde. Beide liefern `deklariert` (hat das Addon ein `owns`-Objekt?); die Vorschau zusätzlich `unregistriert` (`tables`, `directories`: Reste mit dem Namen des Addons ausserhalb des Registers, werden nicht gelöscht). Verzeichnisse aus `datenRegister()` sind realpath-geprüft — die einzige Quelle für Addon-Ablagen, auch für Sicherung und Umzug. |

### Grenzen, die der Kern durchsetzt

Ein Manifest ist eine Datei im Addon-Verzeichnis — die Angaben darin sind eine
**Behauptung des Addons**, keine Wahrheit. Deshalb:

| Regel | Warum |
|---|---|
| Tabellennamen beginnen mit `plugin_` | Sonst trüge ein Addon `"tables": ["users"]` ein, und die Deinstallation nähme die Benutzerkonten mit |
| Einstellungsschlüssel beginnen mit `plugin_` | derselbe Grund |
| Verzeichnisse liegen innerhalb der Installation | Geprüft über `realpath()`, nicht über die Zeichenkette — sonst käme man mit einem Symlink oder `../` heraus |
| Weder `public/uploads` noch `plugins`, `config`, `storage/logs`, `storage/horses` — auch nicht als Elternverzeichnis | Ein Addon, das `storage` beansprucht, nähme `storage/logs` und die Pferdefotos mit |

Was diese Prüfungen nicht durchlässt, wird **nicht gelöscht** und dem
Betreiber als Auffälligkeit angezeigt. Schweigend übergehen wäre schlimmer:
Dann bliebe es liegen und niemand wüsste davon.

### Wenn eine Addon-Funktion in den Kern wandert

`UpdateService::PROTECTED_PATHS` enthält `plugins` — ein Kern-Update fasst per
Konstruktion **kein** Addon-Verzeichnis an. Genau eine Lage braucht die
Ausnahme trotzdem: wenn der Kern übernimmt, was das Addon tat. Ab v0.9 pflegt
er Fotos und Videos je Pferd selbst (#339, `App\Service\HorseMedia`); bliebe
das Galerie-Addon daneben aktiv, gäbe es zwei Pflegeoberflächen für dieselben
Daten und zwei Vorstellungen davon, welches Bild das Hauptbild ist.

Solche Addons stehen namentlich in `UpdateService::ABGELOESTE_ADDONS` und
werden beim Update deaktiviert, ihr Verzeichnis wird entfernt. **Die Daten
bleiben** — der Kern liest sie beim ersten Start ein. Wer sie loswerden will,
tut das anschliessend bewusst über `/admin/plugins`.

**Seit v0.9.0 steht der erste Eintrag darin: `galerie`.** Bis dahin war die
Liste leer, weil die Kern-Galerie noch nicht fertig war — ein Eintrag ohne den
zugehörigen Ersatz wäre kein halbes Feature, sondern ein Schaden.

Und noch etwas war bis dahin nicht so, wie dieser Abschnitt behauptete: Die
Konstante wurde **nirgends gelesen**. Sie stand im Code, war ausführlich
kommentiert (»sie ist gebaut, dokumentiert und geprüft«) und hatte keinen
einzigen Aufrufer. Mit #339 gibt es die Mechanik wirklich —
`UpdateService::entferneAbgeloesteAddons()`, aufgerufen nach dem Kopieren der
neuen Dateien, und mit zwei Tests belegt.

**Nach dem Kopieren, nicht davor.** Bis dahin liesse sich das Update noch
zurückrollen, und ein Addon, das schon weg ist, käme dabei nicht wieder.
Massgeblich ist die `CORE_VERSION` aus dem **entpackten Archiv**, nicht die
laufende Konstante: Die gehört noch zum alten Stand.

Die Liste ist eng und namentlich. Ein Muster (`galerie*`) stünde dort nicht:
Es träfe eines Tages ein Addon, an das niemand gedacht hat.

## E-Mails versenden (`App\Service\Mailer`)

Ein Addon verschickt Mail über den Mailer des Kerns: `send()` für eigene
Texte, die fertigen `send…()`-Methoden für die Mails des Kerns (etwa
`sendWelcomeEmail()` für Zugangsdaten). Der Mailer erzwingt TLS, prüft das
Zertifikat und schreibt jede Mail ins Protokoll — ohne Adresse und ohne
Betreff.

**Mehrere Mails in einem Vorgang gehören in eine Sitzung.** Jede einzelne
Mail baut sonst ihre eigene Verbindung auf: TCP, STARTTLS mit vollem
Handshake, Anmeldung, Abbau. Bei hundert Empfängern sind das hundert
Verbindungen in einer Anfrage — rund eine Minute gegen einen entfernten
Server, und viele Anbieter begrenzen Verbindungen je Minute weit darunter.

```php
use App\Service\Mailer;

$mailer = new Mailer();
$gescheitert = $mailer->inEinerSitzung(function (Mailer $m) use ($konten): array {
    $gescheitert = [];
    foreach ($konten as $konto) {
        if (!$m->sendWelcomeEmail($konto['email'], $konto['name'], $konto['passwort'])) {
            $gescheitert[] = $konto['name'];
        }
    }
    return $gescheitert;
});
```

In der Klammer bleibt die Verbindung offen; jede Mail liefert wie gewohnt
`true` oder `false`. Lehnt der Server eine einzelne Mail ab, geht es mit der
nächsten über dieselbe Verbindung weiter. Scheitert der Verbindungsaufbau
zweimal hintereinander, schlagen die übrigen Mails der Sitzung sofort fehl,
statt je 15 Sekunden auf einen Server zu warten, der nicht antwortet —
melden Sie dem Benutzer, welche Mails fehlen.

`inEinerSitzung()` gibt es seit der Fassung nach v0.9.0. Ein Addon, das auch
auf einem älteren Kern laufen soll, fragt mit
`method_exists($mailer, 'inEinerSitzung')` nach und verschickt sonst wie
bisher.

## Protokollieren (#352)

**Jede schreibende Aktion eines Addons gehört ins Protokoll.** Das ist keine
Empfehlung: Bei einer Codeprüfung im August 2026 schrieben acht Addons Daten,
drei protokollierten (Addons#134). Das Löschen eines Gesundheitsdokuments —
der heikelste Bestand im ganzen Verzeichnis — lief spurlos.

Der Weg dorthin ist einer:

```php
use App\Plugin\PluginAudit;

PluginAudit::log(
    'gesundheitstests',        // der eigene Slug
    'Dokument gelöscht',       // was getan wurde, aus Sicht eines Menschen
    'Pferd #42',               // worauf es sich bezieht
    'Röntgenbefund 2024'       // optional: weitere Angaben
);
```

`App\Service\AuditLogger::log()` gibt es weiterhin und der Kern benutzt es —
für Addons ist `PluginAudit::log()` der richtige Aufruf, weil er drei
Entscheidungen abnimmt, die niemand anders treffen sollte:

* **Die Kategorie ist der Slug.** Der Filter unter `/admin/audit-log` speist
  sich aus `SELECT DISTINCT category`. Schreibt jedes Addon unter seinem Slug,
  wird „zeig mir alles, was die Gesundheitstests getan haben" zu einer Auswahl
  im Aufklappmenü statt einer Volltextsuche.
* **Der Slug wird geprüft.** Ein Addon kann nicht unter dem Namen eines
  anderen protokollieren — ein Protokoll, in dem ein Eintrag über seinen
  Urheber lügen kann, ist als Nachweis wertlos. Ein unbekannter Slug landet
  unter `plugin:unbekannt`, mit dem behaupteten Namen in den Details. Der
  Eintrag wird **nicht** verworfen: falsch einsortiert ist besser als weg.
* **Der Bezug ist ein eigenes Argument.** „Dokument gelöscht" sagt hinterher
  niemandem etwas. Man muss nicht daran denken, den Bezug mitzugeben — man
  wird danach gefragt.

### Was protokolliert wird

Alles, was Daten **verändert**: anlegen, ändern, löschen, veröffentlichen,
depublizieren, importieren, exportieren, versenden. Lesende Zugriffe nicht —
sonst ersäuft das Protokoll und niemand sieht mehr hinein.

### Was nicht hineingehört

**Personenbezogene Inhalte.** Die Tabelle `audit_logs` wird dauerhaft
gespeichert und von keiner Löschfrist erfasst. Eine E-Mail-Adresse, die dort
landet, überlebt jede DSGVO-Löschung des zugehörigen Kontakts — und macht die
Löschung damit unvollständig, ohne dass es jemand merkt.

Die **Kennung** eines Datensatzes ist in Ordnung („Kontakt #7"), der Name
eines Kontakts nicht — und der Inhalt eines Kontaktfelds erst recht nicht.
Seit Audit N45 schreibt auch der Kern bei Kontakten nur noch Kennungen; über
„Anonymisierte Person (#7)“ ließe sich ein anonymisierter Datensatz sonst
anhand älterer Einträge wieder zuordnen.

**Die eine Ausnahme vom Append-only-Prinzip.** Beim DSGVO-Anonymisieren oder
-Löschen eines Kontakts ersetzt der Kern in den Einträgen, die über ihre
Kennung am Kontakt hängen (`Kontakt ID 7: …`, Merge-Einträge, alte
`Person ID`/`Deckstation ID`-Formate, Dubletten-Notizen), den Namensteil
durch `[DSGVO entfernt]`. Einträge von Addons fasst er dabei **nicht** an —
wer trotzdem Namen protokolliert, bleibt damit hinter einer Löschung zurück.

### Personenbezogene Daten an Kontakten

Führt ein Addon eigene Daten zu einem Kontakt, gilt:

- **Endgültiges Löschen:** Tabellen mit Fremdschlüssel `ON DELETE CASCADE`
  auf `contacts` räumen sich selbst. Alles ohne Fremdschlüssel räumt
  `contact.erased` ab (Anlass `dsgvo` oder `papierkorb`).
- **Anonymisieren:** Der Datensatz bleibt, **kein CASCADE greift**.
  `contact.anonymized` ist die einzige Gelegenheit, Status, Zuordnungen zu
  Fremdsystemen oder Freitext zu diesem Menschen zu entfernen.
- **Papierkorb:** `contact.deleted` meldet nur das Verschieben — die Daten
  gehören dort stillgelegt, nicht gelöscht; der Kontakt kann zurückkommen.

### Fehler stören den Ablauf nicht

`AuditLogger::log()` fängt jeden Fehler ab und schreibt ihn nach
`storage/logs/audit_errors.log`. Ein Protokoll, das den Speichervorgang
scheitern lässt, den es protokollieren soll, wäre schlimmer als keines. Umgekehrt
heißt das: Ein fehlender Eintrag fällt nicht von selbst auf. Wer eine
Protokollierung einbaut, schreibt einen Test dazu — und prüft ihn einmal
**ohne** den Aufruf gegen, sonst weiß er nicht, ob der Test überhaupt etwas
festhält.
