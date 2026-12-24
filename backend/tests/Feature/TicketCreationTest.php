<?php

namespace Tests\Feature;

use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketCreationTest extends DatabaseTestCase
{
    protected TicketCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $this->category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();
    }

    private function ticketData(array $overrides = []): array
    {
        return array_merge([
            'subject' => 'Computer will not start',
            'description' => 'My workstation does not power on.',
            'category_id' => $this->category->id,
        ], $overrides);
    }

    public function test_requester_can_create_ticket(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData());

        $response->assertCreated()
            ->assertJsonPath('message', 'Ticket created successfully.')
            ->assertJsonPath('ticket.requester_id', $user->id)
            ->assertJsonPath('ticket.category_id', $this->category->id)
            ->assertJsonPath('ticket.status', 'open')
            ->assertJsonPath('ticket.priority', 'medium')
            ->assertJsonPath('ticket.assigned_to', null);

        $this->assertDatabaseHas('tickets', [
            'id' => $response->json('ticket.id'),
            'requester_id' => $user->id,
            'subject' => 'Computer will not start',
            'status' => 'open',
            'priority' => 'medium',
        ]);
    }

    public function test_technician_can_create_ticket(): void
    {
        $user = User::factory()
            ->withRole('technician')
            ->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData())
            ->assertCreated()
            ->assertJsonPath('ticket.requester_id', $user->id);
    }

    public function test_administrator_can_create_ticket(): void
    {
        $user = User::factory()
            ->withRole('administrator')
            ->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData())
            ->assertCreated()
            ->assertJsonPath('ticket.requester_id', $user->id);
    }

    public function test_guest_cannot_create_ticket(): void
    {
        $this->postJson('/api/tickets', $this->ticketData())
            ->assertUnauthorized();

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_required_fields_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'subject',
                'description',
                'category_id',
            ]);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_invalid_category_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData([
                'category_id' => 999999,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_disabled_category_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->category->update([
            'is_active' => false,
        ]);

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_server_managed_fields_are_rejected(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData([
                'requester_id' => $anotherUser->id,
                'assigned_to' => $anotherUser->id,
                'status' => 'resolved',
                'priority' => 'urgent',
                'resolved_at' => now()->toDateTimeString(),
                'closed_at' => now()->toDateTimeString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'requester_id',
                'assigned_to',
                'status',
                'priority',
                'resolved_at',
                'closed_at',
            ]);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_ticket_length_limits_are_enforced(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/tickets', $this->ticketData([
                'subject' => str_repeat('A', 256),
                'description' => str_repeat('B', 5001),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'subject',
                'description',
            ]);

        $this->assertDatabaseCount('tickets', 0);
    }
}