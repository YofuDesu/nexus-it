<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\InboxNotification;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketInbox;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TicketCategorySeeder;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Tests\DatabaseTestCase;

class InboxTest extends DatabaseTestCase
{
    private const URL = '/api/notifications';

    private User $owner;
    private User $tech;
    private User $admin;
    private Ticket $ticket;
    private array $fields;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(TicketCategorySeeder::class);
        $this->owner = User::factory()->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->fields = [
            'subject' => 'Printer offline in the main office',
            'description' => 'The printer is connected but does not accept any print jobs.',
            'category_id' => TicketCategory::query()->where('slug', 'hardware')->firstOrFail()->id,
        ];
        $this->ticket = new Ticket($this->fields);
        $this->ticket->requester()->associate($this->owner);
        $this->ticket->technician()->associate($this->tech);
        $this->ticket->save();
    }

    private function loginAsUser(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function url(string $action): string
    {
        return "/api/tickets/{$this->ticket->id}/{$action}";
    }

    private function postMessage(User $user, string $action = 'comments'): void
    {
        $this->loginAsUser($user);
        $this->postJson($this->url($action), ['body' => 'Private test string 98765'])->assertCreated();
    }

    private function assign(?User $user): void
    {
        $this->loginAsUser($this->admin);
        $this->patchJson($this->url('assignment'), ['assigned_to' => $user?->id])->assertOk();
    }

    private function items(User $user)
    {
        return InboxNotification::query()->visibleTo($user)->orderBy('id')->get();
    }

    private function expectEvents(User $user, array $events): void
    {
        $this->assertSame($events, $this->items($user)->map(fn ($item) => $item->event->value)->all());
    }

    public function test_guests_cannot_access_inbox(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/unread-count')->assertUnauthorized();
        $this->patchJson(self::URL.'/1/read')->assertUnauthorized();
        $this->patchJson(self::URL.'/read-all')->assertUnauthorized();
    }

    public function test_empty_inbox(): void
    {
        $this->loginAsUser($this->owner);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread_count', 0);
        $this->patchJson(self::URL.'/read-all')->assertExactJson(['updated' => 0, 'unread_count' => 0]);
    }

    public function test_new_ticket_alerts_all_administrators(): void
    {
        $other = User::factory()->withRole('administrator')->create();
        $this->loginAsUser($this->owner);
        $id = $this->postJson('/api/tickets', $this->fields)->assertCreated()->json('ticket.id');
        $this->expectEvents($this->admin, ['ticket_created']);
        $this->expectEvents($other, ['ticket_created']);
        $this->assertSame($id, $this->items($other)->first()->ticket_id);
        $this->assertDatabaseCount('inbox_notifications', 2);
    }

    public function test_assignment_only_alerts_new_technician(): void
    {
        $new = User::factory()->withRole('technician')->create();
        $this->assign($new);
        $this->expectEvents($new, ['ticket_assigned']);
        $this->assertDatabaseCount('inbox_notifications', 1);
    }

    public function test_no_op_changes_are_silent(): void
    {
        $this->assign($this->tech);
        $this->patchJson($this->url('priority'), ['priority' => 'medium'])->assertOk();
        $this->assertDatabaseCount('inbox_notifications', 0);
    }

    public function test_priority_alerts_owner_and_assignee(): void
    {
        $this->loginAsUser($this->admin);
        $this->patchJson($this->url('priority'), ['priority' => 'high'])->assertOk();
        $this->expectEvents($this->owner, ['priority_changed']);
        $this->expectEvents($this->tech, ['priority_changed']);
        $this->assertSame('high', $this->items($this->owner)->first()->value);
        $this->expectEvents($this->admin, []);
    }

    public function test_progress_alerts_owner_only(): void
    {
        $this->loginAsUser($this->tech);
        $this->patchJson($this->url('status'), ['status' => 'in_progress'])->assertOk();
        $this->expectEvents($this->owner, ['status_changed']);
        $this->assertDatabaseCount('inbox_notifications', 1);
    }

    public function test_resolution_alerts_admin_for_review_and_owner(): void
    {
        $this->ticket->status = TicketStatus::InProgress;
        $this->ticket->save();
        $this->loginAsUser($this->tech);
        $this->patchJson($this->url('status'), ['status' => 'resolved'])->assertOk();
        $this->expectEvents($this->admin, ['status_changed']);
        $this->expectEvents($this->owner, ['status_changed']);
        $this->expectEvents($this->tech, []);
    }

    public function test_closure_alerts_assignee_and_owner(): void
    {
        $this->ticket->status = TicketStatus::Resolved;
        $this->ticket->resolved_at = now();
        $this->ticket->save();
        $this->loginAsUser($this->admin);
        $this->patchJson($this->url('status'), ['status' => 'closed'])->assertOk();
        $this->expectEvents($this->owner, ['status_changed']);
        $this->expectEvents($this->tech, ['status_changed']);
    }

    public function test_comment_notifies_assigned_technician_without_echo(): void
    {
        $this->postMessage($this->owner);
        $this->expectEvents($this->tech, ['public_comment']);
        $this->assertDatabaseCount('inbox_notifications', 1);
    }

    public function test_unassigned_comment_goes_to_triage(): void
    {
        $this->assign(null);
        $this->postMessage($this->owner);
        $this->expectEvents($this->admin, ['public_comment']);
        $this->assertDatabaseCount('inbox_notifications', 1);
    }

    public function test_public_reply_has_minimal_payload(): void
    {
        $this->postMessage($this->tech);
        $this->loginAsUser($this->owner);
        $response = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.event', 'public_comment')
            ->assertJsonPath('data.0.ticket_id', $this->ticket->id)
            ->assertJsonPath('data.0.read_at', null)
            ->assertDontSee('Private test string');
        $this->assertEqualsCanonicalizing(
            ['id', 'ticket_id', 'event', 'message', 'created_at', 'read_at'],
            array_keys($response->json('data.0'))
        );
    }

    public function test_admin_note_is_private(): void
    {
        $this->postMessage($this->admin, 'notes');
        $this->expectEvents($this->tech, ['internal_note']);
        $this->assertDatabaseCount('inbox_notifications', 1);
        $this->loginAsUser($this->owner);
        $this->getJson(self::URL)->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'/unread-count')->assertJsonPath('unread_count', 0);
    }

    public function test_technician_note_alerts_admin_without_body(): void
    {
        $this->postMessage($this->tech, 'notes');
        $this->loginAsUser($this->admin);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.event', 'internal_note')
            ->assertDontSee('Private test string');
        $this->assertDatabaseCount('inbox_notifications', 1);
    }

    public function test_another_user_cannot_read_or_change_recipient(): void
    {
        $this->postMessage($this->tech);
        $id = $this->items($this->owner)->first()->id;
        $this->loginAsUser($this->admin);
        $this->getJson(self::URL.'?recipient_id='.$this->owner->id)->assertJsonCount(0, 'data');
        $this->patchJson(self::URL."/{$id}/read")->assertNotFound();
        $this->patchJson(self::URL.'/read-all', ['recipient_id' => $this->owner->id])->assertJsonPath('updated', 0);
        $this->assertNull($this->items($this->owner)->first()->read_at);
    }

    public function test_reassignment_revokes_old_notes_even_after_return(): void
    {
        $this->postMessage($this->admin, 'notes');
        $id = $this->items($this->tech)->first()->id;
        $this->assign(User::factory()->withRole('technician')->create());
        $this->loginAsUser($this->tech);
        $this->getJson(self::URL)->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'/unread-count')->assertJsonPath('unread_count', 0);
        $this->patchJson(self::URL."/{$id}/read")->assertNotFound();
        $this->patchJson(self::URL.'/read-all')->assertJsonPath('updated', 0);
        $this->assign($this->tech);
        $this->expectEvents($this->tech, ['ticket_assigned']);
    }

    public function test_live_assignment_is_checked_even_without_a_logged_event(): void
    {
        $this->postMessage($this->owner);
        $this->ticket->technician()->dissociate();
        $this->ticket->save();
        $this->expectEvents($this->tech, []);
    }

    public function test_role_change_hides_old_staff_alerts(): void
    {
        $this->postMessage($this->admin, 'notes');
        $this->tech->role()->associate($this->owner->role);
        $this->tech->save();
        $this->expectEvents($this->tech->fresh(), []);
    }

    public function test_single_read_is_idempotent(): void
    {
        $this->postMessage($this->tech);
        $item = $this->items($this->owner)->first();
        $this->loginAsUser($this->owner);
        $url = self::URL."/{$item->id}/read";
        $this->patchJson($url)->assertOk()->assertExactJson(['updated' => 1, 'unread_count' => 0]);
        $first = $item->refresh()->read_at;
        $this->travel(1)->minute();
        $this->patchJson($url)->assertOk()->assertJsonPath('updated', 0);
        $this->assertTrue($first->equalTo($item->refresh()->read_at));
    }

    public function test_mark_all_only_affects_current_user(): void
    {
        $this->postMessage($this->admin);
        $this->postMessage($this->admin);
        $this->loginAsUser($this->owner);
        $this->getJson(self::URL.'/unread-count')->assertExactJson(['unread_count' => 2]);
        $this->patchJson(self::URL.'/read-all')->assertExactJson(['updated' => 2, 'unread_count' => 0]);
        $this->patchJson(self::URL.'/read-all')->assertJsonPath('updated', 0);
        $this->loginAsUser($this->tech);
        $this->getJson(self::URL.'/unread-count')->assertJsonPath('unread_count', 2);
    }

    public function test_read_filters_keep_global_unread_count(): void
    {
        $this->postMessage($this->tech);
        $this->postMessage($this->tech);
        $id = $this->items($this->owner)->first()->id;
        $this->loginAsUser($this->owner);
        $this->patchJson(self::URL."/{$id}/read")->assertOk();
        $this->getJson(self::URL.'?filter=read')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.unread_count', 1);
        $this->getJson(self::URL.'?filter=unread')->assertJsonCount(1, 'data')->assertJsonPath('data.0.read_at', null);
    }

    public function test_newest_first_with_pagination(): void
    {
        $this->postMessage($this->owner);
        $this->postMessage($this->owner);
        $items = $this->items($this->tech);
        $this->loginAsUser($this->tech);
        $this->getJson(self::URL.'?per_page=1')->assertJsonPath('data.0.id', $items->last()->id)
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::URL.'?page=2&per_page=1')->assertJsonPath('data.0.id', $items->first()->id);
    }

    public function test_invalid_filters_fail_validation(): void
    {
        $this->loginAsUser($this->tech);
        $this->getJson(self::URL.'?filter=unknown&page=0&per_page=51')
            ->assertUnprocessable()->assertJsonValidationErrors(['filter', 'page', 'per_page']);
    }

    public function test_missing_notification_is_hidden(): void
    {
        $this->loginAsUser($this->owner);
        $this->patchJson(self::URL.'/123/read')->assertNotFound();
        $this->patchJson(self::URL.'/invalid/read')->assertNotFound();
    }

    public function test_rejected_operations_never_notify(): void
    {
        $this->loginAsUser($this->owner);
        $this->postJson($this->url('notes'), ['body' => 'Invalid'])->assertForbidden();
        $this->postJson($this->url('comments'), ['body' => ''])->assertUnprocessable();
        $this->patchJson($this->url('priority'), ['priority' => 'high'])->assertForbidden();
        $this->assertDatabaseCount('inbox_notifications', 0);
    }

    public function test_notification_failure_rolls_back_priority_and_history(): void
    {
        $this->loginAsUser($this->admin);
        $inbox = $this->createMock(TicketInbox::class);
        $inbox->expects($this->once())->method('activity')->willThrowException(new RuntimeException('Inbox failed'));
        $this->instance(TicketInbox::class, $inbox);
        $this->withoutExceptionHandling();
        try {
            $this->patchJson($this->url('priority'), ['priority' => 'high']);
            $this->fail('Expected inbox failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Inbox failed', $e->getMessage());
        }
        $this->assertSame('medium', $this->ticket->refresh()->priority->value);
        $this->assertDatabaseCount('ticket_activities', 0);
        $this->assertDatabaseCount('inbox_notifications', 0);
    }

    public function test_notification_failure_rolls_back_comment(): void
    {
        $this->loginAsUser($this->tech);
        $inbox = $this->createMock(TicketInbox::class);
        $inbox->expects($this->once())->method('comment')->willThrowException(new RuntimeException('Inbox failed'));
        $this->instance(TicketInbox::class, $inbox);
        $this->withoutExceptionHandling();
        try {
            $this->postJson($this->url('comments'), ['body' => 'A public reply']);
            $this->fail('Expected inbox failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Inbox failed', $e->getMessage());
        }
        $this->assertDatabaseCount('ticket_comments', 0);
        $this->assertDatabaseCount('inbox_notifications', 0);
    }
}
