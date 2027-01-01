# JSON-API (`/api/…`)

Schlanke, **rein lesende** JSON-API für Katalogdaten ([#47](https://github.com/Celestial0579/Hengstverzeichnis_Framework/issues/47)), gedacht für Verbandsseiten oder Drittsysteme, die Katalogdaten programmatisch einbinden wollen, statt HTML zu scrapen.

| Adresse | Inhalt | Nötige Rechte |
|---|---|---|
| [`/api/openapi`](#get-apiopenapi) | Beschreibung aller Adressen für Programme | keiner nötig |
| [`/api/v1/horses`](#get-apiv1horses) | Pferde auflisten und suchen | `horses.view`¹ |
| [`/api/v1/horses/filters`](#get-apiv1horsesfilters) | Auswahllisten für die Suche | `horses.view` |
| [`/api/v1/horses/{id}`](#get-apiv1horsesid) | ein Pferd | `horses.view`¹ |
| [`/api/v1/horses/{id}/pedigree`](#get-apiv1horsesidpedigree) | Stammbaum | `horses.view` |
| [`/api/v1/horses/{id}/media`](#get-apiv1horsesidmedia) | Fotos und Videos | `horses.view` |
| [`/api/v1/horses/{id}/contacts`](#get-apiv1horsesidcontacts) | Züchter, Besitzer, Halter, Deckstationen | `horses.view` und `contacts.view` |
| [`/api/v1/contacts`](#get-apiv1contacts) | Kontakte, ohne Kontaktdaten | `contacts.view`, nur mit Schlüssel |
| [`/api/v1/contacts/{id}`](#get-apiv1contactsid) | ein Kontakt mit seinen Pferden | `contacts.view`² |
| [`/api/v1/stats`](#get-apiv1stats-und-get-apistats) | Zeitreihen für Dashboards | `stats.view`, nur mit Schlüssel |
| [`/api/v1/addons/…`](#adressen-der-addons) | was Addons mitbringen, etwa Schauergebnisse | je Adresse |

¹ Namen von Züchter, Besitzer und Deckstation zusätzlich mit `contacts.view`.
² Pferde zusätzlich mit `horses.view`, private Kontaktdaten nur mit
ausdrücklichem `contacts.internal`.

Die Rechte hat der Schlüssel oder, [ohne Schlüssel](#ohne-schlüssel), die
Gruppe „Gast (Öffentlich)“.

Dazu kommen drei ältere Adressen ohne Version: [`/api/horses`](#get-apihorses),
[`/api/horses/show`](#get-apihorsesshowueln) und `/api/stats`. Sie bleiben für
bestehende Anbindungen unverändert. Neue Programme nehmen `/api/v1`.

## Schritt für Schritt ausprobieren

Die Befehle sind für die PowerShell unter Windows. `verzeichnis.example.org`
durch die eigene Adresse ersetzen.

Ohne Schlüssel genügt ein Befehl. Er zeigt, was auch Besucher der Website sehen:

```powershell
(Invoke-RestMethod 'https://verzeichnis.example.org/api/v1/horses?per_page=10').data | Format-Table id, name, ueln
```

Mit Schlüssel:

1. Anmelden, `/api-keys` öffnen, Bezeichnung eintragen, **Nur ausgewählte
   Rechte** wählen, „Pferde → Lesen“ und „Kontakte → Lesen“ anhaken,
   erstellen.
2. Den angezeigten Schlüssel sofort kopieren. Er erscheint nur einmal.
3. Schlüssel und Adresse für dieses Fenster merken. Der Schlüssel wird
   abgefragt und steht so nicht im Befehlsverlauf:

   ```powershell
   $adresse = 'https://verzeichnis.example.org'
   $kopf = @{ Authorization = 'Bearer ' + (Read-Host 'Schlüssel') }
   ```

4. Die ersten zehn Pferde abrufen:

   ```powershell
   (Invoke-RestMethod "$adresse/api/v1/horses?per_page=10" -Headers $kopf).data | Format-Table id, name, ueln
   ```

5. Mit einer `id` daraus den Stammbaum holen:

   ```powershell
   Invoke-RestMethod "$adresse/api/v1/horses/42/pedigree" -Headers $kopf | ConvertTo-Json -Depth 20
   ```

6. Wird der Schlüssel nicht mehr gebraucht: unter `/api-keys` widerrufen. Das
   wirkt sofort.

| Was passiert | Woran es liegt |
|---|---|
| `401 unauthorized` | Schlüssel falsch kopiert, abgelaufen oder widerrufen. Neuen ausstellen. |
| `401`, obwohl der Schlüssel stimmt, oder nur öffentliche Angaben trotz Schlüssel | Der Webserver reicht den `Authorization`-Header nicht an PHP weiter (bei manchen Hostern unter CGI/FastCGI). Beim Hoster nachfragen. |
| `401 guest_access_off` | Der Betreiber zeigt diesen Bereich nur angemeldeten Benutzern. Einen Schlüssel verwenden, oder als Administrator unter `/admin/groups` der Gruppe „Gast (Öffentlich)“ das Lesen erlauben. Das öffnet auch die Website. |
| `429 too_many_requests` | Mehr als 120 Abrufe in einer Minute ohne Schlüssel. Nach der Zeit in `Retry-After` weitermachen. |
| `400 invalid_parameter` | Eine Angabe ist unbrauchbar. Das Feld `parameter` nennt sie. |
| `403 forbidden` | Dem Schlüssel oder seinem Besitzer fehlt das Recht, das in `detail` steht. |
| `404` bei einer `id`, die es gibt | Der Datensatz ist nicht veröffentlicht. |
| `404 unknown_address` unter `/api/v1/addons/` | Das Addon ist nicht eingeschaltet oder zu alt. |
| `200`, aber leere Liste | Kein Treffer, nichts veröffentlicht, oder `page` liegt hinter der letzten Seite. |
| `breeder`, `owner` sind `null` | Dem Schlüssel fehlt „Kontakte → Lesen“. |
| `contact_details` ist `null` | Der Kontakt hat nicht zugestimmt, siehe [Private Kontaktdaten](#private-kontaktdaten). |

## Regeln von `/api/v1`

### Was gleich bleibt

Adressen, Felder und ihre Bedeutung ändern sich in `/api/v1` nicht mehr. Dazukommen
dürfen neue Adressen, neue Felder und neue Fehlerkennungen: Ein Programm muss
Unbekanntes übergehen. Jede andere Änderung bekäme `/api/v2`, und `/api/v1`
liefe daneben weiter.

### Antworten

Einzelne Datensätze stehen in `data`, Listen in `data` mit `meta`:

```json
{ "data": [], "meta": { "page": 1, "per_page": 50, "total_pages": 0, "total": 0 } }
```

`page` beginnt bei `1`, `per_page` geht von `1` bis `100` (Standard `50`), ohne
Schlüssel bis `50`.
Hinter der letzten Seite ist `data` leer. Ein Programm blättert also, bis
`page` gleich `total_pages` ist.

### Fehler

Alle Fehler haben die Form nach
[RFC 9457](https://www.rfc-editor.org/rfc/rfc9457), mit dem Typ
`application/problem+json`:

```json
{
  "type": "about:blank",
  "title": "Bad Request",
  "status": 400,
  "detail": "Parameter \"q_sex\" muss einer dieser Werte sein: stallion, mare, gelding.",
  "code": "invalid_parameter",
  "parameter": "q_sex"
}
```

Programme werten `code` aus, `detail` ist für Menschen und kann sich ändern.

| Status | `code` | Bedeutung |
|---|---|---|
| 400 | `invalid_parameter` | unbrauchbare Angabe, `parameter` nennt sie |
| 401 | `unauthorized` | Schlüssel ist unbekannt, abgelaufen oder widerrufen, oder er fehlt, wo er nötig ist |
| 401 | `guest_access_off` | der Betreiber zeigt diesen Bereich ohne Anmeldung nicht |
| 403 | `forbidden` | dem Schlüssel fehlt ein Recht |
| 404 | `not_found` | nicht vorhanden oder nicht veröffentlicht; die API unterscheidet das nicht |
| 404 | `unknown_address` | diese Adresse gibt es nicht, oder die `id` ist keine Zahl |
| 405 | `method_not_allowed` | die API liest nur, erlaubt ist `GET` |
| 429 | `too_many_requests` | zu viele Abrufe ohne Schlüssel, `Retry-After` nennt die Sekunden |
| 500 | `internal_error` | Fehler im Programm, steht im Fehlerprotokoll des Servers |
| 503 | `maintenance`, `database_unavailable`, `setup_required` | gerade nicht erreichbar, später erneut versuchen |

Eigene Kennungen hat nur [`/api/v1/stats`](#grenzen-und-fehler).

Eine leere Angabe (`q_sex=`) gilt als nicht gesetzt. Unbekannte Namen werden
nicht beanstandet, weil Addons eigene Filter mitbringen.

### Umstieg von den Adressen ohne Version

| Bisher | Unter `/api/v1` |
|---|---|
| `/api/horses` | `/api/v1/horses` |
| Filter `name`, `ueln`, `status`, `deceased=1` | `q_name`, `q_ueln`, `q_status`, `q_status=deceased` |
| Filter `deceased=0` | keine Entsprechung, das Feld `is_deceased` auswerten |
| Filter `color` (Teil des Werts) | `q_color` (**genauer** Wert aus `/api/v1/horses/filters`) |
| `/api/horses/show?ueln=…` | `/api/v1/horses?q_ueln=…`, danach `/api/v1/horses/{id}` |
| `/api/stats` | `/api/v1/stats` |
| `per_page=all` | blättern, höchstens `100` je Seite |
| Fehler `{"error", "message"}` | `{"code", "detail", …}` |
| falscher Filterwert wird übergangen | `400 invalid_parameter` |
| fehlendes Recht: leere Liste oder `404` | `403 forbidden` |

## Ohne Schlüssel

Unter `/api/v1` bekommt ein Programm ohne Schlüssel genau das, was die Website
Besuchern ohne Anmeldung zeigt. Eine App kann also ohne Anmeldung starten.

- **Es gilt die Gruppe „Gast (Öffentlich)“** unter `/admin/groups`, für Website
  und API gemeinsam. Nimmt der Betreiber ihr „Pferde → Lesen“, antwortet die API
  mit `401 guest_access_off`. Die App zeigt dann am besten: „Dieses Verzeichnis
  ist nur nach Anmeldung einsehbar.“
- **Private Kontaktdaten** gibt es ohne Schlüssel nie, nur Angaben, deren
  Veröffentlichung der Kontakt zugestimmt hat.
- **Vier Felder folgen ohne Schlüssel der Website:** `foreign_ueln` nennt die
  weiteren Lebensnummern aus `registrations`, falls es welche gibt. `caption`
  ist beim Hauptbild `null`. `sire` und `dam` sind `null`, wenn der verknüpfte
  Elternteil nicht veröffentlicht ist, auch wenn zusätzlich ein Name als Text
  gespeichert ist.
- **Einen Schlüssel brauchen weiter** die Liste aller Kontakte
  (`/api/v1/contacts`), die Zeitreihen und die Adressen ohne Version. Einzelne
  Kontakte erreicht die App über das Pferd.
- **Höchstens 120 Abrufe je Minute** und Anschluss, danach `429` mit
  `Retry-After`. Mit Schlüssel gibt es diese Grenze nicht. Gezählt wird je
  IPv4-Adresse oder IPv6-/64 in der Tabelle `api_guest_requests`, auch bei
  gleichzeitigen Abrufen genau; die Zeile
  verschwindet mit der nächsten Minute, in der jemand ohne Schlüssel abruft.
- **Nicht zweimal laden:** Jede Antwort trägt einen `ETag`. Schickt die App ihn
  beim nächsten Mal als `If-None-Match` mit, kommt ein leeres `304`, solange
  sich nichts geändert hat.

Steht die Website hinter einem Reverse-Proxy, muss `TRUSTED_PROXIES` gesetzt
sein ([security.md](security.md#reverse-proxy---client-ip-erkennung-srcsecurityclientipphp)).
Sonst teilen sich alle Besucher eine Grenze.

Ein mitgeschickter, aber ungültiger Schlüssel ergibt immer `401 unauthorized`,
nie die öffentliche Sicht.

## Authentifizierung

Mehr als die öffentliche Sicht gibt es nur mit einem gültigen API-Schlüssel. Er
wird als Bearer-Token im `Authorization`-Header übergeben:

```bash
curl -H "Authorization: Bearer hv_..." "https://example.org/api/v1/horses"
```

Mit einem ungültigen Schlüssel antwortet die API mit `401`, dem Header
`WWW-Authenticate: Bearer realm="api"` und der Kennung `unauthorized` (in
`code`, bei den Adressen ohne Version in `error`).

**Bewusst kein `?api_key=`-Parameter:** Query-Parameter landen in
Server-Logfiles, `Referer`-Headern und der Browser-History. Aus demselben
Grund akzeptiert auch der Cron-Endpunkt sein Secret nur noch per Header
([#114](https://github.com/Celestial0579/Hengstverzeichnis_Framework/issues/114)).

### Schlüssel verwalten

Jeder angemeldete Benutzer verwaltet seine eigenen Schlüssel unter
**`/api-keys`** (auch als Kachel „🔑 API-Schlüssel" im Dashboard):

- **Maximal 5 gültige Schlüssel** je Benutzer. Abgelaufene zählen nicht mit —
  sonst wäre nach zwei Jahren kein neuer mehr ausstellbar, ohne vorher
  aufzuräumen (#340).
- **Jeder Schlüssel läuft ab**, spätestens zwei Jahre nach der Ausstellung.
  Die Frist verlängert sich **nicht** durch Benutzung. Läuft ein Schlüssel in
  weniger als 30 Tagen ab, tragen die Antworten `X-Api-Key-Expires-At` und
  `X-Api-Key-Expires-In-Days`; danach antwortet die API mit demselben `401`
  wie auf einen unbekannten Schlüssel.
- Der Klartext-Schlüssel wird **genau einmal** direkt nach dem Anlegen
  angezeigt. Gespeichert wird nur sein SHA-256-Hash - er kann später nicht
  erneut abgerufen werden (wie die 2FA-Backup-Codes). Geht er verloren:
  widerrufen und einen neuen anlegen.
- Ein Widerruf wirkt sofort für alle Anwendungen, die den Schlüssel nutzen.

### Rechtemodell

Die effektiven Rechte eines Schlüssels sind die **Schnittmenge** aus

1. den **aktuellen** Rechten seines Besitzers (Gruppen bzw. `admin`) und
2. dem beim Anlegen gewählten **Scope** des Schlüssels.

Daraus folgt beides bewusst:

- Ein Schlüssel kann **nie mehr** als sein Besitzer. Verliert der Besitzer ein
  Recht, verliert der bereits ausgegebene Schlüssel es im selben Moment mit -
  es wird nichts eingefroren, was beim Anlegen galt.
- Ein Schlüssel kann bewusst **weniger** dürfen (Least Privilege), z. B. ein
  reiner Lese-Schlüssel für ein Drittsystem, obwohl der Besitzer selbst
  Schreibrechte hat. Für Pferde ist `horses.view` das relevante Recht,
  für die Kontaktnamen darin zusätzlich `contacts.view` (siehe unten), für
  Zeitreihen das eigene Recht `stats.view`.

### Private Kontaktdaten

E-Mail, Telefon, Mobilnummer, Anschrift und Ansprechpartner stehen nur in
`/api/v1/contacts/{id}`, im Feld `contact_details`. Es ist gefüllt, wenn

- der Kontakt der Veröffentlichung zugestimmt hat (`contact_public`; dann
  stehen die Angaben auch auf der Website), **oder**
- beim Anlegen des Schlüssels „Kontakte → Intern lesen“ (`contacts.internal`)
  **einzeln angehakt** wurde und der Besitzer das Recht noch hat.

„Alle meine aktuellen Rechte“ genügt dafür nicht, auch nicht bei einem
Administrator. So gibt kein bereits ausgestellter Schlüssel nach einem Update
plötzlich private Daten heraus. Die interne Notiz und nicht veröffentlichte
Kontakte gibt die API nie aus.

## Sicherheits-/Sichtbarkeitsmodell

Die API liefert **ausschließlich Felder, die auch über die öffentlichen
Seiten** (`/katalog`, `/horse?id=...`, `/kontakt?id=...`) einsehbar sind.
Ausnahmen sind [private Kontaktdaten](#private-kontaktdaten) mit
ausdrücklichem Recht und die Zeitreihen. Im Einzelnen:

- Nur veröffentlichte Pferde (`is_published`); gelöschte (`deleted_at`)
  erscheinen nie - genau wie im HTML-Katalog.
- Dieselbe Filterung gilt für **verknüpfte** Datensätze: `breeder`/`owner`
  stammen nur aus veröffentlichten Personen; ein unveröffentlichter
  verknüpfter Elternteil fällt auf den Freitext-Namen (`sire_name`/
  `dam_name`) zurück, ohne Schlüssel ist er wie auf der Pferdeseite `null`.
  Das Feld `breeding_station` ist `null`, wenn die verknüpfte Deckstation
  unveröffentlicht oder gelöscht ist - auch dann, wenn im Backend ein Name
  gepflegt ist (die denormalisierte Namenskopie wird bewusst unterdrückt,
  damit sie kein Leck bildet); reiner Freitext ohne Stations-Verknüpfung
  bleibt erhalten.
- **Kontaktnamen verlangen `contacts.view`** (Audit N7). `breeder`, `owner`
  und `breeding_station` sind `null`, wenn dem Schlüssel „Kontakte → Lesen“
  fehlt – beim Besitzer oder im Scope. Dieselbe Regel wie im Katalog, dort
  für den Besucher. Die Feldmenge bleibt gleich, und reiner Freitext einer
  Deckstation ohne Verknüpfung bleibt erhalten. Ein Schlüssel mit dem Scope
  nur „Pferde → Lesen“ bekommt die Namen also nicht; Scopes lassen sich
  nicht nachträglich ändern, dafür einen neuen Schlüssel mit beiden Rechten
  ausstellen.
- Fehlt dem Schlüssel ein Recht (beim Besitzer oder im Scope), antwortet
  `/api/v1` mit `403`, bevor es nachsieht, ob es den Datensatz gibt. Bei den
  Adressen ohne Version liefert `GET /api/horses` eine
  **leere Liste mit `200`** (kein `403`) und `GET /api/horses/show` ein
  `404` - die API verrät dann nicht, ob Daten existieren.
- **Kein Wildcard-CORS mehr.** Seit der Schlüsselpflicht wird kein
  `Access-Control-Allow-Origin: *` gesetzt: ein Schlüssel gehört nicht in
  Browser-JavaScript, wo ihn jeder Besucher auslesen könnte. Serverseitige
  Aufrufe - der vorgesehene Weg für Drittsysteme - unterliegen keiner
  Same-Origin-Policy und sind davon nicht betroffen. Wer die Daten im Browser
  braucht, kapselt die API hinter einem eigenen Backend-Proxy.
- Antworten auf einen Schlüssel tragen `Cache-Control: no-store`, damit
  rechtegebundene Inhalte nicht in gemeinsam genutzten Proxy-Caches landen.
  Ohne Schlüssel steht dort `private, no-cache`: Das Programm darf die Antwort
  behalten, muss aber jedes Mal nachfragen. So verschwindet ein
  zurückgezogenes Pferd sofort.
- Mit Schlüssel und im Katalog gibt es keine Abrufgrenze, ohne Schlüssel
  [120 je Minute](#ohne-schlüssel).

## `GET /api/openapi`

Beschreibung aller Adressen, Parameter und Antworten nach **OpenAPI 3.1**, immer
ohne Schlüssel abrufbar. Damit zeigen Programme wie Swagger UI,
Postman oder Insomnia die API an („Import“ → Adresse
`https://verzeichnis.example.org/api/openapi`), und Generatoren bauen daraus
fertigen Code für eine App.

Die Datei liegt im Quelltext unter `src/Api/openapi.json` und nennt weder Name
noch Version der Installation; `info.version` ist die Fassung der
Beschreibung. Dazu kommen die Adressen der eingeschalteten Addons.

Eigene Adressen und Rechte: [Eine Adresse und ein Recht
ergänzen](#eine-adresse-und-ein-recht-ergänzen).

## `GET /api/v1/horses`

Liste und Suche mit denselben Filtern wie die Katalogseite `/katalog`, auch denen der
Addons. App und Website finden dasselbe. Alle gesetzten Filter gelten
zusammen. Die Felder eines Pferds zeigt das [Beispiel](#felder-eines-pferds).

| Parameter | Beschreibung |
|---|---|
| `search` | Suchbegriff über alle Felder des Katalogs |
| `q_name`, `q_ueln`, `q_breed`, `q_description` | Teil des Werts |
| `q_color` | **genaue** Farbbezeichnung aus `/api/v1/horses/filters` |
| `q_sex` | `stallion`, `mare` oder `gelding` |
| `q_status` | `active`, `inactive` oder `deceased` |
| `q_sire`, `q_dam` | Teil von Name oder Lebensnummer des Elternteils |
| `q_breeder`, `q_owner`, `q_keeper`, `q_station` | Teil des Namens; ohne `contacts.view` → `403 forbidden` |
| `birth_year_from`/`_to`, `death_year_from`/`_to` | Jahre |
| `birth_date_from`/`_to` | `JJJJ-MM-TT` |
| `height_from`/`_to` | Stockmaß in cm |
| `page`, `per_page` | Seite und Einträge je Seite, höchstens `100`, ohne Schlüssel `50` (Standard `50`) |

```bash
curl -H "Authorization: Bearer hv_..." \
  "https://example.org/api/v1/horses?q_status=active&birth_year_from=2015&per_page=25"
```

Anders als im Katalog wird ein unbrauchbarer Wert nicht übergangen, sondern
mit `400` abgelehnt.

### Felder eines Pferds

```json
{
  "data": [
    {
      "id": 42,
      "name": "Quantum",
      "ueln": "DE001TESTM01",
      "foreign_ueln": null,
      "birth_year": 2015,
      "birth_date": "2015-06-13",
      "birth_date_precision": "day",
      "color": "Rappe",
      "sex": "stallion",
      "breed": "Trakehner",
      "height_cm": 146,
      "status": "active",
      "is_deceased": false,
      "death_year": null,
      "image_url": "/media/horse-image?id=42&v=3f2a9c1b7d4e",
      "breeding_station": "Gestüt Musterhof",
      "sire": { "id": 17, "name": "Quantensprung", "ueln": "DE002TESTM02" },
      "dam": null,
      "breeder": "Max Mustermann",
      "owner": "Erika Musterfrau",
      "profile_url": "/horse?id=42"
    }
  ],
  "meta": { "page": 1, "per_page": 25, "total_pages": 1, "total": 1 }
}
```

`image_url` ist eine undurchsichtige Adresse. Sie trägt eine Version
(`&v=…`), die sich mit dem Foto ändert; unter ihr darf ein Browser das Bild
lange zwischenspeichern. Die Adresse bitte unverändert übernehmen und nicht
aus der ID nachbauen.

`birth_date_precision` sagt, wie genau `birth_date` ist. Bei `year` ist nur das
Jahr bekannt, Monat und Tag sind Platzhalter, meist der 1. Januar. Ein Programm
zeigt dann nur das Jahr an, wie die Website. Bei `day` stimmt das ganze Datum.

`sire.id` und `dam.id` führen zum Elternteil. Sie sind `null`, wenn er nur als
Text hinterlegt oder nicht veröffentlicht ist. Bei den Adressen ohne Version
fehlt dieses Feld.

## `GET /api/v1/horses/filters`

Auswahllisten für die Suche: `colors` und `breeds`, die bei veröffentlichten
Pferden vorkommen, dazu die festen Werte `sexes` und `statuses`.

## `GET /api/v1/horses/{id}`

Ein Pferd über seine `id` aus der Liste, mit denselben Feldern und drei
weiteren:

| Feld | Inhalt |
|---|---|
| `description` | Beschreibung, wie sie im Backend erfasst ist |
| `castration_date` | Datum der Kastration |
| `registrations` | weitere Lebensnummern, in der Reihenfolge der Detailseite |

Mit einer Lebensnummer zuerst suchen: `/api/v1/horses?q_ueln=…`. Viele Pferde
haben keine, deshalb ist die `id` der Schlüssel.

## `GET /api/v1/horses/{id}/pedigree`

Stammbaum eines Pferds, `generations` von `1` bis `5` (Standard `3`).

```json
{
  "data": {
    "id": 42, "name": "Quantum", "ueln": "DE001TESTM01", "birth_year": 2015,
    "color": "Rappe", "is_placeholder": false,
    "sire": {
      "id": null, "name": "Quantensprung", "ueln": null, "birth_year": null,
      "color": null, "is_placeholder": true, "sire": null, "dam": null
    },
    "dam": null
  },
  "meta": { "generations": 3 }
}
```

`is_placeholder: true` heißt: Der Vorfahre ist nur als Text hinterlegt, ohne
eigenen Datensatz. Ein verknüpfter, aber nicht veröffentlichter Vorfahre
fehlt (`null`), auch seine `id` steht nirgends.

## `GET /api/v1/horses/{id}/media`

Fotos und Videos in der Reihenfolge der Detailseite. Bilder haben drei
Adressen: `image_url` (Original), `card_url` (bis 800 Bildpunkte breit) und
`thumb_url` (bis 320). Videos liegen bei einem anderen Anbieter und haben nur
`video_url`.

Die Bildadressen prüfen beim Abruf die **Gastrechte der Website**, nicht den
Schlüssel. Dürfen Gäste keine Pferde sehen, kommt auch die App nicht an die
Bilder.

## `GET /api/v1/horses/{id}/contacts`

Züchter, Besitzer, Halter und Deckstationen eines Pferds, so wie sie auf seiner
Seite stehen:

```json
{
  "data": [
    {
      "role": "owner", "id": 7, "name": "Erika Musterfrau",
      "from_year": 2018, "until_year": null, "origin_country": null,
      "station_id": 9, "station_name": "Gestüt Musterhof"
    }
  ]
}
```

`role` ist `station` (aktuelle Deckstation), `breeder`, `owner` oder `keeper`.
Mit `id` und `station_id` geht es unter `/api/v1/contacts/{id}` weiter; sie sind
`null` bei reinem Text. Nicht veröffentlichte Kontakte fehlen ganz, Anschrift,
Telefon und E-Mail stehen hier nie. `origin_country` nennt die Herkunft nur,
wenn weder ein Name noch eine Station dasteht, auch mit Schlüssel.

## `GET /api/v1/contacts`

Nur mit Schlüssel. Veröffentlichte Kontakte, seitenweise: `id`, `name`, `city`, `state`,
`country`, `website`, `is_breeder`, `profile_url`. **Nie** E-Mail, Telefon
oder Anschrift. Parameter: `search` (Teil von Name oder Ort), `is_breeder`
(`0`/`1`), `page`, `per_page` (höchstens `100`).

## `GET /api/v1/contacts/{id}`

Ein Kontakt mit den Feldern der Liste und zusätzlich:

| Feld | Inhalt |
|---|---|
| `contact_public` | Hat der Kontakt der Veröffentlichung zugestimmt? |
| `contact_details` | E-Mail, Telefon, Anschrift … oder `null`, siehe [Private Kontaktdaten](#private-kontaktdaten) |
| `horses` | veröffentlichte Pferde, je Rolle (`breeder`, `owner`, `keeper`, `station`) eine Zeile, höchstens 200; `null` ohne `horses.view` |
| `horses_truncated` | `true`, wenn es mehr als 200 sind |

`contact_details.address` ist die Anschrift als alter Freitext. Sobald Straße,
Hausnummer oder PLZ gepflegt sind, ist sie `null`, außer für Schlüssel mit
ausdrücklichem `contacts.internal`.

## Adressen der Addons

Eingeschaltete Addons können eigene Adressen mitbringen. Sie beginnen mit
`/api/v1/addons/` und dem Namen des Addons, und es gelten dieselben Regeln wie
für alle anderen. Welche es auf einer Installation gibt, steht dort in
`/api/openapi`.

| Addon | Adresse | Inhalt | Rechte |
|---|---|---|---|
| `zuchtschau-ergebnisse` ab 1.4.0 | `/api/v1/addons/zuchtschau-ergebnisse/horses/{id}/results` | Zuchtschau- und Körungsergebnisse mit Teilwertungen | `horses.view` |

Selbst eine anbieten: [Adressen in der
JSON-API](plugin-development.md#adressen-in-der-json-api-168).

## `GET /api/horses`

Ältere Adresse, bleibt unverändert. Liste aller öffentlich sichtbaren Pferde, optional gefiltert und paginiert.

**Query-Parameter (alle optional):**

| Parameter | Beschreibung |
|---|---|
| `search` | Volltextsuche über Name, UELN, ausländische UELN |
| `name` | Teilstring-Suche im Namen |
| `ueln` | Teilstring-Suche über UELN/ausländische UELN |
| `color` | Teilstring-Suche in der Farbbezeichnung |
| `status` | Exakt `active` oder `inactive` (Zuchtstatus) |
| `deceased` | `0` (nur lebende) oder `1` (nur verstorbene) |
| `birth_year_from` / `birth_year_to` | Geburtsjahr-Bereich |
| `page` | Seite (Standard `1`) |
| `per_page` | `10`/`25`/`50`/`100`/`all` (Standard `50`) |

Bewusst ein kleiner Filtersatz. Alle Filter der Katalogseite bietet
[`/api/v1/horses`](#get-apiv1horses).

> **Breaking in 0.x (Status-Split, #188):** Das Response-Feld `status` liefert
> nur noch den Zuchtstatus (`active`/`inactive`) und nie mehr `deceased`; der
> Lebensstatus steht in den neuen Feldern `is_deceased`/`death_year`. Ein
> Filter `status=deceased` fällt wie jeder unbekannte Wert aus der Whitelist
> und wird ignoriert - stattdessen `deceased=1` verwenden.

**Beispiel:**

```bash
curl -H "Authorization: Bearer hv_..." \
  "https://example.org/api/horses?status=active&birth_year_from=2015&per_page=25"
```

Die Antwort sieht aus wie unter [Felder eines Pferds](#felder-eines-pferds). In
`meta` ist `total_pages` mindestens `1`, und eine zu hohe `page` liefert die
letzte Seite.

## `GET /api/horses/show?ueln=...`

Ältere Adresse, bleibt unverändert. Einzelnes Pferd über seine UELN (exakte Übereinstimmung, `ueln` oder
`foreign_ueln`). Antwortet mit `404` und
`{"error":"not_found","message":"..."}`, falls keine Übereinstimmung
existiert, oder `400` und `{"error":"missing_ueln","message":"..."}`, falls
der Parameter fehlt.

```json
{ "data": { "id": 42, "name": "Quantum", "...": "..." } }
```

## `GET /api/v1/stats` und `GET /api/stats`

Zeitreihen für externe Dashboards ([#270](https://github.com/Celestial0579/Hengstverzeichnis_Framework/issues/270)).
Gedacht für Grafana über eine generische JSON-Datenquelle (z. B. das
Infinity-Plugin), die Bearer-Header nativ kennt — es braucht kein eigenes
Grafana-Plugin. Beide Adressen liefern dieselben Zahlen, nur die Form der
Fehler unterscheidet sich.

### Eigenes Recht: `stats.view`

Dieser Endpunkt verlangt **zusätzlich** zum Schlüssel das Recht
`stats.view`. Ein Katalog-Schlüssel mit `horses.view` bekommt hier `403`.

Das ist Absicht: Die Zahlen sind betriebsintern — DSGVO-Anfragen,
Login-Fehlversuche, Benutzer- und Schlüsselbestand. Ein offener oder nur
katalogweit geschützter Endpunkt verriete einem Angreifer, ob seine Versuche
ankommen. Das Modul `stats` ist **in keiner Standardgruppe vorbelegt**; der
Betreiber vergibt es bewusst (Benutzergruppen → Statistik-Schnittstelle →
Lesen). Ein `admin` hat es wie alles andere ohnehin.

### Parameter

| Parameter | Pflicht | Bedeutung |
|---|---|---|
| `metric` | ja¹ | Welche Reihe. Unbekannter Wert → `400 unknown_metric` mit Liste. |
| `from`, `to` | nein | `JJJJ-MM-TT`, beide **einschließlich**. Standard: die letzten 30 Tage bis heute. |
| `interval` | nein | `day` (Standard), `week` (ab Montag, ISO-8601) oder `month`. |
| `filter` | nein | Wertfilter, nur bei Reihen mit Filterspalte. Sonst `400 filter_not_supported`. |

¹ Ohne `metric` liefert der Endpunkt den **Katalog** der verfügbaren Reihen —
so lässt sich die Datenquelle einrichten, ohne hier nachzuschlagen.

### Reihen

| `metric` | zählt | `filter` |
|---|---|---|
| `horses.created` | angelegte Pferde (ohne gelöschte) | — |
| `horses.published` | angelegte Pferde, die **heute** veröffentlicht sind | — |
| `gdpr_requests.created` | DSGVO-Anfragen | `info`, `deletion` |
| `audit_logs.created` | Audit-Ereignisse | Kategorie, z. B. `security` |
| `login_attempts.created` | fehlgeschlagene Anmeldeversuche | Typ, z. B. `login` |
| `api_keys.created` | ausgestellte API-Schlüssel | — |
| `api_keys.last_used` | zuletzt benutzte API-Schlüssel | — |
| `users.created` | angelegte Benutzerkonten | — |

`horses.published` gruppiert nach **Anlage**-Datum, nicht nach
Veröffentlichungsdatum: Das Schema führt keinen Zeitstempel fürs
Veröffentlichen. Die Reihe beantwortet also „wie viele der damals angelegten
Pferde sind heute öffentlich“ — nicht „wann wurde veröffentlicht“.

### Antwort

```json
{
  "data": [
    { "bucket": "2026-08-14", "value": 3 },
    { "bucket": "2026-08-15", "value": 0 },
    { "bucket": "2026-08-16", "value": 7 }
  ],
  "meta": {
    "metric": "horses.created",
    "label": "Angelegte Pferde (ohne gelöschte)",
    "interval": "day",
    "from": "2026-08-14",
    "to": "2026-08-16",
    "filter": null,
    "buckets": 3,
    "total": 10
  }
}
```

**Lücken sind mit `0` gefüllt.** Ohne das zieht Grafana eine Linie vom letzten
Datenpunkt zum nächsten und überspringt die leeren Tage — ein Tag ohne
Anmeldeversuche sähe aus wie ein Tag, den es nicht gab.

### Grenzen und Fehler

Eine Antwort umfasst höchstens **1500 Kübel**. Darüber `400 range_too_large`
mit dem Hinweis, den Zeitraum zu verkürzen oder gröber zu gruppieren — die
Lückenfüllung erzeugt die Zeilen sonst auch dann, wenn gar keine Daten
vorliegen.

Ungültige Angaben werden **abgewiesen statt still ersetzt**: `invalid_date`
(kein `JJJJ-MM-TT`, auch `2026-02-31` oder `yesterday`), `invalid_range`
(`from` nach `to`), `unknown_metric`, `unknown_interval`,
`filter_not_supported`. Ein Dashboard soll nach einem Tippfehler nichts
anzeigen, statt plausible falsche Zahlen zu zeigen.

`metric` und `interval` werden nie in SQL eingesetzt, sondern als Schlüssel in
feste Definitionen nachgeschlagen; Zeitgrenzen und Filterwert gehen als
gebundene Parameter in Prepared Statements.

### Grafana einrichten (Infinity-Datenquelle)

1. Datenquelle *Infinity* anlegen, Authentifizierung → *Bearer Token*, Wert:
   der unter `/api-keys` erzeugte Schlüssel (Scope auf `stats.view` begrenzen).
2. Query-Typ *JSON*, URL z. B.
   `https://<host>/api/v1/stats?metric=horses.created&interval=week`.
3. *Rows/Root selector*: `data`, Spalten `bucket` (Format `Time`, `YYYY-MM-DD`)
   und `value` (`Number`).
4. Zeitraum aus dem Dashboard durchreichen: `from`/`to` als
   `${__from:date:YYYY-MM-DD}` bzw. `${__to:date:YYYY-MM-DD}`.

### Warum kein Prometheus-`/metrics` und keine Historien-Tabelle

Ein Prometheus-Exporter brächte ein weiteres Composer-Paket und ein eigenes
Auth-Modell neben dem vorhandenen Bearer-Mechanismus; der JSON-Weg fügt sich
in beides ein. Und die Zeitstempel für die interessanten Verläufe stehen
längst in den Fachtabellen — eine zweite, redundante Ablage müsste befüllt,
überwacht und aufgeräumt werden und wäre nach einem Rollback still
unvollständig. Reicht die Tagesauflösung nicht mehr, ist das der Moment für
einen Sammler; vorher nicht.

## Eine Adresse und ein Recht ergänzen

Für Entwickler. Das Beispiel ergänzt `/api/v1/horses/{id}/registrations` mit
den weiteren Lebensnummern eines Pferds und dazu ein eigenes Recht. Diese
Adresse gibt es nicht, sie zeigt nur den Weg. In einem Addon geht es
[einfacher](plugin-development.md#adressen-in-der-json-api-168). Für eine eigene Adresse die Namen
ersetzen und die Schritte in derselben Reihenfolge gehen.

Reicht ein vorhandenes Recht, etwa „Pferde → Lesen“, entfällt Schritt 1.

### 1. Das Recht anlegen

In `src/Permission/PermissionRegistry.php`, Bereich `horses`, unter
`'delete' => 'Löschen',`:

```php
                'registrations' => 'Weitere Lebensnummern über die API lesen',
```

Mehr ist nicht nötig: Das Recht erscheint von selbst unter `/admin/groups` und
unter `/api-keys`.

**Vorsicht bei privaten Daten.** Administratoren haben jedes neue Recht sofort,
und ein Schlüssel mit „Alle meine aktuellen Rechte“ bekommt es ohne Zutun mit.
Hängen private Daten daran, in Schritt 2 statt `requirePermission()` diese
Prüfung nehmen. Sie verlangt, dass das Recht beim Anlegen des Schlüssels
einzeln angehakt wurde:

```php
        if (!$this->apiCanExplicitly('horses', 'registrations')) {
            $this->respondJson(['error' => 'forbidden', 'message' => 'Dem Schlüssel fehlt ein einzeln angehaktes Recht.'], 403);
        }
```

### 2. Die Antwort schreiben

In `src/Controllers/ApiHorseDetailController.php` hinter die Methode `media()`:

```php
    /** GET /api/v1/horses/{id}/registrations - weitere Lebensnummern. */
    public function registrations(int $id): void {
        $this->requireApiKey();
        $this->requirePermission('horses', 'registrations');
        $this->requireVisibleHorse($id);

        $stmt = Database::getInstance()->prepare(
            'SELECT registration_number FROM horse_registrations WHERE horse_id = ? ORDER BY sort_order, id'
        );
        $stmt->execute([$id]);
        $this->respondJson(['data' => $stmt->fetchAll(\PDO::FETCH_COLUMN)]);
    }

```

Erst der Schlüssel, dann das Recht, dann die Datenbank: So verrät die Absage
nicht, ob es das Pferd gibt. Spalten immer einzeln nennen, nie `SELECT *`.

Diese Adresse verlangt immer einen Schlüssel. Zeigt die Website dieselben
Angaben schon ohne Anmeldung, statt der ersten beiden Zeilen
`$this->requireAccess('horses', 'view');` schreiben. Dann gilt ohne Schlüssel
die Gast-Gruppe.

### 3. Die Adresse eintragen

In `public/index.php` unter die Zeile mit `/api/v1/horses/{id}/media`:

```php
$router->get('/api/v1/horses/{id}/registrations', [App\Controllers\ApiHorseDetailController::class, 'registrations']);
```

### 4. Die Beschreibung ergänzen

In `src/Api/openapi.json` den ganzen Block `"/api/v1/horses/{id}/media"`
kopieren, darunter einfügen und in der Kopie ändern:

| Stelle | Neuer Wert |
|---|---|
| Adresse | `/api/v1/horses/{id}/registrations` |
| `operationId` | `listHorseRegistrationsV1` |
| `summary` | `Weitere Lebensnummern eines Pferds` |
| `description` | `Nötige Rechte des Schlüssels: horses.view und horses.registrations.` |
| `description` unter `200` | `Die Lebensnummern.` |
| `items` unter `200` | `{ "type": "string" }` |

Dazu über `"parameters"` die Zeile `"security": [ { "apiKey": [] } ],`
einfügen, und die Adresse in `tests/Unit/Api/OpenApiDateiTest.php` in
`NUR_MIT_SCHLUESSEL` ergänzen. Mit `requireAccess()` entfällt beides.

Liefert eine Adresse Objekte statt Text, gehören deren Felder nach
`components/schemas`, und jedes Feld steht dort auch in `required`.

### 5. Den Test ergänzen

In `tests/Functional/ApiOpenApiTest.php` unter die letzte Zeile mit
`/api/v1/horses/{id}/media`, je beschriebenem Status ein Abruf:

```php
            ['/api/v1/horses/{id}/registrations', $pferd, $voll, 200],
            ['/api/v1/horses/{id}/registrations', $pferd, $eng, 403],
            ['/api/v1/horses/{id}/registrations', 2000000000, $voll, 404],
            ['/api/v1/horses/{id}/registrations', $pferd, null, 401],
```

`$voll` ist ein Schlüssel mit allen Rechten des Administrators, `$eng` hat nur
„Pferde → Lesen“. Mit der Prüfung für private Daten aus Schritt 1 bekommt auch
`$voll` ein `403`; dann einen dritten Schlüssel anlegen, bei dem das Recht
einzeln genannt ist.

Eine Lebensnummer legt `bestandAnlegen()` in derselben Datei schon an. Bei
anderen Daten dort einen Datensatz ergänzen, sonst bleibt die Liste im Test
leer.

### 6. Prüfen

```bash
vendor/bin/phpunit --filter 'OpenApiDateiTest|ApiOpenApiTest'
```

Was dafür einzurichten ist, steht unter
[Tests](development.md#tests). Ohne eigene Testumgebung den Zweig hochladen und
einen Pull Request öffnen: GitHub führt dieselben Tests aus.

| Meldung | Ursache |
|---|---|
| `testRoutenUndDateiNennenDieselbenAdressen` | Schritt 3 oder 4 fehlt, oder die Adressen sind verschieden geschrieben |
| `Jede beschriebene Antwort muss hier einmal echt abgerufen werden` | In Schritt 5 fehlt ein Status |
| `… weicht von src/Api/openapi.json ab` | Antwort und Datei passen nicht zusammen, das Feld steht dabei |
| `200` statt `403` | In Schritt 2 fehlt die Rechteprüfung |

Zum Schluss die Adresse oben in die Tabelle dieser Seite und eine Zeile ins
`CHANGELOG.md` eintragen.

### 7. Das Recht vergeben

Nach dem Update der Installation:

1. Als Administrator `/admin/groups` öffnen, bei der Gruppe das neue Recht
   anhaken und speichern. Administratoren haben es schon.
2. Der Benutzer legt unter `/api-keys` einen **neuen** Schlüssel mit **Nur
   ausgewählte Rechte** an und hakt „Pferde → Lesen“ und das neue Recht an. Die
   Rechte eines vorhandenen Schlüssels lassen sich nicht ändern.
3. Mit dem neuen Schlüssel abrufen, wie unter
   [Schritt für Schritt ausprobieren](#schritt-für-schritt-ausprobieren). Ein
   Schlüssel ohne das Recht muss `403` bekommen.
4. Alten Schlüssel widerrufen, wenn ihn niemand mehr braucht.

Zurücknehmen: Haken bei der Gruppe entfernen. Das wirkt sofort auch für
Schlüssel, die es schon gibt.
