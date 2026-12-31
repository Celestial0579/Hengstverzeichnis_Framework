<?php
// tests/Integration/AuditLoggerIpAufbewahrungTest.php

namespace Tests\Integration;

use App\Service\AuditLogger;
use App\Service\Scheduler;
use PHPUnit\Framework\TestCase;

/** IP-Adressen im Protokoll nur 90 Tage (Audit T21) - der Eintrag bleibt. */
class AuditLoggerIpAufbewahrungTest extends TestCase {

    use KontoTestbestand;

    protected function setUp(): void {
        self::$db->exec('DELETE FROM audit_logs');
        Scheduler::resetForTests();
    }

    protected function tearDown(): void {
        self::$db->exec('DELETE FROM audit_logs');
        Scheduler::resetForTests();
    }

    private function eintraege(int $tage, int $anzahl = 1): void {
        $werte = implode(',', array_fill(0, $anzahl, "('max', 'x{$tage}', 'auth', 'd', '203.0.113.9', NOW() - INTERVAL {$tage} DAY)"));
        self::$db->exec("INSERT INTO audit_logs (username, action, category, details, ip_address, created_at) VALUES {$werte}");
    }

    /** @return list<array<string, mixed>> */
    private function alle(): array {
        return self::$db->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testNurDieIpAlterEintraegeWirdGeleert(): void {
        $this->eintraege(91);
        $this->eintraege(89);
        $this->eintraege(0);
        $erwartet = $this->alle();
        $erwartet[0]['ip_address'] = null;

        $this->assertSame(1, AuditLogger::ipAdressenLeeren());

        // Alles andere, auch created_at, steht unverändert da.
        $this->assertSame($erwartet, $this->alle());
        $this->assertSame(0, AuditLogger::ipAdressenLeeren(), 'Ein zweiter Lauf findet nichts mehr.');
    }

    /** Geleert wird in Blöcken zu 5000 - ein Lauf muss trotzdem alles schaffen. */
    public function testMehrAlsEinBlock(): void {
        $this->eintraege(120, 5001);

        $this->assertSame(5001, AuditLogger::ipAdressenLeeren());
        $this->assertSame(0, (int)self::$db->query('SELECT COUNT(*) FROM audit_logs WHERE ip_address IS NOT NULL')->fetchColumn());
    }

    public function testAufgabeIstTaeglichAngemeldet(): void {
        AuditLogger::registerScheduledTask();

        $aufgaben = array_column(Scheduler::registeredTasks(), null, 'name');
        $this->assertArrayHasKey(AuditLogger::TASK_NAME, $aufgaben);
        $this->assertSame(86400, $aufgaben[AuditLogger::TASK_NAME]['intervalSeconds']);
    }
}
