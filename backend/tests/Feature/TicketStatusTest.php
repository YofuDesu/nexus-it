<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class TicketStatusTest extends DatabaseTestCase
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
            'subject' => 'Printer is malfunctioning',
            'description' => 'The printer is producing blank pages.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/status';
    }

    public static function statusTransitions(): array
    {
        return [
            'open to open' => ['open', 'open', false],
            'open to in progress' => ['open', 'in_progress', true],
            'open to pending' => ['open', 'pending', false],
            'open to resolved' => ['open', 'resolved', false],
            'open to closed' => ['open', 'closed', false],

            'in progress to open' => ['in_progress', 'open', false],
            'in progress to in progress' => ['in_progress', 'in_progress', false],
            'in progress to pending' => ['in_progress', 'pending', true],
            'in progress to resolved' => ['in_progress', 'resolved', true],
            'in progress to closed' => ['in_progress', 'closed', false],

            'pending to open' => ['pending', 'open', false],
            'pending to in progress' => ['pending', 'in_progress', true],
            'pending to pending' => ['pending', 'pending', false],
            'pending to resolved' => ['pending', 'resolved', false],
            'pending to closed' => ['pending', 'closed', false],

            'resolved to open' => ['resolved', 'open', false],
            'resolved to in progress' => ['resolved', 'in_progress', true],
            'resolved to pending' => ['resolved', 'pending', false],
            'resolved to resolved' => ['resolved', 'resolved', false],
            'resolved to closed' => ['resolved', 'closed', true],

            'closed to open' => ['closed', 'open', false],
            'closed to in progress' => ['closed', 'in_progress', false],
            'closed to pending' => ['closed', 'pending', false],
            'closed to resolved' => ['closed', 'resolved', false],
            'closed to closed' => ['closed', 'closed', false],
        ];
    }

    #[DataProvider('statusTransitions')]
    public function test_ticket_status_transitions(
        string $from,
        string $to,
        bool $allowed
    ): void {
        $this->ticket->status = TicketStatus::from($from);

        if (in_array($from, ['resolved', 'closed'], true)) {
            $this->ticket->resolved_at = now()->subHour();
        }

        if ($from === 'closed') {
            $this->ticket->closed_at = now();
        }

        $this->ticket->save();
        $this->ticket->refresh();

        $previousResolution = $this->ticket->resolved_at?->toDateTimeString();
        $previousClosure = $this->ticket->closed_at?->toDateTimeString();

        $actor = $from === 'resolved' ? $this->administrator : $this->technician;
        $response = $this->actingAs($actor, 'web')
            ->patchJson($this->endpoint(), [
                'status' => $to,
            ]);

        $this->ticket->refresh();

        if (! $allowed) {
            $response->assertStatus(409);

            $this->assertSame($from, $this->ticket->status->value);

            $this->assertSame(
                $previousResolution,
                $this->ticket->resolved_at?->toDateTimeString()
            );

            $this->assertSame(
                $previousClosure,
                $this->ticket->closed_at?->toDateTimeString()
            );

            return;
        }

        $response->assertOk()
            ->assertJsonPath('data.status', $to);

        $this->assertSame($to, $this->ticket->status->value);

        if ($to === 'resolved') {
            $this->assertNotNull($this->ticket->resolved_at);
            $this->assertNull($this->ticket->closed_at);
        }

        if ($to === 'closed') {
            $this->assertNotNull($this->ticket->closed_at);

            $this->assertSame(
                $previousResolution,
                $this->ticket->resolved_at?->toDateTimeString()
            );
        }

        if ($to === 'in_progress') {
            $this->assertNull($this->ticket->resolved_at);
            $this->assertNull($this->ticket->closed_at);
        }
    }

    public function test_administrator_cannot_start_work(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->patchJson($this->endpoint(), [
                'status' => 'in_progress',
            ])
            ->assertForbidden();

        $this->assertSame(TicketStatus::Open, $this->ticket->refresh()->status);
    }

    public function test_requester_cannot_update_ticket_status(): void
    {
        $this->actingAs($this->requester, 'web')
            ->patchJson($this->endpoint(), [
                'status' => 'in_progress',
            ])
            ->assertForbidden();

        $this->assertSame(
            TicketStatus::Open,
            $this->ticket->refresh()->status
        );
    }

    public function test_guest_cannot_update_ticket_status(): void
    {
        $this->patchJson($this->endpoint(), [
            'status' => 'in_progress',
        ])->assertUnauthorized();
    }

    public function test_invalid_ticket_status_is_rejected(): void
    {
        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint(), [
                'status' => 'invalid_status',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_status_is_required(): void
    {
        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_protected_fields_cannot_be_modified(): void
    {
        $this->actingAs($this->technician, 'web')
            ->patchJson($this->endpoint(), [
                'status' => 'in_progress',
                'priority' => 'urgent',
                'assigned_to' => $this->technician->id,
                'requester_id' => $this->administrator->id,
                'resolved_at' => now()->toDateTimeString(),
                'closed_at' => now()->toDateTimeString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'priority',
                'assigned_to',
                'requester_id',
                'resolved_at',
                'closed_at',
            ]);

        $this->assertSame(
            TicketStatus::Open,
            $this->ticket->refresh()->status
        );
    }
}
