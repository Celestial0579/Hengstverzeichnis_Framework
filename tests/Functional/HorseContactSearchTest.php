<?php
// tests/Functional/HorseContactSearchTest.php

namespace Tests\Functional;

use App\Database;
use Tests\Support\HttpClient;

/**
 * Kontaktsuche im Pferdeformular: gedeckelt, ohne Papierkorb, mit den Rechten
 * des Formulars - und der gewählte Kontakt steht immer im Formular.
 */
class HorseContactSearchTest extends FunctionalTestCase {

    private const PFAD = '/admin/horses/contact-search';

    private string $u = '';

    protected function setUp(): void {
        parent::setUp();
        $this->u = uniqid();
    }

    protected function tearDown(): void {
        $db = Database::getInstance();
        $db->prepare('DELETE FROM horses WHERE name LIKE ?')->execute(["%{$this->u}%"]);
        $db->prepare('DELETE FROM contacts WHERE name LIKE ?')->execute(["%{$this->u}%"]);
        parent::tearDown();
    }

    private function kontakt(string $name, bool $papierkorb = false): int {
        $db = Database::getInstance();
        $db->prepare('INSERT INTO contacts (name, deleted_at) VALUES (?, ' . ($papierkorb ? 'NOW()' : 'NULL') . ')')
            ->execute(["{$name} {$this->u}"]);
        return (int)$db->lastInsertId();
    }

    private function suche(HttpClient $client, string $q): mixed {
        return json_decode($client->get(self::PFAD . '?q=' . urlencode($q))->body, true);
    }

    public function testLiefertNurKennungUndNameAktiverKontakte(): void {
        $id = $this->kontakt('Hof Nord');
        $this->kontakt('Hof Papierkorb', true);
        $admin = $this->authenticatedClient();

        $this->assertSame([['id' => $id, 'label' => "Hof Nord {$this->u}"]], $this->suche($admin, $this->u));
        $this->assertSame([], $this->suche($admin, 'H'), 'Ein einzelner Buchstabe ist keine Suche.');
        $this->assertSame([], $this->suche($admin, '%%'), 'Platzhalter werden maskiert.');
    }

    public function testDieTrefferSindGedeckelt(): void {
        for ($i = 0; $i < 51; $i++) {
            $this->kontakt("Viele {$i}");
        }
        $this->assertCount(50, $this->suche($this->authenticatedClient(), $this->u));
    }

    public function testRechteWieBeimFormular(): void {
        $id = $this->kontakt('Hof Rechte');
        $admin = $this->authenticatedClient();

        // Bearbeiten ohne contacts.view: durfte bisher aus allen Kontakten wählen.
        $antwort = $admin->post('/admin/groups/create', [
            'csrf_token' => $admin->get('/admin/groups')->formField('csrf_token') ?? '',
            'name' => "Kontaktsuche {$this->u}",
        ]);
        $this->assertSame(1, preg_match('/group=(\d+)/', (string)$antwort->location(), $treffer), "Gruppe fehlt, Body: {$antwort->body}");
        $gruppe = (int)$treffer[1];
        $this->setGroupPermissions($admin, $gruppe, ['horses' => ['view', 'edit']]);
        $editor = $this->createAndLoginEditor($admin, "ks{$this->u}", "ks-{$this->u}@example.com", [$gruppe]);
        $this->assertSame([['id' => $id, 'label' => "Hof Rechte {$this->u}"]], $this->suche($editor, $this->u));

        // Nur anlegen genügt: Auch das leere Formular braucht die Suche.
        $this->setGroupPermissions($admin, $gruppe, ['horses' => ['view', 'create']]);
        $this->assertCount(1, $this->suche($editor, $this->u));

        // Pferde ansehen reicht nicht, Kontakte ansehen auch nicht.
        $this->setGroupPermissions($admin, $gruppe, ['horses' => ['view'], 'contacts' => ['view']]);
        $this->assertSame(403, $editor->get(self::PFAD . '?q=' . $this->u)->statusCode);

        $this->assertNotSame(200, $this->newClient()->get(self::PFAD . '?q=' . $this->u)->statusCode);
    }

    public function testDerGewaehlteKontaktStehtImFormularDieUebrigenNicht(): void {
        $person = $this->kontakt('Gewählte Person');
        $station = $this->kontakt('Gewählte Station');
        $this->kontakt('Unbeteiligt');
        $admin = $this->authenticatedClient();
        $db = Database::getInstance();
        $db->prepare('INSERT INTO horses (name) VALUES (?)')->execute(["Pferd {$this->u}"]);
        $pferd = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO horse_persons (horse_id, contact_id, station_contact_id, role) VALUES (?, ?, ?, 'owner')")
            ->execute([$pferd, $person, $station]);

        $body = $admin->get("/admin/horses/edit?id={$pferd}")->body;

        $this->assertStringContainsString("<option value=\"{$person}\" selected>Gewählte Person {$this->u}</option>", $body);
        $this->assertStringContainsString("<option value=\"{$station}\" selected>Gewählte Station {$this->u}</option>", $body);
        $this->assertStringNotContainsString("Unbeteiligt {$this->u}", $body);
        $this->assertMatchesRegularExpression('~src="/js/horse-search\.js\?v=[1-9]\d*"~', $body, 'Eine alte Fassung im Browser-Cache suchte Pferde statt Kontakte');
        $this->assertStringNotContainsString("Unbeteiligt {$this->u}", $admin->get('/admin/horses/create')->body);
    }
}
