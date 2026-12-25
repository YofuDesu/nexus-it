<?php

namespace Tests\Feature;

use App\Enums\AssetActivityEvent;
use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\AssetActivity;
use App\Models\AssetCategory;
use App\Models\Location;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Tests\DatabaseTestCase;

class AssetIntegrationTest extends DatabaseTestCase
{
    private User $admin;
    private User $tech;
    private User $owner;
    private User $other;
    private Asset $asset;
    private Ticket $ticket;
    private string $equipment;
    private string $links;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        $this->ticket = $this->incident($this->owner, $this->tech);
        $this->asset = $this->device('LAP-A');
        $this->equipment = '/api/assets/'.$this->asset->id;
        $this->links = '/api/tickets/'.$this->ticket->id.'/assets';
    }

    private function loginAs(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function device(string $tag): Asset
    {
        $asset = new Asset();
        $asset->forceFill([
            'name' => 'Training laptop',
            'asset_tag' => $tag,
            'serial_number' => 'PRIVATE-'.$tag,
            'manufacturer' => 'Example',
            'model' => 'Portable',
            'location_id' => Location::where('code', 'HQ-STOCK')->firstOrFail()->id,
            'category_id' => AssetCategory::where('slug', 'laptop')->firstOrFail()->id,
            'condition' => AssetCondition::Good,
            'created_by' => $this->admin->id,
        ])->save();

        return $asset;
    }

    private function incident(User $requester, ?User $assignee = null): Ticket
    {
        $ticket = new Ticket([
            'subject' => 'Unable to connect',
            'description' => 'Private incident details',
            'category_id' => TicketCategory::firstOrFail()->id,
        ]);
        $ticket->requester()->associate($requester);
        $ticket->assigned_to = $assignee?->id;
        $ticket->save();

        return $ticket;
    }

    private function link(): void
    {
        $this->loginAs($this->admin);
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id]])->assertCreated();
    }

    private function issue(): array
    {
        $this->loginAs($this->admin);

        return $this->postJson($this->equipment.'/assignments', [
            'revision' => 0,
            'from_location_id' => $this->asset->location_id,
            'user_id' => $this->owner->id,
        ])->assertOk()->json('data');
    }

    private function maintenance(): array
    {
        return [
            'revision' => $this->getJson($this->equipment.'/lifecycle')->assertOk()->json('data.revision'),
            'technician_id' => $this->tech->id,
            'kind' => 'repair',
            'issue' => 'Replace adapter',
        ];
    }

    private function optionsUrl(): string
    {
        return '/api/tickets/'.$this->ticket->id.'/asset-options';
    }

    public function test_asset_picker_requires_permission_to_link(): void
    {
        $this->getJson($this->optionsUrl())->assertUnauthorized();
        foreach ([$this->tech, $this->other] as $user) {
            $this->loginAs($user);
            $this->getJson($this->optionsUrl())->assertForbidden();
        }
    }

    public function test_picker_filters_linked_and_retired_assets_before_counting(): void
    {
        $this->link();
        $retired = $this->device('LAP-B');
        $retired->status = AssetStatus::Retired;
        $retired->retired_at = now();
        $retired->retirement_reason = 'Obsolete';
        $retired->save();
        $eligible = $this->device('LAP-C');
        $this->device('DESK-D');

        $this->getJson($this->optionsUrl().'?search=LAP-&per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $eligible->id)
            ->assertJsonMissingPath('data.0.serial_number');
    }

    public function test_picker_only_shows_requesters_current_equipment(): void
    {
        $this->issue();
        $this->device('LAP-B');
        $this->loginAs($this->owner);
        $this->getJson($this->optionsUrl())->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $this->asset->id);
        $this->getJson($this->optionsUrl().'?search=PRIVATE')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unlinked_device_becomes_eligible_again(): void
    {
        $this->link();
        $this->getJson($this->optionsUrl())->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertOk();
        $this->getJson($this->optionsUrl())->assertOk()->assertJsonPath('data.0.id', $this->asset->id);
    }

    public function test_picker_rejects_closed_tickets_and_invalid_queries(): void
    {
        $this->loginAs($this->admin);
        $this->getJson($this->optionsUrl().'?page=0&per_page=51')->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'per_page']);
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();
        $this->getJson($this->optionsUrl())->assertStatus(409);
    }

    public function test_guests_cannot_read_or_modify_links_and_history(): void
    {
        foreach (['tickets', 'activities', 'assignments', 'transfers'] as $path) {
            $this->getJson($this->equipment.'/'.$path)->assertUnauthorized();
        }
        $this->getJson($this->links)->assertUnauthorized();
        $this->postJson($this->links, [])->assertUnauthorized();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertUnauthorized();
    }

    public function test_admin_can_link_several_assets_in_one_request(): void
    {
        $second = $this->device('LAP-B');
        $this->loginAs($this->admin);
        $this->postJson($this->links, ['asset_ids' => [$second->id, $this->asset->id]])->assertCreated();
        $this->getJson($this->links.'?per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.asset_tag', 'LAP-A');
        $this->getJson($this->equipment.'/tickets')->assertOk()
            ->assertJsonPath('data.0.id', $this->ticket->id)->assertJsonMissingPath('data.0.description');
        $this->assertDatabaseCount('asset_activities', 2);
        $this->assertDatabaseCount('asset_ticket', 2);
    }

    public function test_invalid_duplicate_and_oversized_batches_are_rejected(): void
    {
        $this->loginAs($this->admin);
        foreach ([[], [0], ['invalid'], [$this->asset->id, $this->asset->id], range(1, 26)] as $ids) {
            $this->postJson($this->links, ['asset_ids' => $ids])->assertUnprocessable();
        }
        $this->postJson($this->links, [
            'asset_ids' => [$this->asset->id], 'linked_by' => $this->other->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('linked_by');
        $this->assertDatabaseCount('asset_ticket', 0);
    }

    public function test_existing_link_rolls_back_earlier_inserts_in_same_batch(): void
    {
        $second = $this->device('LAP-B');
        $this->loginAs($this->admin);
        $this->postJson($this->links, ['asset_ids' => [$second->id]])->assertCreated();
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id, $second->id]])->assertStatus(409);
        $this->assertDatabaseCount('asset_ticket', 1);
        $this->assertDatabaseCount('asset_activities', 1);
        $this->assertFalse($this->asset->tickets()->exists());
    }

    public function test_requester_can_link_current_equipment_to_own_open_ticket(): void
    {
        $this->issue();
        $this->loginAs($this->owner);
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id]])->assertCreated();
        $this->assertDatabaseHas('asset_ticket', ['linked_by' => $this->owner->id]);
        $this->getJson($this->links)->assertJsonPath('data.0.id', $this->asset->id)
            ->assertJsonMissingPath('data.0.serial_number')->assertJsonMissingPath('data.0.purchase_cost');
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertForbidden();
    }

    public function test_requester_cannot_mix_devices_or_guess_missing_ids(): void
    {
        $this->issue();
        $second = $this->device('LAP-B');
        $this->loginAs($this->owner);
        foreach ([$second->id, $second->id + 1000] as $id) {
            $this->postJson($this->links, ['asset_ids' => [$this->asset->id, $id]])->assertForbidden();
        }
        $this->assertDatabaseCount('asset_ticket', 0);
    }

    public function test_other_requesters_ticket_is_off_limits_even_with_custody(): void
    {
        $this->issue();
        $other = $this->incident($this->other);
        $url = '/api/tickets/'.$other->id.'/assets';
        $this->loginAs($this->owner);
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, ['asset_ids' => [$this->asset->id]])->assertForbidden();
    }

    public function test_requester_cannot_link_once_work_has_started(): void
    {
        $this->issue();
        $this->ticket->status = TicketStatus::InProgress;
        $this->ticket->save();
        $this->loginAs($this->owner);
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id]])->assertForbidden();
    }

    public function test_requester_sees_only_currently_held_devices_and_own_tickets(): void
    {
        $this->issue();
        $this->link();
        $second = $this->device('LAP-B');
        $this->postJson($this->links, ['asset_ids' => [$second->id]])->assertCreated();
        $other = $this->incident($this->other);
        $this->postJson('/api/tickets/'.$other->id.'/assets', ['asset_ids' => [$this->asset->id]])->assertCreated();
        $this->loginAs($this->owner);
        $this->getJson($this->links)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $this->asset->id);
        $this->getJson($this->equipment.'/tickets')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->ticket->id);
    }

    public function test_technicians_only_read_their_assigned_tickets(): void
    {
        $this->link();
        $other = $this->incident($this->other);
        $this->postJson('/api/tickets/'.$other->id.'/assets', ['asset_ids' => [$this->asset->id]])->assertCreated();
        $this->loginAs($this->tech);
        $this->getJson($this->links)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->equipment.'/tickets')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->ticket->id);
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id]])->assertForbidden();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertForbidden();
        $this->ticket->technician()->dissociate();
        $this->ticket->save();
        $this->getJson($this->links)->assertForbidden();
        $this->getJson($this->equipment.'/tickets')->assertForbidden();
        $this->getJson($this->equipment.'/activities')->assertForbidden();
    }

    public function test_closed_tickets_preserve_links_and_reject_edits(): void
    {
        $this->link();
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertStatus(409);
        $this->postJson($this->links, ['asset_ids' => [$this->device('LAP-B')->id]])->assertStatus(409);
        $this->getJson($this->links)->assertJsonPath('meta.total', 1);
    }

    public function test_retired_equipment_cannot_be_linked(): void
    {
        $this->asset->status = AssetStatus::Retired;
        $this->asset->retired_at = now();
        $this->asset->retirement_reason = 'Obsolete';
        $this->asset->save();
        $this->loginAs($this->admin);
        $this->postJson($this->links, ['asset_ids' => [$this->asset->id]])->assertStatus(409);
    }

    public function test_unlink_preserves_pair_revokes_access_and_allows_relink(): void
    {
        $this->link();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertOk();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertNotFound();
        $this->assertDatabaseHas('asset_ticket', ['unlinked_by' => $this->admin->id]);
        $this->assertFalse($this->tech->can('view', $this->asset));
        $this->getJson($this->links)->assertJsonPath('meta.total', 0);
        $this->getJson($this->equipment.'/tickets')->assertJsonPath('meta.total', 0);
        $this->link();
        $this->assertDatabaseCount('asset_ticket', 1);
        $this->assertDatabaseHas('asset_ticket', ['unlinked_at' => null, 'unlinked_by' => null]);
        $this->getJson($this->equipment.'/activities')->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.event', 'ticket_linked')->assertJsonPath('data.1.event', 'ticket_unlinked')
            ->assertJsonPath('data.2.event', 'ticket_linked');
    }

    public function test_failed_log_cancels_link(): void
    {
        $this->loginAs($this->admin);
        AssetActivity::creating(static fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->postJson($this->links, ['asset_ids' => [$this->asset->id]]);
            $this->fail('Expected a cancelled activity write.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Asset custody write was cancelled.', $error->getMessage());
        }
        $this->assertDatabaseCount('asset_ticket', 0);
    }

    public function test_maintenance_may_reference_an_active_link_and_protect_it(): void
    {
        $this->link();
        $job = $this->maintenance() + ['ticket_id' => $this->ticket->id];
        $state = $this->postJson($this->equipment.'/maintenance', $job)->assertCreated()->json('data');
        $this->getJson('/api/maintenance')->assertJsonPath('data.0.ticket_id', $this->ticket->id);
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertStatus(409);
        $this->postJson($this->equipment.'/maintenance/'.$state['maintenance_id'].'/completion', [
            'revision' => $state['revision'], 'outcome' => 'serviced', 'condition' => 'good',
            'work_performed' => 'Replaced adapter',
        ])->assertOk();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertStatus(409);
        $this->assertSame(TicketStatus::Open, $this->ticket->refresh()->status);
    }

    public function test_maintenance_rejects_missing_inactive_or_closed_links(): void
    {
        $this->loginAs($this->admin);
        $url = $this->equipment.'/maintenance';
        $ticket = ['ticket_id' => $this->ticket->id];
        $this->postJson($url, $this->maintenance() + $ticket)->assertUnprocessable()->assertJsonValidationErrors('ticket_id');
        $this->link();
        $this->deleteJson($this->links.'/'.$this->asset->id)->assertOk();
        $this->postJson($url, $this->maintenance() + $ticket)->assertUnprocessable();
        $this->link();
        $this->ticket->status = TicketStatus::Closed;
        $this->ticket->closed_at = now();
        $this->ticket->save();
        $this->postJson($url, $this->maintenance() + $ticket)->assertUnprocessable();
        $this->assertDatabaseCount('maintenance_records', 0);
    }

    public function test_admin_can_attach_ticket_to_open_work_but_cannot_rewrite_reference(): void
    {
        $this->link();
        $other = $this->incident($this->owner);
        $this->postJson('/api/tickets/'.$other->id.'/assets', ['asset_ids' => [$this->asset->id]])->assertCreated();
        $state = $this->postJson($this->equipment.'/maintenance', $this->maintenance())->assertCreated()->json('data');
        $url = $this->equipment.'/maintenance/'.$state['maintenance_id'];
        $next = $this->patchJson($url, [
            'revision' => $state['revision'], 'ticket_id' => $this->ticket->id,
        ])->assertOk()->json('data');
        $this->patchJson($url, ['revision' => $next['revision'], 'ticket_id' => $other->id])->assertStatus(409);
        $this->loginAs($this->tech);
        $this->patchJson($url, ['revision' => $next['revision'], 'ticket_id' => $other->id])->assertUnprocessable();
        $this->getJson('/api/maintenance')->assertJsonMissingPath('data.0.ticket_id');
    }

    public function test_requester_history_contains_only_current_issue_and_no_staff_details(): void
    {
        $this->issue();
        $this->link();
        $this->loginAs($this->owner);
        $this->getJson($this->equipment.'/activities')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'assigned')->assertJsonMissingPath('data.0.actor')
            ->assertJsonMissingPath('data.0.changes');
        $this->getJson($this->equipment.'/assignments')->assertForbidden();
        $this->getJson($this->equipment.'/transfers')->assertForbidden();
    }

    public function test_return_removes_device_from_requester_ticket_and_history(): void
    {
        $state = $this->issue();
        $this->link();
        $this->postJson($this->equipment.'/returns', [
            'assignment_id' => $state['assignment']['id'], 'condition_in' => 'good',
            'from_location_id' => $state['location_id'], 'revision' => $this->maintenance()['revision'],
        ])->assertOk();
        $this->loginAs($this->owner);
        $this->getJson($this->links)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->equipment.'/activities')->assertForbidden();
    }

    public function test_technician_history_hides_custodians_ticket_links_and_actor(): void
    {
        $this->link();
        $this->postJson($this->equipment.'/maintenance', $this->maintenance())->assertCreated();
        $this->loginAs($this->tech);
        $this->getJson($this->equipment.'/activities')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'maintenance_started')
            ->assertJsonMissingPath('data.0.changes')->assertJsonMissingPath('data.0.actor');
        $this->getJson($this->equipment.'/assignments')->assertForbidden();
        $this->getJson($this->equipment.'/transfers')->assertForbidden();
    }

    public function test_admin_can_inspect_assignment_and_transfer_history(): void
    {
        $state = $this->issue();
        $this->postJson($this->equipment.'/transfers', [
            'revision' => $state['revision'], 'from_location_id' => $state['location_id'],
            'to_location_id' => Location::where('code', 'HQ-F02')->firstOrFail()->id,
            'reason' => 'Office deployment',
        ])->assertOk();
        $this->getJson($this->equipment.'/assignments')->assertOk()->assertJsonPath('data.0.custodian.id', $this->owner->id)
            ->assertJsonPath('data.0.issuer.id', $this->admin->id)->assertJsonMissingPath('data.0.custodian.email');
        $this->getJson($this->equipment.'/transfers')->assertOk()
            ->assertJsonPath('data.0.from.code', 'HQ-STOCK')->assertJsonPath('data.0.to.code', 'HQ-F02');
    }

    public function test_history_uses_chronological_order_and_id_for_ties(): void
    {
        $this->loginAs($this->admin);
        foreach (['2026-12-02', '2026-12-01', '2026-12-01'] as $date) {
            $row = new AssetActivity();
            $row->asset_id = $this->asset->id;
            $row->actor_id = $this->admin->id;
            $row->event = AssetActivityEvent::Registered;
            $row->changes = ['asset_tag' => $this->asset->asset_tag];
            $row->created_at = $date.' 12:00:00';
            $row->save();
            $ids[] = $row->id;
        }
        $this->getJson($this->equipment.'/activities?per_page=2')->assertOk()
            ->assertJsonPath('data.0.id', $ids[1])->assertJsonPath('data.1.id', $ids[2])
            ->assertJsonPath('data.0.actor.id', $this->admin->id)->assertJsonPath('meta.last_page', 2);
        $this->getJson($this->equipment.'/activities?per_page=2&page=2')->assertJsonPath('data.0.id', $ids[0]);
    }

    public function test_empty_history_and_invalid_pagination(): void
    {
        $this->loginAs($this->admin);
        $this->getJson($this->equipment.'/activities')->assertOk()->assertJsonCount(0, 'data');
        foreach (['tickets', 'activities', 'assignments', 'transfers'] as $path) {
            $this->getJson($this->equipment.'/'.$path.'?page=0&per_page=51')->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
        }
    }
}
