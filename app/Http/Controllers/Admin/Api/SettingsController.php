<?php

namespace Pterodactyl\Http\Controllers\Admin\Api;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Enums\Captcha\Captchas;
use Illuminate\Contracts\Console\Kernel;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Providers\SettingsServiceProvider;
use Pterodactyl\Traits\Helpers\AvailableLanguages;
use Pterodactyl\Services\Translations\TranslationPullService;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Http\Requests\Admin\Settings\BaseSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\MailSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\CaptchaSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\PasskeySettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\AdvancedSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\TranslationSettingsFormRequest;
use Pterodactyl\Http\Requests\Admin\Settings\CustomNavigationSettingsFormRequest;

class SettingsController extends Controller
{
    use AvailableLanguages;

    /**
     * SettingsController constructor.
     */
    public function __construct(
        private ConfigRepository $config,
        private Encrypter $encrypter,
        private Kernel $kernel,
        private SettingsRepositoryInterface $settings,
        private TranslationPullService $translations,
    ) {
    }

    /**
     * Return the current values for every settings group.
     */
    public function index(): JsonResponse
    {
        $items = collect(json_decode((string) $this->config->get('app.custom_nav_items', '[]'), true) ?: [])
            ->take(3)
            ->map(fn ($item) => [
                'label' => $item['label'] ?? '',
                'url' => $item['url'] ?? '',
                'icon' => $item['icon'] ?? 'link',
            ])
            ->values();

        while ($items->count() < 3) {
            $items->push(['label' => '', 'url' => '', 'icon' => 'link']);
        }

        return response()->json([
            'general' => [
                'app:name' => $this->config->get('app.name'),
                'app:locale' => $this->config->get('app.locale'),
                'pterodactyl:auth:2fa_required' => (int) $this->config->get('pterodactyl.auth.2fa_required'),
            ],
            'advanced' => [
                'pterodactyl:guzzle:timeout' => (int) $this->config->get('pterodactyl.guzzle.timeout'),
                'pterodactyl:guzzle:connect_timeout' => (int) $this->config->get('pterodactyl.guzzle.connect_timeout'),
                'pterodactyl:client_features:allocations:enabled' => (bool) $this->config->get('pterodactyl.client_features.allocations.enabled'),
                'pterodactyl:client_features:allocations:range_start' => $this->config->get('pterodactyl.client_features.allocations.range_start'),
                'pterodactyl:client_features:allocations:range_end' => $this->config->get('pterodactyl.client_features.allocations.range_end'),
                'pterodactyl:client_features:groups:enabled' => (bool) $this->config->get('pterodactyl.client_features.groups.enabled'),
                'pterodactyl:client_features:schedules:per_schedule_task_limit' => (int) $this->config->get('pterodactyl.client_features.schedules.per_schedule_task_limit', 10),
                'pterodactyl:client_features:schedules:stuck_timeout' => (int) $this->config->get('pterodactyl.client_features.schedules.stuck_timeout', 1800),
                'pterodactyl:client_features:resource_history:enabled' => (bool) $this->config->get('pterodactyl.client_features.resource_history.enabled', true),
                'pterodactyl:client_features:resource_history:samples' => (int) $this->config->get('pterodactyl.client_features.resource_history.samples', 20),
            ],
            'mail' => [
                'enabled' => $this->config->get('mail.default') === 'smtp',
                'mail:mailers:smtp:host' => $this->config->get('mail.mailers.smtp.host'),
                'mail:mailers:smtp:port' => (int) $this->config->get('mail.mailers.smtp.port'),
                'mail:mailers:smtp:encryption' => $this->config->get('mail.mailers.smtp.encryption'),
                'mail:mailers:smtp:username' => $this->config->get('mail.mailers.smtp.username'),
                'mail:from:address' => $this->config->get('mail.from.address'),
                'mail:from:name' => $this->config->get('mail.from.name'),
            ],
            'captcha' => [
                'providers' => Captchas::all(),
                'pterodactyl:captcha:provider' => $this->config->get('pterodactyl.captcha.provider', 'none'),
                'pterodactyl:captcha:turnstile:site_key' => $this->config->get('pterodactyl.captcha.turnstile.site_key', ''),
                'pterodactyl:captcha:turnstile:secret_key' => $this->config->get('pterodactyl.captcha.turnstile.secret_key', ''),
                'pterodactyl:captcha:hcaptcha:site_key' => $this->config->get('pterodactyl.captcha.hcaptcha.site_key', ''),
                'pterodactyl:captcha:hcaptcha:secret_key' => $this->config->get('pterodactyl.captcha.hcaptcha.secret_key', ''),
                'pterodactyl:captcha:recaptcha:site_key' => $this->config->get('pterodactyl.captcha.recaptcha.site_key', ''),
                'pterodactyl:captcha:recaptcha:secret_key' => $this->config->get('pterodactyl.captcha.recaptcha.secret_key', ''),
                'pterodactyl:captcha:cap:site_key' => $this->config->get('pterodactyl.captcha.cap.site_key', ''),
                'pterodactyl:captcha:cap:secret_key' => $this->config->get('pterodactyl.captcha.cap.secret_key', ''),
                'pterodactyl:captcha:cap:server_url' => $this->config->get('pterodactyl.captcha.cap.server_url', ''),
            ],
            'custom_navigation' => [
                'items' => $items,
            ],
            'passkeys' => [
                'passkeys:enabled' => (bool) $this->config->get('passkeys.enabled', true),
                'passkeys:max_per_user' => max(0, (int) $this->config->get('passkeys.max_per_user', 10)),
                'passkeys:relying_party_id' => (string) $this->config->get('passkeys.relying_party_id', ''),
                'passkeys:allowed_origins' => implode(', ', (array) $this->config->get('passkeys.allowed_origins', [])),
            ],
            'translations' => $this->translationSettings(),
            'languages' => $this->getAvailableLanguages(true),
        ]);
    }

