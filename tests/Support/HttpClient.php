<?php
// tests/Support/HttpClient.php

namespace Tests\Support;

/**
 * Minimaler curl-basierter HTTP-Client für die Funktionstests (tests/Functional/).
 * Kein WebDriver/Headless-Browser nötig, da die App serverseitig gerendertes PHP
 * ohne clientseitige JS-Logik ist - ein Cookie-Jar für PHP-Sessions (Login, CSRF)
 * reicht aus, siehe docs/development.md, Abschnitt "Tests".
 */
class HttpClient {

    private string $cookieJar;

    public function __construct(private readonly string $baseUrl) {
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'hengst_test_cookies_');
    }

    public function __destruct() {
        if (is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    /**
     * @param array<string, string> $headers Zusätzliche Request-Header, z. B. für
     *                                        den Cron-Secret-Header (siehe CronTest.php).
     */
    public function get(string $path, array $headers = []): HttpResponse {
        return $this->request('GET', $path, null, $headers);
    }

    public function head(string $path): HttpResponse {
        return $this->request('HEAD', $path);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers Zusätzliche Request-Header, wie bei get().
     *        Gebraucht seit #353: Ob Passkeys angeboten werden, haengt am Host -
     *        ueber localhost gilt der Kontext als sicher, ueber einen fremden
     *        Namen ohne TLS nicht. Diese Ausnahme laesst sich nur pruefen, wenn
     *        der Test den Host-Kopf setzen kann.
     */
    public function post(string $path, array $fields, array $headers = []): HttpResponse {
        return $this->request('POST', $path, http_build_query($fields), $headers);
    }

    /**
     * POST als multipart/form-data mit Datei-Upload (z. B. für den CSV-Import,
     * siehe ImportController) - $fileFieldName entspricht dem $_FILES-Schlüssel,
     * $content wird für die Dauer des Requests in eine temporäre Datei
     * geschrieben (CURLFile benötigt einen echten Dateipfad).
     *
     * @param array<string, string> $fields
     */
    public function postFile(string $path, array $fields, string $fileFieldName, string $filename, string $content, string $mimeType = 'text/csv'): HttpResponse {
        $tmpFile = tempnam(sys_get_temp_dir(), 'hengst_test_upload_');
        file_put_contents($tmpFile, $content);
        try {
            $multipartFields = $fields;
            $multipartFields[$fileFieldName] = new \CURLFile($tmpFile, $mimeType, $filename);
            return $this->request('POST', $path, $multipartFields);
        } finally {
            unlink($tmpFile);
        }
    }

    /**
     * Schickt ein POST ab, ohne auf die Antwort zu warten - für Wettläufe, in
     * denen der Test währenddessen selbst eingreift. Die Antwort holt die
     * zurückgegebene Funktion ab; `fertig` sagt, ob sie schon da ist.
     *
     * @param array<string, string> $fields
     * @return array{fertig: \Closure(): bool, antwort: \Closure(): HttpResponse}
     */
    public function postNebenher(string $path, array $fields): array {
        $ch = $this->handle('POST', $path, http_build_query($fields), []);
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $ch);
        $laeuft = 1;
        $weiter = static function (float $sekunden) use ($multi, &$laeuft): bool {
            $ende = microtime(true) + $sekunden;
            do {
                curl_multi_exec($multi, $laeuft);
                if ($laeuft > 0) {
                    curl_multi_select($multi, 0.05);
                }
            } while ($laeuft > 0 && microtime(true) < $ende);
            return $laeuft === 0;
        };

        return [
            'fertig' => static fn(): bool => $weiter(0.8),
            'antwort' => function () use ($weiter, $multi, $ch, $path): HttpResponse {
                $fertig = $weiter(15.0);
                $raw = (string)curl_multi_getcontent($ch);
                $antwort = $fertig && $raw !== '' ? $this->auswerten($ch, $raw) : null;
                curl_multi_remove_handle($multi, $ch);
                return $antwort ?? throw new \RuntimeException("HTTP-Request an {$path} fehlgeschlagen: " . curl_error($ch));
            },
        ];
    }

    /**
     * @param string|array<string, mixed>|null $body String für application/x-www-form-urlencoded,
     *   Array (ggf. mit \CURLFile-Werten) für multipart/form-data - curl wählt den
     *   Content-Type je nach Typ automatisch, siehe postFile().
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, string|array|null $body = null, array $headers = []): HttpResponse {
        $ch = $this->handle($method, $path, $body, $headers);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            throw new \RuntimeException("HTTP-Request an {$path} fehlgeschlagen: {$error}");
        }

        return $this->auswerten($ch, $raw);
    }

    /**
     * @param string|array<string, mixed>|null $body
     * @param array<string, string> $headers
     */
    private function handle(string $method, string $path, string|array|null $body, array $headers): \CurlHandle {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_TIMEOUT => 10,
        ]);
        if ($method === 'HEAD') {
            // Sonst wartet curl auf den Inhalt, den Content-Length ankündigt.
            curl_setopt($ch, CURLOPT_NOBODY, true);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if (!empty($headers)) {
            $formattedHeaders = [];
            foreach ($headers as $name => $value) {
                $formattedHeaders[] = "{$name}: {$value}";
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
        }

        return $ch;
    }

    private function auswerten(\CurlHandle $ch, string $raw): HttpResponse {
        $statusCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);

        $rawHeaders = substr($raw, 0, $headerSize);
        $responseBody = substr($raw, $headerSize);

        $headers = [];
        foreach (explode("\r\n", $rawHeaders) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[trim($name)] = trim($value);
            }
        }

        return new HttpResponse($statusCode, $headers, $responseBody);
    }
}
