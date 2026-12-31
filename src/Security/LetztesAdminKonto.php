<?php
// src/Security/LetztesAdminKonto.php

namespace App\Security;

use PDO;

/**
 * Das letzte Admin-Konto bleibt (siehe SetupController::needsSetup()).
 *
 * Im normalen Ablauf kann ein Admin nur fremde Konten löschen, die
 * Selbstlöschung ist gesperrt. Übrig bleibt der Wettlauf: Zwei Admins legen
 * sich im selben Moment gegenseitig in den Papierkorb. Jeder Request sieht
 * für sich noch zwei Admins, beide löschen - und die Instanz hat keinen
 * Administrator mehr.
 *
 * Deshalb sperrt inPapierkorb() alle Admin-Zeilen in einer Transaktion
 * (SELECT ... FOR UPDATE), bevor es zählt. Der zweite Request wartet auf den
 * ersten und sieht danach, dass nur noch das Zielkonto Admin ist. Gezählt
 * wird wie in needsSetup() - ohne gelöschte, aber mit deaktivierten Konten.
 *
 * Derselbe Wettlauf droht beim Entziehen der Gruppe `admin`: Zwei Admins
 * nehmen sie sich im selben Moment gegenseitig. entzugErlaubt() sperrt
 * dieselben Zeilen, UserController::update() ruft es in seiner Transaktion.
 *
 * Fail-closed: Ein Datenbankfehler rollt zurück und wird weitergereicht.
 */
final class LetztesAdminKonto {

    /**
     * Legt das Konto in den Papierkorb (deleted_at), außer es ist das letzte
     * Admin-Konto.
     *
     * @return bool true = gelöscht, false = abgelehnt (letztes Admin-Konto)
     */
    public static function inPapierkorb(PDO $db, int $userId): bool {
        $db->beginTransaction();
        try {
            if (self::waereLetztesAdminKonto($db, $userId)) {
                $db->rollBack();
                return false;
            }

            $stmt = $db->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?");
            $stmt->execute([$userId]);
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Darf das Konto mit diesen Gruppen gespeichert werden, oder verlöre die
     * Instanz damit ihr letztes Admin-Konto?
     *
     * Muss in der Transaktion laufen, die die Gruppen auch schreibt: Nur dann
     * hält die Sperre, bis der Entzug sichtbar ist.
     *
     * @param array<int, int> $neueGruppenIds
     */
    public static function entzugErlaubt(PDO $db, int $userId, array $neueGruppenIds): bool {
        if (!$db->inTransaction()) {
            throw new \LogicException('entzugErlaubt() braucht eine offene Transaktion.');
        }
        // Die sperrende Abfrage zuerst: Ein normales SELECT davor legte den
        // Lesestand der Transaktion fest, und MariaDB ab 11.6 bricht die
        // Sperrabfrage dann ab, wenn der andere Admin inzwischen geschrieben
        // hat (innodb_snapshot_isolation).
        if (!self::waereLetztesAdminKonto($db, $userId)) {
            return true;
        }
        $adminGruppe = (int)$db->query("SELECT id FROM `groups` WHERE slug = 'admin'")->fetchColumn();
        return $adminGruppe > 0 && in_array($adminGruppe, array_map('intval', $neueGruppenIds), true);
    }

    /**
     * Sperrt die Admin-Zeilen und sagt, ob $userId das einzige verbliebene
     * Admin-Konto ist. Nur innerhalb einer offenen Transaktion sinnvoll -
     * die Sperre hält bis zu deren Ende.
     */
    public static function waereLetztesAdminKonto(PDO $db, int $userId): bool {
        $stmt = $db->query(
            "SELECT u.id FROM users u
             JOIN user_groups ug ON ug.user_id = u.id
             JOIN `groups` g ON g.id = ug.group_id AND g.slug = 'admin'
             WHERE u.deleted_at IS NULL
             FOR UPDATE"
        );
        $adminIds = array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        return in_array($userId, $adminIds, true) && count($adminIds) <= 1;
    }
}
