<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();

        if (
            ! app()->environment('testing') ||
            $connection->getDriverName() !== 'mysql' ||
            $connection->getDatabaseName() !== 'nexusittest' ||
            $connection->getConfig('username') !== 'nexus_it_test'
        ) {
            throw new RuntimeException(
                'Database tests require the isolated nexusittest database.'
            );
        }
    }

    public function test_role_seeder_prevents_duplicate_roles(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertDatabaseCount('roles', 3);
    }

    public function test_user_has_requester_role_by_default(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();

        $this->assertSame('requester', $user->role->slug);
    }

    public function test_role_has_assigned_users(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()
            ->withRole('technician')
            ->create();

        $role = Role::query()
            ->where('slug', 'technician')
            ->firstOrFail();

        $this->assertTrue($user->role->is($role));

        $this->assertTrue(
            $role->users()->whereKey($user->id)->exists()
        );
    }
}
