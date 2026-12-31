#!/usr/bin/env bash
# tests/e2e/spinup.sh  —  "aufbau" des E2E-Nachtlaufs.
#
# Fährt die REINE Umgebung hoch: Wegwerf-Backup-Ziele (S3/WebDAV/FTPS),
# mailpit (statt echtem Mailserver) und die App aus dem Repo-Dockerfile. Es
# wird hier NICHTS fachlich geprüft - scheitert etwas, gilt der Lauf als
# "nicht geprüft" (der Läufer wertet einen aufbau-Fehler so).
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
E2E_DIR="$REPO_ROOT/tests/e2e"
NS="${TESTLAUF_NS:-hv-e2e}"
export E2E_NET="${NS}-net"
export E2E_CERT_DIR="$E2E_DIR/helpers/certs"
STATE="$E2E_DIR/.e2e-state"

# Die App liest ihre Umgebung aus "$REPO_ROOT/.env" (docker-compose.yml,
# env_file). Dieser Aufbau schreibt sie, der Abbau löscht sie. Eine .env, die
# nicht von hier stammt, gehört einer echten Instanz - mit ihrem APP_KEY wären
# alle verschlüsselten Werte verloren. Sie wird nie überschrieben: Erkannt
# wird die eigene an der Markerzeile oben (ältere Aufbauten ohne Marker am
# SITE_NAME des Nachtlaufs).
E2E_ENV_MARKER="# hv-e2e-wegwerf-env (tests/e2e/spinup.sh) - teardown.sh loescht diese Datei"
if [[ -e "$REPO_ROOT/.env" ]] \
   && [[ "$(head -n 1 "$REPO_ROOT/.env")" != "$E2E_ENV_MARKER" ]] \
   && ! grep -qxF "SITE_NAME=E2E Nachtlauf" "$REPO_ROOT/.env"; then
  echo "[e2e-aufbau] $REPO_ROOT/.env stammt nicht vom E2E-Aufbau und wird nicht überschrieben." >&2
  echo "[e2e-aufbau] Den Nachtlauf in einem eigenen Checkout ohne .env starten." >&2
  exit 1
fi

echo "[e2e-aufbau] NS=$NS NET=$E2E_NET"

# 1. Netz
docker network create "$E2E_NET" >/dev/null 2>&1 || true

# 2. Mail-Cert (SAN=e2e-mail) - der Mailer prüft den Peer-Namen.
mkdir -p "$E2E_CERT_DIR"
if [[ ! -f "$E2E_CERT_DIR/cert.pem" ]]; then
  openssl req -x509 -newkey rsa:2048 -nodes -days 3650 \
    -keyout "$E2E_CERT_DIR/cert.key" -out "$E2E_CERT_DIR/cert.pem" \
    -subj "/CN=e2e-mail" -addext "subjectAltName=DNS:e2e-mail" >/dev/null 2>&1
fi

# 3. Helfer hoch
docker compose -p "${NS}-helpers" -f "$E2E_DIR/helpers/docker-compose.yml" up -d --build

# 4. S3-Ziel abwarten + Bucket anlegen - über dieselbe S3-Schnittstelle
#    (SigV4, Pfad-Stil), die auch App\Service\S3Client spricht; kein eigenes
#    Client-Image (#516). 200 = angelegt, 409 = gibt es schon.
echo "[e2e-aufbau] S3/Bucket..."
s3ok=0
for _ in $(seq 1 30); do
  code="$(docker run --rm --network "$E2E_NET" curlimages/curl:8.23.0@sha256:3fb7e13e5d179a845c97d78204f3f1064d1907037f26a3ebf91710571151fd93 \
          -s -o /dev/null -w '%{http_code}' -X PUT --aws-sigv4 "aws:amz:us-east-1:s3" \
          --user e2es3admin:s3-e2e-testpass http://e2e-s3:9000/hengst-backups 2>/dev/null || echo 000)"
  case "$code" in 200|409) s3ok=1; break ;; esac
  sleep 2
done
[[ "$s3ok" == 1 ]] || { echo "[e2e-aufbau] S3-Bucket nicht anlegbar (zuletzt HTTP $code)." >&2; exit 1; }

