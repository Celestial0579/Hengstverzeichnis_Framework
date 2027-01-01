<?php
// tests/Functional/GesundheitsseiteTest.php

namespace Tests\Functional;

use App\Service\Maintenance;
use Tests\Support\AuxiliaryServer;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;

/** /health über den echten HTTP-Weg. */
class GesundheitsseiteTest extends FunctionalTestCase {

    private const PORT_OHNE_DB = 8779;

    protected function tearDown(): void {
        Maintenance::resetForTests();
        parent::tearDown();
    }

    private function pruefe(HttpResponse $antwort, int $status, string $text): void {
        $this->assertSame([$status, $text], [$antwort->statusCode, $antwort->body]);
        $this->assertSame('text/plain; charset=utf-8', $antwort->header('Content-Type'));
        $this->assertSame('no-store', $antwort->header('Cache-Control'));
        $this->assertNull($antwort->header('Set-Cookie'), 'Die Gesundheitsseite legt keine Sitzung an');
        $this->assertStringNotContainsString('hv_gibt_es_nicht', (string)json_encode($antwort->headers));
    }

    public function testOkOhneAnmeldungUndOhneSitzung(): void {
        $this->pruefe($this->newClient()->get('/health'), 200, 'ok');
        $this->pruefe($this->newClient()->get('/health?x=1'), 200, 'ok');
    }

    public function testImWartungsmodusBleibtDasExemplarGesund(): void {
        Maintenance::enable('Functional-Test: Gesundheitsseite');

        $this->assertSame(503, $this->newClient()->get('/')->statusCode);
        $this->pruefe($this->newClient()->get('/health'), 200, 'ok');
        $this->assertTrue(Maintenance::isActive());
    }

    public function testOhneDatenbankNichtOkUndOhneEinzelheiten(): void {
        foreach (['production', 'development'] as $umgebung) {
            $app = new AuxiliaryServer(self::PORT_OHNE_DB, __DIR__ . '/../../public', null, [
                'DB_USER' => 'hv_gibt_es_nicht',
                'DB_PASS' => 'falsches-passwort',
                'APP_ENV' => $umgebung,
            ]);
            $app->start();
            try {
                $this->pruefe((new HttpClient($app->baseUrl()))->get('/health'), 503, 'nicht ok');
                $this->assertStringContainsString('Gesundheitsseite: Datenbank antwortet nicht', $app->log());
            } finally {
                $app->stop();
            }
        }
    }
}
