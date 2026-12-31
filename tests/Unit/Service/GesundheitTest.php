<?php
// tests/Unit/Service/GesundheitTest.php

namespace Tests\Unit\Service;

use App\Service\Gesundheit;
use PDO;
use PHPUnit\Framework\TestCase;

/** Die Datenbankfrage der Gesundheitsseite; der HTTP-Weg steht in tests/Functional/GesundheitsseiteTest.php. */
class GesundheitTest extends TestCase {

    public function testAntwortendeDatenbankIstGesund(): void {
        $this->assertTrue(Gesundheit::datenbankAntwortet(static fn(): PDO => new PDO('sqlite::memory:')));
    }

    public function testGescheiterteVerbindungIstNichtGesundUndSchweigt(): void {
        $altesLog = ini_set('error_log', '/dev/null');
        try {
            $this->expectOutputString('');
            $this->assertFalse(Gesundheit::datenbankAntwortet(static function (): PDO {
                throw new \PDOException('Zugang für geheimer_benutzer verweigert');
            }));
        } finally {
            ini_set('error_log', (string)$altesLog);
        }
    }
}
