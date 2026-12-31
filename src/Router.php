<?php
// src/Router.php

namespace App;

use App\Api\Problem;

/**
 * Class Router
 *
 * Zentrale Routing-Komponente des Frameworks.
 * Verwalte HTTP-Routen (GET & POST), löst Anfragen basierend auf der URL auf
 * und bietet statische Hilfsmethoden für den CSRF-Sicherheitsschutz (Cross-Site Request Forgery).
 */
class Router {
    /**
     * Registrierte Routen der Anwendung.
     * @var array
     */
    private array $routes = [];

    /**
     * Registriert eine neue HTTP-GET Route.
     *
     * @param string $path Ziel-Pfad (z. B. '/katalog')
     * @param string|array|\Closure $callback Controller-Array [Class, 'method'] oder Callable
     * @param bool $head HEAD wie GET beantworten? Nein bei Seiten, die schon beim
     *   Aufruf etwas auslösen (Bestätigungslink, Cron): Linkprüfer in
     *   Mailprogrammen fragen mit HEAD an und würden den Link sonst einlösen.
     */
    public function get(string $path, string|array|\Closure $callback, bool $head = true): void {
        $this->addRoute('GET', $path, $callback, $head);
    }

    /**
     * Registriert eine neue HTTP-POST Route.
     *
     * @param string $path Ziel-Pfad (z. B. '/login')
     * @param string|array|\Closure $callback Controller-Array [Class, 'method'] oder Callable
     */
    public function post(string $path, string|array|\Closure $callback): void {
        $this->addRoute('POST', $path, $callback);
    }

    /**
     * Registriert eine dauerhafte GET-Weiterleitung von einem alten auf einen
     * neuen Pfad (#171). Der Query-String wird unverändert mitgenommen -
     * dispatch() verwirft ihn vor dem Routen-Match, deshalb wird er hier aus
     * $_SERVER wieder angehängt. Standard 301 (permanent): gedruckte QR-Codes
     * und exportierte PDFs mit alten URLs sollen dauerhaft weiterfunktionieren.
     *
     * @param string $from Alter Pfad (z. B. '/hengst')
     * @param string $to Neuer Pfad (z. B. '/horse')
     * @param int $statusCode HTTP-Statuscode, Standard 301
     */
    public function redirect(string $from, string $to, int $statusCode = 301): void {
        $this->get($from, function () use ($to, $statusCode): void {
            $query = (string)($_SERVER['QUERY_STRING'] ?? '');
            header('Location: ' . $to . ($query !== '' ? '?' . $query : ''), true, $statusCode);
            exit;
        });
    }

    /**
     * Fügt eine Route der internen Routen-Tabelle hinzu.
     *
     * @param string $method HTTP-Methode ('GET' oder 'POST')
     * @param string $path Relativer URL-Pfad
     * @param string|array|\Closure $callback Auszuführender Controller/Funktion
     * @param bool $head Beantwortet die Route auch HEAD (nur bei GET)?
     */
    private function addRoute(string $method, string $path, string|array|\Closure $callback, bool $head = false): void {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'callback' => $callback,
            'head' => $head
        ];
    }

    /**
     * Passt die Adresse zum Pfad der Route?
     *
     * Pfade gelten genau. Einzige Ausnahme ist der Platzhalter `{id}` für eine
     * positive ganze Zahl, die der Controller als Argument bekommt. Alles
     * andere ("abc", "0", "007") trifft nicht und endet als 404.
     *
     * @return array<int, int>|null Argumente für den Controller, null = passt nicht
     */
    private static function argumente(string $pfad, string $uri): ?array {
        if (!str_contains($pfad, '{id}')) {
            return $pfad === $uri ? [] : null;
        }
        $muster = '~^' . str_replace(preg_quote('{id}', '~'), '([1-9][0-9]{0,9})', preg_quote($pfad, '~')) . '$~D';
        return preg_match($muster, $uri, $treffer) === 1
            ? array_map('intval', array_slice($treffer, 1))
            : null;
    }

    /**
     * Verarbeitet eine eingehende HTTP-Anfrage und führt den passenden Controller aus.
     *
     * @param string $uri Eingehende URL (z. B. $_SERVER['REQUEST_URI'])
     * @param string $requestMethod HTTP-Methode (z. B. $_SERVER['REQUEST_METHOD'])
     */
    public function dispatch(string $uri, string $requestMethod): void {
        // Query-String (Parameter nach '?') abtrennen
        $uri = strtok($uri, '?');

        // Pfad normalisieren (abschließenden Slash entfernen, außer bei '/')
        if ($uri !== '/') {
            $uri = rtrim($uri, '/');
        }

        // Routen-Tabelle nach Übereinstimmung durchsuchen
        $erlaubt = [];
        foreach ($this->routes as $route) {
            $argumente = self::argumente($route['path'], (string)$uri);
            if ($argumente === null) {
                continue;
            }
            $erlaubt[$route['method']] = true;

            // HEAD ist GET ohne Inhalt (RFC 9110, 9.3.2). Den Inhalt lässt der
            // Webserver weg, der Controller läuft unverändert.
            if ($route['method'] === $requestMethod || ($requestMethod === 'HEAD' && $route['head'])) {
                $callback = $route['callback'];

                if (is_array($callback)) {
                    // Controller-Instanz erstellen und Methode aufrufen
                    $controller = new $callback[0]();
                    $method = $callback[1];
                    call_user_func_array([$controller, $method], $argumente);
                    return;
                }

                if (is_callable($callback)) {
                    call_user_func_array($callback, $argumente);
                    return;
                }
            }
        }

        // Unter /api/v1 bekommt ein Programm auch hier JSON statt einer Seite.
        if (Problem::gilt((string)$uri)) {
            if ($erlaubt !== []) {
                Problem::senden(
                    405,
                    'method_not_allowed',
                    'Diese Methode gibt es an dieser Adresse nicht.',
                    [],
                    ['Allow: ' . implode(', ', array_keys($erlaubt))]
                );
                return;
            }
            Problem::senden(404, 'unknown_address', 'Diese Adresse gibt es nicht. Alle Adressen nennt /api/openapi.');
            return;
        }

        // Falls keine passende Route gefunden wurde: 404 Fehlerseite rendern
        $publicController = new \App\Controllers\PublicController();
        $publicController->renderNotFound(\App\I18n\Translator::t('errors.404_route_not_found', ['path' => htmlspecialchars($uri)]));
    }

    /**
     * Generiert ein cryptographisch sicheres CSRF-Sicherheits-Token in der Benutzersitzung.
     *
     * @return string 64-Zeichen Hexadezimaler CSRF-Token
     */
    public static function generateCsrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Überprüft ein übergebenes Formular-Token gegen den in der Session gespeicherten CSRF-Token.
     * Verwendet hash_equals() gegen Timing-Angriffe.
     *
     * @param string|null $token Das aus $_POST übergebene Token
     * @return bool True, wenn der Token valide ist, sonst false
     */
    public static function verifyCsrfToken(?string $token): bool {
        if (!isset($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
