<?php
// public/index.php

// Unterbrochenes Update zurückrollen (Audit M45) - als ALLERERSTES, vor jedem
// Autoloader und vor config/config.php.
//
// Ein Update, das beim Kopieren hart beendet wurde (Zeitlimit des
// Webservers, getöteter Worker, Speicher), hinterlässt einen Mischstand aus
// zwei Versionen. Trifft es vendor/, passen autoload.php und
// autoload_real.php nicht mehr zusammen, und JEDER Request endet fatal, bevor
// die Anwendung - und mit ihr Maintenance::guard() - überhaupt startet. Der
// Rückweg liegt deshalb als eigenständiges Skript im Journal
// (var/update-journal/rueckweg.php), das der Updater aus dem noch
// konsistenten Altstand ablegt, bevor er die erste Datei anfasst; siehe
// App\Service\UpdateJournal. Im Normalfall kostet dieser Block ein is_file().
//
// 'belegt' heißt: Ein anderer Prozess hält die Update-Sperre - ein Update
// läuft gerade, oder ein anderer Request rollt schon zurück. Dann und bei
// einem unvollständigen Rückweg gibt es nur 503; der Codebaum ist in diesem
// Moment keiner, aus dem sich eine Antwort bauen ließe.
//
// NUR MIT IN-PLACE-UPDATE. Der Rückweg ist Code aus var/, und var/ ist im
// Container für den Web-Prozess beschreibbar, der Codebaum nicht. Ohne
// diese Bedingung machte jede Schreiblücke unter var/ daraus eine dauerhafte
// Codeausführung. Mit UPDATE_IN_PLACE=0 (Image) entsteht nie ein Journal,
// der Haken entfällt dort. Dieselbe Auswertung wie in config/config.php,
// die hier noch nicht geladen ist.
$hvUpdateInPlace = getenv('UPDATE_IN_PLACE');
if (
    ($hvUpdateInPlace === false || in_array(strtolower((string)$hvUpdateInPlace), ['1', 'true', 'yes', 'on'], true))
    && is_file(__DIR__ . '/../var/update-journal/journal.jsonl')
) {
    (static function (): void {
        $rueckweg = __DIR__ . '/../var/update-journal/rueckweg.php';
        if (!is_file($rueckweg)) {
            return;
        }
        $ergebnis = (require $rueckweg)(dirname(__DIR__));
        if ($ergebnis === 'belegt' || $ergebnis === 'unvollstaendig') {
            http_response_code(503);
            header('Retry-After: 30');
            header('Cache-Control: no-store');
            // Wie App\Service\Gesundheit, ebenfalls ohne Klassen.
            if (strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?') === '/health') {
                header('Content-Type: text/plain; charset=utf-8');
                header('Expires: 0');
                echo 'nicht ok';
                exit;
            }
            // Wie App\Api\Problem, hier ohne Klassen: Der Codebaum ist gerade
            // keiner, aus dem sich etwas laden ließe.
            if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/v1/')) {
                header('Content-Type: application/problem+json; charset=utf-8');
                echo '{"type":"about:blank","title":"Service Unavailable","status":503,'
                    . '"detail":"Die Anwendung wird gerade aktualisiert. Bitte später erneut versuchen.","code":"maintenance"}';
                exit;
            }
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>503 - Wartungsmodus</title></head>'
                . '<body><h1>503 - Wartungsmodus</h1><p>Die Anwendung wird gerade aktualisiert. '
                . 'Bitte in einigen Augenblicken erneut versuchen.</p></body></html>';
            exit;
        }
    })();
}
unset($hvUpdateInPlace);

// Simple autoloader for our App namespace (vor config.php registriert, da diese
// bereits App\Security\ClientIp für die Reverse-Proxy-Erkennung benötigt)
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $base_dir = __DIR__ . '/../src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// Composer-Autoloader (#353). Seit den Passkeys hat die Anwendung eine
// Laufzeit-Abhaengigkeit; vendor/ liegt dem Release bei und wird im
// Docker-Image gebaut. Der Pfad wird gesucht, nicht geraten - im Addons-Repo
// liegt der Kern innerhalb eines fremden vendor-Baums und hat kein eigenes
// daneben (siehe App\Bootstrap\VendorAutoload).
//
// Nach dem App-Autoloader, weil VendorAutoload selbst eine App-Klasse ist.
// Und VOR config.php, weil ab hier alles verfuegbar sein soll.
\App\Bootstrap\VendorAutoload::laden(__DIR__);

// Gesundheitsseite: ohne Sitzung (HV_OHNE_SITZUNG liest config.php), ohne
// Plugins und VOR dem Wartungs-Guard - warum der Wartungsmodus hier nicht als
// Störung zählt, steht in App\Service\Gesundheit.
$hvGesundheit = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?') === '/health';
if ($hvGesundheit) {
    define('HV_OHNE_SITZUNG', true);
}

