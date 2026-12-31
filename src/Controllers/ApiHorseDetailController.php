<?php
// src/Controllers/ApiHorseDetailController.php

namespace App\Controllers;

use App\Database;
use App\Helper\ExternalUrl;
use App\Helper\MediaUrl;
use App\Service\HorseMedia;
use App\Service\PedigreeBuilder;

/**
 * Einzelheiten zu einem Pferd: Stammbaum, Fotos und Videos.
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

        $this->respondJson(['data' => array_map(static function (array $medium): array {
            $istBild = $medium['type'] === 'image';
            $adresse = static fn(?string $groesse): ?string => $istBild
                ? MediaUrl::horseMediaImage((int)$medium['id'], $groesse, $medium['file_name'])
                : null;

            return [
                'id' => (int)$medium['id'],
                'type' => $medium['type'],
                'is_main' => (bool)$medium['is_main'],
                'caption' => $medium['caption'],
                'image_url' => $adresse(null),
                'thumb_url' => $adresse('thumb'),
                'card_url' => $adresse('card'),
                'video_url' => $istBild ? null : ExternalUrl::hrefOrNull($medium['video_url']),
            ];
        }, HorseMedia::forHorse($id))]);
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

    /**
     * Schlüssel, Recht und ein veröffentlichtes Pferd. Unveröffentlicht und
     * unbekannt ergeben dieselbe Antwort, damit sie nicht verrät, welche
     * Kennungen vergeben sind.
     */
    private function requireVisibleHorse(int $id): void {
        $this->requireApiKey();
        $this->requirePermission('horses', 'view');

        $stmt = Database::getInstance()->prepare(
            'SELECT 1 FROM horses WHERE id = ? AND deleted_at IS NULL AND is_published = 1'
        );
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) {
            $this->respondJson(['error' => 'not_found', 'message' => 'Kein Pferd mit dieser ID gefunden.'], 404);
        }
    }
}
