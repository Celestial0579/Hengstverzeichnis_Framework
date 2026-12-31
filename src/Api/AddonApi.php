<?php
// src/Api/AddonApi.php

namespace App\Api;

use App\Controllers\JsonApiController;

/**
 * Schnittstellen-Adressen, die ein Addon mitbringt (#168).
 *
 * Ein Addon meldet sie mit apiRoutes() an und beschreibt sie in einer Datei
 * `openapi.json` in seinem Ordner, siehe docs/plugin-development.md. Drei
 * Regeln setzt der Kern durch, kein Addon muss selbst daran denken:
 *
 * - Jede Adresse liegt unter /api/v1/addons/<slug>/. So kann sie weder eine
 *   Adresse des Kerns noch die eines anderen Addons verdecken, auch keine, die
 *   der Kern erst später bekommt. Unter /api/v1/addons legt der Kern nie eine
 *   eigene an.
 * - Das Recht prüft der Kern VOR dem Aufruf, am Schlüssel oder, ohne
 *   Schlüssel, an der Gast-Gruppe. Eine Adresse ohne genanntes Recht gibt es
 *   nicht.
 * - Es gibt nur GET: Die API liest, sie ändert nichts.
 *
 * Ein abgeschaltetes Addon wird nicht geladen. Seine Adressen antworten dann
 * mit 404 `unknown_address` und fehlen in /api/openapi.
 */
final class AddonApi {

    public const PRAEFIX = '/api/v1/addons/';

    /** Datei im Ordner des Addons mit der Beschreibung seiner Adressen. */
    public const DATEI = 'openapi.json';

    private const SCHEMAS = '#/components/schemas/';

    private function __construct() {}

    /**
     * Prüft einen Eintrag aus apiRoutes().
     *
     * @return array{slug: string, dir: string, path: string, permission: array{0: string, 1: string}, callback: array{0: class-string<JsonApiController>, 1: string}}|null
     *         null = unvollständig oder unzulässig, die Adresse gibt es dann nicht
     */
    public static function route(string $slug, string $dir, mixed $eintrag): ?array {
        $pfad = is_array($eintrag) ? ($eintrag['path'] ?? null) : null;
        $recht = is_array($eintrag) ? ($eintrag['permission'] ?? null) : null;
        $ziel = is_array($eintrag) ? ($eintrag['callback'] ?? null) : null;

        if (!is_string($pfad) || preg_match('~^(/([a-z0-9]+(-[a-z0-9]+)*|\{id\}))+$~D', $pfad) !== 1) {
            return null;
        }
        if (!self::istTextpaar($recht) || !self::istTextpaar($ziel)) {
            return null;
        }
        // Nur über diese Klasse kommt die Prüfung aus authorize() an die Adresse.
        if (!is_subclass_of($ziel[0], JsonApiController::class) || !method_exists($ziel[0], $ziel[1])
            || !(new \ReflectionMethod($ziel[0], $ziel[1]))->isPublic()) {
            return null;
        }

        return [
            'slug' => $slug,
            'dir' => $dir,
            'path' => rtrim(self::PRAEFIX, '/') . '/' . $slug . $pfad,
            'permission' => $recht,
            'callback' => $ziel,
        ];
    }

    private static function istTextpaar(mixed $wert): bool {
        return is_array($wert) && array_is_list($wert) && count($wert) === 2
            && is_string($wert[0]) && $wert[0] !== '' && is_string($wert[1]) && $wert[1] !== '';
    }

    /**
     * Beantwortet eine Anfrage an die Adresse eines Addons: erst Schlüssel und
     * Recht, dann das Addon.
     *
     * @param array{permission: array{0: string, 1: string}, callback: array{0: class-string<JsonApiController>, 1: string}} $route
     */
    public static function aufruf(array $route, int ...$ids): void {
        [$klasse, $methode] = $route['callback'];
        $controller = new $klasse();
        $controller->authorize(...$route['permission']);
        $controller->$methode(...$ids);
    }

