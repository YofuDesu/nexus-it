<?php

namespace Tests\Feature;

use App\Enums\TicketActivityEvent;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketActivityApiTest extends DatabaseTestCase
{
    private User $requester;

    private User $technician;

    private User $administrator;

    private Ticket $ticket;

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

        $this->ticket = $this->createTicket();
    }

    private function createTicket(): Ticket
    {
        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $ticket = new Ticket([
            'subject' => 'Office printer issue',
            'description' => 'The printer cannot print office documents.',
            'category_id' => $category->id,
        ]);

        $ticket->requester()->associate($this->requester);
        $ticket->technician()->associate($this->technician);
        $ticket->save();

        return $ticket;
    }

    private function endpoint(): string
    {
        return "/api/tickets/{$this->ticket->id}/activities";
    }

    private function createActivity(
        TicketActivityEvent $event = TicketActivityEvent::StatusChanged,
        ?string $oldValue = 'open',
        ?string $newValue = 'in_progress',
        ?User $actor = null,
        ?Ticket $ticket = null,
    ): TicketActivity {
        $activity = new TicketActivity([
            'event' => $event,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);

        $activity->ticket()->associate($ticket ?? $this->ticket);
        $activity->actor()->associate($actor ?? $this->technician);
        $activity->save();

        return $activity;
    }

    public function test_guest_cannot_view_activity_history(): void
    {
        $this->getJson($this->endpoint())
            ->assertUnauthorized();
    }

    public function test_requester_can_view_own_ticket_history(): void
    {
        $this->createActivity();

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', 'status_changed');
    }

    public function test_requester_cannot_view_another_users_history(): void
    {
        $otherRequester = User::factory()->create();

        $this->createActivity();

        $this->actingAs($otherRequester, 'web')
            ->getJson($this->endpoint())
            ->assertForbidden();
    }

    public function test_technician_can_view_ticket_history(): void
    {
        $this->createActivity();

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_administrator_can_view_ticket_history(): void
    {
        $this->createActivity();

        $this->actingAs($this->administrator, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_staff_can_view_actor_information(): void
    {
        $this->createActivity();

        $this->actingAs($this->administrator, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath(
                'data.0.actor.id',
                $this->technician->id
            )
            ->assertJsonPath(
                'data.0.actor.name',
                $this->technician->name
            )
            ->assertJsonMissingPath('data.0.actor.email')
            ->assertJsonMissingPath('data.0.actor.password');
    }

    public function test_requester_cannot_view_staff_identity(): void
    {
        $this->createActivity();

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.actor.name', 'IT Support')
            ->assertJsonMissingPath('data.0.actor.id')
            ->assertJsonMissingPath('data.0.actor.email');
    }

    public function test_requester_sees_own_actor_label(): void
    {
        $this->createActivity(
            event: TicketActivityEvent::Created,
            oldValue: null,
            newValue: 'open',
            actor: $this->requester,
        );

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.actor.name', 'You')
            ->assertJsonMissingPath('data.0.actor.id');
    }

    public function test_assignment_history_is_hidden_from_requesters(): void
    {
        $this->createActivity(
            event: TicketActivityEvent::AssignmentChanged,
            oldValue: null,
            newValue: (string) $this->technician->id,
            actor: $this->administrator,
        );

        $this->createActivity();

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', 'status_changed')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissing([
                'event' => 'assignment_changed',
            ]);
    }

    public function test_staff_can_view_assignment_history(): void
    {
        $this->createActivity(
            event: TicketActivityEvent::AssignmentChanged,
            oldValue: null,
            newValue: (string) $this->technician->id,
            actor: $this->administrator,
        );

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.event', 'assignment_changed')
            ->assertJsonPath('data.0.old_value', null)
            ->assertJsonPath(
                'data.0.new_value',
                (string) $this->technician->id
            )
            ->assertJsonPath(
                'data.0.description',
                'Technician assigned.'
            );
    }

    public function test_activity_history_is_chronological(): void
    {
        $this->freezeTime();

        $first = $this->createActivity();

        $second = $this->createActivity(
            event: TicketActivityEvent::PriorityChanged,
            oldValue: 'medium',
            newValue: 'high',
        );

        $earliest = $this->createActivity(
            event: TicketActivityEvent::Created,
            oldValue: null,
            newValue: 'open',
            actor: $this->requester,
        );

        $earliest->created_at = now()->subHour();
        $earliest->save();

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.id', $earliest->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.2.id', $second->id);
    }

    public function test_activity_descriptions_are_human_readable(): void
    {
        $this->createActivity();

        $this->createActivity(
            event: TicketActivityEvent::PriorityChanged,
            oldValue: 'medium',
            newValue: 'urgent',
        );

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath(
                'data.0.description',
                'Status changed from Open to In Progress.'
            )
            ->assertJsonPath(
                'data.1.description',
                'Priority changed from Medium to Urgent.'
            );
    }

    public function test_activity_history_supports_pagination(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->createActivity();
        }

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint().'?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 12);
    }

    public function test_invalid_pagination_is_rejected(): void
    {
        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint().'?page=0&per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'page',
                'per_page',
            ]);
    }

       public function test_activities_from_other_tickets_are_excluded(): void
    {
        $otherTicket = $this->createTicket();

        $activity = $this->createActivity();

        $otherActivity = $this->createActivity(
            ticket: $otherTicket,
        );

        $response = $this->actingAs($this->administrator, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activity->id)
            ->assertJsonPath('meta.total', 1);

        $activityIds = collect($response->json('data'))
            ->pluck('id')
            ->all();

        $this->assertNotContains(
            $otherActivity->id,
            $activityIds
        );
    }

    public function test_ticket_without_activities_returns_empty_history(): void
    {
        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_missing_ticket_returns_not_found(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->getJson('/api/tickets/999999999/activities')
            ->assertNotFound();
    }
}