<?php
// tests/Functional/ApiOpenApiTest.php

namespace Tests\Functional;

use App\Controllers\ApiDescriptionController;
use App\Database;
use Tests\Support\HttpResponse;
use Tests\Support\JsonSchemaPruefer;

/**
 * Hält die echten Antworten der API gegen src/Api/openapi.json.
 *
 * Jede Adresse wird mit jedem Status abgerufen, den die Datei nennt; fehlt
 * hier ein Abruf zu einer beschriebenen Antwort, schlägt der Test ebenfalls
 * fehl. Der Vergleich ist streng (JsonSchemaPruefer): Auch ein Feld fällt
 * auf, das nur im Code oder nur in der Datei dazugekommen ist.
 */
class ApiOpenApiTest extends FunctionalTestCase {

    use ApiKeyHelper;

    private const SCHLUESSEL = 'ApiOpenApiTest ';

    /** @var array<int, int> */
    private array $pferde = [];

    /** @var array<int, int> */
    private array $kontakte = [];

    protected function tearDown(): void {
        $db = Database::getInstance();
        foreach (['horses' => $this->pferde, 'contacts' => $this->kontakte] as $tabelle => $ids) {
            $loeschen = $db->prepare("DELETE FROM {$tabelle} WHERE id = ?");
            foreach ($ids as $id) {
                $loeschen->execute([$id]);
            }
        }
        $this->pferde = $this->kontakte = [];
        $db->prepare('DELETE FROM api_keys WHERE label LIKE ?')->execute([self::SCHLUESSEL . '%']);
        parent::tearDown();
    }

    public function testBeschreibungIstOhneSchluesselAbrufbar(): void {
        $this->authenticatedClient(); // Ersteinrichtung, siehe ApiStatsTest

        $antwort = $this->newClient()->get('/api/openapi');
        $this->assertSame(200, $antwort->statusCode);
        $this->assertSame('application/json; charset=utf-8', $antwort->header('Content-Type'));
        $this->assertStringEqualsFile(ApiDescriptionController::DATEI, $antwort->body);
    }

