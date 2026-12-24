<?php

namespace Tests\Feature;

use App\Models\TicketCategory;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketCategoryTest extends DatabaseTestCase
{
    public function test_seeder_creates_default_categories(): void
    {
        $this->seed(TicketCategorySeeder::class);

        $this->assertDatabaseCount('ticket_categories', 6);

        $this->assertDatabaseHas('ticket_categories', [
            'name' => 'Hardware',
            'slug' => 'hardware',
            'is_active' => true,
        ]);
    }

    public function test_seeder_prevents_duplicate_categories(): void
    {
        $this->seed(TicketCategorySeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $this->assertDatabaseCount('ticket_categories', 6);
    }

    public function test_seeder_preserves_disabled_categories(): void
    {
        $this->seed(TicketCategorySeeder::class);

        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $category->update([
            'is_active' => false,
        ]);

        $this->seed(TicketCategorySeeder::class);

        $this->assertFalse($category->refresh()->is_active);
    }
}