<?php

namespace Pterodactyl\Tests\Unit\I18n;

use Pterodactyl\Tests\TestCase;

class LocaleSyncTest extends TestCase
{
    /**
     * Every locale folder under resources/lang must ship a valid ui.json
     * dictionary: it holds every translation for that locale (backend groups
     * and the `ui` panel strings, whose compile time types are built from it),
     * so a language folder without one fails loudly here.
     */
    public function testEveryLocaleHasAValidUiDictionary()
    {
        $locales = glob(resource_path('lang/*'), GLOB_ONLYDIR);

        $this->assertNotEmpty($locales, 'No locale folders were found in resources/lang.');

        foreach ($locales as $directory) {
            $code = basename($directory);
            $path = $directory . '/ui.json';

            $this->assertFileExists($path, sprintf('The locale "%s" is missing its ui.json dictionary.', $code));

            $decoded = json_decode(file_get_contents($path), true);

            $this->assertIsArray($decoded, sprintf('The dictionary "%s/ui.json" is not valid JSON.', $code));
        }
    }
}
