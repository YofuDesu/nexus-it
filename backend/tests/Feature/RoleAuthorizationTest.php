<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;

class RoleAuthorizationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::get('/api/test/admin', fn () => response()->noContent())
            ->middleware([
                'auth:sanctum',
                'role:administrator',
            ]);

        Route::get('/api/test/staff', fn () => response()->noContent())
            ->middleware([
                'auth:sanctum',
                'role:administrator,technician',
            ]);
    }

    private function accessAsRole(
        string $role,
        string $uri
    ): TestResponse {
        $user = User::factory()
            ->withRole($role)
            ->create();

        return $this->actingAs($user, 'web')
            ->getJson($uri);
    }

    public function test_administrator_can_access_admin_route(): void
    {
        $this->accessAsRole('administrator', '/api/test/admin')
            ->assertNoContent();
    }

    public function test_technician_cannot_access_admin_route(): void
    {
        $this->accessAsRole('technician', '/api/test/admin')
            ->assertForbidden();
    }

    public function test_requester_cannot_access_admin_route(): void
    {
        $this->accessAsRole('requester', '/api/test/admin')
            ->assertForbidden();
    }

    public function test_administrator_can_access_staff_route(): void
    {
        $this->accessAsRole('administrator', '/api/test/staff')
            ->assertNoContent();
    }

    public function test_technician_can_access_staff_route(): void
    {
        $this->accessAsRole('technician', '/api/test/staff')
            ->assertNoContent();
    }

    public function test_requester_cannot_access_staff_route(): void
    {
        $this->accessAsRole('requester', '/api/test/staff')
            ->assertForbidden();
    }

    public function test_guest_cannot_access_protected_route(): void
    {
        $this->getJson('/api/test/admin')
            ->assertUnauthorized();
    }
}