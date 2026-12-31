<?php
// tests/Functional/HeadUndSeitentitelTest.php

namespace Tests\Functional;

use App\Database;

/**
 * HEAD-Anfragen und der Titel im Browser-Tab, von außen gesehen.
 */
class HeadUndSeitentitelTest extends FunctionalTestCase {

    public function testHeadAntwortetWieGet(): void {
        $gast = $this->newClient();
        foreach (['/', '/katalog', '/login', '/gibt-es-nicht'] as $pfad) {
            $this->assertSame($gast->get($pfad)->statusCode, $gast->head($pfad)->statusCode, $pfad);
        }
        $this->assertSame(200, $gast->head('/')->statusCode);
        $this->assertSame('', $gast->head('/')->body, 'HEAD liefert keinen Inhalt');
        $this->assertSame(301, $gast->head('/hengst?id=5')->statusCode);
    }

    /** Linkprüfer in Mailprogrammen fragen mit HEAD an - das darf nichts auslösen. */
    public function testHeadLoestNichtsAus(): void {
        $gast = $this->newClient();
        foreach (['/verify-email?token=x', '/profil/email/bestaetigen?token=x', '/login/entsperren?token=x', '/cron/run', '/auth/entra/callback?code=x'] as $pfad) {
            $this->assertSame(404, $gast->head($pfad)->statusCode, $pfad);
        }
    }

    public function testPferdUndKontaktNennenDenSeitennamenImTitel(): void {
        $admin = $this->authenticatedClient();
        $db = Database::getInstance();
        $seitenname = (string)$db->query("SELECT setting_value FROM settings WHERE setting_key = 'site_name'")->fetchColumn();
        $this->assertNotSame('', $seitenname);
        $kennung = uniqid();

        foreach ([['horses', 'horse', ['status' => 'active']], ['contacts', 'kontakt', []]] as [$art, $seite, $felder]) {
            $name = "Titel {$art} {$kennung}";
            $formular = $admin->get("/admin/{$art}/create");
            $admin->post("/admin/{$art}/store", $felder + [
                'csrf_token' => $formular->formField('csrf_token') ?? '',
                'name' => $name,
                'is_published' => '1',
            ]);
            $abfrage = $db->prepare("SELECT id FROM {$art} WHERE name = ?");
            $abfrage->execute([$name]);
            $id = (int)$abfrage->fetchColumn();
            $this->assertGreaterThan(0, $id, $art);

            $antwort = $this->newClient()->get("/{$seite}?id={$id}");
            $this->assertSame(200, $antwort->statusCode);
            $this->assertSame(1, preg_match('~<title>(.*?)</title>~s', $antwort->body, $treffer));
            $this->assertStringStartsWith($name . ' - ', $treffer[1]);
            $this->assertStringEndsWith(' - ' . htmlspecialchars($seitenname), $treffer[1]);
        }
    }
}
