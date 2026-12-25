<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketListingTest extends DatabaseTestCase
{
    protected User $requester;
    protected User $anotherRequester;
    protected TicketCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $this->requester = User::factory()->create();
        $this->anotherRequester = User::factory()->create();

        $this->category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();
    }

    private function createTicket(
        User $requester,
        string $subject = 'Computer will not start',
        string $description = 'The computer does not power on.',
    ): Ticket {
        $ticket = new Ticket([
            'subject' => $subject,
            'description' => $description,
            'category_id' => $this->category->id,
        ]);

        $ticket->requester()->associate($requester);
        $ticket->save();

        return $ticket->refresh();
    }

    public function test_guest_cannot_list_tickets(): void
    {
        $this->getJson('/api/tickets')
            ->assertUnauthorized();
    }

    public function test_requester_only_sees_own_tickets(): void
    {
        $ticket = $this->createTicket($this->requester);

        $this->createTicket($this->anotherRequester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticket->id)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_technician_only_lists_assigned_tickets(): void
    {
        $technician = User::factory()->withRole('technician')->create();
        $other = User::factory()->withRole('technician')->create();

        $mine = $this->createTicket($this->requester);
        $mine->technician()->associate($technician);
        $mine->save();

        $theirs = $this->createTicket($this->anotherRequester);
        $theirs->technician()->associate($other);
        $theirs->save();

        $this->createTicket($this->requester);

        foreach (['', '?search=computer&per_page=1'] as $query) {
            $this->actingAs($technician, 'web')
                ->getJson('/api/tickets'.$query)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $mine->id)
                ->assertJsonPath('meta.total', 1);
        }
    }

    public function test_administrator_can_list_all_tickets(): void
    {
        $administrator = User::factory()
            ->withRole('administrator')
            ->create();

        $this->createTicket($this->requester);
        $this->createTicket($this->anotherRequester);

        $this->actingAs($administrator, 'web')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_tickets_can_be_filtered_by_status(): void
    {
        $ticket = $this->createTicket($this->requester);

        $ticket->status = TicketStatus::InProgress;
        $ticket->save();

        $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?status=in_progress')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'in_progress');
    }

    public function test_tickets_can_be_filtered_by_priority(): void
    {
        $ticket = $this->createTicket($this->requester);

        $ticket->priority = TicketPriority::Urgent;
        $ticket->save();

        $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?priority=urgent')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.priority', 'urgent');
    }

    public function test_tickets_can_be_filtered_by_category(): void
    {
        $ticket = $this->createTicket($this->requester);

        $network = TicketCategory::query()
            ->where('slug', 'network')
            ->firstOrFail();

        $ticket->category()->associate($network);
        $ticket->save();

        $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?category_id='.$network->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category.id', $network->id);
    }

    public function test_tickets_can_be_searched(): void
    {
        $this->createTicket(
            $this->requester,
            'Office printer is offline'
        );

        $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?search=printer')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.subject',
                'Office printer is offline'
            );
    }

    public function test_search_cannot_expose_another_users_ticket(): void
    {
        $this->createTicket(
            $this->anotherRequester,
            'Equipment problem',
            'The confidential printer is offline.'
        );

        $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?search=confidential')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_ticket_listing_supports_pagination(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createTicket($this->requester);
        }

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 12);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson(
                '/api/tickets?status=invalid&priority=invalid&per_page=100'
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status',
                'priority',
                'per_page',
            ]);
    }

    public function test_tickets_are_displayed_newest_first(): void
    {
        $first = $this->createTicket($this->requester);
        $second = $this->createTicket($this->requester);

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id);
    }
}