require_once __DIR__ . '/../config/config.php';

if ($hvGesundheit) {
    \App\Service\Gesundheit::antworten();
    exit;
}
unset($hvGesundheit);

// Wartungsmodus (#232): Muss unmittelbar nach config.php stehen - also VOR
// Plugin-Boot, Router-Aufbau und jedem Datenbank-Zugriff. Der Marker
// (var/wartung.lock) wird von Werkzeugen wie dem Datenmigrations-Import
// gesetzt, während sie die Datenbank ersetzen; ein Request, der hier
// vorbeikäme, träfe auf halb aufgebaute Tabellen. Nach config.php deshalb,
// weil dort Session (für die Sprachwahl der Hinweisseite) und
// Security-Header gesetzt werden - beides ohne Datenbank. Beendet den
// Request bei aktivem Marker mit 503 + Retry-After, siehe Maintenance::guard().
\App\Service\Maintenance::guard();

use App\Router;
use App\Controllers\SetupController;
use App\Plugin\PluginManager;

// Plugin-System (#56): Scannt plugins/, lädt nur zuvor über /admin/plugins
// aktivierte Plugins. Muss vor der Routen-Registrierung laufen, damit
// Controller-Hooks (siehe BaseController::hooks()) und ggf. zusätzliche
// Plugin-Routen (siehe unten, nach den Kern-Routen) zur Verfügung stehen.
// Anfragepfad einmal bestimmen - er entscheidet weiter unten ueber die
// Setup-Weiterleitung und direkt hier ueber den Kurzschluss der
// Bildauslieferung.
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedPath = strtok($requestUri, '?');

// Pferdefotos am teuren Bootstrap vorbei (#311).
//
// Eine Katalogseite zeigt CATALOG_PER_PAGE = 24 Karten und loest damit 24
// zusaetzliche PHP-Requests aus; beim Endlos-Scrollen ueber den ganzen Bestand
// werden daraus Tausende. Jeder einzelne durchlief bisher PluginManager::boot()
// - das stat()et rekursiv JEDE Datei JEDES aktivierten Plugins fuer den
// Verzeichnisstempel -, dazu SetupController::needsSetup() mit seinem
// Dreifach-JOIN und die Registrierung der drei Cron-Aufgaben. Nichts davon
// traegt zu einer Bildantwort bei.
//
// WICHTIG: Hier wird nur der Bootstrap uebersprungen, NICHT die Pruefung. Die
// Zugriffsentscheidung (Recht horses.view, is_published, gueltige Sitzung,
// Referer) bleibt vollstaendig in MediaController::horseImage() - eine zweite,
// schlankere Fassung derselben Entscheidung waere genau die Stelle, an der die
// beiden Fassungen eines Tages auseinanderlaufen.
//
// Nach Maintenance::guard(), damit ein laufender Datenmigrations-Import auch
// hier greift: waehrend die Datenbank ersetzt wird, ist keine Antwort besser
// als eine aus halb aufgebauten Tabellen. Vor der Setup-Weiche, die damit fuer
// diesen Pfad entfaellt - auf einer noch nicht eingerichteten Instanz gibt es
// keine Pferde, die Route antwortet also ohnehin mit 404 statt mit einer
// Weiterleitung auf /setup.
if ($parsedPath === '/media/horse-image') {
    (new App\Controllers\MediaController())->horseImage();
    exit;
}

// Dieselbe Abkuerzung fuer die weiteren Medien eines Pferds (#339): Eine
// Detailseite fordert ein Dutzend davon an, und jedes durch das
// Plugin-Bootstrap zu schicken kostet dieselbe Zeit noch einmal.
if ($parsedPath === '/media/horse-media') {
    (new App\Controllers\MediaController())->horseMedia();
    exit;
}

$pluginManager = PluginManager::getInstance();
$pluginManager->boot();

// Kern-Cron-Aufgaben registrieren (#67, siehe App\Service\Scheduler): jede
// Aufgabe meldet sich bei jedem Request-Bootstrap selbst an (kein dauerhaft
// laufender Prozess) und wird nur tatsächlich fällig, wenn sie zusätzlich
// über den Admin-Bereich konfiguriert/aktiviert wurde - registerScheduledTask()
// ist dafür jeweils selbst verantwortlich (No-Op ohne Konfiguration).
//
// Jede Anmeldung einzeln abgesichert (Audit N67): Eine kaputte Einstellung
// (etwa ein riesiges Intervall) darf nicht jeden Request scheitern lassen -
// sonst wäre auch die Admin-Seite unerreichbar, auf der sie sich korrigieren
// ließe. error_log statt AuditLogger, weil sonst jeder Request das
// Audit-Log fluten würde; die Aufgabe fehlt dann unter /admin/cron.
foreach ([
    \App\Service\BackupService::class,
    \App\Service\DigestService::class,
    \App\Service\UpdateService::class,
    \App\Service\DormantAccountService::class,
    \App\Service\EmailVerification::class,
    \App\Security\RateLimiter::class,
    \App\Service\AuditLogger::class,
] as $cronDienst) {
    try {
        $cronDienst::registerScheduledTask();
    } catch (\Throwable $e) {
        error_log("Cron-Aufgabe von {$cronDienst} nicht angemeldet: " . $e->getMessage());
    }
}
unset($cronDienst);

