<?php
// src/Controllers/ApiDescriptionController.php

namespace App\Controllers;

/**
 * GET /api/openapi - die Beschreibung der JSON-API als OpenAPI-3.1-Datei.
 *
 * Als einzige API-Adresse OHNE Schlüssel: Programme wie Swagger UI oder ein
 * Client-Generator laden die Datei, bevor es einen Schlüssel gibt. Sie ist
 * für jede Installation gleich, steht im öffentlichen Quelltext und nennt
 * deshalb auch weder Versionsnummer noch Namen der Installation.
 *
 * Bewusst `/api/openapi` ohne Endung: Einen Pfad mit Dateiendung behandeln
 * der eingebaute PHP-Server und viele nginx-Regeln als statische Datei und
 * antworten mit 404, statt ihn an index.php zu geben.
 *
 * Dass Datei und Wirklichkeit zusammenpassen, prüfen
 * tests/Unit/Api/OpenApiDateiTest.php und
 * tests/Functional/ApiOpenApiTest.php.
 */
class ApiDescriptionController extends JsonApiController {

    public const DATEI = __DIR__ . '/../Api/openapi.json';

    public function index(): void {
        $inhalt = @file_get_contents(self::DATEI);
        if ($inhalt === false) {
            error_log('OpenAPI-Datei nicht lesbar: ' . self::DATEI);
            $this->respondJson([
                'error' => 'description_unavailable',
                'message' => 'Die Beschreibung der Schnittstelle ist nicht lesbar.',
            ], 500);
        }

        header('Content-Type: application/json; charset=utf-8');
        // Nach einem Update soll kein Programm die alte Beschreibung lesen.
        header('Cache-Control: no-cache');
        echo $inhalt;
        exit;
    }
}
