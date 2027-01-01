<?php
// src/Plugin/PluginManager.php

namespace App\Plugin;

use App\Database;
use App\Permission\PermissionRegistry;
use App\Service\AuditLogger;
use PDO;

/**
 * Class PluginManager
 *
 * Kern des Plugin-/Erweiterungssystems (#56). Scannt das (bewusst nicht
 * versionierte, siehe .gitignore) Verzeichnis `plugins/` nach Manifesten,
 * prüft Kompatibilität und lädt ausschließlich Plugins, die ein
 * Administrator zuvor über /admin/plugins aktiviert hat.
 *
 * Sicherheits-Leitplanken (siehe auch docs/plugin-development.md):
 * - Plugins werden NIE automatisch aktiviert; das Aktivieren ist eine
 *   bewusste Admin-Entscheidung (Tabelle `plugins`, siehe Database.php).
 * - Zusätzliche Routen eines Plugins werden zwingend unter `/plugin/<slug>/...`
 *   registriert - der Präfix wird vom PluginManager selbst vorangestellt,
 *   ein Plugin kann daher nie eine Kern-Route überschreiben oder sich als
 *   Kernfunktionalität ausgeben.
 * - Adressen eines Plugins in der JSON-API liegen ebenso zwingend unter
 *   `/api/v1/addons/<slug>/...`; Schlüssel und Recht prüft der Kern vor dem
 *   Aufruf (siehe App\Api\AddonApi).
 * - CSRF-Prüfung und `checkAuth()`/`requireAdmin()` bleiben zentral in
 *   Router/BaseController verankert; ein Plugin-Hook läuft immer erst NACH
 *   diesen Prüfungen (siehe Aufrufstellen in den Controllern), kann sie also
 *   nicht umgehen.
 * - Ein fehlerhaftes Plugin kann die eigene Registrierung (Laden der Datei,
 *   `register()`/`routes()`/`permissions()`) zum Scheitern bringen, ohne den
 *   Bootstrap der gesamten Anwendung zu blockieren (try/catch, Protokollierung
 *   im Audit-Log). Für die laufende Anfrage-Bearbeitung siehe HookManager.
 * - Über die optionale `permissions()`-Methode kann ein Plugin eigene
 *   Aktionen im Gruppen-/Berechtigungssystem (#66) registrieren - entweder
 *   neue Aktionen an bestehenden Kern-Modulen (z. B. eine "Exportieren"-
 *   Berechtigung für `horses`) oder komplett eigene Module. Siehe
 *   App\Permission\PermissionRegistry::registerAction() für die dortige
 *   "wer zuerst registriert, gewinnt"-Leitplanke gegen Überschreiben
 *   bestehender Berechtigungen.
 * - Ein optionales `lang/<locale>.php`-Verzeichnis im Plugin-Ordner wird
 *   automatisch als eigene Übersetzungs-Domain (Plugin-Slug) bei
 *   App\I18n\Translator registriert (#48) - reine Konvention wie beim
 *   Default-Entry `Plugin.php`, keine Manifest-Deklaration nötig.
 * - Eindeutige Kennung pro Plugin-**Version**: Bei Aktivierung wird die
 *   Manifest-Version zusammen mit einem SHA-256-Fingerabdruck über den
 *   gesamten Plugin-Ordner in der Tabelle `plugins` gespeichert
 *   (`installed_version`/`content_hash`). Der Verzeichnisname/Slug allein
 *   ist damit keine ausreichende Identität mehr, um eine einmal erteilte
 *   Freigabe zu behalten:
 *   - Hebt das Manifest beim nächsten Request eine NEUE Versionsnummer
 *     aus (normales Plugin-Update), wird das NUR DANN automatisch
 *     akzeptiert, wenn die gespeicherte Herkunft (`plugins.source`) auf
 *     einen unveränderlichen Release-Tag zeigt (`owner/repo@vX.Y.z`, siehe
 *     isReleaseTagSource()) - also der über Store/AddonUpdateService aus
 *     einem Release eingespielte Normalfall (#212). Manuell kopierte oder
 *     aus einem Branch-Stand installierte Plugins werden bei einem
 *     Versionswechsel dagegen fail-closed NICHT geladen, bis ein Admin die
 *     neue Version über /admin/plugins ausdrücklich freigibt - sonst wäre
 *     "Versionsnummer im Manifest erhöhen" ein trivialer Umweg um die
 *     gesamte Fingerabdruck-Kette.
 *   - Bleibt die Versionsnummer GLEICH, weicht aber der Fingerabdruck vom
 *     zuletzt freigegebenen ab (Code wurde ausgetauscht, ohne die Version
 *     zu erhöhen - untypisch für ein reguläres Update), wird das Plugin
 *     NICHT geladen, bis ein Admin es über /admin/plugins erneut freigibt.
 *   Siehe computeFingerprint()/needsReapproval().
 * - Performance des Fingerabdrucks (#224): Der SHA-256 über alle Dateien wird
 *   nicht mehr bei jedem Request für jedes Plugin berechnet, sondern lazy
 *   (fingerprintOf()) und nur, wenn der billige Verzeichnis-Stempel
 *   (computeDirStamp(): max(filemtime), Dateianzahl, Gesamtgröße - reine
 *   stat()-Aufrufe) vom bei der Freigabe gespeicherten `plugins.dir_stamp`
 *   abweicht. Der Stempel ist ausschließlich eine Abkürzung für den Fall
 *   "nachweislich nichts angefasst": Jede Abweichung - auch eine fehlende
 *   Bestandszeile ohne Stempel - führt unverändert zum vollen
 *   Hash-Vergleich, die Fail-Closed-Garantien bleiben vollständig bestehen.
 * - Installations-Hook (Addons#75): Definiert ein Plugin eine öffentliche
 *   install()-Methode, ruft setEnabled(..., true) sie bei jeder
 *   (Re-)Aktivierung auf. Nach einem Update läuft sie im ERSTEN Request,
 *   der die neue Version lädt und über acceptPluginUpdate() übernimmt - vor
 *   register() und genau einmal (bedingtes UPDATE als Claim, Audit M35).
 *   Früher rief der AddonUpdateService sie im Update-Request selbst auf; dort
 *   war aber noch die ALTE Klasse geladen, und require_once lud die neue
 *   nicht nach. install() ist der Ort für DDL/Migrationen eines Plugins
 *   (idempotent, z. B. CREATE TABLE IF NOT EXISTS) - register() läuft bei
 *   JEDEM Request und soll kein DDL mehr ausführen (siehe
 *   docs/plugin-development.md).
 * - Deinstallations-Hook (#338, Audit N15): uninstall() eines Addons läuft
 *   nur, wenn sein Code freigegeben und unverändert ist - siehe
 *   uninstallHookPruefung(). Deinstallieren entfernt außerdem den Addon-Code
 *   und die plugins-Zeile (Audit N62), siehe uninstall().
 * - Nicht-destruktive Fail-Closed-Garantie: Wird ein Plugin als "muss erneut
 *   freigegeben werden" markiert (needsReapproval()), wird dafür NIE die
 *   Freigabe-Baseline der `plugins`-Zeile (enabled, installed_version,
 *   content_hash, dir_stamp, source) verändert oder die Zeile gelöscht - nur
 *   die Laufzeit-Markierung "für diesen Request nicht laden" gesetzt und der
 *   Wartevermerk `pending_reason`/`pending_marker` geschrieben (Audit N63).
 *   Der Vermerk sorgt dafür, dass der Übergang in den Wartezustand genau
 *   einmal je beobachtetem Stand protokolliert wird und der SHA-256 bei
 *   unverändertem Verzeichnis-Stempel entfällt; er wird beim ersten
 *   erfolgreichen Laden wieder gelöscht. Selbst ein Bug in der
 *   Fingerabdruck-/Versionsprüfung kann daher höchstens fälschlich diese
 *   Markierung auslösen, aber nie die bisherige Aktivierung, Konfiguration
 *   oder zugewiesene Berechtigungen (Tabelle `group_permissions`, unabhängig
 *   vom Plugin-Aktivierungsstatus) zerstören. Die Wiederherstellung ist immer
 *   ein einzelner Klick auf "Mit bisherigem Status erneut freigeben" unter
 *   /admin/plugins (ruft lediglich erneut setEnabled() auf).
 */
final class PluginManager {

    private static ?PluginManager $instance = null;

    private HookManager $hooks;

    /** @var array<string, array{slug:string, dir:string, manifest:array, error:?string, compatible:bool, incompatible_reason:?string, fingerprint:?string, dir_stamp:?string}> */
    private array $discovered = [];

    /** @var array<int, string> */
    private array $enabledSlugs = [];

    /** @var array<string, string|null> slug => zuletzt freigegebene Manifest-Version */
    private array $approvedVersions = [];

    /** @var array<string, string|null> slug => zuletzt freigegebener content_hash */
    private array $approvedHashes = [];

    /** @var array<string, string|null> slug => bei der Freigabe gespeicherter Verzeichnis-Stempel (plugins.dir_stamp, #224) */
    private array $approvedDirStamps = [];

    /** @var array<string, string|null> slug => Herkunft (plugins.source, z. B. 'owner/repo@v1.2.3'; null = manuell kopiert) */
    private array $sources = [];

    /** @var array<string, bool> slug => true, wenn der aktuelle Code vom freigegebenen Fingerabdruck abweicht */
    private array $needsReapproval = [];

    /** Wartegrund in plugins.pending_reason: gleiche Version, abweichender Code (Audit N63). */
    private const WARTET_CODE = 'code_geaendert';

    /** Wartegrund in plugins.pending_reason: Versionswechsel ohne Release-Herkunft (Audit N63). */
    private const WARTET_VERSION = 'version_ohne_release';

    /**
     * slug => zuletzt vermerkte Wartemarke (plugins.pending_marker, Audit N63),
     * null ohne Vermerk. Gleicht die aktuelle Marke der vermerkten, wurde
     * dieser Stand schon protokolliert (und im Code-Zweig schon per SHA-256
     * als abweichend erkannt).
     *
     * @var array<string, string|null>
     */
    private array $pendingMarkers = [];

    /**
     * slug => true, wenn das Addon in DIESEM Request die Ladeprüfung von
     * loadEnabledPlugins() bestanden hat (Audit N15). Reine Laufzeit-Markierung:
     * Grundlage von uninstallHookPruefung() für aktivierte Addons - ihr Code
     * lief in diesem Request ohnehin.
     *
     * @var array<string, bool>
     */
    private array $vertrauensgeprueft = [];

    /**
     * slug => Verzeichnis-Stempel, mit dem das Addon in diesem Request geladen
     * wurde (Audit M35). runInstallHook() vergleicht ihn mit dem aktuellen
     * Stempel: Wurde der Code im selben Request ersetzt, ist noch die alte
     * Klasse geladen, und install() würde den falschen Stand ausführen.
     *
     * @var array<string, string|null>
     */
    private array $geladeneStempel = [];

