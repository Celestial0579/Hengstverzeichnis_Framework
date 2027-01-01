<?php
// tests/Unit/Views/DockerImageTest.php

namespace Tests\Unit\Views;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Statische Schranken für das offizielle Docker-Image (Audit M31, N38, N41).
 *
 * Das Image selbst baut und prüft tests/docker/image-smoke.sh (CI-Job
 * "Docker-Image"). Hier steht, was sich ohne Docker prüfen lässt und bei
 * jeder Änderung am Dockerfile still kaputtgehen könnte:
 *  - var/ gehört www-data (N38), sonst greift der Wartungsmodus nicht und die
 *    Datenmigration kann nichts ablegen.
 *  - Die Upload-Sperren kommen aus einer Apache-Konfiguration im Image, nicht
 *    aus der .htaccess im Volume (N41) - und ihre Endungsliste driftet nicht
 *    von der .htaccess weg.
 *  - storage/horses ist als VOLUME deklariert, und zwar als LETZTE
 *    Anweisung (M31): Was danach noch dort hineingeschrieben würde, verwürfe
 *    Docker still.
 *  - .dockerignore hält Laufzeitreste heraus und die Sperren herein.
 */
class DockerImageTest extends TestCase {

    private static function datei(string $pfad): string {
        $voll = dirname(__DIR__, 3) . '/' . $pfad;
        self::assertFileExists($voll);

        return (string)file_get_contents($voll);
    }

    /**
     * Die Anweisungen des Dockerfiles der Laufzeit-Stufe: Kommentare raus,
     * Fortsetzungszeilen zusammengefügt.
     *
     * @return list<string>
     */
    private static function anweisungen(): array {
        $zeilen = [];
        $aktuell = '';
        foreach (preg_split('/\R/', self::datei('Dockerfile')) ?: [] as $zeile) {
            $getrimmt = trim($zeile);
            if ($getrimmt === '' || str_starts_with($getrimmt, '#')) {
                continue;
            }
            if (str_ends_with($getrimmt, '\\')) {
                $aktuell .= substr($getrimmt, 0, -1) . ' ';
                continue;
            }
            $zeilen[] = preg_replace('/\s+/', ' ', trim($aktuell . $getrimmt));
            $aktuell = '';
        }

        // Nur die letzte Stufe (das ausgelieferte Image).
        $letzteFrom = 0;
        foreach ($zeilen as $i => $z) {
            if (str_starts_with($z, 'FROM ')) {
                $letzteFrom = $i;
            }
        }

        return array_values(array_slice($zeilen, $letzteFrom));
    }

    private static function index(array $anweisungen, string $muster): int {
        foreach ($anweisungen as $i => $z) {
            if (preg_match($muster, $z) === 1) {
                return $i;
            }
        }
        self::fail("Keine Anweisung passt auf {$muster}");
    }

    public function testLaufzeitverzeichnisseSindFuerWwwDataBeschreibbar(): void {
        $a = self::anweisungen();
        $run = $a[self::index($a, '/^RUN .*chown -R www-data:www-data /')];

        preg_match('/mkdir -p ([^&]+)/', $run, $mkdir);
        preg_match('/chown -R www-data:www-data ([^&]+)/', $run, $chown);
        preg_match('/chmod -R u\+rwX ([^&]+)/', $run, $chmod);
        $this->assertNotEmpty($mkdir);
        $this->assertNotEmpty($chown);
        $this->assertNotEmpty($chmod);

        $angelegt = preg_split('/\s+/', trim($mkdir[1]));
        foreach (['plugins', 'storage/horses', 'storage/logs', 'var'] as $dir) {
            $this->assertContains($dir, $angelegt, "mkdir -p muss {$dir} anlegen");
        }
        foreach ([$chown[1], $chmod[1]] as $liste) {
            $dirs = preg_split('/\s+/', trim($liste));
            foreach (['public/uploads', 'plugins', 'storage', 'var'] as $dir) {
                $this->assertContains($dir, $dirs, "{$dir} muss www-data gehören und beschreibbar sein: {$run}");
            }
            $this->assertNotContains('.', $dirs, 'Der Code bleibt root - nie den ganzen Baum an www-data geben');
            $this->assertNotContains('src', $dirs);
            $this->assertNotContains('config', $dirs);
        }
    }

