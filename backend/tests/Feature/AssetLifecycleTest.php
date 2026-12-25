<?php

namespace Tests\Feature;

use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Enums\MaintenanceOutcome;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetCategory;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AssetLifecycleTest extends DatabaseTestCase
{
    private User $admin;
    private User $tech;
    private User $other;
    private User $owner;
    private Asset $asset;
    private Location $office;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->other = User::factory()->withRole('technician')->create();
        $this->owner = User::factory()->create();
        $this->office = Location::where('code', 'HQ-F02')->firstOrFail();
        $this->asset = new Asset();
        $this->asset->forceFill([
            'asset_tag' => 'PRN-100',
            'name' => 'Office printer',
            'manufacturer' => 'Example',
            'model' => 'Laser',
            'category_id' => AssetCategory::where('slug', 'printer')->firstOrFail()->id,
            'location_id' => Location::where('code', 'HQ-STOCK')->firstOrFail()->id,
            'condition' => AssetCondition::Good,
            'created_by' => $this->admin->id,
        ])->save();
        $this->url = '/api/assets/'.$this->asset->id;
    }

    private function loginAs(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function snapshot(): array
    {
        return $this->getJson($this->url.'/lifecycle')->assertOk()->json('data');
    }

    private function intake(): array
    {
        return [
            'revision' => 0,
            'kind' => 'repair',
            'issue' => 'Paper pickup fails',
            'technician_id' => $this->tech->id,
            'cost' => '850.00',
        ];
    }

    private function start(): array
    {
        $this->loginAs($this->admin);

        return $this->postJson($this->url.'/maintenance', $this->intake())->assertCreated()->json('data');
    }

    private function recordUrl(array $state): string
    {
        return $this->url.'/maintenance/'.$state['maintenance_id'];
    }

    private function fixed(array $state): array
    {
        return [
            'revision' => $state['revision'],
            'outcome' => 'serviced',
            'condition' => 'fair',
            'work_performed' => 'Replaced rollers and tested print',
        ];
    }

    private function failedRepair(array $state): array
    {
        return [
            'revision' => $state['revision'],
            'outcome' => 'unrepairable',
            'retirement_reason' => 'No replacement parts',
            'work_performed' => 'Inspected damaged controller',
        ];
    }

    private function shared(): array
    {
        return ['revision' => 0, 'from_location_id' => $this->asset->location_id];
    }

    private function events(): array
    {
        return $this->asset->activities()->get()->map(fn ($row) => $row->event->value)->all();
    }

    public function test_guest_cannot_access_lifecycle(): void
    {
        $this->getJson('/api/maintenance')->assertUnauthorized();
        $this->getJson($this->url.'/lifecycle')->assertUnauthorized();
        $this->postJson($this->url.'/maintenance', $this->intake())->assertUnauthorized();
        $this->postJson($this->url.'/shared-deployments', $this->shared())->assertUnauthorized();
    }

    public function test_requester_cannot_access_work_orders(): void
    {
        $state = $this->start();
        $this->loginAs($this->owner);
        $this->getJson('/api/maintenance')->assertForbidden();
        $this->getJson($this->url.'/lifecycle')->assertForbidden();
        $this->patchJson($this->recordUrl($state), [])->assertForbidden();
        $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state))->assertForbidden();
    }

    public static function restrictedRoles(): array
    {
        return [['tech'], ['owner']];
    }

    #[DataProvider('restrictedRoles')]
    public function test_only_admins_manage_lifecycle(string $actor): void
    {
        $this->loginAs($this->{$actor});
        foreach (['maintenance', 'shared-deployments', 'shared-withdrawals', 'retirement'] as $path) {
            $this->postJson($this->url.'/'.$path, [])->assertForbidden();
        }
        $this->assertSame([], $this->events());
    }

    public static function kinds(): array
    {
        return [['repair'], ['inspection'], ['preventive']];
    }

    #[DataProvider('kinds')]
    public function test_admin_opens_supported_work_types(string $kind): void
    {
        $this->loginAs($this->admin);
        $this->postJson($this->url.'/maintenance', array_replace($this->intake(), ['kind' => $kind]))
            ->assertCreated()->assertJsonPath('data.status', 'maintenance');
        $state = $this->snapshot();
        $this->assertSame($kind, $state['maintenance']['kind']);
        $this->assertSame($this->admin->id, $state['maintenance']['opened_by']);
        $this->assertSame('850.00', $state['maintenance']['cost']);
        $this->assertSame(['maintenance_started'], $this->events());
    }

    public function test_intake_validates_fields_and_rejects_spoofed_actor(): void
    {
        $this->loginAs($this->admin);
        $this->postJson($this->url.'/maintenance', [
            'kind' => 'other', 'cost' => -10, 'opened_by' => $this->other->id,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'revision', 'technician_id', 'issue', 'cost', 'kind', 'opened_by',
        ]);
        $this->assertDatabaseCount('maintenance_records', 0);
    }

    public function test_non_technician_is_not_an_eligible_assignee(): void
    {
        $this->loginAs($this->admin);
        $this->postJson($this->url.'/maintenance', array_replace($this->intake(), [
            'technician_id' => $this->owner->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors('technician_id');
        $this->assertSame([], $this->events());
    }

    public function test_duplicate_maintenance_and_direct_retirement_are_blocked(): void
    {
        $state = $this->start();
        $this->postJson($this->url.'/maintenance', array_replace($this->intake(), [
            'revision' => $state['revision'],
        ]))->assertStatus(409);
        $this->postJson($this->url.'/retirement', [
            'revision' => $state['revision'], 'retirement_reason' => 'End of life',
        ])->assertStatus(409);
        $this->assertDatabaseCount('maintenance_records', 1);
    }

    public function test_other_technician_cannot_view_or_modify_work(): void
    {
        $state = $this->start();
        $this->loginAs($this->other);
        $this->getJson('/api/maintenance')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url.'/lifecycle')->assertForbidden();
        $this->patchJson($this->recordUrl($state), [])->assertForbidden();
        $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state))->assertForbidden();
    }

    public function test_technician_sees_only_operational_data(): void
    {
        $this->start();
        $this->loginAs($this->tech);
        $this->getJson('/api/maintenance?state=open&kind=repair')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.asset_tag', 'PRN-100')
            ->assertJsonMissingPath('data.0.cost')->assertJsonMissingPath('data.0.opened_by');
        $this->getJson($this->url.'/lifecycle')->assertOk()
            ->assertJsonMissingPath('data.maintenance.cost')->assertJsonMissingPath('data.retirement_reason');
    }

    public function test_technician_cannot_set_cost_reassign_or_retire(): void
    {
        $state = $this->start();
        $this->loginAs($this->tech);
        $this->patchJson($this->recordUrl($state), [
            'revision' => $state['revision'], 'cost' => null, 'technician_id' => $this->other->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cost', 'technician_id']);
        $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state) + ['cost' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('cost');
        $this->postJson($this->recordUrl($state).'/completion', $this->failedRepair($state))->assertForbidden();
        $this->assertSame('850.00', MaintenanceRecord::sole()->cost);
    }

    public function test_progress_is_audited_without_copying_work_text(): void
    {
        $state = $this->start();
        $this->loginAs($this->tech);
        $this->patchJson($this->recordUrl($state), [
            'revision' => $state['revision'], 'work_performed' => 'Inspected internal assemblies',
        ])->assertOk();
        $entry = $this->asset->activities->last();
        $this->assertSame($this->tech->id, $entry->actor_id);
        $this->assertSame(['work_performed'], $entry->changes['fields']);
        $this->assertStringNotContainsString('Inspected', json_encode($entry->changes));
        $this->assertSame('Inspected internal assemblies', $this->snapshot()['maintenance']['work_performed']);
    }

    public function test_admin_can_reassign_and_change_cost_without_exposing_it(): void
    {
        $state = $this->start();
        $this->patchJson($this->recordUrl($state), [
            'revision' => $state['revision'], 'technician_id' => $this->other->id, 'cost' => '1920.50',
        ])->assertOk();
        $this->assertSame('1920.50', $this->snapshot()['maintenance']['cost']);
        $this->loginAs($this->tech);
        $this->getJson($this->url.'/lifecycle')->assertForbidden();
        $this->getJson('/api/maintenance')->assertJsonPath('meta.total', 0);
        $this->loginAs($this->other);
        $this->getJson($this->url.'/lifecycle')->assertOk()->assertJsonMissingPath('data.maintenance.cost');
    }

    public function test_assigned_technician_can_finish_and_loses_service_access(): void
    {
        $state = $this->start();
        $this->loginAs($this->tech);
        $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state))
            ->assertOk()->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.condition', 'fair')->assertJsonPath('data.maintenance_id', null);
        $work = MaintenanceRecord::sole();
        $this->assertSame($this->tech->id, $work->completed_by);
        $this->assertSame(MaintenanceOutcome::Serviced, $work->outcome);
        $this->assertSame('850.00', $work->cost);
        $this->getJson('/api/maintenance?state=completed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url.'/lifecycle')->assertForbidden();
        $this->getJson($this->url)->assertForbidden();
    }

    public function test_record_id_and_revision_must_both_match(): void
    {
        $state = $this->start();
        $this->patchJson($this->recordUrl($state), ['revision' => 0, 'cost' => 10])->assertStatus(409);
        $wrong = $state['maintenance_id'] + 1;
        $this->postJson($this->url."/maintenance/{$wrong}/completion", $this->fixed($state))->assertStatus(409);
        $this->assertNull(MaintenanceRecord::sole()->completed_at);
    }

    public function test_completion_requires_work_and_a_serviceable_condition(): void
    {
        $state = $this->start();
        $this->postJson($this->recordUrl($state).'/completion', [
            'revision' => $state['revision'], 'outcome' => 'serviced', 'condition' => 'damaged',
        ])->assertUnprocessable()->assertJsonValidationErrors(['condition', 'work_performed']);
    }

    public function test_admin_can_complete_and_filter_history_but_not_edit_closed_work(): void
    {
        $state = $this->start();
        $result = $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state) + ['cost' => 0])
            ->assertOk()->json('data');
        $this->patchJson($this->recordUrl($state), ['revision' => $result['revision'], 'cost' => 5])
            ->assertStatus(409);
        $this->getJson('/api/maintenance?state=completed&per_page=1&asset_id='.$this->asset->id)
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.cost', '0.00');
        $this->getJson('/api/maintenance?state=open')->assertJsonPath('meta.total', 0);
    }

    public function test_bad_filters_are_rejected(): void
    {
        $this->loginAs($this->admin);
        $this->getJson('/api/maintenance?state=bad&kind=bad&per_page=51&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['state', 'kind', 'per_page', 'page']);
    }

    public function test_unrepairable_outcome_requires_reason_and_retires_atomically(): void
    {
        $state = $this->start();
        $path = $this->recordUrl($state).'/completion';
        $data = $this->failedRepair($state);
        unset($data['retirement_reason']);
        $this->postJson($path, $data)->assertUnprocessable()->assertJsonValidationErrors('retirement_reason');
        $this->postJson($path, $this->failedRepair($state))->assertOk()
            ->assertJsonPath('data.status', 'retired')->assertJsonPath('data.condition', 'unusable');
        $this->assertNotNull($this->asset->refresh()->retired_at);
        $this->assertNull($this->asset->openMaintenance);
        $this->assertSame('No replacement parts', $this->snapshot()['retirement_reason']);
        $this->assertSame(['maintenance_started', 'maintenance_completed', 'retired'], $this->events());
    }

    public function test_failed_retirement_log_rolls_back_completion(): void
    {
        $state = $this->start();
        AssetActivity::creating(static fn (AssetActivity $event) => $event->event->value === 'retired' ? false : null);
        $this->withoutExceptionHandling();
        try {
            $this->postJson($this->recordUrl($state).'/completion', $this->failedRepair($state));
            $this->fail('Expected the event write to fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Asset custody write was cancelled.', $error->getMessage());
        }
        $this->assertNull(MaintenanceRecord::sole()->completed_at);
        $this->assertSame(AssetStatus::Maintenance, $this->asset->refresh()->status);
        $this->assertSame(['maintenance_started'], $this->events());
    }

    public function test_direct_retirement_is_terminal_and_preserves_identity(): void
    {
        $this->loginAs($this->admin);
        $state = $this->postJson($this->url.'/retirement', ['revision' => 0, 'retirement_reason' => 'End of life'])
            ->assertOk()->assertJsonPath('data.status', 'retired')->json('data');
        $this->assertSame('PRN-100', $this->asset->refresh()->asset_tag);
        $this->postJson($this->url.'/maintenance', array_replace($this->intake(), [
            'revision' => $state['revision'],
        ]))->assertStatus(409);
        $this->assertSame(['retired'], $this->events());
    }

    public function test_shared_deployment_and_withdrawal_can_move_without_a_loan(): void
    {
        $this->loginAs($this->admin);
        $stock = $this->asset->location_id;
        $state = $this->postJson($this->url.'/shared-deployments', $this->shared() + [
            'to_location_id' => $this->office->id, 'reason' => 'Deploy shared printer',
        ])->assertOk()->assertJsonPath('data.status', 'shared')
            ->assertJsonPath('data.location_id', $this->office->id)->json('data');
        $this->postJson($this->url.'/shared-withdrawals', [
            'revision' => $state['revision'], 'from_location_id' => $this->office->id,
            'to_location_id' => $stock, 'reason' => 'Return to storage',
        ])->assertOk()->assertJsonPath('data.status', 'available')->assertJsonPath('data.location_id', $stock);
        $this->assertDatabaseCount('asset_assignments', 0);
        $this->assertDatabaseCount('asset_transfers', 2);
        $this->assertSame(['transferred', 'shared_deployed', 'shared_withdrawn', 'transferred'], $this->events());
    }

    public function test_shared_asset_cannot_retire_directly_or_redeploy(): void
    {
        $this->loginAs($this->admin);
        $state = $this->postJson($this->url.'/shared-deployments', $this->shared())->assertOk()->json('data');
        $this->postJson($this->url.'/retirement', ['revision' => $state['revision'], 'retirement_reason' => 'Old'])
            ->assertStatus(409);
        $this->postJson($this->url.'/shared-deployments', [
            'revision' => $state['revision'], 'from_location_id' => $state['location_id'],
        ])->assertStatus(409);
    }

    public function test_shared_maintenance_withdraws_device_and_returns_it_to_stock(): void
    {
        $this->loginAs($this->admin);
        $shared = $this->postJson($this->url.'/shared-deployments', $this->shared())->assertOk()->json('data');
        $state = $this->postJson($this->url.'/maintenance', array_replace($this->intake(), [
            'revision' => $shared['revision'],
        ]))->assertCreated()->json('data');
        $this->postJson($this->recordUrl($state).'/completion', $this->fixed($state))
            ->assertOk()->assertJsonPath('data.status', 'available');
        $this->assertSame(['shared_deployed', 'shared_withdrawn', 'maintenance_started', 'maintenance_completed'], $this->events());
    }

    public function test_inactive_destination_and_wrong_origin_do_not_create_moves(): void
    {
        $this->loginAs($this->admin);
        $this->office->update(['is_active' => false]);
        $this->postJson($this->url.'/shared-deployments', $this->shared() + [
            'to_location_id' => $this->office->id, 'reason' => 'Move printer',
        ])->assertUnprocessable();
        $this->postJson($this->url.'/shared-deployments', [
            'revision' => 0, 'from_location_id' => $this->office->id,
        ])->assertStatus(409);
        $this->assertDatabaseCount('asset_transfers', 0);
        $this->assertSame([], $this->events());
    }

    public function test_active_loan_blocks_actions_and_damaged_return_can_be_repaired(): void
    {
        $this->loginAs($this->admin);
        $loan = $this->postJson($this->url.'/assignments', $this->shared() + [
            'user_id' => $this->owner->id,
        ])->assertOk()->json('data');
        $revision = ['revision' => $loan['revision']];
        $this->postJson($this->url.'/maintenance', $revision + $this->intake())->assertStatus(409);
        $this->postJson($this->url.'/shared-deployments', $revision + $this->shared())->assertStatus(409);
        $this->postJson($this->url.'/retirement', $revision + ['retirement_reason' => 'Obsolete'])->assertStatus(409);

        $work = $this->postJson($this->url.'/returns', $revision + $this->shared() + [
            'assignment_id' => $loan['assignment']['id'], 'condition_in' => 'damaged',
            'issue' => 'Damaged on return', 'technician_id' => $this->tech->id,
        ])->assertOk()->json('data');
        $this->postJson($this->recordUrl($work).'/completion', $this->fixed($work))
            ->assertOk()->assertJsonPath('data.status', 'available');
        $this->assertDatabaseCount('maintenance_records', 1);
    }
}
