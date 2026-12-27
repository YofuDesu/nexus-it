<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class SecurityHardeningTest extends DatabaseTestCase
{
    public static function responses(): iterable
    {
        yield 'health' => ['/api/health', 200];
        yield 'profile' => ['/api/auth/me', 401];
        yield 'tickets' => ['/api/tickets', 401];
        yield 'assets' => ['/api/assets', 401];
        yield 'maintenance' => ['/api/maintenance', 401];
        yield 'articles' => ['/api/knowledge-base/articles', 401];
        yield 'inbox' => ['/api/notifications', 401];
        yield 'dashboard' => ['/api/dashboard/summary', 401];
        yield 'workload' => ['/api/dashboard/workload', 401];
        yield 'activity' => ['/api/activity-logs', 401];
        yield 'export' => ['/api/reports/tickets/export', 401];
        yield 'unknown' => ['/api/unknown-endpoint', 404];
        yield 'csrf' => ['/sanctum/csrf-cookie', 204];
    }

    #[DataProvider('responses')]
    public function test_response_headers(string $path, int $status): void
    {
        $response = $this->getJson($path)->assertStatus($status)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_private_profile_is_not_cacheable(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'web')->getJson('/api/auth/me')
            ->assertOk()->assertJsonMissingPath('user.password')->assertJsonMissingPath('user.remember_token');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
    }

    public function test_forbidden_exports_do_not_send_download_headers(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create(), 'web')
            ->getJson('/api/reports/activity/export')->assertForbidden()
            ->assertHeaderMissing('Content-Disposition')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_both_public_authentication_routes_are_throttled(): void
    {
        foreach (['login', 'register'] as $action) {
            for ($i = 0; $i < 5; $i++) {
                $this->postJson('/api/auth/'.$action, [])->assertUnprocessable();
            }
            $this->postJson('/api/auth/'.$action, [])->assertStatus(429)->assertHeader('Retry-After');
        }
    }

    public function test_new_api_routes_require_review_before_public_access(): void
    {
        $public = ['api/health', 'api/auth/login', 'api/auth/register'];
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || in_array($route->uri(), $public, true)) {
                continue;
            }
            $this->assertNotEmpty(array_intersect(['auth:web', 'auth:sanctum'], $route->middleware()), $route->uri());
        }
    }

    public function test_api_errors_hide_debug_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        $this->getJson('/api/unknown-endpoint')->assertNotFound()
            ->assertJsonMissingPath('trace')->assertJsonMissingPath('exception')->assertJsonMissingPath('file');
    }

    public function test_password_input_never_appears_in_validation_response(): void
    {
        $password = Str::random(80);
        $this->postJson('/api/auth/register', ['password' => $password, 'password_confirmation' => $password])
            ->assertUnprocessable()->assertJsonValidationErrors('password')->assertDontSee($password);
    }

    public function test_development_rotation_is_disabled_in_testing(): void
    {
        $this->artisan('nexus:rotate-dev-staff')->assertExitCode(1);
    }

    public function test_production_check_rejects_testing_configuration(): void
    {
        $this->artisan('nexus:security-check --production')->assertExitCode(1);
    }

    public function test_local_check_detects_insecure_session_cookie(): void
    {
        config(['session.http_only' => false]);
        $this->artisan('nexus:security-check')->expectsOutput('[FAIL] Session cookie HTTP-only')->assertExitCode(1);
    }

    public function test_local_configuration_can_pass(): void
    {
        config([
            'app.key' => config('app.key') ?: Str::random(32),
            'app.url' => 'http://localhost:8000',
            'session.driver' => 'array',
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'sanctum.stateful' => ['localhost:5173'],
        ]);
        $this->artisan('nexus:security-check')->assertExitCode(0);
    }
}