    /**
     * Update the general settings.
     */
    public function updateGeneral(BaseSettingsFormRequest $request): JsonResponse
    {
        return $this->store($request->normalize());
    }

    /**
     * Update the advanced settings.
     */
    public function updateAdvanced(AdvancedSettingsFormRequest $request): JsonResponse
    {
        return $this->store($request->normalize());
    }

    /**
     * Update the mail settings.
     *
     * @throws DisplayException
     */
    public function updateMail(MailSettingsFormRequest $request): JsonResponse
    {
        if ($this->config->get('mail.default') !== 'smtp') {
            throw new DisplayException(__('exceptions.admin.mail_smtp_only'));
        }

        return $this->store($request->normalize());
    }

    /**
     * Update the captcha settings.
     */
    public function updateCaptcha(CaptchaSettingsFormRequest $request): JsonResponse
    {
        return $this->store($request->normalize());
    }

    /**
     * Update the passkey settings.
     */
    public function updatePasskeys(PasskeySettingsFormRequest $request): JsonResponse
    {
        return $this->store($request->normalize());
    }

    /**
     * Save the Tolgee settings kept in the panel. Only the fields sent are
     * changed; an empty value clears one. A value set in .env always wins,
     * so the panel refuses to store one alongside it. A new API key is
     * checked against Tolgee (with the URL and project ID being saved)
     * before it is kept.
     */
    public function updateTranslations(TranslationSettingsFormRequest $request): JsonResponse
    {
        $values = [];

        foreach (TranslationSettingsFormRequest::FIELDS as $field) {
            $input = "hydrodactyl:translations:stored_{$field}";

            if (!$request->has($input)) {
                continue;
            }

            if (filled($this->config->get("hydrodactyl.translations.{$field}"))) {
                throw ValidationException::withMessages([$input => __('exceptions.admin.translations_setting_in_env')]);
            }

            $values[$input] = trim((string) $request->input($input, ''));
        }

        $key = $values['hydrodactyl:translations:stored_api_key'] ?? '';

        if ($key !== '') {
            $result = $this->translations->listLanguages($key, [
                'api_url' => $values['hydrodactyl:translations:stored_api_url'] ?? null,
                'project_id' => $values['hydrodactyl:translations:stored_project_id'] ?? null,
                'timeout' => $values['hydrodactyl:translations:stored_timeout'] ?? null,
            ]);

            if (isset($result['error'])) {
                throw ValidationException::withMessages(['hydrodactyl:translations:stored_api_key' => $result['error']]);
            }
        }

        return $this->store($values);
    }

    /**
     * Check a Tolgee API key without saving anything: the key typed in the
     * form, or else the one in use, with any URL, project ID and timeout
     * typed alongside it.
     *
     * @throws DisplayException
     */
    public function testTranslations(Request $request): JsonResponse
    {
        $key = trim((string) $request->input('api_key', '')) ?: $this->translations->apiKey();

        if ($key === '') {
            throw new DisplayException(__('exceptions.admin.translations_api_key_missing'));
        }

        $result = $this->translations->listLanguages($key, $request->only(['api_url', 'project_id', 'timeout']));

        if (isset($result['error'])) {
            throw new DisplayException($result['error']);
        }

        return response()->json(['languages' => $result['languages']]);
    }

    /**
     * Each Tolgee setting as the form needs it: what the panel saved, what
     * .env sets (which wins), and the default. The API key is never sent.
     */
    private function translationSettings(): array
    {
        $fields = [];

        foreach (TranslationSettingsFormRequest::FIELDS as $field) {
            if ($field === 'api_key') {
                continue;
            }

            $env = (string) $this->config->get("hydrodactyl.translations.{$field}");

            $fields[$field] = [
                'value' => (string) $this->config->get("hydrodactyl.translations.stored_{$field}"),
                'env' => $env !== '' ? $env : null,
                'default' => (string) $this->config->get("hydrodactyl.translations.defaults.{$field}"),
            ];
        }

        return [
            'api_key_from_env' => filled($this->config->get('hydrodactyl.translations.api_key')),
            'api_key_saved' => filled($this->config->get('hydrodactyl.translations.stored_api_key')),
            'fields' => $fields,
        ];
    }

    /**
     * Update the custom navigation settings.
     */
    public function updateCustomNavigation(CustomNavigationSettingsFormRequest $request): JsonResponse
    {
        return $this->store($request->normalize());
    }

    /**
     * Persist a set of settings keys and restart the queue worker.
     */
    private function store(array $values): JsonResponse
    {
        foreach ($values as $key => $value) {
            if (in_array($key, SettingsServiceProvider::getEncryptedKeys(), true) && !empty($value)) {
                $value = $this->encrypter->encrypt($value);
            }

            $this->settings->set('settings::' . $key, $value);
        }

        $this->kernel->call('queue:restart');

        return response()->json(['status' => 'ok']);
    }
}