$router = new Router();

// Setup Routes
$router->get('/setup', [App\Controllers\SetupController::class, 'showSetup']);
$router->post('/setup', [App\Controllers\SetupController::class, 'processSetup']);

// Auto-redirect to /setup, solange die Instanz nicht eingerichtet ist
// ($parsedPath steht oben). Nach der Einrichtung bleibt /setup zu, auch wenn
// kein Admin-Konto mehr da ist (Merker, siehe SetupController::needsSetup()).
if ($parsedPath !== '/setup' && SetupController::needsSetup()) {
    if (\App\Api\Problem::gilt()) {
        \App\Api\Problem::senden(503, 'setup_required', 'Die Anwendung ist noch nicht eingerichtet.');
        exit;
    }
    header("Location: /setup");
    exit;
}

// Define basic routes
$router->get('/', [App\Controllers\PublicController::class, 'index']);
$router->get('/katalog', [App\Controllers\PublicController::class, 'catalog']);
$router->get('/horse', [App\Controllers\PublicController::class, 'horseDetail']); // Requires ?id=
// Alte Detailseiten-Route dauerhaft (301) auf /horse umleiten (#171): gedruckte
// QR-Codes und exportierte PDFs mit /hengst?id=... bleiben so für immer gültig.
// KEIN Übergangs-Redirect - er darf nie entfernt werden.
$router->redirect('/hengst', '/horse');

// Öffentliche Kontaktseite (#336). Sie ersetzt /person (#293) und /station:
// `persons` und `breeding_stations` sind zu `contacts` zusammengeführt, und
// zwei Adressen auf denselben Datensatz wären zwei Seiten, deren
// Datenschutz-Grenze irgendwann auseinanderliefe.
$router->get('/kontakt', [App\Controllers\PublicController::class, 'contactDetail']); // Requires ?id=

// Die alten Adressen bleiben dauerhaft (301) erreichbar und werden über
// contact_id_map auf die neue Kennung aufgelöst - dieselbe Zusage wie bei
// /hengst (#171): Was in Suchmaschinen und fremden Verlinkungen steht, soll
// weiter funktionieren. KEIN Übergangs-Redirect, er darf nie entfernt werden.
// Deshalb auch keine statische Router::redirect()-Regel: Der Zielwert steht
// nicht im Pfad, sondern in der Abbildungstabelle. Ohne Abbildung gibt es 404
// und nicht den Katalog - siehe PublicController::redirectLegacyContact().
$router->get('/station', [App\Controllers\PublicController::class, 'stationRedirect']); // Requires ?id=
$router->get('/person', [App\Controllers\PublicController::class, 'personRedirect']); // Requires ?id=

// Pferdefotos ueber PHP statt als statische Datei (#262): setzt
// Cross-Origin-Resource-Policy und die Referer-Pruefung durch und wendet
// dieselben Sichtbarkeitsregeln an wie die Detailseite. Als statische Datei war
// ein Foto unabhaengig von is_published abrufbar.
$router->get('/media/horse-image', [App\Controllers\MediaController::class, 'horseImage']); // Requires ?id=
$router->get('/media/horse-media', [App\Controllers\MediaController::class, 'horseMedia']); // Requires ?id= (#339)

// Read-only-JSON-API für Katalogdaten (#47, siehe docs/api.md). Diese Adressen
// ohne Version nur mit gültigem API-Schlüssel (App\Security\ApiKey).
$router->get('/api/horses', [App\Controllers\ApiController::class, 'index']);
$router->get('/api/horses/show', [App\Controllers\ApiController::class, 'show']); // Requires ?ueln=

// Zeitreihen für externe Dashboards, z. B. Grafana (#270). Verlangt zusätzlich
// zum Schlüssel das eigene Recht `stats.view` - die Zahlen sind betriebsintern.
// Ohne ?metric= liefert der Endpunkt den Katalog der verfügbaren Reihen.
$router->get('/api/stats', [App\Controllers\StatsApiController::class, 'index']);

// OpenAPI-3.1-Beschreibung aller /api-Adressen, ohne Schlüssel abrufbar.
// Jede neue /api-Route gehört auch in src/Api/openapi.json - das erzwingt
// tests/Unit/Api/OpenApiDateiTest.php.
$router->get('/api/openapi', [App\Controllers\ApiDescriptionController::class, 'index']);

