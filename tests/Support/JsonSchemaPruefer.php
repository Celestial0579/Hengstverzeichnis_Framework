<?php
// tests/Support/JsonSchemaPruefer.php

namespace Tests\Support;

/**
 * Prüft einen JSON-Wert gegen ein Schema aus src/Api/openapi.json.
 *
 * Eigene kleine Fassung statt eines weiteren Composer-Pakets: Gebraucht wird
 * nur der Ausschnitt von JSON Schema, den die Datei benutzt. Ein Schlüsselwort,
 * das hier fehlt, ist ein Abbruch und kein stilles "passt" - sonst stünde in
 * der Datei eine Regel, die niemand prüft.
 *
 * Werte müssen mit json_decode($text, false) gelesen sein: Nur so bleiben
 * {} und [] unterscheidbar.
 */
final class JsonSchemaPruefer {

    /** Schlüsselwörter ohne Prüfwirkung. */
    private const NUR_TEXT = ['description', 'default', 'title', 'examples'];

    public function __construct(private readonly \stdClass $dokument) {}

    public static function ausDatei(string $pfad): self {
        $dokument = json_decode((string)file_get_contents($pfad), false, 512, JSON_THROW_ON_ERROR);
        return new self($dokument);
    }

    public function dokument(): \stdClass {
        return $this->dokument;
    }

    /** Löst "#/components/schemas/Horse" auf. */
    public function verweis(string $ref): \stdClass {
        if (!str_starts_with($ref, '#/')) {
            throw new \LogicException("Nur Verweise innerhalb der Datei werden unterstützt: {$ref}");
        }
        $ziel = $this->dokument;
        foreach (explode('/', substr($ref, 2)) as $teil) {
            $teil = str_replace(['~1', '~0'], ['/', '~'], $teil);
            if (!$ziel instanceof \stdClass || !property_exists($ziel, $teil)) {
                throw new \LogicException("Verweis ohne Ziel: {$ref}");
            }
            $ziel = $ziel->{$teil};
        }
        if (!$ziel instanceof \stdClass) {
            throw new \LogicException("Verweis zeigt auf kein Objekt: {$ref}");
        }
        return $ziel;
    }

    /**
     * @return array<int, string> Abweichungen mit Fundstelle, leer = passt
     */
    public function abweichungen(mixed $wert, \stdClass $schema, string $ort = '$'): array {
        $funde = [];

        foreach (get_object_vars($schema) as $wort => $regel) {
            if (in_array($wort, self::NUR_TEXT, true)) {
                continue;
            }
            switch ($wort) {
                case '$ref':
                    array_push($funde, ...$this->abweichungen($wert, $this->verweis($regel), $ort));
                    break;
                case 'type':
                    $erlaubt = (array)$regel;
                    if (!$this->hatTyp($wert, $erlaubt)) {
                        $funde[] = sprintf('%s: %s statt %s', $ort, get_debug_type($wert), implode('|', $erlaubt));
                    }
                    break;
                case 'enum':
                    if (!in_array($wert, $regel, true)) {
                        $funde[] = $ort . ': Wert ' . json_encode($wert) . ' steht nicht in der Liste';
                    }
                    break;
                case 'required':
                    if ($wert instanceof \stdClass) {
                        foreach ($regel as $name) {
                            if (!property_exists($wert, $name)) {
                                $funde[] = "{$ort}.{$name}: fehlt";
                            }
                        }
                    }
                    break;
                case 'properties':
                    if ($wert instanceof \stdClass) {
                        foreach (get_object_vars($regel) as $name => $unterschema) {
                            if (property_exists($wert, $name)) {
                                array_push($funde, ...$this->abweichungen($wert->{$name}, $unterschema, "{$ort}.{$name}"));
                            }
                        }
                        // Strenger als der Standard: Die Datei verbietet
                        // zusätzliche Felder nicht (sonst bräche jedes neue
                        // Feld fremde Programme), der Vergleich meldet sie.
                        if (($schema->type ?? null) === 'object' && ($schema->additionalProperties ?? false) !== true) {
                            foreach (array_keys(array_diff_key(get_object_vars($wert), get_object_vars($regel))) as $name) {
                                $funde[] = "{$ort}.{$name}: steht nicht in der Beschreibung";
                            }
                        }
                    }
                    break;
                case 'additionalProperties':
                    if ($regel !== true) {
                        throw new \LogicException('additionalProperties wird nur mit true unterstützt.');
                    }
                    break;
                case 'items':
                    if (is_array($wert)) {
                        foreach ($wert as $i => $eintrag) {
                            array_push($funde, ...$this->abweichungen($eintrag, $regel, "{$ort}[{$i}]"));
                        }
                    }
                    break;
                case 'minimum':
                    if ((is_int($wert) || is_float($wert)) && $wert < $regel) {
                        $funde[] = "{$ort}: {$wert} ist kleiner als {$regel}";
                    }
                    break;
                case 'maximum':
                    if ((is_int($wert) || is_float($wert)) && $wert > $regel) {
                        $funde[] = "{$ort}: {$wert} ist größer als {$regel}";
                    }
                    break;
                case 'minLength':
                    if (is_string($wert) && mb_strlen($wert) < $regel) {
                        $funde[] = "{$ort}: kürzer als {$regel} Zeichen";
                    }
                    break;
                case 'format':
                    if ($regel !== 'date') {
                        throw new \LogicException("Unbekanntes Format in der Beschreibung: {$regel}");
                    }
                    if (is_string($wert)) {
                        $tag = \DateTimeImmutable::createFromFormat('!Y-m-d', $wert);
                        if ($tag === false || $tag->format('Y-m-d') !== $wert) {
                            $funde[] = "{$ort}: '{$wert}' ist kein Datum JJJJ-MM-TT";
                        }
                    }
                    break;
                case 'allOf':
                    foreach ($regel as $teil) {
                        array_push($funde, ...$this->abweichungen($wert, $teil, $ort));
                    }
                    break;
                case 'anyOf':
                case 'oneOf':
                    $treffer = 0;
                    $gruende = [];
                    foreach ($regel as $teil) {
                        $einzeln = $this->abweichungen($wert, $teil, $ort);
                        if ($einzeln === []) {
                            $treffer++;
                        }
                        array_push($gruende, ...$einzeln);
                    }
                    if ($treffer === 0) {
                        $funde[] = "{$ort}: passt zu keiner Möglichkeit (" . implode('; ', $gruende) . ')';
                    } elseif ($wort === 'oneOf' && $treffer > 1) {
                        $funde[] = "{$ort}: passt zu {$treffer} Möglichkeiten statt zu einer";
                    }
                    break;
                default:
                    throw new \LogicException("Schlüsselwort '{$wort}' prüft JsonSchemaPruefer nicht - hier ergänzen.");
            }
        }

        return $funde;
    }

    /** @param array<int, string> $erlaubt */
    private function hatTyp(mixed $wert, array $erlaubt): bool {
        $typ = match (true) {
            $wert === null => 'null',
            is_bool($wert) => 'boolean',
            is_int($wert) => 'integer',
            is_float($wert) => 'number',
            is_string($wert) => 'string',
            is_array($wert) => 'array',
            default => 'object',
        };
        return in_array($typ, $erlaubt, true) || ($typ === 'integer' && in_array('number', $erlaubt, true));
    }
}
