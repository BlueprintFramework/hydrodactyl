<?php

namespace Pterodactyl\Services\Holiday;

use Carbon\CarbonImmutable;

class HolidayThemeService
{
    /**
     * Every theme the panel knows about, in priority order. When several are
     * enabled and in season at the same time the first one wins.
     */
    public const THEMES = ['halloween', 'christmas', 'easter'];

    /**
     * The admin configuration, normalized so missing keys are always false.
     *
     * @return array{halloween: bool, christmas: bool, easter: bool, always_on: bool}
     */
    public function config(): array
    {
        $raw = json_decode((string) config('app.holiday_themes', '{}'), true);
        $raw = is_array($raw) ? $raw : [];

        return [
            'halloween' => (bool) ($raw['halloween'] ?? false),
            'christmas' => (bool) ($raw['christmas'] ?? false),
            'easter' => (bool) ($raw['easter'] ?? false),
            'always_on' => (bool) ($raw['always_on'] ?? false),
        ];
    }

    /**
     * The theme that should currently be shown, or null when none applies.
     */
    public function active(?CarbonImmutable $now = null): ?string
    {
        $now ??= CarbonImmutable::now();
        $config = $this->config();

        foreach (self::THEMES as $theme) {
            if (!$config[$theme]) {
                continue;
            }

            if ($config['always_on'] || $this->inSeason($theme, $now)) {
                return $theme;
            }
        }

        return null;
    }

    /**
     * The year used to limit egg hunting to one find per user per year.
     */
    public function currentYear(?CarbonImmutable $now = null): int
    {
        return ($now ?? CarbonImmutable::now())->year;
    }

    /**
     * Whether the given date falls inside a theme's automatic window:
     *
     *  - halloween: 15 October to 1 November
     *  - christmas: 1 December to 31 December
     *  - easter:    two weeks before Easter Sunday up to Easter Monday
     */
    public function inSeason(string $theme, CarbonImmutable $now): bool
    {
        $today = $now->startOfDay();

        return match ($theme) {
            'halloween' => $today->between(
                CarbonImmutable::create($today->year, 10, 15)->startOfDay(),
                CarbonImmutable::create($today->year, 11, 1)->endOfDay(),
            ),
            'christmas' => $today->between(
                CarbonImmutable::create($today->year, 12, 1)->startOfDay(),
                CarbonImmutable::create($today->year, 12, 31)->endOfDay(),
            ),
            'easter' => $today->between(
                $this->easterSunday($today->year)->subDays(14)->startOfDay(),
                $this->easterSunday($today->year)->addDay()->endOfDay(),
            ),
            default => false,
        };
    }

    /**
     * Easter Sunday for a Gregorian year (Meeus/Jones/Butcher algorithm). This
     * avoids depending on PHP's optional calendar extension.
     */
    public function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
