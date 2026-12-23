<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class LoginTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_log_in(): void
    {
        $password = Str::random(32);

        $user = User::factory()->create([
            'password' => $password,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'requester')
            ->assertJsonMissingPath('user.password');

        $response->assertSessionHas(
            Auth::guard('web')->getName(),
            $user->getAuthIdentifier()
        );

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_incorrect_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'password' => Str::random(32),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => Str::random(33),
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');

        $this->assertGuest('web');
    }

    public function test_unregistered_email_is_rejected(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.com',
            'password' => Str::random(32),
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');

        $this->assertGuest('web');
    }

    public function test_login_requires_valid_input(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'invalid-email',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $credentials = [
            'email' => 'unknown@example.com',
            'password' => Str::random(32),
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', $credentials)
                ->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', $credentials)
            ->assertStatus(429);

        $this->assertGuest('web');
    }
}
