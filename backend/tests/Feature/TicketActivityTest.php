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

class TicketActivityTest extends DatabaseTestCase
{
    private User $requester;

    private User $technician;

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

        $this->ticket = $this->createTicket();
    }

    private function createTicket(): Ticket
    {
        $category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $ticket = new Ticket([
            'subject' => 'Printer is not working',
            'description' => 'The office printer is not responding.',
            'category_id' => $category->id,
        ]);

        $ticket->requester()->associate($this->requester);
        $ticket->save();

        return $ticket;
    }

    private function createActivity(
        TicketActivityEvent $event = TicketActivityEvent::StatusChanged,
        ?string $oldValue = 'open',
        ?string $newValue = 'in_progress',
        ?Ticket $ticket = null,
        ?User $actor = null,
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

    public function test_activity_can_be_created(): void
    {
        $activity = $this->createActivity();

        $this->assertDatabaseHas('ticket_activities', [
            'id' => $activity->id,
            'ticket_id' => $this->ticket->id,
            'actor_id' => $this->technician->id,
            'event' => 'status_changed',
            'old_value' => 'open',
            'new_value' => 'in_progress',
        ]);
    }

    public function test_activity_belongs_to_ticket(): void
    {
        $activity = $this->createActivity()->refresh();

        $this->assertInstanceOf(Ticket::class, $activity->ticket);

        $this->assertTrue(
            $activity->ticket->is($this->ticket)
        );
    }

    public function test_activity_belongs_to_actor(): void
    {
        $activity = $this->createActivity()->refresh();

        $this->assertInstanceOf(User::class, $activity->actor);

        $this->assertTrue(
            $activity->actor->is($this->technician)
        );
    }

    public function test_ticket_can_have_multiple_activities(): void
    {
        $this->createActivity();

        $this->createActivity(
            event: TicketActivityEvent::PriorityChanged,
            oldValue: 'medium',
            newValue: 'high',
        );

        $this->assertCount(2, $this->ticket->activities);
    }

    public function test_user_can_have_multiple_ticket_activities(): void
    {
        $secondTicket = $this->createTicket();

        $this->createActivity();

        $this->createActivity(ticket: $secondTicket);

        $this->createActivity(
            event: TicketActivityEvent::Created,
            oldValue: null,
            newValue: 'open',
            actor: $this->requester,
        );

        $this->assertCount(
            2,
            $this->technician->ticketActivities
        );

        $this->assertCount(
            1,
            $this->requester->ticketActivities
        );
    }

    public function test_activity_event_is_cast_to_enum(): void
    {
        $activity = $this->createActivity()->refresh();

        $this->assertInstanceOf(
            TicketActivityEvent::class,
            $activity->event
        );

        $this->assertSame(
            TicketActivityEvent::StatusChanged,
            $activity->event
        );

        $this->assertSame(
            'Status changed',
            $activity->event->label()
        );
    }

    public function test_historical_values_can_be_nullable(): void
    {
        $assignment = $this->createActivity(
            event: TicketActivityEvent::AssignmentChanged,
            oldValue: null,
            newValue: (string) $this->technician->id,
        )->refresh();

        $unassignment = $this->createActivity(
            event: TicketActivityEvent::AssignmentChanged,
            oldValue: (string) $this->technician->id,
            newValue: null,
        )->refresh();

        $this->assertNull($assignment->old_value);

        $this->assertSame(
            (string) $this->technician->id,
            $assignment->new_value
        );

        $this->assertNull($unassignment->new_value);

        $this->assertSame(
            (string) $this->technician->id,
            $unassignment->old_value
        );
    }

    public function test_activities_are_ordered_chronologically(): void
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

        $this->assertSame(
            [$earliest->id, $first->id, $second->id],
            $this->ticket->activities->pluck('id')->all()
        );
    }

    public function test_ticket_activities_are_isolated(): void
    {
        $secondTicket = $this->createTicket();

        $firstActivity = $this->createActivity();

        $secondActivity = $this->createActivity(
            ticket: $secondTicket,
        );

        $this->assertSame(
            [$firstActivity->id],
            $this->ticket->activities->pluck('id')->all()
        );

        $this->assertSame(
            [$secondActivity->id],
            $secondTicket->activities->pluck('id')->all()
        );
    }

    public function test_activity_only_has_creation_timestamp(): void
    {
        $activity = $this->createActivity()->refresh();

        $this->assertNotNull($activity->created_at);

        $this->assertNull($activity->getUpdatedAtColumn());

        $this->assertArrayNotHasKey(
            'updated_at',
            $activity->getAttributes()
        );
    }
}