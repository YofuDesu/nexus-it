<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Tests\DatabaseTestCase;

class SessionTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_authenticated_user_can_retrieve_profile(): void
    {
        $user = User::factory()
            ->withRole('technician')
            ->create();

        $this->actingAs($user, 'web')
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'technician',
                ],
            ]);
    }

    public function test_guest_cannot_retrieve_profile(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->withSession(['session_probe' => 'test'])
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout successful.')
            ->assertSessionMissing('session_probe');

        $this->assertGuest('web');
    }

    public function test_guest_cannot_log_out(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized();
    }
}