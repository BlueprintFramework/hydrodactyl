<?php

namespace Pterodactyl\Extensions\Illuminate\Translation;

use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;

/**
 * Loads translations from the single-file layout used by the panel, where every
 * locale ships one nested dictionary at resources/lang/<locale>/ui.json (as
 * exported from Tolgee by bin/pullTranslations.sh).
 *
 * Each top-level key of that file acts as a translation group, so the familiar
 * dotted keys keep working: __('validation.required') reads validation.required,
 * and __('admin.server.alerts.server_created') reads admin.server.alerts.*.
 * The `ui` group holds the React panel strings and is served to the browser by
 * LocaleDictionaryController. Top-level plain strings are exposed as JSON
 * translations so __('Hello!') style keys used by mail templates still resolve.
 *
 * Anything Laravel ships itself (or that a package registers under a namespace)
 * is still loaded by the parent loader; the dictionary is merged on top of it.
 */
class UiJsonLoader extends FileLoader
{
    /**
     * Decoded dictionaries, keyed by locale.
     *
     * @var array<string, array>
     */
    protected array $dictionaries = [];

    public function load($locale, $group, $namespace = null)
    {
        $lines = parent::load($locale, $group, $namespace);

        if (!is_null($namespace) && $namespace !== '*') {
            return $lines;
        }

        $dictionary = $this->dictionary($locale);

        if ($group === '*') {
            return array_merge($lines, $this->jsonLines($dictionary));
        }

        // Legacy "admin/server" style groups map onto the nested "admin.server" node.
        $data = Arr::get($dictionary, str_replace('/', '.', $group));

        return is_array($data) ? array_replace_recursive($lines, $data) : $lines;
    }

    /**
     * Read and cache the merged ui.json dictionary for a locale.
     */
    protected function dictionary(string $locale): array
    {
        if (isset($this->dictionaries[$locale])) {
            return $this->dictionaries[$locale];
        }

        $dictionary = [];

        foreach ($this->paths as $path) {
            $file = "{$path}/{$locale}/ui.json";

            if (!$this->files->exists($file)) {
                continue;
            }

            $decoded = json_decode($this->files->get($file), true);

            if (is_array($decoded)) {
                array_walk_recursive($decoded, function (&$value) {
                    $value = is_string($value) ? self::unescapeIcu($value) : $value;
                });

                $dictionary = array_replace_recursive($dictionary, $decoded);
            }
        }

        return $this->dictionaries[$locale] = $dictionary;
    }

    /**
     * The dictionaries are exported in ICU message format, which escapes literal
     * syntax characters with apostrophes: '' is a single quote and '{...}' quotes
     * braces. Laravel placeholders (:name) are untouched by this.
     */
    public static function unescapeIcu(string $value): string
    {
        if (!str_contains($value, "'")) {
            return $value;
        }

        return preg_replace_callback(
            "/'([{}#|](?:[^']|'')*)'|''/",
            fn (array $match) => isset($match[1]) ? str_replace("''", "'", $match[1]) : "'",
            $value
        );
    }

    /**
     * Collect the top-level sentence keys ("Hello!", "Regards,") used as JSON
     * translations. A sentence ending in a period is nested by the export's "."
     * delimiter ({"All rights reserved": {"": "..."}}), so it is folded back.
     */
    protected function jsonLines(array $dictionary): array
    {
        $lines = [];

        foreach ($dictionary as $key => $value) {
            if (is_string($value)) {
                $lines[$key] = $value;
            } elseif (is_array($value) && is_string($value[''] ?? null)) {
                $lines["{$key}."] = $value[''];
            }
        }

        return $lines;
    }
}
