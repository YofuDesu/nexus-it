<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketDetailsTest extends DatabaseTestCase
{
    protected User $requester;

    protected Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);

        $this->requester = User::factory()->create();

        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $this->ticket = new Ticket([
            'subject' => 'Office printer is not responding',
            'description' => 'The accounting department cannot print documents.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
        $this->ticket->refresh();
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id;
    }

    public function test_guest_cannot_view_ticket_details(): void
    {
        $this->getJson($this->endpoint())
            ->assertUnauthorized();
    }

    public function test_requester_can_view_own_ticket(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.id', $this->ticket->id)
            ->assertJsonPath('data.subject', $this->ticket->subject)
            ->assertJsonPath('data.description', $this->ticket->description)
            ->assertJsonPath('data.requester.id', $this->requester->id)
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.category.slug', 'hardware');
    }

    public function test_requester_cannot_view_another_users_ticket(): void
    {
        $anotherRequester = User::factory()->create();

        $this->actingAs($anotherRequester, 'web')
            ->getJson($this->endpoint())
            ->assertForbidden()
            ->assertJsonMissingPath('data');
    }

    public function test_assigned_technician_can_view_ticket_details(): void
    {
        $technician = User::factory()
            ->withRole('technician')
            ->create();

        $this->ticket->technician()->associate($technician);
        $this->ticket->save();

        $this->actingAs($technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.id', $this->ticket->id);
    }

    public function test_administrator_can_view_ticket_details(): void
    {
        $administrator = User::factory()
            ->withRole('administrator')
            ->create();

        $this->actingAs($administrator, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.id', $this->ticket->id);
    }

    public function test_nonexistent_ticket_returns_not_found(): void
    {
        $missingId = Ticket::query()->max('id') + 1;

        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets/'.$missingId)
            ->assertNotFound();
    }

    public function test_unassigned_ticket_returns_null_technician(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.technician', null)
            ->assertJsonPath('data.resolved_at', null)
            ->assertJsonPath('data.closed_at', null);
    }

    public function test_assigned_technician_information_is_returned(): void
    {
        $technician = User::factory()
            ->withRole('technician')
            ->create();

        $this->ticket->technician()->associate($technician);
        $this->ticket->save();

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.technician.id', $technician->id)
            ->assertJsonPath('data.technician.name', $technician->name);
    }

    public function test_sensitive_user_information_is_excluded(): void
    {
        $technician = User::factory()
            ->withRole('technician')
            ->create();

        $this->ticket->technician()->associate($technician);
        $this->ticket->save();

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonMissingPath('data.requester.password')
            ->assertJsonMissingPath('data.requester.email')
            ->assertJsonMissingPath('data.requester.remember_token')
            ->assertJsonMissingPath('data.technician.password')
            ->assertJsonMissingPath('data.technician.email')
            ->assertJsonMissingPath('data.technician.remember_token');
    }

    public function test_invalid_ticket_identifier_returns_not_found(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson('/api/tickets/invalid')
            ->assertNotFound();
    }
}
