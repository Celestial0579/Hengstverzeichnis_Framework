<?php
// src/Security/BackupKrypto.php

namespace App\Security;

/**
 * Verschlüsselung der externen Sicherungen (Audit T22).
 *
 * Ein Dump trägt alles: Passwort-Hashes, Adressen, Protokoll. Er liegt aber bei
 * Dritten (S3, FTPS, WebDAV), und wer dort hineinkommt, hatte ihn bisher im
 * Klartext. Mit gesetztem BACKUP_KEY verlässt nur noch Verschlüsseltes den
 * Server.
 *
 * EIGENER SCHLÜSSEL, nicht der APP_KEY: Die Sicherung muss auch dann lesbar
 * sein, wenn der Server samt APP_KEY verloren ist. BACKUP_KEY gehört deshalb
 * zusätzlich an einen Ort außerhalb des Servers - ohne ihn ist jede damit
 * verschlüsselte Sicherung unbrauchbar.
 *
 * FORMAT: Kennung, 24 Byte Kopf, dann Blöcke aus libsodiums secretstream
 * (XChaCha20-Poly1305). Jeder Block ist an seine Stelle gebunden, der letzte
 * trägt die Endmarke: Vertauschte, veränderte oder abgeschnittene Dateien
 * fallen beim Entschlüsseln auf, statt halb zurückgespielt zu werden.
 *
 * Bewusst ohne Abhängigkeit zum Rest der Anwendung: Das Entschlüsseln
 * (database/backup-entschluesseln.php) muss auf einem leeren Rechner gehen.
 */
final class BackupKrypto {

    /** Namenszusatz verschlüsselter Objekte am Ziel. */
    public const ENDUNG = '.enc';

    public const MIN_LAENGE = 32;

    private const KENNUNG = "HVBACKUP1\n";
    private const BLOCK = 65536;

    private function __construct() {}

    /**
     * Warum dieser Schlüssel nicht taugt - null, wenn er taugt.
     */
    public static function schluesselFehler(string $schluessel, string $appKey = ''): ?string {
        if (!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push')) {
            return 'BACKUP_KEY ist gesetzt, aber die PHP-Erweiterung sodium fehlt. Unverschlüsselt wird nicht gesichert.';
        }
        if (strlen($schluessel) < self::MIN_LAENGE) {
            return 'BACKUP_KEY ist zu kurz (mindestens ' . self::MIN_LAENGE . ' Zeichen). Unverschlüsselt wird nicht gesichert.';
        }
        if ($appKey !== '' && hash_equals($appKey, $schluessel)) {
            return 'BACKUP_KEY ist gleich dem APP_KEY. Bitte einen eigenen Schlüssel erzeugen.';
        }
        return null;
    }

    public static function verschluesseln(string $quelle, string $ziel, string $schluessel): void {
        self::kopieren($quelle, $ziel, static function ($ein, callable $schreiben) use ($schluessel): void {
            [$zustand, $kopf] = sodium_crypto_secretstream_xchacha20poly1305_init_push(self::ableiten($schluessel));
            $schreiben(self::KENNUNG . $kopf);

            // Einen Block vorauslesen: Nur so ist beim Schreiben bekannt, ob
            // es der letzte ist - er bekommt die Endmarke.
            $block = self::lesen($ein, self::BLOCK);
            do {
                $naechster = $block === '' ? '' : self::lesen($ein, self::BLOCK);
                $schreiben(sodium_crypto_secretstream_xchacha20poly1305_push(
                    $zustand,
                    $block,
                    '',
                    $naechster === ''
                        ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                        : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
                ));
                $block = $naechster;
            } while ($block !== '');
        });
    }

    /**
     * Schreibt $ziel nur bei vollständig geprüftem Inhalt; bei jedem Fehler
     * wird die angefangene Datei gelöscht.
     */
    public static function entschluesseln(string $quelle, string $ziel, string $schluessel): void {
        self::kopieren($quelle, $ziel, static function ($ein, callable $schreiben) use ($schluessel): void {
            if (self::lesen($ein, strlen(self::KENNUNG)) !== self::KENNUNG) {
                throw new \RuntimeException('Das ist keine verschlüsselte Sicherung dieses Programms.');
            }
            $kopf = self::lesen($ein, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (strlen($kopf) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new \RuntimeException('Die Sicherung ist abgeschnitten.');
            }
            $zustand = sodium_crypto_secretstream_xchacha20poly1305_init_pull($kopf, self::ableiten($schluessel));

            $ende = false;
            while (($block = self::lesen($ein, self::BLOCK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
                if ($ende) {
                    throw new \RuntimeException('Hinter dem Ende der Sicherung stehen weitere Daten.');
                }
                $teil = strlen($block) < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                    ? false
                    : sodium_crypto_secretstream_xchacha20poly1305_pull($zustand, $block);
                if ($teil === false) {
                    throw new \RuntimeException('Falscher BACKUP_KEY oder beschädigte Sicherung.');
                }
                [$klartext, $marke] = $teil;
                $schreiben($klartext);
                $ende = $marke === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (!$ende) {
                throw new \RuntimeException('Die Sicherung ist abgeschnitten.');
            }
        });
    }

    /** @param callable(resource, callable(string): void): void $arbeit */
    private static function kopieren(string $quelle, string $ziel, callable $arbeit): void {
        $ein = @fopen($quelle, 'rb');
        if ($ein === false) {
            throw new \RuntimeException("Datei {$quelle} ist nicht lesbar.");
        }
        $aus = @fopen($ziel, 'wb');
        if ($aus === false) {
            fclose($ein);
            throw new \RuntimeException("Datei {$ziel} ist nicht schreibbar.");
        }

        $geschrieben = 0;
        try {
            $arbeit($ein, static function (string $daten) use ($aus, $ziel, &$geschrieben): void {
                if ($daten === '') {
                    return;
                }
                if (@fwrite($aus, $daten) !== strlen($daten)) {
                    throw new \RuntimeException("Schreiben nach {$ziel} fehlgeschlagen - Datenträger oder Kontingent voll?");
                }
                $geschrieben += strlen($daten);
            });
            // fclose() meldet einen gescheiterten letzten Schreibvorgang nicht
            // zuverlässig, deshalb zählt die Größe (Audit M43).
            fflush($aus);
            fclose($aus);
            clearstatcache(true, $ziel);
            if (@filesize($ziel) !== $geschrieben) {
                throw new \RuntimeException("Datei {$ziel} ist unvollständig - Datenträger oder Kontingent voll?");
            }
        } catch (\Throwable $e) {
            if (is_resource($aus)) {
                fclose($aus);
            }
            @unlink($ziel);
            throw $e;
        } finally {
            fclose($ein);
        }
    }

    /**
     * Liest genau $laenge Bytes oder bis zum Dateiende.
     *
     * @param resource $ein
     */
    private static function lesen($ein, int $laenge): string {
        $daten = '';
        while (strlen($daten) < $laenge && !feof($ein)) {
            $teil = fread($ein, $laenge - strlen($daten));
            if ($teil === false) {
                throw new \RuntimeException('Lesefehler in der Sicherung.');
            }
            $daten .= $teil;
        }
        return $daten;
    }

    private static function ableiten(string $schluessel): string {
        return hash('sha256', 'hv-backup|' . $schluessel, true);
    }
}
