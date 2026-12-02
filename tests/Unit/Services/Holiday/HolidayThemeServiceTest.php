<?php

namespace Pterodactyl\Tests\Unit\Services\Holiday;

use Carbon\CarbonImmutable;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Services\Holiday\HolidayThemeService;

class HolidayThemeServiceTest extends TestCase
{
    private HolidayThemeService $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = new HolidayThemeService();
    }

    private function enable(array $themes, bool $alwaysOn = false): void
    {
        config(['app.holiday_themes' => json_encode(array_merge(
            ['halloween' => false, 'christmas' => false, 'easter' => false, 'always_on' => $alwaysOn],
            array_fill_keys($themes, true),
        ))]);
    }

    public function testNothingIsActiveByDefault(): void
    {
        config(['app.holiday_themes' => '{}']);

        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 12, 20)));
    }

    public function testEasterSundayIsCalculatedCorrectly(): void
    {
        $this->assertSame('2025-04-20', $this->service->easterSunday(2025)->toDateString());
        $this->assertSame('2026-04-05', $this->service->easterSunday(2026)->toDateString());
        $this->assertSame('2027-03-28', $this->service->easterSunday(2027)->toDateString());
    }

    public function testChristmasOnlyShowsInDecember(): void
    {
        $this->enable(['christmas']);

        $this->assertSame('christmas', $this->service->active(CarbonImmutable::create(2026, 12, 2)));
        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 11, 30)));
        $this->assertNull($this->service->active(CarbonImmutable::create(2027, 1, 2)));
    }

    public function testHalloweenWindow(): void
    {
        $this->enable(['halloween']);

        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 10, 14)));
        $this->assertSame('halloween', $this->service->active(CarbonImmutable::create(2026, 10, 15)));
        $this->assertSame('halloween', $this->service->active(CarbonImmutable::create(2026, 11, 1, 23, 30)));
        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 11, 2)));
    }

    public function testEasterWindowRunsFromTwoWeeksBeforeToEasterMonday(): void
    {
        $this->enable(['easter']);

        // Easter Sunday 2026 is 5 April.
        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 3, 21)));
        $this->assertSame('easter', $this->service->active(CarbonImmutable::create(2026, 3, 22)));
        $this->assertSame('easter', $this->service->active(CarbonImmutable::create(2026, 4, 6, 18)));
        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 4, 7)));
    }

    public function testDisabledThemesNeverShowEvenInSeason(): void
    {
        $this->enable(['halloween']);

        $this->assertNull($this->service->active(CarbonImmutable::create(2026, 12, 20)));
    }

    public function testAlwaysOnIgnoresTheCalendar(): void
    {
        $this->enable(['easter'], true);

        $this->assertSame('easter', $this->service->active(CarbonImmutable::create(2026, 8, 1)));
    }
}
