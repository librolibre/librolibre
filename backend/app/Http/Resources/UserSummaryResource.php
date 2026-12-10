<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A user in a list or a card (UserSummary in the API contract): id, username and photo.
 *
 * @mixin User
 */
class UserSummaryResource extends JsonResource
{
    /**
     * @return array{id: int, username: string, photo_url: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));

        return [
            'id' => $this->id,
            'username' => $this->username,
            /** @var string|null */
            'photo_url' => $this->photo_path ? $photosDisk->url($this->photo_path) : null,
        ];
    }
}