    /** @var array<int, array{method:string, path:string, callback:mixed, slug:string}> */
    private array $pluginRoutes = [];

    /** @var array<string, array{slug:string, dir:string, path:string, permission:array{0:string, 1:string}, callback:array{0:class-string<\App\Controllers\JsonApiController>, 1:string}}> */
    private array $apiRoutes = [];

    private bool $booted = false;

    private function __construct() {
        $this->hooks = new HookManager();
    }

    private function __clone() {}

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getHooks(): HookManager {
        return $this->hooks;
    }

    /**
     * Führt den vollständigen Scan- und Ladevorgang aus. Wird einmal pro
     * Request im Bootstrap (public/index.php) aufgerufen, vor der Routen-
     * Registrierung, damit Hooks/Plugin-Routen für den restlichen Request
     * zur Verfügung stehen.
     */
    public function boot(): void {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        $this->discoverPlugins();
        $this->loadEnabledStates();
        $this->loadEnabledPlugins();

        // Ab hier steht der vollstaendige Sprachbestand fest (#378). Erst
        // jetzt darf Translator eine Session-Sprachwahl als "deaktiviert"
        // verwerfen - vorher weiss er von den Sprach-Addons (#344) nichts,
        // und ein Weg, der diesen Bootstrap ueberspringt, haette jede
        // Addon-Sprache aus der Sitzung geloescht.
        \App\I18n\Translator::bestandIstVollstaendig();
    }

    private function pluginsDir(): string {
        return __DIR__ . '/../../plugins';
    }

    /**
     * Liest alle plugins/<slug>/plugin.json Manifeste ein und validiert sie,
     * unabhängig vom Aktivierungsstatus - Grundlage für die Admin-Übersicht.
     */
    private function discoverPlugins(): void {
        $dir = $this->pluginsDir();
        if (!is_dir($dir)) {
            return;
        }

        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitkeep') {
                continue;
            }

            $pluginDir = $dir . '/' . $entry;
            if (!is_dir($pluginDir)) {
                continue;
            }

            $manifestFile = $pluginDir . '/plugin.json';
            if (!file_exists($manifestFile)) {
                continue;
            }

            $raw = file_get_contents($manifestFile);
            $manifest = $raw !== false ? json_decode($raw, true) : null;
            $error = $this->validateManifest($manifest, $entry);

            $incompatibleReason = $error === null
                ? self::incompatibilityReason(is_array($manifest) ? $manifest : [], defined('CORE_VERSION') ? CORE_VERSION : '')
                : null;

