<?php

namespace Pterodactyl\Tests\Unit\I18n;

use Pterodactyl\Tests\TestCase;

class LocaleParityTest extends TestCase
{
    private const CANONICAL = 'en-US';

    /**
     * Every locale is a single resources/lang/<locale>/ui.json dictionary. Other
     * locales may be partial (untranslated keys fall back to English), but they
     * must never carry keys the canonical dictionary does not have.
     */
    public function testEveryLocaleIsASubsetOfTheCanonicalKeys()
    {
        $canonical = $this->flatten($this->dictionary(resource_path('lang/' . self::CANONICAL)));

        $this->assertNotEmpty($canonical, 'The canonical ' . self::CANONICAL . '/ui.json dictionary is empty.');

        foreach (glob(resource_path('lang/*'), GLOB_ONLYDIR) as $directory) {
            $locale = basename($directory);
            $unknown = array_values(array_diff($this->flatten($this->dictionary($directory)), $canonical));

            $this->assertSame([], $unknown, "The {$locale}/ui.json dictionary has keys missing from " . self::CANONICAL . '/ui.json.');
        }
    }

    /**
     * The per-group PHP files and the framework {locale}.json files were folded
     * into ui.json; nothing else should be shipped next to it.
     */
    public function testLocalesOnlyShipTheUiDictionary()
    {
        foreach (glob(resource_path('lang/*'), GLOB_ONLYDIR) as $directory) {
            $locale = basename($directory);

            $this->assertSame(['ui.json'], array_values(array_diff(scandir($directory), ['.', '..'])), "The {$locale} locale should only contain ui.json.");
        }

        $this->assertSame([], glob(resource_path('lang/*.json')), 'Framework translations belong in <locale>/ui.json.');
    }

    private function dictionary(string $directory): array
    {
        $path = "{$directory}/ui.json";

        $this->assertFileExists($path);

        $decoded = json_decode(file_get_contents($path), true);

        $this->assertIsArray($decoded, "{$path} is not a valid JSON dictionary.");

        return $decoded;
    }

    /**
     * @return string[]
     */
    private function flatten(mixed $values, string $prefix = ''): array
    {
        $keys = [];

        foreach ((array) $values as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (is_array($value)) {
                $keys = array_merge($keys, $this->flatten($value, $path));
            } else {
                $keys[] = $path;
            }
        }

        sort($keys);

        return $keys;
    }
}
