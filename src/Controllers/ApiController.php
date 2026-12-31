<?php
// src/Controllers/ApiController.php

namespace App\Controllers;

use App\Database;
use App\Helper\Paginator;
use App\Service\HorseSearchCriteria;
use App\Service\HorseSearchSql;

/**
 * Class ApiController
 *
 * Schlanke Read-only-JSON-API für Katalogdaten (#47). Liefert ausschließlich
 * Felder, die bereits über den öffentlichen HTML-Katalog
 * (`PublicController::catalog()`/`horseDetail()`) einsehbar sind - dieselbe
 * Sichtbarkeit wird auch hier erzwungen: nur veröffentlichte Pferde
 * (is_published).
 *
 * Die Adressen ohne Version verlangen immer einen Schlüssel: Schlüssel
 * ausschließlich über den `Authorization: Bearer ...`-Header, und ein
 * Schlüssel darf höchstens das, was sein Besitzer aktuell selbst darf. Die
 * Begründungen dazu stehen an einer Stelle, in JsonApiController - dort auch
 * für `/api/stats` (#270). Damit ist abgesichert, was passiert, wenn hier
 * künftig zusätzliche - womöglich nicht-öffentliche - Felder oder Endpunkte
 * hinzukommen: sie sind automatisch an ein konkretes Recht des
 * Schlüsselbesitzers gebunden, statt implizit für alle offen zu sein.
 * Siehe docs/api.md.
 */
class ApiController extends JsonApiController {

