<?php
// tests/Unit/Security/EntsperrlinkFreigabeTest.php

namespace Tests\Unit\Security;

use App\Security\Entsperrlink;
use PHPUnit\Framework\TestCase;

/** Die Freigabe eines Browsers gilt nur für ein Konto, seinen Stand und eine Stunde (Audit T23). */
class EntsperrlinkFreigabeTest extends TestCase {

    /** @var array<string, mixed> */
    private array $sitzungVorher = [];

    protected function setUp(): void {
        $this->sitzungVorher = $_SESSION ?? [];
        $_SESSION = [];
    }

    protected function tearDown(): void {
        $_SESSION = $this->sitzungVorher;
    }

    public function testOhneFreigabeGiltNichts(): void {
        $this->assertFalse(Entsperrlink::freigegeben(['id' => 7, 'session_version' => 3]));
    }

    public function testFreigabeGiltNurFuerDiesesKontoUndDiesenStand(): void {
        Entsperrlink::freigeben(7, 3);

        $this->assertTrue(Entsperrlink::freigegeben(['id' => '7', 'session_version' => '3']));
        $this->assertFalse(Entsperrlink::freigegeben(['id' => 8, 'session_version' => 3]), 'anderes Konto');
        $this->assertFalse(Entsperrlink::freigegeben(['id' => 7, 'session_version' => 4]), 'nach einem Passwortwechsel');
    }

    public function testFreigabeLaeuftAb(): void {
        Entsperrlink::freigeben(7, 3);
        foreach ($_SESSION as &$freigabe) {
            $freigabe['bis'] = time() - 1;
        }
        unset($freigabe);

        $this->assertFalse(Entsperrlink::freigegeben(['id' => 7, 'session_version' => 3]));
    }

    /** Sonst gäbe es eine Zeit ohne gültigen Link und ohne neue Mail - eine Aussperrung. */
    public function testDerLinkGiltMindestensSoLangeWieDieMailsperre(): void {
        $this->assertGreaterThanOrEqual(Entsperrlink::MAIL_FENSTER, Entsperrlink::LINK_SEKUNDEN);
    }
}
