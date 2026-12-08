<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KnowledgeBaseArticleManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true,
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => true,
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('active');
            $table->boolean('admin');
            $table->boolean('two_factor_auth_enabled');
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('active');
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->integer('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('knowledge_base_groups', function (Blueprint $table): void {
            $table->increments('groupid');
            $table->text('name');
            $table->string('group_slug', 300)->nullable();
            $table->text('description')->nullable();
            $table->boolean('active');
            $table->string('color', 10)->nullable();
            $table->integer('group_order')->default(0);
        });
        Schema::connection('legacy')->create('knowledge_base', function (Blueprint $table): void {
            $table->increments('articleid');
            $table->integer('articlegroup');
            $table->text('subject');
            $table->text('description');
            $table->text('slug');
            $table->boolean('active');
            $table->dateTime('datecreated');
            $table->integer('article_order')->default(0);
            $table->boolean('staff_article')->default(false);
        });
        Schema::connection('legacy')->create('knowedge_base_article_feedback', function (Blueprint $table): void {
            $table->increments('articleanswerid');
            $table->integer('articleid');
            $table->integer('answer');
            $table->string('ip', 40);
            $table->dateTime('date');
        });
        Schema::connection('legacy')->create('views_tracking', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('rel_id');
            $table->string('rel_type', 40);
            $table->dateTime('date');
            $table->string('view_ip', 40);
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });

        DB::connection('legacy')->table('options')->insert([
            ['name' => 'use_knowledge_base', 'value' => '1'],
            ['name' => 'knowledge_base_without_registration', 'value' => '1'],
        ]);
    }

    public function test_admin_article_crud_purifies_html_generates_legacy_slug_and_logs(): void
    {
        $admin = $this->staff();
        $group = $this->group();

        $this->actingAs($admin, 'staff')->post('/admin/knowledge_base/article', [
            'subject' => 'Getting Started',
            'articlegroup' => $group->getKey(),
            'description' => '<p>Safe <strong>content</strong></p><script>alert(1)</script>',
        ])->assertRedirect('/admin/knowledge_base/article/1');

        $article = KnowledgeBaseArticle::query()->firstOrFail();
        $this->assertSame('getting-started', $article->slug);
        $this->assertStringContainsString('<strong>content</strong>', $article->description);
        $this->assertStringNotContainsString('<script', $article->description);
        $this->assertDatabaseHas('activity_log', ['description' => 'New Article Added [ArticleID: 1 GroupID: 1]'], 'legacy');

        $this->post('/admin/knowledge_base/article/1', [
            'subject' => 'Updated', 'slug' => 'updated', 'articlegroup' => 1,
            'description' => '<p>Updated</p>', 'staff_article' => '1', 'disabled' => '1',
        ])->assertSessionHas('status', 'Knowledge-base article updated.');
        $this->assertDatabaseHas('knowledge_base', ['articleid' => 1, 'slug' => 'updated', 'active' => 0, 'staff_article' => 1], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Article Updated [ArticleID: 1]'], 'legacy');
    }

    public function test_capabilities_and_write_gate_protect_article_workflow(): void
    {
        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/knowledge_base')->assertForbidden();
        $this->permission($staff, 'view');
        $this->get('/admin/knowledge_base')->assertOk();
        $this->get('/admin/knowledge_base/article')->assertForbidden();

        $admin = $this->staff();
        config(['legacy.database.writes_enabled' => false]);
        $this->actingAs($admin, 'staff')->post('/admin/knowledge_base/article', [
            'subject' => 'Blocked', 'articlegroup' => $this->group()->getKey(),
        ])->assertStatus(503);
    }

    public function test_public_catalog_access_and_audience_filters_match_legacy_options(): void
    {
        $active = $this->group('Public', true);
        $hiddenGroup = $this->group('Hidden category', false);
        $this->article($active, 'Public answer');
        $this->article($active, 'Internal answer', true, true);
        $this->article($active, 'Disabled answer', false);
        $this->article($hiddenGroup, 'Hidden group answer');

        $this->get('/knowledge-base')->assertOk()->assertSee('Public answer')->assertDontSee('Internal answer')->assertDontSee('Disabled answer')->assertDontSee('Hidden group answer');
        $this->get('/knowledge-base/search?q=Public')->assertOk()->assertSee('Public answer');
        $this->get('/knowledge-base/article/public-answer')->assertOk()->assertSee('Public answer');
        $this->get('/knowledge-base/article/internal-answer')->assertNotFound();

        DB::connection('legacy')->table('options')->where('name', 'knowledge_base_without_registration')->update(['value' => '0']);
        $this->get('/knowledge-base')->assertRedirect(route('client.login'));
        $this->actingAs($this->contact(), 'client')->get('/knowledge-base')->assertOk();

        DB::connection('legacy')->table('options')->where('name', 'use_knowledge_base')->update(['value' => '0']);
        $this->actingAs($this->contact(), 'client')->get('/knowledge-base')->assertNotFound();
        $this->actingAs($this->staff(), 'staff')->get('/knowledge-base')->assertOk();
    }

    public function test_view_tracking_is_hourly_global_and_skips_staff_and_bitly(): void
    {
        $article = $this->article($this->group(), 'Tracked');
        $this->get('/knowledge-base/article/'.$article->slug)->assertOk();
        $this->get('/knowledge-base/article/'.$article->slug)->assertOk();
        $this->assertDatabaseCount('views_tracking', 1, 'legacy');

        DB::connection('legacy')->table('views_tracking')->update(['date' => now()->subHours(2)]);
        $this->get('/knowledge-base/article/'.$article->slug)->assertOk();
        $this->assertDatabaseCount('views_tracking', 2, 'legacy');

        DB::connection('legacy')->table('views_tracking')->update(['date' => now()->subHours(2)]);
        $this->withHeader('User-Agent', 'BitlyBot')->get('/knowledge-base/article/'.$article->slug)->assertOk();
        $this->actingAs($this->staff(), 'staff')->get('/admin/knowledge_base/view/'.$article->slug)->assertOk();
        $this->assertDatabaseCount('views_tracking', 2, 'legacy');
    }

    public function test_feedback_allows_only_one_vote_per_article_ip_each_day(): void
    {
        $article = $this->article($this->group(), 'Vote');
        $payload = ['articleid' => $article->getKey(), 'answer' => '1'];
        $this->postJson('/knowledge-base/add_kb_answer', $payload)->assertOk()->assertJson(['success' => true]);
        $this->postJson('/knowledge-base/add_kb_answer', $payload)->assertOk()->assertJson(['success' => false]);
        $this->assertDatabaseCount('knowedge_base_article_feedback', 1, 'legacy');
        DB::connection('legacy')->table('knowedge_base_article_feedback')->update(['date' => now()->subDays(2)]);
        $this->postJson('/knowledge-base/add_kb_answer', $payload)->assertOk()->assertJson(['success' => true]);
    }

    public function test_status_ordering_and_delete_cleanup_preserve_legacy_side_effects(): void
    {
        $admin = $this->staff();
        $firstGroup = $this->group('First');
        $secondGroup = $this->group('Second');
        $article = $this->article($firstGroup, 'Organize');
        DB::connection('legacy')->table('knowedge_base_article_feedback')->insert(['articleid' => $article->getKey(), 'answer' => 1, 'ip' => '127.0.0.1', 'date' => now()]);
        DB::connection('legacy')->table('views_tracking')->insert(['rel_id' => $article->getKey(), 'rel_type' => 'kb_article', 'date' => now(), 'view_ip' => '127.0.0.1']);

        $this->actingAs($admin, 'staff')->postJson('/admin/knowledge_base/change_article_status/'.$article->getKey(), ['status' => false])->assertOk();
        $this->postJson('/admin/knowledge_base/update_kan_ban', ['groupid' => $secondGroup->getKey(), 'order' => [[$article->getKey(), 7]]])->assertOk();
        $this->postJson('/admin/knowledge_base/update_groups_order', ['order' => [[$firstGroup->getKey(), 9], [$secondGroup->getKey(), 1]]])->assertOk();
        $this->assertDatabaseHas('knowledge_base', ['articleid' => $article->getKey(), 'active' => 0, 'articlegroup' => $secondGroup->getKey(), 'article_order' => 7], 'legacy');

        $this->delete('/admin/knowledge_base/delete_article/'.$article->getKey())->assertSessionHas('status', 'Knowledge-base article deleted.');
        $this->assertDatabaseMissing('knowedge_base_article_feedback', ['articleid' => $article->getKey()], 'legacy');
        $this->assertDatabaseMissing('views_tracking', ['rel_type' => 'kb_article', 'rel_id' => $article->getKey()], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Article Deleted [ArticleID: '.$article->getKey().']'], 'legacy');
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill(['firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid().'@test.local', 'password' => Hash::make('x'), 'active' => 1, 'admin' => $admin, 'two_factor_auth_enabled' => 0])->save();

        return $staff;
    }

    private function contact(): Contact
    {
        $contact = new Contact;
        $contact->forceFill(['userid' => 1, 'firstname' => 'Client', 'lastname' => 'User', 'email' => uniqid().'@test.local', 'password' => Hash::make('x'), 'active' => 1])->save();

        return $contact;
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'knowledge_base', 'capability' => $capability]);
    }

    private function group(string $name = 'General', bool $active = true): KnowledgeBaseGroup
    {
        $group = new KnowledgeBaseGroup;
        $group->forceFill(['name' => $name, 'group_slug' => str($name)->slug(), 'description' => '', 'active' => $active, 'color' => '#28B8DA', 'group_order' => 1])->save();

        return $group;
    }

    private function article(KnowledgeBaseGroup $group, string $subject, bool $active = true, bool $staffOnly = false): KnowledgeBaseArticle
    {
        $article = new KnowledgeBaseArticle;
        $article->forceFill(['articlegroup' => $group->getKey(), 'subject' => $subject, 'description' => '<p>'.$subject.'</p>', 'slug' => str($subject)->slug(), 'active' => $active, 'datecreated' => now(), 'article_order' => 0, 'staff_article' => $staffOnly])->save();

        return $article;
    }
}