    public function testEchteAntwortenPassenZurBeschreibung(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        Database::getInstance()->exec('DELETE FROM api_guest_requests');
        ['pferd' => $pferd, 'kontakt' => $kontakt, 'verschlossen' => $verschlossen] = $this->bestandAnlegen($u);

        $voll = $this->createApiKey($admin, self::SCHLUESSEL . "voll {$u}");
        $eng = $this->createApiKey($admin, self::SCHLUESSEL . "eng {$u}", ['horses.view']);

        $nichts = $this->createApiKey($admin, self::SCHLUESSEL . "nichts {$u}", ['contacts.internal']);

        // [Adresse, Abfrage bzw. ID (mit Abfrage), Schlüssel, erwarteter Status]
        $abrufe = [
            ['/api/openapi', '', null, 200],

            ['/api/horses', '?search=' . $u, $voll, 200],
            ['/api/horses', '?search=' . $u . '&per_page=all', $voll, 200],
            ['/api/horses', '?search=' . $u, $eng, 200],
            ['/api/horses', '?search=nichts' . $u, $voll, 200],
            ['/api/horses', '', null, 401],

            ['/api/horses/show', '?ueln=V' . $u, $voll, 200],
            ['/api/horses/show', '', $voll, 400],
            ['/api/horses/show', '?ueln=fehlt' . $u, $voll, 404],
            ['/api/horses/show', '', null, 401],

            ['/api/stats', '', $voll, 200],
            ['/api/stats', '?metric=horses.created', $voll, 200],
            ['/api/stats', '?metric=audit_logs.created&filter=security&interval=week', $voll, 200],
            ['/api/stats', '?metric=x', $voll, 400],
            ['/api/stats', '?metric=horses.created&interval=x', $voll, 400],
            ['/api/stats', '?metric=horses.created&from=x', $voll, 400],
            ['/api/stats', '?metric=horses.created&from=2026-02-02&to=2026-02-01', $voll, 400],
            ['/api/stats', '?metric=horses.created&from=1900-01-01', $voll, 400],
            ['/api/stats', '?metric=horses.created&filter=x', $voll, 400],
            ['/api/stats', '', $eng, 403],
            ['/api/stats', '', null, 401],

            ['/api/v1/horses', '?q_name=' . $u . '&q_breeder=' . $u, $voll, 200],
            ['/api/v1/horses', '?q_name=' . $u, $eng, 200],
            ['/api/v1/horses', '?q_name=nichts' . $u, $voll, 200],
            ['/api/v1/horses', '?q_sex=x', $voll, 400],
            ['/api/v1/horses', '?per_page=all', $voll, 400],
            ['/api/v1/horses', '?q_breeder=' . $u, $eng, 403],
            ['/api/v1/horses', '', $nichts, 403],
            ['/api/v1/horses', '', 'falsch', 401],

            ['/api/v1/horses/filters', '', $voll, 200],
            ['/api/v1/horses/filters', '', $nichts, 403],
            ['/api/v1/horses/filters', '', 'falsch', 401],

            ['/api/v1/horses/{id}', $pferd, $voll, 200],
            ['/api/v1/horses/{id}', $pferd, $eng, 200],
            ['/api/v1/horses/{id}', $pferd, $nichts, 403],
            ['/api/v1/horses/{id}', 2000000000, $voll, 404],
            ['/api/v1/horses/{id}', 'x', $voll, 404],
            ['/api/v1/horses/{id}', $pferd, 'falsch', 401],

            ['/api/v1/horses/{id}/pedigree', $pferd, $voll, 200],
            ['/api/v1/horses/{id}/pedigree', $pferd . '?generations=6', $voll, 400],
            ['/api/v1/horses/{id}/pedigree', $pferd, $nichts, 403],
            ['/api/v1/horses/{id}/pedigree', 2000000000, $voll, 404],
            ['/api/v1/horses/{id}/pedigree', $pferd, 'falsch', 401],

            ['/api/v1/horses/{id}/media', $pferd, $voll, 200],
            ['/api/v1/horses/{id}/media', $pferd, $nichts, 403],
            ['/api/v1/horses/{id}/media', 2000000000, $voll, 404],
            ['/api/v1/horses/{id}/media', $pferd, 'falsch', 401],

            ['/api/v1/horses/{id}/contacts', $pferd, $voll, 200],
            ['/api/v1/horses/{id}/contacts', $pferd, $eng, 403],
            ['/api/v1/horses/{id}/contacts', 2000000000, $voll, 404],
            ['/api/v1/horses/{id}/contacts', $pferd, 'falsch', 401],

            ['/api/v1/contacts', '?search=' . $u, $voll, 200],
            ['/api/v1/contacts', '?is_breeder=2', $voll, 400],
            ['/api/v1/contacts', '', $eng, 403],
            ['/api/v1/contacts', '', null, 401],

            ['/api/v1/contacts/{id}', $kontakt, $voll, 200],
            ['/api/v1/contacts/{id}', $verschlossen, $voll, 200],
            ['/api/v1/contacts/{id}', $kontakt, $eng, 403],
            ['/api/v1/contacts/{id}', 2000000000, $voll, 404],
            ['/api/v1/contacts/{id}', $kontakt, 'falsch', 401],

            ['/api/v1/stats', '', $voll, 200],
            ['/api/v1/stats', '?metric=horses.created&interval=', $voll, 200],
            ['/api/v1/stats', '?metric=x', $voll, 400],
            ['/api/v1/stats', '?metric[]=x', $voll, 400],
            ['/api/v1/stats', '?metric=horses.created&interval=x', $voll, 400],
            ['/api/v1/stats', '?metric=horses.created&from=x', $voll, 400],
            ['/api/v1/stats', '', $eng, 403],
            ['/api/v1/stats', '', null, 401],
        ];

        $pruefer = JsonSchemaPruefer::ausDatei(ApiDescriptionController::DATEI);
        $client = $this->newClient();
        // Ohne Schlüssel antwortet jede Adresse mit 200, bei der die Datei das
        // zulässt, sonst mit 401. Gäste lesen Pferde und Kontakte (Vorgabe).
        foreach (get_object_vars($pruefer->dokument()->paths) as $adresse => $eintrag) {
            if ($adresse !== '/api/openapi') {
                $id = $adresse === '/api/v1/contacts/{id}' ? $kontakt : (str_contains($adresse, '{id}') ? $pferd : '');
                $abrufe[] = [$adresse, $id, null, isset($eintrag->get->security) ? 401 : 200];
            }
        }
        $gesehen = [];
        foreach ($abrufe as [$adresse, $abfrage, $schluessel, $status]) {
            $aufruf = $adresse . $abfrage;
            if (str_contains($adresse, '{id}')) {
                [$id, $rest] = explode('?', $abfrage . '?', 2);
                $aufruf = str_replace('{id}', $id, $adresse) . '?' . rtrim($rest, '?');
            }
            $antwort = $client->get($aufruf, $schluessel === null ? [] : $this->bearer($schluessel));
            $this->assertSame($status, $antwort->statusCode, $aufruf . "\n" . $antwort->body);
            $this->assertPasst($pruefer, $adresse, $aufruf, $antwort);
            $gesehen[$adresse . ' ' . $status] = true;
        }

        $beschrieben = [];
        foreach (get_object_vars($pruefer->dokument()->paths) as $adresse => $eintrag) {
            foreach (array_keys(get_object_vars($eintrag->get->responses)) as $status) {
                $beschrieben[$adresse . ' ' . $status] = true;
            }
        }
        ksort($gesehen);
        ksort($beschrieben);
        $this->assertSame(
            array_keys($beschrieben),
            array_keys($gesehen),
            'Jede beschriebene Antwort muss hier einmal echt abgerufen werden.'
        );
    }

