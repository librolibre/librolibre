<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportRequest;
use App\Http\Resources\OwnReportResource;
use App\Models\User;
use App\Services\ReportService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;

/**
 * Reporting a user (#75). Reviewing the reports is Admin\ReportController (#77).
 */
#[Group('Reports')]
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
    ) {}

    /**
     * Denunciar a un usuario
     *
     * RF-36, CU-17. Las denuncias son siempre sobre un usuario (no sobre libros ni mensajes). `offer_id` es opcional:
     * indica desde qué solicitud o chat se ha denunciado, y mientras la denuncia siga abierta un administrador puede
     * leer ese chat para resolverla. El denunciado no recibe ningún aviso (RN-23).
     * `409 REPORT_NOT_ALLOWED` al denunciarse a uno mismo o a un administrador (RN-21);
     * `409 REPORT_ALREADY_OPEN` si ya tengo una denuncia abierta contra esa persona (RN-22).
     */
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function store(StoreReportRequest $request): OwnReportResource
    {
        $data = $request->validated();

        $report = $this->reports->create($request->user(), User::findOrFail($data['reported_user_id']), $data);

        return new OwnReportResource($report->load(['reported', 'reason']));
    }
}
