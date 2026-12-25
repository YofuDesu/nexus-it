<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketAssignmentTest extends DatabaseTestCase
{
    protected User $requester;

    protected User $technician;

    protected User $administrator;

    protected Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $this->requester = User::factory()->create();

        $this->technician = User::factory()
            ->withRole('technician')
            ->create();

        $this->administrator = User::factory()
            ->withRole('administrator')
            ->create();

        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $this->ticket = new Ticket([
            'subject' => 'Printer needs maintenance',
            'description' => 'The printer is producing faded documents.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/assignment';
    }

    public function test_administrator_can_assign_ticket(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assigned_to', $this->technician->id)
            ->assertJsonPath('data.technician.name', $this->technician->name);

        $this->assertDatabaseHas('tickets', [
            'id' => $this->ticket->id,
            'assigned_to' => $this->technician->id,
        ]);
    }

    public function test_technician_cannot_assign_ticket_to_self(): void
    {
        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertForbidden();

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_requester_cannot_assign_ticket(): void
    {
        $this->actingAs($this->requester, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertForbidden();

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_guest_cannot_assign_ticket(): void
    {
        $this->patchJson($this->endpoint(), [
            'assigned_to' => $this->technician->id,
        ])->assertUnauthorized();

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_ticket_cannot_be_assigned_to_requester(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->requester->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_to']);

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_ticket_cannot_be_assigned_to_administrator(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->administrator->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_to']);
    }

    public function test_nonexistent_technician_is_rejected(): void
    {
        $missingId = User::query()->max('id') + 1;

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $missingId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_to']);
    }

    public function test_ticket_can_be_reassigned(): void
    {
        $anotherTechnician = User::factory()
            ->withRole('technician')
            ->create();

        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $anotherTechnician->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assigned_to', $anotherTechnician->id);

        $this->assertSame(
            $anotherTechnician->id,
            $this->ticket->refresh()->assigned_to
        );
    }

    public function test_ticket_can_be_unassigned(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.technician', null)
            ->assertJsonPath('data.assigned_to', null);

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_assignment_field_must_be_present(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_to']);
    }

    public function test_closed_ticket_cannot_be_reassigned(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertStatus(409);

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }

    public function test_assignment_does_not_change_ticket_status(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'open');

        $this->assertSame(
            TicketStatus::Open,
            $this->ticket->refresh()->status
        );
    }

    public function test_unrelated_protected_fields_are_rejected(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'assigned_to' => $this->technician->id,
                'status' => 'closed',
                'priority' => 'urgent',
                'requester_id' => $this->administrator->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status',
                'priority',
                'requester_id',
            ]);

        $this->assertNull($this->ticket->refresh()->assigned_to);
    }
}
