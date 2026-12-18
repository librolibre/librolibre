<?php

namespace Tests\Feature\Api\Offers;

use Tests\TestCase;

/**
 * GET /broadcasting/config (#70): what Laravel Echo needs to connect to Reverb. Public; never the secret.
 */
class BroadcastingConfigTest extends TestCase
{
    private function useReverb(array $overrides = []): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'public-key',
            'broadcasting.connections.reverb.secret' => 'very-secret',
            'broadcasting.connections.reverb.app_id' => '10001',
            'broadcasting.connections.reverb.options.host' => 'ws-test-reverb.laravel.cloud',
            'broadcasting.connections.reverb.options.port' => '443',
            'broadcasting.connections.reverb.options.scheme' => 'https',
            ...$overrides,
        ]);
    }

    public function test_gives_the_public_settings_to_anyone(): void
    {
        $this->useReverb();

        $response = $this->getJson('/api/broadcasting/config');

        $response->assertOk();
        $response->assertExactJson(['data' => [
            'key' => 'public-key',
            'host' => 'ws-test-reverb.laravel.cloud',
            'port' => 443,
            'scheme' => 'https',
        ]]);
    }

    public function test_never_gives_the_secret_or_the_app_id(): void
    {
        $this->useReverb();

        $body = $this->getJson('/api/broadcasting/config')->getContent();

        $this->assertStringNotContainsString('very-secret', $body);
        $this->assertStringNotContainsString('10001', $body);
    }

    /** Without Reverb (the tests use null, or log locally) the chat works without real time: data is null. */
    public function test_null_when_broadcasting_is_not_reverb(): void
    {
        $this->useReverb(['broadcasting.default' => 'log']);

        $this->getJson('/api/broadcasting/config')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_null_when_reverb_has_no_key_or_host(): void
    {
        $this->useReverb(['broadcasting.connections.reverb.key' => null]);
        $this->getJson('/api/broadcasting/config')->assertExactJson(['data' => null]);

        $this->useReverb(['broadcasting.connections.reverb.options.host' => null]);
        $this->getJson('/api/broadcasting/config')->assertExactJson(['data' => null]);
    }
}
