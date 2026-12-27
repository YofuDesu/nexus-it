<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\KnowledgeCategory;
use App\Models\Location;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class DashboardTest extends DatabaseTestCase
{
    private const SUMMARY = '/api/dashboard/summary';
    private const TRENDS = '/api/dashboard/trends';
    private const WORKLOAD = '/api/dashboard/workload';

    private User $owner;
    private User $tech;
    private User $admin;
    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->category = TicketCategory::query()->firstOrFail()->id;
        $this->travelTo(now()->setDate(2026, 3, 4)->setTime(12, 0));
    }

    private function loginAsUser(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_only_admins_see_pending_account_count(): void
    {
        User::factory()->create(['approval_status' => 'pending']);
        User::factory()->create(['approval_status' => 'rejected']);
        $this->loginAsUser($this->admin);
        $this->getJson(self::SUMMARY)->assertOk()->assertJsonPath('data.pending_approvals', 1);
        foreach ([$this->owner, $this->tech] as $user) {
            $this->loginAsUser($user);
            $this->getJson(self::SUMMARY)->assertOk()->assertJsonMissingPath('data.pending_approvals');
        }
    }

    private function ticket(array $fields = []): Ticket
    {
        $ticket = new Ticket();
        $ticket->forceFill($fields + [
            'requester_id' => $this->owner->id,
            'assigned_to' => $this->tech->id,
            'subject' => 'Printer offline',
            'description' => 'Private troubleshooting details',
            'category_id' => $this->category,
            'created_at' => now()->subHour(),
            'updated_at' => now(),
        ])->save();

        return $ticket;
    }

    private function asset(string $tag, string $status): Asset
    {
        $asset = new Asset();
        $asset->forceFill([
            'asset_tag' => $tag, 'name' => 'Test laptop', 'manufacturer' => 'Test',
            'model' => 'Model A', 'condition' => 'good', 'status' => $status,
            'category_id' => AssetCategory::firstOrFail()->id,
            'location_id' => Location::firstOrFail()->id,
            'created_by' => $this->admin->id,
        ])->save();

        return $asset;
    }

    private function repair(string $tag, User $tech): void
    {
        DB::table('maintenance_records')->insert([
            'asset_id' => $this->asset($tag, 'maintenance')->id,
            'technician_id' => $tech->id, 'opened_by' => $this->admin->id,
            'kind' => 'repair', 'issue' => 'Display failure', 'started_at' => now(),
        ]);
    }

    public static function endpoints(): array
    {
        return [[self::SUMMARY], [self::TRENDS], [self::WORKLOAD]];
    }

    #[DataProvider('endpoints')]
    public function test_guests_are_rejected(string $url): void
    {
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_empty_summary_contains_zero_counts(): void
    {
        $this->loginAsUser($this->admin);
        $this->getJson(self::SUMMARY)->assertOk()
            ->assertJsonPath('data.tickets.total', 0)
            ->assertJsonPath('data.tickets.statuses.in_progress', 0)
            ->assertJsonPath('data.tickets.priorities.urgent', 0)
            ->assertJsonPath('data.assets.statuses.retired', 0)
            ->assertJsonPath('data.unread_notifications', 0)
            ->assertJsonCount(0, 'data.recent_tickets');
    }

    public function test_requester_cannot_expand_scope_with_parameters(): void
    {
        $own = $this->ticket();
        $other = User::factory()->create();
        $this->ticket(['requester_id' => $other->id, 'subject' => 'Hidden subject', 'priority' => 'urgent']);
        $this->loginAsUser($this->owner);
        $this->getJson(self::SUMMARY.'?role=administrator&requester_id='.$other->id)
            ->assertOk()->assertJsonPath('data.tickets.total', 1)
            ->assertJsonPath('data.tickets.urgent_active', 0)
            ->assertJsonPath('data.tickets.top_categories.0.total', 1)
            ->assertJsonPath('data.recent_tickets.0.id', $own->id)
            ->assertJsonMissingPath('data.open_maintenance')
            ->assertJsonMissingPath('data.tickets.unassigned_active')
            ->assertDontSee('Hidden subject')->assertDontSee('Private troubleshooting details');
    }

    public function test_technician_only_sees_assigned_tickets(): void
    {
        $this->ticket();
        $this->ticket(['assigned_to' => null]);
        $this->ticket(['assigned_to' => User::factory()->withRole('technician')->create()->id]);
        $this->loginAsUser($this->tech);
        $this->getJson(self::SUMMARY)->assertOk()->assertJsonPath('data.tickets.total', 1)
            ->assertJsonMissingPath('data.tickets.unassigned_active');
        $this->getJson(self::TRENDS)->assertJsonPath('data.totals.created', 1);
    }

    public function test_reassignment_removes_ticket_from_old_dashboard(): void
    {
        $ticket = $this->ticket();
        $this->loginAsUser($this->tech);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.tickets.total', 1);
        $ticket->technician()->dissociate();
        $ticket->save();
        $this->getJson(self::SUMMARY)->assertJsonPath('data.tickets.total', 0);
        $this->getJson(self::TRENDS)->assertJsonPath('data.totals.created', 0);
    }

    public function test_backlog_counts_exclude_resolved_and_closed(): void
    {
        foreach (['open', 'pending', 'in_progress', 'resolved', 'closed'] as $status) {
            $this->ticket(['status' => $status, 'priority' => 'urgent', 'assigned_to' => null]);
        }
        $this->loginAsUser($this->admin);
        $this->getJson(self::SUMMARY)->assertOk()
            ->assertJsonPath('data.tickets.total', 5)
            ->assertJsonPath('data.tickets.active', 3)
            ->assertJsonPath('data.tickets.urgent_active', 3)
            ->assertJsonPath('data.tickets.unassigned_active', 3)
            ->assertJsonPath('data.tickets.priorities.urgent', 5)
            ->assertJsonPath('data.tickets.statuses.closed', 1);
    }

    public function test_recent_tickets_are_bounded_and_stable(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->ticket(['subject' => 'Incident '.$i]);
        }
        $this->loginAsUser($this->owner);
        $this->getJson(self::SUMMARY)->assertJsonCount(5, 'data.recent_tickets')
            ->assertJsonPath('data.recent_tickets.0.subject', 'Incident 6')
            ->assertJsonPath('data.recent_tickets.4.subject', 'Incident 2')
            ->assertJsonPath('data.tickets.total', 7);
    }

    public function test_requester_asset_scope_matches_inventory(): void
    {
        $this->asset('STOCK-01', 'available');
        $assigned = $this->asset('LAP-01', 'assigned');
        DB::table('asset_assignments')->insert([
            'asset_id' => $assigned->id, 'user_id' => $this->owner->id,
            'assigned_by' => $this->admin->id, 'condition_out' => 'good', 'assigned_at' => now(),
        ]);
        $this->loginAsUser($this->owner);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.assets.total', 1)
            ->assertJsonPath('data.assets.statuses.assigned', 1)
            ->assertJsonPath('data.assets.statuses.available', 0);
    }

    public function test_maintenance_scope_depends_on_role(): void
    {
        $this->repair('LAB-01', $this->tech);
        $this->repair('LAB-02', User::factory()->withRole('technician')->create());
        $this->loginAsUser($this->tech);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.open_maintenance', 1)
            ->assertJsonPath('data.assets.total', 1);
        $this->loginAsUser($this->admin);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.open_maintenance', 2)
            ->assertJsonPath('data.assets.total', 2);
    }

    public function test_inbox_count_is_personal_and_excludes_read_items(): void
    {
        $ticket = $this->ticket();
        $this->loginAsUser($this->tech);
        $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Please retry printing.'])->assertCreated();
        $this->getJson(self::SUMMARY)->assertJsonPath('data.unread_notifications', 0);
        $this->loginAsUser($this->owner);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.unread_notifications', 1);
        $this->patchJson('/api/notifications/read-all')->assertOk();
        $this->getJson(self::SUMMARY)->assertJsonPath('data.unread_notifications', 0);
    }

    public function test_published_count_excludes_drafts_and_archives(): void
    {
        foreach (['draft', 'published', 'archived'] as $state) {
            DB::table('knowledge_articles')->insert([
                'title' => 'Guide '.$state, 'summary' => 'Steps', 'body' => 'Restart the device.',
                'author_id' => $this->tech->id, 'updated_by' => $this->admin->id,
                'category_id' => KnowledgeCategory::firstOrFail()->id, 'status' => $state,
            ]);
        }
        $this->loginAsUser($this->tech);
        $this->getJson(self::SUMMARY)->assertJsonPath('data.published_articles', 1);
    }

    public function test_empty_trends_default_to_thirty_days(): void
    {
        $this->loginAsUser($this->admin);
        $this->getJson(self::TRENDS)->assertOk()->assertJsonCount(30, 'data.daily')
            ->assertJsonPath('data.average_resolution_minutes', null)
            ->assertJsonPath('data.resolution_samples', 0)
            ->assertJsonPath('data.daily.0.created', 0);
    }

    public function test_seven_day_window_includes_midnight_and_excludes_future(): void
    {
        $start = now()->startOfDay()->subDays(6);
        foreach ([$start->copy()->subSecond(), $start, now(), now()->addSecond()] as $date) {
            $this->ticket(['created_at' => $date]);
        }
        $this->loginAsUser($this->admin);
        $this->getJson(self::TRENDS.'?days=7')->assertOk()->assertJsonCount(7, 'data.daily')
            ->assertJsonPath('data.from', '2026-02-26')
            ->assertJsonPath('data.daily.0.created', 1)
            ->assertJsonPath('data.daily.3.created', 0)
            ->assertJsonPath('data.daily.6.date', '2026-03-04')
            ->assertJsonPath('data.daily.6.created', 1)
            ->assertJsonPath('data.totals.created', 2);
    }

    public function test_ninety_day_range(): void
    {
        $this->loginAsUser($this->owner);
        $this->getJson(self::TRENDS.'?days=90')->assertJsonCount(90, 'data.daily');
    }

    public function test_events_use_their_own_dates(): void
    {
        $this->ticket(['created_at' => now()->subDays(20), 'resolved_at' => now()->subDay(),
            'closed_at' => now(), 'status' => 'closed']);
        $this->loginAsUser($this->admin);
        $this->getJson(self::TRENDS.'?days=7')->assertJsonPath('data.totals.created', 0)
            ->assertJsonPath('data.daily.5.resolved', 1)->assertJsonPath('data.daily.6.closed', 1)
            ->assertJsonPath('data.resolution_samples', 1);
    }

    public function test_mean_resolution_uses_visible_resolutions_only(): void
    {
        foreach ([30, 91] as $minutes) {
            $this->ticket(['status' => 'resolved', 'created_at' => now()->subMinutes($minutes), 'resolved_at' => now()]);
        }
        $this->ticket(['requester_id' => User::factory()->create()->id, 'status' => 'resolved', 'resolved_at' => now()]);
        $this->ticket(['status' => 'in_progress', 'resolved_at' => null]);
        $this->loginAsUser($this->owner);
        $this->getJson(self::TRENDS)->assertJsonPath('data.average_resolution_minutes', 60.5)
            ->assertJsonPath('data.totals.created', 3)->assertJsonPath('data.totals.resolved', 2);
    }

    public function test_invalid_duration_is_excluded_from_mean(): void
    {
        $this->ticket(['resolved_at' => now()->subDays(3), 'status' => 'resolved']);
        $this->loginAsUser($this->admin);
        $this->getJson(self::TRENDS)->assertJsonPath('data.resolution_samples', 0)
            ->assertJsonPath('data.average_resolution_minutes', null);
    }

    public static function invalidWindows(): array
    {
        return [['0'], ['8'], ['9999'], ['week'], ['7.5']];
    }

    #[DataProvider('invalidWindows')]
    public function test_invalid_window_is_rejected(string $days): void
    {
        $this->loginAsUser($this->admin);
        $this->getJson(self::TRENDS.'?days='.$days)->assertUnprocessable()->assertJsonValidationErrors('days');
    }

    public function test_requester_cannot_view_workload(): void
    {
        $this->loginAsUser($this->owner);
        $this->getJson(self::WORKLOAD)->assertForbidden();
    }

    public function test_technician_cannot_view_team_workload(): void
    {
        $this->loginAsUser($this->tech);
        $this->getJson(self::WORKLOAD.'?role=administrator')->assertForbidden();
    }

    public function test_workload_includes_idle_technicians_and_no_private_fields(): void
    {
        $this->loginAsUser($this->admin);
        $this->getJson(self::WORKLOAD)->assertOk()->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.technicians.0.active_tickets', 0)
            ->assertJsonPath('data.technicians.0.open_maintenance', 0)
            ->assertJsonMissingPath('data.technicians.0.email')->assertDontSee($this->tech->email);
    }

    public function test_workload_does_not_multiply_tickets_by_repairs(): void
    {
        $this->ticket(['priority' => 'urgent']);
        $this->ticket(['status' => 'pending']);
        $this->ticket(['status' => 'resolved']);
        $this->ticket(['assigned_to' => null]);
        $this->repair('REP-01', $this->tech);
        $this->repair('REP-02', $this->tech);
        $this->loginAsUser($this->admin);
        $this->getJson(self::WORKLOAD)->assertJsonPath('data.technicians.0.active_tickets', 2)
            ->assertJsonPath('data.technicians.0.urgent_active', 1)
            ->assertJsonPath('data.technicians.0.open_maintenance', 2);
    }

    public function test_workload_is_ordered_and_paginated(): void
    {
        $busy = User::factory()->withRole('technician')->create();
        $this->ticket(['assigned_to' => $busy->id]);
        $this->loginAsUser($this->admin);
        $this->getJson(self::WORKLOAD.'?per_page=1')->assertJsonPath('data.technicians.0.id', $busy->id)
            ->assertJsonPath('data.meta.last_page', 2);
        $this->getJson(self::WORKLOAD.'?per_page=1&page=2')->assertJsonPath('data.technicians.0.id', $this->tech->id);
    }

    public function test_invalid_workload_pagination(): void
    {
        $this->loginAsUser($this->admin);
        $this->getJson(self::WORKLOAD.'?page=0&per_page=51')->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'per_page']);
    }
}
