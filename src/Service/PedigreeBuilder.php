<?php
// src/Service/PedigreeBuilder.php

namespace App\Service;

use App\Database;

/**
 * Class PedigreeBuilder
 *
 * Baut den rekursiven Abstammungsbaum (Pedigree) eines Pferdes anhand von
 * `sire_id`/`dam_id` (Fremdschlüssel) mit Fallback auf eine UELN-/Namens-Suche
 * auf, falls kein FK gesetzt ist. Ursprünglich private Logik in
 * PublicController::horseDetail() (#56-Vorarbeit) - hierher extrahiert, damit
 * Plugins (z. B. ein Inzuchtkoeffizient-Rechner oder ein Pedigree-Export) den
 * Baum direkt mit eigener Tiefe abrufen können, ohne die öffentliche
 * Detailseite erneut zu rendern oder die Logik zu duplizieren.
 *
 * Performance (#119): Zeilen- und Eltern-Lookup-Ergebnisse werden je
 * build()-Aufruf memoisiert - bei Inzucht/Linienzucht (mehrfach auftretende
 * gemeinsame Ahnen, in dieser Domäne der Normalfall) wird jeder Ahne nur noch
 * einmal abgefragt. Auf der letzten Generation entfällt der frühere, immer
 * verworfene Freitext-Eltern-Lookup komplett (Platzhalter-Knoten jenseits von
 * $maxDepth werden seither nicht mehr erzeugt - die frühere
 * `depth = $maxDepth + 1`-Besonderheit ist damit bewusst entfallen).
 *
 * Zyklen-Schutz (#131): Bereits besuchte Pferde-IDs des aktuellen Pfades
 * werden mitgeführt - ein Zyklus in Altdaten (Pferd ist sein eigener
 * Vorfahre) bricht den betroffenen Ast sauber ab, statt das Pferd erneut im
 * eigenen Stammbaum zu zeigen.
 */
class PedigreeBuilder {

    /** @var array<string, array|false> Request-lokaler Cache der Pferde-Zeilen (false = nicht gefunden). */
    private static array $rowCache = [];

    /** @var array<string, int|null> Request-lokaler Cache der Freitext-Eltern-Lookups. */
    private static array $parentLookupCache = [];

    /**
     * Baut den Abstammungsbaum für ein Pferd bis zur angegebenen Tiefe.
     *
     * @param int|null $horseId ID des Wurzel-Pferdes (Proband)
     * @param int $maxDepth Maximale Generationstiefe (1 = nur das Pferd selbst)
     * @param bool $publishedOnly Wenn true, werden ausschließlich veröffentlichte
     *   Pferde (is_published = 1) als Ahnen aufgelöst. Ein unveröffentlichter,
     *   verknüpfter Vorfahre erscheint dann gar nicht (leerer Ast); ein nur per
     *   Freitext (sire_name/dam_name) hinterlegter Vorfahre bleibt als
     *   Platzhalter aus genau diesem Freitext sichtbar - ohne Profil-Link,
     *   ohne DB-Felder des unveröffentlichten Pferdes und ohne weitere Rekursion.
     *   ZWINGEND für jede öffentliche Ausgabe/Berechnung (Katalog, Detailseite,
     *   API, Inzuchtkoeffizient etc.), damit aus unveröffentlichten Daten nichts
     *   hergeleitet werden kann. Der Backend-Standard (false) liefert den vollen Baum.
     * @param bool $nameUnpublished Nur zusammen mit $publishedOnly wirksam: Ein
     *   verknüpfter, unveröffentlichter Vorfahre erscheint als Platzhalter mit
     *   Name und Lebensnummer (`id` = null, kein Link, kein Jahrgang, keine
     *   Farbe), und der Ast läuft hinter ihm weiter. NUR für die Anzeige des
     *   Stammbaums und nur, wenn der Betreiber es eingeschaltet hat
     *   (`pedigree_name_unpublished`). Addons und Berechnungen bekommen den Baum
     *   ohne diese Option. Das Pferd selbst (Wurzel) und gelöschte Pferde
     *   bleiben in jedem Fall verborgen.
     * @return array|null Verschachtelte Knotenstruktur mit `id`, `name`, `ueln`,
     *   `birth_year`, `color`, `depth`, `is_placeholder`, `sire`, `dam` - oder
     *   `null`, wenn `$horseId` leer ist oder kein passendes Pferd existiert.
     */
    public static function build(?int $horseId, int $maxDepth = 4, bool $publishedOnly = false, bool $nameUnpublished = false): ?array {
        return self::buildRecursive($horseId, 1, $maxDepth, $publishedOnly, [], $publishedOnly && $nameUnpublished);
    }

