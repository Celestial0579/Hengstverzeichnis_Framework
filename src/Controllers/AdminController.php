<?php
// src/Controllers/AdminController.php

namespace App\Controllers;

use App\Database;

class AdminController extends BaseController {

    public function __construct() {
        parent::__construct();
        $this->checkAuth();
    }



    public function dashboard(): void {
        // Plugin-Hook (#56): Erweiterungspunkt für zusätzliche Kacheln im Dashboard.
        // Erwartetes Format je Eintrag: ['url' => string, 'label' => string, 'icon' => string].
        $pluginTiles = $this->hooks()->applyFilters('admin.dashboard_tiles', []);

        $this->render('admin_dashboard', [
            'title' => 'Admin Dashboard',
            'pluginTiles' => $pluginTiles,
            'canViewHorses' => $this->hasPermission('horses', 'view'),
            // Eine Kachel statt der frueheren zwei (#336): Personen und
            // Deckstationen sind ein Bereich, also auch ein Recht.
            'canViewContacts' => $this->hasPermission('contacts', 'view'),
            // Pferdefotos ohne eigenes Volume im Container (Audit M31). Die
            // Route /admin erreicht jedes angemeldete Konto, der Hinweis
            // (samt docker-Befehlen) gehört aber nur vor Administratoren.
            'ablageWarnung' => $this->isAdmin()
                ? \App\Helper\ContainerAblage::warnung(\App\Helper\HorseImagePath::dir())
                : null,
        ]);
    }

    public function settings(): void {
        $this->requireAdmin();

        // Nur Meldungen aus dieser Liste - $_GET wird nicht reflektiert
        // (Audit N85, Muster wie mailSettings()).
        $logoHinweis = 'Die übrigen Einstellungen wurden gespeichert, das Logo jedoch nicht: ';
        $errorMessages = [
            'logo_type' => $logoHinweis . 'Nur PNG, JPG und WEBP sind erlaubt (SVG aus Sicherheitsgründen nicht).',
            'logo_size' => $logoHinweis . 'Die Datei ist größer als 5 MB.',
            'logo_upload' => $logoHinweis . 'Der Upload ist fehlgeschlagen. Bitte erneut versuchen.',
        ];

        $this->render('admin_settings', [
            'title' => 'Branding Einstellungen',
            'error' => $errorMessages[$_GET['error'] ?? ''] ?? null,
        ]);
    }

    public function updateSettings(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $db = Database::getInstance();

        // Farbwerte landen in layout.php in einem <style>-Block - htmlspecialchars()
        // ist dort der falsche Sanitizer für den CSS-Kontext, daher hier strikt auf
        // Hex-Farbcodes einschränken (ungültige Werte fallen auf den Default zurück).
        $sanitizeColor = static function (string $value, string $default): string {
            $value = trim($value);
            return preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) ? $value : $default;
        };

        // 1. Text settings
        $settingsToUpdate = [
            'site_name' => trim($_POST['site_name'] ?? ''),
            'copyright_holder' => trim($_POST['copyright_holder'] ?? ''),
            'primary_color' => $sanitizeColor($_POST['primary_color'] ?? '', '#2a52be'),
            'secondary_color' => $sanitizeColor($_POST['secondary_color'] ?? '', '#4b6bba'),
            'home_title' => trim($_POST['home_title'] ?? ''),
            'home_text' => trim($_POST['home_text'] ?? ''),
            'impressum_text' => trim($_POST['impressum_text'] ?? ''),
            'datenschutz_text' => trim($_POST['datenschutz_text'] ?? '')
        ];

        foreach ($settingsToUpdate as $key => $value) {
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }

        // 2. Handle Logo Removal if requested
        if (!empty($_POST['remove_logo'])) {
            $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'site_logo'");
            $stmt->execute();
            $oldLogo = $stmt->fetchColumn();

            if ($oldLogo && str_starts_with($oldLogo, '/uploads/branding/')) {
                $filePath = __DIR__ . '/../../public' . $oldLogo;
                if (file_exists($filePath)) @unlink($filePath);
            }

            $stmt = $db->prepare("DELETE FROM settings WHERE setting_key IN ('site_logo', 'logo_url')");
            $stmt->execute();
        }

        // 3. Neues Logo (Audit N85). Die Textfelder oben sind bereits
        // gespeichert; ein abgelehntes Logo meldet einen Fehler, statt still
        // verworfen zu werden und "gespeichert" anzuzeigen.
        $logoFehler = $this->logoUebernehmen($db, $_FILES['logo_file'] ?? null);

        \App\Service\AuditLogger::log(
            "Branding-Einstellungen aktualisiert",
            "settings",
            "Verbandsname: " . ($settingsToUpdate['site_name'] ?? '') . ($logoFehler !== null ? " - Logo abgelehnt ({$logoFehler})" : '')
        );

