<?php

namespace Tests\Feature;

use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketCategoryOptionsTest extends DatabaseTestCase
{
    public function test_guests_cannot_load_ticket_categories(): void
    {
        $this->getJson('/api/ticket-categories')->assertUnauthorized();
    }

    public function test_ticket_users_receive_only_active_options_in_name_order(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $disabled = TicketCategory::query()->where('is_active', true)->firstOrFail();
        $disabled->is_active = false;
        $disabled->save();

        $expected = TicketCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (TicketCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
            ])->all();

        $this->assertNotEmpty($expected);

        foreach (['requester', 'technician', 'administrator'] as $role) {
            $user = User::factory()->withRole($role)->create();

            $this->actingAs($user, 'web')
                ->getJson('/api/ticket-categories')
                ->assertOk()
                ->assertExactJson(['data' => $expected]);
        }
    }

    public function test_no_active_categories_returns_an_empty_list(): void
    {
        $this->seed(RoleSeeder::class);
        TicketCategory::query()->update(['is_active' => false]);

        $this->actingAs(User::factory()->create(), 'web')
            ->getJson('/api/ticket-categories')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }
}