    private function assertPasst(JsonSchemaPruefer $pruefer, string $adresse, string $aufruf, HttpResponse $antwort): void {
        $beschreibung = $pruefer->dokument()->paths->{$adresse}->get->responses->{(string)$antwort->statusCode} ?? null;
        $this->assertNotNull($beschreibung, "{$aufruf}: Status {$antwort->statusCode} ist nicht beschrieben.");
        if (isset($beschreibung->{'$ref'})) {
            $beschreibung = $pruefer->verweis($beschreibung->{'$ref'});
        }
        $art = array_key_first(get_object_vars($beschreibung->content));
        $this->assertSame($art . '; charset=utf-8', $antwort->header('Content-Type'), $aufruf);

        $inhalt = json_decode($antwort->body, false, 512, JSON_THROW_ON_ERROR);
        $funde = $pruefer->abweichungen($inhalt, $beschreibung->content->{$art}->schema);
        if ($art === 'application/problem+json') {
            $this->assertSame($antwort->statusCode, $inhalt->status, $aufruf);
        }
        $this->assertSame([], $funde, $aufruf . " weicht von src/Api/openapi.json ab:\n" . implode("\n", $funde));
    }

    /**
     * Ein Pferd mit möglichst vielen gefüllten Feldern, dazu Eltern, ein fast
     * leeres Pferd und zwei Kontakte - so kommen gefüllte und leere Fassungen
     * jedes Felds vor.
     *
     * @return array{pferd: int, kontakt: int, verschlossen: int}
     */
    private function bestandAnlegen(string $u): array {
        $db = Database::getInstance();

        $db->prepare(
            "INSERT INTO contacts (name, city, country, website, email, phone, is_breeder, contact_public, is_published)
             VALUES (?, 'Musterstadt', 'DE', 'https://example.org/', 'openapi@example.org', '0123 456', 1, 1, 1)"
        )->execute(["Kontakt {$u}"]);
        $kontakt = $this->kontakte[] = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO contacts (name, is_published) VALUES (?, 1)')->execute(["Verschlossen {$u}"]);
        $verschlossen = $this->kontakte[] = (int)$db->lastInsertId();

        $pferd = $db->prepare(
            "INSERT INTO horses (name, ueln, birth_year, birth_date, color, sex, breed, height_cm, is_deceased,
                                 death_year, sire_id, dam_name, breeding_station_id, breeding_station, is_published)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
        );
        $pferd->execute(["Leer {$u}", null, null, null, null, null, null, null, 0, null, null, null, null, null]);
        $vater = $this->pferde[] = (int)$db->lastInsertId();
        $pferd->execute([
            "Voll {$u}", "V{$u}", 2001, '2001-05-04', 'Rappe', 'stallion', 'Trakehner', 146, 1,
            2020, $vater, "Mutter {$u}", $kontakt, "Kontakt {$u}",
        ]);
        $kind = $this->pferde[] = (int)$db->lastInsertId();

        $rolle = $db->prepare('INSERT INTO horse_persons (horse_id, contact_id, role) VALUES (?, ?, ?)');
        $rolle->execute([$kind, $kontakt, 'breeder']);
        $rolle->execute([$kind, $kontakt, 'owner']);

        $db->prepare("INSERT INTO horse_media (horse_id, type, file_name, video_url, caption, is_main) VALUES
            (?, 'image', '/uploads/horses/openapi.jpg', NULL, NULL, 1),
            (?, 'video', NULL, 'https://www.youtube.com/watch?v=x', 'Beschriftung', 0)")->execute([$kind, $kind]);

        $db->prepare("INSERT INTO horse_registrations (horse_id, registration_number) VALUES (?, 'WEITERE-1')")->execute([$kind]);
        $db->prepare("UPDATE horses SET description = 'Text', castration_date = '2003-04-05' WHERE id = ?")->execute([$kind]);
        $db->prepare("INSERT INTO horse_persons (horse_id, role, origin_country, from_year, until_year) VALUES (?, 'keeper', 'NO', 2003, 2004)")->execute([$kind]);

        return ['pferd' => $kind, 'kontakt' => $kontakt, 'verschlossen' => $verschlossen];
    }
}
