<?php
// src/Controllers/ApiHorseDetailController.php

namespace App\Controllers;

use App\Database;
use App\Helper\ExternalUrl;
use App\Helper\MediaUrl;
use App\Service\HorseMedia;
use App\Service\PedigreeBuilder;

/**
 * Einzelheiten zu einem Pferd: Stammbaum, Fotos und Videos, Kontakte.
 */
class ApiHorseDetailController extends JsonApiController {

    /** Die Detailseite zeigt das Pferd und fünf Generationen Vorfahren. */
    private const MAX_GENERATIONS = 5;

    private const DEFAULT_GENERATIONS = 3;

    /** GET /api/v1/horses/{id}/pedigree?generations=1..5 */
    public function pedigree(int $id): void {
        $this->requireVisibleHorse($id);
        $this->checkQuery(['generations' => array_map('strval', range(1, self::MAX_GENERATIONS))]);
        $generations = (int)(($_GET['generations'] ?? '') ?: self::DEFAULT_GENERATIONS);

        // publishedOnly = true ist hier Pflicht, siehe PedigreeBuilder::build().
        $baum = PedigreeBuilder::build($id, $generations + 1, true);

        $this->respondJson([
            'data' => $this->knoten($baum),
            'meta' => ['generations' => $generations],
        ]);
    }

    /**
     * GET /api/v1/horses/{id}/media - Fotos und Videos in Anzeigereihenfolge.
     *
     * Der gespeicherte Dateiname wird nie ausgegeben (#368). Die Bildadressen
     * prüfen bei jedem Abruf selbst, ob Gäste Pferde sehen dürfen.
     */
    public function media(int $id): void {
        $this->requireVisibleHorse($id);
        $gast = $this->apiKey === null;

        $this->respondJson(['data' => array_map(static function (array $medium) use ($gast): array {
            $istBild = $medium['type'] === 'image';
            $adresse = static fn(?string $groesse): ?string => $istBild
                ? MediaUrl::horseMediaImage((int)$medium['id'], $groesse, $medium['file_name'])
                : null;

            return [
                'id' => (int)$medium['id'],
                'type' => $medium['type'],
                'is_main' => (bool)$medium['is_main'],
                // Die Pferdeseite zeigt das Hauptbild ohne Bildunterschrift.
                'caption' => $gast && $medium['is_main'] ? null : $medium['caption'],
                'image_url' => $adresse(null),
                'thumb_url' => $adresse('thumb'),
                'card_url' => $adresse('card'),
                'video_url' => $istBild ? null : ExternalUrl::hrefOrNull($medium['video_url']),
            ];
        }, HorseMedia::forHorse($id))]);
    }

    /**
     * GET /api/v1/horses/{id}/contacts - Züchter, Besitzer, Halter und
     * Deckstationen mit ihrer `id`, damit eine App zum Kontakt springen kann.
     *
     * Dieselben Zeilen und Grenzen wie im Block "Zucht & Personen" der
     * Pferdeseite (PublicController::horseDetail()): nur veröffentlichte
     * Kontakte, von ihnen nur der Name, und der Name einer nicht
     * veröffentlichten Station fällt auch als Freitextkopie weg (#122/#316).
     */
    public function contacts(int $id): void {
        $this->requireAccess('horses', 'view');
        $this->requirePermission('contacts', 'view');
        $this->requirePublishedHorse($id);

        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT 'station' AS role, bs.id, NULL AS from_year, NULL AS until_year, NULL AS origin_country,
                   CASE WHEN h.breeding_station_id IS NULL THEN h.breeding_station ELSE bs.name END AS name,
                   NULL AS station_id, NULL AS station_name
            FROM horses h
            LEFT JOIN contacts bs ON bs.id = h.breeding_station_id AND bs.deleted_at IS NULL AND bs.is_published = 1
            WHERE h.id = ?
        ");
        $stmt->execute([$id]);
        $zeilen = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $stmt = $db->prepare("
            SELECT hp.role, p.id, p.name, hp.from_year, hp.until_year, hp.origin_country, bs.id AS station_id,
                   CASE WHEN hp.station_contact_id IS NULL THEN hp.breeding_station_text ELSE bs.name END AS station_name
            FROM horse_persons hp
            LEFT JOIN contacts p ON p.id = hp.contact_id AND p.deleted_at IS NULL AND p.is_published = 1
            LEFT JOIN contacts bs ON bs.id = hp.station_contact_id AND bs.deleted_at IS NULL AND bs.is_published = 1
            WHERE hp.horse_id = ?
            ORDER BY hp.from_year ASC, hp.id ASC
        ");
        $stmt->execute([$id]);
        array_push($zeilen, ...$stmt->fetchAll(\PDO::FETCH_ASSOC));

        $kontakte = [];
        foreach ($zeilen as $zeile) {
            $name = $zeile['name'] ?: null;
            $station = $zeile['station_name'] ?: null;
            $herkunft = $zeile['origin_country'] ?: null;
            // Wie auf der Seite: Von einer Zeile, deren Kontakt nicht
            // veröffentlicht ist, bleibt nichts übrig.
            if ($name === null && $station === null && $herkunft === null) {
                continue;
            }
            // Beim Züchter zeigt die Seite keine Jahre.
            $jahr = static fn(mixed $wert): ?int => $wert && $zeile['role'] !== 'breeder' ? (int)$wert : null;
            $kontakte[] = [
                'role' => $zeile['role'],
                'id' => $zeile['id'] !== null ? (int)$zeile['id'] : null,
                'name' => $name,
                'from_year' => $jahr($zeile['from_year']),
                'until_year' => $jahr($zeile['until_year']),
                // Die Seite nennt die Herkunft nur, wenn sonst nichts dasteht.
                'origin_country' => $name === null && $station === null ? $herkunft : null,
                'station_id' => $zeile['station_id'] !== null ? (int)$zeile['station_id'] : null,
                'station_name' => $station,
            ];
        }

        $this->respondJson(['data' => $kontakte]);
    }

    /**
     * Ein Pferd im Baum, Feld für Feld. Die Zeilen des PedigreeBuilder tragen
     * auch sire_id/dam_id und die Freitexte der Eltern; durchgereicht
     * verrieten sie die Kennung eines nicht veröffentlichten Vorfahren.
     *
     * @param array<string, mixed> $pferd
     * @return array<string, mixed>
     */
    private function knoten(array $pferd): array {
        return [
            'id' => $pferd['id'] !== null ? (int)$pferd['id'] : null,
            'name' => $pferd['name'],
            'ueln' => $pferd['ueln'],
            'birth_year' => isset($pferd['birth_year']) ? (int)$pferd['birth_year'] : null,
            'color' => $pferd['color'] ?? null,
            'is_placeholder' => !empty($pferd['is_placeholder']),
            'sire' => $pferd['sire'] !== null ? $this->knoten($pferd['sire']) : null,
            'dam' => $pferd['dam'] !== null ? $this->knoten($pferd['dam']) : null,
        ];
    }

    /** Zugriff auf Pferde und ein veröffentlichtes Pferd. */
    private function requireVisibleHorse(int $id): void {
        $this->requireAccess('horses', 'view');
        $this->requirePublishedHorse($id);
    }
}
