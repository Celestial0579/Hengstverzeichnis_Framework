<?php
// tests/Unit/Service/WebDavClientTest.php

namespace Tests\Unit\Service;

use App\Service\WebDavClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reiner Unit-Test ohne Netzwerk/DB für
 * WebDavClient::parsePropfindHrefs() (#93) - die PROPFIND-Antwort-Parsing-
 * Logik, isoliert von der eigentlichen HTTP-Übertragung (siehe
 * tests/Integration/WebDavClientTest.php für den Transport-Weg über den
 * Fake-WebDAV-Server), analog zu tests/Unit/Service/S3ClientSignatureTest.php.
 */
class WebDavClientTest extends TestCase {

    public function testExtractsHrefsWithLowercaseDNamespacePrefix(): void {
        $xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:">'
            . '<d:response><d:href>/backups/</d:href></d:response>'
            . '<d:response><d:href>/backups/file1.sql</d:href></d:response>'
            . '</d:multistatus>';

        $this->assertSame(['/backups/', '/backups/file1.sql'], WebDavClient::parsePropfindHrefs($xml));
    }

    public function testExtractsHrefsRegardlessOfNamespacePrefix(): void {
        // Manche Server (u. a. ownCloud-Varianten) nutzen andere Präfixe wie
        // "D:" oder "lp1:" statt "d:" - parsePropfindHrefs() muss namespace-
        // basiert (nicht Präfix-basiert) suchen.
        $xml = '<?xml version="1.0"?><D:multistatus xmlns:D="DAV:">'
            . '<D:response><D:href>/backups/file.sql</D:href></D:response>'
            . '</D:multistatus>';

        $this->assertSame(['/backups/file.sql'], WebDavClient::parsePropfindHrefs($xml));
    }

    public function testEmptyResponseBodyReturnsEmptyArray(): void {
        $this->assertSame([], WebDavClient::parsePropfindHrefs(''));
    }

    public function testMalformedXmlReturnsEmptyArrayInsteadOfThrowing(): void {
        $this->assertSame([], WebDavClient::parsePropfindHrefs('<nicht<gueltiges xml'));
    }

    public function testBlankHrefsAreSkipped(): void {
        $xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:">'
            . '<d:response><d:href>   </d:href></d:response>'
            . '<d:response><d:href>/backups/real.sql</d:href></d:response>'
            . '</d:multistatus>';

        $this->assertSame(['/backups/real.sql'], WebDavClient::parsePropfindHrefs($xml));
    }

    /**
     * Audit N82: Basis-URL und hrefs werden gleich dekodiert.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public static function kodierungsFaelle(): array {
        $basis = 'https://cloud.example.org/remote.php/dav/files/max%40verein.de/Meine%20Backups';
        return [
            'rohe @-hrefs' => [$basis, [
                '/remote.php/dav/files/max@verein.de/Meine Backups/backups/',
                '/remote.php/dav/files/max@verein.de/Meine Backups/backups/a.sql',
                '/remote.php/dav/files/max@verein.de/Meine Backups/backups/b.sql',
            ]],
            'kodierte hrefs' => [$basis, [
                '/remote.php/dav/files/max%40verein.de/Meine%20Backups/backups/',
                '/remote.php/dav/files/max%40verein.de/Meine%20Backups/backups/a.sql',
                '/remote.php/dav/files/max%40verein.de/Meine%20Backups/backups/b.sql',
            ]],
            'absolute hrefs' => [$basis, [
                'https://cloud.example.org/remote.php/dav/files/max%40verein.de/Meine%20Backups/backups/',
                'https://cloud.example.org/remote.php/dav/files/max%40verein.de/Meine%20Backups/backups/a.sql',
                'HTTPS://cloud.example.org:8443/remote.php/dav/files/max@verein.de/Meine Backups/backups/b.sql',
            ]],
            'Basis ohne Pfad' => ['https://dav.example.org', [
                '/backups/',
                '/backups/a.sql',
                '/backups/b.sql',
            ]],
            'Selbst-Eintrag ohne Schrägstrich' => ['https://dav.example.org/ziel', [
                '/ziel/backups',
                '/ziel/backups/a.sql',
                '/ziel/backups/b.sql',
                '/ziel/backups/unterordner/',
            ]],
        ];
    }

    /**
     * @param array<int, string> $hrefs
     */
    #[DataProvider('kodierungsFaelle')]
    public function testKeysFromHrefsFindetDieSchluessel(string $basis, array $hrefs): void {
        $this->assertSame(
            [['key' => 'backups/a.sql'], ['key' => 'backups/b.sql']],
            WebDavClient::keysFromHrefs($hrefs, $basis, 'backups')
        );
    }

    public function testAehnlicherOrdnernameWirdNichtGetroffen(): void {
        $keys = WebDavClient::keysFromHrefs([
            '/backups/backups/',
            '/backups/backups/a.sql',
            '/backups-alt/backups/x.sql',
        ], 'https://dav.example.org/backups', 'backups');

        $this->assertSame([['key' => 'backups/a.sql']], $keys);
    }

    public function testFremderPfadWirft(): void {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('passt nicht zur eingetragenen Adresse');
        WebDavClient::keysFromHrefs([
            '/anderer/pfad/backups/',
            '/anderer/pfad/backups/a.sql',
        ], 'https://dav.example.org/remote.php/dav/files/verband', 'backups');
    }

    public function testLeereListeErgibtLeereListe(): void {
        $this->assertSame([], WebDavClient::keysFromHrefs([], 'https://dav.example.org/x', 'backups'));
    }

    /**
     * Über http:// gingen Basic-Auth und Dump im Klartext. Erlaubt sind
     * https immer und http nur zur eigenen Maschine.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function transportFaelle(): array {
        return [
            'https' => ['https://cloud.example.org/remote.php/dav/files/verband/backups', true],
            'HTTPS gross' => ['HTTPS://cloud.example.org/backups', true],
            'http fremd' => ['http://cloud.example.org/backups', false],
            'http privat' => ['http://192.168.1.10:5005/backups', false],
            'http localhost' => ['http://localhost:8080/dav', true],
            'http 127.0.0.1' => ['http://127.0.0.1:8769/test-target', true],
            'http 127.x' => ['http://127.1.2.3/dav', true],
            'http ::1' => ['http://[::1]:8080/dav', true],
            'http localhost.example' => ['http://localhost.example.org/dav', false],
            'ohne Schema' => ['/var/backups', false],
            'ftp' => ['ftp://cloud.example.org/backups', false],
            'leer' => ['', false],
        ];
    }

    #[DataProvider('transportFaelle')]
    public function testTransportErlaubt(string $url, bool $erwartet): void {
        $vorher = getenv(WebDavClient::KLARTEXT_ERLAUBT_ENV);
        putenv(WebDavClient::KLARTEXT_ERLAUBT_ENV);
        try {
            $this->assertSame($erwartet, WebDavClient::transportErlaubt($url));
        } finally {
            if ($vorher !== false) {
                putenv(WebDavClient::KLARTEXT_ERLAUBT_ENV . '=' . $vorher);
            }
        }
    }

    public function testKonstruktorLehntHttpZuFremdemHostAb(): void {
        $vorher = getenv(WebDavClient::KLARTEXT_ERLAUBT_ENV);
        putenv(WebDavClient::KLARTEXT_ERLAUBT_ENV);
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('https://');
            new WebDavClient('http://cloud.example.org/backups', 'verband', 'geheim');
        } finally {
            if ($vorher !== false) {
                putenv(WebDavClient::KLARTEXT_ERLAUBT_ENV . '=' . $vorher);
            }
        }
    }

    public function testSchalterErlaubtHttpFuerTestumgebungen(): void {
        $vorher = getenv(WebDavClient::KLARTEXT_ERLAUBT_ENV);
        putenv(WebDavClient::KLARTEXT_ERLAUBT_ENV . '=1');
        try {
            $this->assertTrue(WebDavClient::transportErlaubt('http://e2e-webdav:80/'));
            // Ein anderes Schema bleibt auch mit Schalter verboten.
            $this->assertFalse(WebDavClient::transportErlaubt('/var/backups'));
        } finally {
            putenv($vorher === false
                ? WebDavClient::KLARTEXT_ERLAUBT_ENV
                : WebDavClient::KLARTEXT_ERLAUBT_ENV . '=' . $vorher);
        }
    }
}
