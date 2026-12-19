<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\ReportReason;
use App\Models\User;
use App\Models\UserReport;
use App\Notifications\ReportResolved;
use App\Notifications\StrikeReceived;
use Illuminate\Support\Facades\DB;

/**
 * Reporting a user (#75, RF-36) and resolving the report (#77, RF-39 to RF-41). Reports are always about a person,
 * never a book or a message. The reported user is never told who reported them, nor that they were until a report
 * turns out to be valid (RN-23).
 */
class ReportService
{
    public function __construct(
        private readonly AccountService $accounts,
    ) {}

    /**
     * RF-40: the report is valid, so the reported user gets a strike and is notified. Only one strike per reporter
     * (RN-25): the next valid reports from the same person add none. With three, the account is suspended (RN-26).
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    public function markAsValid(UserReport $report, User $admin, string $reason): void
    {
        $this->resolve($report, $admin, 'valid', $reason, function (UserReport $locked) use ($reason) {
            $reported = User::whereKey($locked->reported_user_id)->lockForUpdate()->firstOrFail();

            // They deleted their account meanwhile: there is nobody to warn or suspend
            if ($reported->status === 'deleted') {
                return;
            }

            $alreadyCounted = UserReport::where('reporter_user_id', $locked->reporter_user_id)
                ->where('reported_user_id', $reported->id)
                ->where('strike_added', true)
                ->exists();

            if (! $alreadyCounted) {
                $locked->forceFill(['strike_added' => true])->save();
                $reported->strikes = min($reported->strikes + 1, User::MAX_STRIKES);
                $reported->save();
            }

            $reported->notify(new StrikeReceived($reason));

            if ($reported->strikes >= User::MAX_STRIKES && $reported->status === 'active' && ! $reported->isAdmin()) {
                $this->accounts->suspendAutomatically($reported);
            }
        });
    }

    /**
     * The report is dismissed: no strike, and the reported user never hears of it.
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    public function dismiss(UserReport $report, User $admin, string $reason): void
    {
        $this->resolve($report, $admin, 'dismissed', $reason);
    }

    /**
     * What both decisions share. They are final (RN-24), so the report is locked: two admins can't both resolve it.
     * Retried if it deadlocks with another operation on the same user's exchanges.
     *
     * @param  (callable(UserReport): void)|null  $andThen
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    private function resolve(UserReport $report, User $admin, string $status, string $reason, ?callable $andThen = null): void
    {
        DB::transaction(function () use ($report, $admin, $status, $reason, $andThen) {
            $locked = UserReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                throw new BusinessRuleException('INVALID_STATUS', 'Esta denuncia ya está resuelta.');
            }

            $locked->forceFill([
                'status' => $status,
                'resolved_by' => $admin->id,
                'resolution_note' => $reason,
                'resolved_at' => now(),
            ])->save();

            $admin->adminActions()->create([
                'action' => $status === 'valid' ? 'validate_report' : 'dismiss_report',
                'target_type' => 'report',
                'target_id' => $locked->id,
                'reason' => $reason,
            ]);

            if ($andThen !== null) {
                $andThen($locked);
            }

            $locked->reporter->notify(new ReportResolved($locked->reported));
        }, attempts: 3);
    }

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
