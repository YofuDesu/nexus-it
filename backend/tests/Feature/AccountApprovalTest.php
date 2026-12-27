<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

final class AccountApprovalTest extends DatabaseTestCase
{
    private const URL = '/api/account-approvals';

    private User $admin;
    private array $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->credentials = ['email' => 'applicant@example.test', 'password' => Str::random(32)];
    }

    private function apply(): int
    {
        return $this->postJson('/api/auth/register', $this->credentials + [
            'name' => 'Demo Applicant',
            'password_confirmation' => $this->credentials['password'],
        ])->assertCreated()->assertJsonPath('approval_status', 'pending')
            ->assertJsonPath('user.role', 'requester')->json('user.id');
    }

    public function test_pending_login_is_blocked_without_disclosing_status_for_bad_passwords(): void
    {
        $this->apply();
        $this->postJson('/api/auth/login', ['password' => Str::random(32)] + $this->credentials)
            ->assertUnauthorized()->assertJsonPath('message', 'Invalid email or password.');
        $this->postJson('/api/auth/login', $this->credentials)->assertForbidden()
            ->assertJsonPath('message', 'Your account is awaiting administrator approval.');
        $this->assertGuest('web');
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_public_signup_cannot_auto_approve(): void
    {
        $this->postJson('/api/auth/register', $this->credentials + [
            'name' => 'Applicant',
            'password_confirmation' => $this->credentials['password'],
            'approval_status' => 'approved',
        ])->assertUnprocessable()->assertJsonValidationErrors('approval_status');
        $this->assertDatabaseMissing('users', ['email' => $this->credentials['email']]);
    }

    public function test_guests_cannot_list_or_review(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/1', ['decision' => 'approved'])->assertUnauthorized();
    }

    public function test_requesters_and_technicians_cannot_list_or_review(): void
    {
        $id = $this->apply();
        foreach (['requester', 'technician'] as $role) {
            Auth::forgetGuards();
            $this->actingAs(User::factory()->withRole($role)->create(), 'web');
            $this->getJson(self::URL)->assertForbidden();
            $this->postJson(self::URL.'/'.$id, ['decision' => 'approved'])->assertForbidden();
        }
        $this->assertDatabaseHas('users', ['id' => $id, 'approval_status' => 'pending']);
    }

    public function test_approval_is_audited_and_allows_requester_login(): void
    {
        $id = $this->apply();
        $this->actingAs($this->admin, 'web')->getJson(self::URL)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
            ->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.remember_token');
        $this->postJson(self::URL.'/'.$id, ['decision' => 'approved'])->assertOk();
        $this->getJson(self::URL)->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $this->admin->id, 'subject_id' => $id, 'event' => 'account_approved',
        ]);
        Auth::forgetGuards();
        $this->postJson('/api/auth/login', $this->credentials)->assertOk()
            ->assertJsonPath('user.role', 'requester');
        $this->assertAuthenticatedAs(User::findOrFail($id), 'web');
    }

    public function test_rejection_is_final_and_does_not_start_a_session(): void
    {
        $id = $this->apply();
        $this->actingAs($this->admin, 'web')->postJson(self::URL.'/'.$id, ['decision' => 'rejected'])->assertOk();
        $this->postJson(self::URL.'/'.$id, ['decision' => 'approved'])->assertStatus(409);
        $this->assertDatabaseHas('audit_events', ['subject_id' => $id, 'event' => 'account_rejected']);
        Auth::forgetGuards();
        $this->postJson('/api/auth/login', $this->credentials)->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_invalid_decisions_and_changes_to_existing_accounts_are_blocked(): void
    {
        $existing = User::factory()->create();
        $this->actingAs($this->admin, 'web');
        $this->postJson(self::URL.'/'.$existing->id, ['decision' => 'administrator'])->assertUnprocessable();
        $this->postJson(self::URL.'/'.$existing->id, ['decision' => 'rejected'])->assertStatus(409);
        $this->postJson(self::URL.'/'.$this->admin->id, ['decision' => 'rejected'])->assertForbidden();
        $this->assertSame('approved', $existing->refresh()->approval_status);
    }

    public function test_queue_is_paginated_oldest_first(): void
    {
        $applicants = User::factory()->count(16)->create(['approval_status' => 'pending']);
        $this->actingAs($this->admin, 'web')->getJson(self::URL.'?page=2')
            ->assertOk()->assertJsonPath('meta.total', 16)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $applicants->last()->id);
        $this->getJson(self::URL.'?page=0')->assertUnprocessable();
    }
}
