<?php
// tests/Unit/DatabaseTlsTest.php

namespace Tests\Unit;

use App\Database;
use PHPUnit\Framework\TestCase;

/**
 * GHSA-jpw7-6m4r-v92q, ohne Datenbank: Woher die TLS-Angabe kommt, wenn
 * DB_SSL_CA leer ist, und wann der Rückfall auf lokale Sockets gilt. Die
 * Wirkung an einem echten Server prüft tests/Integration/DatabaseTlsTest.php.
 */
class DatabaseTlsTest extends TestCase {

    private string $ordner = '';

    protected function setUp(): void {
        $this->ordner = sys_get_temp_dir() . '/hv_tls_' . bin2hex(random_bytes(4));
        mkdir($this->ordner . '/ini_dir', 0700, true);
        mkdir($this->ordner . '/env_dir', 0700, true);
        mkdir($this->ordner . '/std_dir', 0700, true);
        foreach (['ini.pem', 'env.pem', 'std.pem'] as $datei) {
            file_put_contents($this->ordner . '/' . $datei, "-----BEGIN CERTIFICATE-----\n");
        }
    }

    protected function tearDown(): void {
        foreach (['ini.pem', 'env.pem', 'std.pem'] as $datei) {
            @unlink($this->ordner . '/' . $datei);
        }
        foreach (['ini_dir', 'env_dir', 'std_dir', ''] as $verz) {
            @rmdir($this->ordner . '/' . $verz);
        }
    }

    /** @return array<string, string> */
    private function orte(array $ueber = []): array {
        return $ueber + [
            'default_cert_file' => $this->ordner . '/std.pem',
            'default_cert_file_env' => 'SSL_CERT_FILE',
            'default_cert_dir' => $this->ordner . '/std_dir',
            'default_cert_dir_env' => 'SSL_CERT_DIR',
            'ini_cafile' => '',
            'ini_capath' => '',
        ];
    }

    private static function ohneUmgebung(): callable {
        return static fn(string $name): string => '';
    }

    public function testReihenfolgeWiePhpSelbst(): void {
        $this->brauchtPdoMysql();
        $ca = \Pdo\Mysql::ATTR_SSL_CA;
        $pfad = \Pdo\Mysql::ATTR_SSL_CAPATH;
        $env = fn(string $name): string => match ($name) {
            'SSL_CERT_FILE' => $this->ordner . '/env.pem',
            'SSL_CERT_DIR' => $this->ordner . '/env_dir',
            default => '',
        };

        $this->assertSame([$ca => $this->ordner . '/ini.pem'],
            Database::zertifikatsspeicher($this->orte(['ini_cafile' => $this->ordner . '/ini.pem']), $env));
        $this->assertSame([$pfad => $this->ordner . '/ini_dir'],
            Database::zertifikatsspeicher($this->orte(['ini_capath' => $this->ordner . '/ini_dir']), $env));
        $this->assertSame([$ca => $this->ordner . '/env.pem'], Database::zertifikatsspeicher($this->orte(), $env));
        $this->assertSame([$ca => $this->ordner . '/std.pem'],
            Database::zertifikatsspeicher($this->orte(), self::ohneUmgebung()));
        $this->assertSame([$pfad => $this->ordner . '/std_dir'],
            Database::zertifikatsspeicher($this->orte(['default_cert_file' => $this->ordner . '/fehlt.pem']), self::ohneUmgebung()));
    }

    public function testOhneSpeicherGibtEsKeineAngabe(): void {
        $this->brauchtPdoMysql();
        $nichts = $this->orte(['default_cert_file' => $this->ordner . '/fehlt.pem', 'default_cert_dir' => $this->ordner . '/fehlt']);

        $this->assertSame([], Database::zertifikatsspeicher($nichts, self::ohneUmgebung()));
    }

    public function testOhneCaDateiKommtTrotzdemEineTlsAngabe(): void {
        $this->brauchtPdoMysql();
        if (Database::zertifikatsspeicher(openssl_get_cert_locations(), static fn(string $n): string => (string)getenv($n)) === []) {
            $this->markTestSkipped('Dieses System hat keinen Zertifikatsspeicher.');
        }

        $optionen = Database::tlsOptionen(true, '', false);

        // Gegenprobe zum Stand vor GHSA-jpw7-6m4r-v92q: Dort stand hier nur
        // ATTR_SSL_VERIFY_SERVER_CERT, und mysqlnd forderte kein TLS an.
        $this->assertNotEmpty(array_intersect_key($optionen, [\Pdo\Mysql::ATTR_SSL_CA => 1, \Pdo\Mysql::ATTR_SSL_CAPATH => 1]));
        $this->assertFalse($optionen[\Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT]);
    }