    /**
     * Verwirft die Memoisierung. Für Tests und für Aufrufer, die innerhalb
     * EINES Requests bewusst gegen einen geänderten Datenbestand bauen
     * (Import, Migration).
     *
     * WARUM DAS FRÜHER build() SELBST TAT: Der Cache wurde bei jedem
     * Top-Level-Aufruf geleert, damit "zwischen Requests/Tests keine
     * veralteten Daten hängen bleiben". Zwischen Requests kann er das gar
     * nicht - statische Eigenschaften leben nur für die Dauer eines Requests.
     * Innerhalb eines Requests hat das Leeren dagegen echte Kosten: Die
     * öffentliche Detailseite baut den Stammbaum, und Addons wie
     * inzuchtkoeffizient oder genealogie-vergleich bauen im selben Request
     * weitere Bäume über weitgehend dieselben Vorfahren - jeder Aufruf begann
     * bei null und stellte dieselben Einzelabfragen erneut.
     *
     * Für Tests, die den Bestand zwischen zwei Aufrufen ändern, gibt es jetzt
     * diese ausdrückliche Methode. Das ist die richtige Reihenfolge: Der
     * Normalfall zahlt nicht für den Sonderfall.
     */
    public static function resetCache(): void {
        self::$rowCache = [];
        self::$parentLookupCache = [];
    }

