<?php

namespace App\Http\Resources;

use App\Models\Rating;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A rating (Rating in the API contract). Needs the rater loaded and is_published selected
 * (Rating::withIsPublished()), so a list doesn't run a query per rating.
 *
 * @mixin Rating
 */
class RatingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));

        return [
            'id' => $this->id,
            'offer_id' => $this->offer_id,
            /** Quien valora (UserSummary). */
            'rater' => [
                'id' => $this->rater->id,
                'username' => $this->rater->username,
                /** @var string|null */
                'photo_url' => $this->rater->photo_path ? $photosDisk->url($this->rater->photo_path) : null,
            ],
            /** De 1 a 5. */
            'score' => $this->score,
            'comment' => $this->comment,
            /** `true` cuando las dos partes han valorado (RN-13). */
            'is_published' => (bool) $this->is_published,
            'created_at' => $this->created_at,
        ];
    }
}
