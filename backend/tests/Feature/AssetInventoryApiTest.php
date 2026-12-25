<?php

namespace Tests\Feature;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetCategory;
use App\Models\Location;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AssetInventoryApiTest extends DatabaseTestCase
{
    private const URL = '/api/assets';

    private User $admin;
    private User $tech;
    private User $owner;
    private AssetCategory $category;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->owner = User::factory()->create();
        $this->category = AssetCategory::where('slug', 'laptop')->firstOrFail();
        $this->location = Location::where('code', 'HQ-STOCK')->firstOrFail();
    }

    private function payload(string $tag = 'LAP-01'): array
    {
        return [
            'asset_tag' => $tag,
            'manufacturer' => 'Example',
            'model' => 'Pro 15',
            'name' => 'Office laptop',
            'condition' => 'good',
            'category_id' => $this->category->id,
            'location_id' => $this->location->id,
        ];
    }

    private function device(string $tag = 'LAP-01'): Asset
    {
        $asset = new Asset();
        $asset->forceFill($this->payload($tag) + [
            'serial_number' => 'CONFIDENTIAL-'.$tag,
            'purchase_cost' => '22000.00',
            'created_by' => $this->admin->id,
        ])->save();

        return $asset;
    }

    private function issue(Asset $asset, User $custodian): void
    {
        $asset->status = AssetStatus::Assigned;
        $asset->save();
        DB::table('asset_assignments')->insert([
            'asset_id' => $asset->id,
            'user_id' => $custodian->id,
            'assigned_by' => $this->admin->id,
            'condition_out' => 'good',
            'assigned_at' => now(),
        ]);
    }

    private function incident(Asset $asset): Ticket
    {
        $ticket = new Ticket([
            'subject' => 'Network unavailable',
            'description' => 'The computer is offline.',
            'category_id' => TicketCategory::firstOrFail()->id,
        ]);
        $ticket->requester()->associate($this->owner);
        $ticket->technician()->associate($this->tech);
        $ticket->save();
        DB::table('asset_ticket')->insert([
            'asset_id' => $asset->id,
            'ticket_id' => $ticket->id,
            'linked_by' => $this->admin->id,
            'linked_at' => now(),
        ]);

        return $ticket;
    }

    public function test_inventory_summary_requires_authentication(): void
    {
        $this->getJson(self::URL.'/summary')->assertUnauthorized();
    }

    public function test_summary_includes_empty_statuses_and_counts_each_device_once(): void
    {
        $this->issue($this->device(), $this->owner);
        $this->device('LAP-02');

        $this->actingAs($this->admin, 'web')->getJson(self::URL.'/summary')
            ->assertOk()->assertExactJson(['data' => [
                'total' => 2,
                'statuses' => [
                    'available' => 1, 'assigned' => 1, 'shared' => 0,
                    'maintenance' => 0, 'retired' => 0,
                ],
            ]]);
    }

    public function test_requester_summary_excludes_other_equipment(): void
    {
        $this->issue($this->device(), $this->owner);
        $this->issue($this->device('LAP-02'), $this->tech);
        $this->actingAs($this->owner, 'web')->getJson(self::URL.'/summary')
            ->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.statuses.assigned', 1);
    }

    public function test_technician_summary_counts_overlapping_access_only_once(): void
    {
        $asset = $this->device();
        $this->issue($asset, $this->tech);
        $this->incident($asset);
        $this->device('LAP-02');
        $this->actingAs($this->tech, 'web')->getJson(self::URL.'/summary')
            ->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.statuses.available', 0);
    }

    public function test_guests_cannot_access_inventory(): void
    {
        $url = self::URL.'/'.$this->device()->id;
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/options')->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
        $this->postJson(self::URL, $this->payload())->assertUnauthorized();
        $this->patchJson($url, ['name' => 'Test'])->assertUnauthorized();
    }

    public function test_administrator_can_register_and_read_equipment(): void
    {
        $this->actingAs($this->admin, 'web')->postJson(self::URL, $this->payload(' lap-01 ') + [
            'purchase_cost' => '12500.50',
            'serial_number' => ' sn01 ',
            'purchased_on' => '2026-01-01',
        ])->assertCreated()
            ->assertJsonPath('data.asset_tag', 'LAP-01')
            ->assertJsonPath('data.serial_number', 'SN01')
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.category.slug', 'laptop')
            ->assertJsonPath('data.location.code', 'HQ-STOCK');

        $asset = Asset::sole();
        $this->assertTrue($asset->creator->is($this->admin));
        $event = $asset->activities->sole();
        $this->assertSame(AssetActivityEvent::Registered, $event->event);
        $this->assertTrue($event->actor->is($this->admin));
        $this->assertArrayNotHasKey('purchase_cost', $event->changes);
        $this->getJson(self::URL.'/'.$asset->id)->assertOk()
            ->assertJsonPath('data.purchase_cost', '12500.50')
            ->assertJsonPath('data.purchased_on', '2026-01-01');
    }

    public function test_cancelled_activity_rolls_back_registration(): void
    {
        $this->withoutExceptionHandling();
        AssetActivity::creating(static fn () => false);

        try {
            $this->actingAs($this->admin, 'web')->postJson(self::URL, $this->payload());
            $this->fail('Registration should fail when activity creation is cancelled.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Activity write was cancelled.', $error->getMessage());
        }

        $this->assertDatabaseCount('assets', 0);
        $this->assertDatabaseCount('asset_activities', 0);
    }

    public function test_options_exclude_archived_rows_and_intake_rechecks_them(): void
    {
        $this->category->update(['is_active' => false]);
        $this->location->update(['is_active' => false]);
        $this->actingAs($this->admin, 'web')->getJson(self::URL.'/options')->assertOk()
            ->assertJsonCount(5, 'data.categories')->assertJsonCount(2, 'data.locations')
            ->assertJsonMissing(['slug' => 'laptop'])->assertJsonMissing(['code' => 'HQ-STOCK']);
        $this->postJson(self::URL, $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
        $this->category->update(['is_active' => true]);
        $this->postJson(self::URL, $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors('location_id');
        $this->assertDatabaseCount('assets', 0);
    }

    public function test_missing_fields_and_invalid_values_are_rejected(): void
    {
        $this->actingAs($this->admin, 'web')->postJson(self::URL, [])->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($this->payload()));
        $this->postJson(self::URL, array_replace($this->payload(), [
            'name' => str_repeat('a', 151),
            'purchase_cost' => -1,
            'condition' => 'damaged',
            'purchased_on' => '2026-02-30',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'purchase_cost', 'condition', 'purchased_on']);
        $this->assertDatabaseCount('asset_activities', 0);
    }

    public function test_clients_cannot_forge_lifecycle_fields_or_creator(): void
    {
        $forged = ['status' => 'assigned', 'created_by' => $this->owner->id, 'user_id' => $this->owner->id];
        $this->actingAs($this->admin, 'web')->postJson(self::URL, $this->payload() + $forged)
            ->assertUnprocessable()->assertJsonValidationErrors(array_keys($forged));
        $this->assertDatabaseCount('assets', 0);
    }

    public function test_duplicates_are_validation_errors_without_partial_writes(): void
    {
        $asset = $this->device();
        $this->actingAs($this->admin, 'web')->postJson(self::URL, $this->payload('lap-01'))
            ->assertUnprocessable()->assertJsonValidationErrors('asset_tag');
        $this->postJson(self::URL, $this->payload('LAP-02') + ['serial_number' => $asset->serial_number])
            ->assertUnprocessable()->assertJsonValidationErrors('serial_number');
        $this->assertDatabaseCount('assets', 1);
        $this->assertDatabaseCount('asset_activities', 0);
    }

    public function test_patch_preserves_omitted_fields_and_skips_duplicate_events(): void
    {
        $asset = $this->device();
        $url = self::URL.'/'.$asset->id;
        $changes = ['name' => 'New label', 'purchase_cost' => null];
        $this->actingAs($this->admin, 'web')->patchJson($url, $changes)->assertOk()
            ->assertJsonPath('data.name', 'New label')->assertJsonPath('data.purchase_cost', null)
            ->assertJsonPath('data.serial_number', $asset->serial_number);
        $this->patchJson($url, $changes)->assertOk();
        $event = AssetActivity::sole();
        $this->assertSame(AssetActivityEvent::DetailsUpdated, $event->event);
        $this->assertTrue($event->changes['purchase_cost']['changed']);
        $this->assertTrue($event->actor->is($this->admin));
    }

    public function test_partial_warranty_changes_use_existing_purchase_date(): void
    {
        $asset = $this->device();
        $asset->purchased_on = '2026-05-01';
        $asset->save();
        $this->actingAs($this->admin, 'web')->patchJson(self::URL.'/'.$asset->id, [
            'warranty_expires_on' => '2026-04-30',
        ])->assertUnprocessable()->assertJsonValidationErrors('warranty_expires_on');
        $this->assertNull($asset->refresh()->warranty_expires_on);
    }

    public function test_patch_cannot_move_retag_or_change_lifecycle_state(): void
    {
        $url = self::URL.'/'.$this->device()->id;
        $fields = ['asset_tag' => 'NEW', 'location_id' => 1, 'status' => 'shared', 'condition' => 'fair'];
        $this->actingAs($this->admin, 'web')->patchJson($url, $fields)->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($fields));
        $this->patchJson($url, [])->assertUnprocessable();
        $this->assertDatabaseCount('asset_activities', 0);
    }

    public function test_retired_assets_are_read_only_and_delete_is_unavailable(): void
    {
        $asset = $this->device();
        $asset->status = AssetStatus::Retired;
        $asset->retired_at = now();
        $asset->retirement_reason = 'Obsolete';
        $asset->save();
        $url = self::URL.'/'.$asset->id;
        $this->actingAs($this->admin, 'web')->getJson($url)->assertOk();
        $this->patchJson($url, ['name' => 'Changed'])->assertStatus(409);
        $this->deleteJson($url)->assertStatus(405);
        $this->assertFalse($this->admin->can('delete', $asset));
    }

    public static function limitedRoles(): array
    {
        return [['requester'], ['technician']];
    }

    #[DataProvider('limitedRoles')]
    public function test_non_admins_cannot_manage_inventory(string $role): void
    {
        $user = $role === 'requester' ? $this->owner : $this->tech;
        $asset = $this->device();
        $this->issue($asset, $user);
        $this->actingAs($user, 'web')->getJson(self::URL.'/options')->assertForbidden();
        $this->postJson(self::URL, $this->payload('LAP-02'))->assertForbidden();
        $this->patchJson(self::URL.'/'.$asset->id, ['name' => 'Changed'])->assertForbidden();
        $this->assertDatabaseCount('assets', 1);
    }

    #[DataProvider('limitedRoles')]
    public function test_personal_inventory_is_scoped_and_private_fields_cannot_be_searched(string $role): void
    {
        $user = $role === 'requester' ? $this->owner : $this->tech;
        $own = $this->device();
        $this->issue($own, $user);
        $other = $this->device('LAP-02');
        $this->issue($other, User::factory()->create());
        $this->actingAs($user, 'web')->getJson(self::URL.'?search=Pro')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $own->id)
            ->assertJsonMissingPath('data.0.purchase_cost')->assertJsonMissingPath('data.0.serial_number');
        $this->getJson(self::URL.'?search=CONFIDENTIAL')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'/'.$other->id)->assertForbidden();
        $this->getJson(self::URL.'/'.$own->id)->assertOk()
            ->assertJsonMissingPath('data.purchased_on')->assertJsonMissingPath('data.purchase_cost')
            ->assertJsonMissingPath('data.serial_number')->assertJsonMissingPath('data.assignments');
    }

    public function test_return_ends_personal_access(): void
    {
        $asset = $this->device();
        $this->issue($asset, $this->owner);
        $this->actingAs($this->owner, 'web')->getJson(self::URL.'/'.$asset->id)->assertOk();
        DB::table('asset_assignments')->where('asset_id', $asset->id)->update([
            'returned_at' => now(), 'received_by' => $this->admin->id, 'condition_in' => 'good',
        ]);
        $this->getJson(self::URL.'/'.$asset->id)->assertForbidden();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_ticket_ownership_does_not_grant_asset_custody(): void
    {
        $asset = $this->device();
        $this->incident($asset);
        $this->actingAs($this->owner, 'web')->getJson(self::URL.'/'.$asset->id)->assertForbidden();
    }

    public function test_ticket_reassignment_ends_technician_access(): void
    {
        $asset = $this->device();
        $ticket = $this->incident($asset);
        $this->actingAs($this->tech, 'web')->getJson(self::URL.'/'.$asset->id)->assertOk();
        $ticket->technician()->associate(User::factory()->withRole('technician')->create());
        $ticket->save();
        $this->getJson(self::URL.'/'.$asset->id)->assertForbidden();
    }

    public function test_unlinked_devices_are_excluded_from_technician_inventory(): void
    {
        $asset = $this->device();
        $this->incident($asset);
        DB::table('asset_ticket')->where('asset_id', $asset->id)->update([
            'unlinked_by' => $this->admin->id, 'unlinked_at' => now(),
        ]);
        $this->actingAs($this->tech, 'web')->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_maintenance_visibility_ends_on_completion(): void
    {
        $asset = $this->device();
        DB::table('maintenance_records')->insert([
            'asset_id' => $asset->id, 'technician_id' => $this->tech->id,
            'opened_by' => $this->admin->id, 'issue' => 'No power', 'kind' => 'repair', 'started_at' => now(),
        ]);
        $this->actingAs($this->tech, 'web')->getJson(self::URL.'/'.$asset->id)->assertOk()
            ->assertJsonMissingPath('data.purchase_cost');
        DB::table('maintenance_records')->where('asset_id', $asset->id)->update([
            'completed_at' => now(), 'completed_by' => $this->tech->id,
            'work_performed' => 'Replaced cable', 'outcome' => 'serviced',
        ]);
        $this->getJson(self::URL.'/'.$asset->id)->assertForbidden();
    }

    public function test_combined_filters_and_admin_serial_search(): void
    {
        $asset = $this->device();
        $other = $this->device('LAP-02');
        $other->condition = AssetCondition::Fair;
        $other->save();
        $filters = http_build_query([
            'category_id' => $this->category->id, 'location_id' => $this->location->id,
            'condition' => 'good', 'status' => 'available', 'search' => 'CONFIDENTIAL',
        ]);
        $this->actingAs($this->admin, 'web')->getJson(self::URL.'?'.$filters)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $asset->id);
        $this->getJson(self::URL.'?search=%25')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_technician_filters_apply_to_all_access_paths_without_duplicates(): void
    {
        $asset = $this->device();
        $this->issue($asset, $this->tech);
        $this->incident($asset);
        $this->incident($this->device('LAP-02'));
        $this->actingAs($this->tech, 'web')->getJson(self::URL.'?search=LAP-01')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $asset->id);
        $this->getJson(self::URL.'?status=shared')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_pagination_is_newest_first(): void
    {
        $first = $this->device();
        $last = $this->device('LAP-02');
        $this->actingAs($this->admin, 'web')->getJson(self::URL.'?per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $last->id)->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::URL.'?per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('meta.total', 2);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin, 'web')
            ->getJson(self::URL.'?status=bad&condition=bad&page=0&per_page=51&category_id=-1&location_id=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'condition', 'page', 'per_page', 'category_id', 'location_id']);
    }

    public function test_missing_and_non_numeric_ids_return_not_found(): void
    {
        $this->actingAs($this->admin, 'web')->getJson(self::URL.'/999999999')->assertNotFound();
        $this->getJson(self::URL.'/xyz')->assertNotFound();
    }
}
