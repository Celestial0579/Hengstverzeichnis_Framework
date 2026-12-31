<?php
// database/backup-entschluesseln.php

/**
 * Entschlüsselt eine externe Sicherung (`….enc`), die mit BACKUP_KEY
 * geschrieben wurde (Audit T22, src/Security/BackupKrypto.php).
 *
 *     BACKUP_KEY=… php database/backup-entschluesseln.php <datei.enc> [<ziel>]
 *
 * Ohne BACKUP_KEY in der Umgebung fragt das Skript danach. Als Argument nimmt
 * es den Schlüssel nicht an: Dort stünde er in der Prozessliste und im
 * Verlauf der Shell.
 *
 * Braucht weder Datenbank noch Konfiguration. Auf einem leeren Rechner
 * genügen PHP mit sodium, diese Datei und src/Security/BackupKrypto.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Dieses Skript darf nur über die CLI ausgeführt werden.');
}

require_once __DIR__ . '/../src/Security/BackupKrypto.php';

use App\Security\BackupKrypto;

$quelle = (string)($argv[1] ?? '');
if ($quelle === '' || count($argv) > 3) {
    fwrite(STDERR, "Aufruf: BACKUP_KEY=… php database/backup-entschluesseln.php <datei" . BackupKrypto::ENDUNG . "> [<ziel>]\n");
    exit(2);
}

$ziel = (string)($argv[2] ?? '');
if ($ziel === '') {
    if (!str_ends_with($quelle, BackupKrypto::ENDUNG)) {
        fwrite(STDERR, "[FEHLER] Die Datei endet nicht auf " . BackupKrypto::ENDUNG . " - bitte ein Ziel angeben.\n");
        exit(2);
    }
    $ziel = substr($quelle, 0, -strlen(BackupKrypto::ENDUNG));
}
if (file_exists($ziel)) {
    fwrite(STDERR, "[FEHLER] {$ziel} gibt es schon - es wird nichts überschrieben.\n");
    exit(2);
}

$schluessel = getenv('BACKUP_KEY');
if ($schluessel === false || $schluessel === '') {
    fwrite(STDERR, 'BACKUP_KEY: ');
    $schluessel = trim((string)fgets(STDIN));
}

$fehler = BackupKrypto::schluesselFehler($schluessel);
if ($fehler !== null) {
    fwrite(STDERR, "[FEHLER] {$fehler}\n");
    exit(1);
}

// Nur für den Besitzer lesbar: Heraus kommt ein vollständiger Datenbankdump.
umask(0077);
try {
    BackupKrypto::entschluesseln($quelle, $ziel, $schluessel);
} catch (\Throwable $e) {
    fwrite(STDERR, "[FEHLER] {$e->getMessage()}\n");
    exit(1);
}
echo "[SUCCESS] Entschlüsselt: {$ziel}\n";