// Fassung 1 der API (siehe docs/api.md). Diese Adressen und ihre Felder
// bleiben, wie sie sind: Neues darf dazukommen, eine Änderung, die Programme
// stört, bekommt /api/v2. Ohne Schlüssel gilt hier die Gast-Gruppe, außer bei
// der Kontaktliste und den Zeitreihen. Die drei Adressen ohne Version oben bleiben für
// bestehende Anbindungen unverändert.
$router->get('/api/v1/horses', [App\Controllers\ApiController::class, 'listV1']);
$router->get('/api/v1/horses/filters', [App\Controllers\ApiController::class, 'filtersV1']);
$router->get('/api/v1/horses/{id}', [App\Controllers\ApiController::class, 'showV1']);
$router->get('/api/v1/horses/{id}/pedigree', [App\Controllers\ApiHorseDetailController::class, 'pedigree']);
$router->get('/api/v1/horses/{id}/media', [App\Controllers\ApiHorseDetailController::class, 'media']);
$router->get('/api/v1/horses/{id}/contacts', [App\Controllers\ApiHorseDetailController::class, 'contacts']);
$router->get('/api/v1/contacts', [App\Controllers\ApiContactController::class, 'index']);
$router->get('/api/v1/contacts/{id}', [App\Controllers\ApiContactController::class, 'show']);
$router->get('/api/v1/stats', [App\Controllers\StatsApiController::class, 'indexV1']);

// Selfservice-Verwaltung eigener API-Schlüssel (nur für angemeldete Benutzer)
$router->get('/api-keys', [App\Controllers\ApiKeyController::class, 'index']);
$router->post('/api-keys/create', [App\Controllers\ApiKeyController::class, 'create']);
$router->post('/api-keys/revoke', [App\Controllers\ApiKeyController::class, 'revoke']);

// Compliance Routes
$router->get('/impressum', [App\Controllers\PublicController::class, 'impressum']);
$router->get('/datenschutz', [App\Controllers\PublicController::class, 'datenschutz']);
$router->get('/dsgvo', [App\Controllers\PublicController::class, 'dsgvoForm']);
$router->post('/dsgvo', [App\Controllers\PublicController::class, 'dsgvoSubmit']);

// Authentication Routes
$router->get('/login', [App\Controllers\AuthController::class, 'loginForm']);
$router->post('/login', [App\Controllers\AuthController::class, 'loginSubmit']);
// Entsperrlink der kontoweiten Anmeldebremse (Audit T23)
$router->get('/login/entsperren', [App\Controllers\AuthController::class, 'loginEntsperren'], head: false);
$router->post('/logout', [App\Controllers\AuthController::class, 'logout']);
// EntraID-SSO (#42, nur aktiv wenn ENTRA_* konfiguriert ist)
$router->get('/auth/entra', [App\Controllers\EntraSsoController::class, 'redirect']);
$router->get('/auth/entra/callback', [App\Controllers\EntraSsoController::class, 'callback'], head: false);

// Selfservice-Registrierung (#83, nur aktiv wenn Systemeinstellung gesetzt)
$router->get('/register', [App\Controllers\RegistrationController::class, 'showForm']);
$router->post('/register', [App\Controllers\RegistrationController::class, 'submit']);
$router->get('/verify-email', [App\Controllers\RegistrationController::class, 'verify'], head: false);

$router->get('/forgot-password', [App\Controllers\AuthController::class, 'forgotPassword']);
$router->post('/forgot-password', [App\Controllers\AuthController::class, 'sendResetLink']);
$router->get('/reset-password', [App\Controllers\AuthController::class, 'resetPassword']);
$router->post('/reset-password', [App\Controllers\AuthController::class, 'updatePassword']);
$router->get('/force-password-change', [App\Controllers\AuthController::class, 'showForcePasswordChange']);
$router->post('/force-password-change', [App\Controllers\AuthController::class, 'processForcePasswordChange']);

