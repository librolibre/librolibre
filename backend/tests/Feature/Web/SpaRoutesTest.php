<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Angular served by Laravel (routes/web.php, SpaController): in production (Laravel Cloud) the build
 * command copies `ng build` into public/, and every page that is not the API gets Angular's page.
 *
 * The tests use a temporary public folder, so they never touch a real build.
 */
class SpaRoutesTest extends TestCase
{
    private const MARKER = '<app-root>spa-test</app-root>';

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicPath = storage_path('framework/testing/spa-public');
        File::ensureDirectoryExists($this->publicPath);
        $this->app->usePublicPath($this->publicPath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);

        parent::tearDown();
    }

    /** Puts a fake Angular build in the temporary public folder. */
    private function build(): void
    {
        File::put($this->publicPath.'/app.html', '<!doctype html><html><body>'.self::MARKER.'</body></html>');
    }

    // ------------------------------------------------------------------
    // With a build (Laravel Cloud)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function angularPages(): array
    {
        return [
            'home' => ['/'],
            'book page' => ['/libros/42'],
            'nested page' => ['/admin/usuarios/7'],
            'login callback' => ['/auth/callback?code=abc'],
            'login' => ['/login'],
        ];
    }

    /** Every Angular page gets the same file (Angular's router shows the right screen), never cached. */
    #[DataProvider('angularPages')]
    public function test_angular_pages_get_the_build(string $uri): void
    {
        $this->build();

        $response = $this->get($uri)->assertOk();

        $this->assertStringContainsString(self::MARKER, $response->streamedContent());
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }

    /** The server sends public/index.html without asking Laravel, so the build must not be called that. */
    public function test_the_build_is_not_called_index_html(): void
    {
        $config = File::json(base_path('../frontend/angular.json'));
        $output = data_get($config, 'projects.frontend.architect.build.configurations.production.index.output');

        $this->assertSame('app.html', $output);
    }

    /** A visitor who kept the old home page (dated 1980) gets the new one when reloading. */
    public function test_a_browser_with_the_old_home_page_gets_the_new_one(): void
    {
        $this->build();

        $this->get('/', ['If-Modified-Since' => 'Tue, 01 Jan 1980 00:00:01 GMT'])->assertOk();
    }

    /** A wrong API URL is still a JSON 404, not Angular's page. */
    public function test_unknown_api_routes_stay_json_404(): void
    {
        $this->build();

        $this->get('/api/does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    /** The API, its docs and the health check are not Angular. */
    public function test_api_and_health_check_are_not_angular(): void
    {
        $this->build();

        $this->get('/up')->assertOk()->assertDontSee(self::MARKER, false);
        $this->get('/api/me')->assertUnauthorized()->assertDontSee(self::MARKER, false);
        $this->get('/docs/api')->assertDontSee(self::MARKER, false);
    }

    // ------------------------------------------------------------------
    // Without a build (local development: Angular on ng serve)
    // ------------------------------------------------------------------

    /** `/` is Laravel's page, as before. */
    public function test_without_a_build_home_is_laravels_page(): void
    {
        $this->get('/')->assertOk()->assertDontSee(self::MARKER, false);
    }

    /** Other pages are a 404, as before. */
    public function test_without_a_build_other_pages_are_404(): void
    {
        $this->get('/libros/42')->assertNotFound();
    }

    /** /login still redirects to the front end (FRONTEND_URL). */
    public function test_without_a_build_login_redirects_to_the_front_end(): void
    {
        $this->get('/login')->assertRedirect(config('app.frontend_url'));
    }
}
