<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * What Laravel Echo needs to connect to Reverb (#70): the public key and where the server is.
 * Angular asks for it when it opens a chat, so the same build works locally and on Laravel Cloud (which sets
 * the REVERB_* variables itself). Never the secret: that one only signs on the server.
 */
#[Group('Chat')]
class BroadcastingConfigController extends Controller
{
    /**
     * Obtener la configuración del chat en tiempo real
     *
     * Lo que necesita Laravel Echo para conectarse a Reverb: la clave pública, el host, el puerto y el esquema.
     * `data: null` si el servidor no tiene Reverb configurado: entonces el chat funciona sin tiempo real
     * (volviendo a pedir `GET /offers/{offer}/messages` cada pocos segundos). Público, sin token.
     */
    public function __invoke(): JsonResponse
    {
        $reverb = config('broadcasting.connections.reverb');

        if (config('broadcasting.default') !== 'reverb' || empty($reverb['key']) || empty($reverb['options']['host'])) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'key' => $reverb['key'],
                'host' => $reverb['options']['host'],
                'port' => (int) $reverb['options']['port'],
                'scheme' => $reverb['options']['scheme'],
            ],
        ]);
    }
}
