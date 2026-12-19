<?php

namespace App\Http\Resources;

use App\Models\UserReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A report as the person who made it sees it (OwnReport in the API contract). Expects reported and reason loaded.
 *
 * @mixin UserReport
 */
class OwnReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reported_user' => new UserSummaryResource($this->reported),
            /** Código del motivo. */
            'reason' => $this->reason->code,
            /** `open`, `valid` o `dismissed`. */
            'status' => $this->status,
            'created_at' => $this->created_at,
        ];
    }
}
