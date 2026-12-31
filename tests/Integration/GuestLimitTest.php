<?php
// tests/Integration/GuestLimitTest.php

namespace Tests\Integration;

use App\Api\GuestLimit;
use App\Database;
use App\Service\SchemaMigrator;
use PDO;
use PHPUnit\Framework\TestCase;

/** Die Bremse für Abrufe ohne Schlüssel: Grenze, Wartezeit, getrennte Anschlüsse, Aufräumen. */
class GuestLimitTest extends TestCase {

    use ParalleleArbeiter;

    private ?string $adresse = null;

    /** Die Tabelle kommt hier aus dem Migrationsschritt, wie bei einem Update. */
    public static function setUpBeforeClass(): void {
        if (!defined('DB_HOST')) {
            self::markTestSkipped('Keine Test-Datenbank konfiguriert (DB_HOST fehlt) - siehe tests/bootstrap.php.');
        }
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabelle) {
            $pdo->exec("DROP TABLE IF EXISTS `$tabelle`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        try {
            $pdo->exec((string)file_get_contents(__DIR__ . '/../../database/schema.sql'));
        } catch (\PDOException $e) {
            // Ignorieren, analog zu SetupController::provision()
        }

        $pdo->exec('DROP TABLE api_guest_requests');
        $pdo->exec("DELETE FROM settings WHERE setting_key = 'schema_version'");
        self::assertContains('Tabelle api_guest_requests angelegt', SchemaMigrator::run($pdo));
    }

    protected function setUp(): void {
        $this->adresse = $_SERVER['REMOTE_ADDR'] ?? null;
        Database::getInstance()->exec('DELETE FROM api_guest_requests');
    }

    protected function tearDown(): void {
        if ($this->adresse === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->adresse;
        }
    }

    public function testGrenzeJeAnschlussUndMinute(): void {
        $minute = 1_800_000_000; // durch 60 teilbar
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
        for ($i = 0; $i < GuestLimit::GRENZE; $i++) {
            $this->assertSame(0, GuestLimit::zaehlen($minute + 15), "Anfrage {$i}");
        }
        $this->assertSame(45, GuestLimit::zaehlen($minute + 15));
        $this->assertSame(1, GuestLimit::zaehlen($minute + 59));
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
        $this->assertSame(45, GuestLimit::zaehlen($minute + 15), 'dasselbe /64');
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
        $this->assertSame(0, GuestLimit::zaehlen($minute + 15), 'anderer Anschluss');

        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
        $this->assertSame(0, GuestLimit::zaehlen($minute + 60), 'nächste Minute');
        $zeilen = Database::getInstance()->query('SELECT client, window_start, hits FROM api_guest_requests')->fetchAll(PDO::FETCH_NUM);
        $this->assertCount(1, $zeilen, 'Von der alten Minute bleibt keine Adresse stehen.');
        $this->assertSame(['2001:db8:1:2::/64', $minute + 60, 1], [$zeilen[0][0], (int)$zeilen[0][1], (int)$zeilen[0][2]]);
    }

    /** 16 Verbindungen zugleich: Genau GRENZE Abrufe kommen durch, auch wenn alte Zeilen dabei wegfallen. */
    public function testGrenzeHaeltBeiGleichzeitigenAbrufen(): void {
        $db = Database::getInstance();
        foreach ([1_800_000_000, 1_800_000_060, 1_800_000_120] as $minute) {
            $ausgaben = $this->parallelAusfuehren(array_fill(0, 16, ['gastlimit', '192.0.2.7', (string)($minute + 15), '20']));
            $durch = array_map(static fn(string $a): int => preg_match('/^ERGEBNIS=(\d+)$/m', $a, $m) === 1 ? (int)$m[1] : -1000, $ausgaben);
            $this->assertSame(GuestLimit::GRENZE, array_sum($durch), implode(' ', $durch));
            $this->assertSame([[$minute, 320]], array_map(
                static fn(array $z): array => [(int)$z[0], (int)$z[1]],
                $db->query('SELECT window_start, hits FROM api_guest_requests')->fetchAll(PDO::FETCH_NUM)
            ), 'jeder Abruf gezählt, alte Minute weg');
        }
    }
}
