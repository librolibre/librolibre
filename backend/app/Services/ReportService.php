<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\ReportReason;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Support\Facades\DB;

/**
 * Reporting a user (#75, RF-36). Reports are always about a person, never a book or a message.
 * Nobody is notified: the reported user must not know they were reported, let alone by whom (RN-23).
 */
class ReportService
{
    /**
     * @param  array{reason: string, description?: string|null, offer_id?: int|null}  $data  already validated
     *
     * @throws BusinessRuleException REPORT_NOT_ALLOWED, REPORT_ALREADY_OPEN
     */
    public function create(User $reporter, User $reported, array $data): UserReport
    {
        // RN-21
        if ($reporter->id === $reported->id) {
            throw new BusinessRuleException('REPORT_NOT_ALLOWED', 'No puedes denunciarte a ti mismo.');
        }
        if ($reported->isAdmin()) {
            throw new BusinessRuleException('REPORT_NOT_ALLOWED', 'No se puede denunciar a un administrador.');
        }

        return DB::transaction(function () use ($reporter, $reported, $data) {
            // One at a time per reporter, so two clicks at once don't leave two open reports (RN-22)
            User::whereKey($reporter->id)->lockForUpdate()->first();

            $alreadyOpen = UserReport::where('reporter_user_id', $reporter->id)
                ->where('reported_user_id', $reported->id)
                ->where('status', 'open')
                ->exists();

            if ($alreadyOpen) {
                throw new BusinessRuleException('REPORT_ALREADY_OPEN', 'Ya has denunciado a este usuario y estamos revisando la denuncia.');
            }

            $report = new UserReport([
                'reported_user_id' => $reported->id,
                'offer_id' => $data['offer_id'] ?? null,
                'reason_id' => ReportReason::where('code', $data['reason'])->value('id'),
                'description' => $data['description'] ?? null,
            ]);
            $report->forceFill(['reporter_user_id' => $reporter->id, 'status' => 'open'])->save();

            return $report;
        });
    }
}
