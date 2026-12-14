<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The user's own books ("Mi biblioteca"). index is implemented (#45).
 */
#[Group('My books')]
class MyBookController extends Controller
{
    /** Every status except withdrawn: withdrawing is how a book leaves the library. */
    private const LISTED_STATUSES = ['available', 'locked', 'reserved', 'delivered', 'paused', 'hidden'];

    /**
     * Mostrar la biblioteca del usuario
     *
     * RF-12. Mis libros en todos los estados menos `withdrawn` (un libro retirado ya no aparece),
     * del más reciente al más antiguo, 20 por página.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            /** Solo los libros en este estado. `withdrawn` no se acepta (422). */
            'status' => ['sometimes', Rule::in(self::LISTED_STATUSES)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $books = $request->user()->books()
            ->where('status', '!=', 'withdrawn')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->withCardRelations($request->user())
            ->paginate(20)
            ->withQueryString();

        return CatalogBookResource::collection($books);
    }
}
