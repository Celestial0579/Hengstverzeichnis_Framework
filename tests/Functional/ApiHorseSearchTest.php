<?php
// tests/Functional/ApiHorseSearchTest.php

namespace Tests\Functional;

use App\Database;

/**
 * /api/v1/horses: dieselben Filter wie der Katalog, dieselben Grenzen wie
 * die übrige API.
 */
class ApiHorseSearchTest extends FunctionalTestCase {

    use ApiKeyHelper;

    /** @var array<int, int> */
    private array $pferde = [];
    private int $kontakt = 0;

    protected function tearDown(): void {
        $db = Database::getInstance();
        foreach ($this->pferde as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        $db->prepare('DELETE FROM contacts WHERE id = ?')->execute([$this->kontakt]);
        $db->exec("DELETE FROM api_keys WHERE label LIKE 'ApiHorseSearchTest%'");
        parent::tearDown();
    }

    /** @param array<string, mixed> $felder */
    private function pferd(array $felder): int {
        $db = Database::getInstance();
        $felder += ['is_published' => 1];
        $db->prepare(sprintf(
            'INSERT INTO horses (%s) VALUES (%s)',
            implode(', ', array_keys($felder)),
            implode(', ', array_fill(0, count($felder), '?'))
        ))->execute(array_values($felder));
        return $this->pferde[] = (int)$db->lastInsertId();
    }

    /** @return array{0: array<int, string>, 1: array<string, mixed>} Namen und meta */
    private function suche(string $schluessel, array $filter): array {
        $antwort = $this->newClient()->get('/api/v1/horses?' . http_build_query($filter), $this->bearer($schluessel));
        $this->assertSame(200, $antwort->statusCode, $antwort->body);
        $inhalt = json_decode($antwort->body, true);
        return [array_column($inhalt['data'], 'name'), $inhalt['meta']];
    }

    public function testFilterWirkenWieImKatalogUndZusammen(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $this->pferd(['name' => "A {$u}", 'color' => 'Braun', 'sex' => 'mare', 'height_cm' => 140, 'birth_year' => 2010]);
        $this->pferd(['name' => "B {$u}", 'color' => 'Dunkelbraun', 'sex' => 'stallion', 'height_cm' => 150, 'birth_year' => 2012]);
        $this->pferd(['name' => "C {$u}", 'color' => 'Braun', 'sex' => 'stallion', 'height_cm' => 160, 'is_published' => 0]);
        $k = $this->createApiKey($admin, "ApiHorseSearchTest {$u}");

        $this->assertSame(["A {$u}", "B {$u}"], $this->suche($k, ['q_name' => $u])[0], 'Unveröffentlichtes fehlt');
        $this->assertSame(["A {$u}"], $this->suche($k, ['q_name' => $u, 'q_color' => 'Braun'])[0], 'Farbe gilt genau');
        $this->assertSame(["B {$u}"], $this->suche($k, ['q_name' => $u, 'q_sex' => 'stallion'])[0]);
        $this->assertSame(["B {$u}"], $this->suche($k, ['q_name' => $u, 'height_from' => 145])[0]);
        $this->assertSame([], $this->suche($k, ['q_name' => $u, 'height_from' => 145, 'q_color' => 'Braun'])[0]);

        // Dieselbe Trefferzahl wie die Katalogseite.
        $katalog = json_decode($admin->get('/katalog?ajax=1&q_color=Braun&q_name=' . $u)->body, true);
        $this->assertSame($this->suche($k, ['q_name' => $u, 'q_color' => 'Braun'])[1]['total'], $katalog['count']);
    }

    public function testAuswahllistenNurAusVeroeffentlichtenPferden(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $this->pferd(['name' => "A {$u}", 'color' => "Farbe {$u}", 'breed' => "Rasse {$u}"]);
        $this->pferd(['name' => "B {$u}", 'color' => "Verborgen {$u}", 'is_published' => 0]);

        $lies = function (array $rechte) use ($admin, $u): array {
            $k = $this->createApiKey($admin, 'ApiHorseSearchTest Listen ' . implode($rechte) . $u, $rechte);
            return json_decode($this->newClient()->get('/api/v1/horses/filters', $this->bearer($k))->body, true);
        };

        $listen = $lies(['horses.view'])['data'];
        $this->assertContains("Farbe {$u}", $listen['colors']);
        $this->assertContains("Rasse {$u}", $listen['breeds']);
        $this->assertNotContains("Verborgen {$u}", $listen['colors']);

        $this->assertSame('forbidden', $lies(['contacts.view'])['code']);
    }

    public function testSeitenweise(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        for ($i = 0; $i < 12; $i++) {
            $this->pferd(['name' => sprintf('%02d %s', $i, $u)]);
        }
        $k = $this->createApiKey($admin, "ApiHorseSearchTest Seiten {$u}");

        [$namen, $meta] = $this->suche($k, ['q_name' => $u, 'per_page' => 10, 'page' => 2]);
        $this->assertSame(["10 {$u}", "11 {$u}"], $namen);
        $this->assertSame(['page' => 2, 'per_page' => 10, 'total_pages' => 2, 'total' => 12], $meta);

        // Hinter dem Ende kommt nichts mehr - nicht noch einmal die letzte Seite.
        [$namen, $meta] = $this->suche($k, ['q_name' => $u, 'per_page' => 10, 'page' => 3]);
        $this->assertSame([[], 3, 2], [$namen, $meta['page'], $meta['total_pages']]);
        $this->assertCount(7, $this->suche($k, ['q_name' => $u, 'per_page' => 7])[0], 'jede Größe bis 100');
        $this->assertSame(0, $this->suche($k, ['q_name' => "nichts{$u}"])[1]['total_pages']);
    }

    /** Ein Tippfehler fällt auf, statt eine ungefilterte Liste zu liefern. */
    public function testUnbrauchbareAngabenWerdenGenannt(): void {
        $admin = $this->authenticatedClient();
        $k = $this->bearer($this->createApiKey($admin, 'ApiHorseSearchTest Angaben ' . uniqid(), ['horses.view']));
        $client = $this->newClient();

        foreach ([
            'q_sex' => 'x', 'q_status' => 'Active', 'birth_year_from' => 'abc', 'height_to' => '-1',
            'birth_date_from' => '2026-02-31', 'page' => '0', 'per_page' => '101', 'q_name' => ['a'], 'search' => "\xff",
        ] as $name => $wert) {
            $antwort = $client->get('/api/v1/horses?' . http_build_query([$name => $wert]), $k);
            $inhalt = json_decode($antwort->body, true);
            $this->assertSame([400, 'invalid_parameter', $name], [$antwort->statusCode, $inhalt['code'] ?? null, $inhalt['parameter'] ?? null], $antwort->body);
        }

        // Ein leeres Formularfeld ist kein Filter.
        $this->assertSame(200, $client->get('/api/v1/horses?q_sex=&birth_year_from=&page=&per_page=', $k)->statusCode);
    }

    /** Kontaktfilter und Kontaktnamen hängen an contacts.view, alles an horses.view. */
    public function testRechteDesSchluessels(): void {
        $admin = $this->authenticatedClient();
        $db = Database::getInstance();
        $u = uniqid();
        $db->prepare('INSERT INTO contacts (name, is_published) VALUES (?, 1)')->execute(["Zucht {$u}"]);
        $this->kontakt = (int)$db->lastInsertId();
        $id = $this->pferd(['name' => "Pferd {$u}"]);
        $db->prepare("INSERT INTO horse_persons (horse_id, contact_id, role) VALUES (?, ?, 'breeder')")->execute([$id, $this->kontakt]);

        $mit = $this->createApiKey($admin, "ApiHorseSearchTest mit {$u}", ['horses.view', 'contacts.view']);
        $this->assertSame(["Pferd {$u}"], $this->suche($mit, ['q_breeder' => "Zucht {$u}"])[0]);

        $ohne = $this->createApiKey($admin, "ApiHorseSearchTest ohne {$u}", ['horses.view']);
        $absage = $this->newClient()->get('/api/v1/horses?q_breeder=' . urlencode("Zucht {$u}"), $this->bearer($ohne));
        $this->assertSame(403, $absage->statusCode);
        // Auch über den allgemeinen Suchbegriff ist der Name nicht zu finden.
        $this->assertSame([], $this->suche($ohne, ['search' => "Zucht {$u}"])[0]);

        $fremd = $this->createApiKey($admin, "ApiHorseSearchTest fremd {$u}", ['contacts.view']);
        $client = $this->newClient();
        $absage = $client->get('/api/v1/horses?q_name=' . $u, $this->bearer($fremd));
        $this->assertSame(403, $absage->statusCode);
        $this->assertSame($absage->body, $client->get('/api/v1/horses?q_name=nichts', $this->bearer($fremd))->body, 'verrät nichts');
    }
}
