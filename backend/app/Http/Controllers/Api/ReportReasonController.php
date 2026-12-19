<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReportReasonResource;
use App\Models\ReportReason;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Reports')]
class ReportReasonController extends Controller
{
    /**
     * Mostrar los motivos de denuncia
     *
     * Para el formulario de denuncia. En el orden en que se muestran, con «Otro» al final.
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        return ReportReasonResource::collection(ReportReason::orderBy('id')->get());
    }
}