    public function testContainerKennungUndFotoVolume(): void {
        $a = self::anweisungen();

        $this->assertContains('ENV HV_CONTAINER=1', $a);
        $letzte = $a[array_key_last($a)];
        $this->assertSame('VOLUME ["/var/www/html/storage/horses"]', $letzte, 'VOLUME muss die letzte Anweisung sein');
        $this->assertLessThan(
            array_key_last($a),
            self::index($a, '/^RUN .*chown -R www-data:www-data /'),
            'Die Rechte müssen vor dem VOLUME stehen, sonst sieht Docker sie im Volume nicht'
        );
        $this->assertCount(1, array_filter($a, static fn(string $z) => str_starts_with($z, 'VOLUME ')), 'Genau ein VOLUME: kein Volume auf var/ (wartung.lock soll ein Neuerstellen nicht überleben)');
    }

    public function testUploadRegelnKommenAusDemImage(): void {
        $a = self::anweisungen();
        $docroot = self::index($a, '/^ENV APACHE_DOCUMENT_ROOT=\/var\/www\/html\/public$/');
        $sed = self::index($a, '/^RUN sed .*APACHE_DOCUMENT_ROOT/');
        $copyAlles = self::index($a, '/^COPY \. \.$/');
        $copyConf = self::index($a, '/^COPY docker\/apache-uploads\.conf \/etc\/apache2\/conf-available\/zz-uploads\.conf$/');
        $aktiviert = self::index($a, '/^RUN a2enconf zz-uploads$/');

        $this->assertGreaterThan($docroot, $copyConf);
        $this->assertGreaterThan($sed, $copyConf, 'Nach dem sed: Die Conf nennt ${APACHE_DOCUMENT_ROOT} selbst und soll nicht umgeschrieben werden');
        $this->assertGreaterThan($copyAlles, $copyConf);
        $this->assertGreaterThan($copyConf, $aktiviert);

        $conf = self::datei('docker/apache-uploads.conf');
        $this->assertMatchesRegularExpression(
            '~<Directory "\$\{APACHE_DOCUMENT_ROOT\}/uploads">.*?AllowOverride None.*?php_admin_flag engine off.*?</Directory>~s',
            $conf
        );
        $this->assertMatchesRegularExpression(
            '~<Directory "\$\{APACHE_DOCUMENT_ROOT\}/uploads/horses">\s*Require all denied\s*</Directory>~',
            $conf
        );
        $this->assertMatchesRegularExpression('~<FilesMatch "\^\\\\\.">\s*Require all denied~', $conf, 'Punktdateien bleiben gesperrt');
        $this->assertStringContainsString('Cross-Origin-Resource-Policy "same-origin"', $conf);
        $this->assertStringNotContainsString('AllowOverride All', $conf);
    }

    /** Die Liste gesperrter Endungen darf zwischen .htaccess und Conf nicht auseinanderlaufen. */
    public function testEndungslisteOhneDrift(): void {
        $muster = '~<FilesMatch "([^"]*php[^"]*)">~';
        $this->assertSame(1, preg_match($muster, self::datei('public/uploads/.htaccess'), $htaccess));
        $this->assertSame(1, preg_match($muster, self::datei('docker/apache-uploads.conf'), $conf));
        $this->assertSame($htaccess[1], $conf[1]);

        $bild = '~<FilesMatch "(\\\\\.\(jpe\?g[^"]*)">~';
        $this->assertSame(1, preg_match($bild, self::datei('public/uploads/.htaccess'), $htaccess));
        $this->assertSame(1, preg_match($bild, self::datei('docker/apache-uploads.conf'), $conf));
        $this->assertSame($htaccess[1], $conf[1]);
    }

    /**
     * Emuliert die Mustersemantik von .dockerignore (moby/patternmatcher):
     * Muster der Reihe nach, ein Muster trifft die Datei selbst oder einen
     * ihrer Elternordner, und der letzte Treffer entscheidet.
     */
    private static function imKontext(string $pfad): bool {
        $ausgeschlossen = false;
        foreach (preg_split('/\R/', self::datei('.dockerignore')) ?: [] as $zeile) {
            $muster = trim($zeile);
            if ($muster === '' || str_starts_with($muster, '#')) {
                continue;
            }
            $ausnahme = str_starts_with($muster, '!');
            $muster = trim(ltrim($ausnahme ? substr($muster, 1) : $muster, '/'));
            $muster = rtrim($muster, '/');

            $kandidaten = [$pfad];
            $teile = explode('/', $pfad);
            for ($i = count($teile) - 1; $i > 0; $i--) {
                $kandidaten[] = implode('/', array_slice($teile, 0, $i));
            }
            foreach ($kandidaten as $kandidat) {
                if (fnmatch($muster, $kandidat, FNM_PATHNAME)) {
                    $ausgeschlossen = !$ausnahme;
                    break;
                }
            }
        }

        return !$ausgeschlossen;
    }

