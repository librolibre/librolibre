<?php

namespace App\Http\Requests;

use App\Models\Offer;
use App\Models\ReportReason;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /reports (#75). Here, what is wrong in the form (422); who can be reported is a rule of ReportService (409).
 */
class StoreReportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reported_user_id' => ['bail', 'required', 'integer', Rule::exists('users', 'id')->whereNot('status', 'deleted')],
            /** Código del motivo (los de `GET /report-reasons`). */
            'reason' => ['bail', 'required', 'string', Rule::exists('report_reasons', 'code')],
            /** Obligatoria si el motivo la pide (`other`). */
            'description' => [Rule::requiredIf(fn () => $this->reasonNeedsDescription()), 'nullable', 'string', 'max:500'],
            /** Solicitud o chat desde el que se denuncia. Tiene que ser una solicitud entre los dos. */
            'offer_id' => ['bail', 'nullable', 'integer', $this->betweenTheTwo(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.required' => 'Explica qué ha pasado: este motivo necesita una descripción.',
        ];
    }

    private function reasonNeedsDescription(): bool
    {
        return is_string($this->input('reason'))
            && ReportReason::where('code', $this->input('reason'))->where('requires_description', true)->exists();
    }

    /** The same message whether the offer doesn't exist or is someone else's, so nobody can find out which. */
    private function betweenTheTwo(string $attribute, mixed $value, Closure $fail): void
    {
        $offer = Offer::with('requestedBook')->find((int) $value);
        $reported = filter_var($this->input('reported_user_id'), FILTER_VALIDATE_INT) ?: 0;

        /** @var User $reporter */
        $reporter = $this->user();

        $between = $offer !== null && $offer->isParty($reporter)
            && in_array($reported, [$offer->requester_id, $offer->requestedBook->user_id], true);

        if (! $between) {
            $fail('La solicitud indicada no es entre tú y ese usuario.');
        }
    }
}
