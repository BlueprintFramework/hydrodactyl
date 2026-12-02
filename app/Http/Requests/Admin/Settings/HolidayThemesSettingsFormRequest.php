<?php

namespace Pterodactyl\Http\Requests\Admin\Settings;

use Pterodactyl\Http\Requests\Admin\AdminFormRequest;

class HolidayThemesSettingsFormRequest extends AdminFormRequest
{
    public function rules(): array
    {
        return [
            'app:holiday_themes' => 'required|array',
            'app:holiday_themes.halloween' => 'required|boolean',
            'app:holiday_themes.christmas' => 'required|boolean',
            'app:holiday_themes.easter' => 'required|boolean',
            'app:holiday_themes.always_on' => 'required|boolean',
        ];
    }

    public function normalize(?array $only = null): array
    {
        $input = (array) $this->input('app:holiday_themes', []);

        return [
            'app:holiday_themes' => json_encode([
                'halloween' => filter_var($input['halloween'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'christmas' => filter_var($input['christmas'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'easter' => filter_var($input['easter'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'always_on' => filter_var($input['always_on'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]),
        ];
    }
}
