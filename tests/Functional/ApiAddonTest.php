<?php
// tests/Functional/ApiAddonTest.php

namespace Tests\Functional;

use App\Controllers\ApiDescriptionController;
use App\Database;
use Tests\Support\HttpClient;

/**
 * Ein Addon mit eigener Adresse in der JSON-API: Der Kern prüft Schlüssel und
 * Recht, die Beschreibung kommt dazu, und abgeschaltet ist alles wieder weg.
 */
class ApiAddonTest extends FunctionalTestCase {

    use ApiKeyHelper;

    private const SLUG = 'apitest-addon';
    private const MANIFEST = [
        'name' => 'API-Probe', 'version' => '1.0.0', 'core_compatibility' => '>=0.4.0',
        'description' => 'Nur für Tests', 'author' => 'Test', 'entry' => 'Plugin.php',
    ];
    private const ADRESSE = '/api/v1/addons/' . self::SLUG;

    private string $ordner = __DIR__ . '/../../plugins/' . self::SLUG;

    /** @var array<int, int> */
    private array $pferde = [];

    protected function tearDown(): void {
        array_map('unlink', glob($this->ordner . '/*') ?: []);
        @rmdir($this->ordner);
        $db = Database::getInstance();
        $db->prepare('DELETE FROM plugins WHERE slug IN (?, ?)')->execute([self::SLUG, 'api-beispiel']);
        foreach ($this->pferde as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        $db->exec("DELETE FROM api_keys WHERE label LIKE 'ApiAddonTest%'");
        parent::tearDown();
    }

    private function legeAddonAn(): void {
        mkdir($this->ordner);
        file_put_contents($this->ordner . '/plugin.json', json_encode(['slug' => self::SLUG] + self::MANIFEST));
        file_put_contents($this->ordner . '/openapi.json', json_encode(['paths' => [
            '/horses/{id}/probe' => ['get' => ['operationId' => 'getProbe', 'responses' => ['200' => ['description' => 'Probe']]]],
        ]]));
        file_put_contents($this->ordner . '/Plugin.php', <<<'PHP'
<?php
namespace Plugin\ApitestAddon;

class Plugin {
    public function apiRoutes(): array {
        $r = ['permission' => ['horses', 'view'], 'callback' => [Api::class, 'probe']];
        return [
            ['path' => '/horses/{id}/probe'] + $r,
            ['path' => '/horses/{id}/kaputt', 'callback' => [Api::class, 'kaputt']] + $r,
            ['path' => '/ohne-recht', 'callback' => [Api::class, 'probe']],
        ];
    }
}

class Api extends \App\Controllers\JsonApiController {
    public function probe(int $id = 0): void {
        $this->requirePublishedHorse($id);
        $this->respondJson(['data' => ['id' => $id, 'kontakte' => $this->apiCan('contacts', 'view')]]);
    }
    public function kaputt(int $id): void {
        throw new \RuntimeException('Geheimer Fehlertext');
    }
}
PHP);
    }

    private function schalte(HttpClient $admin, bool $an, string $slug = self::SLUG): void {
        $antwort = $admin->post('/admin/plugins/toggle', [
            'csrf_token' => $this->currentCsrfToken($admin), 'slug' => $slug,
        ] + ($an ? ['enable' => '1'] : []));
        $this->assertSame('/admin/plugins?success=1', $antwort->location(), $antwort->body);
    }

    private function pferd(int $veroeffentlicht): int {
        $db = Database::getInstance();
        $db->prepare('INSERT INTO horses (name, is_published) VALUES (?, ?)')->execute(['ApiAddonTest ' . uniqid(), $veroeffentlicht]);
        return $this->pferde[] = (int)$db->lastInsertId();
    }

    public function testAdresseEinesAddons(): void {
        $admin = $this->authenticatedClient();
        $offen = $this->pferd(1);
        $verborgen = $this->pferd(0);
        $alle = $this->bearer($this->createApiKey($admin, 'ApiAddonTest alle'));
        $pferde = $this->bearer($this->createApiKey($admin, 'ApiAddonTest Pferde', ['horses.view']));
        $fremd = $this->bearer($this->createApiKey($admin, 'ApiAddonTest fremd', ['contacts.view']));
        $client = $this->newClient();
        $hole = static function (string $pfad, array $kopf) use ($client): array {
            $antwort = $client->get(self::ADRESSE . $pfad, $kopf);
            $inhalt = json_decode($antwort->body, true);
            return [$antwort->statusCode, $inhalt['code'] ?? $inhalt['data'] ?? null];
        };

        // Vorhanden, aber nicht eingeschaltet.
        $this->legeAddonAn();
        $this->assertSame([404, 'unknown_address'], $hole("/horses/{$offen}/probe", $alle));
        $this->assertStringEqualsFile(ApiDescriptionController::DATEI, $client->get('/api/openapi')->body);

        $this->schalte($admin, true);
        $this->assertSame([200, ['id' => $offen, 'kontakte' => true]], $hole("/horses/{$offen}/probe", $alle));
        $this->assertSame([200, ['id' => $offen, 'kontakte' => false]], $hole("/horses/{$offen}/probe", $pferde));
        $this->assertSame([404, 'not_found'], $hole("/horses/{$verborgen}/probe", $alle));
        $this->assertSame([404, 'unknown_address'], $hole('/horses/x/probe', $alle));

        // Der Kern prüft, bevor das Addon läuft: Sonst käme hier 404 oder 500.
        $this->assertSame([401, 'unauthorized'], $hole("/horses/{$verborgen}/probe", ['Authorization' => 'Bearer falsch']));
        $this->assertSame([403, 'forbidden'], $hole("/horses/{$verborgen}/probe", $fremd));
        $this->assertSame([403, 'forbidden'], $hole("/horses/{$offen}/kaputt", $fremd));

        // Ohne Schlüssel gilt die Gast-Gruppe, wie bei den Adressen des Kerns.
        $this->assertSame([200, ['id' => $offen, 'kontakte' => true]], $hole("/horses/{$offen}/probe", []));

        // Ohne genanntes Recht gibt es die Adresse nicht, auch nicht für Administratoren.
        $this->assertSame([404, 'unknown_address'], $hole('/ohne-recht', $alle));

        $fehler = $client->get(self::ADRESSE . "/horses/{$offen}/kaputt", $alle);
        $this->assertSame([500, 'application/problem+json; charset=utf-8'], [$fehler->statusCode, $fehler->header('Content-Type')]);
        $this->assertSame('internal_error', json_decode($fehler->body, true)['code']);
        $falsch = $client->post(self::ADRESSE . "/horses/{$offen}/probe", []);
        $this->assertSame([405, 'GET'], [$falsch->statusCode, $falsch->header('Allow')]);

        // `kaputt` ist nicht beschrieben: Dann bleibt das ganze Addon aus der Beschreibung.
        $this->assertStringNotContainsString(self::SLUG, $client->get('/api/openapi')->body);

        $this->schalte($admin, false);
        $this->assertSame([404, 'unknown_address'], $hole("/horses/{$offen}/probe", $alle));
        $this->assertSame(200, $client->get("/api/v1/horses/{$offen}", $alle)->statusCode, 'Der Kern läuft unverändert weiter.');
    }

    /** Das Beispiel aus docs/plugin-development.md, Zeichen für Zeichen. */
    public function testBeispielDerAnleitung(): void {
        $text = (string)file_get_contents(__DIR__ . '/../../docs/plugin-development.md');
        $this->ordner = __DIR__ . '/../../plugins/api-beispiel';
        mkdir($this->ordner);
        file_put_contents($this->ordner . '/plugin.json', json_encode(['slug' => 'api-beispiel'] + self::MANIFEST));
        foreach (['Plugin.php', 'Api.php', 'openapi.json'] as $datei) {
            $this->assertSame(1, preg_match('~^\*\*\d\. `' . preg_quote($datei, '~') . '`\*\*[^\n]*\n\n```\w+\n(.*?)^```$~ms', $text, $block), $datei);
            file_put_contents($this->ordner . '/' . $datei, $block[1]);
        }
        $admin = $this->authenticatedClient();
        $pferd = $this->pferd(1);
        Database::getInstance()->prepare('UPDATE horses SET birth_year = ? WHERE id = ?')->execute([(int)date('Y') - 9, $pferd]);
        $schluessel = $this->bearer($this->createApiKey($admin, 'ApiAddonTest Beispiel', ['horses.view']));
        $client = $this->newClient();

        $this->schalte($admin, true, 'api-beispiel');
        $antwort = $client->get("/api/v1/addons/api-beispiel/horses/{$pferd}/age", $schluessel);
        $this->assertSame([200, '{"data":{"age":9}}'], [$antwort->statusCode, $antwort->body]);
        $dokument = json_decode($client->get('/api/openapi')->body, true);
        $get = $dokument['paths']['/api/v1/addons/api-beispiel/horses/{id}/age']['get'] ?? [];
        $this->assertSame('ApiBeispiel_getAge', $get['operationId'] ?? null);
        $this->assertEqualsCanonicalizing([200, 401, 403, 404], array_keys($get['responses']));
        $this->assertArrayHasKey('ApiBeispiel_Age', $dokument['components']['schemas']);
        $this->assertArrayHasKey('/api/v1/horses', $dokument['paths']);

        $this->schalte($admin, false, 'api-beispiel');
        $this->assertStringEqualsFile(ApiDescriptionController::DATEI, $client->get('/api/openapi')->body);
    }
}
