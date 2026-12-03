<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin\Api;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Services\Translations\TranslationPullService;

class TranslationsControllerTest extends IntegrationTestCase
{
    private const KEY = 'settings::hydrodactyl:translations:stored_api_key';

    private string $path;

    public function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir() . '/translation-pull-' . bin2hex(random_bytes(6));
        (new Filesystem())->ensureDirectoryExists($this->path);

        config()->set('hydrodactyl.translations.cdn_url', 'https://cdn.example.test/abc');
        config()->set('hydrodactyl.translations.languages', ['de-DE']);
        config()->set('hydrodactyl.translations.api_key', null);
        config()->set('hydrodactyl.translations.stored_api_key', '');
        config()->set('hydrodactyl.translations.api_url', 'https://tolgee.example.test');
        config()->set('hydrodactyl.translations.project_id', null);

        $this->app->instance(
            TranslationPullService::class,
            new TranslationPullService(config(), new Filesystem(), $this->path),
        );
    }

    public function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->path);
        Setting::query()->where('key', 'like', 'settings::hydrodactyl:translations:%')->delete();
        Cache::forget('pterodactyl:settings:all');

        parent::tearDown();
    }

    public function testAdminCanPullTranslations(): void
    {
        Http::fake(['cdn.example.test/*' => Http::response(['ui.common.save' => 'Speichern'])]);

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->postJson('/admin/api/settings/translations/pull')
            ->assertOk()
            ->assertJsonPath('results.0.locale', 'de-DE')
            ->assertJsonPath('results.0.status', 'updated')
            ->assertJsonStructure(['results', 'languages']);

        $this->assertFileExists("{$this->path}/de-DE/ui.json");
    }

    public function testNonAdminCannotPullTranslations(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create(['root_admin' => false]))
            ->postJson('/admin/api/settings/translations/pull')
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function testTheSavedKeyIsStoredEncryptedAndNeverExposed(): void
    {
        $this->fakeTolgee();
        $admin = User::factory()->create(['root_admin' => true]);

        $this->actingAs($admin)
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_api_key' => 'tgpak_panel'])
            ->assertOk();

        $stored = Setting::query()->where('key', self::KEY)->value('value');
        $this->assertNotSame('tgpak_panel', $stored);
        $this->assertSame('tgpak_panel', Crypt::decrypt($stored));

        config()->set('hydrodactyl.translations.stored_api_key', 'tgpak_panel');

        $response = $this->actingAs($admin)->getJson('/admin/api/settings')
            ->assertOk()
            ->assertJsonPath('translations.api_key_saved', true)
            ->assertJsonPath('translations.api_key_from_env', false);
        $this->assertStringNotContainsString('tgpak_panel', $response->getContent());

        $this->actingAs($admin)
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_api_key' => ''])
            ->assertOk();
        $this->assertSame('', (string) Setting::query()->where('key', self::KEY)->value('value'));
    }

    public function testOnlyTolgeeKeysAreAccepted(): void
    {
        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_api_key' => 'sk_something_else'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta.source_field', 'hydrodactyl:translations:stored_api_key')
            ->assertJsonPath('errors.0.detail', 'The Tolgee API key field must start with one of the following: tgpak_, tgpat_.');
    }

    public function testAKeyInEnvCannotBeOverriddenFromThePanel(): void
    {
        config()->set('hydrodactyl.translations.api_key', 'tgpak_env');

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_api_key' => 'tgpak_panel'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.detail', __('exceptions.admin.translations_setting_in_env'));

        $this->assertNull(Setting::query()->where('key', self::KEY)->first());
    }

    public function testConnectionSettingsCanBeSavedAndCleared(): void
    {
        // setUp stands in a CDN URL for .env; this test saves one from the panel.
        config()->set('hydrodactyl.translations.cdn_url', null);
        $admin = User::factory()->create(['root_admin' => true]);

        $this->actingAs($admin)
            ->patchJson('/admin/api/settings/translations', [
                'hydrodactyl:translations:stored_project_id' => '37001',
                'hydrodactyl:translations:stored_cdn_url' => 'https://cdn.example.test/other',
                'hydrodactyl:translations:stored_timeout' => '30',
            ])
            ->assertOk();

        $this->assertSame('37001', $this->saved('project_id'));
        $this->assertSame('https://cdn.example.test/other', $this->saved('cdn_url'));
        $this->assertSame('30', $this->saved('timeout'));
        // Fields that were not sent are left alone.
        $this->assertNull($this->saved('api_url'));

        $this->actingAs($admin)
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_timeout' => ''])
            ->assertOk();

        $this->assertSame('', (string) $this->saved('timeout'));
        $this->assertSame('37001', $this->saved('project_id'));
    }

    public function testInvalidConnectionSettingsAreRejected(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);

        foreach ([
            'hydrodactyl:translations:stored_cdn_url' => 'http://cdn.example.test/insecure',
            'hydrodactyl:translations:stored_api_url' => 'not a url',
            'hydrodactyl:translations:stored_project_id' => '12abc',
            'hydrodactyl:translations:stored_timeout' => '500',
        ] as $field => $value) {
            $this->actingAs($admin)
                ->patchJson('/admin/api/settings/translations', [$field => $value])
                ->assertUnprocessable()
                ->assertJsonPath('errors.0.meta.source_field', $field);
        }

        $this->assertSame(0, Setting::query()->where('key', 'like', 'settings::hydrodactyl:translations:%')->count());
    }

    public function testAFieldSetInEnvIsShownAndCannotBeChanged(): void
    {
        config()->set('hydrodactyl.translations.cdn_url', 'https://cdn.example.test/from-env');
        config()->set('hydrodactyl.translations.stored_timeout', '20');
        $admin = User::factory()->create(['root_admin' => true]);

        $this->actingAs($admin)->getJson('/admin/api/settings')
            ->assertOk()
            ->assertJsonPath('translations.fields.cdn_url.env', 'https://cdn.example.test/from-env')
            ->assertJsonPath('translations.fields.timeout', ['value' => '20', 'env' => null, 'default' => '15'])
            ->assertJsonPath('translations.fields.api_url.default', 'https://app.tolgee.io');

        $this->actingAs($admin)
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_cdn_url' => 'https://cdn.example.test/panel'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta.source_field', 'hydrodactyl:translations:stored_cdn_url');

        $this->assertNull($this->saved('cdn_url'));
    }

    public function testANewKeyIsCheckedWithTheProjectIdBeingSaved(): void
    {
        Http::fake([
            'tolgee.example.test/v2/projects/42/languages*' => Http::response(['_embedded' => ['languages' => [['tag' => 'fr-FR']]]]),
        ]);

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->patchJson('/admin/api/settings/translations', [
                'hydrodactyl:translations:stored_api_key' => 'tgpat_personal',
                'hydrodactyl:translations:stored_project_id' => '42',
            ])
            ->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/projects/42/languages')
            && $request->hasHeader('X-API-Key', 'tgpat_personal'));
        $this->assertSame('42', $this->saved('project_id'));
    }

    public function testTheServicePrefersTheEnvKeyOverTheSavedOne(): void
    {
        $service = $this->app->make(TranslationPullService::class);

        config()->set('hydrodactyl.translations.stored_api_key', 'tgpak_panel');
        $this->assertSame('tgpak_panel', $service->apiKey());

        config()->set('hydrodactyl.translations.api_key', 'tgpak_env');
        $this->assertSame('tgpak_env', $service->apiKey());
    }

    public function testARejectedKeyIsNotSaved(): void
    {
        $this->fakeTolgee(401);

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->patchJson('/admin/api/settings/translations', ['hydrodactyl:translations:stored_api_key' => 'tgpak_wrong'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta.source_field', 'hydrodactyl:translations:stored_api_key')
            ->assertJsonPath('errors.0.detail', __('exceptions.admin.translations_api_key_rejected'));

        $this->assertNull(Setting::query()->where('key', self::KEY)->first());
    }

    public function testATypedKeyCanBeTestedWithoutSavingIt(): void
    {
        $this->fakeTolgee();

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->postJson('/admin/api/settings/translations/test', ['api_key' => 'tgpak_typed'])
            ->assertOk()
            ->assertJsonPath('languages', ['de-DE', 'en-US']);

        Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', 'tgpak_typed'));
        $this->assertNull(Setting::query()->where('key', self::KEY)->first());
    }

    public function testTheKeyInUseIsTestedWhenNoneIsTyped(): void
    {
        $this->fakeTolgee();
        config()->set('hydrodactyl.translations.api_key', 'tgpak_env');

        $this->actingAs(User::factory()->create(['root_admin' => true]))
            ->postJson('/admin/api/settings/translations/test')
            ->assertOk();

        Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', 'tgpak_env'));
    }

    public function testFailuresExplainWhatWentWrong(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);

        $this->actingAs($admin)
            ->postJson('/admin/api/settings/translations/test')
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', __('exceptions.admin.translations_api_key_missing'));

        $this->fakeTolgee(403);
        $this->actingAs($admin)
            ->postJson('/admin/api/settings/translations/test', ['api_key' => 'tgpak_wrong'])
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', __('exceptions.admin.translations_api_key_rejected'));

        Http::fake(['tolgee.example.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);
        $this->actingAs($admin)
            ->postJson('/admin/api/settings/translations/test', ['api_key' => 'tgpak_any'])
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', __('exceptions.admin.translations_api_unreachable'));
    }

    public function testNonAdminCannotTestKeys(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create(['root_admin' => false]))
            ->postJson('/admin/api/settings/translations/test', ['api_key' => 'tgpak_any'])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    private function fakeTolgee(int $status = 200): void
    {
        Http::fake([
            'tolgee.example.test/v2/projects/languages*' => $status === 200
                ? Http::response(['_embedded' => ['languages' => [['tag' => 'de-DE'], ['tag' => 'en-US']]]])
                : Http::response(['code' => 'unauthenticated'], $status),
        ]);
    }

    private function saved(string $field): ?string
    {
        return Setting::query()->where('key', "settings::hydrodactyl:translations:stored_{$field}")->value('value');
    }
}
