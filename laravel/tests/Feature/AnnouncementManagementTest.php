<?php

namespace Tests\Feature;

use App\Application\Announcements\InitializeAnnouncementDismissals;
use App\Events\AnnouncementCreated;
use App\Events\AnnouncementDeleted;
use App\Events\AnnouncementUpdated;
use App\Models\Announcement;
use App\Models\Contact;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnnouncementManagementTest extends TestCase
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
            $table->boolean('active')->default(true);
            $table->boolean('admin')->default(false);
            $table->boolean('is_not_staff')->default(false);
            $table->boolean('two_factor_auth_enabled')->default(false);
        });
        Schema::connection('legacy')->create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('userid');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('password');
            $table->boolean('active')->default(true);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->integer('staff_id');
            $table->string('feature', 40);
            $table->string('capability', 100);
        });
        Schema::connection('legacy')->create('announcements', function (Blueprint $table): void {
            $table->increments('announcementid');
            $table->string('name', 300);
            $table->text('message')->nullable();
            $table->boolean('showtousers');
            $table->boolean('showtostaff');
            $table->boolean('showname');
            $table->dateTime('dateadded');
            $table->string('userid', 100);
        });
        Schema::connection('legacy')->create('dismissed_announcements', function (Blueprint $table): void {
            $table->increments('dismissedannouncementid');
            $table->integer('announcementid');
            $table->boolean('staff');
            $table->integer('userid');
        });
        Schema::connection('legacy')->create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('description');
            $table->dateTime('date');
            $table->string('staffid')->nullable();
        });
    }

    public function test_staff_index_requires_login_and_filters_nonadmin_audience(): void
    {
        $this->announcement('Staff notice', true, false);
        $this->announcement('Admin only', false, false);
        $this->get('/admin/announcements')->assertRedirect(route('staff.login'));

        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/announcements')
            ->assertOk()->assertSee('Staff notice')->assertDontSee('Admin only');
        $this->actingAs($this->staff(), 'staff')->get('/admin/announcements')
            ->assertOk()->assertSee('Staff notice')->assertSee('Admin only');
    }

    public function test_only_administrator_can_create_update_and_delete(): void
    {
        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/announcements/announcement')->assertForbidden();
        $this->post('/admin/announcements/announcement', ['name' => 'Denied'])->assertForbidden();

        $announcement = $this->announcement('Existing');
        $this->delete('/admin/announcements/delete/'.$announcement->getKey())->assertForbidden();
    }

    public function test_administrator_crud_sanitizes_html_logs_and_dispatches_events(): void
    {
        Event::fake([AnnouncementCreated::class, AnnouncementUpdated::class, AnnouncementDeleted::class]);
        $admin = $this->staff();
        $this->actingAs($admin, 'staff')->post('/admin/announcements/announcement', [
            'name' => 'Launch',
            'message' => '<p>Hello <strong>team</strong></p><script>alert(1)</script>',
            'showtostaff' => '1',
            'showtousers' => '1',
            'showname' => '1',
        ])->assertRedirect('/admin/announcements/view/1');

        $announcement = Announcement::query()->firstOrFail();
        $this->assertStringContainsString('<strong>team</strong>', $announcement->message);
        $this->assertStringNotContainsString('<script', $announcement->message);
        $this->assertSame('Staff User', $announcement->userid);
        $this->assertDatabaseHas('activity_log', ['description' => 'New Announcement Added [Launch]'], 'legacy');
        Event::assertDispatched(AnnouncementCreated::class, fn ($event): bool => $event->announcementId === 1);

        $this->post('/admin/announcements/announcement/1', [
            'name' => 'Updated', 'message' => '<p>Safe</p>', 'showtostaff' => '1',
        ])->assertSessionHas('status', 'Announcement updated successfully.');
        $this->assertDatabaseHas('announcements', ['announcementid' => 1, 'name' => 'Updated', 'showtousers' => 0], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Announcement Updated [Updated]'], 'legacy');
        Event::assertDispatched(AnnouncementUpdated::class);

        DB::connection('legacy')->table('dismissed_announcements')->insert(['announcementid' => 1, 'staff' => 1, 'userid' => $admin->getKey()]);
        $this->delete('/admin/announcements/delete/1')->assertSessionHas('status', 'Announcement deleted.');
        $this->assertDatabaseMissing('dismissed_announcements', ['announcementid' => 1], 'legacy');
        $this->assertDatabaseHas('activity_log', ['description' => 'Announcement Deleted [1]'], 'legacy');
        Event::assertDispatched(AnnouncementDeleted::class);
    }

    public function test_staff_view_and_dismissal_enforce_audience_and_are_idempotent(): void
    {
        $visible = $this->announcement('Visible', true);
        $hidden = $this->announcement('Hidden', false);
        $staff = $this->staff(false);
        $this->actingAs($staff, 'staff')->get('/admin/announcements/view/'.$visible->getKey())->assertOk();
        $this->get('/admin/announcements/view/'.$hidden->getKey())->assertNotFound();

        $this->post('/admin/misc/dismiss_announcement/'.$visible->getKey())->assertSessionHas('status', 'Announcement dismissed.');
        $this->post('/admin/misc/dismiss_announcement/'.$visible->getKey())->assertSessionHas('status', 'Announcement dismissed.');
        $this->assertCount(1, DB::connection('legacy')->table('dismissed_announcements')->get());
        $this->post('/admin/misc/dismiss_announcement/'.$hidden->getKey())->assertNotFound();
    }

    public function test_client_list_view_and_dismissal_enforce_client_audience(): void
    {
        $visible = $this->announcement('<script>Client</script>', false, true, '<p>Welcome</p>');
        $hidden = $this->announcement('Staff only', true, false);
        $contact = $this->contact();

        $this->actingAs($contact, 'client')->get('/clients/announcements')
            ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee($visible->name, false)->assertDontSee('Staff only');
        $this->get('/clients/announcement/'.$visible->getKey())->assertOk()->assertSee('<p>Welcome</p>', false);
        $this->get('/clients/announcement/'.$hidden->getKey())->assertNotFound();
        $this->post('/clients/dismiss_announcement/'.$visible->getKey())->assertSessionHas('status', 'Announcement dismissed.');
        $this->assertDatabaseHas('dismissed_announcements', ['announcementid' => $visible->getKey(), 'staff' => 0, 'userid' => $contact->getKey()], 'legacy');
    }

    public function test_login_initialization_dismisses_all_visible_announcements_except_latest(): void
    {
        $first = $this->announcement('First', true, true);
        $second = $this->announcement('Second', true, true);
        $latest = $this->announcement('Latest', true, true);

        app(InitializeAnnouncementDismissals::class)->handle(9, true);
        app(InitializeAnnouncementDismissals::class)->handle(9, true);

        $rows = DB::connection('legacy')->table('dismissed_announcements')->where(['staff' => 1, 'userid' => 9])->pluck('announcementid')->all();
        $this->assertEqualsCanonicalizing([$first->getKey(), $second->getKey()], $rows);
        $this->assertNotContains($latest->getKey(), $rows);
    }

    public function test_write_gate_blocks_all_announcement_mutations(): void
    {
        $announcement = $this->announcement('Blocked', true, true);
        config(['legacy.database.writes_enabled' => false]);
        $this->actingAs($this->staff(), 'staff')->post('/admin/announcements/announcement', ['name' => 'No'])->assertStatus(503);
        $this->delete('/admin/announcements/delete/'.$announcement->getKey())->assertStatus(503);
        $this->post('/admin/misc/dismiss_announcement/'.$announcement->getKey())->assertStatus(503);
        $this->actingAs($this->contact(), 'client')->post('/clients/dismiss_announcement/'.$announcement->getKey())->assertStatus(503);
    }

    private function announcement(string $name, bool $staff = true, bool $clients = false, string $message = '<p>Message</p>'): Announcement
    {
        $announcement = new Announcement;
        $announcement->forceFill([
            'name' => $name, 'message' => $message, 'showtostaff' => $staff, 'showtousers' => $clients,
            'showname' => true, 'dateadded' => now(), 'userid' => 'Author',
        ])->save();

        return $announcement;
    }

    private function staff(bool $admin = true): Staff
    {
        $staff = new Staff;
        $staff->forceFill([
            'firstname' => 'Staff', 'lastname' => 'User', 'email' => uniqid('staff-', true).'@example.com',
            'password' => Hash::make('password'), 'active' => true, 'admin' => $admin,
            'is_not_staff' => false, 'two_factor_auth_enabled' => false,
        ])->save();

        return $staff;
    }

    private function contact(): Contact
    {
        $contact = new Contact;
        $contact->forceFill([
            'userid' => 1, 'firstname' => 'Client', 'lastname' => 'User', 'email' => uniqid('client-', true).'@example.com',
            'password' => Hash::make('password'), 'active' => true,
        ])->save();

        return $contact;
    }
}
