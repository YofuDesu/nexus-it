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

class TicketTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);
    }

    private function createTicket(): Ticket
    {
        $requester = User::factory()->create();

        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $ticket = new Ticket([
            'subject' => 'Computer will not start',
            'description' => 'The computer does not power on.',
            'category_id' => $category->id,
        ]);

        $ticket->requester()->associate($requester);
        $ticket->save();

        return $ticket->refresh();
    }

    public function test_ticket_can_be_created(): void
    {
        $ticket = $this->createTicket();

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'subject' => 'Computer will not start',
        ]);
    }

    public function test_ticket_has_default_status_and_priority(): void
    {
        $ticket = $this->createTicket();

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame(TicketPriority::Medium, $ticket->priority);

        $this->assertNull($ticket->assigned_to);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->closed_at);
    }

    public function test_ticket_belongs_to_requester(): void
    {
        $ticket = $this->createTicket();

        $this->assertInstanceOf(User::class, $ticket->requester);

        $this->assertTrue(
            $ticket->requester->requestedTickets->contains($ticket)
        );
    }

    public function test_ticket_belongs_to_category(): void
    {
        $ticket = $this->createTicket();

        $this->assertSame('hardware', $ticket->category->slug);

        $this->assertTrue(
            $ticket->category->tickets->contains($ticket)
        );
    }

    public function test_ticket_can_be_assigned_to_technician(): void
    {
        $ticket = $this->createTicket();

        $technician = User::factory()
            ->withRole('technician')
            ->create();

        $ticket->technician()->associate($technician);
        $ticket->save();
        $ticket->refresh();

        $this->assertTrue($ticket->technician->is($technician));

        $this->assertTrue(
            $technician->assignedTickets->contains($ticket)
        );
    }

    public function test_deleting_technician_preserves_ticket(): void
    {
        $ticket = $this->createTicket();

        $technician = User::factory()
            ->withRole('technician')
            ->create();

        $ticket->technician()->associate($technician);
        $ticket->save();

        $technician->delete();

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'assigned_to' => null,
        ]);
    }
}