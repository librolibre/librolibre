<?php

namespace App\Http\Resources;

use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A title, however many people have it (BookSuggestion in the API contract): a line of the search box's drop-down or a
 * popular book. The columns come grouped from CatalogController::autocomplete and popular.
 *
 * @mixin Book
 *
 * @property-read int $copies
 * @property-read int $first_id
 */
class BookSuggestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $copies = (int) $this->copies;

        return [
            'title' => $this->title,
            'author' => $this->author,
            'cover_url' => $this->cover_url,
            /** Cuántas personas lo ofrecen. */
            'copies' => $copies,
            /**
             * Para ir directamente a la ficha. `null` si hay varios ejemplares: entonces se busca el título en el catálogo.
             *
             * @var int|null
             */
            'book_id' => $copies === 1 ? (int) $this->first_id : null,
        ];
    }
}