    /**
     * @param array<int, true> $visited Pferde-IDs des aktuellen Rekursionspfades (Zyklen-Schutz, #131)
     */
    private static function buildRecursive(?int $horseId, int $currentDepth, int $maxDepth, bool $publishedOnly, array $visited, bool $nameUnpublished = false): ?array {
        if (!$horseId || $currentDepth > $maxDepth) {
            return null;
        }

        // Zyklus in Altdaten (z. B. Pferd als eigener Vater): Ast sauber abbrechen,
        // statt das Pferd als seinen eigenen Vorfahren anzuzeigen.
        if (isset($visited[$horseId])) {
            return null;
        }
        $visited[$horseId] = true;

        $db = Database::getInstance();
        $horse = self::fetchHorseRow($db, (int)$horseId, $publishedOnly);

        // Unveröffentlichter Vorfahre mit eingeschalteter Option: nur Name und
        // Lebensnummer übernehmen. Die Wurzel (Tiefe 1) bleibt ausgenommen.
        $nurName = false;
        if (!$horse && $nameUnpublished && $currentDepth > 1) {
            $horse = self::fetchHorseRow($db, (int)$horseId, false);
            $nurName = $horse !== null;
        }

        if (!$horse) {
            return null;
        }

        $horse['depth'] = $currentDepth;

        // Sire resolution (FK or UELN/Foreign UELN/Name lookup fallback)
        if ($horse['sire_id']) {
            $horse['sire'] = self::buildRecursive((int)$horse['sire_id'], $currentDepth + 1, $maxDepth, $publishedOnly, $visited, $nameUnpublished);
        } else if ((!empty($horse['sire_name']) || !empty($horse['sire_ueln'])) && $currentDepth < $maxDepth) {
            // $currentDepth < $maxDepth: Auf der letzten Generation wäre jeder
            // Lookup verschwendet, weil das Ergebnis ohnehin verworfen würde (#119).
            $parentSireId = self::findParentByUelnOrName($db, $horse['sire_ueln'], $horse['sire_name'], $publishedOnly);
            if ($parentSireId && !isset($visited[$parentSireId])) {
                $horse['sire'] = self::buildRecursive($parentSireId, $currentDepth + 1, $maxDepth, $publishedOnly, $visited, $nameUnpublished);
            } else {
                $horse['sire'] = [
                    'id' => null,
                    'name' => $horse['sire_name'] ?: \App\I18n\Translator::t('horse.unknown_sire'),
                    'ueln' => $horse['sire_ueln'],
                    'depth' => $currentDepth + 1,
                    'is_placeholder' => true,
                    'sire' => null,
                    'dam' => null
                ];
            }
        } else {
            $horse['sire'] = null;
        }

        // Dam resolution (FK or UELN/Foreign UELN/Name lookup fallback)
        if ($horse['dam_id']) {
            $horse['dam'] = self::buildRecursive((int)$horse['dam_id'], $currentDepth + 1, $maxDepth, $publishedOnly, $visited, $nameUnpublished);
        } else if ((!empty($horse['dam_name']) || !empty($horse['dam_ueln'])) && $currentDepth < $maxDepth) {
            $parentDamId = self::findParentByUelnOrName($db, $horse['dam_ueln'], $horse['dam_name'], $publishedOnly);
            if ($parentDamId && !isset($visited[$parentDamId])) {
                $horse['dam'] = self::buildRecursive($parentDamId, $currentDepth + 1, $maxDepth, $publishedOnly, $visited, $nameUnpublished);
            } else {
                $horse['dam'] = [
                    'id' => null,
                    'name' => $horse['dam_name'] ?: \App\I18n\Translator::t('horse.unknown_dam'),
                    'ueln' => $horse['dam_ueln'],
                    'depth' => $currentDepth + 1,
                    'is_placeholder' => true,
                    'sire' => null,
                    'dam' => null
                ];
            }
        } else {
            $horse['dam'] = null;
        }

        if ($nurName) {
            return [
                'id' => null,
                'name' => $horse['name'],
                'ueln' => $horse['ueln'],
                'depth' => $currentDepth,
                'is_placeholder' => true,
                'sire' => $horse['sire'],
                'dam' => $horse['dam'],
            ];
        }

        return $horse;
    }

    /**
     * Lädt die Basiszeile eines Pferdes, memoisiert je build()-Aufruf (#119) -
     * bei Linienzucht wird derselbe gemeinsame Ahne so nur einmal abgefragt.
     *
     * @return array|null
     */
    private static function fetchHorseRow(\PDO $db, int $horseId, bool $publishedOnly): ?array {
        $cacheKey = $horseId . ':' . (int)$publishedOnly;
        if (array_key_exists($cacheKey, self::$rowCache)) {
            $cached = self::$rowCache[$cacheKey];
            return $cached === false ? null : $cached;
        }

        $publishedFilter = $publishedOnly ? " AND is_published = 1" : "";
        $stmt = $db->prepare("SELECT id, name, ueln, birth_year, color, sire_id, sire_name, sire_ueln, dam_id, dam_name, dam_ueln FROM horses WHERE id = ? AND deleted_at IS NULL{$publishedFilter}");
        $stmt->execute([$horseId]);
        $horse = $stmt->fetch();

        self::$rowCache[$cacheKey] = $horse === false ? false : $horse;
        return $horse === false ? null : $horse;
    }

