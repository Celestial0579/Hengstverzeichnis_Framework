<?php
// tests/Integration/LetztesAdminKontoTest.php

namespace Tests\Integration;

use App\Security\LetztesAdminKonto;
use PHPUnit\Framework\TestCase;

/**
 * Das letzte Admin-Konto lässt sich nicht in den Papierkorb legen - auch
 * nicht, wenn sich zwei Admins im selben Moment gegenseitig löschen. Sonst
 * stünde die Instanz ohne Administrator da (siehe
 * SetupController::needsSetup()).
 */
class LetztesAdminKontoTest extends TestCase {

    use KontoTestbestand;
    use ParalleleArbeiter;

    protected function setUp(): void {
        self::$db->exec("DELETE FROM user_groups");
        self::$db->exec("DELETE FROM users");
    }

    private function adminAnlegen(string $name): int {
        $id = $this->kontoAnlegen($name);
        $gruppe = (int)self::$db->query("SELECT id FROM `groups` WHERE slug = 'admin'")->fetchColumn();
        $this->assertGreaterThan(0, $gruppe);
        self::$db->prepare("INSERT INTO user_groups (user_id, group_id) VALUES (?, ?)")->execute([$id, $gruppe]);
        return $id;
    }

    private function imPapierkorb(int $userId): bool {
        return $this->zeile($userId)['deleted_at'] !== null;
    }

    public function testEinzigesAdminKontoBleibt(): void {
        $admin = $this->adminAnlegen('la_einzig');

        $this->assertFalse(LetztesAdminKonto::inPapierkorb(self::$db, $admin));
        $this->assertFalse($this->imPapierkorb($admin));
        $this->assertFalse(self::$db->inTransaction(), 'Die Transaktion muss beendet sein.');
    }

    public function testVonZweiAdminsDarfNurEinerGehen(): void {
        $erster = $this->adminAnlegen('la_erster');
        $zweiter = $this->adminAnlegen('la_zweiter');

        $this->assertTrue(LetztesAdminKonto::inPapierkorb(self::$db, $zweiter));
        $this->assertTrue($this->imPapierkorb($zweiter));

        $this->assertFalse(LetztesAdminKonto::inPapierkorb(self::$db, $erster));
        $this->assertFalse($this->imPapierkorb($erster));
    }

    /** Ein deaktiviertes Admin-Konto zählt mit (wie in needsSetup()). */
    public function testDeaktivierterAdminZaehltMit(): void {
        $aktiv = $this->adminAnlegen('la_aktiv');
        $deaktiviert = $this->adminAnlegen('la_deaktiviert');
        self::$db->prepare("UPDATE users SET deactivated_at = NOW() WHERE id = ?")->execute([$deaktiviert]);

        $this->assertTrue(LetztesAdminKonto::inPapierkorb(self::$db, $aktiv));
    }

    public function testKontoOhneAdminRechteDarfImmerGehen(): void {
        $this->adminAnlegen('la_admin');
        $mitglied = $this->kontoAnlegen('la_mitglied');

        $this->assertTrue(LetztesAdminKonto::inPapierkorb(self::$db, $mitglied));
        $this->assertTrue($this->imPapierkorb($mitglied));
    }

    /**
     * Der Wettlauf, um den es geht: Admin A löscht gerade Admin B (Transaktion
     * offen, Admin-Zeilen gesperrt), während Admin B in einer zweiten
     * Verbindung Admin A löscht. Die zweite Löschung muss auf die erste warten
     * und danach ablehnen - B ist dann das letzte Admin-Konto.
     */
    public function testGegenseitigesLoeschenLaesstEinenAdminUebrig(): void {
        $a = $this->adminAnlegen('la_wettlauf_a');
        $b = $this->adminAnlegen('la_wettlauf_b');

        self::$db->beginTransaction();
        try {
            $this->assertFalse(LetztesAdminKonto::waereLetztesAdminKonto(self::$db, $a));

            // Zweite Verbindung: will B löschen und wartet auf die Sperre.
            $lauf = $this->parallelStarten([['papierkorb', (string)$b]]);
            self::wartenBis($lauf['start'] + 0.5);

            self::$db->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")->execute([$a]);
            self::$db->commit();
        } catch (\Throwable $e) {
            if (self::$db->inTransaction()) {
                self::$db->rollBack();
            }
            throw $e;
        }

        $ausgaben = $this->einsammeln($lauf);
        $this->assertSame(1, self::anzahl($ausgaben, 'ABGELEHNT'), $ausgaben[0]);
        $this->assertTrue($this->imPapierkorb($a));
        $this->assertFalse($this->imPapierkorb($b), 'Das letzte Admin-Konto muss bleiben.');
    }

    private function adminGruppe(): int {
        return (int)self::$db->query("SELECT id FROM `groups` WHERE slug = 'admin'")->fetchColumn();
    }

    /** @param array<int, int> $gruppen */
    private function entzugErlaubt(int $userId, array $gruppen): bool {
        self::$db->beginTransaction();
        try {
            return LetztesAdminKonto::entzugErlaubt(self::$db, $userId, $gruppen);
        } finally {
            self::$db->rollBack();
        }
    }

    public function testDemLetztenAdminLaesstSichDieGruppeNichtEntziehen(): void {
        $admin = $this->adminAnlegen('la_entzug');
        $mitglied = $this->kontoAnlegen('la_entzug_mitglied');
        $andere = (int)self::$db->query("SELECT id FROM `groups` WHERE slug <> 'admin' LIMIT 1")->fetchColumn();

        $this->assertFalse($this->entzugErlaubt($admin, []));
        $this->assertFalse($this->entzugErlaubt($admin, [$andere]));
        $this->assertTrue($this->entzugErlaubt($admin, [$andere, $this->adminGruppe()]), 'Behält er die Gruppe, geht alles andere.');
        $this->assertTrue($this->entzugErlaubt($mitglied, []));

        $this->adminAnlegen('la_entzug_zweiter');
        $this->assertTrue($this->entzugErlaubt($admin, []));
    }

    /** Ohne Transaktion hielte die Sperre nicht bis zum Schreiben. */
    public function testEntzugVerlangtEineTransaktion(): void {
        $this->expectException(\LogicException::class);
        LetztesAdminKonto::entzugErlaubt(self::$db, $this->adminAnlegen('la_ohne_tx'), []);
    }

    /** Derselbe Wettlauf wie beim Löschen: Zwei Admins entziehen sich gegenseitig die Gruppe. */
    public function testGegenseitigesEntziehenLaesstEinenAdminUebrig(): void {
        $a = $this->adminAnlegen('la_entzug_a');
        $b = $this->adminAnlegen('la_entzug_b');

        self::$db->beginTransaction();
        try {
            $this->assertTrue(LetztesAdminKonto::entzugErlaubt(self::$db, $a, []));
            $lauf = $this->parallelStarten([['entzug', (string)$b]]);
            self::wartenBis($lauf['start'] + 0.5);
            self::$db->prepare('DELETE FROM user_groups WHERE user_id = ?')->execute([$a]);
            self::$db->commit();
        } catch (\Throwable $e) {
            if (self::$db->inTransaction()) {
                self::$db->rollBack();
            }
            throw $e;
        }

        $ausgaben = $this->einsammeln($lauf);
        $this->assertSame(1, self::anzahl($ausgaben, 'ABGELEHNT'), $ausgaben[0]);
        $stmt = self::$db->prepare('SELECT user_id FROM user_groups WHERE group_id = ?');
        $stmt->execute([$this->adminGruppe()]);
        $this->assertSame([$b], array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }
}