    /** @return array<string, array{string, bool}> */
    public static function kontextFaelle(): array {
        return [
            'Wartungs-Marker' => ['var/wartung.lock', false],
            'datenmigration-Ablage' => ['var/datenmigration/export.zip', false],
            'var/.gitkeep' => ['var/.gitkeep', true],
            'Laufzeit-Log' => ['storage/logs/audit_errors.log', false],
            'storage/logs/.gitkeep' => ['storage/logs/.gitkeep', true],
            'Pferdefoto im Arbeitsbaum' => ['storage/horses/a.jpg', false],
            'storage/horses/.gitkeep' => ['storage/horses/.gitkeep', true],
            'Upload-Sperre' => ['public/uploads/.htaccess', true],
            'harte Sperre horses (#366)' => ['public/uploads/horses/.htaccess', true],
            'Altfoto im Webroot' => ['public/uploads/horses/x.jpg', false],
            'Logo' => ['public/uploads/branding/logo.png', false],
            'Apache-Conf' => ['docker/apache-uploads.conf', true],
            'Kern-Code' => ['src/Helper/ContainerAblage.php', true],
            'Geheimnisse' => ['config/db_config.php', false],
            'Tests' => ['tests/docker/image-smoke.sh', false],
        ];
    }

    #[DataProvider('kontextFaelle')]
    public function testDockerignore(string $pfad, bool $erwartet): void {
        $this->assertSame($erwartet, self::imKontext($pfad), $erwartet ? "{$pfad} muss ins Image" : "{$pfad} darf nicht ins Image");
    }

    public function testDockerVerzeichnisNichtImShoppingArchiv(): void {
        $this->assertStringContainsString("':!docker'", self::datei('.github/workflows/release.yml'));
    }

    public function testComposeMountetHorsesData(): void {
        $compose = self::datei('docker-compose.yml');
        $this->assertMatchesRegularExpression('~^\s+- horses_data:/var/www/html/storage/horses\s*$~m', $compose);
        $this->assertMatchesRegularExpression('~^\s+- uploads_data:/var/www/html/public/uploads\s*$~m', $compose);
        $this->assertMatchesRegularExpression('~^volumes:\n(?:\s+.*\n)*?\s+horses_data:\s*$~m', $compose);
        $this->assertDoesNotMatchRegularExpression('~^\s+- [\w_]+:/var/www/html/var\s*$~m', $compose, 'Kein Volume auf var/');
    }

    public function testComposeFragtDieGesundheitsseiteDerApp(): void {
        $compose = self::datei('docker-compose.yml');
        $app = substr($compose, (int)strpos($compose, "\n  app:\n"), (int)strpos($compose, "\n  db:\n") - (int)strpos($compose, "\n  app:\n"));
        $this->assertMatchesRegularExpression('~^    healthcheck:\s+test: \["CMD", "php", "-r", ".*http://127\.0\.0\.1/health.*"\]\s*$~m', $app);
    }

    /**
     * GHSA-58h6-g9mx-7ffr: Ohne DB_ROOT_PASS gibt es kein stilles
     * Root-Passwort "root" mehr, und der App-Dienst bekommt das
     * Root-Passwort nicht aus der .env.
     */
    public function testComposeRootPasswortOhneRueckfallUndNichtInDerApp(): void {
        $compose = self::datei('docker-compose.yml');
        $this->assertMatchesRegularExpression(
            '~^\s+MARIADB_ROOT_PASSWORD: "\$\{DB_ROOT_PASS:\?[^}]+\}"\s*$~m',
            $compose,
            'Ohne DB_ROOT_PASS muss docker compose abbrechen'
        );
        $this->assertStringNotContainsString('DB_ROOT_PASS:-', $compose, 'Kein Rückfallwert für das Root-Passwort');

        $start = strpos($compose, "\n  app:\n");
        $ende = strpos($compose, "\n  db:\n");
        $this->assertNotFalse($start);
        $this->assertNotFalse($ende);
        $app = substr($compose, $start, $ende - $start);
        $this->assertMatchesRegularExpression('~^    env_file:\n      - \.env\n~m', $app);
        $this->assertMatchesRegularExpression(
            '~^    environment:\n(?:      #.*\n)*      DB_ROOT_PASS: ""\s*$~m',
            $app,
            'environment hat Vorrang vor env_file: Die App bekommt das Root-Passwort leer'
        );
    }