    /**
     * Searches for a matching parent horse by primary UELN, foreign UELN or Name if FK is NULL.
     *
     * Admin- und publishedOnly-Modus lösen DASSELBE Pferd auf (Audit N73); der
     * Veröffentlichungsstatus entscheidet erst danach, ob verlinkt wird oder der
     * Aufrufer den Freitext-Platzhalter zeigt. Früher filterte publishedOnly schon
     * in der Suche: War das Pferd mit der hinterlegten UELN unveröffentlicht, fiel
     * die Suche auf den NAMEN zurück und setzte einen gleichnamigen, aber anderen
     * Hengst samt dessen Ahnen in den öffentlichen Baum. Gleichnamige Pferde sind
     * real und nicht selten (siehe HorseSearchController::beschriftung).
     *
     * Regeln:
     *  1. UELN (ueln, foreign_ueln, horse_registrations) hat Vorrang. Bei mehreren
     *     Treffern gilt die kleinste ID (ORDER BY id) - dieselbe Regel wie
     *     rememberSmallestId im Spiegel AncestorTreeBuilder (Addon
     *     anpaarungs-empfehlung). Ein Treffer beendet die Suche immer, auch wenn er
     *     im publishedOnly-Modus unveröffentlicht ist (dann Platzhalter).
     *  2. Der Name greift nur ohne UELN-Treffer. Ist eine UELN hinterlegt, zählen
     *     nur Kandidaten OHNE eigene UELN - ein Namensvetter mit anderer UELN
     *     widerspricht der Angabe.
     *  3. Ein mehrdeutiger Name (mehr als ein Kandidat) wird nicht aufs
     *     Geratewohl aufgelöst: Platzhalter.
     *
     * Der Platzhalter enthält nur sire_name/dam_name und die UELN des Kindes, die
     * ohnehin öffentlich sind (kein Datenleck). Das SQL bleibt bewusst portabel
     * (kein FIELD()/IF()), weil der Gleichlauftest im Addons-Repo den echten
     * PedigreeBuilder gegen eine SQLite-Attrappe laufen lässt.
     * Ergebnisse werden je build()-Aufruf memoisiert (#119).
     */
    private static function findParentByUelnOrName(\PDO $db, ?string $ueln, ?string $name, bool $publishedOnly = false): ?int {
        $cleanUeln = trim($ueln ?? '');
        $cleanName = trim($name ?? '');
        $cacheKey = $cleanUeln . "\0" . $cleanName . "\0" . (int)$publishedOnly;
        if (array_key_exists($cacheKey, self::$parentLookupCache)) {
            return self::$parentLookupCache[$cacheKey];
        }

        $sichtbar = static fn(array $row): ?int =>
            (!$publishedOnly || (int)$row['is_published'] === 1) ? (int)$row['id'] : null;

        if ($cleanUeln !== '') {
            // Seit #246 zählt auch eine weitere Lebensnummer (horse_registrations)
            // als Treffer; foreign_ueln bleibt als Kompatibilitäts-Fallback dabei.
            $stmt = $db->prepare("SELECT id, is_published FROM horses WHERE deleted_at IS NULL AND (ueln = ? OR foreign_ueln = ? OR id IN (SELECT horse_id FROM horse_registrations WHERE registration_number = ?)) ORDER BY id ASC LIMIT 1");
            $stmt->execute([$cleanUeln, $cleanUeln, $cleanUeln]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                // Die UELN bezeichnet das Pferd eindeutig: kein Namens-Fallback,
                // auch wenn der Treffer nicht angezeigt werden darf.
                return self::$parentLookupCache[$cacheKey] = $sichtbar($row);
            }
        }

        $result = null;
        if ($cleanName !== '') {
            // Kein LOWER(): die Spalte ist utf8mb4_unicode_ci und damit ohnehin
            // case-insensitiv - LOWER() würde nur jede Index-Nutzung verhindern (#119).
            // Festes Literal, kein Anfragewert im SQL.
            $uelnGuard = $cleanUeln !== '' ? " AND (ueln IS NULL OR ueln = '')" : "";
            $stmt = $db->prepare("SELECT id, is_published FROM horses WHERE deleted_at IS NULL AND name = ?{$uelnGuard} ORDER BY id ASC LIMIT 2");
            $stmt->execute([$cleanName]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) === 1) {
                $result = $sichtbar($rows[0]);
            }
        }

        self::$parentLookupCache[$cacheKey] = $result;
        return $result;
    }
}
