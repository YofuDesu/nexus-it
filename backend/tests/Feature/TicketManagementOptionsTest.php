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

class TicketManagementOptionsTest extends DatabaseTestCase
{
    private Ticket $ticket;

    private User $requester;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);
        $this->requester = User::factory()->create();
        $this->technician = User::factory()->withRole('technician')->create();

        $this->ticket = new Ticket([
            'subject' => 'Printer offline',
            'description' => 'Print jobs stay in the queue.',
            'category_id' => TicketCategory::query()->firstOrFail()->id,
        ]);
        $this->ticket->requester()->associate($this->requester);
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();
    }

    private function endpoint(): string
    {
        return "/api/tickets/{$this->ticket->id}/management-options";
    }

    public function test_guest_cannot_load_management_options(): void
    {
        $this->getJson($this->endpoint())->assertUnauthorized();
    }

    public function test_requester_cannot_load_options_even_on_own_ticket(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())->assertForbidden();
    }

    public function test_administrator_sees_only_technician_ids_and_names(): void
    {
        $admin = User::factory()->withRole('administrator')->create();

        $this->actingAs($admin, 'web')->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.can_assign', true)
            ->assertJsonPath('data.statuses', [])
            ->assertJsonPath('data.priorities', array_column(TicketPriority::cases(), 'value'))
            ->assertJsonPath('data.technicians', [
                ['id' => $this->technician->id, 'name' => $this->technician->name],
            ]);
    }

    public function test_assignee_receives_only_work_transitions(): void
    {
        $this->actingAs($this->technician, 'web');

        foreach (TicketStatus::cases() as $current) {
            $this->ticket->status = $current;
            $this->ticket->save();
            $expected = match ($current) {
                TicketStatus::Open, TicketStatus::Pending => ['in_progress'],
                TicketStatus::InProgress => ['pending', 'resolved'],
                TicketStatus::Resolved, TicketStatus::Closed => [],
            };

            $this->getJson($this->endpoint())->assertOk()
                ->assertJsonPath('data.statuses', $expected)
                ->assertJsonPath('data.can_assign', false)
                ->assertJsonPath('data.technicians', [])
                ->assertJsonPath('data.priorities', []);
        }
    }

    public function test_resolved_ticket_keeps_assignment_but_locks_priority(): void
    {
        $this->ticket->status = TicketStatus::Resolved;
        $this->ticket->save();

        $this->actingAs(User::factory()->withRole('administrator')->create(), 'web')->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.can_assign', true)
            ->assertJsonPath('data.priorities', [])
            ->assertJsonPath('data.statuses', ['closed', 'in_progress']);
    }

    public function test_closed_ticket_hides_assignment_options_and_priority(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->save();

        $this->actingAs(User::factory()->withRole('administrator')->create(), 'web')->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.can_assign', false)
            ->assertJsonPath('data.technicians', [])
            ->assertJsonPath('data.priorities', []);
    }
}
