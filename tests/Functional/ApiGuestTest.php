<?php
// tests/Functional/ApiGuestTest.php

namespace Tests\Functional;

use App\Api\GuestLimit;
use App\Database;
use Tests\Support\HttpResponse;

/**
 * /api/v1 ohne Schlüssel: genau das, was die Website Besuchern ohne Anmeldung
 * zeigt, mit Bremse, kleineren Seiten und ETag.
 */
class ApiGuestTest extends FunctionalTestCase {

    use ApiKeyHelper;

    /** @var array<int, int> */
    private array $pferde = [];

    /** @var array<int, int> */
    private array $kontakte = [];

    /** @var array<int, array{module: string, action: string}> */
    private array $gastrechte = [];

    protected function setUp(): void {
        parent::setUp();
        $this->authenticatedClient(); // Ersteinrichtung, siehe ApiStatsTest
        $this->gastrechte = Database::getInstance()->query(
            "SELECT p.module, p.action FROM group_permissions p JOIN `groups` g ON g.id = p.group_id WHERE g.slug = 'public'"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $this->zaehlerLeeren();
        $this->gastDarf(['horses', 'contacts']);
    }

    protected function tearDown(): void {
        $db = Database::getInstance();
        $this->gastDarf([]);
        $rueck = $db->prepare("INSERT INTO group_permissions (group_id, module, action) SELECT id, ?, ? FROM `groups` WHERE slug = 'public'");
        foreach ($this->gastrechte as $recht) {
            $rueck->execute([$recht['module'], $recht['action']]);
        }
        foreach ($this->pferde as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        foreach ($this->kontakte as $id) {
            $db->prepare('DELETE FROM contacts WHERE id = ?')->execute([$id]);
        }
        $db->exec("DELETE FROM api_keys WHERE label LIKE 'ApiGuestTest%'");
        $this->zaehlerLeeren();
        parent::tearDown();
    }

    private function zaehlerLeeren(): void {
        Database::getInstance()->exec('DELETE FROM api_guest_requests');
    }

    /** @param array<int, string> $module Bereiche, die Gäste lesen dürfen */
    private function gastDarf(array $module): void {
        $db = Database::getInstance();
        $db->exec("DELETE p FROM group_permissions p JOIN `groups` g ON g.id = p.group_id WHERE g.slug = 'public'");
        $neu = $db->prepare("INSERT INTO group_permissions (group_id, module, action) SELECT id, ?, 'view' FROM `groups` WHERE slug = 'public'");
        foreach ($module as $modul) {
            $neu->execute([$modul]);
        }
    }

    private function pferd(string $name, int $offen = 1): int {
        $db = Database::getInstance();
        $db->prepare('INSERT INTO horses (name, is_published) VALUES (?, ?)')->execute([$name, $offen]);
        return $this->pferde[] = (int)$db->lastInsertId();
    }

    private function kontakt(string $name, int $offen, int $freigegeben): int {
        $db = Database::getInstance();
        $db->prepare("INSERT INTO contacts (name, email, contact_info, is_published, contact_public) VALUES (?, ?, 'Notizgeheim', ?, ?)")
            ->execute([$name, strtolower(str_replace(' ', '', $name)) . '@example.org', $offen, $freigegeben]);
        return $this->kontakte[] = (int)$db->lastInsertId();
    }

    /** @return array{0: int, 1: mixed} Status und `data` oder `code` */
    private static function kurz(HttpResponse $antwort): array {
        $inhalt = json_decode($antwort->body, true);
        return [$antwort->statusCode, $inhalt['code'] ?? $inhalt['data'] ?? null];
    }

    public function testNurWasDieWebsiteZeigt(): void {
        $u = substr(uniqid(), -9);
        $offen = $this->pferd("Offen {$u}");
        $verborgen = $this->pferd("Verborgen {$u}", 0);
        $frei = $this->kontakt("Frei {$u}", 1, 1);
        $privat = $this->kontakt("Privat {$u}", 1, 0);
        $geheim = $this->kontakt("Geheim {$u}", 0, 1);
        $zeile = Database::getInstance()->prepare('INSERT INTO horse_persons (horse_id, contact_id, role) VALUES (?, ?, ?)');
        $zeile->execute([$offen, $privat, 'breeder']);
        $zeile->execute([$offen, $geheim, 'owner']);
        $gast = $this->newClient();

        [$status, $liste] = self::kurz($gast->get("/api/v1/horses?q_name={$u}"));
        $this->assertSame([200, ["Offen {$u}"]], [$status, array_column((array)$liste, 'name')]);
        $this->assertSame(["Privat {$u}", null], [$liste[0]['breeder'], $liste[0]['owner']]);
        foreach (['', '/pedigree', '/media', '/contacts'] as $teil) {
            $this->assertSame(200, $gast->get("/api/v1/horses/{$offen}{$teil}")->statusCode, $teil);
            $this->assertSame([404, 'not_found'], self::kurz($gast->get("/api/v1/horses/{$verborgen}{$teil}")), $teil);
        }
        $this->assertSame(200, $gast->get('/api/v1/horses/filters')->statusCode);

        // Kontaktdaten nur mit Zustimmung, wie auf /kontakt; die Notiz nie.
        $antwort = $gast->get("/api/v1/contacts/{$privat}");
        $this->assertNull(self::kurz($antwort)[1]['contact_details']);
        $this->assertStringNotContainsString('@example.org', $antwort->body);
        $antwort = $gast->get("/api/v1/contacts/{$frei}");
        $this->assertSame("frei{$u}@example.org", self::kurz($antwort)[1]['contact_details']['email']);
        $this->assertStringNotContainsString('Notizgeheim', $antwort->body);
        $this->assertSame([404, 'not_found'], self::kurz($gast->get("/api/v1/contacts/{$geheim}")));

        // Diese verlangen weiter einen Schlüssel.
        foreach (['/api/v1/contacts', '/api/v1/stats'] as $adresse) {
            $this->assertSame([401, 'unauthorized'], self::kurz($gast->get($adresse)), $adresse);
        }
        foreach (['/api/horses', '/api/horses/show?ueln=x', '/api/stats'] as $adresse) {
            $antwort = $gast->get($adresse);
            $this->assertSame([401, 'unauthorized'], [$antwort->statusCode, json_decode($antwort->body, true)['error']], $adresse);
        }

        // Ein falscher Schlüssel wird nicht zum Gast.
        foreach (['Bearer falsch', 'Basic eDp5', 'Bearer'] as $kopf) {
            $antwort = $gast->get("/api/v1/horses/{$offen}", ['Authorization' => $kopf]);
            $this->assertSame([401, 'unauthorized'], self::kurz($antwort), $kopf);
        }
    }

    /** Angaben, die Pferde- und Kontaktseite weglassen, fehlen auch hier. */
    public function testNichtsWasDieSeitenWeglassen(): void {
        $u = substr(uniqid(), -9);
        $db = Database::getInstance();
        $pferd = $this->pferd("Pferd {$u}");
        $db->prepare('UPDATE horses SET foreign_ueln = ? WHERE id = ?')->execute(["ALT{$u}", $pferd]);
        $nummer = $db->prepare('INSERT INTO horse_registrations (horse_id, registration_number, sort_order) VALUES (?, ?, ?)');
        $nummer->execute([$pferd, "ZWEI{$u}", 2]);
        $nummer->execute([$pferd, "EINS{$u}", 1]);
        $db->prepare("INSERT INTO horse_media (horse_id, type, file_name, caption, is_main) VALUES
                      (?, 'image', '/uploads/horses/a.jpg', ?, 1), (?, 'image', '/uploads/horses/b.jpg', ?, 0)")
            ->execute([$pferd, "Haupttext {$u}", $pferd, "Nebentext {$u}"]);
        $geheim = $this->kontakt("Geheim {$u}", 0, 0);
        $station = $this->kontakt("Station {$u}", 1, 1);
        $db->prepare("UPDATE contacts SET street = 'Neuer Weg', address = ? WHERE id = ?")->execute(["Altanschrift {$u}", $station]);
        $nurText = $this->kontakt("Nurtext {$u}", 1, 1);
        $db->prepare('UPDATE contacts SET address = ? WHERE id = ?')->execute(["Freitext {$u}", $nurText]);
        $zeile = $db->prepare("INSERT INTO horse_persons (horse_id, role, contact_id, station_contact_id, origin_country) VALUES (?, 'owner', ?, ?, ?)");
        $zeile->execute([$pferd, $geheim, $station, "Land {$u}"]);
        $zeile->execute([$pferd, null, null, "Allein {$u}"]);

        // Vater verknüpft, aber unveröffentlicht; die Mutter gibt es nur als Text.
        $db->prepare('UPDATE horses SET sire_id = ?, sire_name = ?, dam_name = ? WHERE id = ?')
            ->execute([$this->pferd("Entwurf {$u}", 0), "Vatertext {$u}", "Muttertext {$u}", $pferd]);

        $gast = $this->newClient();
        $web = $gast->get("/horse?id={$pferd}")->body . $gast->get("/kontakt?id={$station}")->body . $gast->get("/kontakt?id={$nurText}")->body;
        $api = '';
        foreach (["horses/{$pferd}", "horses?q_name={$u}", "horses/{$pferd}/media", "horses/{$pferd}/pedigree", "horses/{$pferd}/contacts", "contacts/{$station}", "contacts/{$nurText}"] as $teil) {
            $antwort = $gast->get("/api/v1/{$teil}");
            $this->assertSame(200, $antwort->statusCode, $teil);
            $api .= $antwort->body;
        }
        foreach (["ALT{$u}", "Haupttext {$u}", "Land {$u}", "Altanschrift {$u}", "Entwurf {$u}", "Vatertext {$u}"] as $weg) {
            $this->assertStringNotContainsString($weg, $web);
            $this->assertStringNotContainsString($weg, $api);
        }
        foreach (["EINS{$u}", "ZWEI{$u}", "Nebentext {$u}", "Allein {$u}", "Freitext {$u}", 'Neuer Weg', "Muttertext {$u}"] as $da) {
            $this->assertStringContainsString($da, $web);
            $this->assertStringContainsString($da, $api);
        }
        $daten = self::kurz($gast->get("/api/v1/horses/{$pferd}"))[1];
        $this->assertSame(["EINS{$u} / ZWEI{$u}", null], [$daten['foreign_ueln'], $daten['sire']]);

        // Mit Schlüssel bleiben die Felder, wie sie waren.
        $schluessel = $this->bearer($this->createApiKey($this->authenticatedClient(), "ApiGuestTest Seiten {$u}", ['horses.view']));
        $daten = self::kurz($gast->get("/api/v1/horses/{$pferd}", $schluessel))[1];
        $this->assertSame(["ALT{$u}", ['id' => null, 'name' => "Vatertext {$u}", 'ueln' => null]], [$daten['foreign_ueln'], $daten['sire']]);
    }

    public function testGastzugriffAus(): void {
        $u = substr(uniqid(), -9);
        $pferd = $this->pferd("Aus {$u}");
        $kontakt = $this->kontakt("Kontakt {$u}", 1, 1);
        Database::getInstance()->prepare("INSERT INTO horse_persons (horse_id, contact_id, role) VALUES (?, ?, 'breeder')")->execute([$pferd, $kontakt]);
        $schluessel = $this->bearer($this->createApiKey($this->authenticatedClient(), "ApiGuestTest {$u}", ['horses.view']));
        $gast = $this->newClient();

        // Ohne „Kontakte“: Pferde ja, Namen nein, und der Kontaktbereich sagt es.
        $this->gastDarf(['horses']);
        $this->assertNull(self::kurz($gast->get("/api/v1/horses/{$pferd}"))[1]['breeder']);
        foreach (["/api/v1/horses/{$pferd}/contacts", "/api/v1/contacts/{$kontakt}", "/api/v1/horses?q_breeder={$u}"] as $adresse) {
            $this->assertSame([401, 'guest_access_off'], self::kurz($gast->get($adresse)), $adresse);
        }

        $this->gastDarf([]);
        foreach (['/api/v1/horses', '/api/v1/horses/filters', "/api/v1/horses/{$pferd}", '/api/v1/horses/2000000000'] as $adresse) {
            $antwort = $gast->get($adresse);
            $this->assertSame([401, 'guest_access_off'], self::kurz($antwort), $adresse);
            $this->assertSame(['Bearer realm="api"', 'no-store'], [$antwort->header('WWW-Authenticate'), $antwort->header('Cache-Control')]);
            $this->assertStringNotContainsString($u, $antwort->body);
        }
        $this->assertSame(200, $gast->get("/api/v1/horses/{$pferd}", $schluessel)->statusCode, 'Mit Schlüssel ändert sich nichts.');
    }

    public function testBremseUndSeitengroesse(): void {
        $schluessel = $this->bearer($this->createApiKey($this->authenticatedClient(), 'ApiGuestTest Bremse', ['horses.view']));
        $gast = $this->newClient();

        $this->assertSame(200, $gast->get('/api/v1/horses?per_page=50')->statusCode);
        $this->assertSame([400, 'invalid_parameter'], self::kurz($gast->get('/api/v1/horses?per_page=51')));
        $this->assertSame(200, $gast->get('/api/v1/horses?per_page=100', $schluessel)->statusCode);

        $db = Database::getInstance();
        $anschluesse = $db->query('SELECT DISTINCT client FROM api_guest_requests')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertCount(1, $anschluesse);
        // Auch die nächste Minute füllen, falls sie gerade anbricht.
        $this->zaehlerLeeren();
        $voll = $db->prepare('INSERT INTO api_guest_requests (client, window_start, hits) VALUES (?, ?, ?)');
        $minute = intdiv(time(), 60) * 60;
        $voll->execute([$anschluesse[0], $minute, GuestLimit::GRENZE]);
        $voll->execute([$anschluesse[0], $minute + 60, GuestLimit::GRENZE]);
        $zuViel = $gast->get('/api/v1/horses');
        $this->assertSame([429, 'too_many_requests'], self::kurz($zuViel));
        $this->assertSame('Too Many Requests', json_decode($zuViel->body, true)['title']);
        $this->assertGreaterThan(0, (int)$zuViel->header('Retry-After'));
        $this->assertLessThanOrEqual(60, (int)$zuViel->header('Retry-After'));
        $this->assertSame(200, $gast->get('/api/v1/horses', $schluessel)->statusCode, 'Die Bremse trifft keine Schlüssel.');
        $this->assertSame(200, $gast->get('/katalog')->statusCode, 'Und nicht die Website.');
    }

    public function testEtag(): void {
        $u = substr(uniqid(), -9);
        $id = $this->pferd("Etag {$u}");
        $adresse = "/api/v1/horses/{$id}";
        $schluessel = $this->bearer($this->createApiKey($this->authenticatedClient(), "ApiGuestTest Etag {$u}", ['horses.view']));
        $gast = $this->newClient();

        $erste = $gast->get($adresse);
        $etag = (string)$erste->header('ETag');
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $etag);
        $this->assertSame(['private, no-cache', 'Authorization'], [$erste->header('Cache-Control'), $erste->header('Vary')]);

        foreach ([$etag, 'W/' . $etag, '"x", ' . rtrim($etag, '"') . '-gzip"'] as $bekannt) {
            $antwort = $gast->get($adresse, ['If-None-Match' => $bekannt]);
            $this->assertSame([304, '', $etag], [$antwort->statusCode, $antwort->body, $antwort->header('ETag')], $bekannt);
        }
        $this->assertSame(200, $gast->get($adresse, ['If-None-Match' => '"x"'])->statusCode);

        // Mit Schlüssel bleibt alles, wie es war.
        $mit = $gast->get($adresse, $schluessel + ['If-None-Match' => $etag]);
        $this->assertSame([200, 'no-store', null], [$mit->statusCode, $mit->header('Cache-Control'), $mit->header('ETag')]);

        $db = Database::getInstance();
        $db->prepare("UPDATE horses SET color = 'Rappe' WHERE id = ?")->execute([$id]);
        $this->assertSame(200, $gast->get($adresse, ['If-None-Match' => $etag])->statusCode, 'geändert');
        $db->prepare('UPDATE horses SET is_published = 0 WHERE id = ?')->execute([$id]);
        $weg = $gast->get($adresse, ['If-None-Match' => $etag]);
        $this->assertSame([404, null], [$weg->statusCode, $weg->header('ETag')], 'zurückgezogen');
    }
}
