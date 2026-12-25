<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Illuminate\Support\Facades\Auth;
use Tests\DatabaseTestCase;

class TicketRoleBoundariesTest extends DatabaseTestCase
{
    private User $admin;
    private User $technician;
    private User $owner;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->technician = User::factory()->withRole('technician')->create();
        $this->owner = User::factory()->create();
        $this->ticket = new Ticket([
            'subject' => 'Printer unavailable',
            'description' => 'No response from the shared printer on the second floor.',
            'category_id' => TicketCategory::query()->where('is_active', true)->firstOrFail()->id,
        ]);
        $this->ticket->requester()->associate($this->owner);
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();
    }

    private function url(string $suffix = ''): string
    {
        return '/api/tickets/'.$this->ticket->id.$suffix;
    }

    public function test_historical_staff_requester_has_no_ownership_exception(): void
    {
        // Older versions allowed staff to create their own tickets.
        $this->ticket->requester()->associate($this->technician);
        $this->ticket->technician()->dissociate();
        $this->ticket->save();

        $this->actingAs($this->technician, 'web')->getJson($this->url())->assertForbidden();
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_reassignment_revokes_the_previous_technicians_access(): void
    {
        $other = User::factory()->withRole('technician')->create();
        $this->actingAs($this->technician, 'web')->getJson($this->url())->assertOk();
        $this->ticket->technician()->associate($other);
        $this->ticket->save();

        foreach (['', '/management-options', '/comments', '/notes', '/activities'] as $suffix) {
            $this->getJson($this->url($suffix))->assertForbidden();
        }

        foreach (['/comments', '/notes'] as $suffix) {
            $this->postJson($this->url($suffix), ['body' => 'Access should be revoked.'])
                ->assertForbidden();
        }

        $this->patchJson($this->url('/status'), ['status' => 'in_progress'])->assertForbidden();
        $this->assertDatabaseCount('ticket_comments', 0);
        $this->assertDatabaseCount('ticket_activities', 0);
        Auth::forgetGuards();
        $this->actingAs($other, 'web')->getJson($this->url())->assertOk();
    }

    public function test_unassigned_work_is_excluded_from_search_and_totals(): void
    {
        $this->ticket->technician()->dissociate();
        $this->ticket->save();

        $this->actingAs($this->technician, 'web')
            ->getJson('/api/tickets?search=shared')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_assignee_cannot_reprioritize_or_unassign_the_ticket(): void
    {
        $this->actingAs($this->technician, 'web');
        $this->patchJson($this->url('/priority'), ['priority' => 'high'])->assertForbidden();
        $this->patchJson($this->url('/assignment'), ['assigned_to' => null])->assertForbidden();
        $this->assertDatabaseHas('tickets', [
            'id' => $this->ticket->id,
            'assigned_to' => $this->technician->id,
            'priority' => 'medium',
        ]);
        $this->assertDatabaseCount('ticket_activities', 0);
    }

    public function test_resolution_and_closure_are_separate_staff_actions(): void
    {
        $url = $this->url('/status');
        $this->actingAs($this->admin, 'web')
            ->patchJson($url, ['status' => 'in_progress'])->assertForbidden();
        Auth::forgetGuards();
        $this->actingAs($this->technician, 'web')
            ->patchJson($url, ['status' => 'in_progress'])->assertOk();
        $this->patchJson($url, ['status' => 'resolved'])->assertOk();
        $this->patchJson($url, ['status' => 'closed'])->assertForbidden();
        $this->patchJson($url, ['status' => 'in_progress'])->assertForbidden();
        $this->assertSame(TicketStatus::Resolved, $this->ticket->refresh()->status);

        Auth::forgetGuards();
        $this->actingAs($this->admin, 'web')
            ->patchJson($url, ['status' => 'closed'])->assertOk();
        $this->assertSame(TicketStatus::Closed, $this->ticket->refresh()->status);
        $this->assertDatabaseCount('ticket_activities', 3);
    }
}
