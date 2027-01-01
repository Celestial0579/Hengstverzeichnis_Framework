<?php
// tests/Unit/Api/OpenApiDateiTest.php

namespace Tests\Unit\Api;

use App\Controllers\ApiDescriptionController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\JsonSchemaPruefer;

/**
 * Die OpenAPI-Datei selbst: vollständig, in sich stimmig und so streng, dass
 * der Vergleich mit den echten Antworten (tests/Functional/ApiOpenApiTest.php)
 * ein neues oder verschwundenes Feld auch bemerkt.
 */
class OpenApiDateiTest extends TestCase {

    private static function pruefer(): JsonSchemaPruefer {
        return JsonSchemaPruefer::ausDatei(ApiDescriptionController::DATEI);
    }

    public function testVersionUndPflichtangaben(): void {
        $dokument = self::pruefer()->dokument();
        $this->assertMatchesRegularExpression('/^3\.1\.\d+$/', $dokument->openapi);
        $this->assertNotSame('', $dokument->info->title);
        $this->assertNotSame('', $dokument->info->version);
    }

    /** Jede /api-Route steht in der Datei, und die Datei nennt keine, die es nicht gibt. */
    public function testRoutenUndDateiNennenDieselbenAdressen(): void {
        $index = (string)file_get_contents(__DIR__ . '/../../../public/index.php');
        preg_match_all('/\$router->(\w+)\(\s*[\'"](\/api\/[^\'"]+)[\'"]/', $index, $treffer, PREG_SET_ORDER);
        $this->assertNotEmpty($treffer, 'Es wurde keine /api-Route gefunden - stimmt das Muster noch?');

        $routen = [];
        foreach ($treffer as [, $methode, $pfad]) {
            $routen[] = $methode . ' ' . $pfad;
        }

        $datei = [];
        foreach (get_object_vars(self::pruefer()->dokument()->paths) as $pfad => $eintrag) {
            foreach (array_keys(get_object_vars($eintrag)) as $methode) {
                $datei[] = $methode . ' ' . $pfad;
            }
        }

        sort($routen);
        sort($datei);
        $this->assertSame($routen, $datei);
    }

    /**
     * Was einen Schlüssel braucht, steht hier noch einmal: Eine neue Adresse
     * ist ohne `security` als frei beschrieben und muss dann requireAccess()
     * benutzen. Den echten Abruf prüft ApiOpenApiTest.
     */
    private const NUR_MIT_SCHLUESSEL = ['/api/horses', '/api/horses/show', '/api/stats', '/api/v1/contacts', '/api/v1/stats'];

    public function testWasEinenSchluesselBraucht(): void {
        $dokument = self::pruefer()->dokument();
        $this->assertEquals([new \stdClass(), (object)['apiKey' => []]], $dokument->security);

        $kennungen = [];
        foreach (get_object_vars($dokument->paths) as $pfad => $eintrag) {
            foreach (get_object_vars($eintrag) as $operation) {
                $kennungen[] = $operation->operationId;
                if ($pfad === '/api/openapi') {
                    $this->assertSame([], $operation->security);
                    continue;
                }
                $this->assertEquals(
                    in_array($pfad, self::NUR_MIT_SCHLUESSEL, true) ? [(object)['apiKey' => []]] : null,
                    $operation->security ?? null,
                    $pfad
                );
                $this->assertObjectHasProperty('401', $operation->responses, $pfad);
            }
        }
        $this->assertSame($kennungen, array_values(array_unique($kennungen)), 'operationId muss eindeutig sein.');
    }

    /** Unter /api/v1 gilt überall dieselbe Fehlerform, und jeder Platzhalter ist beschrieben. */
    public function testV1IstEinheitlich(): void {
        $pruefer = self::pruefer();
        $anzahl = 0;
        foreach (get_object_vars($pruefer->dokument()->paths) as $pfad => $eintrag) {
            if (!str_starts_with($pfad, '/api/v1/')) {
                continue;
            }
            $anzahl++;
            $antworten = get_object_vars($eintrag->get->responses);
            $this->assertArrayHasKey('403', $antworten, $pfad);
            $this->assertSame(str_contains($pfad, '{id}'), isset($antworten['404']), $pfad);
            foreach ($antworten as $status => $antwort) {
                $antwort = isset($antwort->{'$ref'}) ? $pruefer->verweis($antwort->{'$ref'}) : $antwort;
                $this->assertSame(
                    [(int)$status === 200 ? 'application/json' : 'application/problem+json'],
                    array_keys(get_object_vars($antwort->content)),
                    "{$pfad} {$status}"
                );
            }

            preg_match_all('/\{(\w+)\}/', $pfad, $platzhalter);
            $imPfad = array_filter($eintrag->get->parameters, static fn(\stdClass $p): bool => $p->in === 'path');
            $this->assertSame($platzhalter[1], array_column($imPfad, 'name'), $pfad);
        }
        $this->assertGreaterThan(0, $anzahl);
    }

