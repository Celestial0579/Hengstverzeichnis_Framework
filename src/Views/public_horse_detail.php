<?php
// src/Views/public_horse_detail.php
/**
 * Öffentliche Pferde-Detailseite. Aufbau in fünf Karten (Reihenfolge bewusst,
 * angelehnt an gängige Pferde-Portale): 1. Hero (Foto + Identität + Steckbrief),
 * 2. Abstammung, 3. Leistung & Auszeichnungen (Plugin-Hook), 4. Zucht & Personen,
 * 5. Beschreibung (nur wenn vorhanden).
 *
 * @var array $horse
 * @var string[] $horseRegistrations Weitere Lebensnummern (#246), sortiert
 * @var array|null $pedigree
 */

/**
 * Zusatz für Links, die in der Einbettung im Rahmen bleiben sollen
 * (Option embed_horse_detail). layout_embed.php setzt <base target="_top">,
 * deshalb braucht jeder dieser Links target="_self". Einmal mit dem
 * gewünschten Zustand aufrufen, danach ohne Argument lesen.
 */
function rahmenLink(string $href, ?bool $setzen = null): string {
    static $imRahmen = false;
    if ($setzen !== null) {
        $imRahmen = $setzen;
    }
    if (!$imRahmen) {
        return 'href="' . htmlspecialchars($href) . '"';
    }
    return 'href="' . htmlspecialchars($href . (str_contains($href, '?') ? '&' : '?') . 'embed=1') . '" target="_self"';
}

function renderPedigreeNode(?array $node, int $targetLevel = 1): void {
    if (!$node) {
        echo '<div class="pedigree-box empty">' . htmlspecialchars(App\I18n\Translator::t('field.unknown')) . '</div>';
        return;
    }

    $name = htmlspecialchars($node['name']);
    $year = !empty($node['birth_year']) ? '(' . htmlspecialchars((string)$node['birth_year']) . ')' : '';
    $ueln = !empty($node['ueln']) ? '[' . htmlspecialchars((string)$node['ueln']) . ']' : '';
    $isPlaceholder = !empty($node['is_placeholder']);

    if (!empty($node['id'])) {
        $viewProfileTitle = htmlspecialchars(App\I18n\Translator::t('horse.view_profile_title', ['name' => $node['name']]));
        echo '<a ' . rahmenLink('/horse?id=' . (int)$node['id']) . ' class="pedigree-box pedigree-link-box gen-level-' . $node['depth'] . '" title="' . $viewProfileTitle . '">';
        echo '<strong style="color: var(--primary-fg); font-size: 0.95rem;">' . $name . '</strong>';
        if ($year) echo '<div class="pedigree-year">' . $year . '</div>';
        if ($ueln) echo '<div class="pedigree-year" style="font-size: 0.75rem;">' . $ueln . '</div>';
        echo '</a>';
    } else {
        echo '<div class="pedigree-box gen-level-' . $node['depth'] . ($isPlaceholder ? ' placeholder' : '') . '">';
        echo '<strong style="color: var(--text-muted); font-size: 0.95rem;">' . $name . '</strong>';
        if ($year) echo '<div class="pedigree-year">' . $year . '</div>';
        if ($ueln) echo '<div class="pedigree-year" style="font-size: 0.75rem;">' . $ueln . '</div>';
        echo '</div>';
    }
}

/**
 * Erzeugt alle Abstammungspfade einer bestimmten Tiefe in fester
 * Sire-vor-Dam-Reihenfolge, z. B. depth=2: [sire,sire], [sire,dam],
 * [dam,sire], [dam,dam].
 * @return array<int, array<int, 'sire'|'dam'>>
 */
function pedigreePaths(int $depth): array {
    if ($depth <= 0) {
        return [[]];
    }
    $paths = [];
    foreach (['sire', 'dam'] as $branch) {
        foreach (pedigreePaths($depth - 1) as $rest) {
            $paths[] = array_merge([$branch], $rest);
        }
    }
    return $paths;
}

function pedigreeAncestor(?array $pedigree, array $path): ?array {
    $node = $pedigree;
    foreach ($path as $branch) {
        $node = $node[$branch] ?? null;
        if ($node === null) {
            return null;
        }
    }
    return $node;
}

/**
 * Rendert eine unbeschriftete Generationsspalte (ab den Urgroßeltern):
 * je eine Box-Gruppe für den väterlichen und mütterlichen Zweig.
 */
function renderPedigreeGeneration(?array $pedigree, int $depth): void {
    foreach (['sire', 'dam'] as $rootBranch) {
        echo '<div class="pedigree-group">';
        foreach (pedigreePaths($depth - 1) as $subPath) {
            renderPedigreeNode(pedigreeAncestor($pedigree, array_merge([$rootBranch], $subPath)));
        }
        echo '</div>';
    }
}
?>
<div style="margin-bottom: 1rem;">
    <a <?= rahmenLink('/katalog', !empty($embed)) ?> style="color: var(--primary-fg); text-decoration: none; font-weight: 500;"><?= htmlspecialchars(App\I18n\Translator::t('common.back_to_catalog')) ?></a>
