<?php

namespace Tests\Feature;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Enums\MaintenanceKind;
use App\Enums\MaintenanceOutcome;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetCategory;
use App\Models\AssetTicket;
use App\Models\Location;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\AssetCategorySeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AssetDatabaseTest extends DatabaseTestCase
{
    private User $admin;
    private User $employee;
    private User $technician;
    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->employee = User::factory()->create();
        $this->technician = User::factory()->withRole('technician')->create();
        $this->asset = $this->register(' lap-001 ');
    }

    private function register(string $tag, ?string $serial = null): Asset
    {
        $asset = new Asset([
            'name' => 'Test laptop',
            'manufacturer' => 'Example',
            'model' => 'Portable',
            'serial_number' => $serial,
        ]);
        $asset->asset_tag = $tag;
        $asset->condition = AssetCondition::Good;
        $asset->category()->associate(AssetCategory::where('slug', 'laptop')->firstOrFail());
        $asset->location()->associate(Location::where('code', 'HQ-STOCK')->firstOrFail());
        $asset->creator()->associate($this->admin);
        $asset->purchase_cost = '12000.50';
        $asset->save();

        return $asset->refresh();
    }

    private function incident(): Ticket
    {
        $ticket = new Ticket([
            'subject' => 'Laptop offline',
            'description' => 'The laptop cannot connect.',
            'category_id' => TicketCategory::where('slug', 'network')->firstOrFail()->id,
        ]);
        $ticket->requester()->associate($this->employee);
        $ticket->save();

        return $ticket;
    }

    private function assignment(): array
    {
        return [
            'asset_id' => $this->asset->id,
            'user_id' => $this->employee->id,
            'assigned_by' => $this->admin->id,
            'assigned_at' => '2026-12-01 08:00:00',
            'condition_out' => 'good',
        ];
    }

    private function service(): array
    {
        return [
            'asset_id' => $this->asset->id,
            'technician_id' => $this->technician->id,
            'opened_by' => $this->admin->id,
            'started_at' => '2026-12-01 08:00:00',
            'kind' => 'repair',
            'issue' => 'Damaged keyboard',
            'cost' => '850.00',
        ];
    }

    private function link(Ticket $ticket): array
    {
        return [
            'asset_id' => $this->asset->id,
            'ticket_id' => $ticket->id,
            'linked_by' => $this->admin->id,
            'linked_at' => '2026-12-01 07:00:00',
        ];
    }

    // Assert the MySQL error number so unrelated SQL errors cannot pass a negative test.
    private function rejects(int $expected, callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException $error) {
            $this->assertSame($expected, (int) $error->errorInfo[1], $error->getMessage());

            return;
        }

        $this->fail("Expected MySQL error {$expected}.");
    }

    public function test_seeders_preserve_disabled_records_and_local_edits(): void
    {
        $this->asset->category->update(['is_active' => false, 'name' => 'Portable PCs']);
        $this->asset->location->update(['is_active' => false]);
        $this->seed(AssetCategorySeeder::class);
        $this->seed(LocationSeeder::class);

        $this->assertDatabaseCount('asset_categories', 6);
        $this->assertDatabaseCount('locations', 3);
        $this->assertFalse($this->asset->category->refresh()->is_active);
        $this->assertSame('Portable PCs', $this->asset->category->name);
        $this->assertFalse($this->asset->location->refresh()->is_active);
    }

    public function test_inventory_relationships_and_casts(): void
    {
        $asset = $this->asset;
        $this->assertSame('LAP-001', $asset->asset_tag);
        $this->assertSame(AssetStatus::Available, $asset->status);
        $this->assertSame(AssetCondition::Good, $asset->condition);
        $this->assertSame('12000.50', $asset->purchase_cost);
        $this->assertArrayNotHasKey('purchase_cost', $asset->toArray());
        $this->assertTrue($asset->category->assets->contains($asset));
        $this->assertTrue($asset->location->assets->contains($asset));
        $this->assertTrue($asset->creator->is($this->admin));
        $this->assertTrue($this->admin->registeredAssets->contains($asset));
    }

    public function test_saved_tag_is_immutable_in_eloquent(): void
    {
        $this->expectException(\LogicException::class);
        $this->asset->asset_tag = 'REPLACEMENT';
    }

    public function test_duplicate_tag_is_rejected(): void
    {
        $this->rejects(1062, fn () => $this->register('LAP-001'));
    }

    public function test_serial_may_be_unknown_but_known_serial_cannot_repeat_for_manufacturer(): void
    {
        $this->assertNull($this->register('LAP-002', ' ')->serial_number);
        $this->assertSame('SN1', $this->register('LAP-003', ' sn1 ')->serial_number);
        $this->rejects(1062, fn () => $this->register('LAP-004', 'SN1'));
    }

    public static function invalidAssets(): array
    {
        return [
            'negative amount' => [['purchase_cost' => -1]],
            'unknown status' => [['status' => 'missing']],
            'unknown condition' => [['condition' => 'missing']],
            'unusable stock' => [['condition' => 'unusable']],
            'retirement without reason' => [['status' => 'retired', 'retired_at' => '2026-01-01 00:00:00']],
            'invalid warranty' => [['purchased_on' => '2026-12-01', 'warranty_expires_on' => '2025-01-01']],
        ];
    }

    #[DataProvider('invalidAssets')]
    public function test_invalid_inventory_is_rejected(array $values): void
    {
        $this->rejects(3819, fn () => DB::table('assets')->where('id', $this->asset->id)->update($values));
    }

    public function test_referenced_location_cannot_be_deleted(): void
    {
        $this->rejects(1451, fn () => $this->asset->location->delete());
    }

    public function test_only_one_open_loan_even_for_different_users(): void
    {
        $loans = DB::table('asset_assignments');
        $loans->insert($this->assignment());
        $other = array_replace($this->assignment(), ['user_id' => $this->technician->id]);
        $this->rejects(1062, fn () => $loans->insert($other));
        $this->assertTrue($this->asset->currentAssignment->user->is($this->employee));
        $this->assertTrue($this->employee->currentAssetAssignments->sole()->issuer->is($this->admin));
    }

    public function test_return_history_survives_reissue(): void
    {
        foreach ([1, 2] as $day) {
            DB::table('asset_assignments')->insert(array_replace($this->assignment(), [
                'assigned_at' => "2026-12-0{$day} 08:00:00",
                'returned_at' => "2026-12-0{$day} 10:00:00",
                'condition_in' => 'fair',
                'received_by' => $this->admin->id,
            ]));
        }

        $this->assertNull($this->asset->currentAssignment);
        DB::table('asset_assignments')->insert(array_replace($this->assignment(), [
            'assigned_at' => '2026-12-03 08:00:00',
        ]));
        $this->assertCount(3, $this->asset->assignments);
        $this->assertCount(1, $this->employee->currentAssetAssignments);
        $this->assertCount(2, $this->admin->receivedAssignments);
    }

    public function test_incomplete_or_backdated_return_is_rejected(): void
    {
        $row = $this->assignment() + ['returned_at' => '2026-12-02 10:00:00'];
        $this->rejects(3819, fn () => DB::table('asset_assignments')->insert($row));
        $row['returned_at'] = '2026-11-01 10:00:00';
        $row['received_by'] = $this->admin->id;
        $row['condition_in'] = 'good';
        $this->rejects(3819, fn () => DB::table('asset_assignments')->insert($row));
    }

    public function test_transfer_requires_distinct_locations_and_records_actor(): void
    {
        $row = [
            'asset_id' => $this->asset->id,
            'from_location_id' => $this->asset->location_id,
            'to_location_id' => $this->asset->location_id,
            'transferred_by' => $this->admin->id,
            'transferred_at' => now(),
            'reason' => 'Move to office',
        ];
        $this->rejects(3819, fn () => DB::table('asset_transfers')->insert($row));
        $row['to_location_id'] = Location::where('code', 'HQ-F02')->firstOrFail()->id;
        DB::table('asset_transfers')->insert($row);
        $move = $this->asset->transfers->sole();
        $this->assertTrue($move->origin->is($this->asset->location));
        $this->assertSame('HQ-F02', $move->destination->code);
        $this->assertTrue($move->actor->is($this->admin));
    }

    public function test_link_is_unique_and_unlink_preserves_history(): void
    {
        $ticket = $this->incident();
        $link = $this->link($ticket);
        DB::table('asset_ticket')->insert($link);
        $this->rejects(1062, fn () => DB::table('asset_ticket')->insert($link));
        $this->assertTrue($ticket->assets->sole()->is($this->asset));
        $pivot = $this->asset->tickets->sole()->pivot;
        $this->assertInstanceOf(AssetTicket::class, $pivot);
        $this->assertTrue($pivot->linkedBy->is($this->admin));

        DB::table('asset_ticket')->where('asset_id', $this->asset->id)
            ->where('ticket_id', $ticket->id)->update([
                'unlinked_at' => '2026-12-02 08:00:00',
                'unlinked_by' => $this->admin->id,
            ]);
        $this->assertFalse($ticket->assets()->exists());
        $this->assertFalse($this->asset->tickets()->exists());
        $this->assertDatabaseCount('asset_ticket', 1);
    }

    public function test_repair_requires_the_exact_asset_ticket_pair(): void
    {
        $ticket = $this->incident();
        $link = $this->link($ticket);
        $link['asset_id'] = $this->register('LAP-002')->id;
        DB::table('asset_ticket')->insert($link);
        $row = $this->service() + ['ticket_id' => $ticket->id];
        $this->rejects(1452, fn () => DB::table('maintenance_records')->insert($row));
        DB::table('asset_ticket')->insert($this->link($ticket));
        DB::table('maintenance_records')->insert($row);
        $this->assertTrue($ticket->maintenanceRecords->sole()->asset->is($this->asset));
    }

    public function test_service_without_ticket_can_be_closed_and_repeated(): void
    {
        $records = DB::table('maintenance_records');
        $records->insert($this->service());
        $this->rejects(1062, fn () => $records->insert($this->service()));
        $repair = $this->asset->openMaintenance;
        $this->assertSame(MaintenanceKind::Repair, $repair->kind);
        $this->assertTrue($repair->technician->is($this->technician));
        $this->assertArrayNotHasKey('cost', $repair->toArray());
        $repair->completed_at = '2026-12-02 08:00:00';
        $repair->completedBy()->associate($this->technician);
        $repair->outcome = MaintenanceOutcome::Serviced;
        $repair->work_performed = 'Replaced keyboard';
        $repair->save();
        $this->assertNull($this->asset->fresh()->openMaintenance);
        $records->insert(array_replace($this->service(), ['started_at' => '2026-12-03 08:00:00']));
        $this->assertCount(2, $this->asset->maintenanceRecords);
    }

    public function test_service_requires_work_details_before_completion(): void
    {
        $row = $this->service() + [
            'completed_at' => '2026-12-02 10:00:00',
            'completed_by' => $this->admin->id,
            'outcome' => 'serviced',
        ];
        $this->rejects(3819, fn () => DB::table('maintenance_records')->insert($row));
    }

    public function test_activity_order_and_json_casts(): void
    {
        foreach ([AssetActivityEvent::Registered, AssetActivityEvent::DetailsUpdated] as $event) {
            $activity = new AssetActivity();
            $activity->asset()->associate($this->asset);
            $activity->actor()->associate($this->admin);
            $activity->event = $event;
            $activity->changes = ['location_id' => $this->asset->location_id];
            $activity->created_at = '2026-12-01 08:00:00.123456';
            $activity->save();
        }

        $history = $this->asset->activities;
        $this->assertSame(AssetActivityEvent::Registered, $history->first()->event);
        $this->assertSame(AssetActivityEvent::DetailsUpdated, $history->last()->event);
        $this->assertSame($this->asset->location_id, $history->first()->changes['location_id']);
        $this->assertTrue($history->first()->actor->is($this->admin));
        $this->assertSame('123456', $history->first()->created_at->format('u'));
    }
}
