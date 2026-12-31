#!/usr/bin/env bash
# tests/e2e/teardown.sh  —  "abbau" des E2E-Nachtlaufs. Läuft immer, auch nach
# Abbruch. Räumt alle erzeugten Container/Volumes/Netze und temporären Dateien
# ab, damit nichts stehenbleibt.
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
E2E_DIR="$REPO_ROOT/tests/e2e"
# shellcheck disable=SC1091
[[ -f "$E2E_DIR/.e2e-state" ]] && source "$E2E_DIR/.e2e-state"
NS="${NS:-${TESTLAUF_NS:-hv-e2e}}"
export E2E_NET="${E2E_NET:-${NS}-net}"

docker rm -f "${NS}-parcours" >/dev/null 2>&1 || true
# env -u wie in spinup.sh: geerbte DB_*-Variablen (nächtlicher Läufer) sollen
# die Auswertung der Compose-Dateien nicht beeinflussen (Issue #244).
env -u DB_HOST -u DB_PORT -u DB_NAME -u DB_USER -u DB_PASS -u DB_ROOT_PASS \
  docker compose -p "${NS}-hv" \
  -f "$REPO_ROOT/docker-compose.yml" -f "$E2E_DIR/app-override.yml" down -v >/dev/null 2>&1 || true
docker compose -p "${NS}-helpers" \
  -f "$E2E_DIR/helpers/docker-compose.yml" down -v >/dev/null 2>&1 || true
docker network rm "$E2E_NET" >/dev/null 2>&1 || true

# Nur die eigene .env löschen (Markerzeile aus spinup.sh, ältere Aufbauten am
# SITE_NAME des Nachtlaufs) - eine fremde gehört einer echten Instanz.
E2E_ENV_MARKER="# hv-e2e-wegwerf-env (tests/e2e/spinup.sh) - teardown.sh loescht diese Datei"
if [[ -f "$REPO_ROOT/.env" ]]; then
  if [[ "$(head -n 1 "$REPO_ROOT/.env")" == "$E2E_ENV_MARKER" ]] \
     || grep -qxF "SITE_NAME=E2E Nachtlauf" "$REPO_ROOT/.env"; then
    rm -f "$REPO_ROOT/.env" 2>/dev/null || true
  else
    echo "[e2e-abbau] $REPO_ROOT/.env stammt nicht vom E2E-Aufbau - bleibt liegen." >&2
  fi
fi
rm -rf "$E2E_DIR/helpers/certs" "$E2E_DIR/artefakte" "$E2E_DIR/.e2e-state" 2>/dev/null || true
echo "[e2e-abbau] abgeräumt."
