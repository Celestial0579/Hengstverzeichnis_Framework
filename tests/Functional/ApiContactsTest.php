<?php
// tests/Functional/ApiContactsTest.php

namespace Tests\Functional;

use App\Database;

/**
 * Kontakte über die API. Der Schwerpunkt liegt darauf, was NICHT
 * herausgegeben wird.
 */
class ApiContactsTest extends FunctionalTestCase {

    use ApiKeyHelper;

    /** @var array<int, int> */
    private array $kontakte = [];

    /** @var array<int, int> */
    private array $pferde = [];

    protected function tearDown(): void {
        $db = Database::getInstance();
        foreach ($this->pferde as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        foreach ($this->kontakte as $id) {
            $db->prepare('DELETE FROM contacts WHERE id = ?')->execute([$id]);
        }
        $db->exec("DELETE FROM api_keys WHERE label LIKE 'ApiContactsTest%'");
        parent::tearDown();
    }

    /** Legt einen Kontakt an, bei dem jede private Angabe die Marke "geheim" trägt. */
    private function kontakt(string $name, bool $freigegeben, bool $veroeffentlicht = true, bool $zuechter = false): int {
        $db = Database::getInstance();
        $db->prepare(
            "INSERT INTO contacts (name, city, website, contact_person, contact_info, street, house_number, postal_code,
                                   address, email, phone, mobile, is_breeder, contact_public, is_published)
             VALUES (?, 'Musterstadt', 'javascript:alert(1)', 'geheim-person', 'geheim-notiz', 'geheim-weg', 'geheim-1',
                     'geheim-plz', 'geheim-anschrift', 'geheim@example.org', 'geheim-tel', 'geheim-mobil', ?, ?, ?)"
        )->execute([$name, (int)$zuechter, (int)$freigegeben, (int)$veroeffentlicht]);
        return $this->kontakte[] = (int)$db->lastInsertId();
    }

    public function testListeNenntNurOeffentlichesUndNieKontaktdaten(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $this->kontakt("A {$u}", false);
        $this->kontakt("B {$u}", true, zuechter: true);
        $this->kontakt("C {$u}", true, veroeffentlicht: false);

        // Selbst mit allen Rechten und mit ausdrücklichem contacts.internal.
        foreach ([null, ['contacts.view', 'contacts.internal']] as $rechte) {
            $k = $this->bearer($this->createApiKey($admin, 'ApiContactsTest Liste ' . count($rechte ?? []) . $u, $rechte));
            $client = $this->newClient();
            $antwort = $client->get("/api/v1/contacts?search={$u}", $k);
            $this->assertSame(200, $antwort->statusCode, $antwort->body);
            $this->assertStringNotContainsString('geheim', $antwort->body);

            $inhalt = json_decode($antwort->body, true);
            $this->assertSame(["A {$u}", "B {$u}"], array_column($inhalt['data'], 'name'));
            $this->assertSame(2, $inhalt['meta']['total']);
            $this->assertNull($inhalt['data'][0]['website'], 'nur http(s)');

            $zuechter = json_decode($client->get("/api/v1/contacts?search={$u}&is_breeder=1", $k)->body, true);
            $this->assertSame(["B {$u}"], array_column($zuechter['data'], 'name'));

            // Die Suche darf kein Orakel für verborgene Angaben sein.
            foreach (['geheim-tel', 'geheim@example.org', 'geheim-notiz', 'geheim-weg'] as $begriff) {
                $treffer = json_decode($client->get('/api/v1/contacts?search=' . urlencode($begriff), $k)->body, true);
                $this->assertSame(0, $treffer['meta']['total'], $begriff);
            }
        }
    }

    public function testListeOhneRechtWirdAbgelehnt(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $this->kontakt("A {$u}", true);
        $k = $this->bearer($this->createApiKey($admin, "ApiContactsTest ohne {$u}", ['horses.view', 'contacts.internal']));

        $antwort = $this->newClient()->get("/api/v1/contacts?search={$u}", $k);
        $this->assertSame(403, $antwort->statusCode);
        $this->assertStringNotContainsString($u, $antwort->body);
    }

