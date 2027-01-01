<?php
// tests/Functional/TrashPaginationTest.php

namespace Tests\Functional;

use App\Controllers\TrashController;
use App\Database;

/** Der Papierkorb blättert je Bereich, die übrigen Bereiche bleiben stehen. */
class TrashPaginationTest extends FunctionalTestCase {

    private string $u = '';

    protected function setUp(): void {
        parent::setUp();
        $this->u = uniqid();
    }

    protected function tearDown(): void {
        $db = Database::getInstance();
        $db->prepare('DELETE FROM horses WHERE name LIKE ?')->execute(["%{$this->u}%"]);
        $db->prepare('DELETE FROM contacts WHERE name LIKE ?')->execute(["%{$this->u}%"]);
        parent::tearDown();
    }

    public function testJederBereichBlaettertFuerSich(): void {
        $admin = $this->authenticatedClient();
        $db = Database::getInstance();
        // In der Zukunft gelöscht, damit sie vor Resten anderer Tests stehen.
        foreach (['horses', 'contacts'] as $tabelle) {
            $stmt = $db->prepare("INSERT INTO {$tabelle} (name, deleted_at) VALUES (?, DATE_ADD(NOW(), INTERVAL ? MINUTE))");
            for ($i = 1; $i <= TrashController::PER_PAGE + 1; $i++) {
                $stmt->execute(["{$tabelle}-{$i}-{$this->u}", 1000 - $i]);
            }
        }
        $letzte = TrashController::PER_PAGE + 1;
        $gesamt = (int)$db->query('SELECT COUNT(*) FROM horses WHERE deleted_at IS NOT NULL')->fetchColumn();

        $erste = $admin->get('/admin/trash')->body;
        $this->assertStringContainsString("horses-1-{$this->u}", $erste);
        $this->assertStringNotContainsString("horses-{$letzte}-{$this->u}", $erste);
        $this->assertStringContainsString("Gelöschte Pferde ({$gesamt})", $erste, 'Die Überschrift nennt alle, nicht nur die Seite');
        $this->assertStringContainsString('href="/admin/trash?page_horses=2"', $erste);

        $zweite = $admin->get('/admin/trash?page_horses=2')->body;
        $this->assertStringContainsString("horses-{$letzte}-{$this->u}", $zweite);
        $this->assertStringNotContainsString("horses-1-{$this->u}", $zweite);
        $this->assertStringContainsString("contacts-1-{$this->u}", $zweite, 'Die Kontakte bleiben auf ihrer Seite');
        $this->assertStringContainsString('href="/admin/trash?page_horses=2&amp;page_contacts=2"', $zweite);

        foreach (['0', '-1', 'abc'] as $ungueltig) {
            $this->assertStringContainsString("horses-1-{$this->u}", $admin->get("/admin/trash?page_horses={$ungueltig}")->body);
        }
        $this->assertSame(200, $admin->get('/admin/trash?page_horses=9999')->statusCode);
    }
}
