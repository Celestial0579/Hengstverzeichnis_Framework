<?php
// src/Controllers/ApiContactController.php

namespace App\Controllers;

use App\Database;
use App\Helper\ExternalUrl;

/**
 * Kontakte für Drittprogramme.
 *
 * Es gelten die Grenzen der öffentlichen Kontaktseite
 * (PublicController::contactDetail()): nur veröffentlichte Kontakte, und
 * jede Spalte steht ausdrücklich da - nie `SELECT *` auf `contacts` (Lehre
 * aus #293).
 */
class ApiContactController extends JsonApiController {

    /** Spalten, die für jeden veröffentlichten Kontakt öffentlich sind. */
    private const OEFFENTLICH = 'id, name, city, state, country, website, is_breeder';

    /**
     * GET /api/v1/contacts - Liste, optional gefiltert.
     *
     * Trägt nie E-Mail, Telefon oder Anschrift, auch nicht bei freigegebenen
     * Kontakten: Die gibt es nur einzeln. Die Suche greift aus demselben
     * Grund nur auf Name und Ort - sonst ließe sich über die Trefferzahl
     * herausfinden, zu wem eine Telefonnummer gehört.
     *
     * Immer mit Schlüssel: Eine Liste aller Kontakte zeigt auch die Website
     * niemandem ohne Anmeldung, dort führt der Weg über das Pferd.
     */
    public function index(): void {
        $this->requireApiKey();
        $this->requirePermission('contacts', 'view');
        $this->checkQuery(['search' => 'text', 'is_breeder' => ['0', '1']]);
        [$page, $perPage] = $this->readPage();

        $where = 'deleted_at IS NULL AND is_published = 1';
        $werte = [];

        $suche = trim((string)($_GET['search'] ?? ''));
        if ($suche !== '') {
            $where .= ' AND (name LIKE ? OR city LIKE ?)';
            array_push($werte, "%{$suche}%", "%{$suche}%");
        }
        if (($_GET['is_breeder'] ?? '') !== '') {
            $where .= ' AND is_breeder = ?';
            $werte[] = (int)$_GET['is_breeder'];
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT COUNT(*) FROM contacts WHERE {$where}");
        $stmt->execute($werte);
        $total = (int)$stmt->fetchColumn();

        $stmt = $db->prepare(
            'SELECT ' . self::OEFFENTLICH . " FROM contacts WHERE {$where} ORDER BY name ASC, id ASC LIMIT ? OFFSET ?"
        );
        foreach ($werte as $i => $wert) {
            $stmt->bindValue($i + 1, $wert);
        }
        $stmt->bindValue(count($werte) + 1, $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(count($werte) + 2, ($page - 1) * $perPage, \PDO::PARAM_INT);
        $stmt->execute();

        $this->respondPage(array_map([$this, 'transform'], $stmt->fetchAll()), $page, $perPage, $total);
    }

    /** Wie auf der öffentlichen Kontaktseite (#372). */
    private const MAX_PFERDE = 200;

    /**
     * GET /api/v1/contacts/{id} - ein Kontakt mit seinen Pferden.
     *
     * E-Mail, Telefon, Anschrift und Ansprechpartner
     * (ContactController::RELEASE_GATED_FIELDS) gibt es nur, wenn
     *
     * - der Kontakt der Veröffentlichung zugestimmt hat (contact_public), oder
     * - der Schlüssel `contacts.internal` ausdrücklich trägt.
     *
     * Die interne Notiz (contact_info) gibt die API niemandem.
     */
    public function show(int $id): void {
        $this->requireAccess('contacts', 'view');

        $kontakt = $this->ladeKontakt($id);
        if ($kontakt === null) {
            $this->respondJson(['error' => 'not_found', 'message' => 'Kein Kontakt mit dieser ID gefunden.'], 404);
        }

        [$pferde, $gekuerzt] = $this->apiCan('horses', 'view') ? $this->ladePferde($id) : [null, false];

        $this->respondJson(['data' => $this->transform($kontakt) + [
            'contact_public' => (bool)$kontakt['contact_public'],
            'contact_details' => $kontakt['details'],
            'horses' => $pferde,
            'horses_truncated' => $gekuerzt,
        ]]);
    }

    /**
     * Zwei Abfragen wie auf der Kontaktseite: erst die Freigabe, dann nur die
     * Spalten, die herausgegeben werden dürfen. Was nicht gelesen wird, kann
     * auch nicht versehentlich in der Antwort landen.
     *
     * @return array<string, mixed>|null
     */
    private function ladeKontakt(int $id): ?array {
        $db = Database::getInstance();
        $bedingung = 'FROM contacts WHERE id = ? AND deleted_at IS NULL AND is_published = 1';

        $stmt = $db->prepare('SELECT ' . self::OEFFENTLICH . ", contact_public {$bedingung}");
        $stmt->execute([$id]);
        $kontakt = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($kontakt === false) {
            return null;
        }

        $kontakt['details'] = null;
        if ($kontakt['contact_public'] || $this->apiCanExplicitly('contacts', 'internal')) {
            $stmt = $db->prepare('SELECT ' . implode(', ', ContactController::RELEASE_GATED_FIELDS) . " {$bedingung}");
            $stmt->execute([$id]);
            $details = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            // Wie auf der Kontaktseite: Die alte Freitext-Anschrift gilt nur,
            // solange die Einzelfelder leer sind. Sonst wäre sie womöglich überholt.
            if ($details !== null && !$this->apiCanExplicitly('contacts', 'internal')
                && trim($details['street'] . $details['house_number'] . $details['postal_code']) !== '') {
                $details['address'] = null;
            }
            $kontakt['details'] = $details;
        }

        return $kontakt;
    }

    /**
     * Veröffentlichte Pferde des Kontakts, je Rolle eine Zeile. `station`
     * umfasst wie auf der Kontaktseite die aktuelle Deckstation und frühere
     * aus den Zuordnungen.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool} Pferde, gekürzt?
     */
    private function ladePferde(int $id): array {
        // UNION statt OR, damit jeder Zweig seinen Index nutzt (#372).
        $stmt = Database::getInstance()->prepare("
            SELECT z.role, h.id, h.name, h.ueln, h.birth_year, h.color
            FROM (
                SELECT 'breeder' AS role, horse_id FROM horse_persons WHERE contact_id = ? AND role = 'breeder'
                UNION
                SELECT 'owner', horse_id FROM horse_persons WHERE contact_id = ? AND role = 'owner'
                UNION
                SELECT 'keeper', horse_id FROM horse_persons WHERE contact_id = ? AND role = 'keeper'
                UNION
                SELECT 'station', id FROM horses WHERE breeding_station_id = ?
                UNION
                SELECT 'station', horse_id FROM horse_persons WHERE station_contact_id = ?
            ) z
            JOIN horses h ON h.id = z.horse_id AND h.deleted_at IS NULL AND h.is_published = 1
            ORDER BY z.role ASC, h.name ASC, h.id ASC
            LIMIT " . (self::MAX_PFERDE + 1));
        $stmt->execute([$id, $id, $id, $id, $id]);
        $zeilen = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $pferde = array_map(static fn(array $zeile): array => [
            'role' => $zeile['role'],
            'id' => (int)$zeile['id'],
            'name' => $zeile['name'],
            'ueln' => $zeile['ueln'],
            'birth_year' => $zeile['birth_year'] !== null ? (int)$zeile['birth_year'] : null,
            'color' => $zeile['color'],
            'profile_url' => '/horse?id=' . (int)$zeile['id'],
        ], array_slice($zeilen, 0, self::MAX_PFERDE));

        return [$pferde, count($zeilen) > self::MAX_PFERDE];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function transform(array $row): array {
        return [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'city' => $row['city'],
            'state' => $row['state'],
            'country' => $row['country'],
            'website' => ExternalUrl::hrefOrNull($row['website']),
            'is_breeder' => (bool)$row['is_breeder'],
            'profile_url' => '/kontakt?id=' . (int)$row['id'],
        ];
    }
}
