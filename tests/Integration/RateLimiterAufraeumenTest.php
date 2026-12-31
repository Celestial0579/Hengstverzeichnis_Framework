<?php
// tests/Integration/RateLimiterAufraeumenTest.php

namespace Tests\Integration;

use App\Database;
use App\Security\RateLimiter;
use App\Service\Scheduler;
use PHPUnit\Framework\TestCase;

/**
 * login_attempts wurde nie aufgeräumt: Die Tabelle wuchs unbegrenzt und trug
 * Kennungen samt IP-Adressen in jede Sicherung. Die tägliche Aufgabe
 * RateLimiter::aufraeumen() löscht, was kein Zählfenster mehr sieht - und
 * nichts, was noch zählt.
 */
class RateLimiterAufraeumenTest extends TestCase {

    private const TYPE = 'test_rl_aufraeumen';

    protected function setUp(): void {
        $this->purge();
        Scheduler::resetForTests();
    }

    protected function tearDown(): void {
        $this->purge();
        Scheduler::resetForTests();
    }

    private function purge(): void {
        Database::getInstance()
            ->prepare("DELETE FROM login_attempts WHERE type = ?")
            ->execute([self::TYPE]);
    }

    private function zeileMitAlter(string $identifier, int $sekunden): void {
        Database::getInstance()
            ->prepare(
                "INSERT INTO login_attempts (identifier, type, ip_address, created_at)
                 VALUES (?, ?, '203.0.113.9', DATE_SUB(NOW(), INTERVAL ? SECOND))"
            )
            ->execute([$identifier, self::TYPE, $sekunden]);
    }

    private function vorhanden(string $identifier): bool {
        $stmt = Database::getInstance()->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND type = ?"
        );
        $stmt->execute([$identifier, self::TYPE]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function testLoeschtNurZeilenJenseitsDerAufbewahrung(): void {
        $this->zeileMitAlter('alt', RateLimiter::AUFBEWAHRUNG_SEKUNDEN + 3600);
        $this->zeileMitAlter('gestern', 86400);
        $this->zeileMitAlter('frisch', 0);

        $geloescht = RateLimiter::aufraeumen();

        $this->assertGreaterThanOrEqual(1, $geloescht);
        $this->assertFalse($this->vorhanden('alt'), 'Zeilen jenseits der Aufbewahrung müssen weg sein.');
        $this->assertTrue($this->vorhanden('gestern'), 'Das längste Zählfenster im Kern (24 h) muss erhalten bleiben.');
        $this->assertTrue($this->vorhanden('frisch'));
    }

    public function testAufbewahrungDecktDasLaengsteZaehlfensterAb(): void {
        $this->assertGreaterThan(\App\Service\EmailVerification::RESEND_WINDOW, RateLimiter::AUFBEWAHRUNG_SEKUNDEN);
        $this->assertGreaterThan(\App\Controllers\AuthController::KONTO_BREMSE_FENSTER, RateLimiter::AUFBEWAHRUNG_SEKUNDEN);
        $this->assertGreaterThan(\App\Controllers\AuthController::RESET_EMPFAENGER_FENSTER, RateLimiter::AUFBEWAHRUNG_SEKUNDEN);
        $this->assertGreaterThan(\App\Security\Entsperrlink::MAIL_FENSTER, RateLimiter::AUFBEWAHRUNG_SEKUNDEN);
    }

    public function testAufgabeIstTaeglichAngemeldet(): void {
        RateLimiter::registerScheduledTask();

        $aufgaben = array_column(Scheduler::registeredTasks(), null, 'name');
        $this->assertArrayHasKey(RateLimiter::TASK_NAME, $aufgaben);
        $this->assertSame(86400, $aufgaben[RateLimiter::TASK_NAME]['intervalSeconds']);
    }
}