    public function testSocketRueckfallNurBeiLocalhost(): void {
        foreach (['localhost', 'LOCALHOST'] as $host) {
            $this->assertTrue(Database::socketRueckfallErlaubt($host), $host);
        }
        // 127.0.0.1 und ::1 meinen TCP zu genau diesem Port (GHSA-qc6v-rqwv-jc52).
        foreach (['127.0.0.1', '::1', '[::1]', 'db', 'db.example.org', '10.0.0.5', '127.0.0.2', '/run/mysqld/mysqld.sock', ''] as $host) {
            $this->assertFalse(Database::socketRueckfallErlaubt($host), $host);
        }
    }

    public function testRueckfallNurWennDerServerNichtErreichtWurde(): void {
        foreach ([2002, 2003, 2006] as $code) {
            $this->assertTrue(Database::istVerbindungsfehler(self::fehler($code)), (string)$code);
            $this->assertTrue(Database::istVerbindungsfehler(new \PDOException('ohne errorInfo', $code)), (string)$code);
        }
        // Der Server hat geantwortet, TLS ist gescheitert oder der Code fehlt.
        foreach ([1040, 1044, 1045, 1049, 1698, 2013, 2026, 2054, 0] as $code) {
            $this->assertFalse(Database::istVerbindungsfehler(self::fehler($code)), (string)$code);
            $this->assertFalse(Database::istVerbindungsfehler(new \PDOException('ohne errorInfo', $code)), (string)$code);
        }
        // Die Angabe des Treibers gewinnt gegen den Code der Exception.
        $widerspruch = new \PDOException('widersprüchlich', 2002);
        $widerspruch->errorInfo = ['28000', 1045, 'Access denied'];
        $this->assertFalse(Database::istVerbindungsfehler($widerspruch));
    }

    public function testNurVertrauenswuerdigeSockets(): void {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Unix-Sockets und Unix-Rechte sind hier nicht nachstellbar.');
        }
        // Kurzer Pfad: Ein Unix-Socket-Pfad fasst nur rund 100 Zeichen.
        $ordner = sys_get_temp_dir() . '/hv' . bin2hex(random_bytes(4));
        mkdir($ordner);
        chmod($ordner, 0755);
        $socket = $ordner . '/m.sock';
        $server = stream_socket_server('unix://' . $socket);
        try {
            $this->assertNotFalse($server);
            $this->assertTrue(Database::socketVertrauenswuerdig($socket), 'echter Socket, Verzeichnis 0755');

            symlink($socket, $ordner . '/link.sock');
            $this->assertFalse(Database::socketVertrauenswuerdig($ordner . '/link.sock'), 'symbolischer Link');

            touch($ordner . '/datei.sock');
            $this->assertFalse(Database::socketVertrauenswuerdig($ordner . '/datei.sock'), 'gewöhnliche Datei');
            $this->assertFalse(Database::socketVertrauenswuerdig($ordner . '/fehlt.sock'), 'fehlt');

            foreach ([01777, 0777] as $rechte) {
                chmod($ordner, $rechte);
                $this->assertFalse(Database::socketVertrauenswuerdig($socket), sprintf('Verzeichnis %o', $rechte));
            }
        } finally {
            if (is_resource($server)) {
                fclose($server);
            }
            foreach (['m.sock', 'link.sock', 'datei.sock'] as $name) {
                @unlink($ordner . '/' . $name);
            }
            rmdir($ordner);
        }
    }

    private static function fehler(int $code): \PDOException {
        $e = new \PDOException('Testfehler', $code);
        $e->errorInfo = ['HY000', $code, 'Testfehler'];
        return $e;
    }

    private function brauchtPdoMysql(): void {
        if (!class_exists(\Pdo\Mysql::class)) {
            $this->markTestSkipped('pdo_mysql ist nicht geladen.');
        }
    }
}
