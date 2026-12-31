<?php
// tests/Functional/OeffentlicheAnzeigeOptionenTest.php

namespace Tests\Functional;

/**
 * Die zwei Schalter der öffentlichen Anzeige: `pedigree_name_unpublished`
 * (unveröffentlichte Vorfahren mit Namen) und `embed_horse_detail`
 * (Pferdeseite im Rahmen). Beide stehen im Standard auf aus, und dann muss
 * alles bleiben wie vorher.
 */
class OeffentlicheAnzeigeOptionenTest extends FunctionalTestCase {

    /** @var int[] */
    private array $pferde = [];
    private int $fohlen = 0;
    private string $kennung = '';

    protected function setUp(): void {
        parent::setUp();
        $this->authenticatedClient(); // Ersteinrichtung, damit die Tabellen da sind
        $db = \App\Database::getInstance();
        $this->schalten([]);
        $this->kennung = 'anzeige' . bin2hex(random_bytes(4));
        $neu = $db->prepare("INSERT INTO horses (name, ueln, color, status, is_published, sire_id) VALUES (?, ?, ?, 'active', ?, ?)");
        $neu->execute(["Opa {$this->kennung}", null, null, 1, null]);
        $this->pferde[] = $opa = (int)$db->lastInsertId();
        $neu->execute(["Intern {$this->kennung}", null, 'Geheimfarbe', 0, $opa]);
        $this->pferde[] = $intern = (int)$db->lastInsertId();
        $neu->execute(["Fohlen {$this->kennung}", null, null, 1, $intern]);
        $this->pferde[] = $this->fohlen = (int)$db->lastInsertId();
    }

    protected function tearDown(): void {
        $db = \App\Database::getInstance();
        foreach (array_reverse($this->pferde) as $id) {
            $db->prepare('DELETE FROM horses WHERE id = ?')->execute([$id]);
        }
        $this->schalten([]);
        parent::tearDown();
    }

