<?php

namespace Pterodactyl\Http\Requests\Admin\Settings;

use Pterodactyl\Http\Requests\Admin\AdminFormRequest;

class TranslationSettingsFormRequest extends AdminFormRequest
{
    /** Settings the panel can keep, each stored as hydrodactyl:translations:stored_<field>. */
    public const FIELDS = ['api_url', 'api_key', 'project_id', 'cdn_url', 'timeout'];

    /**
     * Every field is optional and only the ones sent are changed; an empty
     * value clears it, so the .env value or the default applies again.
     */
    public function rules(): array
    {
        return [
            'hydrodactyl:translations:stored_api_url' => ['sometimes', 'nullable', 'string', 'max:255', 'url:http,https'],
            'hydrodactyl:translations:stored_api_key' => ['sometimes', 'nullable', 'string', 'max:255', 'starts_with:tgpak_,tgpat_'],
            'hydrodactyl:translations:stored_project_id' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            // The pull refuses a CDN URL that is not HTTPS.
            'hydrodactyl:translations:stored_cdn_url' => ['sometimes', 'nullable', 'string', 'max:255', 'url:https'],
            'hydrodactyl:translations:stored_timeout' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
        ];
    }
}