// 2FA Routes
$router->get('/2fa/setup', [App\Controllers\AuthController::class, 'show2faSetup']);
$router->post('/2fa/enable', [App\Controllers\AuthController::class, 'enable2fa']);
// Bestaetigung vor jeder Aenderung an den eigenen Faktoren (#112, Audit M15,
// M17, N10) - direkt erreichbar, mit Rueckweg ueber ?fuer=… (nur die Ziele
// aus App\Security\StepUp).
$router->get('/2fa/reauth', [App\Controllers\AuthController::class, 'show2faReauth']);
$router->post('/2fa/reauth', [App\Controllers\AuthController::class, 'process2faReauth']);
// Probecode fuer den Step-up - fuer Konten, deren Faktor der Mailcode ist
// (#354). Ohne ihn koennten sie nie TOTP nachruesten.
$router->post('/2fa/reauth/code', [App\Controllers\AuthController::class, 'sendReauthCode']);
// Step-up mit dem Passkey (Audit N10) - fuer Konten, deren Faktor ein
// Passkey ist. Bis hierher mussten sie mit einem Mailcode bestaetigen.
$router->post('/2fa/reauth/passkey/optionen', [App\Controllers\PasskeyController::class, 'stepUpOptionen']);
$router->post('/2fa/reauth/passkey', [App\Controllers\PasskeyController::class, 'stepUpPruefen']);
$router->get('/2fa/verify', [App\Controllers\AuthController::class, 'show2faVerify']);
$router->post('/2fa/verify', [App\Controllers\AuthController::class, 'process2faVerify']);
$router->get('/login/2fa', [App\Controllers\AuthController::class, 'show2faVerify']);
$router->post('/login/2fa', [App\Controllers\AuthController::class, 'process2faVerify']);
// Zweiter Faktor per E-Mail (#354). Der Versand haengt ausschliesslich an
// POST-Routen: Ein GET, der Mail ausloest, tut das auch beim Neuladen.
// Passkeys (#353): Registrierung im Profil, Anmeldung als zweiter Faktor.
$router->post('/passkeys/optionen', [App\Controllers\PasskeyController::class, 'registrierungsOptionen']);
$router->post('/passkeys/registrieren', [App\Controllers\PasskeyController::class, 'registrierungAbschliessen']);
$router->post('/passkeys/entziehen', [App\Controllers\PasskeyController::class, 'entziehen']);
$router->get('/login/passkey', [App\Controllers\PasskeyController::class, 'anmeldeSeite']);
$router->post('/login/passkey/optionen', [App\Controllers\PasskeyController::class, 'anmeldeOptionen']);
$router->post('/login/passkey/pruefen', [App\Controllers\PasskeyController::class, 'anmeldungPruefen']);
$router->get('/login/passkey/fertig', [App\Controllers\PasskeyController::class, 'anmeldungAbschliessen']);
$router->get('/login/2fa/email', [App\Controllers\AuthController::class, 'showEmail2faVerify']);
$router->post('/login/2fa/email', [App\Controllers\AuthController::class, 'processEmail2faVerify']);
$router->post('/login/2fa/email/senden', [App\Controllers\AuthController::class, 'resendEmail2faCode']);
$router->get('/2fa/backup', [App\Controllers\AuthController::class, 'showBackupCode']);
$router->post('/2fa/backup', [App\Controllers\AuthController::class, 'processBackupCode']);

// Admin Dashboard & Settings Routes
$router->get('/admin', [App\Controllers\AdminController::class, 'dashboard']);
$router->get('/admin/settings', [App\Controllers\AdminController::class, 'settings']);
$router->post('/admin/settings', [App\Controllers\AdminController::class, 'updateSettings']);
$router->get('/admin/system-settings', [App\Controllers\AdminController::class, 'systemSettings']);
$router->post('/admin/system-settings', [App\Controllers\AdminController::class, 'updateSystemSettings']);
$router->get('/admin/mail-settings', [App\Controllers\AdminController::class, 'mailSettings']);
$router->post('/admin/mail-settings', [App\Controllers\AdminController::class, 'updateMailSettings']);
$router->post('/admin/mail-settings/test', [App\Controllers\AdminController::class, 'testMail']);
$router->post('/admin/reset', [App\Controllers\AdminController::class, 'resetSystem']);

// Admin GDPR Management Routes
$router->get('/admin/gdpr', [App\Controllers\GdprController::class, 'index']);
$router->post('/admin/gdpr/update-status', [App\Controllers\GdprController::class, 'updateStatus']);
// Manuelle Personensuche (#266): Rueckfallweg, wenn der Automatch nichts findet.
// Admin-only ueber den Konstruktor von GdprController, liefert JSON mit Trefferdeckel.
$router->get('/admin/gdpr/search-persons', [App\Controllers\GdprController::class, 'searchPersons']);
// Altkopie aus der Kontaktlisten-Umstellung (#336) fuer Auskunftsanfragen
// (Art. 15, Audit M23). Admin-only ueber den Konstruktor, no-store.
$router->get('/admin/gdpr/legacy-copy', [App\Controllers\GdprController::class, 'legacyCopy']);
$router->post('/admin/gdpr/anonymize-person', [App\Controllers\GdprController::class, 'anonymizePerson']);
$router->post('/admin/gdpr/delete-person', [App\Controllers\GdprController::class, 'deletePerson']);

// Admin Trash / Papierkorb Routes
$router->get('/admin/trash', [App\Controllers\TrashController::class, 'index']);
$router->post('/admin/trash/restore', [App\Controllers\TrashController::class, 'restore']);
$router->post('/admin/trash/permanent-delete', [App\Controllers\TrashController::class, 'permanentDelete']);
$router->post('/admin/trash/empty', [App\Controllers\TrashController::class, 'emptyTrash']);