    public function testEnvBeispielGibtDbKontenKeinBekanntesPasswort(): void {
        // GHSA-58h6-g9mx-7ffr: Eine unveränderte Kopie von .env.example darf den
        // Datenbankkonten kein öffentlich bekanntes Passwort geben. Beide Werte
        // bleiben leer, damit `${…:?…}` in docker-compose.yml abbricht; bis 0.9.2
        // standen dort `change-me` (App-Konto) und `change-me-too` (Root).
        $beispiel = self::datei('.env.example');
        $start = self::datei('docker-start.sh');
        foreach (['DB_PASS' => 'change-me', 'DB_ROOT_PASS' => 'change-me-too'] as $name => $alt) {
            $this->assertMatchesRegularExpression('~^' . $name . '=$~m', $beispiel, "{$name} muss in .env.example leer sein");
            $this->assertStringNotContainsString("{$name}={$alt}", $beispiel);

            // docker-start.sh füllt beim Anlegen der .env den leeren Wert (und
            // den früheren Beispielwert) mit einem Zufallswert.
            $this->assertMatchesRegularExpression(
                '~^  if grep -Eq \'\^' . $name . '=\(' . preg_quote($alt, '~') . '\)\?\$\' \.env; then\n'
                    . '    replace_placeholder "' . $name . '" "\$\(random_hex 16\)"$~m',
                $start,
                "docker-start.sh muss ein leeres {$name} mit einem Zufallswert füllen"
            );
        }

        $this->assertMatchesRegularExpression(
            '~^\s+MARIADB_PASSWORD: "\$\{DB_PASS:\?[^}]+\}"\s*$~m',
            self::datei('docker-compose.yml'),
            'Ohne DB_PASS muss docker compose abbrechen'
        );
    }

    /**
     * Ein Tag lässt sich in der Registry neu belegen. Der E2E-Nachtlauf und der
     * Sicherheits-Scan führten dann fremden Code aus, deshalb trägt jedes fremde
     * Image zusätzlich seinen Digest.
     */
    public function testFremdeImagesSindPerDigestFestgenagelt(): void {
        $wurzel = dirname(__DIR__, 3);
        $muster = [
            '~^\s*image:\s*([^\s#]+)~m' => array_merge(
                [$wurzel . '/docker-compose.yml', $wurzel . '/security/compose.scan.yml', $wurzel . '/tests/e2e/helpers/docker-compose.yml'],
                glob($wurzel . '/.github/workflows/*.yml') ?: []
            ),
            '~^FROM\s+(\S+)~m' => array_merge([$wurzel . '/Dockerfile'], glob($wurzel . '/tests/e2e/helpers/*/Dockerfile') ?: []),
            '~((?:unclecode|curlimages|kalilinux)/[^\s"}]+)~' => array_merge(
                glob($wurzel . '/tests/e2e/*.sh') ?: [],
                glob($wurzel . '/security/*.sh') ?: [],
                glob($wurzel . '/security/lib/*.sh') ?: []
            ),
        ];

        $gefunden = [];
        foreach ($muster as $regex => $dateien) {
            foreach ($dateien as $datei) {
                $this->assertFileExists($datei);
                preg_match_all($regex, (string)file_get_contents($datei), $treffer);
                foreach ($treffer[1] as $image) {
                    if (str_starts_with($image, 'ghcr.io/celestial0579/')) {
                        continue; // das eigene Image, Betreiber folgen :latest
                    }
                    $this->assertMatchesRegularExpression('~@sha256:[0-9a-f]{64}$~', $image, "{$image} in {$datei} braucht einen Digest");
                    $gefunden[] = strstr($image, '@', true);
                }
            }
        }
        foreach (['unclecode/crawl4ai:0.9.5', 'kalilinux/kali-rolling'] as $image) {
            $this->assertContains($image, $gefunden, "{$image} wird nicht mehr geprüft");
        }
    }

    public function testRauchtestLaeuftInDerCi(): void {
        $workflow = self::datei('.github/workflows/tests.yml');
        $this->assertMatchesRegularExpression('~^  docker-image:\n(?:.*\n)*?\s+run: tests/docker/image-smoke\.sh\s*$~m', $workflow);
        $this->assertStringContainsString('workflow_call:', $workflow, 'Der Job muss auch im Release-Gate laufen');

        $job = substr($workflow, (int)strpos($workflow, "  docker-image:\n"));
        $this->assertStringContainsString('step-security/harden-runner@', $job);
        preg_match_all('~uses: (\S+)~', $job, $uses);
        foreach ($uses[1] as $action) {
            $this->assertMatchesRegularExpression('~@[0-9a-f]{40}$~', $action, "{$action} muss per SHA gepinnt sein");
        }

        $skript = dirname(__DIR__, 3) . '/tests/docker/image-smoke.sh';
        $this->assertFileExists($skript);
        $this->assertTrue(is_executable($skript), 'image-smoke.sh muss ausführbar sein');
        $inhalt = (string)file_get_contents($skript);
        $this->assertStringContainsString('set -euo pipefail', $inhalt);
        $this->assertStringContainsString('trap aufraeumen EXIT', $inhalt);
    }
}
