<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of a lookup table (binding_types, book_conditions, defects…): the code the API works with and the
 * Spanish name people read. The same shape as CategoryResource and LanguageResource, so the front end shows
 * the name from the database instead of keeping its own list.
 */
class LookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @example very_good */
            'code' => $this->code,
            /** @example Muy bueno */
            'name' => $this->name,
        ];
    }
}
