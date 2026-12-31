<?php
// tests/Functional/DatenbankTlsCliTest.php

namespace Tests\Functional;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-jpw7-6m4r-v92q auf der Kommandozeile: database/migrate.php beachtet
 * DB_SSL und DB_SSL_VERIFY, und ein entfernter Host fällt nicht still auf
 * einen lokalen Socket zurück.
 *
 * Jeder Fall läuft als eigener PHP-Prozess, weil die DB_*-Konstanten aus der
 * Umgebung kommen. Gegen die Datenbank der Functional-Suite; migrate.php ist
 * dort ein No-Op (Schema aktuell).
 */
class DatenbankTlsCliTest extends TestCase {

    protected function setUp(): void {
        if (getenv('DB_HOST') === false) {
            $this->markTestSkipped('Keine Test-Datenbank konfiguriert (DB_HOST fehlt).');
        }
    }

    public function testMigrateBeachtetDieZertifikatspruefung(): void {
        $this->brauchtTlsAmServer();

        // Mit Prüfung scheitert der Aufbau am selbstsignierten Zertifikat -
        // vor dem Fix lief migrate.php hier ohne TLS durch (Exit-Code 0).
        [$code, $ausgabe] = self::php(['database/migrate.php'], ['DB_SSL' => 'true', 'DB_SSL_VERIFY' => 'true']);
        $this->assertSame(1, $code, $ausgabe);

        // Gegenprobe: verschlüsselt ohne Prüfung geht es.
        [$code, $ausgabe] = self::php(['database/migrate.php'], ['DB_SSL' => 'true', 'DB_SSL_VERIFY' => 'false']);
        $this->assertSame(0, $code, $ausgabe);
    }

    public function testDieVerbindungDerKommandozeileIstVerschluesselt(): void {
        $this->brauchtTlsAmServer();
        $skript = 'require "database/cli-autoload.php"; require "config/config.php"; '
            . 'echo \App\Database::neueVerbindung()->query("SHOW SESSION STATUS LIKE \'Ssl_cipher\'")->fetch(PDO::FETCH_NUM)[1];';

        [$code, $ausgabe] = self::php(['-r', $skript], ['DB_SSL' => 'true', 'DB_SSL_VERIFY' => 'false']);

        $this->assertSame(0, $code, $ausgabe);
        $this->assertNotSame('', trim($ausgabe));
    }

    public function testEntfernterHostFaelltNichtAufDenLokalenSocketZurueck(): void {
        $socket = '/var/run/mysqld/mysqld.sock';
        if (!file_exists($socket)) {
            $this->markTestSkipped('Kein lokaler MySQL-Socket - der Rückfall ist hier nicht nachstellbar.');
        }
        // Gegenprobe: Über den Socket kommen diese Zugangsdaten an.
        [$code, $ausgabe] = self::php(['-r', self::verbinde()], ['DB_HOST' => $socket]);
        if ($code !== 0) {
            $this->markTestSkipped("Der lokale Socket nimmt die Zugangsdaten der Suite nicht an: {$ausgabe}");
        }

        [$code, $ausgabe] = self::php(['-r', self::verbinde()], ['DB_HOST' => 'hv-rueckfall.invalid']);

        $this->assertNotSame(0, $code, 'Ein nicht erreichbarer entfernter Host darf nicht still über den lokalen Socket verbinden.');
        $this->assertStringNotContainsString('verbunden', $ausgabe);
    }

    /**
     * GHSA-qc6v-rqwv-jc52: Antwortet unter 127.0.0.1 niemand, bekommt ein
     * Fremder, der auf /tmp/mysql.sock lauscht, keine Verbindung - und damit
     * keine Zugangsdaten.
     */
    public function testLokalesTcpFaelltNichtAufEinenFremdenSocketZurueck(): void {
        $pfad = '/tmp/mysql.sock';
        if (PHP_OS_FAMILY === 'Windows' || file_exists($pfad) || is_link($pfad)) {
            $this->markTestSkipped('/tmp/mysql.sock ist hier nicht nachstellbar oder schon vergeben.');
        }
        // Ein Port, an dem gerade niemand lauscht.
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($probe);
        $port = substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $fremder = stream_socket_server('unix://' . $pfad);
        $this->assertNotFalse($fremder);
        try {
            foreach (['127.0.0.1', '::1', '[::1]'] as $host) {
                // Die Fristen greifen nur im Fehlerfall: Der Fremde grüßt nie.
                [$code, $ausgabe] = self::php(
                    ['-d', 'default_socket_timeout=3', '-d', 'mysqlnd.net_read_timeout=3', '-r', self::verbinde()],
                    ['DB_HOST' => $host, 'DB_PORT' => $port, 'DB_SSL' => 'false']
                );
                $this->assertNotSame(0, $code, $host);
                $this->assertStringNotContainsString('verbunden', $ausgabe, $host);

                $lesen = [$fremder];
                $nichts = null;
                $this->assertSame(0, stream_select($lesen, $nichts, $nichts, 0), "{$host}: Der fremde Socket bekam eine Verbindung.");
            }
        } finally {
            fclose($fremder);
            unlink($pfad);
        }
    }

    private static function verbinde(): string {
        return 'require "database/cli-autoload.php"; require "config/config.php"; '
            . '\App\Database::neueVerbindung(); echo "verbunden";';
    }

    private function brauchtTlsAmServer(): void {
        [$code, $ausgabe] = self::php(['-r', 'require "database/cli-autoload.php"; require "config/config.php"; '
            . 'echo \App\Database::neueVerbindung()->query("SELECT @@have_ssl")->fetchColumn();'], []);
        if ($code !== 0 || trim($ausgabe) !== 'YES') {
            $this->markTestSkipped('Der Test-Server bietet kein TLS an.');
        }
    }

    /**
     * @param list<string> $argumente
     * @param array<string, string> $umgebung
     * @return array{0: int, 1: string}
     */
    private static function php(array $argumente, array $umgebung): array {
        $prozess = proc_open(
            array_merge([PHP_BINARY], $argumente),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            __DIR__ . '/../..',
            array_merge(getenv(), $umgebung)
        );
        fclose($pipes[0]);
        $ausgabe = (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($prozess), $ausgabe];
    }
}
