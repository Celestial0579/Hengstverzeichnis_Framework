<?php
// src/Views/admin_system_settings.php
?>
<div class="card">
    <h2>⚙️ Systemeinstellungen</h2>
    <p>Verwalten Sie globale Systemparameter, Stamm-URLs und Wartungsoptionen.</p>

    <?php if (isset($_GET['success'])): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Systemeinstellungen erfolgreich gespeichert.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['warning']) && $_GET['warning'] === 'http_unencrypted'): ?>
        <div style="background-color: var(--warning-soft-bg); color: var(--warning-fg); border: 1px solid #ffeeba; padding: 1rem; border-radius: 6px; margin-bottom: 1rem; font-weight: 500;">
            ⚠️ <strong>Sicherheits-Warnung:</strong> Die Stamm-URL wurde als unverschlüsselte HTTP-Adresse (<code>http://...</code>) gespeichert. Für eine sichere Übertragung von Zugangsdaten und Passwörtern wird die Verwendung von HTTPS (<code>https://...</code> mit SSL-Zertifikat) dringend empfohlen!
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'invalid_base_url'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Ungültiges Format der Stamm-URL. Bitte eine vollständige Adresse <strong>mit Protokoll</strong> angeben (z. B. <code>https://hengstverzeichnis.de/</code>) — zulässig sind <code>https://</code> und <code>http://</code>. Es wurden keine Änderungen gespeichert.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'trusted_proxies_invalid'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Ungültiger Eintrag bei „Vertrauenswürdige Reverse-Proxy-IPs": <code><?= htmlspecialchars($_GET['invalid_entry'] ?? '') ?></code>.
            Bitte einzelne IP-Adressen oder CIDR-Netze (z. B. <code>10.0.0.5</code> oder <code>172.16.0.0/12</code>), kommagetrennt, angeben. Stamm-URL wurde trotzdem gespeichert.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'trusted_proxies_write_failed'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            „Vertrauenswürdige Reverse-Proxy-IPs" konnten nicht gespeichert werden: <code>config/db_config.php</code> ist nicht beschreibbar. Bitte Schreibrechte im Ordner <code>config/</code> prüfen.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'tracking_domains_invalid'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Ungültiger Eintrag bei „Tracking-Domains": <code><?= htmlspecialchars($_GET['invalid_entry'] ?? '') ?></code>.
            Bitte nur vollständige <code>https://</code>-Adressen ohne Pfad, kommagetrennt, angeben (z. B. <code>https://analytics.example.com</code>). Übrige Einstellungen wurden trotzdem gespeichert.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'tracking_domains_write_failed'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            „Tracking-Domains" konnten nicht gespeichert werden: <code>config/db_config.php</code> ist nicht beschreibbar. Bitte Schreibrechte im Ordner <code>config/</code> prüfen.
        </div>
    <?php endif; ?>

    <form action="/admin/system-settings" method="POST" style="max-width: 600px;">
        <input type="hidden" name="csrf_token" value="<?= App\Router::generateCsrfToken() ?>">

        <div class="form-group">
            <label for="base_url">🌐 Stamm-URL der Webseite (z. B. https://hengstverzeichnis.de/)</label>
            <input type="url" id="base_url" name="base_url" class="form-control" placeholder="https://hengstverzeichnis.de/" value="<?= htmlspecialchars($settings['base_url'] ?? '') ?>">
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Basis-Adresse der Instanz inklusive Protokoll (`https://`) und abschließendem Slash (`/`). Wird u. a. für E-Mail-Links, Canonical URLs und Systembenachrichtigungen genutzt.
                Ohne Stamm-URL (und ohne <code>APP_URL</code> bzw. <code>TRUSTED_HOSTS</code>) werden keine Passwort-Reset-, Verifizierungs- und Adressbestätigungs-Mails verschickt.
            </small>
            <?php // Nur ein Vorschlag aus der aktuellen Anfrage (Audit M6): Das
                  // Feld wird bewusst NICHT vorbelegt - der Wert stammt aus dem
                  // Host-Header und wird erst mit dem Absenden bestätigt. ?>
            <?php $stammUrlVorschlag = trim((string)($settings['base_url'] ?? '')) === '' ? \App\Security\BaseUrl::suggestion() : null; ?>
            <?php if ($stammUrlVorschlag !== null): ?>
                <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                    Vorschlag: <code><?= htmlspecialchars($stammUrlVorschlag) ?></code>
                </small>
            <?php endif; ?>
        </div>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label for="language">🌍 Standardsprache</label>
            <select id="language" name="language" class="form-control">
                <?php foreach ($availableLocales as $code => $label): ?>
                    <option value="<?= htmlspecialchars($code) ?>" <?= ($settings['language'] ?? 'de') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Standardsprache der öffentlichen Seiten. Besucher können sie über den Sprachumschalter im Footer für ihre eigene Sitzung übersteuern.
                Die Übersetzungen jenseits von Deutsch und Englisch sind maschinell erstellt - Korrekturen von Muttersprachlern sind willkommen (siehe Kopfkommentar der jeweiligen Datei unter <code>lang/</code>). Übersetzungen im Admin-Bereich folgen schrittweise.
            </small>
        </div>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label>🌐 Aktive Sprachen</label>
            <?php
                // Aktive Sprachen (#198): abgewählte erscheinen nicht im
                // Sprachumschalter und werden bei ?lang= nicht angenommen.
                // Deutsch (Quell-/Fallback-Sprache) und die Standardsprache
                // sind immer aktiv - die Checkboxen dafür sind gesperrt
                // (disabled-Felder senden nicht mit; Translator::activeLocales()
                // erzwingt beide serverseitig ohnehin).
                $activeLocaleSet = \App\I18n\Translator::activeLocales($settings);
                $defaultLanguage = $settings['language'] ?? 'de';
            ?>
            <div style="display: flex; flex-wrap: wrap; gap: 0.4rem 1.2rem;">
                <?php foreach ($availableLocales as $code => $label): ?>
                    <?php $locked = $code === 'de' || $code === $defaultLanguage; ?>
                    <label style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 400;">
                        <input type="checkbox" name="active_locales[]" value="<?= htmlspecialchars($code) ?>"
                            <?= isset($activeLocaleSet[$code]) ? 'checked' : '' ?>
                            <?= $locked ? 'disabled' : '' ?>>
                        <?= htmlspecialchars($label) ?><?= $locked ? ' 🔒' : '' ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Abgewählte Sprachen erscheinen nicht im Sprachumschalter; die Sprachdateien bleiben installiert.
                Deutsch und die Standardsprache sind immer aktiv.
            </small>

            <?php // Sprach-Addons (#344): Der Kern bringt seit v0.9 nur noch
                  // Deutsch und Englisch mit. Was fehlt, gehoert benannt - eine
                  // Sprache, die stillschweigend auf Deutsch zurueckfaellt, ist
                  // das Erste, was ein Benutzer bemerkt, und das Letzte, was
                  // jemand im Protokoll sucht. ?>
            <?php $fehlendeSprachen = \App\I18n\Translator::fehlendeSprachen($settings); ?>
            <?php if ($fehlendeSprachen !== []): ?>
                <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 0.8rem; border-radius: 4px; margin-top: 0.8rem;">
                    <strong>Für diese eingestellten Sprachen fehlt das Sprach-Addon:</strong>
                    <?= htmlspecialchars(implode(', ', $fehlendeSprachen)) ?>.
                    <br>Sie erscheinen nicht im Umschalter, und wer sie eingestellt hatte, sieht Deutsch.
                    Zu installieren unter <a href="/admin/plugins/store">Addon-Store</a> als
                    <?php $slugs = array_map(static fn(string $c): string => 'sprache-' . $c, array_keys($fehlendeSprachen)); ?>
                    <code><?= htmlspecialchars(implode('</code>, <code>', $slugs), ENT_QUOTES) ?></code>.
                </div>
            <?php endif; ?>

            <?php $herkunft = \App\I18n\Translator::localeHerkunft(); ?>
            <details style="margin-top: 0.8rem;">
                <summary style="cursor: pointer; color: var(--text-muted);">Woher kommt welche Sprache?</summary>
                <ul style="margin: 0.5rem 0 0 1.2rem; color: var(--text-muted); font-size: 0.9rem;">
                    <?php foreach (\App\I18n\Translator::knownLocales() as $code => $label): ?>
                        <li>
                            <?= htmlspecialchars($label) ?> (<code><?= htmlspecialchars($code) ?></code>) &ndash;
                            <?php if ($herkunft[$code] === 'kern'): ?>
                                im Kern enthalten
                            <?php elseif ($herkunft[$code] === 'addon'): ?>
                                <?php $abdeckung = \App\I18n\Translator::abdeckung($code); ?>
                                Addon <code>sprache-<?= htmlspecialchars($code) ?></code>,
                                <?= (int)$abdeckung['vorhanden'] ?> von <?= (int)$abdeckung['gesamt'] ?> Schlüsseln
                                <?php if ($abdeckung['vorhanden'] < $abdeckung['gesamt']): ?>
                                    <span style="color: var(--warning-fg);">&ndash; der Rest erscheint auf Deutsch</span>
                                <?php endif; ?>
                            <?php else: ?>
                                kein Sprach-Addon installiert
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </div>

        <?php // Vorschaubilder (#397). Zwei Bedingungen muessen zutreffen:
              // die Erweiterung GD ist da UND der Betreiber hat es
              // eingeschaltet. Fehlt GD, bleibt der Schalter sichtbar, aber
              // gesperrt - ein Kaestchen, das man ankreuzen kann und das
              // nichts tut, waere schlimmer als eines, das seinen Grund
              // nennt. ?>
        <?php $gd = App\Service\Thumbnails::gdVorhanden(); ?>
        <div class="form-group" style="margin-top: 1.5rem;">
            <label>🖼 Vorschaubilder für Pferdefotos</label>
            <label style="display: flex; align-items: center; gap: 0.5rem; font-weight: normal; <?= $gd ? 'cursor: pointer;' : 'cursor: not-allowed; opacity: 0.6;' ?>">
                <input type="checkbox" name="horse_thumbnails" value="1"
                       <?= ($settings['horse_thumbnails'] ?? '0') === '1' ? 'checked' : '' ?>
                       <?= $gd ? '' : 'disabled' ?>
                       style="width: 16px; height: 16px;">
                Verkleinerte Fassungen erzeugen und in Listen und Galerien ausliefern
            </label>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Standard: aus. Ohne diese Einstellung liefert das Verzeichnis überall das
                Originalfoto aus und verkleinert es nur per CSS — ein Foto aus einer
                Handykamera geht dann mit mehreren Megabyte über die Leitung, um als
                Vorschaubild dargestellt zu werden. Das Original bleibt in jedem Fall
                erhalten; die Detailansicht und der Download zeigen es unverändert.
            </small>
            <?php if (!$gd): ?>
                <div style="background: var(--warning-soft-bg, var(--surface-muted)); border-left: 3px solid var(--warning-fg, var(--text-muted)); padding: 0.6rem 0.8rem; margin-top: 0.5rem; font-size: 0.85rem;">
                    <strong>Auf dieser Installation nicht verfügbar.</strong>
                    Zum Verkleinern braucht PHP die Erweiterung <code>gd</code>; sie ist hier nicht
                    geladen. Das offizielle Docker-Image bringt sie bewusst nicht mit — ein
                    Bilddecoder liest fremde Binärdaten und ist damit eine zusätzliche
                    Angriffsfläche. Wer die Vorschaubilder will, ergänzt <code>gd</code> im
                    eigenen Image; danach lässt sich der Schalter hier setzen.
                </div>
            <?php endif; ?>
        </div>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label>👁️ Öffentliche Anzeige</label>
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: normal;">
                <input type="checkbox" name="pedigree_name_unpublished" value="1" <?= ($settings['pedigree_name_unpublished'] ?? '0') === '1' ? 'checked' : '' ?> style="width: 16px; height: 16px;">
                Unveröffentlichte Vorfahren im Stammbaum mit Name und Lebensnummer nennen
            </label>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Standard: deaktiviert, der Ast endet dann beim ersten unveröffentlichten Pferd. Eingeschaltet erscheinen
                diese Pferde ohne Link und ohne weitere Angaben. Gelöschte Pferde bleiben verborgen, Addons rechnen
                weiter nur mit veröffentlichten Pferden.
            </small>
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: normal; margin-top: 0.6rem;">
                <input type="checkbox" name="embed_horse_detail" value="1" <?= ($settings['embed_horse_detail'] ?? '0') === '1' ? 'checked' : '' ?> style="width: 16px; height: 16px;">
                Pferdeseite in der Einbettung im Rahmen öffnen
            </label>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Standard: deaktiviert, ein Klick auf ein Pferd verlässt den Rahmen. Wirkt nur auf Seiten, deren Domain für
                die Einbettung freigegeben ist.
            </small>
        </div>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label>📝 Selfservice-Registrierung</label>
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: normal;">
                <input type="checkbox" name="registration_enabled" value="1" <?= ($settings['registration_enabled'] ?? '0') === '1' ? 'checked' : '' ?> style="width: 16px; height: 16px;">
                Öffentliche Registrierung unter <code>/register</code> erlauben
            </label>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Standard: deaktiviert. Neue Konten müssen ihre E-Mail-Adresse per Link bestätigen,
                bevor die Anmeldung möglich ist. Registrierungen sind pro IP begrenzt.
            </small>
            <div style="margin-top: 0.6rem;">
                <label for="registration_default_group" style="font-size: 0.9rem;">Standard-Gruppe für neue Konten</label>
                <select id="registration_default_group" name="registration_default_group" class="form-control" style="max-width: 320px;">
                    <option value="0">— Keine Gruppe (keinerlei Rechte) —</option>
                    <?php foreach ($registrationGroups as $rGroup): ?>
                        <?php $rGroupIntern = in_array((int)$rGroup['id'], $registrationGroupsIntern ?? [], true); ?>
                        <option value="<?= (int)$rGroup['id'] ?>" <?= (string)(int)$rGroup['id'] === ($settings['registration_default_group'] ?? '0') ? 'selected' : '' ?>>
                            <?= htmlspecialchars($rGroup['name']) ?><?= $rGroupIntern ? ' ⚠ interne Einsicht' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($registrationGroupsIntern)): ?>
                    <small style="color: var(--danger-fg); display: block; margin-top: 0.3rem;">
                        ⚠ Markierte Gruppen haben „Intern lesen“ oder Bearbeitungsrechte an Pferden oder Kontakten.
                        Als Standard-Gruppe sähe jedes selbst registrierte Konto unveröffentlichte Datensätze
                        und private Kontaktdaten (E-Mail, Telefon, Anschrift).
                    </small>
                <?php endif; ?>
                <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                    Administrator und Öffentlich/Gäste sind nicht wählbar. Ohne Standard-Gruppe erhalten
                    neue Konten keinerlei Rechte (und wegen der Fail-safe-Regel eine 2FA-Pflicht) -
                    ob die gewählte Gruppe 2FA verlangt, steuern Sie unter
                    <a href="/admin/groups">Gruppen &amp; Berechtigungen</a>.
                </small>
            </div>
        </div>

        <?php if (!empty($registeredFeatures)): ?>
            <div class="form-group" style="margin-top: 1.5rem;">
                <label>✨ Sichtbarkeit von Zusatzfunktionen</label>
                <small style="color: var(--text-muted); display: block; margin-bottom: 0.5rem;">
                    Von Plugins bereitgestellte Zusatzfunktionen: „Öffentlich" sehen alle Besucher,
                    „Nur für Gruppen mit Leseberechtigung" sehen ausschließlich angemeldete Benutzer,
                    deren Gruppe die jeweilige Leseberechtigung besitzt (zuweisbar unter
                    <a href="/admin/groups">Gruppen &amp; Berechtigungen</a>; Administratoren immer).
                </small>
                <?php foreach ($registeredFeatures as $featureKey => $featureDef): ?>
                    <?php $currentVisibility = $settings[\App\Permission\FeatureRegistry::settingKey($featureKey)] ?? $featureDef['default']; ?>
                    <div style="display: flex; align-items: center; gap: 0.75rem; padding: 0.5rem 0; border-bottom: 1px solid var(--border-color);">
                        <span style="flex: 1;"><?= htmlspecialchars($featureDef['label']) ?> <code style="font-size: 0.8rem; color: var(--text-subtle);"><?= htmlspecialchars($featureKey) ?></code></span>
                        <select name="feature_visibility[<?= htmlspecialchars($featureKey) ?>]" class="form-control" style="max-width: 320px;">
                            <option value="public" <?= $currentVisibility === 'public' ? 'selected' : '' ?>>Öffentlich</option>
                            <option value="members" <?= $currentVisibility === 'members' ? 'selected' : '' ?>>Nur für Gruppen mit Leseberechtigung</option>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label for="trusted_proxies">🛡️ Vertrauenswürdige Reverse-Proxy-IPs (TRUSTED_PROXIES)</label>
            <input
                type="text"
                id="trusted_proxies"
                name="trusted_proxies"
                class="form-control"
                placeholder="z. B. 10.0.0.5,172.16.0.0/12"
                value="<?= htmlspecialchars($trustedProxies ?? '') ?>"
                <?= !empty($trustedProxiesFromEnv) ? 'disabled' : '' ?>
            >
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                <?php if (!empty($trustedProxiesFromEnv)): ?>
                    Wird aktuell über die Umgebungsvariable <code>TRUSTED_PROXIES</code> gesetzt — diese hat Vorrang und kann hier nicht überschrieben werden.
                <?php else: ?>
                    Nur nötig, wenn ein Reverse Proxy/Load Balancer vor dieser Instanz läuft (nginx, Traefik, Cloudflare, CDN des Hosters o. Ä.).
                    Kommagetrennte Liste vertrauenswürdiger Proxy-IPs/-Netze (CIDR). <strong>Ohne eigenen Reverse Proxy bitte leer lassen</strong> —
                    eine falsche Angabe erlaubt es Besuchern, ihre eigene IP-Adresse über den <code>X-Forwarded-For</code>-Header vorzutäuschen und damit
                    Login-Rate-Limiting sowie Audit-Log-Einträge zu manipulieren. Details siehe
                    <a href="https://github.com/Celestial0579/Hengstverzeichnis_Framework#reverse-proxy--client-ip-erkennung" target="_blank" rel="noopener">README</a>.
                <?php endif; ?>
            </small>
        </div>

        <?php
            // Spam-Schutz des öffentlichen DSGVO-Formulars (#258). Die Auswahl
            // enthält immer den im Kern eingebauten Anbieter; weitere kommen
            // von Addons über den Filter captcha.providers.
            $captchaProviders = \App\Security\Captcha::availableProviders();
            $activeCaptcha = \App\Security\Captcha::activeProvider($settings ?? []);
        ?>
        <div class="form-group" style="margin-top: 1.5rem;">
            <label for="captcha_provider">🛡️ Spam-Schutz (Vorgabe für alle Formulare)</label>
            <select id="captcha_provider" name="captcha_provider" class="form-control">
                <?php foreach ($captchaProviders as $slug => $label): ?>
                    <option value="<?= htmlspecialchars((string)$slug) ?>"<?= $slug === $activeCaptcha ? ' selected' : '' ?>>
                        <?= htmlspecialchars((string)$label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="form-hint">
                Gilt für alle geschützten Formulare, sofern unten nichts anderes eingestellt ist.
                Unabhängig von der Auswahl greifen immer auch das versteckte Fallenfeld und die beiden IP-Zähler.
                <?php if (count($captchaProviders) === 1): ?>
                    <br>Die eingebaute Rechenaufgabe braucht keine Schlüssel, keinen Netzzugang und keine
                    Lockerung der Content-Security-Policy — und überträgt keine Daten an Dritte, was gerade
                    auf diesem Formular zählt. Weitere Anbieter (z. B. Cloudflare Turnstile oder hCaptcha)
                    lassen sich als Addon nachrüsten.
                <?php else: ?>
                    <br>Antwortet der gewählte Anbieter nicht — etwa weil sein Addon deaktiviert wurde —,
                    greift automatisch wieder die eingebaute Rechenaufgabe. Das Formular bleibt damit
                    geschützt und für Betroffene erreichbar.
                <?php endif; ?>
            </small>
        </div>

        <?php
            // Je Formular wählbar (#351).
            //
            // Der Kern kannte bis v0.7 nur den einen Kontext 'dsgvo' - die
            // öffentlichen Formulare dieses Systems liegen aber überwiegend in
            // Addons (Kontaktanfrage, Deckanfrage, Verkaufsbörse). Genau die,
            // die Spam bekommen, konnten den vorhandenen Unterbau nicht nutzen.
            //
            // Diese Liste erscheint nur, wenn es überhaupt eine Wahl gibt -
            // also mehr als einen Anbieter. Mit nur der eingebauten Aufgabe
            // wäre sie eine Spalte identischer Auswahlfelder.
            $captchaKontexte = \App\Security\CaptchaContext::all();
        ?>
        <?php if (count($captchaProviders) > 1): ?>
        <div class="form-group" style="margin-top: 1rem; padding: 1rem; border: 1px solid var(--border); border-radius: 4px;">
            <strong>Abweichende Wahl je Formular</strong>
            <p class="form-hint" style="margin: 0.3rem 0 0.8rem 0;">
                Leer heißt: Es gilt die Vorgabe oben. Sinnvoll ist eine Abweichung vor allem beim
                DSGVO-Formular — dort machen Betroffene ihre Rechte aus Art. 15/17 geltend, und ihre
                IP-Adresse dabei an einen Drittanbieter zu übertragen ist ausgerechnet auf diesem
                Formular kaum zu rechtfertigen.
            </p>
            <?php foreach ($captchaKontexte as $kontext => $beschriftung): ?>
                <?php $gewaehlt = (string)($settings[\App\Security\CaptchaContext::settingKey((string)$kontext)] ?? ''); ?>
                <div style="display: flex; gap: 0.8rem; align-items: center; margin-bottom: 0.5rem;">
                    <label for="captcha_ctx_<?= htmlspecialchars((string)$kontext) ?>" style="flex: 1; margin: 0;">
                        <?= htmlspecialchars((string)$beschriftung) ?>
                        <code style="font-size: 0.8rem; color: var(--text-muted);"><?= htmlspecialchars((string)$kontext) ?></code>
                    </label>
                    <select id="captcha_ctx_<?= htmlspecialchars((string)$kontext) ?>"
                            name="captcha_context[<?= htmlspecialchars((string)$kontext) ?>]"
                            class="form-control" style="flex: 1;">
                        <option value="">— Vorgabe oben —</option>
                        <?php foreach ($captchaProviders as $slug => $label): ?>
                            <option value="<?= htmlspecialchars((string)$slug) ?>"<?= (string)$slug === $gewaehlt ? ' selected' : '' ?>>
                                <?= htmlspecialchars((string)$label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label for="tracking_domains">📊 Tracking-Domains (für Matomo/Google Analytics o. Ä.)</label>
            <input
                type="text"
                id="tracking_domains"
                name="tracking_domains"
                class="form-control"
                placeholder="z. B. https://www.googletagmanager.com,https://www.google-analytics.com"
                value="<?= htmlspecialchars($trackingDomains ?? '') ?>"
                <?= !empty($trackingDomainsFromEnv) ? 'disabled' : '' ?>
            >
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                <?php if (!empty($trackingDomainsFromEnv)): ?>
                    Wird aktuell über die Umgebungsvariable <code>TRACKING_DOMAINS</code> gesetzt — diese hat Vorrang und kann hier nicht überschrieben werden.
                <?php else: ?>
                    Kommagetrennte Liste von <code>https://</code>-Origins (ohne Pfad), die für den unten eingetragenen Tracking-Code in der
                    Content-Security-Policy freigeschaltet werden müssen. <strong>Ohne Eintrag hier wird der Tracking-Code vom Browser lautlos
                    blockiert</strong>, da die Policy standardmäßig nur Ressourcen von dieser Seite selbst erlaubt.
                <?php endif; ?>
            </small>
        </div>

        <div class="form-group" style="margin-top: 1.5rem;">
            <label for="tracking_code">📈 Tracking-Code (Matomo-/Google-Analytics-Snippet)</label>
            <textarea id="tracking_code" name="tracking_code" class="form-control" rows="5" placeholder="&lt;script&gt;...&lt;/script&gt;" style="font-family: monospace; font-size: 0.85rem;"><?= htmlspecialchars($settings['tracking_code'] ?? '') ?></textarea>
            <small style="color: var(--text-muted); display: block; margin-top: 0.3rem;">
                Wird unverändert vor <code>&lt;/head&gt;</code> auf jeder Seite eingefügt. Nur für vertrauenswürdigen Code von Matomo, Google Analytics
                o. Ä. verwenden — der Inhalt wird bewusst nicht escaped, damit <code>&lt;script&gt;</code>-Tags funktionieren. Denken Sie an Ihre
                DSGVO-Pflichten (z. B. Cookie-Consent), bevor Sie Tracking aktivieren.
            </small>
        </div>

        <div style="display: flex; gap: 1rem; margin-top: 2rem;">
            <button type="submit" class="btn">Speichern</button>
            <a href="/admin" class="btn btn-secondary">Zurück zum Dashboard</a>
        </div>
    </form>
</div>

<!-- Danger Zone: System Zurücksetzen -->
<div class="card" style="border: 2px solid #dc3545; background-color: var(--danger-soft-bg); margin-top: 3rem;">
    <h3 style="color: var(--danger-fg); margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem;">
        ⚠️ Danger Zone: System zurücksetzen
    </h3>
    <p style="color: var(--text-muted); font-size: 0.95rem; margin-bottom: 1.5rem;">
        Hier können Sie das gesamte System zurücksetzen. Alle Benutzer, Pferde, Kontakte, Einstellungen, Nachrichten und die Daten aller Addons werden unwiderruflich aus der Datenbank gelöscht, und alle Anmeldungen werden beendet. Erhalten bleiben das Audit-Log, die Benutzergruppen samt Berechtigungen, die installierten Addons und die Addon-Quellen. Hochgeladene Dateien (Pferdefotos, Addon-Dokumente) bleiben auf dem Server. Danach startet der <strong>Einrichtungsassistent</strong> neu.
    </p>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'reset_confirm_failed'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 0.8rem; border-radius: 4px; margin-bottom: 1rem;">
            Bestätigung fehlgeschlagen! Sie müssen exakt den Text <strong>RESET</strong> eingeben.
        </div>
    <?php endif; ?>

    <form action="/admin/reset" method="POST" style="max-width: 500px;" data-confirm="WARNUNG: Möchten Sie wirklich alle Daten einschließlich aller Addon-Daten unwiderruflich löschen? Alle Anmeldungen werden beendet." >
        <input type="hidden" name="csrf_token" value="<?= App\Router::generateCsrfToken() ?>">

        <div class="form-group">
            <label for="confirm_text" style="color: var(--danger-fg); font-weight: bold;">
                Geben Sie "RESET" ein, um das Zurücksetzen zu bestätigen:
            </label>
            <input type="text" id="confirm_text" name="confirm_text" class="form-control" placeholder="RESET" required style="border-color: var(--danger-fg);">
        </div>

        <button type="submit" class="btn" style="background-color: #c62a38;">🔥 Instanz unwiderruflich zurücksetzen</button>
    </form>
</div>