// Admin User Management Routes (Admin-Only)
$router->get('/admin/users', [App\Controllers\UserController::class, 'index']);
$router->get('/admin/users/create', [App\Controllers\UserController::class, 'create']);
$router->post('/admin/users/store', [App\Controllers\UserController::class, 'store']);
$router->get('/admin/users/edit', [App\Controllers\UserController::class, 'edit']);
$router->post('/admin/users/update', [App\Controllers\UserController::class, 'update']);
$router->post('/admin/users/delete', [App\Controllers\UserController::class, 'delete']);
$router->post('/admin/users/reset-2fa', [App\Controllers\UserController::class, 'reset2fa']);
$router->post('/admin/users/revoke-api-keys', [App\Controllers\UserController::class, 'revokeApiKeys']);
// Wieder einschalten nach einer Deaktivierung (#358). Route und
// Controllermethode gehoeren in denselben Schritt - ein Feature ohne Route ist
// tot ausgeliefert (#373).
$router->post('/admin/users/reactivate', [App\Controllers\UserController::class, 'reactivate']);

// Selbstbedienung fuer das eigene Konto (#357). Sechs Routen - und ja, sie
// gehoeren gezaehlt: Eine vergessene Route liefert ein tot ausgeliefertes
// Feature (#373).
$router->get('/profil', [App\Controllers\ProfileController::class, 'index']);
$router->post('/profil/passwort', [App\Controllers\ProfileController::class, 'changePassword']);
$router->post('/profil/backup-codes', [App\Controllers\ProfileController::class, 'regenerateBackupCodes']);
// Zweiter Faktor per E-Mail: anfordern, einschalten, ausschalten (#354).
$router->post('/profil/2fa/email/code', [App\Controllers\ProfileController::class, 'requestEmailFactorCode']);
$router->post('/profil/2fa/email/ein', [App\Controllers\ProfileController::class, 'enableEmailFactor']);
$router->post('/profil/2fa/email/aus', [App\Controllers\ProfileController::class, 'disableEmailFactor']);
$router->post('/profil/email', [App\Controllers\ProfileController::class, 'requestEmailChange']);
// Ohne Anmeldung: Der Link geht an die NEUE Adresse, deren Empfaenger nicht
// zwingend angemeldet ist. Der Besitz des Tokens ist der Nachweis.
$router->get('/profil/email/bestaetigen', [App\Controllers\ProfileController::class, 'confirmNewEmail'], head: false);
$router->post('/profil/email/abbrechen', [App\Controllers\ProfileController::class, 'cancelEmailChange']);

// Admin Kontaktverwaltung (#336): eine Verwaltung für Personen UND
// Deckstationen, seit beide in `contacts` liegen. Ersetzt die getrennten
// Routen /admin/persons und /admin/breeding-stations samt ihrer Controller.
$router->get('/admin/contacts', [App\Controllers\ContactController::class, 'index']);
$router->get('/admin/contacts/create', [App\Controllers\ContactController::class, 'create']);
$router->post('/admin/contacts/store', [App\Controllers\ContactController::class, 'store']);
$router->get('/admin/contacts/edit', [App\Controllers\ContactController::class, 'edit']);
$router->post('/admin/contacts/update', [App\Controllers\ContactController::class, 'update']);
$router->post('/admin/contacts/delete', [App\Controllers\ContactController::class, 'delete']);
// Kontaktdubletten zusammenfuehren (#297)
$router->get('/admin/contacts/merge', [App\Controllers\ContactController::class, 'mergeForm']);
$router->post('/admin/contacts/merge', [App\Controllers\ContactController::class, 'merge']);
$router->post('/admin/contacts/publish', [App\Controllers\ContactController::class, 'bulkPublish']);

// Alte Admin-Adressen: dauerhafte Weiterleitung (#336). Sie stehen in
// Lesezeichen und in verschickten Links; ein 404 wäre hier kein Schutz,
// sondern nur Verlust.
//
// Weitergereicht wird nur die NAVIGATION (GET), und die Kennung im
// Query-String nur dort, wo sie nachweislich denselben Datensatz meint:
// Personen behalten bei der Migration ihre ID (SchemaMigrator, Schritt
// 336_contacts_uebernahme), Deckstationen bekommen neue oberhalb des
// Personenbestands. `/admin/breeding-stations/edit?id=7` würde deshalb den
// Bearbeitungsdialog von Person 7 öffnen - ein fremder Datensatz, der nach
// dem Speichern überschrieben wäre. Die alte Stationskennung landet folglich
// auf der Liste, nicht in einem Formular.
$router->redirect('/admin/persons', '/admin/contacts');
$router->redirect('/admin/persons/create', '/admin/contacts/create');
$router->redirect('/admin/persons/edit', '/admin/contacts/edit');
$router->redirect('/admin/persons/merge', '/admin/contacts/merge');
$router->redirect('/admin/breeding-stations', '/admin/contacts');
$router->redirect('/admin/breeding-stations/create', '/admin/contacts/create');
$router->get('/admin/breeding-stations/edit', static function (): void {
    // Bewusst OHNE Query-String - siehe oben. Router::redirect() hängt ihn
    // immer an und ist deshalb hier nicht verwendbar.
    header('Location: /admin/contacts', true, 301);
    exit;
});

