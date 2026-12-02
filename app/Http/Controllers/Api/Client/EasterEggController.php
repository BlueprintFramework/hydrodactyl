<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Pterodactyl\Services\Holiday\HolidayThemeService;

class EasterEggController extends ClientApiController
{
    public function __construct(private HolidayThemeService $themes)
    {
        parent::__construct();
    }

    /**
     * Whether the authenticated user can still find an egg this year.
     */
    public function show(Request $request): JsonResponse
    {
        $year = $this->themes->currentYear();

        $found = DB::table('easter_egg_claims')
            ->where('user_id', $request->user()->id)
            ->where('year', $year)
            ->exists();

        return new JsonResponse([
            'available' => $this->themes->active() === 'easter' && !$found,
            'found' => $found,
            'year' => $year,
        ]);
    }

    /**
     * Claim this year's egg and receive a random hidden message. Each user can
     * do this once per year; the unique index makes it safe against races.
     */
    public function store(Request $request): JsonResponse
    {
        if ($this->themes->active() !== 'easter') {
            throw new NotFoundHttpException();
        }

        $year = $this->themes->currentYear();
        $messages = trans('holiday.easter.messages');
        $message = is_array($messages) && count($messages) > 0
            ? (string) Arr::random($messages)
            : 'Happy Easter!';

        $inserted = DB::table('easter_egg_claims')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'year' => $year,
            'message' => $message,
            'created_at' => now(),
        ]);

        if ($inserted === 0) {
            throw new ConflictHttpException(__('holiday.easter.already_found'));
        }

        return new JsonResponse(['message' => $message, 'year' => $year]);
    }
}
