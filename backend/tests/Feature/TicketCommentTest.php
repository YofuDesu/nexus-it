<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Tests\DatabaseTestCase;

class TicketCommentTest extends DatabaseTestCase
{
    protected User $requester;

    protected User $technician;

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

        $category = TicketCategory::query()
            ->where('slug', 'network')
            ->firstOrFail();

        $this->ticket = new Ticket([
            'subject' => 'Unable to connect to Wi-Fi',
            'description' => 'My laptop cannot connect to the office network.',
            'category_id' => $category->id,
        ]);

        $this->ticket->requester()->associate($this->requester);
        $this->ticket->save();
    }

    private function createComment(
        User $author,
        string $body = 'This is a test comment.',
        bool $internal = false
    ): TicketComment {
        $comment = new TicketComment([
            'body' => $body,
        ]);

        $comment->ticket()->associate($this->ticket);
        $comment->author()->associate($author);
        $comment->is_internal = $internal;
        $comment->save();

        return $comment->refresh();
    }

    public function test_comment_can_be_created(): void
    {
        $comment = $this->createComment($this->requester);

        $this->assertDatabaseHas('ticket_comments', [
            'id' => $comment->id,
            'ticket_id' => $this->ticket->id,
            'user_id' => $this->requester->id,
            'body' => 'This is a test comment.',
        ]);
    }

    public function test_comment_belongs_to_ticket(): void
    {
        $comment = $this->createComment($this->requester);

        $this->assertTrue(
            $comment->ticket->is($this->ticket)
        );
    }

    public function test_comment_belongs_to_author(): void
    {
        $comment = $this->createComment($this->technician);

        $this->assertTrue(
            $comment->author->is($this->technician)
        );
    }

    public function test_ticket_can_have_multiple_comments(): void
    {
        $this->createComment($this->requester);
        $this->createComment($this->technician);
        $this->createComment($this->requester);

        $this->assertCount(3, $this->ticket->comments);
    }

    public function test_user_can_have_multiple_ticket_comments(): void
    {
        $this->createComment($this->technician);
        $this->createComment($this->technician);

        $this->assertCount(
            2,
            $this->technician->ticketComments
        );
    }

    public function test_comment_is_public_by_default(): void
    {
        $comment = new TicketComment([
            'body' => 'Testing the default visibility.',
        ]);

        $comment->ticket()->associate($this->ticket);
        $comment->author()->associate($this->requester);
        $comment->save();

        $this->assertFalse(
            $comment->refresh()->is_internal
        );
    }

    public function test_internal_note_can_be_created(): void
    {
        $comment = $this->createComment(
            $this->technician,
            'Investigate possible DHCP configuration issue.',
            true
        );

        $this->assertTrue($comment->is_internal);
    }

    public function test_public_comments_exclude_internal_notes(): void
    {
        $publicComment = $this->createComment(
            $this->requester,
            'The connection is still unavailable.'
        );

        $internalNote = $this->createComment(
            $this->technician,
            'Check internal network configuration.',
            true
        );

        $comments = $this->ticket->publicComments;

        $this->assertCount(1, $comments);
        $this->assertTrue($comments->contains($publicComment));
        $this->assertFalse($comments->contains($internalNote));
    }
}
