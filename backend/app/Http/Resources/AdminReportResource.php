<?php

namespace App\Http\Resources;

use App\Models\UserReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A report as the admin panel sees it (AdminReport in the API contract), with both people.
 * Expects UserReport::adminRelations() loaded.
 *
 * @mixin UserReport
 */
class AdminReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reporter' => new UserSummaryResource($this->reporter),
            /** Con sus strikes actuales. */
            'reported_user' => new AdminUserResource($this->reported),
            /** Código del motivo. */
            'reason' => $this->reason->code,
            'description' => $this->description,
            /** Desde qué solicitud se denunció; mientras la denuncia esté abierta se puede leer su chat. */
            'offer_id' => $this->offer_id,
            /** `open`, `valid` o `dismissed`. */
            'status' => $this->status,
            /** `null` si sigue abierta. */
            'resolution' => $this->status === 'open' ? null : [
                'admin' => $this->resolver === null ? null : new UserSummaryResource($this->resolver),
                'reason' => $this->resolution_note,
                /** `false` si se descartó, o si ese denunciante ya le había sumado un strike (RN-25). */
                'strike_added' => $this->strike_added,
                'resolved_at' => $this->resolved_at,
            ],
            'created_at' => $this->created_at,
            /** Solo en el detalle: las demás denuncias contra la misma persona, de la más reciente a la más antigua. */
            'reported_user_history' => $this->when(
                $this->reported->relationLoaded('reportsReceived'),
                fn () => $this->reported->reportsReceived->where('id', '!=', $this->id)->values()->map(fn (UserReport $other) => [
                    'id' => $other->id,
                    'reason' => $other->reason->code,
                    'status' => $other->status,
                    'strike_added' => $other->strike_added,
                    'created_at' => $other->created_at,
                ]),
            ),
        ];
    }
}
