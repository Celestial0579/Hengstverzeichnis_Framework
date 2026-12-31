<?php
// src/Api/Problem.php

namespace App\Api;

/**
 * Fehlerantworten von /api/v1 nach RFC 9457 (application/problem+json).
 *
 * Eigene Klasse ohne Datenbank und ohne Controller, weil auch Stellen sie
 * brauchen, die sonst eine HTML-Seite schicken: unbekannte Adressen
 * (App\Router), der Wartungsmodus (App\Service\Maintenance), eine nicht
 * erreichbare Datenbank (App\Database) und unerwartete Fehler
 * (App\Service\ErrorHandler). Ein Programm bekommt so unter /api/v1 JSON.
 *
 * Die älteren Adressen ohne Version (/api/horses, /api/horses/show,
 * /api/stats) behalten ihre Form {"error", "message"}.
 */
final class Problem {

    private const PRAEFIX = '/api/v1';

    /** Titel je Status, wie es RFC 9457 für "about:blank" verlangt. */
    private const TITEL = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable',
    ];

    private function __construct() {}

    /** Gilt für die laufende Anfrage (oder die übergebene Adresse) die Form von /api/v1? */
    public static function gilt(?string $uri = null): bool {
        $pfad = explode('?', $uri ?? (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[0];
        return $pfad === self::PRAEFIX || str_starts_with($pfad, self::PRAEFIX . '/');
    }

    /**
     * @param array<string, mixed> $weiteres zusätzliche Felder, etwa `parameter`
     * @return array<string, mixed>
     */
    public static function inhalt(int $status, string $code, string $detail, array $weiteres = []): array {
        return [
            'type' => 'about:blank',
            'title' => self::TITEL[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
            'code' => $code,
        ] + $weiteres;
    }

    /**
     * Schickt die Antwort, beendet die Anfrage aber nicht.
     *
     * @param array<string, mixed> $weiteres
     * @param array<int, string> $kopfzeilen etwa `Allow` oder `Retry-After`
     */
    public static function senden(int $status, string $code, string $detail, array $weiteres = [], array $kopfzeilen = []): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/problem+json; charset=utf-8');
            header('Cache-Control: no-store');
            array_map('header', $kopfzeilen);
        }
        echo json_encode(
            self::inhalt($status, $code, $detail, $weiteres),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }
}
