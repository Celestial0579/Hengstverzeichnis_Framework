<?php
// tests/Unit/Service/GemeinsameEinstellungenTest.php

namespace Tests\Unit\Service;

use App\Service\GemeinsameEinstellungen;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Rangfolge und Ausfallverhalten von trusted_proxies und tracking_domains.
 * Der Wert von trusted_proxies entscheidet, welcher Absenderadresse geglaubt
 * wird - im Zweifel muss er leer sein. SQLite genügt, die Abfragen sind
 * Standard-SQL.
 */
class GemeinsameEinstellungenTest extends TestCase {

    private PDO $db;
    private string|false $altesLog = false;
    /** @var array<string, string|false> */
    private array $umgebung = [];

    protected function setUp(): void {
        foreach (['TRUSTED_PROXIES', 'TRACKING_DOMAINS'] as $name) {
            $this->umgebung[$name] = getenv($name);
            putenv($name);
        }
        $this->altesLog = ini_set('error_log', '/dev/null');
        $this->db = $this->datenbank();
        $this->db->exec('CREATE TABLE settings (setting_key TEXT NOT NULL UNIQUE, setting_value TEXT)');
    }

    protected function tearDown(): void {
        foreach ($this->umgebung as $name => $wert) {
            putenv($wert === false ? $name : "{$name}={$wert}");
        }
        ini_set('error_log', (string)$this->altesLog);
    }

    private function datenbank(): PDO {
        return new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @param array<string, mixed> $datei */
    private function laden(array $datei = []): array {
        return GemeinsameEinstellungen::laden($datei, true, fn(): PDO => $this->db);
    }

    private function zeile(string $schluessel): string|false|null {
        $stmt = $this->db->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$schluessel]);
        return $stmt->fetchColumn();
    }

    public function testAltwerteAusDerDateiWerdenEinmaligUebernommen(): void {
        $datei = ['trusted_proxies' => '10.0.0.5', 'tracking_domains' => 'https://a.example'];
        $erwartet = ['trusted_proxies' => '10.0.0.5', 'tracking_domains' => 'https://a.example'];

        $this->assertSame($erwartet, $this->laden($datei));
        $this->assertSame('10.0.0.5', $this->zeile('trusted_proxies'));
        $this->assertSame('https://a.example', $this->zeile('tracking_domains'));

        // Ein Exemplar ohne die Datei bekommt dieselben Werte.
        $this->assertSame($erwartet, $this->laden());
    }

    public function testDieDatenbankGewinntGegenDieDateiAuchMitLeeremWert(): void {
        $this->db->exec("INSERT INTO settings VALUES ('trusted_proxies', ''), ('tracking_domains', 'https://neu.example')");

        $werte = $this->laden(['trusted_proxies' => '10.0.0.5', 'tracking_domains' => 'https://alt.example']);

        $this->assertSame('', $werte['trusted_proxies'], 'Entzogenes Vertrauen darf aus der Datei nicht zurückkommen');
        $this->assertSame('https://neu.example', $werte['tracking_domains']);
    }

    public function testDieUmgebungsvariableGewinntImmerUndWirdNichtGespeichert(): void {
        $this->db->exec("INSERT INTO settings VALUES ('trusted_proxies', '10.0.0.5')");
        putenv('TRUSTED_PROXIES=192.0.2.1');

        $werte = $this->laden(['tracking_domains' => 'https://a.example']);

        $this->assertSame('192.0.2.1', $werte['trusted_proxies']);
        $this->assertSame('https://a.example', $werte['tracking_domains']);
        $this->assertSame('10.0.0.5', $this->zeile('trusted_proxies'));

        putenv('TRUSTED_PROXIES=');
        $this->assertSame('', $this->laden()['trusted_proxies'], 'Auch eine leere Variable gewinnt');
    }

    public function testMitBeidenVariablenWirdDieDatenbankNichtGefragt(): void {
        putenv('TRUSTED_PROXIES=192.0.2.1');
        putenv('TRACKING_DOMAINS=');

        $werte = GemeinsameEinstellungen::laden([], true, function (): PDO {
            $this->fail('Die Datenbank wird hier nicht gebraucht');
        });

        $this->assertSame(['trusted_proxies' => '192.0.2.1', 'tracking_domains' => ''], $werte);
    }

    public function testOhneDatenbankWirdKeinemProxyGeglaubt(): void {
        $datei = ['trusted_proxies' => '10.0.0.5', 'tracking_domains' => 'https://a.example'];
        $leer = ['trusted_proxies' => '', 'tracking_domains' => ''];

        $this->assertSame($leer, GemeinsameEinstellungen::laden($datei, true, static function (): PDO {
            throw new \PDOException('nicht erreichbar');
        }));

        // Verbindung steht, die Tabelle fehlt.
        $this->db = $this->datenbank();
        $this->assertSame($leer, $this->laden($datei));

        // Wartungsmodus, Kommandozeile: gar nicht erst fragen.
        $this->assertSame($leer, GemeinsameEinstellungen::laden($datei, false));

        // Die Umgebungsvariable gilt auch dann.
        putenv('TRUSTED_PROXIES=192.0.2.1');
        $this->assertSame('192.0.2.1', $this->laden($datei)['trusted_proxies']);
    }

    public function testScheitertDieUebernahmeGiltDerLeereWert(): void {
        $this->db->exec('PRAGMA query_only = 1');
        $this->assertSame('', $this->laden(['trusted_proxies' => '10.0.0.5'])['trusted_proxies']);
    }

    /** Zwei Exemplare starten gleichzeitig mit verschiedenen Dateien. */
    public function testDasSchnellereExemplarGewinnt(): void {
        $datei = tempnam(sys_get_temp_dir(), 'hv_gemeinsam_');
        try {
            $zweite = new PDO("sqlite:{$datei}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $zweite->exec('CREATE TABLE settings (setting_key TEXT NOT NULL UNIQUE, setting_value TEXT)');
            $erste = new class("sqlite:{$datei}", $zweite) extends PDO {
                public function __construct(string $dsn, private PDO $anderes) {
                    parent::__construct($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                }
                public function prepare(string $query, array $options = []): \PDOStatement|false {
                    if (str_starts_with($query, 'INSERT')) {
                        $this->anderes->exec("INSERT INTO settings VALUES ('trusted_proxies', '10.0.0.9')");
                    }
                    return parent::prepare($query, $options);
                }
            };

            $werte = GemeinsameEinstellungen::laden(['trusted_proxies' => '10.0.0.5'], true, static fn(): PDO => $erste);
            $this->assertSame('10.0.0.9', $werte['trusted_proxies']);
        } finally {
            unlink($datei);
        }
    }
}
