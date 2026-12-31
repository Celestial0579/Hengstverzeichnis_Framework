<?php
// tests/Unit/RouterTest.php

namespace Tests\Unit;

use App\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Pfade gelten genau, nur `{id}` steht für eine Zahl; HEAD ist GET ohne Inhalt. */
class RouterTest extends TestCase {

    private function aufruf(string $uri, string $methode = 'GET'): ?string {
        $router = new Router();
        $ziel = null;
        $router->get('/api/v1/x', function () use (&$ziel): void { $ziel = 'liste'; });
        $router->get('/api/v1/x/filters', function () use (&$ziel): void { $ziel = 'filter'; });
        $router->get('/api/v1/x/{id}', function (int $id) use (&$ziel): void { $ziel = "eins {$id}"; });
        $router->get('/api/v1/x/{id}/y', function (int $id) use (&$ziel): void { $ziel = "teil {$id}"; });
        ob_start();
        $router->dispatch($uri, $methode);
        $ausgabe = (string)ob_get_clean();
        return $ziel ?? (json_decode($ausgabe, true)['code'] ?? null);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function adressen(): array {
        return [
            'fest' => ['/api/v1/x', 'liste'],
            'Schrägstrich am Ende und Abfrage' => ['/api/v1/x/?a=1', 'liste'],
            'fester Pfad neben Platzhalter' => ['/api/v1/x/filters', 'filter'],
            'Zahl' => ['/api/v1/x/42', 'eins 42'],
            'Zahl und Abfrage' => ['/api/v1/x/42?a=1', 'eins 42'],
            'Zahl in der Mitte' => ['/api/v1/x/42/y', 'teil 42'],
            'keine Zahl' => ['/api/v1/x/abc', 'unknown_address'],
            'null' => ['/api/v1/x/0', 'unknown_address'],
            'negativ' => ['/api/v1/x/-1', 'unknown_address'],
            'zu lang' => ['/api/v1/x/12345678901', 'unknown_address'],
            'Zeilenumbruch' => ["/api/v1/x/42\n", 'unknown_address'],
            'Platzhalter wörtlich' => ['/api/v1/x/{id}', 'unknown_address'],
            'zu tief' => ['/api/v1/x/42/y/z', 'unknown_address'],
        ];
    }

    #[DataProvider('adressen')]
    public function testAdressen(string $uri, string $erwartet): void {
        $this->assertSame($erwartet, $this->aufruf($uri));
    }

    public function testHeadWirktWieGet(): void {
        $this->assertSame('eins 42', $this->aufruf('/api/v1/x/42', 'HEAD'));
    }

    public function testFalscheMethodeIstKeineUnbekannteAdresse(): void {
        $this->assertSame('method_not_allowed', $this->aufruf('/api/v1/x/42', 'POST'));
    }

    /** @return list<string> Aufgerufene Routen */
    private function aufrufe(string $methode, string $uri): array {
        $aufrufe = [];
        $router = new Router();
        $router->post('/seite', function () use (&$aufrufe): void { $aufrufe[] = 'post'; });
        $router->get('/seite', function () use (&$aufrufe): void { $aufrufe[] = 'get'; });
        $router->get('/', function () use (&$aufrufe): void { $aufrufe[] = 'start'; });
        $router->dispatch($uri, $methode);

        return $aufrufe;
    }

    /** Früher bekam jede HEAD-Anfrage 404 - eine Überwachung hielt die Seite damit für defekt. */
    public function testHeadLaeuftAufSeitenWieGet(): void {
        $this->assertSame(['get'], $this->aufrufe('HEAD', '/seite?id=5'));
        $this->assertSame(['start'], $this->aufrufe('HEAD', '/'));
    }

    public function testGetUndPostBleibenGetrennt(): void {
        $this->assertSame(['get'], $this->aufrufe('GET', '/seite/'));
        $this->assertSame(['post'], $this->aufrufe('POST', '/seite'));
    }
}
