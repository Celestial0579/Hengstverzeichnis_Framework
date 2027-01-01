<?php
// tests/Functional/GemeinsameEinstellungenTest.php

namespace Tests\Functional;

use App\Database;
use Tests\Support\AuxiliaryServer;
use Tests\Support\HttpClient;

/**
 * trusted_proxies und tracking_domains aus der Datenbank über den echten
 * HTTP-Weg. Ob einem Proxy geglaubt wird, zeigt der Name des
 * Sitzungs-Cookies: `__Host-…` gibt es nur, wenn X-Forwarded-Proto zählt.
 */
class GemeinsameEinstellungenTest extends FunctionalTestCase {

    private const PORT = 8780;
    private const DATEI = __DIR__ . '/../../config/db_config.php';

    private bool $dateiAngelegt = false;

    protected function setUp(): void {
        parent::setUp();
        $this->authenticatedClient();
        $this->leeren();
    }

    protected function tearDown(): void {
        if ($this->dateiAngelegt) {
            unlink(self::DATEI);
        }
        $this->leeren();
        parent::tearDown();
    }

    private function leeren(): void {
        Database::getInstance()->exec("DELETE FROM settings WHERE setting_key IN ('trusted_proxies', 'tracking_domains')");
    }

    private function wert(string $schluessel): string|false|null {
        $stmt = Database::getInstance()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$schluessel]);
        return $stmt->fetchColumn();
    }

    private function proxyWirdGeglaubt(HttpClient $client, string $pfad = '/login'): bool {
        $cookie = (string)$client->get($pfad, ['X-Forwarded-Proto' => 'https'])->header('Set-Cookie');
        $this->assertStringContainsString('HENGST_SESSID', $cookie);
        return str_starts_with($cookie, '__Host-');
    }

    /** @param array<string, string> $env */
    private function anderesExemplar(array $env, callable $pruefung): void {
        $app = new AuxiliaryServer(self::PORT, __DIR__ . '/../../public', null, $env);
        $app->start();
        try {
            $pruefung(new HttpClient($app->baseUrl()));
        } finally {
            $app->stop();
        }
    }

    public function testDasFormularSpeichertInDieDatenbankUndGiltSofort(): void {
        $admin = $this->authenticatedClient();
        $this->assertFalse($this->proxyWirdGeglaubt($this->newClient()));

        $antwort = $admin->post('/admin/system-settings', [
            'csrf_token' => $this->currentCsrfToken($admin),
            'base_url' => '',
            'trusted_proxies' => '192.0.2.7, 127.0.0.1',
            'tracking_domains' => 'https://statistik.example',
        ]);
        $this->assertStringStartsWith('/admin/system-settings?success=1', (string)$antwort->location());

        $this->assertSame('192.0.2.7,127.0.0.1', $this->wert('trusted_proxies'));
        $this->assertSame('https://statistik.example', $this->wert('tracking_domains'));
        $this->assertTrue($this->proxyWirdGeglaubt($this->newClient()));
        $this->assertStringContainsString(
            'https://statistik.example',
            (string)$this->newClient()->get('/login')->header('Content-Security-Policy')
        );
        $this->assertStringContainsString('value="192.0.2.7,127.0.0.1"', $admin->get('/admin/system-settings')->body);
    }

    public function testAltwertAusDerDateiWirdUebernommen(): void {
        if (file_exists(self::DATEI)) {
            $this->markTestSkipped('config/db_config.php ist vorhanden und wird nicht angefasst.');
        }
        file_put_contents(self::DATEI, "<?php\nreturn ['trusted_proxies' => '127.0.0.1'];\n");
        $this->dateiAngelegt = true;

        $this->assertTrue($this->proxyWirdGeglaubt($this->newClient()));
        $this->assertSame('127.0.0.1', $this->wert('trusted_proxies'));

        Database::getInstance()->exec("UPDATE settings SET setting_value = '' WHERE setting_key = 'trusted_proxies'");
        $this->assertFalse($this->proxyWirdGeglaubt($this->newClient()), 'Nach der Übernahme zählt die Datei nicht mehr');
    }

    public function testDieUmgebungsvariableGewinnt(): void {
        Database::getInstance()->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('trusted_proxies', '127.0.0.1')");

        $this->anderesExemplar(['TRUSTED_PROXIES' => '192.0.2.1'], function (HttpClient $client): void {
            $this->assertFalse($this->proxyWirdGeglaubt($client));
        });
    }

    public function testOhneDatenbankGlaubtDasExemplarKeinemProxy(): void {
        Database::getInstance()->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('trusted_proxies', '127.0.0.1')");
        $this->assertTrue($this->proxyWirdGeglaubt($this->newClient()));

        $this->anderesExemplar(
            ['DB_USER' => 'hv_gibt_es_nicht', 'DB_PASS' => 'falsches-passwort', 'APP_ENV' => 'production'],
            function (HttpClient $client): void {
                $this->assertFalse($this->proxyWirdGeglaubt($client));
            }
        );
    }
}
