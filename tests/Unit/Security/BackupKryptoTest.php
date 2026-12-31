<?php
// tests/Unit/Security/BackupKryptoTest.php

namespace Tests\Unit\Security;

use App\Security\BackupKrypto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Verschlüsselung der externen Sicherungen (Audit T22). */
class BackupKryptoTest extends TestCase {

    private string $dir;
    private string $schluessel;

    protected function setUp(): void {
        if (!extension_loaded('sodium')) {
            $this->markTestSkipped('PHP-Erweiterung sodium fehlt.');
        }
        $this->dir = sys_get_temp_dir() . '/hv-krypto-' . uniqid();
        mkdir($this->dir);
        $this->schluessel = bin2hex(random_bytes(32));
    }

    protected function tearDown(): void {
        foreach (glob($this->dir . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    private function verschluesselt(string $inhalt): string {
        file_put_contents($this->dir . '/klar', $inhalt);
        BackupKrypto::verschluesseln($this->dir . '/klar', $this->dir . '/geheim', $this->schluessel);
        return (string)file_get_contents($this->dir . '/geheim');
    }

    private function entschluesselt(string $chiffrat, ?string $schluessel = null): string {
        file_put_contents($this->dir . '/geheim', $chiffrat);
        BackupKrypto::entschluesseln($this->dir . '/geheim', $this->dir . '/wieder', $schluessel ?? $this->schluessel);
        return (string)file_get_contents($this->dir . '/wieder');
    }

    /** @return array<string, array{int}> */
    public static function groessen(): array {
        return ['leer' => [0], 'ein Byte' => [1], 'genau ein Block' => [65536], 'ein Byte mehr' => [65537], 'drei Blöcke' => [196608]];
    }

    #[DataProvider('groessen')]
    public function testRundreise(int $groesse): void {
        $inhalt = $groesse === 0 ? '' : random_bytes($groesse);
        $this->assertSame($inhalt, $this->entschluesselt($this->verschluesselt($inhalt)));
    }

    public function testDerInhaltStehtNichtImKlartextInDerDatei(): void {
        $this->assertStringNotContainsString('INSERT INTO users', $this->verschluesselt(str_repeat('INSERT INTO users ', 100)));
    }

    /** Jede Beschädigung endet mit einem Fehler und ohne angefangene Zieldatei. */
    public function testBeschaedigtesWirdAbgewiesen(): void {
        $gut = $this->verschluesselt(random_bytes(150000));
        // Kennung (10) und Kopf (24), dann Blöcke zu 65536 + 17 Byte.
        $kopf = substr($gut, 0, 34);
        $bloecke = str_split(substr($gut, 34), 65553);
        $this->assertCount(3, $bloecke);
        $gekippt = $gut;
        $gekippt[70000] = chr(ord($gekippt[70000]) ^ 1);

        $faelle = [
            'falscher Schlüssel' => [$gut, str_repeat('f', 64)],
            'ein Bit gekippt' => [$gekippt, null],
            'letzter Block fehlt' => [$kopf . $bloecke[0] . $bloecke[1], null],
            'mitten im Block abgeschnitten' => [substr($gut, 0, -10), null],
            'nur der Kopf' => [$kopf, null],
            'Blöcke vertauscht' => [$kopf . $bloecke[1] . $bloecke[0] . $bloecke[2], null],
            'Daten angehängt' => [$gut . 'x', null],
            'gar nicht verschlüsselt' => [str_repeat('SELECT 1;', 50), null],
        ];
        foreach ($faelle as $fall => [$chiffrat, $schluessel]) {
            try {
                $this->entschluesselt($chiffrat, $schluessel);
                $this->fail("Hätte scheitern müssen: {$fall}");
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
            $this->assertFileDoesNotExist($this->dir . '/wieder', $fall);
        }
    }

    public function testUntauglicheSchluessel(): void {
        $this->assertNull(BackupKrypto::schluesselFehler($this->schluessel, 'ein-anderer-app-key'));
        $this->assertStringContainsString('zu kurz', (string)BackupKrypto::schluesselFehler(str_repeat('a', 31)));
        $this->assertStringContainsString('APP_KEY', (string)BackupKrypto::schluesselFehler($this->schluessel, $this->schluessel));
    }

    /** Der Weg zurück ohne Datenbank und Konfiguration, wie in docs/security.md beschrieben. */
    public function testSkriptOeffnetDieSicherungUndUeberschreibtNichts(): void {
        $this->verschluesselt('Inhalt der Sicherung');
        rename($this->dir . '/geheim', $this->dir . '/backup.sql.gz.enc');

        $this->assertSame(0, $this->skript($this->schluessel));
        $this->assertSame('Inhalt der Sicherung', file_get_contents($this->dir . '/backup.sql.gz'));
        $this->assertSame(0600, fileperms($this->dir . '/backup.sql.gz') & 0777);

        file_put_contents($this->dir . '/backup.sql.gz', 'schon da');
        $this->assertSame(2, $this->skript($this->schluessel));
        $this->assertSame('schon da', file_get_contents($this->dir . '/backup.sql.gz'));

        unlink($this->dir . '/backup.sql.gz');
        $this->assertSame(1, $this->skript(str_repeat('f', 64)));
        $this->assertFileDoesNotExist($this->dir . '/backup.sql.gz');
    }

    private function skript(string $schluessel): int {
        $prozess = proc_open(
            [PHP_BINARY, __DIR__ . '/../../../database/backup-entschluesseln.php', $this->dir . '/backup.sql.gz.enc'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['BACKUP_KEY' => $schluessel] + getenv()
        );
        $this->assertIsResource($prozess);
        return proc_close($prozess);
    }
}