            $this->discovered[$entry] = [
                'slug' => $entry,
                'dir' => $pluginDir,
                // Validierung und Kompatibilität laufen oben auf dem ROHEN
                // Manifest; gespeichert wird ein für die Anzeige normalisiertes
                // (Audit N84) - alle Anzeigestellen lesen von hier.
                'manifest' => is_array($manifest) ? self::anzeigeFelderNormalisieren($manifest) : [],
                'error' => $error,
                'compatible' => $error === null && $incompatibleReason === null,
                // Warum das Plugin nicht zur laufenden Kern-Version passt (#197):
                // Der Skip in loadEnabledPlugins() war bisher stumm - die
                // Begründung macht ihn in Admin-Übersichten erklärbar.
                'incompatible_reason' => $incompatibleReason,
                // Inhalts-Fingerabdruck und Verzeichnis-Stempel werden LAZY über
                // fingerprintOf()/dirStampOf() berechnet und hier memoisiert (#224):
                // discoverPlugins() läuft im Bootstrap JEDES Requests auch für
                // deaktivierte Plugins - der SHA-256 über sämtliche Dateien aller
                // Plugins wäre an dieser Stelle reiner Overhead (gemessen 15-40 ms
                // pro Request auf Netzwerk-Storage).
                'fingerprint' => null,
                'dir_stamp' => null,
            ];
        }

        ksort($this->discovered);
    }

    /** Manifestfelder, die als Text angezeigt werden (Audit N84). */
    private const ANZEIGE_TEXTFELDER = ['name', 'description', 'author', 'version', 'core_compatibility', 'core_supported_max'];

    /** Manifestfelder, die als Liste von Texten angezeigt werden (Audit N84). */
    private const ANZEIGE_LISTENFELDER = ['hooks', 'permissions'];

    /**
     * Normalisiert die Anzeigefelder eines Manifests (Audit N84): Ein
     * Textfeld, das gesetzt, aber kein String ist, wird entfernt; ein
     * Listenfeld, das kein Array ist, ebenso, sonst bleiben nur seine
     * String-Einträge. Semantische Felder (slug, entry, owns, routes …)
     * bleiben unverändert. Ohne diese Normalisierung warf z. B. ein
     * `"description": {"de": …}` in htmlspecialchars() einen TypeError und
     * legte /admin/plugins mit HTTP 500 lahm.
     *
     * @param array<mixed> $manifest
     * @return array<mixed>
     */
    private static function anzeigeFelderNormalisieren(array $manifest): array {
        foreach (self::ANZEIGE_TEXTFELDER as $feld) {
            if (array_key_exists($feld, $manifest) && $manifest[$feld] !== null && !is_string($manifest[$feld])) {
                unset($manifest[$feld]);
            }
        }
        foreach (self::ANZEIGE_LISTENFELDER as $feld) {
            if (!array_key_exists($feld, $manifest) || $manifest[$feld] === null) {
                continue;
            }
            if (!is_array($manifest[$feld])) {
                unset($manifest[$feld]);
                continue;
            }
            $manifest[$feld] = array_values(array_filter($manifest[$feld], 'is_string'));
        }
        return $manifest;
    }

    /**
     * Berechnet einen SHA-256-Fingerabdruck über den gesamten Inhalt eines
     * Plugin-Verzeichnisses (alle Dateien rekursiv, Pfad + Inhalt), unabhängig von
     * Dateisystem-Metadaten wie Zeitstempeln - identischer Code liefert immer
     * denselben Fingerabdruck, jede inhaltliche Änderung einen anderen. Dient als
     * eindeutige Kennung der freigegebenen Plugin-Version (siehe Klassen-PHPDoc).
     */
    private function computeFingerprint(string $dir): string {
        $files = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $relativePath = substr($file->getPathname(), strlen($dir) + 1);
                $fileHash = hash_file('sha256', $file->getPathname());
                if ($fileHash !== false) {
                    $files[$relativePath] = $fileHash;
                }
            }
        } catch (\Throwable $e) {
            // Verzeichnis nicht lesbar o. Ä. - liefert unten einen Fingerabdruck über eine
            // leere Dateiliste, was beim Vergleich zuverlässig als "abweichend" auffällt.
        }

        ksort($files);
        $summary = '';
        foreach ($files as $relativePath => $fileHash) {
            $summary .= $relativePath . ':' . $fileHash . "\n";
        }

        return hash('sha256', $summary);
    }

    /**
     * Liefert den SHA-256-Fingerabdruck eines entdeckten Plugins - lazy und pro
     * Request memoisiert (#224). Berechnet wird erst (und nur), wenn eine Stelle
     * ihn wirklich braucht: loadEnabledPlugins() bei abweichendem
     * Verzeichnis-Stempel bzw. bei einem Versionswechsel und setEnabled() bei
     * der Freigabe. Für Plugins mit Manifest-Fehler bleibt er wie bisher null -
     * sie werden ohnehin nie geladen (Verhalten identisch zur früheren eager
     * Berechnung in discoverPlugins()).
     */
    private function fingerprintOf(string $slug): ?string {
        $info = $this->discovered[$slug] ?? null;
        if ($info === null || $info['error'] !== null) {
            return null;
        }
        if ($info['fingerprint'] === null) {
            $this->discovered[$slug]['fingerprint'] = $this->computeFingerprint($info['dir']);
        }
        return $this->discovered[$slug]['fingerprint'];
    }

    /**
     * Liefert den billigen Verzeichnis-Stempel eines entdeckten Plugins - lazy
     * und pro Request memoisiert, analog zu fingerprintOf() (#224). Auch der
     * Stempel wird nur für Plugins berechnet, die ihn brauchen (aktivierte bzw.
     * gerade freizugebende) - deaktivierte Plugins kosten damit im Bootstrap
     * gar keine Dateisystem-Zugriffe über den Manifest-Read hinaus.
     */
    /**
     * Kosten je geprüfter Datei, aus der Messung zu #400 (Mikrosekunden).
     *
     * Die Messung ergab 4,1-5,3 us je VERZEICHNISEINTRAG (Verzeichnisse plus
     * Dateien) - sauber linear ueber fuenf Punkte von 81 bis 10.980
     * Eintraegen. Gezaehlt werden hier aber nur DATEIEN: Der Iterator liefert
     * im Standardmodus keine Verzeichnisse, und ihn dafuer umzustellen hiesse,
     * einen Sicherheitspfad fuer eine Anzeige anzufassen.
     *
     * Umgerechnet auf Dateien ergibt dieselbe Messung 4,1-7,8 us, je nachdem
     * wie tief ein Addon verschachtelt ist. Genommen wird der HOECHSTE Wert:
     * Die Schaetzung soll eher zu hoch als zu niedrig liegen, denn sie
     * steuert eine Warnung - und eine, die zu spaet kommt, ist wertlos.
     */
    private const STEMPEL_MIKROSEKUNDEN_JE_DATEI = 7.8;

    /**
     * Ab so vielen geprüften Dateien wird im Adminbereich gewarnt.
     *
     * 600 Dateien sind nach dem Modell rund 4,7 ms - etwa die Haelfte einer
     * warmen Seitenanfrage von 9,5 ms. Die Zahl ist gerundet und bewusst
     * nicht feiner: Sie ist eine Aufmerksamkeitsschwelle, keine Messgrenze.
     *
     * Zum Vergleich: Eine Instanz mit 20 Addons liegt heute bei 60 Dateien,
     * das gesamte Addons-Repo mit 36 Addons bei 126. Die Warnung erscheint
     * also erst beim Fuenffachen des heutigen Gesamtbestands - sonst wuerde
     * sie zum Rauschen, und niemand liest sie, wenn sie einmal zaehlt.
     */
    private const STEMPEL_WARNSCHWELLE = 600;

    /** In diesem Request vom Stempel-Lauf geprüfte Dateien (#400). */
    private static int $stempelDateien = 0;

    private function dirStampOf(string $slug): ?string {
        $info = $this->discovered[$slug] ?? null;
        if ($info === null || $info['error'] !== null) {
            return null;
        }
        if ($info['dir_stamp'] === null) {
            $this->discovered[$slug]['dir_stamp'] = $this->computeDirStamp($info['dir']);
        }
        return $this->discovered[$slug]['dir_stamp'];
    }

    /**
     * Billiger Verzeichnis-Stempel als Vorfilter für den SHA-256-Fingerabdruck
     * (#224): "max(filemtime):Dateianzahl:Summe(filesize)" über alle Dateien
     * rekursiv - reine stat()-Aufrufe, kein Öffnen/Lesen/Hashen von Inhalten.
     *
     * Sicherheits-Einordnung: Der Stempel ist ausschließlich eine Abkürzung für
     * "nachweislich nichts angefasst". Nur ein EXAKT übereinstimmender Stempel
     * erspart den vollen Hash; jede Abweichung (andere mtime, andere Anzahl,
     * andere Gesamtgröße, fehlender Bestandswert) führt unverändert zum
     * SHA-256-Vergleich. Ein Angreifer, der mtimes zurückdatieren und die
     * Gesamtgröße konstant halten kann, hat bereits Schreibzugriff auf plugins/
     * und könnte damit ohnehin beliebigen Code direkt einspielen - die
     * Fingerabdruck-Kette schützt vor unbemerkt ausgetauschten Ständen, nicht
     * vor einem kompromittierten Dateisystem (siehe docs/plugin-development.md,
     * "Sicherheitsgrenzen").
     */
    private function computeDirStamp(string $dir, bool $zaehlen = true): string {
        $maxMtime = 0;
        $count = 0;
        $bytes = 0;

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $maxMtime = max($maxMtime, (int)$file->getMTime());
                $count++;
                $bytes += (int)$file->getSize();
            }
        } catch (\Throwable $e) {
            // Verzeichnis nicht lesbar o. Ä. - der Stempel über die bis dahin
            // erfasste (ggf. leere) Liste weicht beim Vergleich zuverlässig ab
            // und erzwingt den vollen Hash-Vergleich (fail-closed).
        }

        // $zaehlen = false: Kontrolllauf außerhalb der Ladeprüfung (etwa in
        // runInstallHook()) - er soll die Anzeige aus #400 nicht verfälschen.
        if ($zaehlen) {
            self::$stempelDateien += $count;
        }

        return $maxMtime . ':' . $count . ':' . $bytes;
    }

    /**
     * Wie viele Dateien der Stempel-Lauf in diesem Request geprüft hat (#400).
     *
     * Wird in computeDirStamp() mitgezaehlt, kostet also nichts extra - und
     * zaehlt nur, was WIRKLICH gelaufen ist. Ein deaktiviertes Addon oder
     * eines, dessen Stempel schon memoisiert war, taucht hier nicht auf; eine
     * eigene Zaehlschleife wuerde genau das falsch machen und die Anzeige
     * pessimistischer aussehen lassen als die Wirklichkeit.
     */
    public static function stempelDateien(): int {
        return self::$stempelDateien;
    }

    /**
     * Geschaetzte Dauer des Stempel-Laufs in Millisekunden.
     *
     * Das Modell stammt aus einer Messung (#400, PHP 8.5.4, warmer
     * Dentry-Cache, Median aus 200 Laeufen) - siehe
     * STEMPEL_MIKROSEKUNDEN_JE_DATEI fuer Herkunft und Umrechnung.
     *
     * Der Wert ist eine UNTERGRENZE. Er gilt bei warmem Cache auf lokaler
     * SSD; auf Shared Hosting mit Netzspeicher oder unter Cache-Druck ist ein
     * stat() um Groessenordnungen teurer. Die Anzeige sagt das dazu.
     */
    public static function stempelDauerMs(): float {
        return self::$stempelDateien * self::STEMPEL_MIKROSEKUNDEN_JE_DATEI / 1000;
    }

    /**
     * Ist der Stempel-Lauf so teuer geworden, dass er auffaellt?
     *
     * WARUM ES DIESE GRENZE GIBT UND NICHT EINEN ZWISCHENSPEICHER (#400).
     * Der Stempel laeuft bei JEDER Anfrage ueber jede Datei jedes aktivierten
     * Addons - das ist die Manipulationserkennung aus #224, und die Frequenz
     * ist der Grund, warum sie traegt: Ein Zwischenspeicher oder ein
     * Pruefintervall schafft ein Fenster, in dem eine geaenderte Datei als
     * freigegeben gilt.
     *
     * Gemessen kostet der Lauf heute 0,38 ms auf einer Instanz mit 20 Addons
     * (60 Dateien) - rund 4 % einer warmen Seitenanfrage von 9,5 ms. Dafuer
     * die Erkennung zu schwaechen waere ein schlechtes Geschaeft.
     *
     * Untersucht und VERWORFEN wurde auch der naheliegende Verdacht, der
     * Aufwand stecke im SPL-Iterator: Eine Fassung mit scandir+lstat, die
     * beweisbar byte-identische Stempel liefert, bringt 1,02x bis 1,17x - und
     * der Gewinn schrumpft mit wachsender Dateizahl gegen null. Die Kosten
     * sind die Syscalls, nicht der Iterator. Es gibt hier keinen kostenlosen
     * Sieg.
     *
     * Bleibt also: nichts tun, aber nicht blind bleiben. Ab dieser Grenze
     * kostet der Lauf mehr als etwa die Haelfte einer Seitenanfrage, und das
     * gehoert im Adminbereich gesagt - bevor es jemandem als "die Seite ist
     * langsam geworden" auffaellt und niemand weiss, woher es kommt.
     */
    public static function stempelIstTeuer(): bool {
        return self::$stempelDateien >= self::STEMPEL_WARNSCHWELLE;
    }

    /** Nur fuer Tests: den Zaehler zuruecksetzen. */
    public static function stempelZaehlerZuruecksetzen(): void {
        self::$stempelDateien = 0;
    }

    /**
     * True, wenn eine gespeicherte Plugin-Herkunft (plugins.source) auf einen
     * unveränderlichen Release-Tag zeigt: 'owner/repo@vX.Y.z'. Nur solche
     * Stände dürfen einen Versionswechsel automatisch akzeptiert bekommen
     * (#212) - Branch-Refs ('owner/repo@main'), Herkunft ohne Ref
     * ('owner/repo' = Default-Branch-HEAD) und manuell kopierte Plugins
     * (source NULL) sind mutabel bzw. unbelegt und brauchen die
     * Admin-Freigabe. Public static, damit AddonUpdateService und Tests
     * dieselbe Definition verwenden können.
     */
    public static function isReleaseTagSource(?string $source): bool {
        return is_string($source)
            && preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]*/[A-Za-z0-9][A-Za-z0-9._-]*@v\d+\.\d+\.\d+$#', $source) === 1;
    }

    /**
     * @return string|null Fehlermeldung, oder null wenn das Manifest gültig ist.
     */
    private function validateManifest(mixed $manifest, string $dirSlug): ?string {
        if (!is_array($manifest)) {
            return 'plugin.json ist kein gültiges JSON-Objekt.';
        }

        foreach (['slug', 'name', 'version', 'core_compatibility'] as $field) {
            if (empty($manifest[$field]) || !is_string($manifest[$field])) {
                return "Pflichtfeld '{$field}' fehlt oder ist ungültig im Manifest.";
            }
        }

        // Pflicht-Obergrenze der unterstützten Kern-Version (#197, Stufe 2):
        // Jedes Addon muss die höchste bekannte unterstützte Kern-Linie
        // ausweisen - fehlt die Angabe, wird das Manifest abgewiesen
        // (Installation und Laden verweigert, fail-closed; sichtbar mit
        // Begründung in /admin/plugins und auf der Update-Seite).
        if (empty($manifest['core_supported_max'])
            || !is_string($manifest['core_supported_max'])
            || !preg_match('/^\d+\.\d+$/', $manifest['core_supported_max'])) {
            return "Pflichtfeld 'core_supported_max' fehlt oder ist keine Major.Minor-Angabe wie \"0.4\" (höchste unterstützte Kern-Linie, siehe docs/plugin-development.md).";
        }

        // Anzeigefelder müssen Text sein, wenn sie gesetzt sind (Audit N84,
        // Entscheidung D31: ablehnen UND in discoverPlugins() normalisieren).
        foreach (['description', 'author'] as $field) {
            if (isset($manifest[$field]) && !is_string($manifest[$field])) {
                return "Feld '{$field}' muss Text (String) sein (siehe docs/plugin-development.md, Manifest).";
            }
        }

        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $dirSlug)) {
            return "Ungültiger Plugin-Verzeichnisname '{$dirSlug}' (erlaubt: Kleinbuchstaben, Ziffern, Bindestrich).";
        }

        // Manifest-Slug muss dem Verzeichnisnamen entsprechen - verhindert, dass sich
        // ein Plugin unter einem anderen als seinem tatsächlichen Verzeichnisnamen
        // ausgibt (relevant u. a. für die Zuordnung in der `plugins`-Aktivierungstabelle).
        if ($manifest['slug'] !== $dirSlug) {
            return "Manifest-Slug '{$manifest['slug']}' stimmt nicht mit dem Verzeichnisnamen '{$dirSlug}' überein.";
        }

        return null;
    }

    /**
     * Prüft eine Kompatibilitäts-Angabe wie ">=0.1.0-beta.1" gegen eine
     * konkrete Kern-Version. Bewusst genau EIN Operator + eine Version -
     * Bereichs-Syntax wäre fail-closed inkompatibel (#197 dokumentiert das;
     * die Obergrenze ist deshalb das eigene Feld core_supported_max).
     */
    public static function constraintSatisfied(string $constraint, string $coreVersion): bool {
        $constraint = trim($constraint);
        if ($constraint === '' || $coreVersion === '') {
            return false;
        }

        if (!preg_match('/^(>=|<=|>|<|=)?\s*([0-9][0-9A-Za-z.\-]*)$/', $constraint, $m)) {
            return false;
        }

        $operator = $m[1] !== '' ? $m[1] : '=';
        $required = $m[2];

        return version_compare($coreVersion, $required, $operator);
    }

    /**
     * Passt das Manifest zu der gegebenen Kern-Version? Prüft die Untergrenze
     * (core_compatibility, Ein-Operator-Format) und - falls deklariert - die
     * Obergrenze core_supported_max ("X.Y": höchste unterstützte
     * Major.Minor-Linie des Kerns). Parametrisiert, damit die Update-Seite
     * gegen die ZIELversion eines anstehenden Kern-Updates prüfen kann,
     * nicht nur gegen die laufende (#197).
     */
    public static function manifestSupports(array $manifest, string $coreVersion): bool {
        return self::incompatibilityReason($manifest, $coreVersion) === null;
    }

    /**
     * Wie manifestSupports(), liefert aber die Begründung der Ablehnung -
     * für Admin-Übersichten und die Warnungen vor einem Kern-Update.
     *
     * @return string|null null = kompatibel
     */
    public static function incompatibilityReason(array $manifest, string $coreVersion): ?string {
        if ($coreVersion === '') {
            return 'Kern-Version unbekannt (CORE_VERSION nicht definiert).';
        }

        $constraint = (string)($manifest['core_compatibility'] ?? '');
        if (!self::constraintSatisfied($constraint, $coreVersion)) {
            return "benötigt Kern {$constraint}, geprüft gegen {$coreVersion}";
        }

        $max = $manifest['core_supported_max'] ?? null;
        if (is_string($max) && preg_match('/^(\d+)\.(\d+)$/', $max, $m)) {
            $parts = explode('.', $coreVersion);
            $coreMajor = (int)($parts[0] ?? 0);
            $coreMinor = (int)($parts[1] ?? 0);
            $maxMajor = (int)$m[1];
            $maxMinor = (int)$m[2];
            if ($coreMajor > $maxMajor || ($coreMajor === $maxMajor && $coreMinor > $maxMinor)) {
                return "unterstützt höchstens Kern {$max}, geprüft gegen {$coreVersion}";
            }
        }

        return null;
    }

    private function loadEnabledStates(): void {
        try {
            $db = Database::getInstance();
            // dir_stamp (#224) und source (#212) gehören mit zur Freigabe-Baseline:
            // der Stempel entscheidet, ob der SHA-256 überhaupt berechnet werden
            // muss, die Herkunft, ob ein Versionswechsel automatisch akzeptiert
            // werden darf. Beide Spalten legt die versionierte Migration an
            // (App\Service\SchemaMigrator), die vor jeder Query dieser Verbindung läuft.
            //
            // pending_marker (Audit N63) ist dagegen nur eine Log-Bremse: Scheitert
            // die Migration (Database::ensureSchemaUpToDate() schluckt den Fehler
            // bewusst), fehlt die Spalte - dann ohne sie weiterlesen, statt alle
            // Addons abzuschalten. Es wird dann eben wie früher je Request geloggt.
            try {
                $stmt = $db->query("SELECT slug, installed_version, content_hash, dir_stamp, source, pending_marker FROM plugins WHERE enabled = 1");
            } catch (\PDOException $e) {
                $stmt = $db->query("SELECT slug, installed_version, content_hash, dir_stamp, source FROM plugins WHERE enabled = 1");
            }
            $rows = $stmt->fetchAll();
            $this->enabledSlugs = array_column($rows, 'slug');
            foreach ($rows as $row) {
                $this->approvedVersions[$row['slug']] = $row['installed_version'];
                $this->approvedHashes[$row['slug']] = $row['content_hash'];
                $this->approvedDirStamps[$row['slug']] = $row['dir_stamp'];
                $this->sources[$row['slug']] = $row['source'];
                $this->pendingMarkers[$row['slug']] = $row['pending_marker'] ?? null;
            }
        } catch (\Throwable $e) {
            // Fail-closed: Ohne DB-Zugriff bleiben alle Plugins deaktiviert (Ausfallsicherheit
            // für den Kern hat Vorrang vor Plugin-Funktionalität).
            $this->enabledSlugs = [];
            $this->approvedVersions = [];
            $this->approvedHashes = [];
            $this->approvedDirStamps = [];
            $this->sources = [];
            $this->pendingMarkers = [];
        }
    }

    /**
     * Wartemarke eines beobachteten Standes (Audit N63): Grund plus das, was
     * beobachtet wurde (Verzeichnis-Stempel bzw. Version/Herkunft/Stempel).
     */
    private static function wartemarke(string $grund, string $beobachtet): string {
        return hash('sha256', $grund . "\0" . $beobachtet);
    }

    /**
     * Vermerkt, dass ein Addon auf erneute Freigabe wartet (Audit N63). Das
     * bedingte UPDATE ist über die InnoDB-Zeilensperre atomar: Von mehreren
     * gleichzeitigen Requests, die denselben neuen Stand sehen, bekommt genau
     * einer true - nur er protokolliert. rowCount() ist korrekt, weil die
     * WHERE-Bedingung einen unveränderten Marker ausschließt (unabhängig von
     * MYSQL_ATTR_FOUND_ROWS). Die Freigabe-Baseline bleibt unangetastet.
     *
     * @return bool true, wenn dieser Request den Übergang geschrieben hat
     *              (oder der Vermerk nicht geschrieben werden konnte - dann
     *              bleibt es beim früheren Verhalten "protokollieren").
     */
    private function vermerkeWartend(string $slug, string $grund, string $marke): bool {
        $this->pendingMarkers[$slug] = $marke;
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE plugins SET pending_reason = ?, pending_marker = ? WHERE slug = ? AND (pending_marker IS NULL OR pending_marker <> ?)");
            $stmt->execute([$grund, $marke, $slug, $marke]);
            return $stmt->rowCount() > 0;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** Löscht den Wartevermerk nach dem ersten erfolgreichen Laden (Audit N63). */
    private function loescheWartevermerk(string $slug): void {
        $this->pendingMarkers[$slug] = null;
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE plugins SET pending_reason = NULL, pending_marker = NULL WHERE slug = ?");
            $stmt->execute([$slug]);
        } catch (\Throwable $e) {
            // Unkritisch: Der nächste Request versucht es erneut.
        }
    }

    /**
     * Lädt und registriert nur Plugins, die aktiviert UND kompatibel UND fehlerfrei
     * validiert sind. Unterscheidet dabei die Fälle bei abweichendem Code
     * (siehe Klassen-PHPDoc, "eindeutige Kennung pro Plugin-Version"):
     * reguläres Update aus einem Release-Tag (neue Manifest-Version + Herkunft
     * `owner/repo@vX.Y.z` -> automatisch akzeptiert, #212) vs. Versionswechsel
     * ohne belegte Release-Herkunft bzw. unverändert deklarierte Version mit
     * abweichendem Fingerabdruck (beides fail-closed, erneute Admin-Freigabe
     * nötig). Der teure SHA-256-Vergleich läuft dabei nur noch, wenn der
     * billige Verzeichnis-Stempel von der Freigabe-Baseline abweicht (#224).
     * Jedes Plugin wird einzeln in try/catch isoliert geladen, damit ein
     * defektes Plugin nicht den gesamten Bootstrap-Vorgang verhindert.
     */
    private function loadEnabledPlugins(): void {
        foreach ($this->discovered as $slug => $info) {
            if ($info['error'] !== null || !$info['compatible']) {
                continue;
            }
            if (!in_array($slug, $this->enabledSlugs, true)) {
                continue;
            }

            $currentVersion = (string)($info['manifest']['version'] ?? '');
            $approvedVersion = $this->approvedVersions[$slug] ?? null;
            $approvedHash = $this->approvedHashes[$slug] ?? null;

            if ($approvedVersion !== null && $currentVersion !== '' && $currentVersion !== $approvedVersion) {
                // Manifest weist eine neue Versionsnummer aus. Automatisch akzeptiert
                // wird das nur, wenn der Stand nachweislich aus einem unveränderlichen
                // Release-Tag stammt (#212) - sonst wäre das Erhöhen der Manifest-
                // Version ein trivialer Umweg um die Fingerabdruck-Kette.
                if (self::isReleaseTagSource($this->sources[$slug] ?? null)) {
                    $gewonnen = $this->acceptPluginUpdate($slug, $approvedVersion, $currentVersion, $this->fingerprintOf($slug), $this->dirStampOf($slug));
                    if ($gewonnen) {
                        // Audit M35: Nur der Request, dessen bedingtes UPDATE die
                        // Übernahme tatsächlich geschrieben hat, richtet die neue
                        // Version ein - mit dem frisch geladenen NEUEN Code und vor
                        // register(), wie bei der Aktivierung. Parallele Requests
                        // laden das Addon nur und loggen nichts.
                        $this->runInstallHook($slug);
                        AuditLogger::log(
                            "Plugin automatisch aktualisiert",
                            "plugin",
                            "Slug: {$slug}, Version {$approvedVersion} -> {$currentVersion} (Versionsnummer im Manifest erhöht, Herkunft "
                            . ($this->sources[$slug] ?? '?') . " ist ein Release-Tag, automatisch akzeptiert). install() der neuen Version angestoßen."
                        );
                    }
                } else {
                    // Fail-closed: manuell kopierte oder aus einem Branch-Stand
                    // installierte Plugins brauchen für einen Versionswechsel die
                    // ausdrückliche Freigabe eines Admins (siehe setEnabled()).
                    // Protokolliert wird nur der Übergang (Audit N63): Die Marke
                    // enthält Version, Herkunft und Verzeichnis-Stempel, damit auch
                    // ein weiterer Code-Austausch unter derselben, nicht
                    // freigegebenen Version einen neuen Eintrag erzeugt.
                    $this->needsReapproval[$slug] = true;
                    $marke = self::wartemarke(
                        self::WARTET_VERSION,
                        $currentVersion . "\0" . ($this->sources[$slug] ?? '') . "\0" . (string)$this->dirStampOf($slug)
                    );
                    if ($this->vermerkeWartend($slug, self::WARTET_VERSION, $marke)) {
                        AuditLogger::log(
                            "Plugin-Update ohne Release-Herkunft",
                            "plugin",
                            "Slug: {$slug}, Version {$approvedVersion} -> {$currentVersion} - Herkunft '"
                            . ($this->sources[$slug] ?? 'manuell/unbekannt')
                            . "' ist kein Release-Tag (owner/repo@vX.Y.z). Wird nicht geladen, bis ein Admin es über /admin/plugins erneut freigibt. Einmalig protokolliert - ein weiterer Eintrag folgt erst bei einem anderen beobachteten Stand."
                        );
                    }
                    continue;
                }
            } else {
                // Versionsnummer unverändert: Stimmt der billige Verzeichnis-Stempel
                // mit der Freigabe-Baseline überein, gilt der Code als unverändert und
                // der SHA-256 über alle Dateien entfällt komplett (#224). Der Stempel
                // ist nur zusammen mit einem vorhandenen content_hash belastbar - eine
                // Zeile ohne Hash bleibt fail-closed im Hash-Zweig.
                $currentStamp = $this->dirStampOf($slug);
                $approvedStamp = $this->approvedDirStamps[$slug] ?? null;
                $stampMatches = $approvedHash !== null && $approvedStamp !== null && $approvedStamp === $currentStamp;

                if (!$stampMatches) {
                    // Audit N63: Wurde genau dieser Stand schon als abweichend
                    // erkannt und vermerkt, entfallen SHA-256 und Log. Fail-closed -
                    // das Überspringen führt nie zum Laden.
                    $marke = self::wartemarke(self::WARTET_CODE, (string)$currentStamp);
                    if (($this->pendingMarkers[$slug] ?? null) === $marke) {
                        $this->needsReapproval[$slug] = true;
                        continue;
                    }

                    if ($approvedHash === null || $approvedHash !== $this->fingerprintOf($slug)) {
                        // Freigabe noch nie mit Fingerabdruck erfolgt oder der Code
                        // weicht ab - untypisch für ein reguläres Update, typisch für
                        // einen unter demselben Slug ausgetauschten Plugin-Ordner.
                        // Fail-closed: NICHT laden, bis ein Admin die aktuelle Version
                        // explizit erneut freigibt (siehe setEnabled()).
                        $this->needsReapproval[$slug] = true;
                        if ($this->vermerkeWartend($slug, self::WARTET_CODE, $marke)) {
                            AuditLogger::log(
                                "Plugin-Code seit Aktivierung geändert",
                                "plugin",
                                "Slug: {$slug} - gleiche Version ({$currentVersion}), aber abweichender Code. Wird nicht geladen, bis ein Admin es über /admin/plugins erneut freigibt. Einmalig protokolliert - ein weiterer Eintrag folgt erst bei einem anderen beobachteten Stand."
                            );
                        }
                        continue;
                    }

                    // Inhalt per vollem Hash nachweislich unverändert, nur der Stempel
                    // fehlt (Bestandszeile von vor dir_stamp) oder weicht ab (z. B.
                    // Deployment mit frischen mtimes bei identischem Inhalt): Stempel
                    // mitschreiben, damit der nächste Request wieder ohne SHA-256 auskommt.
                    $this->persistDirStamp($slug, $currentStamp);
                }
            }

            // Ab hier gilt der Code dieses Addons für diesen Request als geprüft
            // (Grundlage von uninstallHookPruefung(), Audit N15), und der Stempel,
            // mit dem er geladen wird, ist festgehalten (runInstallHook(), M35).
            $this->vertrauensgeprueft[$slug] = true;
            $this->geladeneStempel[$slug] = $this->dirStampOf($slug);

            // Wartevermerk aufheben (Audit N63): nach erneuter Freigabe, nach
            // Auto-Accept aus einem Release-Tag oder bei zurückgedrehtem Code.
            if (($this->pendingMarkers[$slug] ?? null) !== null) {
                $this->loescheWartevermerk($slug);
            }

            try {
                $this->loadPlugin($slug, $info);
            } catch (\Throwable $e) {
                AuditLogger::log("Plugin konnte nicht geladen werden: {$slug}", "plugin", $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            }
        }
    }

    /**
     * Akzeptiert ein reguläres Plugin-Update (neue Manifest-Version aus einem
     * Release-Tag, siehe loadEnabledPlugins()) automatisch, ohne dass ein Admin
     * erneut aktiv werden muss.
     *
     * Das UPDATE ist bedingt auf den bisherigen Stand ($alteVersion) und damit
     * ein Claim (Audit M35): Treffen mehrere Requests gleichzeitig auf die neue
     * Version, schreibt genau einer die Übernahme und bekommt true - nur er
     * führt install() aus und protokolliert. rowCount() ist hier verlässlich,
     * weil sich installed_version immer ändert (MYSQL_ATTR_FOUND_ROWS ist nicht
     * gesetzt). Die In-Memory-Baseline wird in jedem Fall gesetzt, damit das
     * Addon in diesem Request lädt.
     *
     * @return bool true, wenn DIESER Request die Übernahme geschrieben hat.
     */
    private function acceptPluginUpdate(string $slug, string $alteVersion, string $version, ?string $fingerprint, ?string $dirStamp): bool {
        $this->approvedVersions[$slug] = $version;
        $this->approvedHashes[$slug] = $fingerprint;
        $this->approvedDirStamps[$slug] = $dirStamp;

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE plugins SET installed_version = ?, content_hash = ?, dir_stamp = ? WHERE slug = ? AND installed_version = ?");
            $stmt->execute([$version, $fingerprint, $dirStamp, $slug, $alteVersion]);
            return $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            // Schreibfehler blockiert das Laden für DIESEN Request nicht - beim nächsten
            // Request wird die Aktualisierung erneut versucht (idempotent), und erst
            // der Request, der sie schreibt, führt install() aus.
            return false;
        }
    }

    /**
     * Schreibt den aktuellen Verzeichnis-Stempel als neue Baseline (#224) -
     * ausschließlich, nachdem der volle SHA-256-Vergleich den Inhalt als
     * unverändert bestätigt hat (siehe loadEnabledPlugins()).
     */
    private function persistDirStamp(string $slug, ?string $dirStamp): void {
        $this->approvedDirStamps[$slug] = $dirStamp;

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE plugins SET dir_stamp = ? WHERE slug = ?");
            $stmt->execute([$dirStamp, $slug]);
        } catch (\Throwable $e) {
            // Schreibfehler ist unkritisch: Der nächste Request rechnet dann eben
            // erneut den vollen Hash - nur Performance, keine Sicherheitsfrage.
        }
    }

    /**
     * True, wenn ein Plugin aktiviert ist, sein aktueller Code-Fingerabdruck bei
     * unveränderter Manifest-Version aber vom zuletzt freigegebenen abweicht - wird
     * deshalb für den aktuellen Request NICHT geladen, bis ein Admin es erneut
     * freigibt. Für die Admin-UI (/admin/plugins).
     */
    public function needsReapproval(string $slug): bool {
        return $this->needsReapproval[$slug] ?? false;
    }

    /**
     * Lädt die Einstiegsdatei eines Plugins (entry-Whitelist, Datei-Existenz,
     * Klassen-Konvention - siehe Kommentare unten) und liefert eine frische
     * Instanz der Plugin-Klasse. Gemeinsame Grundlage für loadPlugin() und
     * runInstallHook(); null (mit Audit-Log-Eintrag), wenn Einstiegspunkt oder
     * Klasse fehlen bzw. unzulässig sind.
     *
     * @param array{slug:string, dir:string, manifest:array, error:?string, compatible:bool, incompatible_reason:?string, fingerprint:?string, dir_stamp:?string} $info
     */
    private function instantiatePlugin(string $slug, array $info): ?object {
        // Der optionale Manifest-Eintrag `entry` wird gleich per require_once
        // geladen - daher strikt auf einen einfachen Dateinamen im Plugin-Ordner
        // begrenzen (keine Pfadtrenner, kein "..") . Ein aktiviertes Plugin ist
        // zwar ohnehin vertrauenswürdiger PHP-Code, aber so kann ein manipuliertes
        // Manifest nie eine Datei außerhalb seines eigenen Verzeichnisses einbinden.
        $entry = (string)($info['manifest']['entry'] ?? 'Plugin.php');
        if (!preg_match('/^[A-Za-z0-9._-]+\.php$/', $entry)) {
            AuditLogger::log("Plugin-Einstiegspunkt ungültig: {$slug}", "plugin", "Unzulässiger entry-Wert im Manifest: {$entry}");
            return null;
        }

        $entryFile = rtrim($info['dir'], '/') . '/' . $entry;
        if (!file_exists($entryFile)) {
            AuditLogger::log("Plugin-Einstiegspunkt fehlt: {$slug}", "plugin", "Erwartet: {$entryFile}");
            return null;
        }

        require_once $entryFile;

        $className = $this->resolvePluginClassName($slug);
        if (!class_exists($className)) {
            AuditLogger::log("Plugin-Klasse nicht gefunden: {$slug}", "plugin", "Erwartet: {$className}");
            return null;
        }

        return new $className();
    }

    /**
     * @param array{slug:string, dir:string, manifest:array, error:?string, compatible:bool, incompatible_reason:?string, fingerprint:?string, dir_stamp:?string} $info
     */
    private function loadPlugin(string $slug, array $info): void {
        $instance = $this->instantiatePlugin($slug, $info);
        if ($instance === null) {
            return;
        }

        // Mehrsprachigkeit (#48, #56): Konvention statt Manifest-Pflicht, analog
        // zum Default-Entry "Plugin.php" - ein optionales lang/-Verzeichnis im
        // Plugin-Ordner wird automatisch unter dem Plugin-Slug als eigene
        // Übersetzungs-Domain registriert (siehe App\I18n\Translator::registerDomain()).
        $langDir = rtrim($info['dir'], '/') . '/lang';
        if (is_dir($langDir)) {
            \App\I18n\Translator::registerDomain($slug, $langDir);
        }

        // Die andere Richtung (#344): ein Verzeichnis `lang/core/` bedeutet
        // "ich bringe zusaetzliche Sprachen fuer die KERN-Domaene mit". Auch
        // das Konvention statt Manifest-Pflicht - der Dateiname ist der
        // Sprachcode, mehr braucht es nicht.
        $coreLangDir = $langDir . '/core';
        if (is_dir($coreLangDir)) {
            foreach (glob($coreLangDir . '/*.php') ?: [] as $datei) {
                \App\I18n\Translator::registerCoreLocale(basename($datei, '.php'), $coreLangDir);
            }
        }

        if (method_exists($instance, 'register')) {
            $instance->register($this->hooks);
        }

        if (method_exists($instance, 'routes')) {
            foreach ((array)$instance->routes() as $route) {
                $this->registerPluginRoute($slug, $route);
            }
        }

        // Adressen unter /api/v1/addons/<slug>/ (#168). Welche Einträge gelten,
        // entscheidet App\Api\AddonApi.
        if (method_exists($instance, 'apiRoutes')) {
            foreach ((array)$instance->apiRoutes() as $route) {
                $apiRoute = \App\Api\AddonApi::route($slug, $info['dir'], $route);
                if ($apiRoute !== null) {
                    $this->apiRoutes[$apiRoute['path']] ??= $apiRoute;
                }
            }
        }

        if (method_exists($instance, 'permissions')) {
            foreach ((array)$instance->permissions() as $entry) {
                $this->registerPluginPermission($entry);
            }
        }

        if (method_exists($instance, 'features')) {
            foreach ((array)$instance->features() as $entry) {
                $this->registerPluginFeature($entry);
            }
        }

        // Formulare, die einen Spam-Schutz bekommen sollen (#351). Die
        // oeffentlichen Formulare dieses Systems liegen ueberwiegend in
        // Addons - Kontaktanfrage, Deckanfrage, Verkaufsboerse. Genau die,
        // die Spam bekommen, konnten den vorhandenen Captcha-Unterbau bis
        // v0.7 nicht nutzen, weil sich kein Kontext anmelden liess.
        //
        //     public function captchaContexts(): array {
        //         return ['kontaktanfrage' => 'Kontaktanfrage an einen Kontakt'];
        //     }
        if (method_exists($instance, 'captchaContexts')) {
            foreach ((array)$instance->captchaContexts() as $key => $label) {
                if (is_string($key) && is_string($label)) {
                    \App\Security\CaptchaContext::register($key, $label);
                }
            }
        }
    }

    /**
     * Verarbeitet einen Eintrag aus der optionalen Plugin::features()-Methode und
     * meldet ihn bei App\Permission\FeatureRegistry an (#57): Zusatzfunktionen mit
     * admin-konfigurierbarer Sichtbarkeit (öffentlich vs. nur für Gruppen mit
     * Leseberechtigung, siehe /admin/system-settings). Erwartetes Format je
     * Eintrag: ['key' => string, 'label' => string,
     * 'default_visibility' => 'public'|'members' (optional, Default 'members')].
     * Ungültige Einträge werden ignoriert, konsistent mit
     * registerPluginPermission().
     */
    private function registerPluginFeature(mixed $entry): void {
        if (!is_array($entry) || empty($entry['key']) || empty($entry['label'])) {
            return;
        }

        \App\Permission\FeatureRegistry::register(
            (string)$entry['key'],
            (string)$entry['label'],
            isset($entry['default_visibility']) ? (string)$entry['default_visibility'] : \App\Permission\FeatureRegistry::VISIBILITY_MEMBERS
        );
    }

    /**
     * Verarbeitet einen Eintrag aus der optionalen Plugin::permissions()-Methode und
     * meldet ihn bei App\Permission\PermissionRegistry an (#66-Integration). Erwartetes
     * Format je Eintrag: ['module' => string, 'action' => string, 'label' => string,
     * 'module_label' => string (optional, nur bei neuem Modul relevant)]. Ungültige
     * Einträge werden ignoriert statt den Bootstrap zu unterbrechen - konsistent mit der
     * übrigen Fehlertoleranz gegenüber fehlerhaften Plugin-Deklarationen (siehe
     * registerPluginRoute()).
     */
    private function registerPluginPermission(mixed $entry): void {
        if (!is_array($entry) || empty($entry['module']) || empty($entry['action']) || empty($entry['label'])) {
            return;
        }

        PermissionRegistry::registerAction(
            (string)$entry['module'],
            (string)$entry['action'],
            (string)$entry['label'],
            isset($entry['module_label']) ? (string)$entry['module_label'] : null
        );
    }

    /**
     * Konvention: plugins/<slug>/Plugin.php definiert die Klasse
     * `Plugin\<StudlySlug>\Plugin` (z. B. Slug "demo-plugin" -> "Plugin\DemoPlugin\Plugin").
     */
    private function resolvePluginClassName(string $slug): string {
        $studly = str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $slug)));
        return "Plugin\\{$studly}\\Plugin";
    }

    /**
     * Registriert eine vom Plugin deklarierte Route mit zwingend vorangestelltem
     * `/plugin/<slug>/`-Präfix (siehe Klassen-PHPDoc oben zur Begründung).
     */
    private function registerPluginRoute(string $slug, mixed $route): void {
        if (!is_array($route) || empty($route['method']) || empty($route['path']) || empty($route['callback'])) {
            return;
        }

        $method = strtoupper((string)$route['method']);
        if (!in_array($method, ['GET', 'POST'], true)) {
            return;
        }

        $relativePath = '/' . ltrim((string)$route['path'], '/');
        $fullPath = rtrim('/plugin/' . $slug . $relativePath, '/');
        if ($fullPath === '') {
            $fullPath = '/plugin/' . $slug;
        }

        $this->pluginRoutes[] = [
            'method' => $method,
            'path' => $fullPath,
            'callback' => $route['callback'],
            'slug' => $slug,
        ];
    }

    /**
     * @return array<int, array{method:string, path:string, callback:mixed, slug:string}>
     */
    public function getPluginRoutes(): array {
        return $this->pluginRoutes;
    }

    /**
     * Adressen der geladenen Addons in der JSON-API, siehe App\Api\AddonApi.
     *
     * @return array<int, array{slug:string, dir:string, path:string, permission:array{0:string, 1:string}, callback:array{0:class-string<\App\Controllers\JsonApiController>, 1:string}}>
     */
    public function getApiRoutes(): array {
        return array_values($this->apiRoutes);
    }

    /**
     * Alle gefundenen Plugins (unabhängig vom Aktivierungsstatus) für die Admin-Übersicht.
     * fingerprint/dir_stamp sind hier null, solange sie in diesem Request noch
     * nicht gebraucht wurden (lazy, #224 - siehe fingerprintOf()/dirStampOf()).
     *
     * @return array<string, array{slug:string, dir:string, manifest:array, error:?string, compatible:bool, incompatible_reason:?string, fingerprint:?string, dir_stamp:?string}>
     */
    public function getDiscoveredPlugins(): array {
        return $this->discovered;
    }

    public function isEnabled(string $slug): bool {
        return in_array($slug, $this->enabledSlugs, true);
    }

    /**
     * Aktiviert/deaktiviert ein Plugin. Wirkt erst ab dem nächsten Request
     * (kein Hot-Reload nötig, PHP lädt ohnehin pro Request neu). Bei
     * Aktivierung wird zusätzlich der optionale install()-Hook des Plugins
     * aufgerufen (Addons#75, siehe runInstallHook()).
     *
     * Aktivieren setzt die Freigabe-Baseline (Version, Fingerabdruck,
     * Stempel) neu. Deaktivieren setzt nur enabled=0 und lässt die Baseline
     * stehen (Audit N15, siehe uninstallHookPruefung()).
     */
    public function setEnabled(string $slug, bool $enabled): void {
        if (!isset($this->discovered[$slug])) {
            throw new \InvalidArgumentException("Unbekanntes Plugin: {$slug}");
        }

        $db = Database::getInstance();

        if (!$enabled) {
            // Deaktivieren schreibt NUR enabled=0 (Audit N15). Die letzte
            // Freigabe (installed_version, content_hash, dir_stamp) bleibt
            // stehen: Sie ist bei einer späteren Deinstallation der Nachweis
            // "dieser Code ist der freigegebene" (uninstallHookPruefung()).
            // Unbedenklich, weil loadEnabledStates() nur enabled=1 liest und
            // jede Aktivierung die Baseline neu setzt.
            $stmt = $db->prepare(
                "INSERT INTO plugins (slug, enabled, installed_version) VALUES (?, 0, ?)
                 ON DUPLICATE KEY UPDATE enabled = 0, activated_at = NULL"
            );
            $stmt->execute([$slug, (string)($this->discovered[$slug]['manifest']['version'] ?? '0.0.0')]);
            return;
        }

        $version = (string)($this->discovered[$slug]['manifest']['version'] ?? '0.0.0');
        // Bei (erneuter) Aktivierung wird die aktuell vorgefundene Version + ihr
        // Fingerabdruck + der Verzeichnis-Stempel (#224) als neue Freigabe-Baseline
        // gespeichert (siehe Klassen-PHPDoc) - deckt sowohl die Erstaktivierung
        // als auch eine bewusste manuelle Re-Freigabe nach einer als verdächtig
        // erkannten Änderung ab. `source` bleibt bewusst unangetastet - die
        // Herkunft schreibt ausschließlich der Store/AddonUpdateService.
        $hash = $this->fingerprintOf($slug);
        $dirStamp = $this->dirStampOf($slug);

        $stmt = $db->prepare(
            "INSERT INTO plugins (slug, enabled, installed_version, content_hash, dir_stamp, activated_at) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), installed_version = VALUES(installed_version), content_hash = VALUES(content_hash), dir_stamp = VALUES(dir_stamp), activated_at = VALUES(activated_at)"
        );
        $stmt->execute([$slug, 1, $version, $hash, $dirStamp, date('Y-m-d H:i:s')]);

        // Installations-Hook (Addons#75): läuft bewusst NACH dem Persistieren
        // der Freigabe - ein fehlschlagender Hook nimmt dem Admin nicht die
        // gerade erteilte Aktivierung wieder weg (Fehler landet im Audit-Log).
        $this->runInstallHook($slug);
    }

    /**
     * Ruft den optionalen install()-Hook eines Plugins auf (Addons#75): der
     * vorgesehene Ort für einmalige Einrichtungsarbeiten wie das Anlegen
     * eigener Tabellen - statt DDL in register(), das bei JEDEM Request liefe
     * (siehe docs/plugin-development.md, "Installation & Migrationen").
     *
     * Aufrufer im Kern: setEnabled(..., true) bei jeder (Re-)Aktivierung und
     * loadEnabledPlugins() im ersten Request, der eine aktualisierte Version
     * übernimmt (Audit M35) - dort vor register(), möglicherweise in einem
     * anonymen Request. install() muss deshalb idempotent sein (z. B. CREATE
     * TABLE IF NOT EXISTS) und darf keine Session voraussetzen. Plugins ohne
     * install()-Methode sind unverändert gültig (No-Op).
     *
     * Schutz gegen im selben Request ersetzten Code (M35): Wurde das Addon in
     * diesem Request bereits geladen und hat sich sein Verzeichnis-Stempel
     * seitdem geändert, ist noch die ALTE Klasse geladen (require_once lädt
     * nicht nach). install() läuft dann NICHT - Audit-Eintrag "Plugin-install()
     * zurückgestellt". Der Kern selbst löst diesen Fall nicht mehr aus; die
     * Methode bleibt aber öffentlich und signaturgleich.
     *
     * Fehler im Hook werden abgefangen und im Audit-Log protokolliert - sie
     * verhindern weder die Aktivierung noch das Update; das Plugin meldet
     * Folgefehler dann bei der ersten Nutzung, statt die Admin-Aktion
     * kommentarlos abzubrechen.
     */
    public function runInstallHook(string $slug): void {
        $info = $this->discovered[$slug] ?? null;
        if ($info === null || $info['error'] !== null) {
            return;
        }

        if (array_key_exists($slug, $this->geladeneStempel)
            && $this->geladeneStempel[$slug] !== $this->computeDirStamp($info['dir'], false)) {
            AuditLogger::log(
                "Plugin-install() zurückgestellt: {$slug}",
                "plugin",
                "Der Code des Addons wurde ersetzt, nachdem er in diesem Aufruf schon geladen war. install() "
                . "liefe mit der alten Klasse und wurde deshalb nicht ausgeführt. Zum Nachholen das Addon unter "
                . "/admin/plugins deaktivieren und wieder aktivieren."
            );
            return;
        }

        if (!array_key_exists($slug, $this->geladeneStempel)) {
            self::vergissUebersetztenCode($info['dir']);
        }

        try {
            $instance = $this->instantiatePlugin($slug, $info);
            if ($instance !== null && method_exists($instance, 'install')) {
                $instance->install();
            }
        } catch (\Throwable $e) {
            AuditLogger::log(
                "Plugin-install()-Hook fehlgeschlagen: {$slug}",
                "plugin",
                $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
            );
        }
    }

    /**
     * Verwirft den von OPcache übersetzten Code eines Addons.
     *
     * OPcache sieht nur alle `opcache.revalidate_freq` Sekunden (Standard 2)
     * nach, ob sich eine Datei geändert hat. War das Addon kurz vor dem Update
     * noch in Gebrauch, lieferte require_once in dieser Spanne die ALTE Klasse:
     * install() der alten Version lief, die neue galt als eingerichtet, und
     * ihre Tabellen fehlten auf Dauer.
     */
    private static function vergissUebersetztenCode(string $dir): void {
        if (!function_exists('opcache_invalidate')) {
            return;
        }
        try {
            $dateien = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($dateien as $datei) {
                if ($datei->isFile() && $datei->getExtension() === 'php') {
                    @opcache_invalidate($datei->getPathname(), true);
                }
            }
        } catch (\Throwable $e) {
            // Verzeichnis nicht lesbar: instantiatePlugin() meldet das gleich selbst.
        }
    }

    /**
     * Installationswurzel - Basis für die Pfadprüfung im Datenregister.
     */
    private function wurzel(): string {
        return dirname(__DIR__, 2);
    }

    /**
     * Was gehört diesem Addon? Geprüftes Register aus der plugin.json (#338).
     *
     * `directories` sind realpath-geprüft und frei von geschützten Orten -
     * die einzige Quelle für Addon-Ablagen, auch für die Sicherung (Audit
     * N27).
     *
     * @return array{tables:string[], directories:string[], settings:string[], abgelehnt:string[], deklariert:bool}
     */
    public function datenRegister(string $slug): array {
        $info = $this->discovered[$slug] ?? null;
        $manifest = is_array($info) ? ($info['manifest'] ?? []) : [];
        return PluginDataRegistry::fuer(is_array($manifest) ? $manifest : [], $this->wurzel());
    }

    /**
     * Was würde eine Deinstallation MIT Datenlöschung tatsächlich entfernen -
     * mit Zeilen- und Dateizahlen, damit die Rückfrage an den Betreiber eine
     * Zahl nennen kann statt eines Tabellennamens (#338).
     */
    public function deinstallationsVorschau(string $slug): array {
        $register = $this->datenRegister($slug);
        $vorschau = PluginDataRegistry::vorschau($register);
        // Audit M30: Was den Namen des Addons trägt, aber nicht im Register
        // steht - nur zur Anzeige, gelöscht wird es nicht.
        $vorschau['unregistriert'] = $this->unregistrierteReste($slug, $register);
        return $vorschau;
    }

    /**
     * Tabellen `plugin_<slug>*` und Verzeichnisse `storage/plugin_<slug>*`,
     * die nicht im Register des Addons stehen (Audit M30, siehe
     * PluginDataRegistry::unregistrierteReste()). Ohne Datenbank bleibt die
     * Tabellenliste leer.
     *
     * @param array{tables:string[], directories:string[]} $register
     * @return array{tables:string[], directories:string[]}
     */
    private function unregistrierteReste(string $slug, array $register): array {
        $vorhanden = [];
        try {
            $stmt = Database::getInstance()->query("SHOW TABLES LIKE 'plugin\\_%'");
            $vorhanden = $stmt !== false ? $stmt->fetchAll(\PDO::FETCH_COLUMN) : [];
        } catch (\Throwable $e) {
            $vorhanden = [];
        }

        $fremd = [];
        $fremdeSlugs = [];
        foreach (array_keys($this->discovered) as $anderer) {
            if ($anderer === $slug) {
                continue;
            }
            $fremdeSlugs[] = (string)$anderer;
            $r = $this->datenRegister((string)$anderer);
            $fremd = array_merge($fremd, $r['tables'], $r['directories']);
        }

        return PluginDataRegistry::unregistrierteReste(
            $slug,
            $register,
            is_array($vorhanden) ? $vorhanden : [],
            $fremd,
            $this->wurzel(),
            $fremdeSlugs
        );
    }

    /**
     * Darf bei der Deinstallation Code dieses Addons laufen (uninstall()-Hook)?
     * (Audit N15)
     *
     * Die Deinstallation ist KEIN Weg, Code auszuführen, den der Kern sonst nicht
     * laden würde. Erlaubt ist der Hook deshalb nur in zwei Fällen:
     *
     * - Aktiviertes Addon: Es hat in DIESEM Request die Ladeprüfung von
     *   loadEnabledPlugins() bestanden (inklusive der #212-Übernahme eines
     *   Release-Updates). Sein Code lief in diesem Request ohnehin.
     * - Deaktiviertes Addon: Sein voller SHA-256 stimmt exakt mit der zuletzt
     *   gespeicherten Freigabe überein. Bewusst OHNE Stempel-Abkürzung und OHNE
     *   die #212-Regel "Versionssprung plus Release-Tag-Herkunft" - sonst
     *   genügte es, bei einem deaktivierten Addon Code zu ändern und die
     *   Manifest-Version zu erhöhen, und er liefe beim Deinstallieren, obwohl
     *   ein deaktiviertes Addon nie geladen wird.
     *
     * Die Prüfung lädt keinen Addon-Code; sie liest höchstens die Dateien für
     * den Fingerabdruck. Die Bestätigungsseite nutzt sie, um vorher zu sagen,
     * ob Code des Addons ausgeführt wird. Öffentlich und ohne Seiteneffekte,
     * damit Verwaltungsoberflächen dieselbe Aussage treffen können.
     *
     * @return array{laeuft: bool, grund: string} grund ist ein kurzer,
     *         menschenlesbarer Satzteil (unescaped - bei Ausgabe escapen).
     */
    public function uninstallHookPruefung(string $slug): array {
        $info = $this->discovered[$slug] ?? null;
        if ($info === null || $info['error'] !== null) {
            return ['laeuft' => false, 'grund' => 'Manifest fehlerhaft'];
        }
        if (!$info['compatible']) {
            return ['laeuft' => false, 'grund' => 'nicht mit dieser Kern-Version kompatibel'];
        }

        if ($this->isEnabled($slug)) {
            if ($this->vertrauensgeprueft[$slug] ?? false) {
                return ['laeuft' => true, 'grund' => 'aktiviert und in diesem Aufruf geprüft geladen'];
            }
            return ['laeuft' => false, 'grund' => 'Code seit der letzten Freigabe verändert (erneute Freigabe nötig)'];
        }

        try {
            $stmt = Database::getInstance()->prepare('SELECT content_hash FROM plugins WHERE slug = ?');
            $stmt->execute([$slug]);
            $gespeichert = $stmt->fetchColumn();
        } catch (\Throwable $e) {
            // Fail-closed: Ohne Nachweis läuft kein Code.
            return ['laeuft' => false, 'grund' => 'Freigabe nicht prüfbar'];
        }

        if (!is_string($gespeichert) || $gespeichert === '') {
            return ['laeuft' => false, 'grund' => 'nie freigegeben'];
        }

        $aktuell = $this->fingerprintOf($slug);
        if ($aktuell === null || !hash_equals($gespeichert, $aktuell)) {
            return ['laeuft' => false, 'grund' => 'Code seit der letzten Freigabe verändert oder aktualisiert - zum Aufräumen vorher aktivieren'];
        }

        return ['laeuft' => true, 'grund' => 'deaktiviert, Code unverändert seit der letzten Freigabe'];
    }

    /**
     * Deinstalliert ein Addon (#338, Audit N15/N51/N62).
     *
     * DEAKTIVIEREN UND DEINSTALLIEREN SIND ZWEI DINGE. Deaktivieren ist
     * umkehrbar und lässt alles stehen - man tut es, um einen Fehler
     * einzugrenzen. Deinstallieren fragt nach den Daten und nimmt das Addon
     * selbst von der Installation.
     *
     * REIHENFOLGE.
     * 1. uninstallHookPruefung() - VOR dem Deaktivieren, denn danach wäre ein
     *    aktiviertes Addon nicht mehr als "geprüft geladen" erkennbar.
     * 2. Deaktivieren.
     * 3. Nur bei $datenLoeschen: Sicherung (mit den Register-Verzeichnissen,
     *    Audit N27), der uninstall()-Hook des Addons (nur wenn die Prüfung es
     *    erlaubt - er weiss Dinge, die kein Register aufzählen kann), dann das
     *    Datenregister aus der plugin.json. Zum Schluss werden Tabellen und
     *    Verzeichnisse mit dem Namen des Addons, die nicht im Register stehen,
     *    als "NICHT gelöscht" gemeldet (Audit M30).
     * 4. In BEIDEN Fällen: der Addon-Code (plugins/<slug>) wird entfernt,
     *    danach die plugins-Zeile. Ohne Zeile (und damit ohne Herkunft) zieht
     *    ein Kern-Update das Addon nicht mehr mit.
     * 5. Audit-Log.
     *
     * $this->discovered[$slug] bleibt bis zum Ende stehen: PluginAudit muss das
     * Addon während des Hooks als bekannt sehen. Der Aufrufer sollte den
     * Request danach beenden (PluginController leitet sofort weiter).
     *
     * SICHERUNG. Vor dem Löschen wird gesichert, sofern eine Sicherung
     * eingerichtet ist. Nicht als Bequemlichkeit: Das hier ist die einzige
     * Stelle im Kern, an der auf Knopfdruck Nutzdaten unwiederbringlich
     * verschwinden, und "ich wollte nur aufräumen" ist der häufigste Anlass
     * für so einen Klick.
     *
     * PROTOKOLL. Jeder Schritt schreibt eine Zeile. Die Präfixe sind Vertrag
     * mit der Anzeige unter /admin/plugins (Audit N51): 'WARNUNG' und
     * 'NICHT gelöscht' werden als Fehler hervorgehoben, 'HINWEIS' als Hinweis.
     *
     * @param bool $datenLoeschen false = Daten behalten (Tabellen, Dateien,
     *        Einstellungen bleiben), Code und Verwaltungseintrag gehen trotzdem.
     *
     * @return string[] Menschenlesbares Protokoll dessen, was geschehen ist.
     */
    public function uninstall(string $slug, bool $datenLoeschen): array {
        if (!isset($this->discovered[$slug])) {
            throw new \InvalidArgumentException("Unbekanntes Plugin: {$slug}");
        }

        $protokoll = [];
        $pruefung = $this->uninstallHookPruefung($slug);

        if ($this->isEnabled($slug)) {
            $this->setEnabled($slug, false);
            $protokoll[] = 'Addon deaktiviert.';
        }

        if ($datenLoeschen) {
            $this->datenEntfernen($slug, $pruefung, $protokoll);
        } else {
            $protokoll[] = 'Daten behalten - Tabellen, Dateien und Einstellungen bleiben unverändert stehen.';
        }

        $this->codeEntfernen($slug, $protokoll);
        $this->verwaltungseintragEntfernen($slug, $protokoll);

        AuditLogger::log(
            $datenLoeschen ? 'Addon deinstalliert (Daten gelöscht)' : 'Addon deinstalliert (Daten behalten)',
            'plugin',
            "Slug: {$slug} - " . implode(' | ', $protokoll)
        );

        return $protokoll;
    }

    /**
     * Sicherung, uninstall()-Hook und Datenregister (Schritt 3 von uninstall()).
     *
     * @param array{laeuft: bool, grund: string} $pruefung
     * @param string[] $protokoll
     */
    private function datenEntfernen(string $slug, array $pruefung, array &$protokoll): void {
        // 1. Sicherung, solange noch alles da ist. Die Verzeichnisse, die
        //    gleich gelöscht werden, sind darin IMMER enthalten - auch wenn
        //    "Hochgeladene Dateien mitsichern" aus ist (Audit N27). Sonst
        //    verschwänden etwa Gesundheitsdokumente ohne jede Kopie.
        $zuLoeschendeVerzeichnisse = $this->datenRegister($slug)['directories'];
        try {
            if (\App\Service\BackupService::isConfigured($this->settingsFuerSicherung())) {
                \App\Service\BackupService::run($zuLoeschendeVerzeichnisse);
                $anzahl = count($zuLoeschendeVerzeichnisse);
                $protokoll[] = $anzahl > 0
                    ? "Sicherung vor dem Löschen ausgeführt (inkl. {$anzahl} Addon-Verzeichnis" . ($anzahl === 1 ? '' : 'se') . ').'
                    : 'Sicherung vor dem Löschen ausgeführt.';
            } else {
                $protokoll[] = 'HINWEIS: Keine Sicherung eingerichtet - es wurde ohne Sicherung gelöscht.';
            }
        } catch (\Throwable $e) {
            // Eine gescheiterte Sicherung darf das Löschen NICHT stillschweigend
            // durchwinken - aber auch nicht dauerhaft blockieren. Sie wird
            // gemeldet, und der Betreiber sieht es im Protokoll.
            $protokoll[] = 'WARNUNG: Sicherung fehlgeschlagen (' . $e->getMessage() . ') - trotzdem gelöscht.';
        }

        // 2. Der Hook des Addons zuerst: Er kennt Dinge, die kein Register
        //    aufzählen kann (etwa Zeilen in einer Kern-Tabelle).
        $this->runUninstallHook($slug, $pruefung, $protokoll);

        // 3. Das Register.
        $register = $this->datenRegister($slug);
        $pdo = Database::getInstance();

        foreach ($register['tables'] as $tabelle) {
            try {
                // Name stammt aus dem geprüften Register (Präfix erzwungen).
                $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', $tabelle) . '`');
                $protokoll[] = "Tabelle {$tabelle} entfernt.";
            } catch (\Throwable $e) {
                $protokoll[] = "WARNUNG: Tabelle {$tabelle} liess sich nicht entfernen: " . $e->getMessage();
            }
        }

        foreach ($register['settings'] as $schluessel) {
            try {
                $stmt = $pdo->prepare('DELETE FROM settings WHERE setting_key = ?');
                $stmt->execute([$schluessel]);
                if ($stmt->rowCount() > 0) {
                    $protokoll[] = "Einstellung {$schluessel} entfernt.";
                }
            } catch (\Throwable $e) {
                $protokoll[] = "WARNUNG: Einstellung {$schluessel}: " . $e->getMessage();
            }
        }

        foreach ($register['directories'] as $verzeichnis) {
            if (self::verzeichnisLoeschen($verzeichnis)) {
                $protokoll[] = 'Verzeichnis ' . basename($verzeichnis) . ' entfernt.';
            } else {
                $protokoll[] = 'WARNUNG: Verzeichnis ' . basename($verzeichnis) . ' nicht vollständig entfernt.';
            }
        }

        foreach ($register['abgelehnt'] as $grund) {
            // Nicht verschweigen: Was das Register nicht durchlassen konnte,
            // bleibt liegen - und der Betreiber muss wissen, dass da noch
            // etwas ist.
            $protokoll[] = 'NICHT gelöscht: ' . $grund;
        }

        // 4. Was den Namen des Addons trägt, aber nicht im Register steht
        //    (Audit M30). Bewusst NICHT gelöscht - ein Namensmuster ist keine
        //    Eigentumserklärung (#338). Aber gemeldet, statt "Daten gelöscht"
        //    zu behaupten, während die Tabelle weiter Daten hält.
        $reste = $this->unregistrierteReste($slug, $register);
        foreach ($reste['tables'] as $tabelle) {
            $protokoll[] = "NICHT gelöscht (nicht im Datenregister des Addons): Tabelle {$tabelle}";
        }
        foreach ($reste['directories'] as $verzeichnis) {
            $protokoll[] = 'NICHT gelöscht (nicht im Datenregister des Addons): Verzeichnis ' . basename($verzeichnis);
        }
    }

    /**
     * Der uninstall()-Hook des Addons - nur, wenn uninstallHookPruefung() es
     * erlaubt (Audit N15). Sonst wird die Plugin-Datei gar nicht erst geladen
     * (kein require_once), und das Protokoll sagt, warum.
     *
     * @param array{laeuft: bool, grund: string} $pruefung
     * @param string[] $protokoll
     */
    private function runUninstallHook(string $slug, array $pruefung, array &$protokoll): void {
        if (!$pruefung['laeuft']) {
            $protokoll[] = 'HINWEIS: uninstall()-Hook des Addons NICHT ausgeführt (' . $pruefung['grund']
                . ') - nur das Datenregister wurde abgearbeitet; eigene Aufräumarbeiten des Addons entfallen.';
            return;
        }

        $info = $this->discovered[$slug];
        try {
            $instance = $this->instantiatePlugin($slug, $info);
            if ($instance !== null && method_exists($instance, 'uninstall')) {
                $instance->uninstall();
                $protokoll[] = 'uninstall()-Hook des Addons ausgeführt.';
            }
        } catch (\Throwable $e) {
            $protokoll[] = 'WARNUNG: uninstall()-Hook fehlgeschlagen: ' . $e->getMessage();
        }
    }

    /**
     * Entfernt den Addon-Code plugins/<slug> (Audit N62).
     *
     * Zuerst wird das Verzeichnis per rename() beiseitegelegt
     * ('<slug>.entfernt-<zufall>' - der Punkt verletzt das Slug-Muster, der
     * Rest wird nie als Addon entdeckt). Scheitert das (keine Schreibrechte
     * auf plugins/, Mountpunkt), wird NICHTS gelöscht. Eine Verknüpfung wird
     * nur entfernt, ihr Ziel bleibt unangetastet. Ein echtes Verzeichnis
     * verliert zuerst seine plugin.json und wird dann symlinksicher gelöscht.
     *
     * @param string[] $protokoll
     */
    private function codeEntfernen(string $slug, array &$protokoll): void {
        $pfad = (string)($this->discovered[$slug]['dir'] ?? '');
        $anzeige = 'plugins/' . $slug;

        // Sicherheitsnetz: nur genau plugins/<slug>, nie etwas anderes.
        if ($pfad === '' || basename($pfad) !== $slug || dirname($pfad) !== $this->pluginsDir()) {
            $protokoll[] = "WARNUNG: Addon-Code in {$anzeige} wurde nicht entfernt (unerwarteter Pfad) - bitte von Hand prüfen.";
            return;
        }

        if (!is_link($pfad) && !file_exists($pfad)) {
            $protokoll[] = "Addon-Code ({$anzeige}) war bereits entfernt.";
            return;
        }

        $weg = $pfad . '.entfernt-' . bin2hex(random_bytes(4));
        if (!@rename($pfad, $weg)) {
            $protokoll[] = "WARNUNG: Addon-Code in {$anzeige} konnte nicht entfernt werden (Schreibrechte auf plugins/ prüfen) - bitte von Hand löschen.";
            return;
        }

        if (is_link($weg)) {
            if (@unlink($weg)) {
                $protokoll[] = "Verknüpfung {$anzeige} entfernt - ihr Ziel wurde nicht angefasst.";
            } else {
                $protokoll[] = 'WARNUNG: Verknüpfung ' . basename($weg) . ' in plugins/ liess sich nicht entfernen - bitte von Hand löschen.';
            }
            return;
        }

        // Erst das Manifest: Bleibt ein Rest liegen, wird er nie wieder als
        // Addon entdeckt.
        @unlink($weg . '/plugin.json');
        if (self::verzeichnisLoeschen($weg)) {
            $protokoll[] = "Addon-Code ({$anzeige}) entfernt.";
        } else {
            $protokoll[] = "WARNUNG: Addon-Code ({$anzeige}) nicht vollständig entfernt, Reste in plugins/"
                . basename($weg) . ' bitte von Hand löschen.';
        }
    }

    /**
     * Löscht die plugins-Zeile (Audit N62) - auch wenn der Code nicht entfernt
     * werden konnte. Ohne Zeile, also ohne Herkunft, zieht ein Kern-Update das
     * Addon nicht mehr mit (AddonUpdateService::installedOfficialSlugs()).
     *
     * @param string[] $protokoll
     */
    private function verwaltungseintragEntfernen(string $slug, array &$protokoll): void {
        try {
            Database::getInstance()->prepare('DELETE FROM plugins WHERE slug = ?')->execute([$slug]);
            $protokoll[] = 'Verwaltungseintrag entfernt - das Addon wird nicht mehr automatisch aktualisiert.';
        } catch (\Throwable $e) {
            $protokoll[] = 'WARNUNG: Verwaltungseintrag liess sich nicht entfernen: ' . $e->getMessage();
        }
    }

    /**
     * Die Einstellungen, die BackupService::isConfigured() erwartet.
     */
    private function settingsFuerSicherung(): array {
        try {
            $rows = Database::getInstance()
                ->query('SELECT setting_key, setting_value FROM settings')
                ->fetchAll(\PDO::FETCH_KEY_PAIR);
            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Verzeichnis samt Inhalt entfernen. Symlinks werden entfernt, nicht
     * verfolgt - sonst räumte eine Deinstallation über einen Symlink hinaus
     * auf, und das Register hat nur den Symlink geprüft.
     *
     * Das gilt auch für den Pfad SELBST (Audit N62): is_dir() folgt einem
     * Symlink, und der Iterator hätte dann das ZIEL geleert. Tiefer im Baum
     * verfolgt der Iterator Links ohnehin nicht.
     */
    private static function verzeichnisLoeschen(string $pfad): bool {
        if (is_link($pfad)) {
            return @unlink($pfad);
        }
        if (!is_dir($pfad)) {
            return true;
        }
        $ok = true;
        $eintraege = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($pfad, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($eintraege as $eintrag) {
            /** @var \SplFileInfo $eintrag */
            $ok = ($eintrag->isDir() && !$eintrag->isLink() ? @rmdir($eintrag->getPathname()) : @unlink($eintrag->getPathname())) && $ok;
        }
        return @rmdir($pfad) && $ok;
    }
}
