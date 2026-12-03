<?php

namespace Pterodactyl\Tests\Unit\I18n;

use Pterodactyl\Tests\TestCase;
use Pterodactyl\Extensions\Illuminate\Translation\UiJsonLoader;

class UiJsonLoaderTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en-US');
    }

    public function testTheTranslatorUsesTheUiJsonLoader()
    {
        $this->assertInstanceOf(UiJsonLoader::class, app('translator')->getLoader());
    }

    public function testNestedGroupsResolveFromUiJson()
    {
        $this->assertSame(
            'You must have at least one node configured before you can add a server to this panel.',
            __('admin.server.alerts.node_required')
        );
        $this->assertSame('There was a validation error with the foo variable.', __('admin.server.exceptions.bad_variable', ['name' => 'foo']));
    }

    public function testFrameworkGroupsResolveFromUiJson()
    {
        $this->assertSame('The name field is required.', __('validation.required', ['attribute' => 'name']));
        $this->assertNotSame('passwords.reset', __('passwords.reset'));
    }

    public function testLegacySlashGroupsStillResolve()
    {
        $this->assertSame(__('admin.server.alerts.node_required'), __('admin/server.alerts.node_required'));
    }

    public function testTopLevelSentencesResolveAsJsonTranslations()
    {
        $this->assertSame('Hello!', __('Hello!'));
        $this->assertSame('All rights reserved.', __('All rights reserved.'));
    }

    public function testUnknownLocalesFallBackToEnglish()
    {
        app()->setLocale('zz-ZZ');

        $this->assertSame('The name field is required.', __('validation.required', ['attribute' => 'name']));
    }

    public function testIcuEscapesAreUnescaped()
    {
        $this->assertSame("Failed to connect to DNS provider 'Cloudflare'", __('exceptions.dns.connection_failed', ['provider' => 'Cloudflare']));
        $this->assertStringContainsString('"s{server_id}_"', __('exceptions.databases.invalid_name_prefix'));
        $this->assertSame("it's", UiJsonLoader::unescapeIcu("it's"));
    }
}
