<?php
// src/Controllers/JsonApiController.php

namespace App\Controllers;

use App\Api\GuestLimit;
use App\Api\Problem;
use App\Database;
use App\Permission\GroupMembership;
use App\Security\ApiKey;

/**
 * Gemeinsame Grundlage aller JSON-Endpunkte.
 *
 * Herausgezogen, als mit `/api/stats` (#270) ein zweiter solcher Endpunkt
 * dazukam: Authentifizierung, Rechteprüfung und Antwortform sind bei einer
 * API keine Nebensache, die man je Controller nachbaut. Läge das Lesen des
 * Bearer-Headers an zwei Stellen, würde eine Härtung irgendwann nur an einer
 * davon ankommen - genau die Fehlerklasse, gegen die die Lehre
 * "eine-regel-eine-stelle" existiert.
 *
 * Die Regeln selbst sind unverändert die von `/api/horses` (#47, #114):
 *
 * - Schlüssel ausschließlich über `Authorization: Bearer ...`, bewusst kein
 *   `?api_key=`-Fallback - Query-Parameter landen in Server-Logs, Referrern
 *   und Browser-History.
 * - Identische 401-Antwort für "kein Header" und "ungültiger/widerrufener
 *   Schlüssel", damit die API kein Orakel dafür wird, welche Schlüsselwerte
 *   existieren.
 * - Ein Schlüssel darf höchstens das, was sein Besitzer aktuell selbst darf
 *   (live geprüfte Schnittmenge aus Gruppenrechten und Scope, siehe
 *   ApiKey::permits()).
 * - Ohne Schlüssel gibt es unter /api/v1 das, was die Website Besuchern ohne
 *   Anmeldung zeigt (#168): Es gelten die Rechte der Gast-Gruppe, siehe
 *   requireAccess(). Alles andere verlangt mit requireApiKey() einen Schlüssel.
 */
abstract class JsonApiController extends BaseController {

    /**
     * Der authentifizierte Schlüssel des aktuellen Requests.
     *
     * @var array{id: int, user_id: int, scope: array<int, string>|null}|null
     */
    protected ?array $apiKey = null;

    /** Anfrage ohne Schlüssel, es gelten die Rechte der Gast-Gruppe. */
    private bool $alsGast = false;

    /**
     * /api/v1: verlangt ein Recht, vom Schlüssel oder - ohne Schlüssel - von
     * der Gast-Gruppe. Nur für Adressen, deren Inhalt auch die Website ohne
     * Anmeldung zeigt.
     *
     * Ein mitgeschickter, aber ungültiger Schlüssel bleibt ein 401: Fiele die
     * Antwort still auf die Gastsicht zurück, merkte niemand, dass der
     * Schlüssel abgelaufen ist.
     */
    protected function requireAccess(string $module, string $action): void {
        if (self::authorizationHeader() !== '') {
            $this->requireApiKey();
        } else {
            $this->alsGast = true;
            $warten = GuestLimit::zaehlen();
            if ($warten > 0) {
                header('Retry-After: ' . $warten);
                $this->respondJson([
                    'error' => 'too_many_requests',
                    'message' => 'Ohne Schlüssel sind höchstens ' . GuestLimit::GRENZE . ' Abrufe je Minute möglich. In '
                        . $warten . ' Sekunden erneut versuchen oder einen Schlüssel verwenden.',
                ], 429);
            }
        }
        $this->requirePermission($module, $action);
    }

    /**
     * Erzwingt einen gültigen API-Schlüssel. Bricht den Request andernfalls mit
     * 401 ab - bewusst mit identischer Antwort für "kein Header" und
     * "ungültiger/widerrufener Schlüssel", damit die API kein Orakel dafür
     * wird, welche Schlüsselwerte existieren.
     */
    protected function requireApiKey(): void {
        $token = self::readBearerToken();

        if ($token !== null) {
            $key = ApiKey::authenticate($token);
            if ($key !== null) {
                $this->apiKey = $key;

                // Hinweis an die Gegenstelle, solange der Schluessel noch
                // gilt, aber bald ablaeuft (#340). Ein Zugang, der ohne
                // Vorwarnung stehenbleibt, faellt erst auf, wenn schon etwas
                // kaputt ist - und dann sucht jemand den Fehler an der
                // falschen Stelle.
                $restTage = ApiKey::daysUntilExpiry($key);
                if ($restTage !== null && $restTage <= ApiKey::EXPIRY_WARNING_DAYS) {
                    header('X-Api-Key-Expires-At: ' . $key['expires_at']);
                    header('X-Api-Key-Expires-In-Days: ' . $restTage);
                    header(sprintf(
                        'Warning: 299 - "API-Schluessel laeuft in %d Tag(en) ab (%s). Bitte unter /api-keys einen neuen ausstellen."',
                        $restTage,
                        $key['expires_at']
                    ));
                }
                return;
            }
        }

        header('WWW-Authenticate: Bearer realm="api"');
        $this->respondJson([
            'error' => 'unauthorized',
            'message' => 'Gültiger API-Schlüssel erforderlich: Header "Authorization: Bearer <Schlüssel>". Schlüssel werden unter /api-keys verwaltet.',
        ], 401);
    }

