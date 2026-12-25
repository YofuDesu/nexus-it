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

class TicketCommentApiTest extends DatabaseTestCase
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
            'subject' => 'Computer is not responding',
            'description' => 'The workstation freezes during startup.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->technician()->associate($this->technician);
        $this->ticket->save();
    }

    private function endpoint(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/comments';
    }

    private function createComment(
        User $author,
        string $body,
        bool $internal = false
    ): TicketComment {
        $comment = new TicketComment([
            'body' => $body,
        ]);

        $comment->ticket()->associate($this->ticket);
        $comment->author()->associate($author);
        $comment->is_internal = $internal;
        $comment->save();

        return $comment;
    }

    public function test_requester_can_comment_on_own_ticket(): void
    {
        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'The problem still exists.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $this->requester->id)
            ->assertJsonPath('data.ticket_id', $this->ticket->id);

        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $this->ticket->id,
            'user_id' => $this->requester->id,
            'body' => 'The problem still exists.',
            'is_internal' => false,
        ]);
    }

    public function test_technician_can_comment_on_ticket(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Please restart the workstation.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $this->technician->id);
    }

    public function test_administrator_can_comment_on_ticket(): void
    {
        $this->actingAs($this->administrator, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'We are investigating this issue.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $this->administrator->id);
    }

    public function test_guest_cannot_post_comment(): void
    {
        $this->postJson($this->endpoint(), [
            'body' => 'Unauthorized comment.',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_guest_cannot_read_comments(): void
    {
        $this->getJson($this->endpoint())
            ->assertUnauthorized();
    }

    public function test_requester_cannot_comment_on_another_ticket(): void
    {
        $anotherRequester = User::factory()->create();

        $this->actingAs($anotherRequester, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Unauthorized comment.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_requester_cannot_read_another_tickets_comments(): void
    {
        $anotherRequester = User::factory()->create();

        $this->createComment(
            $this->requester,
            'Private support conversation.'
        );

        $this->actingAs($anotherRequester, 'web')
            ->getJson($this->endpoint())
            ->assertForbidden()
            ->assertJsonMissingPath('data');
    }

    public function test_comment_body_is_required(): void
    {
        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_comment_length_limit_is_enforced(): void
    {
        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [
                'body' => str_repeat('A', 5001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_comment_author_cannot_be_spoofed(): void
    {
        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Unauthorized author.',
                'user_id' => $this->administrator->id,
                'ticket_id' => $this->ticket->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id',
                'ticket_id',
            ]);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_public_endpoint_rejects_internal_notes(): void
    {
        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Internal troubleshooting information.',
                'is_internal' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_internal']);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_public_comments_exclude_internal_notes(): void
    {
        $this->createComment(
            $this->requester,
            'The issue has returned.'
        );

        $this->createComment(
            $this->technician,
            'Confidential internal troubleshooting details.',
            true
        );

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.body', 'The issue has returned.')
            ->assertDontSee('Confidential internal troubleshooting details.');
    }

    public function test_comments_are_returned_in_chronological_order(): void
    {
        $first = $this->createComment(
            $this->requester,
            'First comment.'
        );

        $second = $this->createComment(
            $this->technician,
            'Second comment.'
        );

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_closed_ticket_cannot_receive_comments(): void
    {
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->resolved_at = now()->subHour();
        $this->ticket->closed_at = now();
        $this->ticket->save();

        $this->actingAs($this->technician, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Another comment.',
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_resolved_ticket_can_receive_comments(): void
    {
        $this->ticket->status = TicketStatus::Resolved;
        $this->ticket->resolved_at = now();
        $this->ticket->save();

        $this->actingAs($this->requester, 'web')
            ->postJson($this->endpoint(), [
                'body' => 'Thank you. The issue is fixed.',
            ])
            ->assertCreated();
    }

    public function test_comment_listing_supports_pagination(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createComment(
                $this->requester,
                "Comment number {$i}"
            );
        }

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint().'?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 12);
    }

    public function test_sensitive_author_information_is_excluded(): void
    {
        $this->createComment(
            $this->technician,
            'Please check your connection.'
        );

        $this->actingAs($this->requester, 'web')
            ->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('data.0.author.id', $this->technician->id)
            ->assertJsonMissingPath('data.0.author.email')
            ->assertJsonMissingPath('data.0.author.password')
            ->assertJsonMissingPath('data.0.author.remember_token');
    }
}
