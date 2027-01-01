<?php
// tests/Unit/Api/AddonApiTest.php

namespace Tests\Unit\Api;

use App\Api\AddonApi;
use App\Controllers\ApiDescriptionController;
use App\Controllers\JsonApiController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\JsonSchemaPruefer;

/** Welche Adressen ein Addon anmelden darf und wie seine Beschreibung dazukommt. */
class AddonApiTest extends TestCase {

    private string $ordner;

    protected function setUp(): void {
        $this->ordner = sys_get_temp_dir() . '/addonapi-' . bin2hex(random_bytes(6));
        mkdir($this->ordner);
    }

    protected function tearDown(): void {
        @unlink($this->ordner . '/openapi.json');
        rmdir($this->ordner);
    }

    /** @return array<string, array{0: mixed, 1: string|null}> Eintrag => Adresse, null = gilt nicht */
    public static function eintraege(): array {
        $gut = ['path' => '/horses/{id}/x-y', 'permission' => ['horses', 'view'], 'callback' => [ProbeApi::class, 'zeigen']];
        return [
            'vollständig' => [$gut, '/api/v1/addons/probe-addon/horses/{id}/x-y'],
            'Adresse des Kerns bleibt darunter' => [['path' => '/api/v1/horses'] + $gut, '/api/v1/addons/probe-addon/api/v1/horses'],
            'kein Array' => ['x', null],
            'ohne Pfad' => [array_diff_key($gut, ['path' => 0]), null],
            'Pfad ohne Schrägstrich' => [['path' => 'x'] + $gut, null],
            'nur Schrägstrich' => [['path' => '/'] + $gut, null],
            'nach oben' => [['path' => '/../../horses'] + $gut, null],
            'Abfrage' => [['path' => '/x?a=1'] + $gut, null],
            'fremder Platzhalter' => [['path' => '/{slug}'] + $gut, null],
            'Zeilenumbruch' => [['path' => "/x\n"] + $gut, null],
            'ohne Recht' => [array_diff_key($gut, ['permission' => 0]), null],
            'leeres Recht' => [['permission' => ['horses', '']] + $gut, null],
            'Recht als Text' => [['permission' => 'horses.view'] + $gut, null],
            'ohne Ziel' => [array_diff_key($gut, ['callback' => 0]), null],
            'Klasse ohne Prüfung' => [['callback' => [self::class, 'eintraege']] + $gut, null],
            'Klasse fehlt' => [['callback' => ['Gibt\Es\Nicht', 'x']] + $gut, null],
            'Methode fehlt' => [['callback' => [ProbeApi::class, 'fehlt']] + $gut, null],
            'Methode nicht öffentlich' => [['callback' => [ProbeApi::class, 'intern']] + $gut, null],
        ];
    }

    #[DataProvider('eintraege')]
    public function testEintraege(mixed $eintrag, ?string $adresse): void {
        $this->assertSame($adresse, AddonApi::route('probe-addon', '/x', $eintrag)['path'] ?? null);
    }

    /** @return array<int, array{slug: string, dir: string, path: string}> */
    private function routen(string $pfad = '/horses/{id}/x'): array {
        return [['slug' => 'probe-addon', 'dir' => $this->ordner, 'path' => '/api/v1/addons/probe-addon' . $pfad]];
    }

    private function kern(): string {
        return (string)file_get_contents(ApiDescriptionController::DATEI);
    }

    private function beschreibe(string $json): void {
        file_put_contents($this->ordner . '/openapi.json', $json);
    }

    private const TEIL = '{"paths":{"/horses/{id}/x":{"get":{"operationId":"listX","security":[],"parameters":[],"responses":{
        "200":{"description":"x","content":{"application/json":{"schema":{"$ref":"#/components/schemas/Horse"}}}},
        "404":{"description":"x","content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"}}}}}}},
        "/nicht-angemeldet":{"get":{"operationId":"y","responses":{}}}},
        "components":{"schemas":{"Horse":{"type":"object","required":["a"],"properties":{"a":{"type":"array","items":{"$ref":"#/components/schemas/Horse"}}}}}}}';

    public function testOhneAddonBleibtDieDateiGleich(): void {
        $this->assertSame($this->kern(), AddonApi::beschreibung($this->kern(), []));
    }

    public function testBeschreibungKommtDazu(): void {
        $this->beschreibe(self::TEIL);
        $kern = json_decode($this->kern());
        $neu = json_decode(AddonApi::beschreibung($this->kern(), $this->routen()));

        $get = $neu->paths->{'/api/v1/addons/probe-addon/horses/{id}/x'}->get;
        $this->assertSame('ProbeAddon_listX', $get->operationId);
        $this->assertObjectNotHasProperty('security', $get, 'Ein Addon kann seine Adresse nicht als frei ausgeben.');
        $this->assertSame('#/components/responses/ProblemUnauthorized', $get->responses->{'401'}->{'$ref'});
        $this->assertSame('#/components/responses/ProblemForbidden', $get->responses->{'403'}->{'$ref'});
        // Gleicher Name wie im Kern: Das eigene Schema bekommt den Vorsatz, das des Kerns bleibt.
        $this->assertSame('#/components/schemas/ProbeAddon_Horse', $get->responses->{'200'}->content->{'application/json'}->schema->{'$ref'});
        $this->assertSame(
            '#/components/schemas/ProbeAddon_Horse',
            $neu->components->schemas->ProbeAddon_Horse->properties->a->items->{'$ref'}
        );
        $this->assertEquals($kern->components->schemas->Horse, $neu->components->schemas->Horse);
        $this->assertStringNotContainsString('nicht-angemeldet', json_encode($neu, JSON_UNESCAPED_SLASHES));

        // Sonst ist nichts anders, und jeder Verweis hat ein Ziel.
        (new JsonSchemaPruefer($neu))->verweis('#/components/responses/ProblemForbidden');
        unset($neu->paths->{'/api/v1/addons/probe-addon/horses/{id}/x'}, $neu->components->schemas->ProbeAddon_Horse);
        $this->assertEquals($kern, $neu);
    }

    /** @return array<string, array{0: string|null}> */
    public static function fehlerhaft(): array {
        return [
            'Datei fehlt' => [null],
            'kein JSON' => ['{'],
            'Adresse nicht beschrieben' => ['{"paths":{}}'],
            'operationId fehlt' => ['{"paths":{"/horses/{id}/x":{"get":{"responses":{}}}}}'],
            'Verweis ohne Ziel' => [str_replace('schemas/Problem"', 'schemas/Fehlt"', self::TEIL)],
            'Verweis nach außen' => [str_replace('#/components/schemas/Problem"', 'https://example.org/x"', self::TEIL)],
        ];
    }

    /** Ein fehlerhaftes Addon hinterlässt nichts Halbes, die übrigen kommen trotzdem. */
    #[DataProvider('fehlerhaft')]
    public function testFehlerhafteBeschreibungBleibtDraussen(?string $json): void {
        if ($json !== null) {
            $this->beschreibe($json);
        }
        $protokoll = $this->ordner . '.log';
        $vorher = ini_set('error_log', $protokoll);
        try {
            $neu = AddonApi::beschreibung($this->kern(), $this->routen());
        } finally {
            ini_set('error_log', (string)$vorher);
        }
        $gemeldet = (string)@file_get_contents($protokoll);
        @unlink($protokoll);

        $this->assertEquals(json_decode($this->kern()), json_decode($neu));
        $this->assertStringContainsString('probe-addon', $gemeldet);
    }
}

/** Ziel für die Einträge oben. */
class ProbeApi extends JsonApiController {
    public function zeigen(): void {}
    protected function intern(): void {}
}