// Die SCHREIBENDEN Endpunkte werden ABSICHTLICH NICHT weitergeleitet - weder
// mit 301 noch mit 308. Ein Formular, das den Umbau in einem offenen Tab
// überdauert hat, trägt die Felder der alten getrennten Masken; auf
// /admin/contacts/update abgeschickt fehlten ihm die neuen Spalten, und der
// Kontakt käme mit leergeräumten Feldern zurück. Bei Stationen käme die
// falsche Kennung dazu. 404 heißt hier "noch einmal von vorn", und das ist
// die einzige Antwort, die nichts kaputt macht.

// Admin Horse CRUD & Merge Tool Routes
$router->get('/admin/horses', [App\Controllers\HorseController::class, 'index']);
$router->get('/admin/horses/create', [App\Controllers\HorseController::class, 'create']);
$router->post('/admin/horses/store', [App\Controllers\HorseController::class, 'store']);
$router->get('/admin/horses/edit', [App\Controllers\HorseController::class, 'edit']); // Requires ?id=
$router->post('/admin/horses/update', [App\Controllers\HorseController::class, 'update']);
// Medien je Pferd (#339). Eigene Routen, weil die Abschnitte ausserhalb des
// Stammdaten-Formulars liegen - verschachtelte <form> sind ungueltiges HTML.
$router->post('/admin/horses/media/add', [App\Controllers\HorseMediaController::class, 'add']);
$router->post('/admin/horses/media/delete', [App\Controllers\HorseMediaController::class, 'delete']);
$router->post('/admin/horses/media/main', [App\Controllers\HorseMediaController::class, 'main']);
$router->post('/admin/horses/delete', [App\Controllers\HorseController::class, 'delete']);
$router->post('/admin/horses/publish', [App\Controllers\HorseController::class, 'bulkPublish']);
// Suchendpunkt fuer Pferde (#341). Sieben Addons brachten je eine eigene
// Kopie mit; der Kern liefert jetzt eine - samt /js/horse-search.js.
$router->get('/admin/horses/search', [App\Controllers\HorseSearchController::class, 'search']);
// Dasselbe für die Kontakte im Pferdeformular.
$router->get('/admin/horses/contact-search', [App\Controllers\HorseSearchController::class, 'contacts']);

$router->get('/admin/matches', [App\Controllers\HorseController::class, 'matches']);
$router->post('/admin/matches/link', [App\Controllers\HorseController::class, 'linkMatch']);
// Dubletten-Entscheidung festhalten oder widerrufen (#355).
$router->post('/admin/matches/label', [App\Controllers\HorseController::class, 'labelMatch']);

// Pferde-Bulk-Import (CSV, #49)
$router->get('/admin/import/horses', [App\Controllers\ImportController::class, 'showForm']);
$router->post('/admin/import/horses/preview', [App\Controllers\ImportController::class, 'preview']);
$router->post('/admin/import/horses/commit', [App\Controllers\ImportController::class, 'commit']);

// Audit Log Route
$router->get('/admin/logs', [App\Controllers\AdminController::class, 'logs']);

// Admin Plugin Management Routes (#56)
$router->get('/admin/plugins', [App\Controllers\PluginController::class, 'index']);
$router->post('/admin/plugins/toggle', [App\Controllers\PluginController::class, 'toggle']);
// Deinstallation (#373). Ohne diese beiden Zeilen lieferte der gesamte Pfad
// 404 - Controller, Ansicht und Datenregister waren gebaut, aber nicht
// erreichbar, und der einzige Weg im Kern, Addon-Nutzdaten auf Knopfdruck zu
// entfernen, war tot ausgeliefert.
$router->get('/admin/plugins/uninstall', [App\Controllers\PluginController::class, 'uninstallForm']);
$router->post('/admin/plugins/uninstall', [App\Controllers\PluginController::class, 'uninstall']);

