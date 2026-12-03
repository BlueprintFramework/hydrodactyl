<?php

namespace Pterodactyl\Services\Translations;

use Illuminate\Support\Facades\Http;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * Pulls translated dictionaries from the public Tolgee Content Delivery CDN
 * into resources/lang/<locale>/ui.json, producing the same nested layout as
 * bin/pullTranslations.sh, without needing an API key.
 */
class TranslationPullService
{
    public const STATUS_UPDATED = 'updated';
    public const STATUS_UNCHANGED = 'unchanged';
    public const STATUS_NOT_PUBLISHED = 'not_published';
    public const STATUS_FAILED = 'failed';

    /** Same shape the locale dictionary route accepts, so no path can escape resources/lang. */
    private const LOCALE_PATTERN = '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/';

    /**
     * The source language. Keys are added to it in the repository before they
     * reach Tolgee, so a pull never removes keys from it, only updates values.
     */
    private const SOURCE_LOCALE = 'en-US';

    /** A full dictionary is well under 1 MiB; anything far larger is not ours. */
    private const MAX_BYTES = 10 * 1024 * 1024;

    private string $langPath;

    public function __construct(
        private ConfigRepository $config,
        private Filesystem $files,
        ?string $langPath = null,
    ) {
        $this->langPath = rtrim($langPath ?? resource_path('lang'), '/');
    }

    /**
     * Pull every known language and report what happened to each.
     *
     * @return array<int, array{locale: string, status: string, keys?: int, error?: string}>
     */
    public function pull(): array
    {
        $baseUrl = rtrim($this->setting('cdn_url'), '/');

        if (!str_starts_with($baseUrl, 'https://')) {
            throw new \RuntimeException('The translations CDN URL must use HTTPS.');
        }

        return array_map(fn (string $locale) => $this->pullLocale($baseUrl, $locale), $this->locales());
    }

    /**
     * Languages to try: English, the Tolgee project's languages (or the
     * configured list without an API key) and every existing folder.
     *
     * @return string[]
     */
    public function locales(): array
    {
        $local = $this->files->isDirectory($this->langPath)
            ? array_map('basename', $this->files->directories($this->langPath))
            : [];

        $locales = array_unique(array_merge(
            [self::SOURCE_LOCALE],
            $this->projectLanguages() ?? (array) $this->config->get('hydrodactyl.translations.languages', []),
            $local,
        ));
        $locales = array_filter(
            $locales,
            fn ($locale) => is_string($locale) && preg_match(self::LOCALE_PATTERN, $locale) === 1,
        );
        sort($locales);

        return array_values($locales);
    }

    /**
     * The key in use: from .env, else saved in the admin panel.
     */
    public function apiKey(): string
    {
        return $this->setting('api_key');
    }

    /**
     * A translations setting: from .env, else saved in the admin panel, else the default.
     */
    public function setting(string $name): string
    {
        foreach (["hydrodactyl.translations.{$name}", "hydrodactyl.translations.stored_{$name}", "hydrodactyl.translations.defaults.{$name}"] as $key) {
            $value = trim((string) $this->config->get($key));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function timeout(?string $override = null): int
    {
        return max(1, (int) ($override ?: $this->setting('timeout')));
    }

    /**
     * The Tolgee project's language tags, or null when no key is configured
     * or the listing fails (the pull then falls back to the configured list).
     *
     * @return string[]|null
     */
    private function projectLanguages(): ?array
    {
        $key = $this->apiKey();

        return $key === '' ? null : ($this->listLanguages($key)['languages'] ?? null);
    }

    /**
     * Ask the Tolgee API which languages the key's project has. Returns the
     * tags, or a translated, user-facing reason the key did not work.
     * $overrides holds values from the admin form that are not saved yet
     * (api_url, project_id, timeout); empty ones fall back to the settings.
     *
     * @param array<string, string|null> $overrides
     *
     * @return array{languages: string[]}|array{error: string}
     */
    public function listLanguages(string $key, array $overrides = []): array
    {
        $apiUrl = rtrim(trim((string) ($overrides['api_url'] ?? '')) ?: $this->setting('api_url'), '/');
        $projectId = trim((string) ($overrides['project_id'] ?? '')) ?: $this->setting('project_id');
        $timeout = $this->timeout($overrides['timeout'] ?? null);

        if ($projectId !== '') {
            $endpoint = "{$apiUrl}/v2/projects/" . rawurlencode($projectId) . '/languages';
        } elseif (str_starts_with($key, 'tgpak_')) {
            // A project key implies its project.
            $endpoint = "{$apiUrl}/v2/projects/languages";
        } else {
            return ['error' => __('exceptions.admin.translations_api_project_required')];
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['X-API-Key' => $key])
                ->acceptJson()
                ->get($endpoint, ['size' => 1000]);
        } catch (ConnectionException) {
            return ['error' => __('exceptions.admin.translations_api_unreachable')];
        }

        if (in_array($response->status(), [401, 403], true)) {
            return ['error' => __('exceptions.admin.translations_api_key_rejected')];
        }

        $tags = $response->successful() ? $response->json('_embedded.languages.*.tag') : null;

        if (!is_array($tags) || $tags === []) {
            return ['error' => __('exceptions.admin.translations_api_failed', ['status' => $response->status()])];
        }

        return ['languages' => array_values(array_filter($tags, 'is_string'))];
    }

    private function pullLocale(string $baseUrl, string $locale): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->accept('application/json')
                ->get("{$baseUrl}/{$locale}.json");
        } catch (ConnectionException) {
            return ['locale' => $locale, 'status' => self::STATUS_FAILED, 'error' => 'Could not reach the translations CDN.'];
        }

