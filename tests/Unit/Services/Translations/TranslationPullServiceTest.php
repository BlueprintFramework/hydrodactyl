<?php

namespace Pterodactyl\Tests\Unit\Services\Translations;

use Pterodactyl\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Filesystem\Filesystem;
use Pterodactyl\Services\Translations\TranslationPullService;

class TranslationPullServiceTest extends TestCase
{
    private const CDN = 'https://cdn.example.test/abc';

    private string $path;

    private Filesystem $files;

    public function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem();
        $this->path = sys_get_temp_dir() . '/translation-pull-' . bin2hex(random_bytes(6));
        $this->files->ensureDirectoryExists("{$this->path}/en-US");
        $this->files->put("{$this->path}/en-US/ui.json", json_encode([
            'ui' => ['common' => ['save' => 'Save (old)', 'local_only' => 'Not pushed yet']],
        ]));

        config()->set('hydrodactyl.translations.cdn_url', self::CDN);
        config()->set('hydrodactyl.translations.languages', ['de-DE', 'nl-NL']);
        // .env may hold a real key; tests must never reach the Tolgee API.
        config()->set('hydrodactyl.translations.api_key', null);
        config()->set('hydrodactyl.translations.stored_api_key', '');
        config()->set('hydrodactyl.translations.api_url', 'https://tolgee.example.test');
        config()->set('hydrodactyl.translations.project_id', null);
    }

    public function tearDown(): void
    {
        $this->files->deleteDirectory($this->path);

        parent::tearDown();
    }

    private function service(): TranslationPullService
    {
        return new TranslationPullService(config(), $this->files, $this->path);
    }

    public function testPullWritesNestedDictionaries(): void
    {
        Http::fake([
            self::CDN . '/de-DE.json' => Http::response([
                'ui.account.passkeys.title' => 'Passkeys',
                'validation.attributes.allowed_ips' => 'erlaubte IPs',
                'validation.attributes.allowed_ips.*' => 'erlaubte IPs *',
                'validation.attributes.dns_config.api_key' => 'API-Schlüssel',
                'command.help.0' => 'Zeile eins',
                'command.help.1' => 'Zeile zwei',
                'All rights reserved.' => 'Alle Rechte vorbehalten.',
            ]),
            self::CDN . '/nl-NL.json' => Http::response('Not Found', 404),
            self::CDN . '/en-US.json' => Http::response([]),
        ]);

        $results = $this->service()->pull();

        $this->assertSame([
            ['locale' => 'de-DE', 'status' => 'updated', 'keys' => 7],
            ['locale' => 'en-US', 'status' => 'not_published'],
            ['locale' => 'nl-NL', 'status' => 'not_published'],
        ], $results);

        $this->assertSame([
            'ui' => ['account' => ['passkeys' => ['title' => 'Passkeys']]],
            'validation' => ['attributes' => [
                'allowed_ips' => 'erlaubte IPs',
                'allowed_ips.*' => 'erlaubte IPs *',
                'dns_config' => ['api_key' => 'API-Schlüssel'],
            ]],
            'command' => ['help' => ['Zeile eins', 'Zeile zwei']],
            'All rights reserved' => ['' => 'Alle Rechte vorbehalten.'],
        ], json_decode($this->files->get("{$this->path}/de-DE/ui.json"), true));
        $this->assertStringContainsString('"0": "Zeile eins"', $this->files->get("{$this->path}/de-DE/ui.json"));
    }

    public function testEnglishIsUpdatedButKeepsKeysNotYetInTolgee(): void
    {
        config()->set('hydrodactyl.translations.languages', []);

        Http::fake([self::CDN . '/en-US.json' => Http::response([
            'ui.common.save' => 'Save',
            'ui.common.cancel' => 'Cancel',
        ])]);

        $this->assertSame([['locale' => 'en-US', 'status' => 'updated', 'keys' => 2]], $this->service()->pull());

        $this->assertSame(
            ['ui' => ['common' => ['save' => 'Save', 'local_only' => 'Not pushed yet', 'cancel' => 'Cancel']]],
            json_decode($this->files->get("{$this->path}/en-US/ui.json"), true),
        );
    }

    public function testExistingFoldersArePulledAndAnUnchangedFileIsLeftAlone(): void
    {
        config()->set('hydrodactyl.translations.languages', []);
        $this->files->ensureDirectoryExists("{$this->path}/pt-BR");

        Http::fake([
            self::CDN . '/pt-BR.json' => Http::response(['ui.common.save' => 'Salvar']),
            self::CDN . '/en-US.json' => Http::response('Not Found', 404),
        ]);

        $this->assertSame('updated', $this->service()->pull()[1]['status']);
        $this->assertSame('unchanged', $this->service()->pull()[1]['status']);
    }

    public function testInvalidResponsesAreReportedAndNothingIsWritten(): void
    {
        Http::fake([
            self::CDN . '/de-DE.json' => Http::response('<html>oops</html>'),
            self::CDN . '/nl-NL.json' => Http::response(['ui.common' => ['nested' => 'no']]),
            self::CDN . '/en-US.json' => Http::response('Not Found', 404),
        ]);

        $results = $this->service()->pull();

        $this->assertSame(['failed', 'not_published', 'failed'], array_column($results, 'status'));
        $this->assertFalse($this->files->exists("{$this->path}/de-DE"));
        $this->assertFalse($this->files->exists("{$this->path}/nl-NL"));
    }

    public function testUnsafeLocaleNamesAreNeverRequested(): void
    {
        config()->set('hydrodactyl.translations.languages', ['../../etc', 'de-DE/../x', 'de-DE']);

        $this->assertSame(['de-DE', 'en-US'], $this->service()->locales());
    }

    public function testWithAnApiKeyTheProjectLanguagesAreListed(): void
    {
        config()->set('hydrodactyl.translations.api_key', 'tgpak_secret');

        Http::fake([
            'tolgee.example.test/v2/projects/languages*' => Http::response(['_embedded' => ['languages' => [
                ['tag' => 'en-US'], ['tag' => 'fr-FR'], ['tag' => 'ja-JP'],
            ]]]),
        ]);

        // The configured list is replaced by the project's languages.
        $this->assertSame(['en-US', 'fr-FR', 'ja-JP'], $this->service()->locales());

        Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', 'tgpak_secret'));
    }

    public function testThePersonalTokenNeedsAProjectIdAndTheKeyNeverReachesTheCdn(): void
    {
        config()->set('hydrodactyl.translations.api_key', 'tgpat_secret');
        config()->set('hydrodactyl.translations.project_id', '42');
        config()->set('hydrodactyl.translations.languages', []);

        Http::fake([
            'tolgee.example.test/v2/projects/42/languages*' => Http::response(['_embedded' => ['languages' => [['tag' => 'fr-FR']]]]),
            self::CDN . '/*' => Http::response('Not Found', 404),
        ]);

        $this->assertSame(['en-US', 'fr-FR'], array_column($this->service()->pull(), 'locale'));

        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), self::CDN) && $request->hasHeader('X-API-Key'));
    }

    public function testAFailedListingFallsBackToTheConfiguredLanguages(): void
    {
        config()->set('hydrodactyl.translations.api_key', 'tgpak_secret');

        Http::fake(['tolgee.example.test/*' => Http::response(['code' => 'unauthenticated'], 401)]);

        $this->assertSame(['de-DE', 'en-US', 'nl-NL'], $this->service()->locales());
    }

    public function testSettingsComeFromEnvThenThePanelThenTheDefault(): void
    {
        config()->set('hydrodactyl.translations.timeout', null);
        config()->set('hydrodactyl.translations.stored_timeout', '');
        $this->assertSame('15', $this->service()->setting('timeout'));

        config()->set('hydrodactyl.translations.stored_timeout', '30');
        $this->assertSame('30', $this->service()->setting('timeout'));

        config()->set('hydrodactyl.translations.timeout', '5');
        $this->assertSame('5', $this->service()->setting('timeout'));
    }

    public function testThePullUsesACdnUrlSavedInThePanel(): void
    {
        config()->set('hydrodactyl.translations.cdn_url', null);
        config()->set('hydrodactyl.translations.stored_cdn_url', 'https://panel-cdn.example.test/xyz');
        config()->set('hydrodactyl.translations.languages', []);

        Http::fake(['panel-cdn.example.test/*' => Http::response('Not Found', 404)]);

        $this->service()->pull();

        Http::assertSent(fn ($request) => $request->url() === 'https://panel-cdn.example.test/xyz/en-US.json');
    }

    public function testNonHttpsCdnUrlIsRejected(): void
    {
        config()->set('hydrodactyl.translations.cdn_url', 'http://cdn.example.test/abc');

        $this->expectException(\RuntimeException::class);

        $this->service()->pull();
    }
}
