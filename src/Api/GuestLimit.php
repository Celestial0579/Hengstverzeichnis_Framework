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
            $stmt = $db->prepare(
                'INSERT INTO api_guest_requests (client, window_start, hits) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1'
            );
            $stmt->execute([$anschluss, $beginn]);
            $stmt = $db->prepare('SELECT hits FROM api_guest_requests WHERE client = ? AND window_start = ?');
            $stmt->execute([$anschluss, $beginn]);
            $anzahl = (int)$stmt->fetchColumn();
            if ($anzahl === 1) {
                $db->prepare('DELETE FROM api_guest_requests WHERE window_start < ?')->execute([$beginn]);
            }
        } catch (\Throwable $e) {
            // Wie RateLimiter: Ein Fehler beim Zählen sperrt niemanden aus.
            return 0;
        }

        return $anzahl > self::GRENZE ? $beginn + self::FENSTER - $jetzt : 0;
    }
}
