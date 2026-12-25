<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketActivityLogger;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use RuntimeException;
use Tests\DatabaseTestCase;

class TicketActivityLoggingTest extends DatabaseTestCase
{
    private User $requester;

    private User $technician;

    private User $administrator;

    private TicketCategory $category;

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

        $this->category = TicketCategory::query()
            ->where('slug', 'hardware')
            ->firstOrFail();

        $this->ticket = new Ticket($this->ticketData());

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
    }

    private function ticketData(): array
    {
        return [
            'subject' => 'Office printer is not responding',
            'description' => 'The office printer cannot print documents despite being connected.',
            'category_id' => $this->category->id,
        ];
    }

    private function endpoint(string $action): string
    {
        return "/api/tickets/{$this->ticket->id}/{$action}";
    }

    private function assertActivity(
        Ticket $ticket,
        User $actor,
        string $event,
        ?string $oldValue,
        ?string $newValue,
    ): void {
        $this->assertDatabaseHas('ticket_activities', [
            'ticket_id' => $ticket->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);

        $this->assertDatabaseCount('ticket_activities', 1);
    }

    private function simulateLoggingFailure(
        string $method,
        callable $operation,
    ): void {
        $logger = $this->createMock(TicketActivityLogger::class);

        $logger->expects($this->once())
            ->method($method)
            ->willThrowException(
                new RuntimeException('Activity logging failed.')
            );

        $this->instance(TicketActivityLogger::class, $logger);

        $this->withoutExceptionHandling();

        try {
            $operation();

            $this->fail('Expected activity logging to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Activity logging failed.',
                $exception->getMessage()
            );
        } finally {
            $this->withExceptionHandling();
        }

        $this->assertDatabaseCount('ticket_activities', 0);
    }

    public function test_ticket_creation_records_activity(): void
    {
        $response = $this->actingAs($this->requester, 'web')
            ->postJson('/api/tickets', $this->ticketData())
            ->assertCreated();

        $ticket = Ticket::query()->findOrFail(
            $response->json('ticket.id')
        );

        $this->assertActivity(
            $ticket,
            $this->requester,
            'created',
            null,
            'open',
        );
    }

    public function test_assignment_records_activity(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('assignment'), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertOk();

        $this->assertActivity(
            $this->ticket,
            $this->administrator,
            'assignment_changed',
            null,
            (string) $this->technician->id,
        );
    }

    public function test_reassignment_records_activity(): void
    {
        $previousTechnician = User::factory()
            ->withRole('technician')
            ->create();

        $this->ticket->technician()->associate($previousTechnician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('assignment'), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertOk();

        $this->assertActivity(
            $this->ticket,
            $this->administrator,
            'assignment_changed',
            (string) $previousTechnician->id,
            (string) $this->technician->id,
        );
    }

    public function test_unassignment_records_activity(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('assignment'), [
                'assigned_to' => null,
            ])
            ->assertOk();

        $this->assertActivity(
            $this->ticket,
            $this->administrator,
            'assignment_changed',
            (string) $this->technician->id,
            null,
        );
    }

    public function test_unchanged_assignment_creates_no_activity(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('assignment'), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertOk();

        $this->assertDatabaseCount('ticket_activities', 0);
    }

    public function test_status_change_records_activity(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint('status'), [
                'status' => 'in_progress',
            ])
            ->assertOk();

        $this->assertActivity(
            $this->ticket,
            $this->technician,
            'status_changed',
            'open',
            'in_progress',
        );
    }

    public function test_priority_change_records_activity(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('priority'), [
                'priority' => 'high',
            ])
            ->assertOk();

        $this->assertActivity(
            $this->ticket,
            $this->administrator,
            'priority_changed',
            'medium',
            'high',
        );
    }

    public function test_unchanged_priority_creates_no_activity(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('priority'), [
                'priority' => 'medium',
            ])
            ->assertOk();

        $this->assertDatabaseCount('ticket_activities', 0);
    }

    public function test_invalid_status_transition_creates_no_activity(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint('status'), [
                'status' => 'open',
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('ticket_activities', 0);

        $this->assertSame(
            TicketStatus::Closed,
            $this->ticket->refresh()->status
        );
    }

    public function test_unauthorized_priority_change_creates_no_activity(): void
    {
        $this->actingAs($this->requester, 'web')
            ->patchJson($this->endpoint('priority'), [
                'priority' => 'urgent',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('ticket_activities', 0);

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }

    public function test_closed_ticket_assignment_creates_no_activity(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint('assignment'), [
                'assigned_to' => $this->technician->id,
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('ticket_activities', 0);

        $this->assertNull(
            $this->ticket->refresh()->assigned_to
        );
    }

    public function test_ticket_creation_rolls_back_when_logging_fails(): void
    {
        $this->assertDatabaseCount('tickets', 1);

        $this->simulateLoggingFailure('created', function () {
            $this->actingAs($this->requester, 'web')
                ->postJson('/api/tickets', $this->ticketData());
        });

        $this->assertDatabaseCount('tickets', 1);

        $this->assertDatabaseHas('tickets', [
            'id' => $this->ticket->id,
        ]);
    }

    public function test_assignment_rolls_back_when_logging_fails(): void
    {
        $this->simulateLoggingFailure(
            'assignmentChanged',
            function () {
                $this->actingAs($this->administrator, 'web')
                    ->patchJson($this->endpoint('assignment'), [
                        'assigned_to' => $this->technician->id,
                    ]);
            }
        );

        $this->assertNull(
            $this->ticket->refresh()->assigned_to
        );
    }

    public function test_status_update_rolls_back_when_logging_fails(): void
    {
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->simulateLoggingFailure(
            'statusChanged',
            function () {
                $this->actingAs($this->technician, 'web')
                    ->patchJson($this->endpoint('status'), [
                        'status' => 'in_progress',
                    ]);
            }
        );

        $this->assertSame(
            TicketStatus::Open,
            $this->ticket->refresh()->status
        );
    }

    public function test_priority_update_rolls_back_when_logging_fails(): void
    {
        $this->simulateLoggingFailure(
            'priorityChanged',
            function () {
                $this->actingAs($this->administrator, 'web')
                    ->patchJson($this->endpoint('priority'), [
                        'priority' => 'urgent',
                    ]);
            }
        );

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }
}