<?php

return [
    /*
    |--------------------------------------------------------------------------
    | CDN
    |--------------------------------------------------------------------------
    |
    | Information for the panel to use when contacting the CDN to confirm
    | if panel is up to date.
    */

    'cdn' => [
        'cache_time' => 60,
        'url' => 'https://blueprint.zip/api/latest/hydrodactyl',
    ],

    /*
    |--------------------------------------------------------------------------
    | Translations
    |--------------------------------------------------------------------------
    |
    | Admin -> Settings -> Translations pulls translations from the public
    | Tolgee Content Delivery URL (<cdn_url>/<locale>.json); no API key is
    | needed for that. The CDN has no index of languages, so when a Tolgee API
    | key is set the project's languages are listed through the API (the key
    | is only used for that); otherwise the languages below are pulled.
    | Folders already present in resources/lang are always pulled too, and
    | English keys that are not in Tolgee yet are kept.
    |
    | Each setting comes from .env first (the same variables
    | bin/pullTranslations.sh reads), then from the admin panel ("stored_*",
    | filled in from the database), then from "defaults". A value set in .env
    | cannot be changed from the panel.
    |
    */

    'translations' => [
        'cdn_url' => env('TRANSLATIONS_CDN_URL'),
        'timeout' => env('TRANSLATIONS_CDN_TIMEOUT'),
        'api_key' => env('TOLGEE_API_KEY'),
        'api_url' => env('TOLGEE_API_URL'),
        'project_id' => env('TOLGEE_PROJECT_ID'),

        'stored_cdn_url' => '',
        'stored_timeout' => '',
        'stored_api_key' => '',
        'stored_api_url' => '',
        'stored_project_id' => '',

        'defaults' => [
            'cdn_url' => 'https://cdn.tolg.ee/6f3147f1793d86f7b981c8b676991549',
            'timeout' => '15',
            'api_url' => 'https://app.tolgee.io',
            'project_id' => '37001',
            'api_key' => '',
        ],

        'languages' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRANSLATIONS_CDN_LANGUAGES', 'ca-ES,de-DE,en-US,es-ES,la-VA,nl-NL,pt-BR,ru-RU')),
        ))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Marketplace (Plugin & Mod Installer)
    |--------------------------------------------------------------------------
    |
    | Configuration for the native plugin/mod installer available to Minecraft
    | servers. The panel proxies marketplace searches through itself so that a
    | correct User-Agent can be sent, responses can be cached, and the browser
    | never has to deal with CORS.
    |
    | Actual file installation is performed by the existing per-daemon
    | "pull file" mechanism (POST /files/pull), which downloads the resolved
    | URL directly on the daemon and writes it into the egg's mods/plugins
    | folder.
    |
    */

    'marketplace' => [
        'timeout' => (int) env('MARKETPLACE_TIMEOUT', 15),
        'cache_ttl' => (int) env('MARKETPLACE_CACHE_TTL', 120),

        'sources' => [
            'modrinth' => [
                'enabled' => (bool) env('MARKETPLACE_MODRINTH_ENABLED', true),
                'base_url' => 'https://api.modrinth.com/v2',
                'web_url' => 'https://modrinth.com',
                // CDN hosts a resolved download URL is permitted to point at.
                // Anything else (loopback, RFC1918, metadata endpoints, etc.) is
                // rejected before the URL ever reaches the daemon — see
                // AbstractMarketplaceSource::assertSafeDownloadUrl().
                'download_hosts' => ['cdn.modrinth.com', 'cdn-raw.modrinth.com', 'github.com', 'raw.githubusercontent.com'],
            ],

            // Plugin-only sources.
            'hangar' => [
                // PaperMC's plugin platform (https://hangar.papermc.io). Always
                // enabled — it is a public, keyless API.
                'enabled' => (bool) env('MARKETPLACE_HANGAR_ENABLED', true),
                'base_url' => 'https://hangar.papermc.io/api/v1',
                'web_url' => 'https://hangar.papermc.io',
                // CDN serving project avatars. The projects list endpoint omits
                // avatar data, but avatars are addressable by numeric project id
                // at a stable CDN path — see HangarSource::iconUrl().
                'cdn_url' => 'https://hangarcdn.papermc.io',
                // Download endpoints redirect (302) to the real artifact, so we
                // allowlist the hangar host and let the daemon follow the redirect.
                'download_hosts' => ['hangar.papermc.io'],
            ],

            'spiget' => [
                // Spigot resource API (https://spiget.org). Keyless.
                'enabled' => (bool) env('MARKETPLACE_SPIGET_ENABLED', true),
                'base_url' => 'https://api.spiget.org/v2',
                'web_url' => 'https://www.spigotmc.org',
                'download_hosts' => ['api.spiget.org'],
            ],
        ],

        // Destination folder written for each content type. Mods always land in
        // the loader's "mods" directory (Fabric/Forge/NeoForge/Quilt); plugins
        // land in "plugins".
        'destinations' => [
            'mod' => 'mods',
            'plugin' => 'plugins',
        ],
    ],
];