</div>

<!-- 1. Hero: Foto links, Identität & Steckbrief rechts -->
<div class="card" style="margin-bottom: 2rem;">
    <div class="horse-hero-grid">
        <div>
            <?php if (!empty($horse['image_url'])): ?>
                <?php // BEWUSST KEIN loading="lazy" (#263): Das Hero-Foto steht über dem
                      // Falz und ist auf dieser Seite das LCP-Element. Lazy-Loading würde
                      // seinen Ladestart hinter das Layout verschieben und die
                      // wahrgenommene Ladezeit damit verschlechtern statt verbessern -
                      // die Optimierung geht hier in die Gegenrichtung: fetchpriority
                      // zieht das Bild in der Warteschlange nach vorn. ?>
                <img class="horse-hero-photo" src="<?= htmlspecialchars(App\Helper\MediaUrl::horseImage($horse, 'card') ?? '') ?>" alt="<?= htmlspecialchars((string)$horse['name']) ?>" fetchpriority="high" decoding="async">
            <?php else: ?>
                <?php // Platzhalter mit festem Seitenverhältnis: ohne ihn kollabierte
                      // die Bildspalte und das ganze Raster verschob sich. ?>
                <div class="horse-hero-photo horse-photo-placeholder">
                    <span aria-hidden="true">🐴</span>
                    <span class="sr-only"><?= htmlspecialchars(App\I18n\Translator::t('horse.no_image')) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <h1 style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.6rem; margin-bottom: 0.4rem;">
                <span><?= htmlspecialchars((string)$horse['name']) ?></span>
                <?php // Zuchtstatus-Badge; seit dem Status-Split (#188) zweiwertig. ?>
                <span style="font-size: 1rem; font-weight: normal; padding: 0.3rem 0.8rem; border-radius: 20px; background-color: <?= $horse['status'] === 'active' ? 'var(--success-soft-bg)' : 'var(--danger-soft-bg)' ?>; color: <?= $horse['status'] === 'active' ? 'var(--success-fg)' : 'var(--danger-fg)' ?>;">
                    <?= htmlspecialchars(App\I18n\Translator::t($horse['status'] === 'active' ? 'status.active' : 'status.inactive')) ?>
                </span>
                <?php if (!empty($horse['is_deceased'])): ?>
                    <?php // Lebensstatus getrennt vom Zuchtstatus (#188). ?>
                    <span style="font-size: 1rem; font-weight: normal; padding: 0.3rem 0.8rem; border-radius: 20px; background-color: var(--surface-muted); color: var(--text-muted); border: 1px solid var(--border-color);">
                        ✝ <?= htmlspecialchars(App\I18n\Translator::t('status.deceased')) ?><?= !empty($horse['death_year']) ? ' ' . (int)$horse['death_year'] : '' ?>
                    </span>
                <?php endif; ?>
            </h1>

            <?php
            // Kompakte Identitätszeile: Rasse · Geschlecht · Jahrgang · Farbe.
            // Leere Felder fallen weg, damit keine verwaisten Trennpunkte entstehen.
            $identityParts = array_filter([
                (string)($horse['breed'] ?? ''),
                !empty($horse['sex']) ? App\I18n\Translator::t('value.sex.' . $horse['sex']) : '',
                !empty($horse['birth_year']) ? (string)$horse['birth_year'] : '',
                (string)($horse['color'] ?? ''),
            ], fn($p) => $p !== '');
            ?>
            <?php if (!empty($identityParts)): ?>
                <p style="color: var(--text-muted); font-size: 1.05rem; margin: 0 0 1rem;">
                    <?= htmlspecialchars(implode(' · ', $identityParts)) ?>
                </p>
            <?php endif; ?>

            <dl class="horse-facts">
                <div>
                    <dt><?= htmlspecialchars(App\I18n\Translator::t('field.ueln_full')) ?></dt>
                    <dd><?= htmlspecialchars((string)($horse['ueln'] ?: App\I18n\Translator::t('field.unknown'))) ?></dd>
                </div>
                <?php if (!empty($horseRegistrations)): ?>
                    <?php // Weitere Lebensnummern (#246) aus horse_registrations -
                          // dezent unterhalb der Haupt-UELN, eine Nummer je Zeile. ?>
                    <div>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.registrations_label')) ?></dt>
                        <dd style="color: var(--primary-fg);">
                            <?php foreach ($horseRegistrations as $i => $registrationNumber): ?>
                                <?= $i > 0 ? '<br>' : '' ?><?= htmlspecialchars((string)$registrationNumber) ?>
                            <?php endforeach; ?>
                        </dd>
                    </div>
                <?php elseif (!empty($horse['foreign_ueln'])): ?>
                    <?php // Fallback für Bestand ohne Zeilen in der Kindtabelle
                          // (z. B. per CSV-Import befülltes Kompatibilitätsfeld). ?>
                    <div>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.foreign_ueln_label')) ?></dt>
                        <dd style="color: var(--primary-fg);"><?= htmlspecialchars((string)$horse['foreign_ueln']) ?></dd>
                    </div>
                <?php endif; ?>
                <div>
                    <?php
                        // Volles Geburtsdatum (#188) wenn erfasst, sonst nur das Jahr.
                        //
                        // Seit #379 entscheidet das nicht mehr allein die
                        // Anwesenheit des Datums, sondern `birth_date_precision`.
                        // Grund: In dieser Branche ist der 1. Januar der
                        // Platzhalter fuer ein bloss bekanntes Jahr - im
                        // Altbestand traf das 887 von 1885 Pferden. "01.01.1976"
                        // behauptet einen Tag, den keine Quelle hergibt; "1976"
                        // ist die ehrliche Aussage. Das Datum bleibt gespeichert,
                        // nur die Anzeige richtet sich nach der Genauigkeit.
                        //
                        // Bewusst KEINE Heuristik auf den 1. Januar: Sie traefe
                        // die Pferde mit, die wirklich an dem Tag geboren sind.
                        //
                        // Der Rueckfall auf 'day' ist notwendig, nicht kosmetisch:
                        // Ueber `horse.detail_sections` und aus Testfixtures
                        // kommen $horse-Arrays ohne den Schluessel, und
                        // phpunit.xml stellt failOnWarning hart.
                        $genauigkeit = (string)($horse['birth_date_precision'] ?? 'day');
                        $tagesgenau = !empty($horse['birth_date']) && $genauigkeit !== 'year';
                        // Ohne birth_year, aber mit Datum: das Jahr steht im Datum.
                        $geburtsjahr = $horse['birth_year']
                            ?: (!empty($horse['birth_date']) ? (int)substr((string)$horse['birth_date'], 0, 4) : null);
                    ?>
                    <?php if ($tagesgenau): ?>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.birth_date')) ?></dt>
                        <dd><?= htmlspecialchars(date(App\I18n\Translator::t('format.date'), strtotime($horse['birth_date']))) ?></dd>
                    <?php else: ?>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.birth_year')) ?></dt>
                        <dd><?= htmlspecialchars((string)($geburtsjahr ?: App\I18n\Translator::t('field.unknown'))) ?></dd>
                    <?php endif; ?>
                </div>
                <?php if (!empty($horse['height_cm'])): ?>
                    <div>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.height')) ?></dt>
                        <dd><?= (int)$horse['height_cm'] ?> cm</dd>
                    </div>
                <?php endif; ?>
                <?php if (!empty($horse['castration_date'])): ?>
                    <?php // Kastrationsdatum (#239): nur anzeigen, wenn erfasst. ?>
                    <div>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.castration_date')) ?></dt>
                        <dd><?= htmlspecialchars(date(App\I18n\Translator::t('format.date'), strtotime($horse['castration_date']))) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if (!empty($horse['station_name']) || !empty($horse['breeding_station'])): ?>
                    <?php // Nur die AKTUELLE Deckstation als kompakter Verweis - die
                          // Historie (inkl. Kontaktweg über die Kontaktseite) steht in
                          // der Karte "Zucht & Personen", sonst stünde dieselbe Station
                          // doppelt auf der Seite. Fallback-Logik wie gehabt (#122/#151):
                          // station_name aus dem gefilterten JOIN, sonst Freitext.
                          // Ziel ist seit #336 /kontakt?id=; horses.breeding_station_id
                          // heißt weiterhin so, zeigt aber auf `contacts`. ?>
                    <div>
                        <dt><?= htmlspecialchars(App\I18n\Translator::t('field.breeding_station')) ?></dt>
                        <dd>
                            <?php if (!empty($horse['station_name']) && !empty($horse['breeding_station_id'])): ?>
                                <a href="/kontakt?id=<?= (int)$horse['breeding_station_id'] ?>" style="color: var(--primary-fg); text-decoration: underline;"><?= htmlspecialchars($horse['station_name']) ?></a>
                            <?php else: ?>
                                <?= htmlspecialchars($horse['station_name'] ?: $horse['breeding_station']) ?>
                            <?php endif; ?>
                            <?php // Keine abweichende Kopie mehr in Kleinschrift darunter
                                  // (Audit M11): Bei verknüpfter Station ist
                                  // horses.breeding_station nur der Spiegel ihres Namens
                                  // zum Speicherzeitpunkt - nach einer Umbenennung,
                                  // einem Zusammenführen oder einer DSGVO-Anonymisierung
                                  // stand hier der alte Name unter dem neuen. ?>
                        </dd>
                    </div>
                <?php endif; ?>
            </dl>
        </div>
    </div>
