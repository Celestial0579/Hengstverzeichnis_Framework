# End-to-End-Nachtlauf

Ein „maximal echter" Integrationstest des Frameworks **mit allen Addons gegen
echte externe Dienste** — als Ergänzung zu den schnellen Unit-/Integration-/
Functional-Tests (die den Code netzwerkfrei abdecken). Gedacht für einen
lokalen Nachtlauf mit den Phasen Aufbau, Schritt und Abbau.

## Was geprüft wird

Der Parcours (`parcours.py`, im Playwright-Image `unclecode/crawl4ai`) fährt
gegen eine frisch aus dem Repo-`Dockerfile` gebaute Instanz:

- Ersteinrichtung (Env-Provisionierung) inkl. 2FA
- **Addon-Store**: alle Addons der Liste `SLUGS` installiert (harte Gegenprüfung: real in
  `/admin/plugins`) und aktiviert
- Stammdaten über die UI, alle öffentlichen/Auth-/Admin-/Addon-Ansichten,
  Katalog-**Filter + Reset**, API mit Bearer-Key
- **Backups** an echte Ziele: S3 (versitygw), WebDAV (wsgidav), FTPS (pyftpdlib) —
  jeweils mit Gegenprüfung des Erfolgs-Resultats
- **Mailversand** über mailpit (STARTTLS), Cron
- **Update-Prüfung** (im Container ist In-Place aus, siehe #158 — geprüft wird,
  dass der Stand angezeigt wird)

**Passkeys nur auf Anforderung** (`PHASES=…,passkey`): Die Phase prüft
Step-up vor der Registrierung, die Registrierung mit einem virtuellen
Authenticator (CDP `WebAuthn.addVirtualAuthenticator`), den Step-up per
Passkey, neue Backup-Codes und den „2FA Reset“ eines Zweitkontos (Audit M15,
N10, N60). WebAuthn braucht einen sicheren Kontext; gegen `http://hvapp` des
Docker-Laufs überspringt sie sich deshalb selbst. Mit `MAILPIT_URL` prüft sie
zusätzlich die Hinweis-Mail. Sie läuft zuletzt, weil sie dem Admin einen
Passkey hinzufügt.

**Kein SSO**: Der OIDC-Code ist durch die Fake-IdP-Tests der Functional-Suite
abgedeckt; ein echtes Authentik wäre für ein Nacht-Gate zu schwer/fragil.

**Test-Postfächer**: Alle Adressen des Parcours liegen standardmäßig unter
`example.com`. Ein Lauf gegen echte Postfächer setzt `MAIL_DOMAIN` (oder
`ADMIN_EMAIL`, `SMTP_USER`, `TEST_MAIL` einzeln) per Umgebung.

**Kein echter Mailserver**: mailpit statt eines produktiven Mailservers — ein
echter Dienst wird nie angefasst.

## Aufbau

| Skript | Phase im Nachtlauf | Verhalten bei Fehler |
|---|---|---|
| `spinup.sh` | `aufbau` | reine Umgebung hoch — Fehler ⇒ **nicht geprüft** |
| `run.sh` | `schritt` | Parcours + Assertions — echter Fehler ⇒ **rot** |
| `teardown.sh` | `abbau` | räumt immer alles ab |

Der wichtige Unterschied: Kommt die Umgebung nicht hoch (Container, Netz), ist
das **kein Ergebnis** (`aufbau`-Fehler ⇒ „nicht geprüft"). Nur wenn die App
sich falsch verhält, wird es rot. Sonderfall im `schritt`: schlägt es **nur**
wegen des GitHub-Rate-Limits (HTTP 403 beim Store/Update) fehl, ist das kein
App-Fehler — `run.sh` behandelt es als übersprungen (ein 403 von GitHub ist
eindeutig Rate-Limit). Bei einem einzelnen nächtlichen Lauf (~16 API-Anfragen
gegen das 60/h-Limit) tritt das praktisch nicht auf.

## Aktivieren im Nachtlauf

Der Läufer ruft die drei Skripte nacheinander mit derselben `TESTLAUF_NS` auf.
Den E2E-Lauf getrennt von den schnellen Tests führen, damit ein Umgebungsfehler
des E2E nicht die schnellen Tests als „nicht geprüft" markiert.

Alles Erzeugte trägt das Präfix `$TESTLAUF_NS-` (Container/Netz). Verlangt
der Docker-Aufruf auf dem Testrechner eine Eigentümerkennung für diese
Container, setzt der Läufer sie selbst in der Umgebung der Skripte.

## Manuell ausführen

```bash
export TESTLAUF_NS=e2e-manuell         # eigener Namensraum
tests/e2e/spinup.sh && tests/e2e/run.sh ; tests/e2e/teardown.sh
```

Screenshots/Log liegen währenddessen unter `tests/e2e/artefakte/`.
