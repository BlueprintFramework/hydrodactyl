<?php

namespace Pterodactyl\Enums\Subdomain;

use Pterodactyl\Services\Dns\Providers\OvhProvider;
use Pterodactyl\Services\Dns\Providers\BunnyProvider;
use Pterodactyl\Services\Dns\Providers\MarqueProvider;
use Pterodactyl\Services\Dns\Providers\HetznerProvider;
use Pterodactyl\Services\Dns\Providers\PorkbunProvider;
use Pterodactyl\Services\Dns\Providers\Route53Provider;
use Pterodactyl\Services\Dns\Providers\DNSimpleProvider;
use Pterodactyl\Services\Dns\Providers\SpaceshipProvider;
use Pterodactyl\Services\Dns\Providers\CloudflareProvider;
use Pterodactyl\Services\Dns\Providers\InfomaniakProvider;

enum Providers: string
{
    case CLOUDFLARE = 'cloudflare';
    case HETZNER = 'hetzner';
    case ROUTE53 = 'route53';
    case DNSIMPLE = 'dnsimple';
    case BUNNY = 'bunny';
    case SPACESHIP = 'spaceship';
    case MARQUE = 'marque';
    case INFOMANIAK = 'infomaniak';
    case PORKBUN = 'porkbun';
    case OVH = 'ovh';

    private const CLASS_MAP = [
        self::CLOUDFLARE->value => CloudflareProvider::class,
        self::HETZNER->value => HetznerProvider::class,
        self::ROUTE53->value => Route53Provider::class,
        self::DNSIMPLE->value => DNSimpleProvider::class,
        self::BUNNY->value => BunnyProvider::class,
        self::SPACESHIP->value => SpaceshipProvider::class,
        self::MARQUE->value => MarqueProvider::class,
        self::INFOMANIAK->value => InfomaniakProvider::class,
        self::PORKBUN->value => PorkbunProvider::class,
        self::OVH->value => OvhProvider::class,
    ];

    public static function all(): array
    {
        $result = [];
        foreach (self::cases() as $case) {
            $result[$case->value] = self::getClass($case->value);
        }

        return $result;
    }

    /**
     * Returns providers with name and description.
     */
    public static function allWithDescriptions(): array
    {
        $result = [];
        foreach (self::cases() as $case) {
            $result[$case->value] = [
                'name' => __("admin.domains.providers.{$case->value}"),
                'description' => __("admin.domains.providers.{$case->value}"),
            ];
        }

        return $result;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getClassName(): string
    {
        return self::CLASS_MAP[$this->value];
    }

    public static function getClass(string $provider): string
    {
        return self::from($provider)->getClassName();
    }
}
