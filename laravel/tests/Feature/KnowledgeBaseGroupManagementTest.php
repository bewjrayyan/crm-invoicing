<?php

namespace Tests\Feature;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KnowledgeBaseGroupManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'], 'legacy.database.read_only' => false, 'legacy.database.writes_enabled' => true]);
        DB::purge('legacy');
        Schema::connection('legacy')->create('staff', function (Blueprint $t): void {
            $t->increments('staffid');
            $t->string('firstname');
            $t->string('lastname');
            $t->string('email');
            $t->string('password');
            $t->boolean('active');
            $t->boolean('admin');
            $t->boolean('two_factor_auth_enabled');
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $t): void {
            $t->integer('staff_id');
            $t->string('feature');
            $t->string('capability');
        });
        Schema::connection('legacy')->create('knowledge_base_groups', function (Blueprint $t): void {
            $t->increments('groupid');
            $t->text('name');
            $t->string('group_slug', 300)->nullable();
            $t->text('description')->nullable();
            $t->boolean('active');
            $t->string('color', 10)->nullable();
            $t->integer('group_order')->default(0);
        });
        Schema::connection('legacy')->create('knowledge_base', function (Blueprint $t): void {
            $t->increments('articleid');
            $t->integer('articlegroup');
            $t->text('subject');
            $t->text('description');
            $t->text('slug');
            $t->boolean('active');
            $t->dateTime('datecreated');
            $t->integer('article_order');
            $t->boolean('staff_article');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $t): void {
            $t->increments('id');
            $t->text('description');
            $t->dateTime('date');
            $t->string('staffid')->nullable();
        });
    }

    public function test_capabilities_protect_group_workflow(): void
    {
        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/knowledge_base/manage_groups')->assertForbidden();
        $this->permission($staff, 'view');
        $this->get('/admin/knowledge_base/manage_groups')->assertOk();
        $this->post('/admin/knowledge_base/group', ['name' => 'Denied', 'group_order' => 1])->assertForbidden();
    }

    public function test_create_update_and_slug_compatibility(): void
    {
        $admin = $this->staff();
        $this->actingAs($admin, 'staff')->post('/admin/knowledge_base/group', ['name' => 'Getting Started', 'color' => '#123ABC', 'description' => '<script>x</script>', 'group_order' => 1])->assertSessionHas('status', 'Knowledge-base group added.');
        $this->post('/admin/knowledge_base/group', ['name' => 'Getting Started', 'group_order' => 2])->assertSessionHas('status');
        $this->assertDatabaseHas('knowledge_base_groups', ['group_slug' => 'getting-started'], 'legacy');
        $this->assertDatabaseHas('knowledge_base_groups', ['group_slug' => 'getting-started-2'], 'legacy');
        $group = KnowledgeBaseGroup::query()->firstOrFail();
        $this->post('/admin/knowledge_base/group/'.$group->getKey(), ['name' => 'Basics', 'group_slug' => 'basics', 'group_order' => 3, 'disabled' => 1])->assertSessionHas('status', 'Knowledge-base group updated.');
        $this->assertDatabaseHas('knowledge_base_groups', ['groupid' => 1, 'name' => 'Basics', 'group_slug' => 'basics', 'active' => 0], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Article Group Updated [GroupID: 1]'], 'legacy');
    }

    public function test_delete_is_reference_protected_then_logs_exact_legacy_message(): void
    {
        $admin = $this->staff();
        $group = $this->group();
        $article = new KnowledgeBaseArticle;
        $article->forceFill(['articlegroup' => $group->getKey(), 'subject' => 'A', 'description' => 'D', 'slug' => 'a', 'active' => 1, 'datecreated' => now(), 'article_order' => 0, 'staff_article' => 0])->save();
        $this->actingAs($admin, 'staff')->delete('/admin/knowledge_base/delete_group/'.$group->getKey())->assertSessionHas('warning');
        $article->delete();
        $this->delete('/admin/knowledge_base/delete_group/'.$group->getKey())->assertSessionHas('status', 'Knowledge-base group deleted.');
        $this->assertDatabaseHas('activity_log', ['description' => 'Knowledge Base Group Deleted'], 'legacy');
    }

    public function test_output_is_escaped_and_write_gate_applies(): void
    {
        $group = $this->group('<script>alert(1)</script>');
        $admin = $this->staff();
        $this->actingAs($admin, 'staff')->get('/admin/knowledge_base/manage_groups')->assertSee('&lt;script&gt;', false)->assertDontSee($group->name, false);
        config(['legacy.database.writes_enabled' => false]);
        $this->post('/admin/knowledge_base/group', ['name' => 'No', 'group_order' => 1])->assertStatus(503);
    }

    private function staff(bool $admin = true): Staff
    {
        $s = new Staff;
        $s->forceFill(['firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid().'@test.local', 'password' => Hash::make('x'), 'active' => 1, 'admin' => $admin, 'two_factor_auth_enabled' => 0])->save();

        return $s;
    }

    private function permission(Staff $staff, string $capability): void
    {
        DB::connection('legacy')->table('staff_permissions')->insert(['staff_id' => $staff->getKey(), 'feature' => 'knowledge_base', 'capability' => $capability]);
    }

    private function group(string $name = 'General'): KnowledgeBaseGroup
    {
        $g = new KnowledgeBaseGroup;
        $g->forceFill(['name' => $name, 'group_slug' => 'general', 'description' => '', 'active' => 1, 'color' => '#28B8DA', 'group_order' => 1])->save();

        return $g;
    }
}
