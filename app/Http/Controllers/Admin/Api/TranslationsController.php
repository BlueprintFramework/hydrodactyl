<?php

namespace Pterodactyl\Http\Controllers\Admin\Api;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Traits\Helpers\AvailableLanguages;
use Pterodactyl\Services\Translations\TranslationPullService;

class TranslationsController extends Controller
{
    use AvailableLanguages;

    public function __construct(private TranslationPullService $service)
    {
    }

    /**
     * Pull the latest published translations from the Tolgee CDN.
     */
    public function pull(): JsonResponse
    {
        $results = $this->service->pull();

        return response()->json([
            'results' => $results,
            // A newly published language becomes selectable straight away.
            'languages' => $this->getAvailableLanguages(true),
        ]);
    }
}