    /**
     * Liest den Authorization-Header. getallheaders() steht
     * je nach SAPI nicht zur Verfügung, deshalb zusätzlich der von PHP/Apache
     * gefüllte $_SERVER-Weg (HTTP_AUTHORIZATION bzw. das von manchen
     * Konfigurationen genutzte REDIRECT_HTTP_AUTHORIZATION).
     */
    private static function authorizationHeader(): string {
        $header = '';

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = (string)$value;
                    break;
                }
            }
        }

        if ($header === '') {
            $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        }

        return $header;
    }

    /** Der Schlüssel aus dem Header, null ohne brauchbaren Bearer-Wert. */
    protected static function readBearerToken(): ?string {
        return preg_match('/^\s*Bearer\s+(\S+)\s*$/i', self::authorizationHeader(), $matches) ? $matches[1] : null;
    }

    /**
     * Effektive Rechteprüfung für den authentifizierten Schlüssel: Scope UND
     * aktuelle Rechte des Besitzers müssen die Aktion erlauben. Ersetzt in
     * diesen Controllern bewusst BaseController::hasPermission() - dort hängt
     * die Prüfung an der Session, die es bei einem API-Zugriff nicht gibt.
     *
     * Ohne Schlüssel zählt die Gast-Gruppe, wie auf der Website.
     */
    protected function apiCan(string $module, string $action): bool {
        if ($this->alsGast) {
            return GroupMembership::guestHasPermission($module, $action);
        }
        return $this->apiKey !== null && ApiKey::permits($this->apiKey, $module, $action);
    }

    /** Wie apiCan(), aber "alle meine Rechte" genügt nicht, und Gäste nie - siehe ApiKey::permitsExplicitly(). */
    protected function apiCanExplicitly(string $module, string $action): bool {
        return $this->apiKey !== null && ApiKey::permitsExplicitly($this->apiKey, $module, $action);
    }

    /**
     * /api/v1: verlangt ein Recht des Schlüssels, sonst 403. Ohne Schlüssel
     * ist die Absage ein 401 mit eigener Kennung: Dann kann eine App sagen,
     * dass der Betreiber diesen Bereich nur angemeldeten Benutzern zeigt.
     *
     * Vor jedem Blick in die Datenbank aufrufen: Dann ist die Absage immer
     * dieselbe und verrät nicht, ob es den Datensatz gibt.
     */
    protected function requirePermission(string $module, string $action): void {
        if (!$this->apiCan($module, $action)) {
            if ($this->alsGast) {
                header('WWW-Authenticate: Bearer realm="api"');
                $this->respondJson([
                    'error' => 'guest_access_off',
                    'message' => 'Diesen Bereich zeigt der Betreiber Besuchern ohne Anmeldung nicht. Mit einem Schlüssel, der das Recht "'
                        . $module . '.' . $action . '" hat, ist er erreichbar.',
                ], 401);
            }
            $this->respondJson([
                'error' => 'forbidden',
                'message' => 'Dem Schlüssel fehlt das Recht "' . $module . '.' . $action . '".',
            ], 403);
        }
    }

    /**
     * requireAccess() für Adressen von Addons: Der Kern
     * ruft das auf, bevor die Methode des Addons läuft (App\Api\AddonApi).
     */
    final public function authorize(string $module, string $action): void {
        $this->requireAccess($module, $action);
    }

    /**
     * /api/v1: verlangt ein veröffentlichtes Pferd, sonst 404. Unveröffentlicht
     * und unbekannt ergeben dieselbe Antwort, damit sie nicht verrät, welche
     * Kennungen vergeben sind. Die Rechte vorher prüfen.
     */
    protected function requirePublishedHorse(int $id): void {
        $stmt = Database::getInstance()->prepare(
            'SELECT 1 FROM horses WHERE id = ? AND deleted_at IS NULL AND is_published = 1'
        );
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) {
            $this->respondJson(['error' => 'not_found', 'message' => 'Kein Pferd mit dieser ID gefunden.'], 404);
        }
    }

    /**
     * /api/v1: prüft die genannten Angaben und antwortet bei der ersten
     * unbrauchbaren mit 400. Ein Tippfehler im Filter soll auffallen, statt
     * eine ungefilterte Liste zu liefern. Leere Werte gelten als "kein Filter".
     *
     * Unbekannte Namen bleiben unbeanstandet - Addons lesen eigene Filter.
     *
     * @param array<string, string|array<int, string>> $regeln Name => 'text',
     *        'zahl' (ab 1), 'datum' (JJJJ-MM-TT) oder die Liste erlaubter Werte
     */
    protected function checkQuery(array $regeln): void {
        foreach ($regeln as $name => $regel) {
            $wert = $_GET[$name] ?? '';
            if ($wert === '') {
                continue;
            }
            if (!is_string($wert) || !mb_check_encoding($wert, 'UTF-8')) {
                $this->rejectParameter($name, 'muss ein einzelner Text in UTF-8 sein');
            }
            if (is_array($regel)) {
                if (!in_array($wert, $regel, true)) {
                    $this->rejectParameter($name, 'muss einer dieser Werte sein: ' . implode(', ', $regel));
                }
                continue;
            }
            if ($regel === 'zahl' && preg_match('/^[1-9][0-9]{0,5}$/D', $wert) !== 1) {
                $this->rejectParameter($name, 'muss eine ganze Zahl ab 1 sein');
            }
            if ($regel === 'datum') {
                $tag = \DateTimeImmutable::createFromFormat('!Y-m-d', $wert);
                if ($tag === false || $tag->format('Y-m-d') !== $wert) {
                    $this->rejectParameter($name, 'muss ein Datum JJJJ-MM-TT sein');
                }
            }
        }
    }

    private function rejectParameter(string $name, string $grund): never {
        $this->respondJson([
            'error' => 'invalid_parameter',
            'message' => 'Parameter "' . $name . '" ' . $grund . '.',
            'parameter' => $name,
        ], 400);
        exit;
    }

    /** /api/v1: Einträge je Seite höchstens und ohne Angabe. */
    private const MAX_PER_PAGE = 100;
    private const MAX_PER_PAGE_GAST = 50;
    private const DEFAULT_PER_PAGE = 50;

    /**
     * /api/v1: Seite und Seitengröße, 1 bis 100 Einträge, ohne Schlüssel bis 50.
     *
     * @return array{0: int, 1: int}
     */
    protected function readPage(): array {
        $this->checkQuery(['page' => 'zahl', 'per_page' => 'zahl']);
        $perPage = (int)(($_GET['per_page'] ?? '') ?: self::DEFAULT_PER_PAGE);
        $hoechstens = $this->alsGast ? self::MAX_PER_PAGE_GAST : self::MAX_PER_PAGE;
        if ($perPage > $hoechstens) {
            $this->rejectParameter('per_page', 'darf ' . ($this->alsGast ? 'ohne Schlüssel ' : '') . 'höchstens ' . $hoechstens . ' sein');
        }
        return [(int)(($_GET['page'] ?? '') ?: 1), $perPage];
    }

    /**
     * /api/v1: eine Seite einer Liste. Hinter der letzten Seite ist `data`
     * leer - anders als bei /api/horses kommt die letzte Seite nicht noch
     * einmal, sonst zeigte endloses Blättern Einträge doppelt.
     *
     * @param array<int, array<string, mixed>> $data
     */
    protected function respondPage(array $data, int $page, int $perPage, int $total): void {
        $this->respondJson([
            'data' => $data,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int)ceil($total / $perPage),
                'total' => $total,
            ],
        ]);
    }

    /**
     * Einheitliche JSON-Antwort.
     *
     * Bewusst OHNE `Access-Control-Allow-Origin: *`: Seit die API einen
     * Schlüssel verlangt, wäre ein Wildcard-CORS-Header eine Einladung, den
     * Schlüssel in Browser-JavaScript einzubetten - dort ist er für jeden
     * Besucher auslesbar. Serverseitige Aufrufe (der vorgesehene Weg für
     * Drittsysteme) unterliegen keiner Same-Origin-Policy und sind davon nicht
     * betroffen. Wer die API wirklich aus dem Browser heraus nutzen will,
     * sollte sie hinter einem eigenen Backend-Proxy kapseln, statt den
     * Schlüssel auszuliefern.
     *
     * `Cache-Control: no-store` verhindert, dass rechtegebundene Antworten in
     * gemeinsam genutzten Caches (Proxys) landen und dort von jemandem gelesen
     * werden, dessen Schlüssel weniger darf.
     *
     * Ohne Schlüssel geht stattdessen ein ETag mit: Hat sich nichts geändert,
     * kommt auf `If-None-Match` ein leeres 304. Speichern darf das nur das
     * Programm selbst (`private`), und es muss jedes Mal nachfragen
     * (`no-cache`) - sonst zeigte eine App ein Pferd weiter, das nicht mehr
     * veröffentlicht ist.
     *
     * @param array<string, mixed> $payload
     */
    protected function respondJson(array $payload, int $statusCode = 200): void {
        if ($statusCode >= 400 && Problem::gilt()) {
            // Die Controller kennen nur eine Schreibweise für Fehler; unter
            // /api/v1 geht sie als RFC 9457 hinaus.
            Problem::senden(
                $statusCode,
                (string)$payload['error'],
                (string)$payload['message'],
                array_diff_key($payload, ['error' => 0, 'message' => 0])
            );
            exit;
        }

        $text = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        header('Cache-Control: no-store');
        if ($this->alsGast && $statusCode === 200) {
            $kennung = substr(hash('sha256', $text), 0, 32);
            header('Cache-Control: private, no-cache');
            header('Vary: Authorization');
            header('ETag: "' . $kennung . '"');
            // Teilstring statt Gleichheit: Webserver, die komprimieren, hängen
            // etwas an (`W/"…"`, `"…-gzip"`), und es dürfen mehrere kommen.
            if (str_contains((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $kennung)) {
                http_response_code(304);
                exit;
            }
        }

        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo $text;
        exit;
    }
}
