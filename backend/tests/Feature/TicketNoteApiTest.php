<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketNoteApiTest extends DatabaseTestCase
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

        $this->ticket = $this->createTicket();
    }

    private function createTicket(): Ticket
    {
        $category = TicketCategory::query()
            ->where('slug', 'network')
            ->firstOrFail();

        $ticket = new Ticket([
            'subject' => 'Unable to access the network',
            'description' => 'The workstation cannot connect to the network.',
            'category_id' => $category->id,
        ]);

        $ticket->requester()->associate($this->requester);
        $ticket->technician()->associate($this->technician);
        $ticket->save();

        return $ticket;
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/notes';
    }

    private function createComment(
        string $body,
        bool $internal = true,
        ?Ticket $ticket = null
    ): TicketComment {
        $comment = new TicketComment([
            'body' => $body,
        ]);

        $comment->ticket()->associate($ticket ?? $this->ticket);
        $comment->author()->associate($this->technician);
        $comment->is_internal = $internal;
        $comment->save();

        return $comment;
    }

    public function test_technician_can_create_internal_note(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Investigate network configuration.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true)
            ->assertJsonPath('data.author.id', $this->technician->id);

        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $this->ticket->id,
            'user_id' => $this->technician->id,
            'is_internal' => true,
        ]);
    }

    public function test_administrator_can_create_internal_note(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Escalate to the infrastructure team.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true)
            ->assertJsonPath('data.author.id', $this->administrator->id);
    }

    public function test_requester_cannot_create_internal_note(): void
    {
        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Unauthorized internal note.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_guest_cannot_create_internal_note(): void
    {
        $this->postJson($this->endpoint(), [
            'body' => 'Unauthorized internal note.',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_technician_can_read_internal_notes(): void
    {
        $note = $this->createComment('Check network settings.');

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.id', $note->id)
            ->assertJsonPath('data.0.is_internal', true);
    }

    public function test_administrator_can_read_internal_notes(): void
    {
        $this->createComment('Internal troubleshooting details.');

        $this->actingAs($this->administrator, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_requester_cannot_read_internal_notes(): void
    {
        $this->createComment('Confidential internal information.');

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertForbidden()
            ->assertJsonMissingPath('data')
            ->assertDontSee('Confidential internal information.');
    }

    public function test_guest_cannot_read_internal_notes(): void
    {
        $this->getJson($this->endpoint())
            ->assertUnauthorized();
    }

    public function test_internal_notes_exclude_public_comments(): void
    {
        $this->createComment('Public troubleshooting reply.', false);
        $this->createComment('Internal investigation details.');

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.body',
                'Internal investigation details.'
            )
            ->assertDontSee('Public troubleshooting reply.');
    }

    public function test_public_endpoint_excludes_internal_notes_for_staff(): void
    {
        $this->createComment('Confidential technician information.');
        $this->createComment('Public support reply.', false);

        $this->actingAs($this->technician, 'web')
            ->getJson('/api/tickets/'.$this->ticket->id.'/comments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.body', 'Public support reply.')
            ->assertDontSee('Confidential technician information.');
    }

    public function test_internal_notes_are_isolated_by_ticket(): void
    {
        $anotherTicket = $this->createTicket();

        $this->createComment('First ticket note.');

        $this->createComment(
            'Second ticket note.',
            true,
            $anotherTicket
        );

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertDontSee('Second ticket note.');
    }

    public function test_internal_note_body_is_required(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_internal_note_length_is_limited(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => str_repeat('A', 5001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_protected_fields_are_rejected(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Testing protected fields.',
                'is_internal' => false,
                'user_id' => $this->administrator->id,
                'ticket_id' => $this->ticket->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'is_internal',
                'user_id',
                'ticket_id',
            ]);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_closed_ticket_cannot_receive_internal_notes(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->resolved_at = now()->subHour();
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->administrator, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Additional internal note.',
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_internal_notes_support_pagination(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createComment("Internal note {$i}");
        }

        $this->actingAs($this->technician, 'web')
            ->getJson($this->endpoint().'?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 12);
    }
}
