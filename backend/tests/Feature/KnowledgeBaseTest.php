<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\KnowledgeCategorySeeder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class KnowledgeBaseTest extends DatabaseTestCase
{
    private const ARTICLES = '/api/knowledge-base/articles';
    private const CATEGORIES = '/api/knowledge-base/categories';

    private User $admin;
    private User $tech;
    private User $reader;
    private KnowledgeCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->withRole('administrator')->create();
        $this->tech = User::factory()->withRole('technician')->create();
        $this->reader = User::factory()->create();
        $this->category = KnowledgeCategory::where('slug', 'hardware')->firstOrFail();
    }

    private function loginAs(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function payload(): array
    {
        return [
            'category_id' => $this->category->id,
            'title' => 'External monitor setup',
            'summary' => 'Choose the correct display input.',
            'body' => 'Connect the HDMI cable and select Extend.',
        ];
    }

    private function draft(?User $author = null, array $changes = []): int
    {
        $this->loginAs($author ?? $this->tech);

        return $this->postJson(self::ARTICLES, $changes + $this->payload())
            ->assertCreated()->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.version', 1)->json('data.id');
    }

    private function publish(int $id): void
    {
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['status' => 'published', 'version' => 1])
            ->assertOk()->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.publisher.id', $this->admin->id)
            ->assertJsonPath('data.version', 2);
    }

    public function test_guests_cannot_access_knowledge_routes(): void
    {
        $this->getJson(self::ARTICLES)->assertUnauthorized();
        $this->getJson(self::CATEGORIES)->assertUnauthorized();
        $this->getJson(self::ARTICLES.'/1')->assertUnauthorized();
        $this->postJson(self::ARTICLES)->assertUnauthorized();
        $this->postJson(self::CATEGORIES)->assertUnauthorized();
        $this->patchJson(self::CATEGORIES.'/1')->assertUnauthorized();
        $this->patchJson(self::ARTICLES.'/1')->assertUnauthorized();
        $this->patchJson(self::ARTICLES.'/1/status')->assertUnauthorized();
    }

    public function test_seeding_preserves_renames_and_disabled_categories(): void
    {
        $this->category->update(['name' => 'Devices', 'is_active' => false]);
        $this->seed(KnowledgeCategorySeeder::class);
        $this->assertDatabaseCount('knowledge_categories', 6);
        $this->assertFalse($this->category->refresh()->is_active);
        $this->assertSame('Devices', $this->category->name);
    }

    public function test_administrator_manages_categories(): void
    {
        $this->loginAs($this->admin);
        $id = $this->postJson(self::CATEGORIES, ['name' => 'Remote work', 'slug' => 'remote-work'])
            ->assertCreated()->assertJsonPath('data.version', 1)->json('data.id');
        $this->patchJson(self::CATEGORIES."/$id", ['name' => 'Remote access', 'version' => 1])
            ->assertOk()->assertJsonPath('data.slug', 'remote-work')->assertJsonPath('data.version', 2);
        $this->patchJson(self::CATEGORIES."/$id", ['version' => 2, 'is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson(self::CATEGORIES."/$id", ['version' => 3, 'is_active' => true])
            ->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_category_names_and_slugs_must_be_unique(): void
    {
        $this->loginAs($this->admin);
        $this->postJson(self::CATEGORIES, ['name' => 'Other', 'slug' => 'hardware'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson(self::CATEGORIES, ['name' => 'Hardware', 'slug' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_slug_format_and_immutability(): void
    {
        $this->loginAs($this->admin);
        $this->postJson(self::CATEGORIES, ['name' => 'Other', 'slug' => 'Bad Slug'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->patchJson(self::CATEGORIES.'/'.$this->category->id, ['slug' => 'new', 'version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_stale_category_change_is_rejected(): void
    {
        $this->loginAs($this->admin);
        $this->patchJson(self::CATEGORIES.'/'.$this->category->id, ['version' => 2, 'name' => 'Other'])
            ->assertStatus(409);
        $this->assertSame('Hardware', $this->category->refresh()->name);
    }

    public function test_staff_and_requesters_cannot_manage_categories(): void
    {
        foreach ([$this->reader, $this->tech] as $user) {
            $this->loginAs($user);
            $this->postJson(self::CATEGORIES, ['name' => 'Other', 'slug' => 'other'])->assertForbidden();
            $this->patchJson(self::CATEGORIES.'/'.$this->category->id, ['version' => 1, 'is_active' => false])
                ->assertForbidden();
        }
    }

    public function test_disabled_categories_are_hidden_from_non_admin_lists(): void
    {
        $this->category->update(['is_active' => false]);
        $this->loginAs($this->admin);
        $this->getJson(self::CATEGORIES)->assertOk()->assertJsonCount(6, 'data');
        foreach ([$this->tech, $this->reader] as $user) {
            $this->loginAs($user);
            $this->getJson(self::CATEGORIES)->assertOk()->assertJsonCount(5, 'data')
                ->assertJsonMissing(['slug' => 'hardware']);
        }
    }

    public function test_disabled_or_unknown_category_rejected(): void
    {
        $this->category->update(['is_active' => false]);
        $this->loginAs($this->tech);
        foreach ([$this->category->id, 99999999] as $id) {
            $this->postJson(self::ARTICLES, ['category_id' => $id] + $this->payload())
                ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        }
        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    public function test_publication_requires_active_category(): void
    {
        $id = $this->draft();
        $this->category->update(['is_active' => false]);
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['version' => 1, 'status' => 'published'])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_publication_prevents_deactivation(): void
    {
        $this->publish($this->draft());
        $this->patchJson(self::CATEGORIES.'/'.$this->category->id, ['version' => 1, 'is_active' => false])
            ->assertStatus(409);
        $this->assertTrue($this->category->refresh()->is_active);
    }

    public function test_requester_cannot_create_or_edit(): void
    {
        $id = $this->draft();
        $this->loginAs($this->reader);
        $this->postJson(self::ARTICLES, $this->payload())->assertForbidden();
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => 'Changed'])->assertForbidden();
    }

    public function test_technician_can_edit_own_draft(): void
    {
        $id = $this->draft();
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'body' => 'Check power.'])
            ->assertOk()->assertJsonPath('data.body', 'Check power.')
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.can_edit', true);
        $this->assertSame($id, $this->tech->knowledgeArticles()->sole()->id);
    }

    public function test_admin_can_edit_without_taking_authorship(): void
    {
        $id = $this->draft();
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => 'Reviewed'])
            ->assertOk()->assertJsonPath('data.author.id', $this->tech->id)
            ->assertJsonPath('data.last_editor.id', $this->admin->id);
    }

    public function test_unmodified_draft_preserves_version(): void
    {
        $id = $this->draft();
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => $this->payload()['title']])
            ->assertOk()->assertJsonPath('data.version', 1);
    }

    public function test_technician_cannot_read_or_edit_a_different_authors_draft(): void
    {
        $id = $this->draft($this->admin);
        $this->loginAs($this->tech);
        $this->getJson(self::ARTICLES."/$id")->assertNotFound();
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => 'Other'])->assertForbidden();
    }

    public function test_non_admin_cannot_change_status(): void
    {
        $id = $this->draft();
        foreach ([$this->tech, $this->reader] as $user) {
            $this->loginAs($user);
            $this->patchJson(self::ARTICLES."/$id/status", ['status' => 'published', 'version' => 1])
                ->assertForbidden();
        }
    }

    public function test_status_and_authorship_cannot_be_injected(): void
    {
        $this->loginAs($this->tech);
        $this->postJson(self::ARTICLES, $this->payload() + [
            'author_id' => $this->admin->id, 'status' => 'published', 'version' => 99, 'published_by' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors(['author_id', 'status', 'version', 'published_by']);
    }

    public function test_required_fields_and_limits(): void
    {
        $this->loginAs($this->tech);
        $this->postJson(self::ARTICLES, [])->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'summary', 'body', 'category_id']);
        $this->postJson(self::ARTICLES, [
            'title' => str_repeat('t', 181), 'summary' => str_repeat('s', 501),
            'body' => str_repeat('x', 50001), 'category_id' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors(['title', 'summary', 'body', 'category_id']);
    }

    public function test_patch_requires_version_and_changes(): void
    {
        $id = $this->draft();
        $this->patchJson(self::ARTICLES."/$id", ['title' => 'Edited'])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('changes');
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_stale_edit_and_publication_cannot_overwrite_new_work(): void
    {
        $id = $this->draft();
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => 'Latest'])->assertOk();
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id", ['version' => 1, 'title' => 'Older'])->assertStatus(409);
        $this->patchJson(self::ARTICLES."/$id/status", ['version' => 1, 'status' => 'published'])->assertStatus(409);
        $this->assertDatabaseHas('knowledge_articles', ['id' => $id, 'title' => 'Latest', 'status' => 'draft']);
    }

    public function test_status_validation_prevents_content_changes(): void
    {
        $id = $this->draft($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['status' => 'unknown', 'body' => 'Mixed'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'version', 'body']);
    }

    public function test_published_content_is_read_only_until_unpublished(): void
    {
        $id = $this->draft();
        $this->publish($id);
        foreach ([$this->admin, $this->tech] as $user) {
            $this->loginAs($user);
            $this->patchJson(self::ARTICLES."/$id", ['version' => 2, 'title' => 'Bypass'])->assertForbidden();
        }
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['version' => 2, 'status' => 'draft'])
            ->assertOk()->assertJsonPath('data.published_at', null)->assertJsonPath('data.publisher', null);
        $this->loginAs($this->tech);
        $this->patchJson(self::ARTICLES."/$id", ['version' => 3, 'title' => 'Revision'])->assertOk();
    }

    public function test_archive_and_restore_require_review_before_republishing(): void
    {
        $id = $this->draft();
        $this->publish($id);
        $url = self::ARTICLES."/$id/status";
        $this->patchJson($url, ['version' => 2, 'status' => 'archived'])
            ->assertOk()->assertJsonPath('data.status', 'archived');
        $this->assertNotNull(KnowledgeArticle::findOrFail($id)->archived_at);
        $this->patchJson($url, ['version' => 3, 'status' => 'published'])->assertStatus(409);
        $this->patchJson($url, ['version' => 3, 'status' => 'draft'])
            ->assertOk()->assertJsonPath('data.archived_at', null)->assertJsonPath('data.version', 4);
        $this->patchJson($url, ['version' => 4, 'status' => 'published'])->assertOk();
    }

    public function test_same_state_is_a_conflict(): void
    {
        $id = $this->draft($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['version' => 1, 'status' => 'draft'])->assertStatus(409);
    }

    public function test_archive_hides_article_from_author_and_requester(): void
    {
        $id = $this->draft();
        $this->loginAs($this->admin);
        $this->patchJson(self::ARTICLES."/$id/status", ['version' => 1, 'status' => 'archived'])->assertOk();
        $this->getJson(self::ARTICLES.'?status=archived')->assertJsonPath('meta.total', 1);
        foreach ([$this->tech, $this->reader] as $user) {
            $this->loginAs($user);
            $this->getJson(self::ARTICLES."/$id")->assertNotFound();
            $this->getJson(self::ARTICLES.'?status=archived')->assertJsonPath('meta.total', 0);
        }
    }

    public function test_reader_sees_published_content_without_staff_metadata(): void
    {
        $id = $this->draft();
        $this->publish($id);
        $this->loginAs($this->reader);
        $this->getJson(self::ARTICLES."/$id")->assertOk()->assertJsonPath('data.body', $this->payload()['body'])
            ->assertJsonPath('data.can_edit', false)->assertJsonPath('data.can_manage_status', false)
            ->assertJsonMissingPath('data.author')->assertJsonMissingPath('data.last_editor')
            ->assertJsonMissingPath('data.publisher')->assertJsonMissingPath('data.version');
        $this->getJson(self::ARTICLES)->assertOk()->assertJsonMissingPath('data.0.body')
            ->assertJsonMissingPath('data.0.author');
    }

    public function test_search_and_totals_respect_visibility(): void
    {
        $hidden = $this->draft($this->admin, ['body' => 'Internal findings']);
        $this->draft($this->tech, ['summary' => 'Internal draft']);
        $this->publish($this->draft($this->admin, ['title' => 'Internal network']));
        $url = self::ARTICLES.'?search=Internal';
        $this->getJson($url)->assertJsonPath('meta.total', 3);
        $this->loginAs($this->tech);
        $this->getJson($url)->assertJsonPath('meta.total', 2);
        $this->loginAs($this->reader);
        $this->getJson($url)->assertJsonPath('meta.total', 1);
        $this->getJson(self::ARTICLES."/$hidden")->assertNotFound();
        $this->getJson(self::ARTICLES.'?status=draft')->assertJsonPath('meta.total', 0);
    }

    public static function searchFields(): array
    {
        return [['title', 'monitor'], ['summary', 'input'], ['body', 'HDMI']];
    }

    #[DataProvider('searchFields')]
    public function test_search_matches_each_field(string $field, string $term): void
    {
        $id = $this->draft();
        $this->assertStringContainsString($term, $this->payload()[$field]);
        $this->getJson(self::ARTICLES.'?search='.$term)->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_search_treats_percent_and_underscore_literally(): void
    {
        $this->draft();
        $id = $this->draft(null, ['body' => 'Check 50%_load']);
        $this->getJson(self::ARTICLES.'?search=%25_')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    }

    public function test_category_and_status_filters_combine(): void
    {
        $this->draft();
        $this->publish($this->draft(null, ['category_id' => KnowledgeCategory::where('slug', 'software')->sole()->id]));
        $id = $this->draft();
        $this->publish($id);
        $this->getJson(self::ARTICLES.'?status=published&category_id='.$this->category->id)
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    }

    public function test_pagination_has_stable_order_for_tied_times(): void
    {
        $this->freezeTime();
        $first = $this->draft();
        $second = $this->draft();
        $this->getJson(self::ARTICLES.'?per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $second)->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::ARTICLES.'?per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $first)->assertJsonPath('meta.current_page', 2);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->loginAs($this->reader);
        $this->getJson(self::ARTICLES.'?page=0&per_page=51&status=removed&category_id=0&search='.str_repeat('a', 101))
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'status', 'category_id', 'search']);
    }

    public function test_hard_delete_is_unavailable(): void
    {
        $id = $this->draft($this->admin);
        $this->deleteJson(self::ARTICLES."/$id")->assertStatus(405);
        $this->deleteJson(self::CATEGORIES.'/'.$this->category->id)->assertStatus(405);
    }
}