    /**
     * GET /api/horses - Liste aller öffentlich sichtbaren Pferde, optional
     * gefiltert und paginiert (dieselben Grundsätze wie /admin-Listenseiten,
     * siehe App\Helper\Paginator).
     *
     * Unterstützte Query-Parameter:
     * - search: Volltextsuche über Name/UELN
     * - name, ueln, color, status: exakte Teilstring-/Wertfilter
     * - birth_year_from, birth_year_to: Geburtsjahr-Bereich
     * - page, per_page (10/25/50/100/all, Standard 50)
     */
    public function index(): void {
        $this->requireApiKey();

        // SQL-seitige Pagination (LIMIT/OFFSET + separate COUNT-Query) statt
        // "alles laden und in PHP zuschneiden" (#125): ?per_page=10 führt so
        // tatsächlich nur noch eine kleine Abfrage aus.
        $perPage = Paginator::readPerPage($_GET, 50);
        $total = $this->countHorses($_GET);

        if ($perPage === 'all') {
            $page = 1;
            $totalPages = 1;
            $horses = $this->fetchHorses($_GET);
        } else {
            $totalPages = max(1, (int)ceil($total / $perPage));
            $page = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
            $horses = $this->fetchHorses($_GET, $perPage, ($page - 1) * $perPage);
        }

        $this->respondJson([
            'data' => array_map([$this, 'transform'], $horses),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
                'total' => $total,
            ],
        ]);
    }

    /**
     * GET /api/horses/show?ueln=... - Einzelnes Pferd über seine UELN
     * (Unique Equine Life Number). Ältere Adresse, bleibt unverändert; unter
     * /api/v1 führt die id zum Pferd, siehe showV1().
     */
    public function show(): void {
        $this->requireApiKey();

        $ueln = trim($_GET['ueln'] ?? '');
        if ($ueln === '') {
            $this->respondJson(['error' => 'missing_ueln', 'message' => 'Query-Parameter "ueln" erforderlich.'], 400);
            return;
        }

        $horses = $this->fetchHorses(['q_ueln_exact' => $ueln]);
        if (empty($horses)) {
            $this->respondJson(['error' => 'not_found', 'message' => 'Kein Pferd mit dieser UELN gefunden.'], 404);
            return;
        }

        $this->respondJson(['data' => $this->transform($horses[0])]);
    }

    /** Filter, die Kontaktnamen treffen und deshalb `contacts.view` verlangen. */
    private const KONTAKTFILTER = ['q_breeder', 'q_owner', 'q_keeper', 'q_station'];

    /**
     * GET /api/v1/horses - Liste und Suche mit den Filtern der Katalogseite.
     *
     * Die Filter liest und baut dieselbe Stelle wie im Katalog
     * (HorseSearchCriteria und HorseSearchSql), samt Addon-Filtern - App und
     * Website finden dasselbe. /api/horses behält seinen eigenen, kleineren
     * Filtersatz: Dort sucht `color` nach einem Teilstring, hier gilt
     * `q_color` genau.
     */
    public function listV1(): void {
        $this->requireAccess('horses', 'view');
        $this->checkQuery(array_fill_keys([
            'search', 'q_name', 'q_ueln', 'q_color', 'q_breed', 'q_description', 'q_sire', 'q_dam', ...self::KONTAKTFILTER,
        ], 'text') + array_fill_keys([
            'birth_year_from', 'birth_year_to', 'death_year_from', 'death_year_to', 'height_from', 'height_to',
        ], 'zahl') + [
            'birth_date_from' => 'datum',
            'birth_date_to' => 'datum',
            'q_sex' => HorseSearchCriteria::SEXES,
            'q_status' => HorseSearchCriteria::STATUSES,
        ]);
        [$page, $perPage] = $this->readPage();

        // Ohne das Recht träfen diese Filter nichts. Eine leere Liste sähe aus
        // wie "gibt es nicht" - deshalb die klare Absage.
        foreach (self::KONTAKTFILTER as $name) {
            if (trim((string)($_GET[$name] ?? '')) !== '') {
                $this->requirePermission('contacts', 'view');
            }
        }

        $bau = new HorseSearchSql(true, $this->apiCan('contacts', 'view'));
        $kriterien = HorseSearchCriteria::fromRequest($_GET, true);
        $kriterien->applyTo($bau);
        $whereSql = $bau->whereSql();
        $bindings = $kriterien->params();

        $stmt = Database::getInstance()->prepare("SELECT COUNT(*) {$bau->joinSql()} WHERE {$whereSql}");
        $stmt->execute($bindings);
        $total = (int)$stmt->fetchColumn();
        $horses = $this->ladePferde($bau, $whereSql, $bindings, $perPage, ($page - 1) * $perPage);

        $this->respondPage(array_map([$this, 'transformV1'], $horses), $page, $perPage, $total);
    }

    /** GET /api/v1/horses/{id} */
    public function showV1(int $id): void {
        $this->requireAccess('horses', 'view');

        $horses = $this->ladePferde(
            new HorseSearchSql(true, $this->apiCan('contacts', 'view')),
            'h.id = ? AND h.deleted_at IS NULL AND h.is_published = 1',
            [$id],
            1,
            0
        );
        if ($horses === []) {
            $this->respondJson(['error' => 'not_found', 'message' => 'Kein Pferd mit dieser ID gefunden.'], 404);
        }

        $this->respondJson(['data' => $this->transformV1($horses[0]) + $this->nurEinzeln($id)]);
    }

    /**
     * Felder, die nur das einzelne Pferd trägt, wie auf seiner Seite.
     *
     * @return array{description: ?string, castration_date: ?string, registrations: array<int, string>}
     */
    private function nurEinzeln(int $id): array {
        $db = Database::getInstance();
        $stmt = $db->prepare('SELECT description, castration_date FROM horses WHERE id = ?');
        $stmt->execute([$id]);
        $zeile = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        $stmt = $db->prepare('SELECT registration_number FROM horse_registrations WHERE horse_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$id]);

        return [
            'description' => ($zeile['description'] ?? '') ?: null,
            'castration_date' => $zeile['castration_date'] ?? null,
            'registrations' => $stmt->fetchAll(\PDO::FETCH_COLUMN),
        ];
    }

    /**
     * GET /api/v1/horses/filters - Auswahllisten für die Suche.
     *
     * `q_color` vergleicht genau; ohne diese Liste müsste die App die
     * Farbbezeichnungen raten. Nur Werte veröffentlichter Pferde.
     */
    public function filtersV1(): void {
        $this->requireAccess('horses', 'view');

        $werte = [];
        foreach (['color', 'breed'] as $spalte) {
            $werte[$spalte] = Database::getInstance()->query(
                "SELECT DISTINCT {$spalte} FROM horses
                 WHERE {$spalte} IS NOT NULL AND {$spalte} != '' AND deleted_at IS NULL AND is_published = 1
                 ORDER BY {$spalte} ASC"
            )->fetchAll(\PDO::FETCH_COLUMN);
        }

        $this->respondJson(['data' => [
            'colors' => $werte['color'],
            'breeds' => $werte['breed'],
            'sexes' => HorseSearchCriteria::SEXES,
            'statuses' => HorseSearchCriteria::STATUSES,
        ]]);
    }

    /**
     * Zentrale Abfrage für beide Endpunkte - bewusst ein eigener, schlanker
     * Filtersatz statt vollständiger Parität mit den vielen Detailfiltern von
     * PublicController::catalog() (dort insb. für die interaktive
     * Katalog-Seite gedacht, hier für einen ersten, dokumentierten API-Umfang
     * - siehe docs/api.md für die unterstützten Parameter, bei Bedarf später
     * erweiterbar).
     *
     * @param array<string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    private function fetchHorses(array $params, ?int $limit = null, int $offset = 0): array {
        // Sichtbarkeit wie im öffentlichen HTML-Katalog - zusätzlich an die
        // Rechte des Schlüssels gebunden: ohne horses.view (beim Besitzer UND
        // im Scope) liefert die API nichts, und es werden ausschließlich
        // veröffentlichte Pferde (is_published) ausgegeben - unabhängig vom
        // Lebenszyklus-Status.
        if (!$this->apiCan('horses', 'view')) {
            return [];
        }

        [$whereSql, $bindings] = $this->buildFilters($params);

        return $this->ladePferde(
            new HorseSearchSql(true, $this->apiCan('contacts', 'view')),
            $whereSql,
            $bindings,
            $limit,
            $offset
        );
    }

    /**
     * Lädt die Pferde zu einer fertigen WHERE-Klausel - eine Feldliste für
     * alle Adressen, die Pferde ausgeben. `horses.view` prüft der Aufrufer.
     *
     * @param array<int, mixed> $bindings
     * @return array<int, array<string, mixed>>
     */
    private function ladePferde(HorseSearchSql $bau, string $whereSql, array $bindings, ?int $limit, int $offset): array {
        $db = Database::getInstance();

        // Pagination direkt in SQL (#125); Züchter/Besitzer aggregiert statt
        // über multiplizierende JOINs - ein Pferd mit mehreren Besitzern erzeugt
        // so genau EINEN API-Datensatz - und nur veröffentlichte Kontakte (#121).
        $limitSql = $limit !== null ? "LIMIT ? OFFSET ?" : "";

        // Denormalisierte Kopie des Stationsnamens unterdrücken, wenn die Station
        // öffentlich nicht sichtbar ist: der bs-JOIN unten ist auf is_published = 1 AND
        // deleted_at IS NULL eingeschränkt, "bs.id IS NULL" heißt dort also exakt: nicht
        // öffentlich sichtbar. Ohne das gäbe die API den Namen unveröffentlichter
        // Stationen über den Fallback station_name ?: breeding_station heraus, obwohl
        // deren Kontaktdaten korrekt ausgeblendet sind (#151/#122). Freitext ohne
        // Stations-Datensatz hat keine breeding_station_id und bleibt erhalten.
        //
        // KONTAKTLISTE (#336): Beide JOINs gehen jetzt auf `contacts` - die
        // Tabellen persons und breeding_stations sind zusammengeführt. Die
        // AUSGEGEBENE Feldmenge bleibt dabei exakt dieselbe: aus einem Kontakt
        // wird ausschließlich `name` gelesen (station_name, breeder_name,
        // owner_name).
        //
        // Der Name folgt contacts.view DES SCHLÜSSELS - beim Besitzer UND im
        // Scope, dieselbe Regel wie im Katalog (Audit N7/M18, #336). Bis
        // dahin galt er als "für jeden Kontakt öffentlich", und ein Schlüssel
        // mit dem Scope "Pferde -> Lesen" lieferte die Namen von Züchtern,
        // Besitzern und Deckstationen, die weder sein Besitzer noch sein
        // Scope lesen durfte. Ohne das Recht greift die Kontaktsperre aus
        // HorseSearchSql: Die Namen kommen als NULL an, die Feldmenge bleibt
        // gleich, und reiner Freitext einer Deckstation ohne Datensatz bleibt
        // erhalten. Die JOINs stammen deshalb aus HorseSearchSql statt aus
        // einer eigenen Kopie - im öffentlichen Modus sind es genau die, die
        // hier vorher standen, und eine Sichtbarkeitsregel mit zwei Fassungen
        // läuft irgendwann auseinander. Die übrigen Bedingungen des Bauplans
        // bleiben ungenutzt; die API behält ihren eigenen Filtersatz
        // (buildFilters() referenziert nur h.* und horse_registrations).
        //
        // Deshalb steht hier auch keine contact_public-Prüfung: Sie regelt die
        // zustellbaren Angaben (E-Mail, Telefon, Anschrift), und von denen
        // fragt diese Abfrage keine einzige ab. Wer die API später um ein
        // solches Feld erweitert, muss die Regel aus
        // docs/kontaktliste-umstellung.md mitbringen - also je Datensatz auf
        // contact_public = 1 prüfen - und darf sich nicht auf is_published
        // allein verlassen. Ein `SELECT *` auf contacts hat hier ohnehin
        // nichts verloren (Lehre aus #293).
        $stmt = $db->prepare("
            SELECT
                h.id, h.name, h.ueln, h.foreign_ueln, h.birth_year, h.birth_date, h.birth_date_precision, h.color, h.sex, h.breed, h.height_cm, h.status, h.is_deceased, h.death_year, h.image_url,
                CASE WHEN h.breeding_station_id IS NOT NULL AND bs.id IS NULL
                     THEN NULL ELSE h.breeding_station END AS breeding_station,
                bs.name AS station_name,
                h.sire_id, h.dam_id,
                sire.id AS linked_sire_id, sire.name AS linked_sire_name, sire.ueln AS linked_sire_ueln,
                h.sire_name AS unlinked_sire_name, h.sire_ueln AS unlinked_sire_ueln,
                dam.id AS linked_dam_id, dam.name AS linked_dam_name, dam.ueln AS linked_dam_ueln,
                h.dam_name AS unlinked_dam_name, h.dam_ueln AS unlinked_dam_ueln,
                hpx.breeder_name, hpx.owner_name,
                (SELECT GROUP_CONCAT(hr.registration_number ORDER BY hr.sort_order ASC, hr.id ASC SEPARATOR ' / ')
                 FROM horse_registrations hr WHERE hr.horse_id = h.id) AS registration_numbers
            {$bau->joinSql()}
            {$bau->personAggregateJoin()}
            WHERE {$whereSql}
            ORDER BY h.name ASC, h.id ASC
            {$limitSql}
        ");
        $paramIndex = 1;
        foreach ($bindings as $value) {
            $stmt->bindValue($paramIndex++, $value);
        }
        if ($limit !== null) {
            $stmt->bindValue($paramIndex++, $limit, \PDO::PARAM_INT);
            $stmt->bindValue($paramIndex, $offset, \PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Gesamtanzahl der Treffer für die Pagination-Metadaten - dieselben Filter
     * wie fetchHorses(), aber ohne die Kontakt-Aggregation (#125).
     */
    private function countHorses(array $params): int {
        if (!$this->apiCan('horses', 'view')) {
            return 0;
        }

        $db = Database::getInstance();
        [$whereSql, $bindings] = $this->buildFilters($params);

        $stmt = $db->prepare("SELECT COUNT(*) FROM horses h WHERE {$whereSql}");
        $stmt->execute($bindings);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Baut WHERE-Klausel + Parameter aus den unterstützten Query-Parametern -
     * gemeinsame Grundlage für fetchHorses() und countHorses().
     *
     * @param array<string, mixed> $params
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildFilters(array $params): array {
        $where = ["h.deleted_at IS NULL", "h.is_published = 1"];
        $bindings = [];

        // Seit #246 wird überall dort, wo ueln/foreign_ueln durchsucht wird,
        // auch die Kindtabelle horse_registrations (weitere Lebensnummern)
        // einbezogen - foreign_ueln bleibt als Kompatibilitäts-Fallback dabei.
        $search = trim((string)($params['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = "(h.name LIKE ? OR h.ueln LIKE ? OR h.foreign_ueln LIKE ? OR EXISTS (SELECT 1 FROM horse_registrations hreg WHERE hreg.horse_id = h.id AND hreg.registration_number LIKE ?))";
            array_push($bindings, $like, $like, $like, $like);
        }

        $name = trim((string)($params['name'] ?? ''));
        if ($name !== '') {
            $where[] = "h.name LIKE ?";
            $bindings[] = '%' . $name . '%';
        }

        // Exakte UELN-Übereinstimmung für show() - bewusst kein Teilstring-Match,
        // damit /api/horses/show?ueln=... nie mehrere Treffer liefern kann.
        $uelnExact = trim((string)($params['q_ueln_exact'] ?? ''));
        if ($uelnExact !== '') {
            $where[] = "(h.ueln = ? OR h.foreign_ueln = ? OR EXISTS (SELECT 1 FROM horse_registrations hreg WHERE hreg.horse_id = h.id AND hreg.registration_number = ?))";
            array_push($bindings, $uelnExact, $uelnExact, $uelnExact);
        }

        $ueln = trim((string)($params['ueln'] ?? ''));
        if ($ueln !== '') {
            $where[] = "(h.ueln LIKE ? OR h.foreign_ueln LIKE ? OR EXISTS (SELECT 1 FROM horse_registrations hreg WHERE hreg.horse_id = h.id AND hreg.registration_number LIKE ?))";
            $like = '%' . $ueln . '%';
            array_push($bindings, $like, $like, $like);
        }

        $color = trim((string)($params['color'] ?? ''));
        if ($color !== '') {
            $where[] = "h.color LIKE ?";
            $bindings[] = '%' . $color . '%';
        }

        // Zuchtstatus seit dem Split (#188) nur noch active/inactive; der frühere
        // Wert 'deceased' fällt wie jeder unbekannte Wert aus der Whitelist
        // (= kein Filter). Der Lebensstatus hat den eigenen Parameter 'deceased'.
        $status = trim((string)($params['status'] ?? ''));
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = "h.status = ?";
            $bindings[] = $status;
        }

        $deceased = trim((string)($params['deceased'] ?? ''));
        if ($deceased === '0' || $deceased === '1') {
            $where[] = "h.is_deceased = ?";
            $bindings[] = (int)$deceased;
        }

        if (!empty($params['birth_year_from'])) {
            $where[] = "h.birth_year >= ?";
            $bindings[] = (int)$params['birth_year_from'];
        }

        if (!empty($params['birth_year_to'])) {
            $where[] = "h.birth_year <= ?";
            $bindings[] = (int)$params['birth_year_to'];
        }

        return [implode(' AND ', $where), $bindings];
    }

    /**
     * Wandelt eine rohe DB-Zeile aus fetchHorses() in die öffentliche
     * API-Repräsentation um - eigene, stabile Feldbenennung statt der
     * internen SQL-Alias-Namen, damit interne Umbenennungen (z. B. der
     * Spalten) die API nicht brechen.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function transform(array $row): array {
        $sireName = $row['linked_sire_name'] ?: $row['unlinked_sire_name'];
        $damName = $row['linked_dam_name'] ?: $row['unlinked_dam_name'];

        return [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'ueln' => $row['ueln'],
            'foreign_ueln' => $row['foreign_ueln'],
            'birth_year' => $row['birth_year'] !== null ? (int)$row['birth_year'] : null,
            'birth_date' => $row['birth_date'],
            // Wie genau `birth_date` gemeint ist (#379). Ohne diese Angabe
            // reproduziert jeder Konsument denselben Fehler wie die Seite es
            // tat: 'year' heisst, dass Monat und Tag Platzhalter sind - in
            // dieser Branche der 1. Januar.
            'birth_date_precision' => $row['birth_date_precision'],
            'color' => $row['color'],
            'sex' => $row['sex'],
            'breed' => $row['breed'],
            'height_cm' => $row['height_cm'] !== null ? (int)$row['height_cm'] : null,
            'status' => $row['status'],
            'is_deceased' => (bool)$row['is_deceased'],
            'death_year' => $row['death_year'] !== null ? (int)$row['death_year'] : null,
            'image_url' => \App\Helper\MediaUrl::horseImage($row),   // #368: NICHT der rohe
                //   Speicherpfad. Der wäre eine Adresse ohne Zugriffsprüfung: Wer ihn
                //   einmal abruft, kennt den Dateinamen und kommt auch nach einer
                //   Depublikation noch an das Bild. Die Route prüft bei jedem Abruf neu.
            'breeding_station' => $row['station_name'] ?: $row['breeding_station'],
            'sire' => $sireName ? ['name' => $sireName, 'ueln' => $row['linked_sire_ueln'] ?: $row['unlinked_sire_ueln']] : null,
            'dam' => $damName ? ['name' => $damName, 'ueln' => $row['linked_dam_ueln'] ?: $row['unlinked_dam_ueln']] : null,
            'breeder' => $row['breeder_name'],
            'owner' => $row['owner_name'],
            'profile_url' => '/horse?id=' . (int)$row['id'],
        ];
    }

    /**
     * Wie transform(), Vater und Mutter zusätzlich mit ihrer `id`. Sie ist
     * null, wenn der Elternteil nur als Text hinterlegt oder nicht
     * veröffentlicht ist: Dann trifft schon der JOIN nichts. Die Adressen ohne
     * Version behalten ihre Felder.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function transformV1(array $row): array {
        $pferd = $this->transform($row);
        // Ohne Schlüssel wie im Katalog: `foreign_ueln` wird nicht mehr gepflegt
        // und gilt nur ohne eigene Zeilen in horse_registrations.
        if ($this->apiKey === null) {
            $pferd['foreign_ueln'] = $row['registration_numbers'] ?: $pferd['foreign_ueln'];
        }
        foreach (['sire', 'dam'] as $elternteil) {
            // Verknüpft, aber nicht veröffentlicht: Die Pferdeseite nennt dann
            // nichts, auch nicht den zusätzlich gespeicherten Text.
            if ($this->apiKey === null && $row["{$elternteil}_id"] !== null && $row["linked_{$elternteil}_id"] === null) {
                $pferd[$elternteil] = null;
            }
            if ($pferd[$elternteil] !== null) {
                $id = $row["linked_{$elternteil}_id"];
                $pferd[$elternteil] = ['id' => $id !== null ? (int)$id : null] + $pferd[$elternteil];
            }
        }
        return $pferd;
    }
}