        // The CDN answers 403/404 for a language it does not publish.
        if (in_array($response->status(), [403, 404], true)) {
            return ['locale' => $locale, 'status' => self::STATUS_NOT_PUBLISHED];
        }

        if (!$response->successful()) {
            return ['locale' => $locale, 'status' => self::STATUS_FAILED, 'error' => "The CDN returned HTTP {$response->status()}."];
        }

        $body = $response->body();
        $flat = strlen($body) <= self::MAX_BYTES ? json_decode($body, true) : null;

        if (!$this->isFlatDictionary($flat)) {
            return ['locale' => $locale, 'status' => self::STATUS_FAILED, 'error' => 'The CDN did not return a valid dictionary.'];
        }

        if ($flat === []) {
            return ['locale' => $locale, 'status' => self::STATUS_NOT_PUBLISHED];
        }

        $directory = "{$this->langPath}/{$locale}";
        $target = "{$directory}/ui.json";

        $dictionary = $this->unflatten($flat);

        if ($locale === self::SOURCE_LOCALE && $this->files->exists($target)) {
            $existing = json_decode($this->files->get($target), true);

            if (is_array($existing)) {
                // Keep keys added locally but not yet pushed to Tolgee, and the file's key order.
                $dictionary = array_replace_recursive($existing, $dictionary);
            }
        }

        $contents = json_encode(
            $dictionary,
            // Objects throughout: keys such as "0" and "1" must not turn into a JSON list.
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT,
        ) . "\n";

        if ($this->files->exists($target) && $this->files->get($target) === $contents) {
            return ['locale' => $locale, 'status' => self::STATUS_UNCHANGED, 'keys' => count($flat)];
        }

        try {
            $this->files->ensureDirectoryExists($directory);
            // Write beside the target, then rename, so a reader never sees half a file.
            $temporary = "{$target}.tmp";
            if ($this->files->put($temporary, $contents) === false || !$this->files->move($temporary, $target)) {
                throw new \RuntimeException('write failed');
            }
        } catch (\Throwable) {
            return ['locale' => $locale, 'status' => self::STATUS_FAILED, 'error' => "Could not write {$locale}/ui.json; check that resources/lang is writable."];
        }

        return ['locale' => $locale, 'status' => self::STATUS_UPDATED, 'keys' => count($flat)];
    }

    private function isFlatDictionary(mixed $data): bool
    {
        // A JSON object decodes to a non-list array; only "{}" decodes to an empty list.
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            return false;
        }

        foreach ($data as $value) {
            if (!is_string($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Turn Tolgee's flat "a.b.c" keys into the nested dictionary the panel
     * reads, the way Tolgee's own nested export does: split on every dot, but
     * once a prefix is already a string, keep the rest as one literal key. So
     * "validation.attributes.allowed_ips.*" stays "allowed_ips.*" beside the
     * "allowed_ips" string, which is how Laravel looks it up. A key ending in
     * "." (a sentence such as "All rights reserved.") lands under an empty
     * child key, as UiJsonLoader expects.
     */
    public function unflatten(array $flat): array
    {
        $nested = [];

        foreach ($flat as $key => $value) {
            $segments = explode('.', (string) $key);
            $node = &$nested;

            while (count($segments) > 1 && !is_string($node[$segments[0]] ?? null)) {
                $segment = array_shift($segments);
                $node[$segment] ??= [];
                $node = &$node[$segment];
            }

            $leaf = implode('.', $segments);
            if (isset($node[$leaf]) && is_array($node[$leaf])) {
                $node[$leaf][''] = $value;
            } else {
                $node[$leaf] = $value;
            }
            unset($node);
        }

        return $nested;
    }
}
