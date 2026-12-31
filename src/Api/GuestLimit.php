<?php
// src/Api/GuestLimit.php

namespace App\Api;

use App\Database;
use App\Security\ClientIp;

/**
 * Bremse für Abrufe von /api/v1 ohne Schlüssel (#168): höchstens GRENZE
 * Anfragen je Minute und Anschluss (IPv4-Adresse oder IPv6-/64).
 *
 * Eigene kleine Tabelle statt App\Security\RateLimiter: Der schreibt je Versuch
 * eine Zeile mit IP-Adresse in `login_attempts` und behält sie sieben Tage. Für
 * gewöhnliches Lesen wäre das zu viel Schreiblast und zu lange, und die
 * Statistik der Anmeldeversuche wäre wertlos. Hier zählt eine Zeile je Anschluss
 * und Minute hoch, und mit der nächsten Minute verschwindet sie wieder.
 */
final class GuestLimit {

    public const GRENZE = 120;

    private const FENSTER = 60;

    private function __construct() {}

    /**
     * Zählt die laufende Anfrage.
     *
     * @return int 0 = weiter, sonst die Sekunden bis zum nächsten Versuch
     */
    public static function zaehlen(?int $jetzt = null): int {
        $jetzt ??= time();
        $beginn = $jetzt - $jetzt % self::FENSTER;
        $anschluss = substr(ClientIp::rateLimitKey(), 0, 64);

        try {
            $db = Database::getInstance();
            $anzahl = self::hochzaehlen($db, $anschluss, $beginn);
            if ($anzahl === 1) {
                $db->prepare('DELETE FROM api_guest_requests WHERE window_start < ?')->execute([$beginn]);
            }
        } catch (\Throwable $e) {
            // Wie RateLimiter: Ein Fehler beim Zählen sperrt niemanden aus.
            return 0;
        }

        return $anzahl > self::GRENZE ? $beginn + self::FENSTER - $jetzt : 0;
    }

    /**
     * Zählen und Ablesen in einer Anweisung: Gleichzeitige Anfragen bekommen
     * so jede ihre eigene Nummer. LAST_INSERT_ID(x) merkt sich x für diese
     * Verbindung; eine neu angelegte Zeile meldet 0, sie ist die erste.
     */
    private static function hochzaehlen(\PDO $db, string $anschluss, int $beginn): int {
        $stmt = $db->prepare(
            'INSERT INTO api_guest_requests (client, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)'
        );
        for ($versuch = 1; ; $versuch++) {
            try {
                $stmt->execute([$anschluss, $beginn]);
                return $stmt->rowCount() === 1 ? 1 : (int)$db->lastInsertId();
            } catch (\PDOException $e) {
                // 40001: Die Datenbank hat einen Deadlock zu Lasten dieser
                // Anfrage aufgelöst. Ohne neuen Versuch bliebe sie ungezählt.
                if ($e->getCode() !== '40001' || $versuch === 3) {
                    throw $e;
                }
            }
        }
    }
}
