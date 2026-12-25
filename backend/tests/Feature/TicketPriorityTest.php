<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class TicketPriorityTest extends DatabaseTestCase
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
            'subject' => 'Computer frequently restarts',
            'description' => 'The workstation restarts during office hours.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/priority';
    }

    public static function priorities(): array
    {
        return [
            'low priority' => ['low'],
            'medium priority' => ['medium'],
            'high priority' => ['high'],
            'urgent priority' => ['urgent'],
        ];
    }

    #[DataProvider('priorities')]
    public function test_administrator_can_set_each_priority(
        string $priority
    ): void {
        $this->ticket->priority = $priority === 'medium'
            ? TicketPriority::High
            : TicketPriority::Medium;

        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => $priority,
            ])
            ->assertOk()
            ->assertJsonPath('data.priority', $priority);

        $this->assertSame(
            $priority,
            $this->ticket->refresh()->priority->value
        );
    }

    public function test_administrator_can_update_priority(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'urgent',
            ])
            ->assertOk()
            ->assertJsonPath('data.priority', 'urgent');

        $this->assertSame(
            TicketPriority::Urgent,
            $this->ticket->refresh()->priority
        );
    }

    public function test_requester_cannot_update_priority(): void
    {
        $this->actingAs($this->requester, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'urgent',
            ])
            ->assertForbidden();

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }

    public function test_guest_cannot_update_priority(): void
    {
        $this->patchJson($this->endpoint(), [
            'priority' => 'high',
        ])->assertUnauthorized();
    }

    public function test_invalid_priority_is_rejected(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'super_urgent',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority']);
    }

    public function test_priority_is_required(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority']);
    }

    public function test_closed_ticket_priority_cannot_change(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->resolved_at = now()->subHour();
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'urgent',
            ])
            ->assertStatus(409);

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }

    public function test_resolved_ticket_priority_cannot_change(): void
    {
        $this->ticket->status = TicketStatus::Resolved;
        $this->ticket->resolved_at = now();
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'low',
            ])
            ->assertStatus(409);

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }

    public function test_priority_update_preserves_other_fields(): void
    {
        $this->ticket->status = TicketStatus::InProgress;
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'high',
            ])
            ->assertOk();

        $this->ticket->refresh();

        $this->assertSame(
            TicketStatus::InProgress,
            $this->ticket->status
        );

        $this->assertSame(
            $this->technician->id,
            $this->ticket->assigned_to
        );

        $this->assertSame(
            $this->requester->id,
            $this->ticket->requester_id
        );
    }

    public function test_protected_fields_are_rejected(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'high',
                'status' => 'closed',
                'assigned_to' => $this->technician->id,
                'requester_id' => $this->administrator->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status',
                'assigned_to',
                'requester_id',
            ]);

        $this->assertSame(
            TicketPriority::Medium,
            $this->ticket->refresh()->priority
        );
    }

    public function test_same_priority_preserves_updated_timestamp(): void
    {
        $originalTimestamp = $this->ticket
            ->refresh()
            ->updated_at
            ->toDateTimeString();

        $this->travel(5)->minutes();

        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'priority' => 'medium',
            ])
            ->assertOk();

        $this->assertSame(
            $originalTimestamp,
            $this->ticket->refresh()->updated_at->toDateTimeString()
        );

        $this->travelBack();
    }
}