    private function schalten(array $an): void {
        $db = \App\Database::getInstance();
        $db->exec("DELETE FROM settings WHERE setting_key IN ('pedigree_name_unpublished', 'embed_horse_detail')");
        foreach ($an as $schalter) {
            $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, '1')")->execute([$schalter]);
        }
    }

    private function seite(string $pfad): string {
        $antwort = $this->newClient()->get($pfad);
        $this->assertSame(200, $antwort->statusCode);
        return $antwort->body;
    }

    public function testStandardVerbirgtUnveroeffentlichteVorfahren(): void {
        $body = $this->seite('/horse?id=' . $this->fohlen);
        $this->assertStringNotContainsString("Intern {$this->kennung}", $body);
        $this->assertStringNotContainsString("Opa {$this->kennung}", $body);
    }

    public function testOptionNenntVorfahrenOhneLinkUndOhneWeitereAngaben(): void {
        $this->schalten(['pedigree_name_unpublished']);
        $body = $this->seite('/horse?id=' . $this->fohlen);
        $this->assertStringContainsString("Intern {$this->kennung}", $body);
        $this->assertStringNotContainsString('/horse?id=' . $this->pferde[1] . '"', $body, 'Kein Link auf das unveröffentlichte Pferd');
        $this->assertStringNotContainsString('Geheimfarbe', $body);
        $this->assertStringContainsString('href="/horse?id=' . $this->pferde[0] . '"', $body, 'Der veröffentlichte Opa dahinter ist verlinkt');
        $this->assertNotSame(200, $this->newClient()->get('/horse?id=' . $this->pferde[1])->statusCode,
            'Die Seite des unveröffentlichten Pferds bleibt gesperrt');
    }

    /**
     * Addons rechnen mit dem Baum (z. B. Inzuchtkoeffizient). Sie dürfen auch
     * bei eingeschalteter Option nichts vom unveröffentlichten Pferd erfahren.
     */
    public function testAddonBekommtDenBaumOhneUnveroeffentlichteVorfahren(): void {
        $ordner = __DIR__ . '/../../plugins/baumprobe';
        $admin = $this->authenticatedClient();
        try {
            @mkdir($ordner, 0777, true);
            file_put_contents($ordner . '/plugin.json', json_encode([
                'slug' => 'baumprobe', 'name' => 'Baumprobe', 'version' => '1.0.0',
                'core_compatibility' => '>=0.1.0-beta.1', 'core_supported_max' => '0.9',
                'description' => 'Nur für diesen Test.', 'author' => 'Test',
                'hooks' => ['horse.detail_sections'], 'entry' => 'Plugin.php',
            ]));
            file_put_contents($ordner . '/Plugin.php', <<<'PHP'
<?php
namespace Plugin\Baumprobe;

class Plugin {
    public function register(\App\Plugin\HookManager $hooks): void {
        $hooks->addFilter('horse.detail_sections', static function (array $teile, array $pferd, array $personen, ?array $baum): array {
            $teile[] = '<p data-baum="' . ($baum['sire'] === null ? 'leer' : 'gefuellt') . '"></p>';
            return $teile;
        });
    }
}
PHP);
            $an = $admin->post('/admin/plugins/toggle', [
                'csrf_token' => $this->currentCsrfToken($admin), 'slug' => 'baumprobe', 'enable' => '1',
            ]);
            $this->assertSame('/admin/plugins?success=1', $an->location());

            $this->schalten(['pedigree_name_unpublished']);
            $body = $this->seite('/horse?id=' . $this->fohlen);
            $this->assertStringContainsString("Intern {$this->kennung}", $body);
            $this->assertStringContainsString('data-baum="leer"', $body);
        } finally {
            $admin->post('/admin/plugins/toggle', [
                'csrf_token' => $this->currentCsrfToken($admin), 'slug' => 'baumprobe', 'enable' => '0',
            ]);
            @unlink($ordner . '/Plugin.php');
            @unlink($ordner . '/plugin.json');
            @rmdir($ordner);
        }
    }

    public function testStandardLaesstPferdeseiteAusserhalbDesRahmens(): void {
        $body = $this->seite('/horse?embed=1&id=' . $this->fohlen);
        $this->assertStringContainsString('<header>', $body);
        $katalog = $this->seite('/katalog?embed=1&search=' . $this->kennung);
        $this->assertStringContainsString('<a href="/horse?id=' . $this->fohlen . '" class', $katalog);
    }

    public function testOptionHaeltPferdeseiteImRahmen(): void {
        $this->schalten(['embed_horse_detail', 'pedigree_name_unpublished']);
        $link = '<a href="/horse?id=' . $this->fohlen . '&amp;embed=1" target="_self" class';
        $this->assertStringContainsString($link, $this->seite('/katalog?embed=1&search=' . $this->kennung));

        // Nachgeladene Karten müssen denselben Link tragen.
        $ajax = json_decode($this->seite('/katalog?embed=1&ajax=1&search=' . $this->kennung), true);
        $this->assertStringContainsString($link, (string)($ajax['cards_html'] ?? ''));

        $body = $this->seite('/horse?embed=1&id=' . $this->fohlen);
        $this->assertStringNotContainsString('<header>', $body);
        $this->assertStringContainsString('<a href="/katalog?embed=1" target="_self"', $body);
        $this->assertStringContainsString('<a href="/horse?id=' . $this->pferde[0] . '&amp;embed=1" target="_self"', $body);

        // Ohne embed=1 bleibt alles normal.
        $normal = $this->seite('/horse?id=' . $this->fohlen);
        $this->assertStringContainsString('<header>', $normal);
        $this->assertStringNotContainsString('embed=1', $normal);
    }

    /** Die Option allein darf die Frame-Sperre nicht lockern: Dafür braucht es freigegebene Domains. */
    public function testOptionLockertDieFrameSperreNichtVonSelbst(): void {
        $this->schalten(['embed_horse_detail']);
        $antwort = $this->newClient()->get('/horse?embed=1&id=' . $this->fohlen);
        $this->assertSame('SAMEORIGIN', $antwort->header('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string)$antwort->header('Content-Security-Policy'));
    }

    public function testFormularSpeichertBeideSchalter(): void {
        $admin = $this->authenticatedClient();
        $antwort = $admin->post('/admin/system-settings', [
            'csrf_token' => $this->csrfTokenFrom($admin, '/admin/system-settings'),
            'language' => 'de',
            'pedigree_name_unpublished' => '1',
        ]);
        $this->assertStringContainsString('success', (string)$antwort->location());
        $werte = \App\Database::getInstance()->query("SELECT setting_key, setting_value FROM settings
            WHERE setting_key IN ('pedigree_name_unpublished', 'embed_horse_detail')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame('1', $werte['pedigree_name_unpublished'] ?? null);
        $this->assertSame('0', $werte['embed_horse_detail'] ?? null);
    }
}
