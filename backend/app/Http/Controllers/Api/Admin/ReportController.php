<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReportResource;
use App\Models\UserReport;
use App\Services\ReportService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The admin panel's reports (#77): the list, the detail and resolving them. Only admins get here (the admin Gate, #32).
 * Making a report is Api\ReportController (#75).
 */
#[Group('Admin')]
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
    ) {}

    /**
     * Mostrar lista de denuncias
     *
     * RF-37, CU-20. De la más reciente a la más antigua, 20 por página. Por defecto, las abiertas; con `status=all`, todas.
     * `q` busca en el nombre de usuario y el email del denunciado y del denunciante, sin distinguir mayúsculas.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            /** Nombre de usuario o email, del denunciado o del denunciante. */
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            /** Por defecto `open`; `all`, en cualquier estado. */
            'status' => ['sometimes', 'in:open,valid,dismissed,all'],
            /** Código del motivo (los de `GET /report-reasons`). */
            'reason' => ['sometimes', 'string', Rule::exists('report_reasons', 'code')],
            /** Solo las denuncias contra este usuario. */
            'reported_user_id' => ['sometimes', 'integer'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $status = $filters['status'] ?? 'open';

        $reports = UserReport::query()
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $matches = fn (Builder $user) => $user->where(fn (Builder $w) => $w
                    ->where('username', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like));
                $query->where(fn (Builder $either) => $either
                    ->whereHas('reported', $matches)
                    ->orWhereHas('reporter', $matches));
            })
            ->when($filters['reason'] ?? null, fn ($query, $code) => $query->whereRelation('reason', 'code', $code))
            ->when($filters['reported_user_id'] ?? null, fn ($query, $id) => $query->where('reported_user_id', $id))
            ->with(UserReport::adminRelations())
            ->latest()
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return AdminReportResource::collection($reports);
    }

    /**
     * Ver una denuncia
     *
     * Con `reported_user_history`: las demás denuncias contra la misma persona. Si tiene `offer_id` y sigue abierta,
     * se puede leer el chat con `GET /offers/{offer}/messages`.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function show(UserReport $report): AdminReportResource
    {
        return $this->detail($report);
    }

    /**
     * Marcar una denuncia como válida
     *
     * RF-39 a RF-41. Suma un strike al denunciado, salvo que ese denunciante ya le hubiera sumado uno (RN-25). Con tres
     * strikes, la cuenta se suspende automáticamente y sus intercambios en curso se cancelan (RN-26).
     * El denunciado recibe `strike_received` con el `reason` tal cual: no debe decir quién le denunció (RN-23).
     * El denunciante recibe `report_resolved`, sin la decisión (RN-27). Si ya estaba resuelta, 409 `INVALID_STATUS`.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function markAsValid(Request $request, UserReport $report): AdminReportResource
    {
        $this->reports->markAsValid($report, $request->user(), $this->decision($request));

        return $this->detail($report);
    }

    /**
     * Descartar una denuncia
     *
     * No suma strikes, y el denunciado no recibe ningún aviso. El denunciante recibe `report_resolved`, sin la
     * decisión (RN-27). Si ya estaba resuelta, 409 `INVALID_STATUS` (RN-24).
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function dismiss(Request $request, UserReport $report): AdminReportResource
    {
        $this->reports->dismiss($report, $request->user(), $this->decision($request));

        return $this->detail($report);
    }

    private function decision(Request $request): string
    {
        return $request->validate([
            /** Motivo de la decisión (queda registrado). */
            'reason' => ['required', 'string', 'max:500'],
        ])['reason'];
    }

    private function detail(UserReport $report): AdminReportResource
    {
        $report = $report->fresh(UserReport::adminRelations());
        $report->reported->load(['reportsReceived' => fn ($query) => $query->with('reason')->latest()->orderByDesc('id')]);

        return new AdminReportResource($report);
    }
}
