<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\KnowledgeCategory;
use App\Models\Location;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\AuditLog;
use App\Services\ReportCsv;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class ReportingTest extends DatabaseTestCase
{
    private const LOG = '/api/activity-logs';
    private const REPORTS = '/api/reports/';

    private User $admin;
    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
    }

    public static function endpoints(): iterable
    {
        yield [self::LOG];
        yield [self::REPORTS.'activity/export'];
        foreach (['tickets', 'assets', 'maintenance'] as $name) {
            yield [self::REPORTS.$name];
            yield [self::REPORTS.$name.'/export'];
        }
    }

    #[DataProvider('endpoints')]
    public function test_only_administrators_can_access_reports(string $url): void
    {
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->tech, 'web')->getJson($url)->assertForbidden();
        Auth::forgetGuards();
        $this->actingAs(User::factory()->create(), 'web')->getJson($url)->assertForbidden();
        $this->assertDatabaseCount('audit_events', 0);
    }

    public static function invalidFilters(): iterable
    {
        yield ['activity-logs?from=2026-02-30'];
        yield ['activity-logs?from=2026-03-02&to=2026-03-01'];
        yield ['activity-logs?actor_id=0'];
        yield ['activity-logs?module=users'];
        yield ['activity-logs?event[]=login'];
        yield ['activity-logs?per_page=101'];
        yield ['activity-logs?page=0'];
        yield ['reports/tickets?status=assigned'];
        yield ['reports/tickets?priority=invalid'];
        yield ['reports/assets?status=open'];
        yield ['reports/maintenance?kind=unknown'];
        yield ['reports/maintenance?outcome=unknown'];
        yield ['reports/tickets/export?page=2'];
        yield ['reports/activity/export?fields=password'];
    }

    #[DataProvider('invalidFilters')]
    public function test_rejects_invalid_filters(string $url): void
    {
        $this->actingAs($this->admin, 'web')->getJson('/api/'.$url)->assertUnprocessable();
    }

    private function ticket(string $subject = 'Printer offline'): Ticket
    {
        return Ticket::forceCreate([
            'subject' => $subject, 'description' => 'Private description',
            'category_id' => TicketCategory::firstOrFail()->id,
            'requester_id' => User::factory()->create()->id,
            'assigned_to' => $this->tech->id,
        ]);
    }

    private function asset(): Asset
    {
        return Asset::forceCreate([
            'asset_tag' => 'IT-001', 'name' => 'Laptop', 'manufacturer' => 'Test',
            'model' => 'Model A', 'condition' => 'good', 'status' => 'maintenance',
            'category_id' => AssetCategory::firstOrFail()->id,
            'location_id' => Location::firstOrFail()->id,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_combines_existing_history_without_sensitive_content(): void
    {
        $ticket = $this->ticket();
        DB::table('ticket_activities')->insert([
            'ticket_id' => $ticket->id, 'actor_id' => $ticket->requester_id, 'event' => 'created',
        ]);
        DB::table('asset_activities')->insert([
            'asset_id' => $this->asset()->id, 'actor_id' => $this->admin->id,
            'event' => 'registered', 'changes' => json_encode(['private' => 'Private changes']),
        ]);
        foreach ([true, false] as $internal) {
            DB::table('ticket_comments')->insert([
                'user_id' => $this->tech->id, 'ticket_id' => $ticket->id, 'created_at' => now(),
                'is_internal' => $internal, 'body' => 'Private text',
            ]);
        }
        AuditLog::record($this->admin, 'auth', 'login', $this->admin->id);
        $this->actingAs($this->admin, 'web')->getJson(self::LOG)
            ->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('summary.counts.ticket', 3)
            ->assertJsonFragment(['event' => 'registered'])->assertJsonFragment(['event' => 'comment_added'])
            ->assertJsonFragment(['event' => 'note_added'])->assertDontSee('Private')
            ->assertDontSee($this->admin->email);
        $this->getJson(self::LOG.'?module=ticket&event=note_added&subject_id='.$ticket->id.'&actor_id='.$this->tech->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.actor_name', $this->tech->name);
    }

    public function test_date_boundaries_include_fractional_seconds_and_exclude_next_midnight(): void
    {
        foreach (['2026-05-31 23:59:59', '2026-06-01 00:00:00', '2026-06-01 23:59:59.999999', '2026-06-02 00:00:00'] as $date) {
            DB::table('audit_events')->insert(['module' => 'auth', 'event' => 'login_failed', 'created_at' => $date]);
        }
        $this->actingAs($this->admin, 'web')->getJson(self::LOG.'?from=2026-06-01&to=2026-06-01')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.actor_name', null);
    }

    public function test_page_counts_cover_all_matching_rows_and_ties_are_stable(): void
    {
        $this->freezeTime();
        $first = $this->ticket();
        $this->ticket();
        $this->actingAs($this->admin, 'web')->getJson(self::REPORTS.'tickets?priority=medium&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('summary.counts.open', 2)
            ->assertJsonPath('data.0.id', $first->id)->assertJsonMissingPath('data.0.description');
        $this->getJson(self::REPORTS.'tickets?priority=urgent')->assertJsonPath('meta.total', 0);
    }

    public function test_inventory_and_maintenance_reports(): void
    {
        $asset = $this->asset();
        DB::table('maintenance_records')->insert([
            'asset_id' => $asset->id, 'technician_id' => $this->tech->id, 'opened_by' => $this->admin->id,
            'kind' => 'repair', 'issue' => 'Private symptom', 'started_at' => now(),
        ]);
        $this->actingAs($this->admin, 'web')->getJson(self::REPORTS.'assets?status=maintenance')
            ->assertOk()->assertJsonPath('summary.counts.maintenance', 1)->assertJsonMissingPath('data.0.serial_number');
        $this->getJson(self::REPORTS.'maintenance?kind=repair&technician_id='.$this->tech->id)
            ->assertOk()->assertJsonPath('summary.counts.repair', 1)->assertDontSee('Private symptom');
        $this->getJson(self::REPORTS.'maintenance?kind=inspection')->assertJsonCount(0, 'data');
    }

    public function test_registration_and_session_events(): void
    {
        $secret = Str::random(32);
        $credentials = ['email' => 'audit@example.test', 'password' => $secret];
        $id = $this->postJson('/api/auth/register', $credentials + [
            'name' => 'Sample User', 'password_confirmation' => $secret,
        ])->assertCreated()->json('user.id');
        $this->actingAs($this->admin, 'web')
            ->postJson('/api/account-approvals/'.$id, ['decision' => 'approved'])->assertOk();
        Auth::forgetGuards();
        $this->postJson('/api/auth/login', $credentials)->assertOk();
        $this->postJson('/api/auth/logout')->assertOk();
        foreach (['registered', 'login', 'logout'] as $event) {
            $this->assertDatabaseHas('audit_events', ['actor_id' => $id, 'event' => $event]);
        }
    }

    public function test_failed_login_is_anonymous(): void
    {
        $this->postJson('/api/auth/login', ['email' => $this->admin->email, 'password' => Str::random(32)])
            ->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['event' => 'login_failed', 'actor_id' => null, 'subject_id' => null]);
    }

    public function test_knowledge_changes_are_logged_only_when_saved(): void
    {
        $id = $this->actingAs($this->admin, 'web')->postJson('/api/knowledge-base/articles', [
            'category_id' => KnowledgeCategory::firstOrFail()->id,
            'title' => 'External monitor setup', 'summary' => 'Choose the correct display input.',
            'body' => 'Connect the HDMI cable and select Extend.',
        ])->assertCreated()->json('data.id');
        $url = '/api/knowledge-base/articles/'.$id.'/status';
        $this->patchJson($url, ['status' => 'published', 'version' => 1])->assertOk();
        $this->patchJson($url, ['status' => 'archived', 'version' => 1])->assertConflict();
        $this->assertDatabaseHas('audit_events', ['module' => 'article', 'event' => 'published', 'subject_id' => $id]);
        $this->assertDatabaseMissing('audit_events', ['event' => 'archived']);
    }

    public function test_csv_uses_same_filters_and_escapes_formulas(): void
    {
        $this->ticket('=1+1');
        $this->ticket('Excluded')->forceFill(['priority' => 'high'])->save();
        $response = $this->actingAs($this->admin, 'web')->getJson(self::REPORTS.'tickets/export?priority=medium')
            ->assertOk()->assertDownload();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('Excluded', $csv);
        $this->assertStringNotContainsString('Private description', $csv);
        $this->assertDatabaseHas('audit_events', ['module' => 'report', 'event' => 'tickets_export_requested']);
    }

    public function test_other_exports_produce_csv_headers(): void
    {
        $this->actingAs($this->admin, 'web');
        foreach (['assets' => 'asset_tag', 'maintenance' => 'started_at', 'activity' => 'occurred_at'] as $name => $header) {
            $response = $this->getJson(self::REPORTS.$name.'/export')->assertOk()->assertDownload();
            $this->assertStringContainsString($header, $response->streamedContent());
        }
    }

    public function test_oversized_export_is_rejected_before_streaming(): void
    {
        $row = ['module' => 'auth', 'event' => 'login_failed', 'created_at' => now()];
        foreach (array_chunk(array_fill(0, ReportCsv::LIMIT + 1, $row), 500) as $batch) {
            DB::table('audit_events')->insert($batch);
        }
        $this->actingAs($this->admin, 'web')->getJson(self::REPORTS.'activity/export')
            ->assertUnprocessable()->assertJsonValidationErrors('filters');
        $this->assertDatabaseMissing('audit_events', ['module' => 'report']);
    }

    public function test_report_routes_are_read_only_and_allowlisted(): void
    {
        $this->actingAs($this->admin, 'web')->getJson(self::REPORTS.'users/export')->assertNotFound();
        $this->deleteJson(self::LOG)->assertStatus(405);
        $response = $this->getJson(self::LOG)->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_category_no_op_does_not_generate_a_second_event(): void
    {
        $url = '/api/knowledge-base/categories';
        $id = $this->actingAs($this->admin, 'web')->postJson($url, [
            'name' => 'Office displays', 'slug' => 'office-displays',
        ])->assertCreated()->json('data.id');
        $this->patchJson($url.'/'.$id, ['name' => 'Office displays', 'version' => 1])->assertOk();
        $this->assertDatabaseHas('audit_events', ['module' => 'knowledge_category', 'event' => 'created', 'subject_id' => $id]);
        $this->assertDatabaseMissing('audit_events', ['module' => 'knowledge_category', 'event' => 'updated']);
    }

    public function test_activity_export_excludes_its_own_request(): void
    {
        $response = $this->actingAs($this->admin, 'web')
            ->getJson(self::REPORTS.'activity/export?module=report')->assertOk();
        $this->assertStringNotContainsString('activity_export_requested', $response->streamedContent());
        $this->getJson(self::LOG.'?module=report')->assertJsonPath('data.0.event', 'activity_export_requested');
    }
}
