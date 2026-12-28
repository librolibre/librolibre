<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the Angular app from Laravel, on the same domain as the API.
 *
 * In production, Laravel Cloud's build command runs `ng build` and copies the result into public/.
 * Every page that is not the API (routes/web.php keeps api/, docs/, sanctum/ and up out) gets Angular's
 * page, and Angular's router shows the right screen (/libros/42, /perfil, /auth/callback…).
 *
 * Without a build (local development, with Angular on `ng serve` :4200) nothing changes:
 * `/` shows Laravel's welcome page and any other page is a 404.
 */
class SpaController extends Controller
{
    /**
     * Angular's page (angular.json, production). Not index.html: the server would send it for `/` without
     * asking Laravel, and browsers would keep the old home page after a deploy.
     */
    private const PAGE = 'app.html';

    public function __invoke(Request $request): Response
    {
        if (! self::isBuilt()) {
            abort_unless($request->is('/'), 404);

            return response()->view('welcome');
        }

        return self::index();
    }

    /** Whether `ng build` was copied into public/ (Laravel Cloud), or Angular runs on its own (local). */
    public static function isBuilt(): bool
    {
        return is_file(public_path(self::PAGE));
    }

    /**
     * Angular's page. It is never cached, so the next visit after a deploy loads the new version;
     * the JS and CSS files it points to have a hash in their name, so they can be cached.
     */
    public static function index(): BinaryFileResponse
    {
        return response()->file(public_path(self::PAGE), ['Cache-Control' => 'no-cache']);
    }
}
