<?php

namespace Tests\Feature;

use App\Models\InboxNotification;
use App\Models\User;
use App\Services\ApprovalInbox;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\DatabaseTestCase;

final class ApprovalInboxTest extends DatabaseTestCase
{
    private const INBOX = '/api/notifications';
    private const QUEUE = '/api/account-approvals';

    private User $admin;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->other = User::factory()->withRole('administrator')->create();
    }

    private function payload(): array
    {
        $password = Str::random(32);

        return [
            'name' => 'Applicant One',
            'email' => 'applicant@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    private function apply(): int
    {
        return $this->postJson('/api/auth/register', $this->payload())
            ->assertCreated()->assertJsonPath('approval_status', 'pending')->json('user.id');
    }

    private function asUser(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_every_approved_admin_receives_one_private_notification(): void
    {
        User::factory()->withRole('administrator')->create(['approval_status' => 'pending']);
        User::factory()->withRole('technician')->create();
        User::factory()->create();
        $id = $this->apply();
        $this->assertDatabaseCount('inbox_notifications', 2);

        foreach ([$this->admin, $this->other] as $admin) {
            $this->asUser($admin);
            $this->getJson(self::INBOX.'?filter=unread')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.event', 'account_pending')
                ->assertJsonPath('data.0.applicant_id', $id)
                ->assertJsonPath('data.0.ticket_id', null)
                ->assertJsonPath('data.0.message', 'A new requester account needs your approval.')
                ->assertJsonPath('meta.unread_count', 1)
                ->assertDontSee('Applicant One')->assertDontSee('applicant@example.test');
        }
    }

    public function test_invalid_and_duplicate_signups_do_not_generate_extra_alerts(): void
    {
        $this->postJson('/api/auth/register', [])->assertUnprocessable();
        $this->assertDatabaseCount('inbox_notifications', 0);
        $this->apply();
        $this->postJson('/api/auth/register', $this->payload())->assertUnprocessable();
        $this->assertDatabaseCount('inbox_notifications', 2);
    }

    public function test_receipts_are_personal_and_do_not_approve_the_account(): void
    {
        $id = $this->apply();
        $notification = InboxNotification::where('recipient_id', $this->admin->id)->firstOrFail();
        $url = self::INBOX.'/'.$notification->id.'/read';
        $this->asUser($this->other);
        $this->patchJson($url)->assertNotFound();
        $this->asUser($this->admin);
        $this->patchJson($url)->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson(self::INBOX.'?filter=read')->assertJsonCount(1, 'data');
        $this->asUser($this->other);
        $this->getJson(self::INBOX.'/unread-count')->assertJsonPath('unread_count', 1);
        $this->assertDatabaseHas('users', ['id' => $id, 'approval_status' => 'pending']);
    }

    public function test_non_admins_cannot_read_or_open_approval_alerts(): void
    {
        $id = $this->apply();
        $notification = InboxNotification::firstOrFail();
        foreach (['technician', 'requester'] as $role) {
            $this->asUser(User::factory()->withRole($role)->create());
            $this->getJson(self::INBOX)->assertJsonCount(0, 'data');
            $this->patchJson(self::INBOX.'/'.$notification->id.'/read')->assertNotFound();
            $this->getJson(self::QUEUE.'?applicant='.$id)->assertForbidden();
        }
    }

    public function test_review_link_finds_one_applicant_beyond_the_first_page(): void
    {
        User::factory()->count(16)->create(['approval_status' => 'pending']);
        $id = $this->apply();
        $this->asUser($this->admin);
        $this->getJson(self::QUEUE.'?applicant='.$id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson(self::QUEUE.'?applicant=0')->assertUnprocessable();
    }

    public function test_approval_clears_read_and_unread_alerts_for_every_admin(): void
    {
        $id = $this->apply();
        $this->asUser($this->admin);
        $this->patchJson(self::INBOX.'/read-all')->assertOk();
        $this->postJson(self::QUEUE.'/'.$id, ['decision' => 'approved'])->assertOk();
        foreach ([$this->admin, $this->other] as $admin) {
            $this->asUser($admin);
            $this->getJson(self::INBOX)->assertJsonCount(0, 'data')->assertJsonPath('meta.unread_count', 0);
            $this->getJson(self::QUEUE.'?applicant='.$id)->assertJsonCount(0, 'data');
        }
    }

    public function test_rejection_clears_only_the_matching_alert(): void
    {
        $id = $this->apply();
        $next = $this->postJson('/api/auth/register', ['email' => 'second@example.test'] + $this->payload())
            ->assertCreated()->json('user.id');
        $this->asUser($this->admin);
        $this->postJson(self::QUEUE.'/'.$id, ['decision' => 'rejected'])->assertOk();
        $this->asUser($this->other);
        $this->getJson(self::INBOX)->assertJsonCount(1, 'data')->assertJsonPath('data.0.applicant_id', $next);
    }

    public function test_inbox_failure_rolls_back_registration(): void
    {
        $inbox = $this->createMock(ApprovalInbox::class);
        $inbox->expects($this->once())->method('requested')->willThrowException(new RuntimeException('Inbox failed'));
        $this->instance(ApprovalInbox::class, $inbox);
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/auth/register', $this->payload());
            $this->fail('Expected a notification failure.');
        } catch (RuntimeException $error) {
            $this->assertSame('Inbox failed', $error->getMessage());
        }
        $this->assertDatabaseMissing('users', ['email' => 'applicant@example.test']);
        $this->assertDatabaseCount('inbox_notifications', 0);
    }
}
