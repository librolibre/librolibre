<?php

namespace App\Http\Resources;

use App\Models\ReportReason;
use Illuminate\Http\Request;

/**
 * A reason to report someone: code and name, like any lookup table, and whether it must be explained.
 *
 * @mixin ReportReason
 */
class ReportReasonResource extends LookupResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            /** `true`: la denuncia necesita `description`. */
            'requires_description' => $this->requires_description,
        ];
    }
}
