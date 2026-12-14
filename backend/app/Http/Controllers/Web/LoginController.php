<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The web route named "login" (routes/web.php). Laravel sends browsers without a session there.
 * The login screen is in Angular («Entrar con Google»): when Laravel serves Angular (Laravel Cloud)
 * this is Angular's /login page; otherwise (local) it redirects to the front end.
 * API requests (Angular, JSON) never come here: without a token they get a JSON 401.
 */
class LoginController extends Controller
{
    public function index(): RedirectResponse|BinaryFileResponse
    {
        // Con Angular en el mismo dominio (Laravel Cloud), /login es la página de Angular:
        // redirigir a FRONTEND_URL nos devolvería a la portada - Laurence
        if (SpaController::isBuilt()) {
            return SpaController::index();
        }

        return redirect()->away(config('app.frontend_url'));
    }
}
