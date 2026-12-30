<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * The Google Maps key Angular needs to draw a map (#51). Anyone can see it in the browser, so in Google Cloud it must
 * only work from our domains. Never the Geocoding key (GOOGLE_MAPS_API_KEY): that one stays on the server.
 */
#[Group('Catalog')]
class MapsConfigController extends Controller
{
    /**
     * Obtener la clave del mapa
     *
     * La clave pública de Google Maps, limitada a nuestros dominios. `data: null` si el servidor no la tiene
     * configurada: entonces no se puede mostrar el mapa. Público, sin token.
     */
    public function __invoke(): JsonResponse
    {
        $key = config('services.google_maps.browser_key');

        return response()->json(['data' => $key ? ['key' => $key] : null]);
    }
}