    /**
     * Ergänzt die Beschreibung des Kerns um die der Addons.
     *
     * Ein Addon mit fehlender oder fehlerhafter Beschreibung bleibt draußen und
     * steht im Fehlerprotokoll; die übrige Beschreibung kommt trotzdem. Ohne
     * Addon-Adressen bleibt der Text des Kerns Zeichen für Zeichen gleich.
     *
     * @param array<int, array{slug: string, dir: string, path: string}> $routen
     */
    public static function beschreibung(string $kern, array $routen): string {
        if ($routen === []) {
            return $kern;
        }

        $dokument = json_decode($kern, false, 512, JSON_THROW_ON_ERROR);
        $addons = [];
        foreach ($routen as $route) {
            $addons[$route['slug']][] = $route;
        }
        foreach ($addons as $slug => $eigene) {
            try {
                self::ergaenze($dokument, (string)$slug, $eigene);
            } catch (\Throwable $e) {
                error_log("Beschreibung der API-Adressen von Addon {$slug} übergangen: " . $e->getMessage());
            }
        }

        return json_encode($dokument, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Erst alles prüfen, dann eintragen: Scheitert ein Addon, bleibt von ihm
     * nichts Halbes im Dokument.
     *
     * @param array<int, array{slug: string, dir: string, path: string}> $routen
     */
    private static function ergaenze(\stdClass $dokument, string $slug, array $routen): void {
        $text = @file_get_contents($routen[0]['dir'] . '/' . self::DATEI);
        if ($text === false) {
            throw new \RuntimeException(self::DATEI . ' fehlt.');
        }
        $teil = json_decode($text, false, 512, JSON_THROW_ON_ERROR);

        // Namen der Schemas und operationId gelten im ganzen Dokument; der
        // Vorsatz hält zwei Addons und den Kern auseinander.
        $vorsatz = str_replace(['-', '_'], '', ucwords($slug, '-_')) . '_';
        $schemas = get_object_vars($teil->components->schemas ?? new \stdClass());
        self::verweiseUmstellen($teil, $vorsatz, $schemas, $dokument);

        $pfade = [];
        foreach ($routen as $route) {
            $kurz = substr($route['path'], strlen(self::PRAEFIX . $slug));
            $operation = $teil->paths->{$kurz}->get ?? null;
            if (!$operation instanceof \stdClass || !is_string($operation->operationId ?? null)) {
                throw new \RuntimeException("GET {$kurz} ist nicht beschrieben oder hat keine operationId.");
            }
            $operation->operationId = $vorsatz . $operation->operationId;
            // Was der Kern vor dem Addon prüft, beschreibt auch der Kern.
            unset($operation->security);
            $operation->responses ??= new \stdClass();
            $operation->responses->{'401'} = (object)['$ref' => '#/components/responses/ProblemUnauthorized'];
            $operation->responses->{'403'} ??= (object)['$ref' => '#/components/responses/ProblemForbidden'];
            $pfade[$route['path']] = (object)['get' => $operation];
        }

        foreach ($pfade as $pfad => $eintrag) {
            $dokument->paths->{$pfad} = $eintrag;
        }
        foreach ($schemas as $name => $schema) {
            $dokument->components->schemas->{$vorsatz . $name} = $schema;
        }
    }

    /**
     * Eigene Schemas bekommen den Vorsatz. Alle anderen Verweise müssen im
     * Dokument des Kerns ein Ziel haben, etwa `#/components/schemas/Problem`.
     *
     * @param array<string, mixed> $eigene
     */
    private static function verweiseUmstellen(mixed $wert, string $vorsatz, array $eigene, \stdClass $kern): void {
        if ($wert instanceof \stdClass && is_string($wert->{'$ref'} ?? null)) {
            $ref = $wert->{'$ref'};
            $name = str_starts_with($ref, self::SCHEMAS) ? substr($ref, strlen(self::SCHEMAS)) : null;
            if ($name !== null && isset($eigene[$name])) {
                $wert->{'$ref'} = self::SCHEMAS . $vorsatz . $name;
            } elseif (!self::hatZiel($kern, $ref)) {
                throw new \RuntimeException("Verweis ohne Ziel: {$ref}");
            }
        }
        foreach ($wert instanceof \stdClass ? get_object_vars($wert) : (is_array($wert) ? $wert : []) as $kind) {
            self::verweiseUmstellen($kind, $vorsatz, $eigene, $kern);
        }
    }

    private static function hatZiel(\stdClass $kern, string $ref): bool {
        if (!str_starts_with($ref, '#/')) {
            return false;
        }
        $ziel = $kern;
        foreach (explode('/', substr($ref, 2)) as $stueck) {
            $ziel = $ziel instanceof \stdClass ? ($ziel->{$stueck} ?? null) : null;
        }
        return $ziel !== null;
    }
}
