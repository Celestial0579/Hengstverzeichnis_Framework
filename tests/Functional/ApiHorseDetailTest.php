<?php
// tests/Functional/ApiHorseDetailTest.php

namespace Tests\Functional;

use App\Database;
use Tests\Support\HttpResponse;

/** Stammbaum und Medien: richtiger Inhalt, und nichts Unveröffentlichtes. */
class ApiHorseDetailTest extends FunctionalTestCase {

    use ApiKeyHelper;

    /** @var array<int, int> */
    private array $pferde = [];

    protected function tearDown(): void {
        $db = Database::getInstance();
        foreach (array_reverse($this->pferde) as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        $db->exec("DELETE FROM api_keys WHERE label LIKE 'ApiHorseDetailTest%'");
        $this->vorfahrenNennen(false);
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

    public function testStammbaumOhneUnveroeffentlichteVorfahren(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $grossvater = $this->pferd(['name' => "Grossvater {$u}"]);
        $vater = $this->pferd(['name' => "Vater {$u}", 'sire_id' => $grossvater, 'dam_name' => "Text {$u}", 'color' => 'Rappe']);
        $mutter = $this->pferd(['name' => "Geheim {$u}", 'is_published' => 0]);
        $kind = $this->pferd(['name' => "Kind {$u}", 'sire_id' => $vater, 'dam_id' => $mutter]);
        $k = $this->createApiKey($admin, "ApiHorseDetailTest {$u}", ['horses.view']);

        $antwort = $this->newClient()->get("/api/v1/horses/{$kind}/pedigree", $this->bearer($k));
        $this->assertSame(200, $antwort->statusCode, $antwort->body);
        $baum = json_decode($antwort->body, true)['data'];

        $this->assertSame($kind, $baum['id']);
        $this->assertSame("Vater {$u}", $baum['sire']['name']);
        $this->assertSame('Rappe', $baum['sire']['color']);
        $this->assertSame($grossvater, $baum['sire']['sire']['id']);
        $this->assertSame([null, "Text {$u}", true], [
            $baum['sire']['dam']['id'], $baum['sire']['dam']['name'], $baum['sire']['dam']['is_placeholder'],
        ]);

        // Die Mutter ist verknüpft, aber nicht veröffentlicht: weder Name noch
        // Kennung dürfen irgendwo in der Antwort stehen.
        $this->assertNull($baum['dam']);
        $this->assertStringNotContainsString("Geheim {$u}", $antwort->body);
        $this->assertStringNotContainsString('"id":' . $mutter . ',', $antwort->body);
        $this->assertStringNotContainsString('_id"', $antwort->body, 'sire_id/dam_id bleiben intern');

        $eine = json_decode($this->newClient()->get("/api/v1/horses/{$kind}/pedigree?generations=1", $this->bearer($k))->body, true);
        $this->assertSame("Vater {$u}", $eine['data']['sire']['name']);
        $this->assertNull($eine['data']['sire']['sire'], 'nur eine Generation');
    }

    /** Systemeinstellung „Unveröffentlichte Vorfahren im Stammbaum mit Name und Lebensnummer nennen“ */
    private function vorfahrenNennen(bool $an): void {
        $db = Database::getInstance();
        $db->exec("DELETE FROM settings WHERE setting_key = 'pedigree_name_unpublished'");
        if ($an) {
            $db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('pedigree_name_unpublished', '1')");
        }
    }

    /**
     * Die Einstellung gilt nur für die Anzeige auf der Website. Die API nennt
     * unveröffentlichte Vorfahren nie: kein Name, keine Lebensnummer, keine
     * Kennung, keine Medien, und auch nicht, wer hinter ihnen steht.
     */
    public function testNamensoptionDerWebsiteGiltNichtFuerDieApi(): void {
        $admin = $this->authenticatedClient();
        $u = substr(uniqid(), -9);
        $db = Database::getInstance();

        $dahinter = $this->pferd(['name' => "Dahinter {$u}"]);
        $verborgen = $medien = [];
        foreach (['A', 'B'] as $x) {
            $verborgen[] = $id = $this->pferd([
                'name' => "Geheim{$u} {$x}", 'ueln' => "GEHEIM{$u}{$x}", 'color' => "Geheim{$u}",
                'image_url' => "/uploads/horses/geheim{$u}{$x}.jpg", 'sire_id' => $dahinter, 'is_published' => 0,
            ]);
            $db->prepare("INSERT INTO horse_media (horse_id, type, file_name, caption) VALUES (?, 'image', ?, ?)")
                ->execute([$id, "/uploads/horses/geheim{$u}{$x}.jpg", "Geheim{$u}"]);
            $medien[] = (int)$db->lastInsertId();
        }
        $vater = $this->pferd(['name' => "Vater {$u}", 'sire_id' => $verborgen[0]]);
        $kind = $this->pferd(['name' => "Kind {$u}", 'ueln' => "KIND{$u}", 'sire_id' => $vater, 'dam_id' => $verborgen[1]]);

        $schluessel = [
            'horses.view' => $this->bearer($this->createApiKey($admin, "ApiHorseDetailTest lesen {$u}", ['horses.view'])),
            'alle Rechte' => $this->bearer($this->createApiKey($admin, "ApiHorseDetailTest alle {$u}")),
        ];
        $adressen = [
            "/api/v1/horses/{$kind}/pedigree?generations=5", "/api/v1/horses/{$vater}/pedigree",
            "/api/v1/horses/{$kind}/media", "/api/v1/horses/{$kind}", "/api/v1/horses/{$vater}",
            "/api/v1/horses?q_name={$u}", "/api/horses?search={$u}", "/api/horses/show?ueln=KIND{$u}",
        ];
        $client = $this->newClient();
        $abruf = static fn(array $kopf): array => array_map(
            static fn(string $adresse): HttpResponse => $client->get($adresse, $kopf),
            array_combine($adressen, $adressen)
        );
        $texte = static fn(array $antworten): array => array_map(static fn(HttpResponse $a): string => $a->body, $antworten);

        $vorher = $texte($abruf($schluessel['horses.view']));
        $this->vorfahrenNennen(true);
        $this->assertStringContainsString("Geheim{$u} A", $client->get("/horse?id={$kind}")->body,
            'Die Einstellung wirkt auf der Website, sonst prüft dieser Test nichts');

        foreach ($schluessel as $art => $kopf) {
            $antworten = $abruf($kopf);
            foreach ($antworten as $adresse => $antwort) {
                $this->assertSame(200, $antwort->statusCode, "{$art}: {$adresse}");
                $this->assertStringNotContainsStringIgnoringCase('geheim', $antwort->body, "{$art}: {$adresse}");
                $this->assertDoesNotMatchRegularExpression(
                    '~"id":(' . implode('|', $verborgen) . ')[,}]|/horse\?id=(' . implode('|', $verborgen) . ')\b|horse-media\?id=(' . implode('|', $medien) . ')\b~',
                    $antwort->body,
                    "{$art}: {$adresse}"
                );
            }

            $baum = json_decode($antworten[$adressen[0]]->body, true)['data'];
            $this->assertSame([$kind, $vater, null, null], [
                $baum['id'], $baum['sire']['id'], $baum['sire']['sire'], $baum['dam'],
            ], 'Der Ast endet vor dem verborgenen Vorfahren');
            $this->assertStringNotContainsString("Dahinter {$u}", $antworten[$adressen[0]]->body);
            $pferd = json_decode($antworten[$adressen[7]]->body, true)['data'];
            $this->assertSame(["Vater {$u}", null], [$pferd['sire']['name'], $pferd['dam']]);
            $this->assertSame([], json_decode($antworten[$adressen[2]]->body, true)['data']);

            // Auch die Suche nach dem verborgenen Vorfahren und er selbst verraten nichts.
            foreach (["/api/v1/horses?q_dam=Geheim{$u}", "/api/v1/horses?q_ueln=GEHEIM{$u}B", "/api/horses?search=Geheim{$u}"] as $suche) {
                $this->assertSame(0, json_decode($client->get($suche, $kopf)->body, true)['meta']['total'], "{$art}: {$suche}");
            }
            foreach (['', '/pedigree', '/media'] as $teil) {
                $this->assertSame(404, $client->get("/api/v1/horses/{$verborgen[1]}{$teil}", $kopf)->statusCode, "{$art}: {$teil}");
            }
            $this->assertSame(404, $client->get("/api/horses/show?ueln=GEHEIM{$u}B", $kopf)->statusCode, $art);
        }
        $this->assertSame($vorher, $texte($abruf($schluessel['horses.view'])), 'Die Einstellung ändert keine Antwort der API');

        foreach ($abruf([]) as $adresse => $antwort) {
            $this->assertSame(401, $antwort->statusCode, "ohne Schlüssel: {$adresse}");
            $this->assertStringNotContainsStringIgnoringCase('geheim', $antwort->body, "ohne Schlüssel: {$adresse}");
        }
    }

    public function testMedienOhneDateinamen(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $id = $this->pferd(['name' => "Fotos {$u}"]);
        Database::getInstance()->prepare(
            "INSERT INTO horse_media (horse_id, type, file_name, video_url, caption, sort_order) VALUES
             (?, 'video', NULL, 'javascript:alert(1)', NULL, 3),
             (?, 'image', ?, NULL, 'Von links', 1),
             (?, 'video', NULL, 'https://www.youtube.com/watch?v=x', NULL, 2)"
        )->execute([$id, $id, "/uploads/horses/geheim{$u}.jpg", $id]);
        $k = $this->createApiKey($admin, "ApiHorseDetailTest Medien {$u}", ['horses.view']);

        $antwort = $this->newClient()->get("/api/v1/horses/{$id}/media", $this->bearer($k));
        $medien = json_decode($antwort->body, true)['data'];

        $this->assertSame(['image', 'video', 'video'], array_column($medien, 'type'), 'Anzeigereihenfolge');
        $this->assertSame('Von links', $medien[0]['caption']);
        $this->assertStringStartsWith('/media/horse-media?id=' . $medien[0]['id'], $medien[0]['image_url']);
        $this->assertStringContainsString('groesse=thumb', $medien[0]['thumb_url']);
        $this->assertNull($medien[0]['video_url']);
        $this->assertSame([null, 'https://www.youtube.com/watch?v=x'], [$medien[1]['image_url'], $medien[1]['video_url']]);
        $this->assertNull($medien[2]['video_url'], 'nur http(s)');
        $this->assertStringNotContainsString("geheim{$u}", $antwort->body, 'Der Dateiname bleibt intern');
    }

    public function testEinPferdUeberSeineId(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $id = $this->pferd(['name' => "Ohne Lebensnummer {$u}"]);
        $k = $this->bearer($this->createApiKey($admin, "ApiHorseDetailTest eins {$u}", ['horses.view']));

        $client = $this->newClient();
        $eins = json_decode($client->get("/api/v1/horses/{$id}", $k)->body, true)['data'];
        $liste = json_decode($client->get("/api/v1/horses?q_name={$u}", $k)->body, true)['data'];
        $this->assertSame($id, $eins['id']);
        $this->assertSame($liste[0], $eins, 'dieselben Felder wie in der Liste');
    }

    /** Unveröffentlicht und unbekannt sind nicht zu unterscheiden, ein fehlendes Recht verrät nichts. */
    public function testNichtSichtbareSindNichtUnterscheidbar(): void {
        $admin = $this->authenticatedClient();
        $u = uniqid();
        $offen = $this->pferd(['name' => "Offen {$u}"]);
        $verborgen = $this->pferd(['name' => "Verborgen {$u}", 'is_published' => 0]);
        $lesen = $this->bearer($this->createApiKey($admin, "ApiHorseDetailTest lesen {$u}", ['horses.view']));
        $fremd = $this->bearer($this->createApiKey($admin, "ApiHorseDetailTest fremd {$u}", ['contacts.view']));

        foreach (['', '/pedigree', '/media'] as $teil) {
            $client = $this->newClient();
            $hole = static fn(int $id, array $schluessel): HttpResponse => $client->get("/api/v1/horses/{$id}{$teil}", $schluessel);

            $this->assertSame(200, $hole($offen, $lesen)->statusCode, $teil);
            $unbekannt = $hole(2000000000, $lesen);
            $this->assertSame(404, $unbekannt->statusCode);
            $this->assertSame($unbekannt->body, $hole($verborgen, $lesen)->body);

            $absage = $hole($offen, $fremd);
            $this->assertSame(403, $absage->statusCode);
            $this->assertSame($absage->body, $hole($verborgen, $fremd)->body);
            $this->assertSame($absage->body, $hole(2000000000, $fremd)->body);
        }
    }

    /** Auch neben den Adressen bekommt ein Programm JSON, die übrige Website bleibt bei Seiten. */
    public function testFehlerNebenDenAdressen(): void {
        $this->authenticatedClient();
        $client = $this->newClient();

        $unbekannt = $client->get('/api/v1/gibtesnicht');
        $this->assertSame([404, 'application/problem+json; charset=utf-8'], [$unbekannt->statusCode, $unbekannt->header('Content-Type')]);
        $this->assertSame('unknown_address', json_decode($unbekannt->body, true)['code']);

        $falsch = $client->post('/api/v1/horses', []);
        $this->assertSame([405, 'GET'], [$falsch->statusCode, $falsch->header('Allow')]);

        $seite = $client->get('/gibtesnicht');
        $this->assertSame(404, $seite->statusCode);
        $this->assertStringStartsWith('text/html', (string)$seite->header('Content-Type'));
    }
}