    /**
     * Der Kern von Schritt 5 (#168): Private Angaben gibt es ohne Freigabe nur
     * mit einem Schlüssel, bei dem `contacts.internal` einzeln angehakt ist.
     */
    public function testPrivateKontaktdatenNurMitAusdruecklichemRecht(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $verschlossen = $this->kontakt("Verschlossen {$u}", false);
        $frei = $this->kontakt("Frei {$u}", true);
        $unveroeffentlicht = $this->kontakt("Unveröffentlicht {$u}", true, veroeffentlicht: false);

        $schluessel = [
            'lesen' => ['contacts.view'],
            'alle' => null, // "Alle meine Rechte" eines Administrators
            'intern' => ['contacts.view', 'contacts.internal'],
        ];
        $gesehen = [];
        foreach ($schluessel as $art => $rechte) {
            $k = $this->bearer($this->createApiKey($admin, "ApiContactsTest {$art} {$u}", $rechte));
            $client = $this->newClient();

            $antwort = $client->get("/api/v1/contacts/{$verschlossen}", $k);
            $this->assertSame(200, $antwort->statusCode, $antwort->body);
            $daten = json_decode($antwort->body, true)['data'];
            $this->assertFalse($daten['contact_public']);
            $gesehen[$art] = $daten['contact_details'] !== null;
            $this->assertSame($gesehen[$art], str_contains($antwort->body, 'geheim'), $art);

            // Mit Zustimmung des Kontakts sieht sie jeder Schlüssel mit contacts.view.
            $offen = $client->get("/api/v1/contacts/{$frei}", $k);
            $this->assertSame('geheim@example.org', json_decode($offen->body, true)['data']['contact_details']['email'], $art);

            foreach ([$antwort, $offen] as $eine) {
                $this->assertStringNotContainsString('geheim-notiz', $eine->body, 'Die interne Notiz gibt es nie');
            }
            $this->assertSame(404, $client->get("/api/v1/contacts/{$unveroeffentlicht}", $k)->statusCode, $art);
        }
        $this->assertSame(['lesen' => false, 'alle' => false, 'intern' => true], $gesehen);
    }

    /** contacts.internal allein öffnet nichts, und die Absage verrät nicht, ob es den Kontakt gibt. */
    public function testInternalOhneLesenGenuegtNicht(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $id = $this->kontakt("Nur intern {$u}", true);
        $k = $this->bearer($this->createApiKey($admin, "ApiContactsTest nurintern {$u}", ['contacts.internal']));

        $client = $this->newClient();
        $antwort = $client->get("/api/v1/contacts/{$id}", $k);
        $this->assertSame(403, $antwort->statusCode);
        $this->assertSame($client->get('/api/v1/contacts/2000000000', $k)->body, $antwort->body);
    }

    /** Auch mit allen Rechten steht in den Pferde-Adressen keine private Angabe. */
    public function testPferdeAdressenTragenNieKontaktdaten(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        [$kontakt, $pferd] = $this->kontaktMitPferden($u);
        $k = $this->bearer($this->createApiKey($admin, "ApiContactsTest pferde {$u}", ['horses.view', 'contacts.view', 'contacts.internal']));

        $client = $this->newClient();
        foreach ([
            "/api/horses?search={$u}", "/api/horses/show?ueln=K{$u}", "/api/v1/horses?q_name={$u}",
            '/api/v1/horses/filters', "/api/v1/horses/{$pferd}", "/api/v1/horses/{$pferd}/pedigree", "/api/v1/horses/{$pferd}/media",
            "/api/v1/horses/{$pferd}/contacts",
        ] as $adresse) {
            $antwort = $client->get($adresse, $k);
            $this->assertSame(200, $antwort->statusCode, $adresse);
            $this->assertStringNotContainsString('geheim', $antwort->body, $adresse);
        }
        $this->assertStringContainsString("Kontakt {$u}", $client->get("/api/horses?search={$u}", $k)->body, 'Gegenprobe: Der Name kommt an');
    }

    public function testPferdeDesKontaktsJeRolle(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        [$kontakt] = $this->kontaktMitPferden($u);

        $rollen = function (array $rechte) use ($admin, $kontakt, $u): ?array {
            $k = $this->createApiKey($admin, 'ApiContactsTest Rollen ' . count($rechte) . $u, $rechte);
            $daten = json_decode($this->newClient()->get("/api/v1/contacts/{$kontakt}", $this->bearer($k))->body, true)['data'];
            $this->assertFalse($daten['horses_truncated']);
            return $daten['horses'] === null ? null : array_map(static fn(array $p): string => $p['role'] . ' ' . $p['name'], $daten['horses']);
        };

        // Das unveröffentlichte Pferd fehlt, jede Rolle steht einmal da.
        $this->assertSame(["breeder P {$u}", "owner P {$u}", "station P {$u}"], $rollen(['contacts.view', 'horses.view']));
        $this->assertNull($rollen(['contacts.view']), 'ohne horses.view: unbekannt, nicht "keine"');
    }

    /** @return array{0: int, 1: int} Kontakt und veröffentlichtes Pferd */
    private function kontaktMitPferden(string $u): array {
        $db = Database::getInstance();
        $kontakt = $this->kontakt("Kontakt {$u}", false);

        $pferd = $db->prepare('INSERT INTO horses (name, ueln, breeding_station_id, is_published) VALUES (?, ?, ?, ?)');
        $rolle = $db->prepare('INSERT INTO horse_persons (horse_id, contact_id, role, station_contact_id) VALUES (?, ?, ?, ?)');
        foreach ([['P', "K{$u}", 1], ['Verborgen', null, 0]] as [$name, $ueln, $veroeffentlicht]) {
            $pferd->execute(["{$name} {$u}", $ueln, $kontakt, $veroeffentlicht]);
            $id = $this->pferde[] = (int)$db->lastInsertId();
            $rolle->execute([$id, $kontakt, 'breeder', $kontakt]);
            $rolle->execute([$id, $kontakt, 'owner', null]);
        }
        return [$kontakt, $this->pferde[0]];
    }
}
