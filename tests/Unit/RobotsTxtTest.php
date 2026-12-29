<?php
// tests/Unit/RobotsTxtTest.php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * robots.txt sperrt Datensammler und KI-Crawler, laesst Suchmaschinen zu,
 * und der Vorbehalt gegen KI-Training ist maschinenlesbar hinterlegt.
 */
class RobotsTxtTest extends TestCase {

    private const PUBLIC_DIR = __DIR__ . '/../../public';

    /** @return array<string, list<string>> Name (klein) => Regeln seiner Gruppe */
    private function gruppen(): array {
        $gruppen = [];
        $namen = [];
        $inRegeln = false;
        foreach (preg_split('/\R/', (string)file_get_contents(self::PUBLIC_DIR . '/robots.txt')) ?: [] as $zeile) {
            $zeile = trim((string)preg_replace('/#.*/', '', $zeile));
            if ($zeile === '') {
                continue;
            }
            [$feld, $wert] = array_map('trim', explode(':', $zeile, 2));
            if (strtolower($feld) === 'user-agent') {
                if ($inRegeln) {
                    $namen = [];
                    $inRegeln = false;
                }
                $name = strtolower($wert);
                $this->assertArrayNotHasKey($name, $gruppen, "{$wert} steht doppelt in robots.txt");
                $gruppen[$name] = [];
                $namen[] = $name;
                continue;
            }
            $inRegeln = true;
            foreach ($namen as $name) {
                $gruppen[$name][] = $feld . ': ' . $wert;
            }
        }
        return $gruppen;
    }

    public function testDatensammlerUndKiCrawlerSindGesperrt(): void {
        $gruppen = $this->gruppen();
        foreach (['companyspotter', 'gptbot', 'claudebot', 'deepseekbot', 'google-extended', 'ahrefsbot'] as $name) {
            $this->assertSame(['Disallow: /'], $gruppen[$name] ?? null, $name);
        }
    }

    public function testSuchmaschinenBleibenErlaubt(): void {
        $gruppen = $this->gruppen();
        foreach (['googlebot', 'bingbot', 'applebot', 'duckduckbot', 'facebookexternalhit'] as $name) {
            $this->assertArrayNotHasKey($name, $gruppen);
        }
        $this->assertContains('Allow: /', $gruppen['*']);
        $this->assertNotContains('Disallow: /', $gruppen['*']);
    }

    public function testVorbehaltGegenKiTrainingIstHinterlegt(): void {
        $regeln = json_decode((string)file_get_contents(self::PUBLIC_DIR . '/.well-known/tdmrep.json'), true, 8, JSON_THROW_ON_ERROR);
        $this->assertSame([['location' => '/', 'tdm-reservation' => 1]], $regeln);
        $this->assertFileExists(self::PUBLIC_DIR . '/ai.txt');
        $htaccess = (string)file_get_contents(self::PUBLIC_DIR . '/.htaccess');
        $this->assertStringContainsString('Header set tdm-reservation "1"', $htaccess);
        // Ohne diese Ausnahme sperrt die .htaccess im Hauptverzeichnis die Datei.
        $this->assertMatchesRegularExpression('/<FilesMatch "\^tdmrep\\\\\.json\$">\s+Require all granted/', $htaccess);
    }
}
