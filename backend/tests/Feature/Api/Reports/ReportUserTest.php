<?php

namespace Tests\Feature\Api\Reports;

use App\Models\Book;
use App\Models\User;
use App\Models\UserReport;
use Database\Seeders\OfferStatusSeeder;
use Database\Seeders\ReportReasonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * POST /reports and GET /report-reasons (#75, RF-36, RN-21 to RN-23, CU-17).
 * Always about a person. Wrong data: 422. Someone who can't be reported, or already is by me: 409.
 */
class ReportUserTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $ane;

    private User $mikel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([OfferStatusSeeder::class, ReportReasonSeeder::class]);

        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->mikel = User::factory()->create(['username' => 'Mikel']);
    }

    /** @param  array<string, mixed>  $data */
    private function report(array $data = [], ?User $as = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(($as ?? $this->ane)->createToken('test')->plainTextToken)
            ->postJson('/api/reports', ['reported_user_id' => $this->mikel->id, 'reason' => 'harassment', ...$data]);
    }

    public function test_visitor_gets_401(): void
    {
        $this->postJson('/api/reports', ['reported_user_id' => $this->mikel->id, 'reason' => 'spam'])->assertUnauthorized();
    }

    // ------------------------------------------------------------------ the reasons

    public function test_anyone_can_see_the_reasons(): void
    {
        $response = $this->getJson('/api/report-reasons')->assertOk()->assertJsonCount(8, 'data');

        $response->assertJsonPath('data.0', ['code' => 'harassment', 'name' => 'Acoso o insultos', 'requires_description' => false]);
        $response->assertJsonPath('data.7', ['code' => 'other', 'name' => 'Otro', 'requires_description' => true]);
    }

    // ------------------------------------------------------------------ reporting

    public function test_report_a_user(): void
    {
        $response = $this->report(['description' => '  Me insultó por el chat.  '])->assertCreated();

        $report = UserReport::sole();
        $response->assertExactJson(['data' => [
            'id' => $report->id,
            'reported_user' => ['id' => $this->mikel->id, 'username' => 'Mikel', 'photo_url' => null],
            'reason' => 'harassment',
            'status' => 'open',
            'created_at' => $report->created_at->toJSON(),
        ]]);
        $this->assertSame($this->ane->id, $report->reporter_user_id);
        $this->assertSame('Me insultó por el chat.', $report->description);
        $this->assertNull($report->offer_id);
    }

    /** Every reason in the closed list; only «Otro» needs an explanation. */
    #[DataProvider('reasons')]
    public function test_every_reason_is_accepted(string $reason): void
    {
        $this->report(['reason' => $reason, 'description' => $reason === 'other' ? 'Otra cosa' : null])
            ->assertCreated()->assertJsonPath('data.reason', $reason);
    }

    public static function reasons(): array
    {
        return array_map(fn ($code) => [$code], [
            'harassment', 'offensive_content', 'spam', 'sale_attempt', 'false_information', 'impersonation', 'no_show', 'other',
        ]);
    }

    /** RN-23: the reported user hears nothing, and neither do the admins. */
    public function test_nobody_is_notified(): void
    {
        User::factory()->admin()->create();

        $this->report()->assertCreated();

        $this->assertDatabaseCount('notifications', 0);
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidData')]
    public function test_invalid_data_gets_422(array $data, string $field): void
    {
        $this->report($data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('user_reports', 0);
    }

    public static function invalidData(): array
    {
        return [
            'unknown reason' => [['reason' => 'me_cae_mal'], 'reason'],
            'no reason' => [['reason' => null], 'reason'],
            'reason is not text' => [['reason' => ['spam']], 'reason'],
            'other without description' => [['reason' => 'other'], 'description'],
            'other with only spaces' => [['reason' => 'other', 'description' => '   '], 'description'],
            'description too long' => [['description' => str_repeat('a', 501)], 'description'],
            'no user' => [['reported_user_id' => null], 'reported_user_id'],
            'unknown user' => [['reported_user_id' => 999999], 'reported_user_id'],
            'unknown offer' => [['offer_id' => 999999], 'offer_id'],
        ];
    }

    public function test_a_deleted_user_gets_422(): void
    {
        $this->mikel->forceFill(['status' => 'deleted'])->save();

        $this->report()->assertUnprocessable()->assertJsonValidationErrors('reported_user_id');
    }

    public function test_500_characters_are_accepted(): void
    {
        $this->report(['description' => str_repeat('ñ', 500)])->assertCreated();
    }

    // ------------------------------------------------------------------ who can be reported

    public function test_reporting_myself_gets_409(): void
    {
        $this->report(['reported_user_id' => $this->ane->id])->assertConflict()->assertJsonPath('code', 'REPORT_NOT_ALLOWED');
    }

    public function test_reporting_an_admin_gets_409(): void
    {
        $admin = User::factory()->admin()->create();

        $this->report(['reported_user_id' => $admin->id])->assertConflict()->assertJsonPath('code', 'REPORT_NOT_ALLOWED');
        $this->assertDatabaseCount('user_reports', 0);
    }

    /** Someone who blocked me can still be reported: a block is no way to avoid it. */
    public function test_someone_who_blocked_me_can_be_reported(): void
    {
        $this->mikel->blockedUsers()->attach($this->ane->id);

        $this->report()->assertCreated();
    }

    public function test_a_second_one_while_the_first_is_open_gets_409(): void
    {
        $this->report()->assertCreated();

        $this->report(['reason' => 'spam'])->assertConflict()->assertJsonPath('code', 'REPORT_ALREADY_OPEN');
        $this->assertDatabaseCount('user_reports', 1);
    }

    #[DataProvider('resolvedStatuses')]
    public function test_once_resolved_they_can_be_reported_again(string $status): void
    {
        $this->report()->assertCreated();
        UserReport::sole()->forceFill(['status' => $status])->save();

        $this->report()->assertCreated();
    }

    public static function resolvedStatuses(): array
    {
        return [['valid'], ['dismissed']];
    }

    /** RN-22 is per reporter and per person reported. */
    public function test_other_open_reports_do_not_count(): void
    {
        $leire = User::factory()->create();
        $this->report()->assertCreated();

        $this->report(as: $leire)->assertCreated();
        $this->report(['reported_user_id' => $leire->id])->assertCreated();
        $this->report(['reported_user_id' => $this->ane->id], as: $this->mikel)->assertCreated();
    }

    // ------------------------------------------------------------------ from an offer or its chat

    /** Either party, and it is what lets an admin read that chat while the report is open. */
    public function test_reporting_from_an_offer_opens_its_chat_to_the_admins(): void
    {
        $offer = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create());
        $admin = User::factory()->admin()->create();
        $chat = function () use ($admin, $offer) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($admin->createToken('test')->plainTextToken)->getJson("/api/offers/{$offer->id}/messages");
        };
        $chat()->assertForbidden();

        $this->report(['offer_id' => $offer->id])->assertCreated();

        $this->assertSame($offer->id, UserReport::sole()->offer_id);
        $chat()->assertOk();
        // The other side can report too
        $this->report(['reported_user_id' => $this->ane->id, 'offer_id' => $offer->id], as: $this->mikel)->assertCreated();
    }

    /** Otherwise anyone could open other people's chats to the admins. */
    public function test_an_offer_that_is_not_between_the_two_gets_422(): void
    {
        $leire = User::factory()->create();
        $mikelsWithLeire = $this->makeOffer($this->mikel, Book::factory()->for($leire)->create());
        $minesWithLeire = $this->makeOffer($this->ane, Book::factory()->for($leire)->create());

        foreach ([$mikelsWithLeire, $minesWithLeire] as $offer) {
            $this->report(['offer_id' => $offer->id])->assertUnprocessable()
                ->assertJsonPath('errors.offer_id.0', 'La solicitud indicada no es entre tú y ese usuario.');
        }
        $this->assertDatabaseCount('user_reports', 0);
    }
}
