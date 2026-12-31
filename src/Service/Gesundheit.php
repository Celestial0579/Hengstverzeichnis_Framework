<?php
// src/Service/Gesundheit.php

namespace App\Service;

use App\Database;

/**
 * Die Gesundheitsseite /health für Lastverteiler und Container-Healthcheck.
 *
 * Antwort ist genau `ok` (200) oder `nicht ok` (503), ohne Ursache: Die Seite
 * ist ohne Anmeldung erreichbar. Die Ursache steht im Fehlerprotokoll.
 *
 * WARTUNGSMODUS: Er macht die Antwort NICHT schlecht. Gefragt wird, ob das
 * Exemplar lebt und seine Datenbank erreicht. Ein `nicht ok` könnte einen
 * Orchestrator dazu bringen, den Container mitten in einem Import neu zu
 * starten - der Marker var/wartung.lock wäre dann weg und die Anwendung liefe
 * auf halb aufgebauten Tabellen. Besucher sehen währenddessen weiter die
 * Hinweisseite mit 503.
 *
 * Von Hand prüfen: curl -i http://localhost:8080/health
 */
final class Gesundheit {

    /** Sekunden für den Verbindungsaufbau - kürzer als das Zeitlimit des Healthchecks. */
    private const ZEITLIMIT = 3;

    private function __construct() {}

    /**
     * @param (callable(): \PDO)|null $verbindung Nur für Tests
     */
    public static function datenbankAntwortet(?callable $verbindung = null): bool {
        // Eigene Verbindung statt getInstance(): keine Schema-Migration, und
        // ein Fehlschlag ist eine Ausnahme statt einer fertigen Fehlerseite.
        $verbindung ??= static fn(): \PDO => Database::neueVerbindung([\PDO::ATTR_TIMEOUT => self::ZEITLIMIT]);
        try {
            return (int)$verbindung()->query('SELECT 1')->fetchColumn() === 1;
        } catch (\Throwable $e) {
            error_log('Gesundheitsseite: Datenbank antwortet nicht: ' . $e->getMessage());
            return false;
        }
    }

    public static function antworten(): void {
        // Auch im Entwicklungsmodus keine Warnung des Treibers in der Antwort.
        ini_set('display_errors', '0');

        $ok = self::datenbankAntwortet();
        http_response_code($ok ? 200 : 503);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        // Sonst setzt mod_expires (public/.htaccess) einen Monat Haltbarkeit;
        // auf den übrigen Seiten kommt dieser Header von der Sitzung.
        header('Expires: 0');
        echo $ok ? 'ok' : 'nicht ok';
    }
}