// Addon-Store: Installation aus registrierten GitHub-Repos (siehe docs/plugin-system-plan.md, Phase 3)
$router->get('/admin/plugins/store', [App\Controllers\AddonStoreController::class, 'index']);
$router->post('/admin/plugins/store/add-repo', [App\Controllers\AddonStoreController::class, 'addRepo']);
$router->post('/admin/plugins/store/remove-repo', [App\Controllers\AddonStoreController::class, 'removeRepo']);
$router->post('/admin/plugins/store/install', [App\Controllers\AddonStoreController::class, 'install']);

// Admin Gruppen-/Berechtigungsverwaltung (#66)
$router->get('/admin/groups', [App\Controllers\GroupController::class, 'index']);
$router->post('/admin/groups/create', [App\Controllers\GroupController::class, 'createGroup']);
$router->post('/admin/groups/delete', [App\Controllers\GroupController::class, 'deleteGroup']);
$router->post('/admin/groups/permissions', [App\Controllers\GroupController::class, 'updatePermissions']);
$router->post('/admin/groups/require-2fa', [App\Controllers\GroupController::class, 'updateRequire2fa']);
$router->post('/admin/groups/copy-permissions', [App\Controllers\GroupController::class, 'copyPermissions']);

// Admin Cron-/Scheduler-Verwaltung (#67)
$router->get('/admin/cron', [App\Controllers\AdminController::class, 'cronSettings']);
$router->post('/admin/cron/regenerate-secret', [App\Controllers\AdminController::class, 'regenerateCronSecret']);
$router->post('/admin/cron/run-now', [App\Controllers\AdminController::class, 'runCronNow']);

// Öffentlicher, durch ein Secret geschützter Cron-Auslöse-Endpunkt (#67) - siehe
// App\Controllers\CronController und App\Service\Scheduler. Bewusst ohne
// Admin-Login erreichbar, da System-Cron keine Session mitbringen kann.
$router->get('/cron/run', [App\Controllers\CronController::class, 'run'], head: false);
$router->post('/cron/run', [App\Controllers\CronController::class, 'run']);

// Admin Backup-Verwaltung (#59)
// Automatisches Update (#85; manuell oder - seit #290 - unbeaufsichtigt per
// Cron, in beiden Fällen mit Pflicht-Backup)
$router->get('/admin/updates', [App\Controllers\UpdateController::class, 'index']);
$router->post('/admin/updates/run', [App\Controllers\UpdateController::class, 'run']);
$router->post('/admin/updates/channel', [App\Controllers\UpdateController::class, 'saveChannel']);
$router->post('/admin/updates/automation', [App\Controllers\UpdateController::class, 'saveAutomation']);
$router->post('/admin/updates/addon', [App\Controllers\UpdateController::class, 'updateAddon']);
// Integritaetspruefung und Selbstreparatur des Codebaums (#403).
$router->post('/admin/updates/integritaet', [App\Controllers\UpdateController::class, 'pruefeIntegritaet']);
$router->post('/admin/updates/reparieren', [App\Controllers\UpdateController::class, 'repariere']);

$router->get('/admin/backups', [App\Controllers\AdminController::class, 'backupSettings']);
$router->post('/admin/backups', [App\Controllers\AdminController::class, 'updateBackupSettings']);
$router->post('/admin/backups/test', [App\Controllers\AdminController::class, 'testBackup']);

// Admin E-Mail-Digest-Verwaltung (#52)
$router->get('/admin/digest', [App\Controllers\AdminController::class, 'digestSettings']);
$router->post('/admin/digest', [App\Controllers\AdminController::class, 'updateDigestSettings']);
$router->post('/admin/digest/test', [App\Controllers\AdminController::class, 'testDigest']);

// Plugin-Routen: von aktivierten Plugins über eine optionale routes()-Methode
// deklariert (siehe App\Plugin\PluginManager::registerPluginRoute()). Der
// Präfix "/plugin/<slug>/" wird dabei zwingend vom PluginManager selbst
// vorangestellt - ein Plugin kann daher nie eine der obigen Kern-Routen
// überschreiben, unabhängig davon, welchen Pfad es selbst anfordert.
foreach ($pluginManager->getPluginRoutes() as $pluginRoute) {
    if ($pluginRoute['method'] === 'POST') {
        $router->post($pluginRoute['path'], $pluginRoute['callback']);
    } else {
        // Ob ein Addon beim Aufruf etwas auslöst, weiß der Kern nicht.
        $router->get($pluginRoute['path'], $pluginRoute['callback'], head: false);
    }
}

// Adressen der Addons in der JSON-API, immer unter /api/v1/addons/<slug>/.
// Schlüssel und Recht prüft AddonApi::aufruf(), bevor das Addon läuft.
foreach ($pluginManager->getApiRoutes() as $apiRoute) {
    $router->get($apiRoute['path'], static function (int ...$ids) use ($apiRoute): void {
        App\Api\AddonApi::aufruf($apiRoute, ...$ids);
    });
}

// Dispatch the request
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$router->dispatch($requestUri, $requestMethod);