# 5. App-.env (Auto-Provisionierung + eigene Wegwerf-DB)
DBPW="e2e-db-$(openssl rand -hex 6)"
ROOTPW="e2e-root-$(openssl rand -hex 6)"
APPKEY="$(openssl rand -hex 32)"
ADMINPW="E2eAdmin-$(openssl rand -hex 6)"
# Nur für den eigenen Benutzer lesbar: Passwörter und APP_KEY.
( umask 077; cat > "$REPO_ROOT/.env" ) <<EOF
$E2E_ENV_MARKER
DB_HOST=db
DB_PORT=3306
DB_NAME=hengstverzeichnis
DB_USER=hengst_user
DB_PASS=$DBPW
DB_ROOT_PASS=$ROOTPW
APP_KEY=$APPKEY
APP_ENV=production
SITE_NAME=E2E Nachtlauf
ADMIN_USERNAME=e2eadmin
ADMIN_EMAIL=e2e-admin@example.com
ADMIN_PASSWORD=$ADMINPW
# Das Wegwerf-WebDAV-Ziel (e2e-webdav) spricht nur http im e2e-Netz.
BACKUP_WEBDAV_HTTP_ERLAUBT=1
EOF

# 6. App bauen + starten (Override: e2e-Netz + Loopback-Port)
#
# Abgeschirmt gegen geerbte DB_*-Variablen: docker compose gibt der
# Prozessumgebung Vorrang vor der soeben geschriebenen .env. Der nächtliche
# Testläufer exportiert für die PHP-Suiten DB_HOST/DB_PORT/DB_PASS
# und DB_USER=root — geerbt würde daraus MARIADB_USER=root, dessen
# CREATE USER 'root'@'%' die DB-Initialisierung mit ERROR 1396 abbrechen
# lässt (Issue #244). Maßgeblich soll allein die .env sein.
compose_app() {
  env -u DB_HOST -u DB_PORT -u DB_NAME -u DB_USER -u DB_PASS -u DB_ROOT_PASS \
    docker compose -p "${NS}-hv" \
    -f "$REPO_ROOT/docker-compose.yml" -f "$E2E_DIR/app-override.yml" "$@"
}
compose_app up -d --build

APP_CID="$(compose_app ps -q app)"

# Für run.sh/teardown.sh festhalten
cat > "$STATE" <<EOF
NS=$NS
E2E_NET=$E2E_NET
E2E_CERT_DIR=$E2E_CERT_DIR
APP_CID=$APP_CID
ADMIN_EMAIL=e2e-admin@example.com
ADMIN_PASSWORD=$ADMINPW
EOF

# 7. App bereit?
echo "[e2e-aufbau] warte auf App..."
ok=0
for _ in $(seq 1 40); do
  code="$(docker run --rm --network "$E2E_NET" curlimages/curl:8.23.0@sha256:3fb7e13e5d179a845c97d78204f3f1064d1907037f26a3ebf91710571151fd93 \
          -s -o /dev/null -w '%{http_code}' http://hvapp/ 2>/dev/null || echo 000)"
  case "$code" in 200|301|302) echo "  App antwortet ($code)"; ok=1; break ;; esac
  sleep 3
done
[[ "$ok" == 1 ]] || { echo "[e2e-aufbau] App nicht erreichbar - Umgebung nicht bereit." >&2; exit 1; }

# 8. Mail-Cert im App-Container vertrauen
# Seit #538 laeuft der Container als www-data. update-ca-certificates muss den
# Vertrauensspeicher unter /etc/ssl/certs schreiben, also ausdruecklich als
# root (-u 0). Scheitert das, ist die Umgebung nicht bereit: Sonst schlaegt
# spaeter der SMTP-Test an der Zertifikatspruefung fehl und sieht wie ein
# App-Fehler aus.
docker cp "$E2E_CERT_DIR/cert.pem" "$APP_CID:/usr/local/share/ca-certificates/e2e-mail.crt" >/dev/null \
  || { echo "[e2e-aufbau] Mail-Cert nicht kopierbar - Umgebung nicht bereit." >&2; exit 1; }
docker exec -u 0 "$APP_CID" update-ca-certificates >/dev/null \
  || { echo "[e2e-aufbau] update-ca-certificates im App-Container fehlgeschlagen - Umgebung nicht bereit." >&2; exit 1; }
docker exec "$APP_CID" openssl verify /usr/local/share/ca-certificates/e2e-mail.crt >/dev/null \
  || { echo "[e2e-aufbau] Mail-Cert im App-Container nicht vertraut - Umgebung nicht bereit." >&2; exit 1; }

echo "[e2e-aufbau] Umgebung bereit."
