<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketPolicyTest extends DatabaseTestCase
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
            'subject' => 'Monitor is not working',
            'description' => 'The monitor displays a black screen.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
    }

    public function test_requester_can_view_own_ticket(): void
    {
        $this->assertTrue(
            $this->requester->can('view', $this->ticket)
        );
    }

    public function test_requester_cannot_view_another_users_ticket(): void
    {
        $anotherRequester = User::factory()->create();

        $this->assertFalse(
            $anotherRequester->can('view', $this->ticket)
        );
    }

    public function test_technician_requires_assignment(): void
    {
        $this->assertFalse($this->technician->can('viewAll', Ticket::class));
        $this->assertFalse($this->technician->can('view', $this->ticket));

        $this->ticket->technician()->associate($this->technician);
        $this->assertTrue($this->technician->can('view', $this->ticket));
    }

    public function test_administrator_can_view_any_ticket(): void
    {
        $this->assertTrue(
            $this->administrator->can('view', $this->ticket)
        );
    }

    public function test_only_requesters_can_create_tickets(): void
    {
        $this->assertTrue($this->requester->can('create', Ticket::class));
        $this->assertFalse($this->technician->can('create', Ticket::class));
        $this->assertFalse($this->administrator->can('create', Ticket::class));
    }

    public function test_all_roles_can_access_ticket_listing(): void
    {
        foreach ($this->users() as $user) {
            $this->assertTrue(
                $user->can('viewAny', Ticket::class)
            );
        }
    }

    public function test_requester_cannot_manage_tickets(): void
    {
        foreach (['assign', 'updateStatus', 'updatePriority'] as $ability) {
            $this->assertFalse(
                $this->requester->can($ability, $this->ticket)
            );
        }
    }

    public function test_assignee_can_work_but_cannot_triage(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->assertTrue($this->technician->can('updateStatus', $this->ticket));
        $this->assertFalse($this->technician->can('assign', $this->ticket));
        $this->assertFalse($this->technician->can('updatePriority', $this->ticket));
    }

    public function test_administrator_can_manage_tickets(): void
    {
        foreach (['assign', 'updateStatus', 'updatePriority'] as $ability) {
            $this->assertTrue(
                $this->administrator->can($ability, $this->ticket)
            );
        }
    }

    public function test_no_role_can_permanently_delete_tickets(): void
    {
        foreach ($this->users() as $user) {
            $this->assertFalse(
                $user->can('delete', $this->ticket)
            );
        }
    }

    private function users(): array
    {
        return [
            $this->requester,
            $this->technician,
            $this->administrator,
        ];
    }
}