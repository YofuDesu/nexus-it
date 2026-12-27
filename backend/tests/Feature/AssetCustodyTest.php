<?php

namespace Tests\Feature;

use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AssetCustodyTest extends DatabaseTestCase
{
    private Asset $asset;
    private User $admin;
    private User $owner;
    private User $other;
    private User $tech;
    private Location $office;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        $this->office = Location::where('code', 'HQ-F02')->firstOrFail();
        $this->asset = new Asset();
        $this->asset->forceFill([
            'asset_tag' => 'LAP-0042',
            'category_id' => AssetCategory::where('slug', 'laptop')->firstOrFail()->id,
            'location_id' => Location::where('code', 'HQ-STOCK')->firstOrFail()->id,
            'name' => 'Training laptop',
            'manufacturer' => 'Example',
            'model' => 'Notebook',
            'condition' => AssetCondition::Good,
            'created_by' => $this->admin->id,
        ])->save();
        $this->url = '/api/assets/'.$this->asset->id;
    }

    private function state(): array
    {
        return $this->getJson($this->url.'/custody')->assertOk()->json('data');
    }

    private function context(array $state): array
    {
        return [
            'revision' => $state['revision'],
            'from_location_id' => $state['location_id'],
        ];
    }

    private function issue(): array
    {
        $this->actingAs($this->admin, 'web');

        return $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => $this->owner->id,
        ])->assertOk()->json('data');
    }

    private function receipt(array $state, string $condition = 'good'): array
    {
        return $this->context($state) + [
            'assignment_id' => $state['assignment']['id'],
            'condition_in' => $condition,
        ];
    }

    private function move(): array
    {
        return ['to_location_id' => $this->office->id, 'reason' => 'Deploy to office'];
    }

    private function expectEvents(array $events): void
    {
        $rows = $this->asset->activities()->get();
        $this->assertSame($events, $rows->map(fn ($row) => $row->event->value)->all());
        foreach ($rows as $row) {
            $this->assertSame($this->admin->id, $row->actor_id);
        }
    }

    public static function deniedActors(): array
    {
        return [['guest', 401], ['owner', 403], ['tech', 403]];
    }

    #[DataProvider('deniedActors')]
    public function test_custody_endpoints_are_admin_only(string $actor, int $code): void
    {
        if ($actor !== 'guest') {
            $this->actingAs($this->{$actor}, 'web');
        }

        foreach (['custody', 'recipients'] as $path) {
            $this->getJson($this->url.'/'.$path)->assertStatus($code);
        }
        foreach (['assignments', 'returns', 'handovers', 'transfers'] as $path) {
            $this->postJson($this->url.'/'.$path, [])->assertStatus($code);
        }
        $this->assertDatabaseCount('asset_activities', 0);
    }

    public function test_unapproved_accounts_cannot_receive_equipment(): void
    {
        $this->actingAs($this->admin, 'web');
        foreach (['pending', 'rejected'] as $status) {
            $person = User::factory()->create(['approval_status' => $status]);
            $this->getJson($this->url.'/recipients')->assertOk()->assertJsonMissing(['id' => $person->id]);
            $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
                'user_id' => $person->id,
            ])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }
    }

    public function test_recipient_lookup_filters_without_account_secrets(): void
    {
        $this->actingAs($this->admin, 'web')->getJson($this->url.'/recipients?role=technician')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->tech->id)
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.password');
    }

    public function test_issue_records_condition_due_date_and_issuer(): void
    {
        $this->actingAs($this->admin, 'web');
        $due = now('Asia/Manila')->addWeek()->toDateString();
        $state = $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => $this->owner->id, 'due_on' => $due,
        ])->assertOk()->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assignment.due_on', $due)->json('data');
        $this->assertSame($this->owner->id, $state['assignment']['user_id']);
        $this->assertSame($this->admin->id, $this->asset->currentAssignment->assigned_by);
        $this->assertSame(AssetCondition::Good, $this->asset->currentAssignment->condition_out);
        $this->assertSame($state['revision'], $this->state()['revision']);
        $this->expectEvents(['assigned']);
    }

    public function test_user_of_any_existing_role_can_receive_equipment(): void
    {
        $this->actingAs($this->admin, 'web');
        foreach ([$this->admin, $this->tech] as $recipient) {
            $state = $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
                'user_id' => $recipient->id,
            ])->assertOk()->assertJsonPath('data.assignment.user_id', $recipient->id)->json('data');
            $this->postJson($this->url.'/returns', $this->receipt($state))->assertOk();
        }
    }

    public function test_duplicate_issue_is_rejected_with_fresh_or_stale_revision(): void
    {
        $state = $this->issue();
        foreach ([0, $state['revision']] as $revision) {
            $this->postJson($this->url.'/assignments', [
                'revision' => $revision, 'from_location_id' => $state['location_id'], 'user_id' => $this->other->id,
            ])->assertStatus(409);
        }
        $this->assertDatabaseCount('asset_assignments', 1);
        $this->expectEvents(['assigned']);
    }

    public function test_forged_fields_missing_revision_and_past_due_date_are_rejected(): void
    {
        $this->actingAs($this->admin, 'web')->postJson($this->url.'/assignments', [
            'user_id' => $this->owner->id,
            'assigned_by' => $this->other->id,
            'status' => 'available',
        ])->assertUnprocessable()->assertJsonValidationErrors(['assigned_by', 'status', 'revision', 'from_location_id']);

        $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => $this->owner->id, 'due_on' => '2000-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('due_on');
        $this->assertDatabaseCount('asset_assignments', 0);
    }

    public function test_unknown_recipient_cannot_receive_an_asset(): void
    {
        $this->actingAs($this->admin, 'web');
        $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => User::max('id') + 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->expectEvents([]);
    }

    public function test_return_preserves_history_and_ends_access(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/returns', $this->receipt($state, 'fair'))
            ->assertOk()->assertJsonPath('data.assignment', null)
            ->assertJsonPath('data.condition', 'fair')->assertJsonPath('data.status', 'available');
        $loan = $this->asset->assignments()->sole();
        $this->assertSame($this->admin->id, $loan->received_by);
        $this->assertNotNull($loan->returned_at);
        $this->expectEvents(['assigned', 'returned']);
        Auth::forgetGuards();
        $this->actingAs($this->owner, 'web')->getJson($this->url)->assertForbidden();
    }

    public static function repairConditions(): array
    {
        return [['damaged'], ['unusable']];
    }

    #[DataProvider('repairConditions')]
    public function test_damaged_return_opens_repair_and_blocks_reissue(string $condition): void
    {
        $state = $this->issue();
        $data = $this->receipt($state, $condition);
        $this->postJson($this->url.'/returns', $data)->assertUnprocessable()
            ->assertJsonValidationErrors(['issue', 'technician_id']);
        $this->postJson($this->url.'/returns', $data + [
            'technician_id' => $this->tech->id, 'issue' => 'No display',
        ])->assertOk()->assertJsonPath('data.status', 'maintenance')->assertJsonPath('data.assignment', null);
        $repair = $this->asset->openMaintenance;
        $this->assertSame($this->tech->id, $repair->technician_id);
        $this->assertSame($repair->id, $this->state()['maintenance_id']);
        $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => $this->owner->id,
        ])->assertStatus(409);
        $this->expectEvents(['assigned', 'returned', 'maintenance_started']);
    }

    public function test_invalid_technician_rolls_back_receipt(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/returns', $this->receipt($state, 'damaged') + [
            'technician_id' => $this->owner->id, 'issue' => 'Broken cable',
        ])->assertUnprocessable()->assertJsonValidationErrors('technician_id');
        $this->assertSame($state, $this->state());
        $this->assertDatabaseCount('maintenance_records', 0);
        $this->expectEvents(['assigned']);
    }

    public function test_handover_and_move_have_no_gap_and_switch_access(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/handovers', $this->receipt($state, 'fair') + $this->move() + [
            'user_id' => $this->other->id,
        ])->assertOk()->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.location_id', $this->office->id)
            ->assertJsonPath('data.assignment.user_id', $this->other->id);
        [$first, $second] = $this->asset->assignments()->orderBy('id')->get()->all();
        $this->assertTrue($first->returned_at->equalTo($second->assigned_at));
        $this->assertSame(AssetCondition::Fair, $second->condition_out);
        $this->assertFalse($this->owner->can('view', $this->asset));
        $this->assertTrue($this->other->can('view', $this->asset));
        $this->expectEvents(['assigned', 'returned', 'assigned', 'transferred']);
    }

    public function test_same_person_handover_rolls_back(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/handovers', $this->receipt($state) + [
            'user_id' => $this->owner->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertSame($state, $this->state());
        $this->expectEvents(['assigned']);
    }

    public function test_handover_rejects_damaged_equipment(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/handovers', $this->receipt($state, 'damaged') + [
            'user_id' => $this->other->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('condition_in');
        $this->assertSame($state, $this->state());
    }

    public function test_fresh_revision_cannot_return_a_previous_assignment(): void
    {
        $state = $this->issue();
        $this->postJson($this->url.'/handovers', $this->receipt($state) + [
            'user_id' => $this->other->id,
        ])->assertOk();
        $state['revision'] = $this->state()['revision'];
        $this->postJson($this->url.'/returns', $this->receipt($state))->assertStatus(409);
        $this->assertSame($this->other->id, $this->asset->currentAssignment->user_id);
    }

    public function test_transfer_keeps_the_loan_and_records_both_locations(): void
    {
        $state = $this->issue();
        $body = $this->context($state) + $this->move();
        $this->postJson($this->url.'/transfers', $body)->assertOk()
            ->assertJsonPath('data.assignment.id', $state['assignment']['id'])
            ->assertJsonPath('data.location_id', $this->office->id);
        $move = AssetTransfer::sole();
        $this->assertSame($state['location_id'], $move->from_location_id);
        $this->assertSame($this->admin->id, $move->transferred_by);
        $this->postJson($this->url.'/transfers', $body)->assertStatus(409);
        $this->expectEvents(['assigned', 'transferred']);
    }

    public function test_wrong_source_and_inactive_or_identical_destination_are_rejected(): void
    {
        $this->actingAs($this->admin, 'web');
        $data = $this->context($this->state()) + $this->move();
        $this->postJson($this->url.'/transfers', array_replace($data, ['from_location_id' => $this->office->id]))
            ->assertStatus(409);
        $this->postJson($this->url.'/transfers', array_replace($data, ['to_location_id' => $this->asset->location_id]))
            ->assertUnprocessable();
        $this->office->update(['is_active' => false]);
        $this->postJson($this->url.'/transfers', $data)->assertUnprocessable();
        $this->assertDatabaseCount('asset_transfers', 0);
    }

    public function test_shared_device_may_move_but_cannot_be_issued_directly(): void
    {
        $this->asset->status = AssetStatus::Shared;
        $this->asset->save();
        $this->actingAs($this->admin, 'web');
        $this->postJson($this->url.'/transfers', $this->context($this->state()) + $this->move())
            ->assertOk()->assertJsonPath('data.status', 'shared');
        $this->postJson($this->url.'/assignments', $this->context($this->state()) + [
            'user_id' => $this->owner->id,
        ])->assertStatus(409);
    }

    public function test_retired_devices_cannot_move_or_be_assigned(): void
    {
        $this->asset->status = AssetStatus::Retired;
        $this->asset->retired_at = now();
        $this->asset->retirement_reason = 'Obsolete';
        $this->asset->save();
        $this->actingAs($this->admin, 'web');
        $data = $this->context($this->state());
        $this->postJson($this->url.'/transfers', $data + $this->move())->assertStatus(409);
        $this->postJson($this->url.'/assignments', $data + ['user_id' => $this->owner->id])->assertStatus(409);
        $this->expectEvents([]);
    }

    public function test_replayed_issue_after_return_to_same_location_is_stale(): void
    {
        $this->actingAs($this->admin, 'web');
        $payload = $this->context($this->state()) + ['user_id' => $this->owner->id];
        $issued = $this->postJson($this->url.'/assignments', $payload)->assertOk()->json('data');
        $this->postJson($this->url.'/returns', $this->receipt($issued))->assertOk();
        $this->postJson($this->url.'/assignments', $payload)->assertStatus(409);
        $this->assertSame('available', $this->state()['status']);
        $this->expectEvents(['assigned', 'returned']);
    }

    public function test_issue_and_return_can_each_include_a_move(): void
    {
        $this->actingAs($this->admin, 'web');
        $initial = $this->state();
        $loan = $this->postJson($this->url.'/assignments', $this->context($initial) + $this->move() + [
            'user_id' => $this->owner->id,
        ])->assertOk()->assertJsonPath('data.location_id', $this->office->id)->json('data');
        $this->postJson($this->url.'/returns', $this->receipt($loan) + [
            'to_location_id' => $initial['location_id'], 'reason' => 'Back to stock',
        ])->assertOk()->assertJsonPath('data.location_id', $initial['location_id']);
        $this->expectEvents(['assigned', 'transferred', 'returned', 'transferred']);
    }

    public function test_standalone_transfer_requires_a_reason_and_destination(): void
    {
        $this->actingAs($this->admin, 'web');
        $this->postJson($this->url.'/transfers', $this->context($this->state()))
            ->assertUnprocessable()->assertJsonValidationErrors(['to_location_id', 'reason']);
        $this->assertDatabaseCount('asset_transfers', 0);
    }

    public function test_transfer_failure_reverts_handover_and_activities_together(): void
    {
        $state = $this->issue();
        $this->withoutExceptionHandling();
        AssetTransfer::creating(static fn () => false);
        try {
            $this->postJson($this->url.'/handovers', $this->receipt($state) + $this->move() + [
                'user_id' => $this->other->id,
            ]);
            $this->fail('Expected the transfer write to fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Asset custody write was cancelled.', $error->getMessage());
        }
        $this->assertSame($state, $this->state());
        $this->assertDatabaseCount('asset_assignments', 1);
        $this->assertDatabaseCount('asset_transfers', 0);
        $this->expectEvents(['assigned']);
    }
}