        header("Location: /admin/settings?" . ($logoFehler === null ? 'success=1' : 'error=' . $logoFehler));
        exit;
    }

    /** Höchstgröße des Verbandslogos. */
    private const LOGO_MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Übernimmt ein hochgeladenes Logo und liefert null - oder den Grund der
     * Ablehnung ('logo_size', 'logo_type', 'logo_upload'). Kein Upload ist
     * kein Fehler.
     *
     * SVG bewusst nicht erlaubt: kann eingebettete <script>-Tags enthalten,
     * die bei direktem Aufruf der Datei-URL im Browser ausgeführt würden.
     * Der Typ kommt aus dem Inhalt (finfo), nicht aus dem Dateinamen oder
     * dem vom Browser gemeldeten Content-Type.
     *
     * @param mixed $file Eintrag aus $_FILES
     */
    private function logoUebernehmen(\PDO $db, $file): ?string {
        if (!is_array($file) || !isset($file['error']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $fehler = (int)$file['error'];
        $groesse = (int)($file['size'] ?? 0);
        if ($fehler === UPLOAD_ERR_INI_SIZE || $fehler === UPLOAD_ERR_FORM_SIZE || $groesse > self::LOGO_MAX_BYTES) {
            return 'logo_size';
        }
        if ($fehler !== UPLOAD_ERR_OK || $groesse === 0 || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            return 'logo_upload';
        }

        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!is_string($mime) || !isset($allowedMimeTypes[$mime])) {
            return 'logo_type';
        }

        $uploadDir = __DIR__ . '/../../public/uploads/branding/';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            return 'logo_upload';
        }

        // Metadaten entfernen, BEVOR die Datei im Webroot liegt (Audit M21):
        // Das Logo wird ohne jede Prüfung öffentlich ausgeliefert, samt GPS,
        // Kamera und Aufnahmezeit, wenn es als Foto entstanden ist. Ein Aufbau,
        // den der Parser nicht lesen kann, wird abgelehnt - das alte Logo
        // bleibt.
        $inhalt = @file_get_contents($file['tmp_name']);
        $inhalt = $inhalt === false ? null : \App\Service\BildMetadaten::bereinigeBytes($inhalt);
        if ($inhalt === null) {
            @unlink($file['tmp_name']);
            return 'logo_type';
        }

        $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimeTypes[$mime];
        if (!\App\Helper\AtomicFile::write($uploadDir . $filename, $inhalt, 0644)) {
            return 'logo_upload';
        }
        @unlink($file['tmp_name']);

        $newLogoUrl = '/uploads/branding/' . $filename;
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('site_logo', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$newLogoUrl, $newLogoUrl]);
        return null;
    }

    /**
     * IDs der Gruppen, die an `horses` oder `contacts` eine Aktion aus
     * PermissionRegistry::INTERNAL_ACCESS_ACTIONS besitzen.
     *
     * @return array<int, int>
     */
    private static function gruppenMitInternerEinsicht(): array {
        $aktionen = \App\Permission\PermissionRegistry::INTERNAL_ACCESS_ACTIONS;
        $platzhalter = implode(',', array_fill(0, count($aktionen), '?'));
        $stmt = Database::getInstance()->prepare(
            "SELECT DISTINCT group_id FROM group_permissions
             WHERE module IN ('horses', 'contacts') AND action IN ({$platzhalter})"
        );
        $stmt->execute($aktionen);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function systemSettings(): void {
        $this->requireAdmin();

        $trustedProxiesFromEnv = getenv('TRUSTED_PROXIES') !== false;
        $trackingDomainsFromEnv = getenv('TRACKING_DOMAINS') !== false;
        $this->render('admin_system_settings', [
            'title' => 'Systemeinstellungen',
            'trustedProxies' => $trustedProxiesFromEnv ? getenv('TRUSTED_PROXIES') : (SetupController::readDbConfig()['trusted_proxies'] ?? ''),
            'trustedProxiesFromEnv' => $trustedProxiesFromEnv,
            'trackingDomains' => $trackingDomainsFromEnv ? getenv('TRACKING_DOMAINS') : (SetupController::readDbConfig()['tracking_domains'] ?? ''),
            'trackingDomainsFromEnv' => $trackingDomainsFromEnv,
            'availableLocales' => \App\I18n\Translator::getAvailableLocales(),
            'registeredFeatures' => \App\Permission\FeatureRegistry::all(),
            // Für die Standard-Gruppe der Selfservice-Registrierung (#83):
            // admin/public sind serverseitig nie zulässig, siehe
            // RegistrationController::assignDefaultGroup().
            'registrationGroups' => Database::getInstance()
                ->query("SELECT id, name FROM `groups` WHERE slug NOT IN ('admin', 'public') ORDER BY name ASC")
                ->fetchAll(),
            // Gruppen mit interner Einsicht in Pferde oder Kontakte (Audit
            // M10/M13) - als Standardgruppe der Selbstregistrierung gäben sie
            // jedem, der sich registriert, Unveröffentlichtes und private
            // Kontaktdaten. Die Auswahl markiert sie.
            'registrationGroupsIntern' => self::gruppenMitInternerEinsicht(),
        ]);
    }

    public function updateSystemSettings(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $db = Database::getInstance();

        $baseUrl = trim($_POST['base_url'] ?? '');
        $isHttpWarning = false;

        if ($baseUrl !== '') {
            // Prüfung und Begründung stehen in App\Security\BaseUrl::normalize()
            // - dieselbe Regel gilt im Einrichtungsassistenten (Audit M6).
            // Gespeichert wird der GEPRÜFTE Wert, nicht die Eingabe.
            $geprueft = \App\Security\BaseUrl::normalize($baseUrl);
            if ($geprueft === null) {
                header("Location: /admin/system-settings?error=invalid_base_url");
                exit;
            }
            $isHttpWarning = strtolower((string)(parse_url($geprueft, PHP_URL_SCHEME) ?? '')) === 'http';
            $baseUrl = $geprueft;
        }

        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('base_url', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$baseUrl, $baseUrl]);

        \App\Service\AuditLogger::log("Systemeinstellungen aktualisiert", "settings", "Stamm-URL: " . $baseUrl);

        // Standardsprache (#48): fällt auf 'de' zurück, falls ein unbekannter
        // Wert übermittelt wird (z. B. manipuliertes Formular) - fail-safe statt
        // Fehlerseite, da eine falsche Sprache keine sicherheitsrelevante Wirkung hat.
        $language = trim($_POST['language'] ?? 'de');
        if (!isset(\App\I18n\Translator::getAvailableLocales()[$language])) {
            $language = 'de';
        }
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('language', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$language, $language]);
        \App\Service\AuditLogger::log("Systemeinstellungen aktualisiert", "settings", "Standardsprache: " . $language);

        // Aktive Sprachen (#198): Teilmenge der verfügbaren Locales, die im
        // Sprachumschalter angeboten wird. Unbekannte Codes werden verworfen;
        // sind alle Sprachen gewählt, wird leer gespeichert ("alle"), damit
        // künftig ergänzte Sprachen nicht still deaktiviert starten. de und
        // die Standardsprache erzwingt Translator::activeLocales() ohnehin.
        $available = \App\I18n\Translator::getAvailableLocales();
        $requestedActive = $_POST['active_locales'] ?? [];
        $activeCodes = [];
        if (is_array($requestedActive)) {
            foreach (array_keys($available) as $code) {
                if (in_array($code, $requestedActive, true)) {
                    $activeCodes[] = $code;
                }
            }
        }
        $activeValue = count($activeCodes) >= count($available) ? '' : implode(',', $activeCodes);
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('active_locales', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$activeValue, $activeValue]);
        \App\Service\AuditLogger::log(
            "Systemeinstellungen aktualisiert",
            "settings",
            "Aktive Sprachen: " . ($activeValue !== '' ? $activeValue : 'alle')
        );

        // Trusted Proxies: nur verarbeiten, wenn nicht bereits per Env-Var vorgegeben
        // (sonst hätte eine Änderung hier ohnehin keine Wirkung, siehe config/config.php).
        $trustedProxiesError = null;
        if (getenv('TRUSTED_PROXIES') === false) {
            $trustedProxiesRaw = trim($_POST['trusted_proxies'] ?? '');
            $entries = $trustedProxiesRaw === '' ? [] : array_map('trim', explode(',', $trustedProxiesRaw));
            foreach ($entries as $entry) {
                if ($entry === '' || \App\Security\ClientIp::isValidProxyEntry($entry)) {
                    continue;
                }
                $trustedProxiesError = $entry;
                break;
            }

            if ($trustedProxiesError === null) {
                $normalized = implode(',', array_filter($entries, fn($e) => $e !== ''));
                if (!SetupController::writeDbConfigValue('trusted_proxies', $normalized)) {
                    header("Location: /admin/system-settings?error=trusted_proxies_write_failed");
                    exit;
                }
                \App\Service\AuditLogger::log("Trusted Proxies aktualisiert", "security", "Wert: " . ($normalized !== '' ? $normalized : '(leer)'));
            }
        }

        // Selfservice-Registrierung (#83): globaler Schalter (Default aus) und
        // Standard-Gruppe für neue Konten. admin/public sind als Standard-
        // Gruppe serverseitig ausgeschlossen (fail-safe: ungültige Werte
        // werden als "keine Gruppe" gespeichert).
        // Vorschaubilder (#397). Ohne GD wird der Schalter im Formular
        // `disabled` gerendert und kommt gar nicht erst mit - der Wert bliebe
        // dann still auf 0 stehen, was richtig ist. Gespeichert wird er
        // trotzdem nur, wenn GD da ist: Sonst traegt die Datenbank eine
        // Zusage, die diese Installation nicht halten kann, und ein spaeteres
        // Nachruesten von GD schaltete das Verhalten unangekuendigt um.
        if (\App\Service\Thumbnails::gdVorhanden()) {
            $thumbnails = !empty($_POST['horse_thumbnails']) ? '1' : '0';
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('horse_thumbnails', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$thumbnails, $thumbnails]);
        }

        // Öffentliche Anzeige: zwei Schalter, beide im Standard aus.
        foreach (['pedigree_name_unpublished', 'embed_horse_detail'] as $schalter) {
            $wert = !empty($_POST[$schalter]) ? '1' : '0';
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$schalter, $wert, $wert]);
        }

        $registrationEnabled = !empty($_POST['registration_enabled']) ? '1' : '0';
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('registration_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$registrationEnabled, $registrationEnabled]);

        $registrationGroup = (string)(int)($_POST['registration_default_group'] ?? 0);
        if ($registrationGroup !== '0') {
            $stmt = $db->prepare("SELECT id FROM `groups` WHERE id = ? AND slug NOT IN ('admin', 'public')");
            $stmt->execute([(int)$registrationGroup]);
            if ($stmt->fetchColumn() === false) {
                $registrationGroup = '0';
            }
        }
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('registration_default_group', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$registrationGroup, $registrationGroup]);
        \App\Service\AuditLogger::log("Systemeinstellungen aktualisiert", "settings", "Selfservice-Registrierung: " . ($registrationEnabled === '1' ? 'aktiviert' : 'deaktiviert') . ", Standard-Gruppe: {$registrationGroup}"
            . ", unveröffentlichte Vorfahren im Stammbaum: " . (!empty($_POST['pedigree_name_unpublished']) ? 'mit Namen' : 'verborgen')
            . ", Pferdeseite im Rahmen: " . (!empty($_POST['embed_horse_detail']) ? 'ja' : 'nein'));

        // Sichtbarkeit von Zusatzfunktionen (#57): pro registrierter Funktion
        // 'public' oder 'members' - nur bekannte Schlüssel/Werte werden
        // übernommen (fail-safe gegen manipulierte Formulare), die
        // Leseberechtigung pro Gruppe wird separat in /admin/groups gepflegt.
        $featureVisibility = $_POST['feature_visibility'] ?? [];
        if (is_array($featureVisibility)) {
            foreach (\App\Permission\FeatureRegistry::all() as $featureKey => $featureDef) {
                $chosen = $featureVisibility[$featureKey] ?? null;
                if (!in_array($chosen, [\App\Permission\FeatureRegistry::VISIBILITY_PUBLIC, \App\Permission\FeatureRegistry::VISIBILITY_MEMBERS], true)) {
                    continue;
                }
                $settingKey = \App\Permission\FeatureRegistry::settingKey($featureKey);
                $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$settingKey, $chosen, $chosen]);
                \App\Service\AuditLogger::log("Sichtbarkeit einer Zusatzfunktion geändert", "settings", "{$featureKey}: {$chosen}");
            }
        }

        // Spam-Schutz des öffentlichen DSGVO-Formulars (#258): Anbieterauswahl.
        // Übernommen wird nur ein bekannter Anbieter - 'builtin' aus dem Kern
        // plus alles, was ein Addon über den Filter captcha.providers meldet.
        // Ein unbekannter Wert fällt auf 'builtin' zurück, statt gespeichert zu
        // werden; sonst stünde nach dem Deaktivieren eines Addons ein toter
        // Anbietername in den Einstellungen.
        $captchaProvider = trim($_POST['captcha_provider'] ?? '');
        if (!isset(\App\Security\Captcha::availableProviders()[$captchaProvider])) {
            $captchaProvider = \App\Security\Captcha::PROVIDER_BUILTIN;
        }
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('captcha_provider', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$captchaProvider, $captchaProvider]);
        \App\Service\AuditLogger::log("Spam-Schutz geändert (Vorgabe)", "security", "CAPTCHA-Anbieter: {$captchaProvider}");

        // Abweichende Wahl je Formular (#351).
        //
        // Zwei Positivlisten, nicht eine: Der KONTEXT muss angemeldet sein
        // (CaptchaContext), der ANBIETER muss existieren (Captcha). Ein
        // unbekannter Kontext würde sonst einen Einstellungsschlüssel
        // erzeugen, den niemand mehr findet und den keine Oberfläche je
        // wieder anzeigt - ein Wert, der wirkt und unsichtbar ist.
        //
        // Ein leerer Wert LÖSCHT den Eintrag, statt ihn auf '' zu setzen:
        // "es gilt die Vorgabe" ist die Abwesenheit einer Entscheidung, kein
        // eigener Zustand.
        $kontextWahl = $_POST['captcha_context'] ?? [];
        if (is_array($kontextWahl)) {
            $bekannteKontexte = \App\Security\CaptchaContext::all();
            $verfuegbar = \App\Security\Captcha::availableProviders();
            $geaendert = [];
            foreach ($kontextWahl as $kontext => $anbieter) {
                if (!is_string($kontext) || !isset($bekannteKontexte[$kontext])) {
                    continue;
                }
                $schluessel = \App\Security\CaptchaContext::settingKey($kontext);
                $anbieter = is_string($anbieter) ? trim($anbieter) : '';

                if ($anbieter === '' || !isset($verfuegbar[$anbieter])) {
                    $db->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$schluessel]);
                    continue;
                }

                $db->prepare(
                    "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
                )->execute([$schluessel, $anbieter]);
                $geaendert[] = "{$kontext}={$anbieter}";
            }
            if ($geaendert !== []) {
                \App\Service\AuditLogger::log(
                    "Spam-Schutz je Formular geändert",
                    "security",
                    implode(', ', $geaendert)
                );
            }
        }

        // Tracking-Code (Matomo/Google Analytics o. ä.): rohes HTML/JS-Snippet, wird
        // absichtlich unescaped in layout.php ausgegeben - Admin-only vertrauenswürdige
        // Eingabe (requireAdmin() oben), siehe layout.php für die Begründung.
        $trackingCode = trim($_POST['tracking_code'] ?? '');
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('tracking_code', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$trackingCode, $trackingCode]);
        \App\Service\AuditLogger::log("Systemeinstellungen aktualisiert", "settings", "Tracking-Code " . ($trackingCode !== '' ? 'gesetzt' : 'entfernt'));

        // Tracking-Domains: nur verarbeiten, wenn nicht bereits per Env-Var vorgegeben
        // (sonst hätte eine Änderung hier ohnehin keine Wirkung, siehe config/config.php).
        // Nur echte https://-Origins ohne Pfad werden akzeptiert, da dieser Wert direkt
        // in die Content-Security-Policy einfließt (siehe config/config.php).
        $trackingDomainsError = null;
        if (getenv('TRACKING_DOMAINS') === false) {
            $trackingDomainsRaw = trim($_POST['tracking_domains'] ?? '');
            $domainEntries = $trackingDomainsRaw === '' ? [] : array_map('trim', explode(',', $trackingDomainsRaw));
            foreach ($domainEntries as $entry) {
                if ($entry === '' || preg_match('#^https://[a-zA-Z0-9.-]+(:\d+)?$#', $entry) === 1) {
                    continue;
                }
                $trackingDomainsError = $entry;
                break;
            }

            if ($trackingDomainsError === null) {
                $normalizedDomains = implode(',', array_filter($domainEntries, fn($e) => $e !== ''));
                if (!SetupController::writeDbConfigValue('tracking_domains', $normalizedDomains)) {
                    header("Location: /admin/system-settings?error=tracking_domains_write_failed");
                    exit;
                }
                \App\Service\AuditLogger::log("Tracking-Domains aktualisiert", "security", "Wert: " . ($normalizedDomains !== '' ? $normalizedDomains : '(leer)'));
            }
        }

        $redirectUrl = "/admin/system-settings?success=1" . ($isHttpWarning ? "&warning=http_unencrypted" : "") . ($trustedProxiesError !== null ? "&error=trusted_proxies_invalid&invalid_entry=" . urlencode($trustedProxiesError) : "") . ($trackingDomainsError !== null ? "&error=tracking_domains_invalid&invalid_entry=" . urlencode($trackingDomainsError) : "");
        header("Location: " . $redirectUrl);
        exit;
    }

    /** Die Mail-/SMTP-Einstellungen, wie sie in `settings` stehen. */
    private function ladeMailSettings(): array {
        $stmt = Database::getInstance()->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'mail_%' OR setting_key LIKE 'smtp_%' OR setting_key = 'admin_notification_email'");
        $settings = [];
        foreach ($stmt->fetchAll() as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
        }
        return $settings;
    }

    public function mailSettings(): void {
        $this->requireAdmin();
        $settings = $this->ladeMailSettings();

        $errorMessages = [
            'invalid_mail_from_email' => 'Ungültiges Format der Absender-E-Mail-Adresse. Es wurden keine Änderungen gespeichert.',
            'invalid_admin_notification_email' => 'Ungültiges Format der Admin-Benachrichtigungs-E-Mail-Adresse. Es wurden keine Änderungen gespeichert.',
        ];

        $this->render('admin_mail_settings', [
            'title' => 'E-Mail & SMTP Einstellungen',
            'settings' => $settings,
            'error' => $errorMessages[$_GET['error'] ?? ''] ?? null
        ]);
    }

    public function updateMailSettings(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $encryption = strtolower(trim($_POST['smtp_encryption'] ?? 'tls'));
        if (!in_array($encryption, ['ssl', 'tls'], true)) {
            $encryption = 'tls'; // Enforce SSL or TLS only!
        }

        $mailDriver = trim($_POST['mail_driver'] ?? 'smtp');
        $smtpHost = trim($_POST['smtp_host'] ?? '');
        $smtpPort = (int)($_POST['smtp_port'] ?? 587);
        $smtpUser = trim($_POST['smtp_user'] ?? '');
        $mailFromEmail = trim($_POST['mail_from_email'] ?? '');
        $mailFromName = trim($_POST['mail_from_name'] ?? '');
        $adminNotificationEmail = trim($_POST['admin_notification_email'] ?? '');

        if ($mailFromEmail !== '' && filter_var($mailFromEmail, FILTER_VALIDATE_EMAIL) === false) {
            header("Location: /admin/mail-settings?error=invalid_mail_from_email");
            exit;
        }
        if ($adminNotificationEmail !== '' && filter_var($adminNotificationEmail, FILTER_VALIDATE_EMAIL) === false) {
            header("Location: /admin/mail-settings?error=invalid_admin_notification_email");
            exit;
        }

        $db = Database::getInstance();

        $settings = [
            'mail_driver' => $mailDriver,
            'smtp_host' => $smtpHost,
            'smtp_port' => $smtpPort,
            'smtp_encryption' => $encryption,
            'smtp_user' => $smtpUser,
            'mail_from_email' => $mailFromEmail,
            'mail_from_name' => $mailFromName,
            'admin_notification_email' => $adminNotificationEmail
        ];

        // Encrypt SMTP password if updated
        $passwortGeaendert = !empty($_POST['smtp_pass']);
        if ($passwortGeaendert) {
            $settings['smtp_pass'] = \App\Security\Crypto::encrypt($_POST['smtp_pass']);
        }

        // Altwerte erst nach der Validierung: Ein abgelehnter Versuch ändert
        // nichts und erzeugt keinen Eintrag.
        $alt = $this->ladeMailSettings();

        foreach ($settings as $key => $val) {
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $val, $val]);
        }

        // Audit N6: Wer Host, Benutzer oder Absender umstellt, kann jede
        // Mail des Systems - Reset-Links, Anmeldecodes - über ein fremdes
        // Relay leiten. Das muss nachvollziehbar sein. Die Adressen hier sind
        // Betriebs- und Funktionsadressen, keine Kontaktdaten (vgl. N45).
        // Vom Passwort steht nur, OB es geändert wurde - weder Klartext noch
        // Chiffrat. (string)-Vergleich: smtp_port wird als int geschrieben
        // und als String gelesen, sonst entstünde ein Scheindiff.
        $kuerzen = static fn(string $w): string => mb_strlen($w) > 200 ? mb_substr($w, 0, 200) . '…' : $w;
        $diff = [];
        foreach ($settings as $key => $neu) {
            if ($key === 'smtp_pass') {
                continue;
            }
            $vorher = (string)($alt[$key] ?? '');
            if ($vorher !== (string)$neu) {
                $diff[] = $key . ': "' . $kuerzen($vorher) . '" → "' . $kuerzen((string)$neu) . '"';
            }
        }
        \App\Service\AuditLogger::log(
            'Mail-Einstellungen aktualisiert',
            'settings',
            'Geändert: ' . ($diff === [] ? 'keine' : implode(', ', $diff))
                . '; Passwort geändert: ' . ($passwortGeaendert ? 'ja' : 'nein')
        );

        header("Location: /admin/mail-settings?success=saved");
        exit;
    }

    public function testMail(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $testEmail = trim($_POST['test_email'] ?? '');
        if (empty($testEmail) || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT setting_key, setting_value FROM settings");
            $rows = $stmt->fetchAll();
            $settings = [];
            foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];

            $this->render('admin_mail_settings', [
                'title' => 'E-Mail & SMTP Einstellungen',
                'settings' => $settings,
                'error' => 'Bitte eine gültige Empfänger-E-Mail-Adresse für den Test eingeben.'
            ]);
            return;
        }

        $mailer = new \App\Service\Mailer();
        $sent = $mailer->send($testEmail, 'Test E-Mail - Hengstverzeichnis Framework', '<p>Hallo!</p><p>Dies ist eine erfolgreiche Test-E-Mail Ihres Verbandsportals.</p>');

        if ($sent) {
            header("Location: /admin/mail-settings?success=test_sent");
            exit;
        }

        $db = Database::getInstance();
        $stmt = $db->query("SELECT setting_key, setting_value FROM settings");
        $rows = $stmt->fetchAll();
        $settings = [];
        foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];

        $this->render('admin_mail_settings', [
            'title' => 'E-Mail & SMTP Einstellungen',
            'settings' => $settings,
            'error' => 'Der E-Mail-Versand ist fehlgeschlagen. Bitte überprüfen Sie die SMTP-Serverdaten, den Port (465/587) und das Passwort in den Server-Logs.'
        ]);
    }

    public function resetSystem(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $confirmText = trim($_POST['confirm_text'] ?? '');
        if ($confirmText !== 'RESET') {
            header("Location: /admin/system-settings?error=reset_confirm_failed");
            exit;
        }

        $db = Database::getInstance();

        // Reset-Vorgang protokollieren, bevor die Daten gelöscht werden
        // (Audit-Log bleibt über Resets hinweg erhalten). Der Eintrag nennt,
        // WAS geleert wird (Audit N79) - nach dem Reset ist das die einzige
        // Spur davon.
        $tabellen = \App\Service\SystemReset::tabellen($db);
        $detail = sprintf(
            "Auf Werkseinstellungen zurückgesetzt, alle Anmeldungen beendet. Geleert - Kern: %s; Addons: %s; Altbestand: %s.%s",
            implode(', ', $tabellen['kern']),
            $tabellen['addons'] === [] ? '-' : implode(', ', $tabellen['addons']),
            $tabellen['altbestand'] === [] ? '-' : implode(', ', $tabellen['altbestand']),
            $tabellen['uebersprungen'] === [] ? '' : ' Übersprungen (unzulässiger Name): ' . implode(', ', $tabellen['uebersprungen']) . '.'
        );
        \App\Service\AuditLogger::log("System zurückgesetzt (Reset)", "settings", $detail);

        // Welche Tabellen geleert werden und warum, steht in SystemReset -
        // die Liste ist mit database/reset.php geteilt, damit die beiden
        // Reset-Wege nicht wieder auseinanderlaufen (#118, #336, #451).
        \App\Service\SystemReset::truncateAll($db);

        // Optionally remove db_config.php to force full database re-setup
        $dbConfigFile = __DIR__ . '/../../config/db_config.php';
        if (file_exists($dbConfigFile)) {
            @unlink($dbConfigFile);
        }

        // Destroy session and redirect to setup wizard
        session_destroy();
        header("Location: /setup?reset=completed");
        exit;
    }

    /**
     * Cron-/Scheduler-Verwaltung (#67, siehe App\Service\Scheduler): zeigt das
     * für den externen Auslöse-Endpunkt (/cron/run) konfigurierte Secret sowie
     * alle aktuell registrierten Aufgaben inkl. letztem Ausführungszeitpunkt.
     */
    public function cronSettings(): void {
        $this->requireAdmin();

        $this->render('admin_cron_settings', [
            'title' => 'Automatisierung (Cron)',
            'cronSecret' => $this->settings['cron_secret'] ?? '',
            'tasks' => \App\Service\Scheduler::registeredTasks(),
        ]);
    }

    /**
     * Erzeugt ein neues zufälliges Cron-Secret und ersetzt ein zuvor gesetztes -
     * z. B. beim ersten Einrichten oder falls das alte versehentlich in einem
     * öffentlich einsehbaren Skript/Log gelandet ist.
     */
    public function regenerateCronSecret(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $secret = bin2hex(random_bytes(32));
        $db = Database::getInstance();
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('cron_secret', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$secret, $secret]);

        \App\Service\AuditLogger::log("Cron-Secret neu generiert", "settings");

        header("Location: /admin/cron?success=secret_regenerated");
        exit;
    }

    /**
     * Löst alle fälligen registrierten Cron-Aufgaben manuell aus - Alternative
     * für Betreiber ohne Zugriff auf einen System-Cron (analog zum in #85
     * diskutierten "Jetzt aktualisieren"-Ansatz für ein manuell im Admin-Bereich
     * angestoßenes Update ohne vollständige Cron-Infrastruktur).
     */
    public function runCronNow(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        // Der Lauf hat kein Zeitlimit mehr (Audit M39). Ohne diese Freigabe
        // hielte er die Session-Datei gesperrt, und jeder andere Tab des
        // Admins hinge bis zum Ende. Danach wird $_SESSION nur noch gelesen
        // (AuditLogger); die Weiterleitung trägt alles im Query-String.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ran = [];
        $skipped = [];
        foreach (\App\Service\Scheduler::runDue() as $result) {
            if ($result['status'] === 'skipped') {
                $skipped[] = $result['name'];
            } else {
                $ran[] = $result['name'];
            }
        }

        $detail = count($ran) . " fällige Aufgabe(n) ausgeführt: " . implode(', ', $ran);
        if ($skipped !== []) {
            $detail .= "; übersprungen (laufen bereits): " . implode(', ', $skipped);
        }
        \App\Service\AuditLogger::log("Cron-Aufgaben manuell ausgelöst", "cron", $detail);

        $location = "/admin/cron?success=run_now&ran=" . count($ran);
        if ($skipped !== []) {
            $location .= "&skipped=" . count($skipped);
        }
        header("Location: " . $location);
        exit;
    }

    /**
     * Backup-Verwaltung (#59, siehe App\Service\BackupService): S3-Zugangsdaten,
     * Intervall/Aufbewahrung konfigurieren, letzten Lauf einsehen, manuellen
     * Testlauf anstoßen. Baut auf der Cron-/Scheduler-Infrastruktur (#67) auf.
     */
    public function backupSettings(): void {
        $this->requireAdmin();

        $db = Database::getInstance();
        $stmt = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'backup_%'");
        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        $schedulerTask = null;
        foreach (\App\Service\Scheduler::registeredTasks() as $task) {
            if ($task['name'] === 'backup.external') {
                $schedulerTask = $task;
                break;
            }
        }

        $this->render('admin_backup_settings', [
            'title' => 'Backups',
            'settings' => $settings,
            'schedulerTask' => $schedulerTask,
        ]);
    }

    public function updateBackupSettings(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $db = Database::getInstance();

        // Ziel-Typ (#93): unbekannte/manipulierte Werte fallen sicher auf 's3'
        // zurück, analog zu App\Service\BackupService::targetType().
        $target = $_POST['backup_target'] ?? \App\Service\BackupService::TARGET_S3;
        if (!in_array($target, [\App\Service\BackupService::TARGET_S3, \App\Service\BackupService::TARGET_FTPS, \App\Service\BackupService::TARGET_WEBDAV], true)) {
            $target = \App\Service\BackupService::TARGET_S3;
        }

        $settings = [
            'backup_enabled' => !empty($_POST['backup_enabled']) ? '1' : '0',
            'backup_include_uploads' => !empty($_POST['backup_include_uploads']) ? '1' : '0',
            'backup_target' => $target,
            'backup_s3_endpoint' => trim($_POST['backup_s3_endpoint'] ?? ''),
            'backup_s3_region' => trim($_POST['backup_s3_region'] ?? ''),
            'backup_s3_bucket' => trim($_POST['backup_s3_bucket'] ?? ''),
            'backup_s3_access_key' => trim($_POST['backup_s3_access_key'] ?? ''),
            'backup_s3_path_style' => !empty($_POST['backup_s3_path_style']) ? '1' : '0',
            'backup_s3_use_https' => !empty($_POST['backup_s3_use_https']) ? '1' : '0',
            'backup_ftps_host' => trim($_POST['backup_ftps_host'] ?? ''),
            'backup_ftps_port' => (string)max(1, (int)($_POST['backup_ftps_port'] ?? 21)),
            'backup_ftps_user' => trim($_POST['backup_ftps_user'] ?? ''),
            'backup_ftps_path' => trim($_POST['backup_ftps_path'] ?? ''),
            'backup_webdav_url' => trim($_POST['backup_webdav_url'] ?? ''),
            'backup_webdav_user' => trim($_POST['backup_webdav_user'] ?? ''),
            // 1 bis 8760 h (Audit N67): Ein riesiger Wert ließ das Produkt
            // mit 3600 überlaufen, und jeder Request scheiterte beim
            // Anmelden der Cron-Aufgabe.
            'backup_interval_hours' => (string)\App\Service\Scheduler::clampIntervalHours($_POST['backup_interval_hours'] ?? 24),
            'backup_retention_count' => (string)max(1, (int)($_POST['backup_retention_count'] ?? 14)),
        ];

        // Passwörter/Secrets nur überschreiben, wenn tatsächlich ein neuer Wert
        // eingegeben wurde (analog zum SMTP-Passwort in updateMailSettings()) -
        // ein leeres Feld bedeutet "unverändert lassen", nicht "löschen".
        if (!empty($_POST['backup_s3_secret_key'])) {
            $settings['backup_s3_secret_key'] = \App\Security\Crypto::encrypt($_POST['backup_s3_secret_key']);
        }
        if (!empty($_POST['backup_ftps_pass'])) {
            $settings['backup_ftps_pass'] = \App\Security\Crypto::encrypt($_POST['backup_ftps_pass']);
        }
        if (!empty($_POST['backup_webdav_pass'])) {
            $settings['backup_webdav_pass'] = \App\Security\Crypto::encrypt($_POST['backup_webdav_pass']);
        }

        foreach ($settings as $key => $value) {
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }

        \App\Service\AuditLogger::log(
            "Backup-Einstellungen aktualisiert",
            "settings",
            "Aktiviert: {$settings['backup_enabled']}, Ziel: {$target}"
        );

        header("Location: /admin/backups?success=1");
        exit;
    }

    /**
     * Löst einen sofortigen Backup-Lauf aus, unabhängig vom konfigurierten
     * Intervall - z. B. um eine neue S3-Konfiguration direkt zu testen.
     */
    public function testBackup(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        try {
            \App\Service\BackupService::run();
            header("Location: /admin/backups?success=backup_run");
        } catch (\Throwable $e) {
            header("Location: /admin/backups?error=" . urlencode($e->getMessage()));
        }
        exit;
    }

    /**
     * E-Mail-Digest-Verwaltung (#52, siehe App\Service\DigestService):
     * periodische Zusammenfassung offener Blutlinien-Match-Vorschläge und
     * bald ablaufender Papierkorb-Fristen an Admins/Editoren. Baut auf der
     * Cron-/Scheduler-Infrastruktur (#67) auf.
     */
    public function digestSettings(): void {
        $this->requireAdmin();

        $db = Database::getInstance();
        $stmt = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'digest_%'");
        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        $schedulerTask = null;
        foreach (\App\Service\Scheduler::registeredTasks() as $task) {
            if ($task['name'] === 'digest.admin_editor') {
                $schedulerTask = $task;
                break;
            }
        }

        $this->render('admin_digest_settings', [
            'title' => 'E-Mail-Digest',
            'settings' => $settings,
            'schedulerTask' => $schedulerTask,
            // Empfängergruppen wählbar: alle Gruppen zur Auswahl plus die
            // aktuell wirksame Auswahl (Standard admin+editor, siehe
            // DigestService::recipientGroupSlugs()).
            'allGroups' => $db->query("SELECT slug, name, is_builtin FROM `groups` ORDER BY is_builtin DESC, name ASC")->fetchAll(),
            'recipientGroupSlugs' => \App\Service\DigestService::recipientGroupSlugs(),
        ]);
    }

    public function updateDigestSettings(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        $db = Database::getInstance();

        // Empfängergruppen: nur existierende Slugs übernehmen (manipuliertes
        // Formular fail-safe). Ohne Auswahl wird abgelehnt statt still auf
        // niemanden zu versenden - ein leerer Digest-Verteiler wäre sonst
        // erst am nächsten fehlgeschlagenen Lauf aufgefallen.
        $knownSlugs = array_column(
            $db->query("SELECT slug FROM `groups`")->fetchAll(),
            'slug'
        );
        $requestedGroups = is_array($_POST['digest_recipient_groups'] ?? null) ? $_POST['digest_recipient_groups'] : [];
        $recipientGroups = array_values(array_intersect($knownSlugs, $requestedGroups));
        if ($recipientGroups === []) {
            header("Location: /admin/digest?error=no_recipient_groups");
            exit;
        }

        $settings = [
            'digest_enabled' => !empty($_POST['digest_enabled']) ? '1' : '0',
            'digest_interval_hours' => (string)\App\Service\Scheduler::clampIntervalHours($_POST['digest_interval_hours'] ?? 24),
            'digest_recipient_groups' => implode(',', $recipientGroups),
        ];

        foreach ($settings as $key => $value) {
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }

        \App\Service\AuditLogger::log("Digest-Einstellungen aktualisiert", "settings", "Aktiviert: {$settings['digest_enabled']}, Intervall: {$settings['digest_interval_hours']}h, Empfängergruppen: {$settings['digest_recipient_groups']}");

        header("Location: /admin/digest?success=1");
        exit;
    }

    /**
     * Löst einen sofortigen Digest-Lauf aus, unabhängig vom konfigurierten
     * Intervall - z. B. um die Mail-Konfiguration zu testen. Gibt es aktuell
     * nichts zu berichten, wird (wie im regulären Lauf) bewusst kein
     * "alles ruhig"-E-Mail versendet.
     */
    public function testDigest(): void {
        $this->requireAdmin();
        if (!\App\Router::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderForbidden("CSRF-Sicherheits-Token ungültig oder abgelaufen.");
        }

        try {
            \App\Service\DigestService::run();

            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'digest_last_sent_count'");
            $stmt->execute();
            $sentCount = (int)($stmt->fetchColumn() ?: 0);

            header("Location: /admin/digest?" . ($sentCount > 0 ? "success=digest_run&sent={$sentCount}" : "success=digest_skipped"));
        } catch (\Throwable $e) {
            header("Location: /admin/digest?error=" . urlencode($e->getMessage()));
        }
        exit;
    }

    /**
     * Audit log viewer for Administrators. Entries are immutable and kept
     * indefinitely (no automatic purge) - the "30 days" here is only the
     * default display window, with a fallback to the latest 500 entries.
     */
    public function logs(): void {
        $this->requireAdmin();

        $db = Database::getInstance();

        $category = trim($_GET['category'] ?? '');
        $userFilter = trim($_GET['user'] ?? '');
        $search = trim($_GET['search'] ?? '');

        // Immutable policy: Only fetch logs from the last 30 days
        $where = ["created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"];
        $params = [];

        if (!empty($category)) {
            $where[] = "category = ?";
            $params[] = $category;
        }

        if (!empty($userFilter)) {
            if (strtoupper($userFilter) === 'SYSTEM') {
                $where[] = "username = 'SYSTEM'";
            } else {
                $where[] = "username LIKE ?";
                $params[] = '%' . $userFilter . '%';
            }
        }

        if (!empty($search)) {
            $where[] = "(action LIKE ? OR details LIKE ? OR ip_address LIKE ?)";
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $db->prepare("SELECT * FROM audit_logs WHERE {$whereSql} ORDER BY id DESC LIMIT 500");
        $stmt->execute($params);
        $logs = $stmt->fetchAll();

        // Fallback: If 30-day query yields 0 results and no explicit filter was supplied, show latest 500 logs
        if (empty($logs) && empty($category) && empty($userFilter) && empty($search)) {
            $stmt = $db->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 500");
            $logs = $stmt->fetchAll();
        }

        // Fetch distinct categories for filter dropdown
        $stmt = $db->query("SELECT DISTINCT category FROM audit_logs ORDER BY category ASC");
        $categories = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $this->render('admin_logs', [
            'title' => 'System Audit-Log (Letzte 30 Tage)',
            'logs' => $logs,
            'categories' => $categories,
            'filters' => [
                'category' => $category,
                'user' => $userFilter,
                'search' => $search
            ]
        ]);
    }
}
