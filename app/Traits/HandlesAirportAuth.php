<?php

namespace App\Traits;

use App\Models\AirportTraveler;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Support\EpassCallbackContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Handles multi-account tolerant passport linking specifically for Airport Mode.
 * Duplicate-owner rejection is omitted so multiple travelers or repeat visits
 * can link passports smoothly.
 */
trait HandlesAirportAuth
{
    /**
     * Process inbound ePass link callback without blocking duplicate epass_uuid.
     */
    protected function handleAirportPassportLink(Request $request, AirportTraveler $traveler): ?AirportTraveler
    {
        $callback = EpassCallbackContext::peek($request);
        $action = trim((string) ($callback['action'] ?? ''))
            ?: trim((string) ($request->input('action') ?? $request->input('epass_callback_action') ?? ''));
        $epassUuid = trim((string) ($callback['epass_uuid'] ?? ''))
            ?: trim((string) ($request->input('epass_callback_epass_uuid') ?? $request->input('epass_uuid') ?? ''));

        if ($epassUuid === '') {
            $verified = EpassCallbackContext::consumeVerified($request, 'link');
            if ($verified && !empty($verified->epassUuid)) {
                $action = 'link';
                $epassUuid = trim((string) $verified->epassUuid);
            }
        }

        if ($action !== 'link' || $epassUuid === '') {
            if ($action === 'link') {
                EpassCallbackContext::consume($request);
            }

            return null;
        }

        try {
            $epassUser = EpassUser::query()->whereKey($epassUuid)->firstOrFail();
            $traveler = $traveler->linkFromEpassUser($epassUser);
            EpassCallbackContext::consume($request);

            return $traveler;
        } catch (\Throwable $e) {
            Log::error('[AIRPORT_AUTH_TRAIT][LINK_EXCEPTION]', [
                'traveler_id' => $traveler->id,
                'epass_uuid' => $epassUuid,
                'error' => $e->getMessage(),
            ]);
            EpassCallbackContext::consume($request);

            return null;
        }
    }
}
