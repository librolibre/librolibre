<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IsbnLookupRequest;
use App\Services\OpenLibraryService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;

/**
 * GET /isbn/{isbn} (#39): a book's data from Open Library, so the user doesn't type it.
 * IsbnLookupRequest cleans and validates the ISBN (422 if malformed); OpenLibraryService does the lookup.
 */
#[Group('Reference data')]
class IsbnController extends Controller
{
    /**
     * Buscar los datos de un libro por ISBN
     *
     * Consulta Open Library (con caché). Si el libro no existe u Open Library no responde,
     * devuelve `found: false` para que el usuario pueda rellenar los datos manualmente.
     */
    #[Response(status: 422, description: 'Error de validación.', type: 'array{message: string, errors: array}')]
    public function __invoke(IsbnLookupRequest $request, OpenLibraryService $openLibrary)
    {
        // The clean ISBN (IsbnLookupRequest removed hyphens and spaces), never the raw route parameter
        return response()->json($openLibrary->lookup($request->validated('isbn')));
    }
}