    public function testJederVerweisHatEinZiel(): void {
        $pruefer = self::pruefer();
        $anzahl = 0;
        $this->jedesObjekt($pruefer->dokument(), function (\stdClass $objekt) use ($pruefer, &$anzahl): void {
            if (isset($objekt->{'$ref'})) {
                $pruefer->verweis($objekt->{'$ref'});
                $anzahl++;
            }
        });
        $this->assertGreaterThan(0, $anzahl);
    }

    /**
     * Jedes Feld in `components/schemas` ist Pflicht (Ausnahme: Zusätze im
     * Fehler), und kein Objekt nimmt sich vom Vergleich aus. Ohne das bliebe
     * der Vergleich mit echten Antworten grün, wenn ein Feld wegfällt oder
     * dazukommt.
     */
    public function testSchemasSindVollstaendig(): void {
        $this->jedesObjekt(self::pruefer()->dokument()->components->schemas, function (\stdClass $objekt): void {
            if (($objekt->type ?? null) !== 'object') {
                return;
            }
            $felder = array_keys(get_object_vars($objekt->properties));
            $this->assertObjectNotHasProperty('additionalProperties', $objekt, implode(',', $felder));
            $this->assertSame([], array_values(array_diff($felder, $objekt->required, ['available', 'parameter'])));
        });
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function werte(): array {
        $geschlossen = '{"type":"object","required":["a"],"properties":{"a":{"type":["integer","null"],"minimum":1,"maximum":3}}}';
        return [
            'passt' => [$geschlossen, '{"a":2}', true],
            'null erlaubt' => [$geschlossen, '{"a":null}', true],
            'falscher Typ' => [$geschlossen, '{"a":"2"}', false],
            'zu klein' => [$geschlossen, '{"a":0}', false],
            'zu groß' => [$geschlossen, '{"a":4}', false],
            'Feld fehlt' => [$geschlossen, '{}', false],
            'Feld zu viel' => [$geschlossen, '{"a":1,"b":1}', false],
            'Feld zu viel, ausdrücklich erlaubt' => ['{"type":"object","additionalProperties":true,"properties":{}}', '{"b":1}', true],
            'Liste statt Objekt' => [$geschlossen, '[]', false],
            'Eintrag einer Liste' => ['{"type":"array","items":{"type":"string"}}', '["a",1]', false],
            'Werteliste' => ['{"enum":["a",null]}', 'null', true],
            'nicht in Werteliste' => ['{"enum":["a"]}', '"b"', false],
            'Datum' => ['{"format":"date"}', '"2026-02-28"', true],
            'kein Datum' => ['{"format":"date"}', '"2026-02-31"', false],
            'zu kurz' => ['{"minLength":1}', '""', false],
            'eins von beiden' => ['{"oneOf":[{"type":"string"},{"type":"null"}]}', 'null', true],
            'beide' => ['{"oneOf":[{"type":"string"},{"minLength":1}]}', '"a"', false],
            'keins' => ['{"anyOf":[{"type":"string"},{"type":"null"}]}', '1', false],
            'alle' => ['{"allOf":[{"type":"string"},{"minLength":2}]}', '"a"', false],
        ];
    }

    /** Der Prüfer selbst: Ein Vergleich, der nie anschlägt, wäre wertlos. */
    #[DataProvider('werte')]
    public function testPrueferErkenntAbweichungen(string $schema, string $wert, bool $passt): void {
        $funde = self::pruefer()->abweichungen(json_decode($wert), json_decode($schema));
        $this->assertSame($passt, $funde === [], implode("\n", $funde));
    }

    public function testUnbekanntesSchluesselwortBrichtAb(): void {
        $this->expectException(\LogicException::class);
        self::pruefer()->abweichungen('a', json_decode('{"pattern":"^b$"}'));
    }

    private function jedesObjekt(mixed $wert, callable $pruefung): void {
        if ($wert instanceof \stdClass) {
            $pruefung($wert);
            $wert = get_object_vars($wert);
        }
        if (is_array($wert)) {
            foreach ($wert as $kind) {
                $this->jedesObjekt($kind, $pruefung);
            }
        }
    }
}
