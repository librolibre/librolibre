<?php

namespace Tests\Feature\Api\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PrivacyConsentTest extends TestCase
{
    use RefreshDatabase;

    /** Accepting the privacy policy answers 204 with no body. */
    public function test_privacy_consent_returns_204(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('google-login')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/me/privacy-consent', ['username' => 'Ane']);

        $response->assertNoContent();
    }

    /** The date and time of the consent are saved in privacy_accepted_at. */
    public function test_privacy_consent_stores_the_date_and_time(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $token = $user->createToken('google-login')->plainTextToken;

        $this->withToken($token)->postJson('/api/me/privacy-consent', ['username' => 'Ane']);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'privacy_accepted_at' => now(),
        ]);
    }

    /** After accepting, GET /me says privacy_accepted: true, so the front end stops asking. */
    public function test_me_shows_privacy_accepted_after_consent(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('google-login')->plainTextToken;

        $consent = $this->withToken($token)->postJson('/api/me/privacy-consent', ['username' => 'Ane']);

        $this->app['auth']->forgetGuards();

        $response = $this->withToken($token)->getJson('/api/me');

        $response->assertJsonPath('data.privacy_accepted', true);
        $consent->assertNoContent();
    }

    /** Only a logged-in user can accept the policy. */
    public function test_privacy_consent_requires_a_token(): void
    {
        $this->postJson('/api/me/privacy-consent')->assertUnauthorized();
    }

    /** The date proves when consent was first given, so accepting again does not change it, nor the username. */
    public function test_accepting_again_keeps_the_first_date_and_the_username(): void
    {
        $this->freezeSecond();
        $firstDate = now()->subDays(10);
        $user = User::factory()->create(['username' => 'Ane', 'privacy_accepted_at' => $firstDate]);
        $token = $user->createToken('google-login')->plainTextToken;

        $this->withToken($token)->postJson('/api/me/privacy-consent', ['username' => 'Miren'])->assertNoContent();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'username' => 'Ane',
            'privacy_accepted_at' => $firstDate,
        ]);
    }

    /** The username is chosen here, with accents and ñ if they want. */
    #[TestWith(['Iñaki_90'])]
    #[TestWith(['ana.lee-mucho'])]
    #[TestWith(['Ane'])]
    #[TestWith(['veinte.letras.justas'])]
    public function test_the_username_chosen_is_saved(string $username): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('test')->plainTextToken)
            ->postJson('/api/me/privacy-consent', ['username' => $username])
            ->assertNoContent();

        $this->assertSame($username, $user->fresh()->username);
    }

    /** With a username that isn't valid nothing is saved: the policy is not accepted either. */
    #[TestWith([null, 'Elige un nombre de usuario.'])]
    #[TestWith(['An', 'El nombre de usuario debe tener al menos 3 caracteres.'])]
    #[TestWith(['veintiun.caracteres.x', 'El nombre de usuario no puede tener más de 20 caracteres.'])]
    #[TestWith(['Ane Lopez', 'Usa solo letras, números, puntos, guiones y guiones bajos, sin espacios.'])]
    #[TestWith(['ane@example.com', 'Usa solo letras, números, puntos, guiones y guiones bajos, sin espacios.'])]
    #[TestWith(['Usuario-123', 'Ese nombre de usuario está reservado. Elige otro.'])]
    #[TestWith(['ADMIN', 'Ese nombre de usuario está reservado. Elige otro.'])]
    #[TestWith(['iÑaki', 'Ese nombre de usuario ya está cogido.'])]
    public function test_a_username_that_is_not_valid_is_rejected(?string $username, string $message): void
    {
        User::factory()->create(['username' => 'Iñaki']);
        $user = User::factory()->create(['username' => 'usuario-abc']);

        $this->withToken($user->createToken('test')->plainTextToken)
            ->postJson('/api/me/privacy-consent', ['username' => $username])
            ->assertUnprocessable()
            ->assertJsonPath('errors.username', [$message]);

        $this->assertSame('usuario-abc', $user->fresh()->username);
        $this->assertNull($user->fresh()->privacy_accepted_at);
    }
}
