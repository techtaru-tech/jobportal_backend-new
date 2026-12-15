<?php

namespace App\Http\Controllers\Api;

use App\Support\ApiResponse;
use App\Support\IndiaPlaces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /places/resolve — the listed state and district for what a map pick or
 * GPS fix named (its city, district, state, address and pincode), so the
 * app's state / district pickers fill in exactly as the server will price.
 * Both are '' when nothing on the lists fits.
 */
class PlaceController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $v = $request->validate([
            'city' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'pincode' => ['nullable', 'string', 'max:12'],
        ]);

        [$state, $district] = IndiaPlaces::resolve($v);

        return ApiResponse::data(['state' => $state, 'district' => $district]);
    }
}
