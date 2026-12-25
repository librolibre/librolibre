<?php

namespace Tests\Feature\Api\Admin;

use App\Models\AdminAction;
use App\Models\Book;
use App\Models\ReportReason;
use App\Models\User;
use App\Models\UserReport;
use Database\Seeders\OfferStatusSeeder;
use Database\Seeders\ReportReasonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * The admin panel's reports (#77, CU-20): GET /admin/reports and /{report}, POST /{report}/validate and /dismiss.
 *
 * Valid: a strike (one per reporter, RN-25), and with three the account is suspended by itself (RN-26). The reported
 * user is told why, never by whom (RN-23); the reporter, only that it is resolved (RN-27). Final: 409 afterwards (RN-24).
 */
class ResolveReportTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $admin;

    private User $ane;

    private User $mikel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([OfferStatusSeeder::class, ReportReasonSeeder::class]);

        $this->admin = User::factory()->admin()->create(['username' => 'Laura']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->mikel = User::factory()->create(['username' => 'Mikel']);
    }

    /** A report about Mikel; from Ane unless another reporter is given. */
    private function report(?User $from = null, string $reason = 'harassment', array $attributes = []): UserReport
    {
        $report = UserReport::factory()->create([
            'reporter_user_id' => ($from ?? $this->ane)->id,
            'reported_user_id' => $this->mikel->id,
            'reason_id' => ReportReason::where('code', $reason)->value('id'),
            'description' => 'Me insultó.',
        ]);
        $report->forceFill($attributes)->save();

        return $report;
    }

    private function request(string $method, string $url, array $data = [], ?User $as = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($as ?? $this->admin)->createToken('test')->plainTextToken)->json($method, '/api/admin/reports'.$url, $data);
    }

    private function resolve(UserReport $report, string $how, mixed $reason = 'Insultos en el chat.'): TestResponse
    {
        return $this->request('POST', "/{$report->id}/{$how}", ['reason' => $reason]);
    }

    // ------------------------------------------------------------------ access

    #[DataProvider('routes')]
    public function test_only_admins(string $method, string $url): void
    {
        $this->report(attributes: ['id' => 77]);

        $this->json($method, '/api/admin/reports'.$url, ['reason' => 'x'])->assertUnauthorized();
        $this->request($method, $url, ['reason' => 'x'], $this->ane)->assertForbidden();
        $this->assertSame('open', UserReport::find(77)->status);
    }

    public static function routes(): array
    {
        return [['GET', ''], ['GET', '/77'], ['POST', '/77/validate'], ['POST', '/77/dismiss']];
    }

    public function test_a_report_that_does_not_exist_gets_404(): void
    {
        $this->request('GET', '/999999')->assertNotFound();
        $this->request('POST', '/999999/validate', ['reason' => 'x'])->assertNotFound();
        $this->request('POST', '/999999/dismiss', ['reason' => 'x'])->assertNotFound();
    }

    // ------------------------------------------------------------------ the list

    public function test_lists_the_open_ones_by_default_newest_first(): void
    {
        $old = $this->report(attributes: ['created_at' => now()->subDay()]);
        $new = $this->report(User::factory()->create(), 'spam');
        $this->report(User::factory()->create(), attributes: ['status' => 'valid']);
        $this->mikel->forceFill(['strikes' => 2])->save();

        $response = $this->request('GET', '')->assertOk();

        $this->assertSame([$new->id, $old->id], $response->json('data.*.id'));
        $response->assertJsonPath('data.1.reporter', ['id' => $this->ane->id, 'username' => 'Ane', 'photo_url' => null]);
        $response->assertJsonPath('data.1.reported_user.username', 'Mikel');
        $response->assertJsonPath('data.1.reported_user.strikes', 2);
        $response->assertJsonPath('data.1.reason', 'harassment');
        $response->assertJsonPath('data.1.status', 'open');
        $response->assertJsonPath('data.1.resolution', null);
        $response->assertJsonMissingPath('data.1.reported_user_history');
    }

    public function test_filters_can_be_combined(): void
    {
        $leire = User::factory()->create();
        $valid = ['status' => 'valid'];
        $wanted = $this->report($leire, 'spam', $valid);
        $this->report($leire, 'harassment', $valid);
        $this->report($leire, 'spam');
        $aboutAne = $this->report($leire, 'spam', [...$valid, 'reported_user_id' => $this->ane->id]);

        $ids = fn (string $query) => $this->request('GET', $query)->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing([$wanted->id, $aboutAne->id], $ids('?status=valid&reason=spam'));
        $this->assertSame([$wanted->id], $ids("?status=valid&reason=spam&reported_user_id={$this->mikel->id}"));
        $this->assertSame([], $ids('?status=dismissed'));
    }

    public function test_search_finds_the_reported_user_and_the_reporter(): void
    {
        $marta = User::factory()->create(['username' => 'Marta', 'email' => 'mgarcia@example.com']);
        $about = $this->report(attributes: ['reported_user_id' => $marta->id]);
        $by = $this->report($marta);
        $this->report();

        $ids = fn (string $q) => $this->request('GET', '?'.http_build_query(['q' => $q]))->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing([$about->id, $by->id], $ids('mART'));
        $this->assertEqualsCanonicalizing([$about->id, $by->id], $ids('MGarcia@'));
        $this->assertSame([], $ids('nadie'));
        $this->assertSame([], $ids('%'));
        $this->assertCount(3, $ids(''));
    }

    public function test_search_respects_the_status_and_all_has_every_one(): void
    {
        $open = $this->report();
        $valid = $this->report(User::factory()->create(), attributes: ['status' => 'valid']);
        $dismissed = $this->report(User::factory()->create(), attributes: ['status' => 'dismissed']);
        $this->report(attributes: ['reported_user_id' => User::factory()->create(['username' => 'Leire'])->id, 'reporter_user_id' => User::factory()->create()->id, 'status' => 'valid']);

        $ids = fn (string $query) => $this->request('GET', $query)->assertOk()->json('data.*.id');

        $this->assertSame([$open->id], $ids('?q=mikel'));
        $this->assertSame([$valid->id], $ids('?q=mikel&status=valid'));
        $this->assertEqualsCanonicalizing([$open->id, $valid->id, $dismissed->id], $ids('?q=mikel&status=all'));
        $this->assertCount(4, $ids('?status=all'));
    }

    public function test_invalid_filters_get_422(): void
    {
        $this->request('GET', '?status=cerrada&reason=nada&page=0')->assertUnprocessable()->assertJsonValidationErrors(['status', 'reason', 'page']);
    }

    /** The number of queries doesn't grow with the number of reports. */
    public function test_the_list_does_not_query_per_report(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->request('GET', '')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->report();
        $one = $count();
        foreach (range(1, 4) as $n) {
            $this->report(User::factory()->create(), attributes: ['reported_user_id' => User::factory()->create()->id]);
        }

        $this->assertSame($one, $count());
    }

    // ------------------------------------------------------------------ the detail

    public function test_the_detail_has_the_history_of_the_reported_user(): void
    {
        $before = $this->report(User::factory()->create(), 'spam', ['status' => 'valid', 'strike_added' => true, 'created_at' => now()->subDay()]);
        $report = $this->report();
        // Made by Mikel, not about him
        $this->report($this->mikel, attributes: ['reported_user_id' => $this->ane->id]);

        $response = $this->request('GET', "/{$report->id}")->assertOk()->assertJsonPath('data.description', 'Me insultó.');

        $response->assertJsonCount(1, 'data.reported_user_history');
        $response->assertJsonPath('data.reported_user_history.0.id', $before->id);
        $response->assertJsonPath('data.reported_user_history.0.reason', 'spam');
        $response->assertJsonPath('data.reported_user_history.0.status', 'valid');
        $response->assertJsonPath('data.reported_user_history.0.strike_added', true);
    }

    // ------------------------------------------------------------------ valid

    public function test_validating_adds_a_strike_and_records_the_decision(): void
    {
        $this->freezeSecond();
        $report = $this->report();

        $response = $this->resolve($report, 'validate')->assertOk()
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.reported_user.strikes', 1)
            ->assertJsonPath('data.reported_user.status', 'active')
            ->assertJsonPath('data.resolution.admin.username', 'Laura')
            ->assertJsonPath('data.resolution.reason', 'Insultos en el chat.')
            ->assertJsonPath('data.resolution.strike_added', true);

        $this->assertSame(now()->toJSON(), $response->json('data.resolution.resolved_at'));
        $this->assertDatabaseHas('admin_actions', [
            'admin_id' => $this->admin->id, 'action' => 'validate_report', 'target_type' => 'report', 'target_id' => $report->id, 'reason' => 'Insultos en el chat.',
        ]);
    }

    /** RN-23 and RN-27: he is told why, not by whom; she is told it is resolved, not how. */
    public function test_what_each_one_is_told_when_valid(): void
    {
        $this->resolve($this->report(), 'validate')->assertOk();

        $this->assertSame([[
            'type' => 'strike_received',
            'text' => 'Hemos revisado una denuncia sobre tu cuenta y la hemos dado por válida. Motivo: Insultos en el chat. Strikes: 1 de 3.',
            'link' => ['resource' => 'profile', 'id' => $this->mikel->id],
        ]], $this->notificationsOf($this->mikel));
        $this->assertStringNotContainsString('Ane', json_encode($this->notificationsOf($this->mikel)));
        $this->assertSame([$this->reporterNotification()], $this->notificationsOf($this->ane));
    }

    /** RN-25: one strike per reporter. He is told the same either way, so he can't tell it was the same person. */
    public function test_only_one_strike_per_reporter(): void
    {
        $this->resolve($this->report(), 'validate')->assertOk();

        $this->resolve($this->report(), 'validate')->assertOk()
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.resolution.strike_added', false)
            ->assertJsonPath('data.reported_user.strikes', 1);

        $texts = array_column($this->notificationsOf($this->mikel), 'text');
        $this->assertCount(2, $texts);
        $this->assertSame($texts[0], $texts[1]);

        $this->resolve($this->report(User::factory()->create()), 'validate')->assertOk()->assertJsonPath('data.reported_user.strikes', 2);
    }

    /** RN-26: the third strike suspends him with the same effects as an admin would, but with nobody's name. */
    public function test_the_third_strike_suspends_the_account(): void
    {
        $this->mikel->forceFill(['strikes' => 2])->save();
        $session = $this->mikel->createToken('phone')->plainTextToken;
        $offer = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create());

        $this->resolve($this->report(), 'validate')->assertOk()
            ->assertJsonPath('data.reported_user.strikes', 3)
            ->assertJsonPath('data.reported_user.status', 'suspended');

        $action = AdminAction::where('action', 'auto_suspend')->sole();
        $this->assertSame([null, 'user', $this->mikel->id], [$action->admin_id, $action->target_type, $action->target_id]);
        $this->assertOfferIs($offer, 'cancelled');
        $this->app['auth']->forgetGuards();
        $this->withToken($session)->getJson('/api/me')->assertUnauthorized();
        $this->assertStringContainsString('Strikes: 3 de 3.', $this->notificationsOf($this->mikel)[0]['text']);
    }

    /** Suspended by hand before: the strike counts, but he isn't suspended twice, and never goes past three. */
    public function test_an_account_already_suspended_is_not_suspended_again(): void
    {
        $this->mikel->forceFill(['strikes' => 3, 'status' => 'suspended'])->save();

        $this->resolve($this->report(), 'validate')->assertOk()->assertJsonPath('data.reported_user.strikes', 3);

        $this->assertDatabaseMissing('admin_actions', ['action' => 'auto_suspend']);
    }

    public function test_a_deleted_account_gets_no_strike(): void
    {
        $this->mikel->forceFill(['status' => 'deleted'])->save();

        $this->resolve($this->report(), 'validate')->assertOk()
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.resolution.strike_added', false);

        $this->assertSame(0, $this->mikel->fresh()->strikes);
        $this->assertSame([], $this->notificationsOf($this->mikel));
        $this->assertCount(1, $this->notificationsOf($this->ane));
    }

    // ------------------------------------------------------------------ dismissed

    /** No strike, and he never hears of it. She gets exactly the same text as when it is valid. */
    public function test_dismissing(): void
    {
        $report = $this->report();

        $this->resolve($report, 'dismiss', 'No hay insultos en el chat.')->assertOk()
            ->assertJsonPath('data.status', 'dismissed')
            ->assertJsonPath('data.reported_user.strikes', 0)
            ->assertJsonPath('data.resolution.strike_added', false)
            ->assertJsonPath('data.resolution.reason', 'No hay insultos en el chat.');

        $this->assertSame([], $this->notificationsOf($this->mikel));
        $this->assertSame([$this->reporterNotification()], $this->notificationsOf($this->ane));
        $this->assertDatabaseHas('admin_actions', ['action' => 'dismiss_report', 'target_type' => 'report', 'target_id' => $report->id]);
    }

    /** @return array<string, mixed> */
    private function reporterNotification(): array
    {
        return [
            'type' => 'report_resolved',
            'text' => 'Hemos revisado tu denuncia sobre Mikel y ya está resuelta. Gracias por avisarnos.',
            'link' => ['resource' => 'profile', 'id' => $this->mikel->id],
        ];
    }

    // ------------------------------------------------------------------ both decisions

    #[DataProvider('decisions')]
    public function test_the_decision_is_final(string $first, string $second): void
    {
        $report = $this->report();
        $this->resolve($report, $first)->assertOk();
        $strikes = $this->mikel->fresh()->strikes;

        $this->resolve($report, $second)->assertConflict()->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertSame($strikes, $this->mikel->fresh()->strikes);
        $this->assertCount(1, $this->notificationsOf($this->ane));
        $this->assertDatabaseCount('admin_actions', 1);
    }

    public static function decisions(): array
    {
        return [['validate', 'validate'], ['validate', 'dismiss'], ['dismiss', 'validate'], ['dismiss', 'dismiss']];
    }

    #[DataProvider('invalidReasons')]
    public function test_a_reason_is_needed(string $how, ?string $reason): void
    {
        $report = $this->report();

        $this->resolve($report, $how, $reason)->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertSame('open', $report->fresh()->status);
    }

    public static function invalidReasons(): array
    {
        return [['validate', null], ['validate', '   '], ['validate', str_repeat('a', 501)], ['dismiss', null]];
    }

    /** The admin reads the reported chat while it is open; once resolved it is private again. */
    public function test_resolving_closes_the_chat_to_the_admins(): void
    {
        $offer = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create());
        $report = $this->report(attributes: ['offer_id' => $offer->id]);
        $chat = function () use ($offer) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($this->admin->createToken('test')->plainTextToken)->getJson("/api/offers/{$offer->id}/messages");
        };
        $chat()->assertOk();

        $this->resolve($report, 'dismiss')->assertOk();

        $chat()->assertForbidden();
    }
}