</div>

<!-- 2. Abstammung: Interaktiver Stammbaum (Pedigree Tree) -->
<div class="card" style="margin-bottom: 2rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem; border-bottom: 2px solid var(--border-color); padding-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; color: var(--primary-fg);"><?= htmlspecialchars(App\I18n\Translator::t('horse.pedigree_heading')) ?></h2>
            <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.pedigree_subheading')) ?></p>
        </div>

        <!-- Zoom & Level Controls -->
        <div class="aktionen stammbaum-leiste" style="background: var(--surface-muted); padding: 0.5rem; border-radius: 8px;">
            <label for="genSelect" style="font-size: 0.9rem; font-weight: bold; margin-right: 0.3rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.generations_label')) ?></label>
            <select id="genSelect" class="form-control" style="width: auto; padding: 0.3rem 0.5rem;" onchange="setGenerations(this.value)">
                <option value="2"><?= htmlspecialchars(App\I18n\Translator::t('horse.gen_2')) ?></option>
                <option value="3" selected><?= htmlspecialchars(App\I18n\Translator::t('horse.gen_3')) ?></option>
                <option value="4"><?= htmlspecialchars(App\I18n\Translator::t('horse.gen_4')) ?></option>
                <option value="5"><?= htmlspecialchars(App\I18n\Translator::t('horse.gen_5')) ?></option>
                <option value="6"><?= htmlspecialchars(App\I18n\Translator::t('horse.gen_6')) ?></option>
            </select>

            <div style="width: 1px; height: 24px; background: var(--border-color); margin: 0 0.5rem;"></div>

            <button type="button" class="btn btn-secondary" onclick="zoomPedigree(0.1)" title="<?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_in_title')) ?>" aria-label="<?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_in_title')) ?>" style="padding: 0.3rem 0.7rem;">🔍 +</button>
            <button type="button" class="btn btn-secondary" onclick="zoomPedigree(-0.1)" title="<?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_out_title')) ?>" aria-label="<?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_out_title')) ?>" style="padding: 0.3rem 0.7rem;">🔍 -</button>
            <button type="button" class="btn btn-secondary" onclick="resetZoom()" title="<?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_reset_title')) ?>" style="padding: 0.3rem 0.7rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.zoom_reset_label')) ?></button>
            <span id="zoomLevelText" aria-live="polite" style="font-size: 0.85rem; color: var(--text-muted); min-width: 45px; text-align: center;">100%</span>
        </div>
    </div>

    <!-- Pedigree Container with Zoom Wrapper -->
    <div class="pedigree-tree-container" style="overflow-x: auto; padding: 1rem 0; width: 100%; text-align: center; -webkit-overflow-scrolling: touch;">
        <div id="pedigreeCanvas" style="transform-origin: top center; transition: transform 0.2s ease, max-height 0.3s ease; display: inline-block; min-width: 800px; text-align: left;">

            <div class="pedigree-grid gen-view-3" id="pedigreeTree">

                <!-- Gen 1: Proband (Centrally aligned between Vater and Mutter) -->
                <div class="pedigree-col gen-1" style="display: flex; flex-direction: column; justify-content: center;">
                    <div class="pedigree-group" style="background: transparent; border-left: none; padding: 0;">
                        <div class="pedigree-label" style="text-align: center;"><?= htmlspecialchars(App\I18n\Translator::t('horse.proband_label')) ?></div>
                        <div class="pedigree-box main-horse" style="text-align: center; padding: 0.9rem 1rem;">
                            <strong style="font-size: 1.1rem;"><?= htmlspecialchars($horse['name']) ?></strong>
                            <div class="pedigree-year" style="color: rgba(255,255,255,0.85); margin-top: 0.2rem;"><?= $horse['birth_year'] ? '(' . htmlspecialchars((string)$horse['birth_year']) . ')' : '' ?></div>
                            <?php if (!empty($horse['ueln'])): ?>
                                <div style="font-size: 0.75rem; color: rgba(255,255,255,0.8); margin-top: 0.2rem;"><?= htmlspecialchars($horse['ueln']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Gen 2: Eltern (Vater & Mutter) -->
                <div class="pedigree-col gen-2">
                    <div class="pedigree-group">
                        <div class="pedigree-label"><?= htmlspecialchars(App\I18n\Translator::t('horse.sire_label')) ?></div>
                        <?php renderPedigreeNode($pedigree['sire'] ?? null); ?>
                    </div>
                    <div class="pedigree-group">
                        <div class="pedigree-label"><?= htmlspecialchars(App\I18n\Translator::t('horse.dam_label')) ?></div>
                        <?php renderPedigreeNode($pedigree['dam'] ?? null); ?>
                    </div>
                </div>

                <!-- Gen 3: Großeltern -->
                <div class="pedigree-col gen-3">
                    <div class="pedigree-group">
                        <div class="pedigree-label"><?= htmlspecialchars(App\I18n\Translator::t('horse.grandsire_paternal')) ?></div>
                        <?php renderPedigreeNode($pedigree['sire']['sire'] ?? null); ?>
                        <div class="pedigree-label" style="margin-top: 0.5rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.granddam_paternal')) ?></div>
                        <?php renderPedigreeNode($pedigree['sire']['dam'] ?? null); ?>
                    </div>
                    <div class="pedigree-group">
                        <div class="pedigree-label"><?= htmlspecialchars(App\I18n\Translator::t('horse.grandsire_maternal')) ?></div>
                        <?php renderPedigreeNode($pedigree['dam']['sire'] ?? null); ?>
                        <div class="pedigree-label" style="margin-top: 0.5rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.granddam_maternal')) ?></div>
                        <?php renderPedigreeNode($pedigree['dam']['dam'] ?? null); ?>
                    </div>
                </div>

                <!-- Gen 4: Urgroßeltern -->
                <div class="pedigree-col gen-4">
                    <?php renderPedigreeGeneration($pedigree, 3); ?>
                </div>

                <!-- Gen 5: Ururgroßeltern -->
                <div class="pedigree-col gen-5">
                    <?php renderPedigreeGeneration($pedigree, 4); ?>
                </div>

                <!-- Gen 6: Urururgroßeltern -->
                <div class="pedigree-col gen-6">
                    <?php renderPedigreeGeneration($pedigree, 5); ?>
                </div>

            </div>

        </div>
    </div>
</div>

<?php // Galerie (#339): weitere Fotos und Video-Links.
      //
      // Das Hauptbild steht oben und erscheint hier NICHT noch einmal - es
      // waere dasselbe Bild zweimal auf einer Seite. Videos oeffnen in einem
      // neuen Tab statt eingebettet: Die Content-Security-Policy des Kerns
      // (default-src 'self', ohne frame-src) blockiert fremde iframes, ein
      // Embed bliebe beim Besucher lautlos leer. ?>
<?php
$galerie = array_values(array_filter(
    $horseMedia ?? [],
    static fn(array $m): bool => empty($m['is_main'])
));
?>
<?php if ($galerie !== []): ?>
    <div class="card" style="margin-bottom: 2rem;">
        <h2 style="margin-top: 0; color: var(--primary-fg); border-bottom: 2px solid var(--border-color); padding-bottom: 0.8rem; margin-bottom: 1.5rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('horse.gallery_heading')) ?>
        </h2>
        <div class="horse-gallery-grid">
            <?php foreach ($galerie as $medium): ?>
                <?php $bildunterschrift = htmlspecialchars((string)($medium['caption'] ?? '')); ?>
                <?php if ($medium['type'] === 'image'): ?>
                    <figure style="margin: 0;">
                        <?php // Kachel klein, Lightbox gross (#397).
                              //
                              // Weitergegeben wird nur die KENNUNG, nicht die Adresse.
                              // Eine Adresse aus dem DOM ist fuer CodeQL zu Recht
                              // "DOM text reinterpreted as HTML" - das Skript baut sie
                              // jetzt aus einem festen Muster und einer Ziffernfolge,
                              // damit gar nichts Freies mehr in ein src-Attribut wandert.
                              //
                              // Ohne die Grossfassung zeigte die Lightbox seit den
                              // Vorschaubildern ein hochskaliertes Vorschaubild - der
                              // Schalter haette die Grossansicht mit verschlechtert. ?>
                        <img src="<?= htmlspecialchars(App\Helper\MediaUrl::horseMediaImage((int)$medium['id'], 'thumb', (string)($medium['file_name'] ?? '')) ?? '') ?>"
                             data-medium="<?= (int)$medium['id'] ?>"
                             alt="<?= $bildunterschrift ?>" loading="lazy" decoding="async"
                             class="horse-gallery-image"
                             data-lightbox="1">
                        <?php if ($bildunterschrift !== ''): ?>
                            <figcaption style="font-size: 0.8em; color: var(--text-muted);"><?= $bildunterschrift ?></figcaption>
                        <?php endif; ?>
                    </figure>
                <?php else: ?>
                    <a href="<?= htmlspecialchars((string)$medium['video_url']) ?>" target="_blank" rel="noopener noreferrer"
                       class="horse-gallery-video">
                        <span style="font-size: 1.8rem;" aria-hidden="true">▶</span>
                        <span style="font-size: 0.8em;"><?= $bildunterschrift !== '' ? $bildunterschrift : htmlspecialchars(App\I18n\Translator::t('horse.gallery_watch_video')) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($pluginDetailSections)): ?>
    <!-- 3. Leistung & Auszeichnungen: Plugin-Erweiterungspunkt 'horse.detail_sections' (#56).
         Hook-Signatur und -Position im Controller sind unverändert - hier wird nur die
         umgebende Struktur vereinheitlicht: EINE Karte mit h2, die Abschnitte der Plugins
         (die selbst mit h3 einsteigen, siehe docs/examples/demo-plugin) darunter. -->
    <div class="card" style="margin-bottom: 2rem;">
        <h2 style="margin-top: 0; color: var(--primary-fg); border-bottom: 2px solid var(--border-color); padding-bottom: 0.8rem; margin-bottom: 1.5rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.performance_heading')) ?></h2>
        <?php foreach ($pluginDetailSections as $section): ?>
            <div class="horse-plugin-section">
                <?= $section ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- 4. Zucht & Personen: Züchter, Besitzer & Deckstationenverlauf -->
<div class="card" style="margin-bottom: 2rem;">
    <h2 style="margin-top: 0; color: var(--primary-fg); border-bottom: 2px solid var(--border-color); padding-bottom: 0.8rem; margin-bottom: 1.5rem;">
        <?= htmlspecialchars(App\I18n\Translator::t('horse.history_heading')) ?>
    </h2>

    <?php if (empty($horsePersons)): ?>
        <p style="color: var(--text-subtle); font-size: 0.9rem;"><?= htmlspecialchars(App\I18n\Translator::t('horse.no_persons')) ?></p>
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 0.6rem;">
            <?php
            $roleLabels = [
                'breeder' => [App\I18n\Translator::t('field.breeder'), '#6f42c1'],
                'owner' => [App\I18n\Translator::t('field.owner'), '#007bff'],
                'keeper' => [App\I18n\Translator::t('field.keeper'), '#fd7e14']
            ];
            foreach ($horsePersons as $hp):
                $roleMeta = $roleLabels[$hp['role']] ?? [App\I18n\Translator::t('field.owner'), '#6c757d'];
                $yearsText = '';
                if ($hp['role'] !== 'breeder' && ($hp['from_year'] || $hp['until_year'])) {
                    // Ein offenes until_year heisst "laeuft noch". Bei einem
                    // gestorbenen Pferd ist das falsch (#334): Dort stand bisher
                    // "bis heute" und behauptete damit eine laufende Aufstallung.
                    // An die Stelle tritt das Todesjahr, wenn es bekannt ist,
                    // sonst "?" - geraten wird nichts. is_deceased und death_year
                    // liegen der View ohnehin vor (PublicController).
                    if ($hp['until_year']) {
                        $bisText = (string)$hp['until_year'];
                    } elseif (!empty($horse['is_deceased'])) {
                        $bisText = !empty($horse['death_year']) ? (string)(int)$horse['death_year'] : '?';
                    } else {
                        $bisText = App\I18n\Translator::t('horse.years_until_today');
                    }
                    $yearsText = ' (' . ($hp['from_year'] ?: '?') . ' - ' . $bisText . ')';
                }
                $stationDisplayName = $hp['station_name'] ?? $hp['breeding_station_text'] ?? '';
            ?>
                <div style="background: var(--surface-muted); border: 1px solid #e0e0e0; border-radius: 6px; padding: 0.7rem 0.9rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.3rem;">
                        <div>
                            <?php if (!empty($hp['person_name'])): ?>
                                <?php
                                    // Verweis auf die Kontaktseite (#293, Adresse
                                    // seit #336 /kontakt?id=). Der Block laeuft nur
                                    // bei gefuelltem person_name, und den liefert
                                    // der LEFT JOIN ausschliesslich fuer
                                    // veroeffentlichte, nicht geloeschte Kontakte -
                                    // genau die, die /kontakt auch ausliefert. Ein
                                    // Verweis ins Leere kann hier also nicht
                                    // entstehen.
                                    //
                                    // Der Alias person_name benennt die ROLLE in
                                    // dieser Zeile ("wer") und bleibt deshalb; die
                                    // Spalte dahinter heisst seit #336
                                    // horse_persons.contact_id.
                                ?>
                                <strong>
                                    <?php if (!empty($hp['contact_id'])): ?>
                                        <a href="/kontakt?id=<?= (int)$hp['contact_id'] ?>" style="color: var(--primary-fg); text-decoration: underline;"><?= htmlspecialchars($hp['person_name']) ?></a>
                                    <?php else: ?>
                                        <?= htmlspecialchars($hp['person_name']) ?>
                                    <?php endif; ?>
                                </strong>
                                <?php
                                // Länderflagge (#240): Emoji aus contacts.country des
                                // verknüpften Kontakts; unbekanntes Land => keine Flagge.
                                // Der title-Tooltip trägt den gespeicherten Freitext
                                // (Barrierefreiheit), Einträge ohne Person (reine
                                // Stations-/Textzeilen) bekommen keine Flagge.
                                $countryFlag = App\Helper\CountryFlag::emoji($hp['country'] ?? null);
                                ?>
                                <?php if ($countryFlag !== null): ?>
                                    <span title="<?= htmlspecialchars((string)$hp['country']) ?>"><?= $countryFlag ?></span>
                                <?php endif; ?>
                            <?php elseif ($stationDisplayName !== ''): ?>
                                <strong>
                                    <?php if (!empty($hp['station_id'])): ?>
                                        <a href="/kontakt?id=<?= (int)$hp['station_id'] ?>" style="color: var(--primary-fg); text-decoration: underline;">
                                            🏠 <?= htmlspecialchars($stationDisplayName) ?>
                                        </a>
                                    <?php else: ?>
                                        🏠 <?= htmlspecialchars($stationDisplayName) ?>
                                    <?php endif; ?>
                                </strong>
                            <?php elseif (!empty($hp['origin_country'])): ?>
                                <?php
                                    // Person unbekannt, Herkunft bekannt (#294).
                                    // Bewusst ohne Namen: Hier steht kein Mensch,
                                    // und genau deshalb gibt es diese Zeile - der
                                    // Altbestand musste sich sonst mit einer
                                    // Platzhalter-Person behelfen, die dann als
                                    // echter Zuechtername im Katalog erschien.
                                    $originFlag = App\Helper\CountryFlag::emoji($hp['origin_country']);
                                ?>
                                <strong style="color: var(--text-muted);">
                                    <?= htmlspecialchars(App\I18n\Translator::t('horse.person_unknown')) ?>
                                </strong>
                                <span style="color: var(--text-muted);">
                                    (<?= htmlspecialchars((string)$hp['origin_country']) ?><?php if ($originFlag !== null): ?> <span title="<?= htmlspecialchars((string)$hp['origin_country']) ?>"><?= $originFlag ?></span><?php endif; ?>)
                                </span>
                            <?php endif; ?>
                        </div>
                        <span style="background: <?= $roleMeta[1] ?>; color: #fff; padding: 0.2rem 0.6rem; border-radius: 12px; font-size: 0.75rem; font-weight: bold;">
                            <?= $roleMeta[0] ?><?= htmlspecialchars($yearsText) ?>
                        </span>
                    </div>

                    <?php if (!empty($hp['person_name']) && !empty($stationDisplayName)): ?>
                        <div style="font-size: 0.85rem; color: var(--primary-fg); margin-top: 0.4rem; display: flex; align-items: center; gap: 0.4rem; font-weight: 500;">
                            <span><?= htmlspecialchars(App\I18n\Translator::t('horse.breeding_station_colon')) ?></span>
                            <?php if (!empty($hp['station_id'])): ?>
                                <a href="/kontakt?id=<?= (int)$hp['station_id'] ?>" style="color: var(--primary-fg); text-decoration: underline;">
                                    <?= htmlspecialchars($stationDisplayName) ?>
                                </a>
                            <?php else: ?>
                                <span><?= htmlspecialchars($stationDisplayName) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                        // Ort/Bundesland/Land (#188, state seit #256) sind die
                        // einzigen strukturierten Kontaktfelder in dieser Liste -
                        // Anschrift/E-Mail/Telefon erscheinen hier auch bei
                        // freigegebenem Kontakt nicht, sie stehen auf /kontakt?id=
                        // (siehe PublicController::horseDetail).
                        //
                        // Der Mitgliedsstatus stand bis v0.8 mit in dieser Zeile
                        // und ist mit #349 ersatzlos entfallen. Das Feld war
                        // Freitext ohne Vokabular und bedingungslos oeffentlich;
                        // "X ist kein Mitglied" ist eine Aussage ueber einen
                        // Menschen. Das Addon `mitgliedsstatus` fuehrt sie jetzt
                        // mit fester Werteliste und Freigabe je Kontakt - und
                        // kommt an diese Zeile bewusst nicht heran: `horse.
                        // detail_sections` haengt Abschnitte hinten an, innerhalb
                        // der Personenzeile gibt es keinen Erweiterungspunkt.
                        // Einen einzurichten hiesse, die Freigabe des Addons an
                        // einer zweiten Stelle nachbauen zu muessen. Wer den
                        // Status sucht, findet ihn auf der Kontaktseite.
                        //
                        // Ort und Website stammen ausschliesslich aus dem
                        // Personen-Kontakt (p.*) und erscheinen deshalb nur,
                        // wenn die Person selbst sichtbar ist (Audit N11) -
                        // sonst stuenden sie unter einer Freitext-Station oder
                        // "Person unbekannt", ohne dass jemand sie dort
                        // vermutet. Der Controller nullt sie ohne
                        // contacts.view bereits; das hier ist die zweite Linie.
                        $personSichtbar = !empty($hp['person_name']);
                        $placeParts = $personSichtbar
                            ? array_filter([$hp['city'] ?? '', $hp['state'] ?? '', $hp['country'] ?? ''])
                            : [];
                    ?>
                    <?php if (!empty($placeParts)): ?>
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.3rem;">
                            <?= htmlspecialchars(implode(', ', $placeParts)) ?>
                        </div>
                    <?php endif; ?>
                    <?php
                        // contact_info stand hier bis #293 und ist ersatzlos
                        // entfallen: ein Freitextfeld, in das das Admin-Formular
                        // ausdrücklich Telefonnummern einlud, gehört nicht auf
                        // die öffentliche Seite. Die Website ist die einzige
                        // Kontaktangabe, die zur Veröffentlichung bestimmt ist.
                        $personWebsite = $personSichtbar ? App\Helper\ExternalUrl::hrefOrNull($hp['website'] ?? null) : null;
                    ?>
                    <?php if ($personWebsite !== null): ?>
                        <div style="font-size: 0.85rem; margin-top: 0.3rem;">
                            <a href="<?= htmlspecialchars($personWebsite) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars(App\I18n\Translator::t('field.visit_website')) ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($horse['description'])): ?>
    <!-- 5. Beschreibung: nur wenn vorhanden - eine leere Karte mit Leertext
         trüge nichts zur Seite bei. -->
    <div class="card" style="margin-bottom: 2rem;">
        <h2 style="margin-top: 0; color: var(--primary-fg); border-bottom: 2px solid var(--border-color); padding-bottom: 0.8rem; margin-bottom: 1.5rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('horse.about_heading', ['name' => (string)$horse['name']])) ?>
        </h2>
        <?= App\Helper\Markdown::parse($horse['description']) ?>
    </div>
<?php endif; ?>

<!-- Pedigree Styling & Interactivity -->
<style>
.pedigree-grid {
    display: flex;
    gap: 1rem;
    align-items: stretch;
}

.pedigree-col {
    display: flex;
    flex-direction: column;
    justify-content: space-around;
    flex: 1;
    min-width: 180px;
}

.pedigree-group {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.5rem;
    border-left: 2px solid var(--primary-fg);
    background: var(--surface-muted);
    border-radius: 4px;
    margin: 0.25rem 0;
}

.pedigree-label {
    font-size: 0.75rem;
    text-transform: uppercase;
    /* Barrierefreiheit (#51): #888 auf Weiß erreicht nur ~3.5:1 Kontrast,
       WCAG AA verlangt für diese Textgröße (12px, auch fett unter der
       "große Schrift"-Schwelle) mindestens 4.5:1 - #666 erreicht ~5.7:1. */
    color: var(--text-muted);
    font-weight: bold;
    margin-bottom: 0.2rem;
}

.pedigree-box {
    display: block;
    text-decoration: none;
    color: inherit;
    background: var(--card-bg);
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 0.6rem 0.8rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s, background-color 0.2s;
}

.pedigree-box.pedigree-link-box {
    cursor: pointer;
    touch-action: manipulation;
}

.pedigree-box.pedigree-link-box:hover,
.pedigree-box.pedigree-link-box:active {
    border-color: var(--primary-fg);
    background-color: var(--surface-muted);
    box-shadow: 0 4px 10px rgba(0,0,0,0.12);
    transform: translateY(-2px);
}

.pedigree-box.main-horse {
    background: var(--primary-color);
    color: #ffffff;
    border-color: var(--primary-fg);
}

.pedigree-box.empty {
    background: var(--surface-muted);
    color: var(--text-subtle);
    border-style: dashed;
    font-style: italic;
    font-size: 0.85rem;
}

.pedigree-link {
    color: var(--primary-fg);
    text-decoration: none;
}

.pedigree-box.main-horse .pedigree-link {
    color: #ffffff;
}

.pedigree-year {
    font-size: 0.8rem;
    color: var(--text-subtle);
}

.pedigree-box.main-horse .pedigree-year {
    color: #ddd;
}

/* Generation Hiding Logic */
.gen-view-2 .gen-3,
.gen-view-2 .gen-4,
.gen-view-2 .gen-5,
.gen-view-2 .gen-6 {
    display: none !important;
}

.gen-view-3 .gen-4,
.gen-view-3 .gen-5,
.gen-view-3 .gen-6 {
    display: none !important;
}

.gen-view-4 .gen-5,
.gen-view-4 .gen-6 {
    display: none !important;
}

.gen-view-5 .gen-6 {
    display: none !important;
}
</style>

<!-- Pedigree-Zoom (#263): ausgelagert und defer geladen. Die Funktionen
     haengen an onclick-Handlern und stehen bis zum ersten Klick laengst. -->
<script defer src="/js/pedigree-zoom.js"></script>
