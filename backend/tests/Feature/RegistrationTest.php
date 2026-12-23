<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class RegistrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function registrationData(array $overrides = []): array
    {
        $password = Str::random(32);

        return array_replace([
            'name' => 'Test Requester',
            'email' => 'requester@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ], $overrides);
    }

    public function test_requester_can_register(): void
    {
        $data = $this->registrationData();

        $response = $this->postJson('/api/auth/register', $data);

        $response->assertCreated()
            ->assertJsonPath('user.role', 'requester')
            ->assertJsonMissingPath('user.password');

        $user = User::query()
            ->where('email', $data['email'])
            ->firstOrFail();

        $this->assertSame('requester', $user->role->slug);
        $this->assertTrue(Hash::check(
            $data['password'],
            $user->password
        ));

        $this->assertGuest('web');
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $data = $this->registrationData();

        User::factory()->create([
            'email' => $data['email'],
        ]);

        $this->postJson('/api/auth/register', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_registration_is_rejected(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'invalid-email',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'email',
                'password',
            ]);
    }

    public function test_password_confirmation_must_match(): void
    {
        $this->postJson(
            '/api/auth/register',
            $this->registrationData([
                'password_confirmation' => Str::random(33),
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_users_cannot_register_as_administrators(): void
    {
        $administrator = Role::query()
            ->where('slug', 'administrator')
            ->firstOrFail();

        $this->postJson(
            '/api/auth/register',
            $this->registrationData([
                'role_id' => $administrator->id,
                'role' => 'administrator',
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role_id', 'role']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_length_limit_is_enforced(): void
    {
        $password = str_repeat('a', 73);

        $this->postJson(
            '/api/auth/register',
            $this->registrationData([
                'password' => $password,
                'password_confirmation' => $password,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }
}
