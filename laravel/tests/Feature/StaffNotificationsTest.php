<?php

namespace Tests\Feature;

use App\Application\Notifications\NotificationPresentation;
use App\Models\Contact;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StaffNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.database.writes_enabled' => false,
            'legacy.database.read_only' => true,
        ]);
        DB::purge('legacy');
        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->string('firstname')->default('Staff');
            $table->string('lastname')->default('Member');
            $table->string('email')->default('staff@example.test');
            $table->string('password')->default('unused');
            $table->boolean('admin')->default(false);
            $table->boolean('is_not_staff')->default(false);
        });
        Schema::connection('legacy')->create('staff_permissions', function (Blueprint $table): void {
            $table->unsignedInteger('staff_id');
            $table->string('feature');
            $table->string('capability');
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name');
            $table->string('value');
        });
        Schema::connection('legacy')->create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('isread')->default(0);
            $table->boolean('isread_inline')->default(false);
            $table->dateTime('date')->default('2026-12-08 10:00:00');
            $table->text('description');
            $table->integer('fromuserid')->default(0);
            $table->integer('fromclientid')->default(0);
            $table->string('from_fullname')->default('');
            $table->integer('touserid');
            $table->integer('fromcompany')->nullable();
            $table->text('link')->nullable();
            $table->text('additional_data')->nullable();
        });
    }

    public function test_guests_and_customer_contacts_cannot_read_or_mutate_staff_notifications(): void
    {
        $this->get('/admin/notifications')->assertRedirect(route('staff.login'));
        $contact = new Contact;
        $contact->forceFill(['id' => 1, 'userid' => 1]);
        $this->actingAs($contact, 'client')->get('/admin/notifications')->assertRedirect(route('staff.login'));
        $this->postJson('/admin/notifications/1/read')->assertUnauthorized();
    }

    public function test_inbox_is_recipient_scoped_even_for_administrators_and_get_never_marks_read(): void
    {
        $staff = $this->staff(true);
        $id = $this->notification($staff, ['description' => 'Own message']);
        $other = $this->notification($this->staff(), ['description' => 'Other private message']);
        $this->actingAs($staff, 'staff')->get('/admin/notifications')->assertOk()
            ->assertSee('Own message')->assertDontSee('Other private message')->assertSee('1 unread')
            ->assertSee('aria-label="Notifications, 1 new"', false)->assertDontSee('Mark all as read');
        $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 0, 'isread_inline' => 0], 'legacy');
        $this->enableWrites();
        $this->post('/admin/notifications/'.$other.'/read')->assertNotFound();
        $this->post('/admin/misc/set_notification_read_inline/'.$other)->assertNotFound();
        $this->post('/admin/misc/set_desktop_notification_read/'.$other)->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $other, 'isread' => 0, 'isread_inline' => 0], 'legacy');
    }

    public function test_read_filters_pagination_and_latest_first_order(): void
    {
        $staff = $this->staff();
        $this->notification($staff, ['description' => 'Read message', 'isread_inline' => 1]);
        for ($i = 1; $i <= 26; $i++) {
            $this->notification($staff, ['description' => 'Unread message '.$i]);
        }
        $this->actingAs($staff, 'staff')->get('/admin/notifications?status=unread')->assertOk()
            ->assertSee('26 unread')->assertDontSee('Read message')->assertSeeInOrder(['Unread message 26', 'Unread message 25'])
            ->assertSee('status=unread', false)->assertSee('page=2', false);
        $this->get('/admin/notifications?status=read')->assertOk()->assertSee('Read message')->assertDontSee('Unread message');
        $this->get('/admin/notifications?status=wrong')->assertSessionHasErrors('status');
        $this->get('/admin/notifications?status[]=unread')->assertSessionHasErrors('status');
    }

    public function test_each_read_operation_requires_the_global_write_gate_and_uses_post(): void
    {
        $staff = $this->staff();
        $id = $this->notification($staff);
        $this->actingAs($staff, 'staff');
        foreach (['/admin/notifications/'.$id.'/read', '/admin/misc/set_notifications_read',
            '/admin/misc/set_notification_read_inline/'.$id, '/admin/misc/set_desktop_notification_read/'.$id,
            '/admin/misc/mark_all_notifications_as_read_inline'] as $url) {
            $this->get($url)->assertMethodNotAllowed();
            $this->post($url)->assertStatus(503);
        }
        config(['legacy.database.writes_enabled' => true]);
        $this->post('/admin/notifications/'.$id.'/read')->assertStatus(503);
        config(['legacy.database.read_only' => false]);
        $this->post('/admin/notifications/'.$id.'/read')->assertRedirect(route('staff.notifications.index'));
        $this->postJson('/admin/notifications/'.$id.'/read')->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 1, 'isread_inline' => 1], 'legacy');
    }

    public function test_legacy_seen_and_inline_states_remain_independent(): void
    {
        $this->enableWrites();
        $staff = $this->staff();
        $id = $this->notification($staff);
        $other = $this->notification($this->staff());
        $this->actingAs($staff, 'staff')->postJson('/admin/misc/set_notifications_read')->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 1, 'isread_inline' => 0], 'legacy');
        $this->postJson('/admin/misc/set_notification_read_inline/'.$id)->assertOk();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 1, 'isread_inline' => 1], 'legacy');
        $next = $this->notification($staff);
        $this->post('/admin/misc/set_notification_read_inline/'.$next)->assertRedirect();
        $this->assertDatabaseHas('notifications', ['id' => $next, 'isread' => 0, 'isread_inline' => 1], 'legacy');
        $this->get('/admin/notifications')->assertOk()->assertSee('0 unread')->assertSee('Mark all as read');
        $this->assertDatabaseHas('notifications', ['id' => $other, 'isread' => 0, 'isread_inline' => 0], 'legacy');
    }

    public function test_mark_all_groups_unread_conditions_under_the_recipient_and_is_idempotent(): void
    {
        $this->enableWrites();
        $staff = $this->staff();
        $first = $this->notification($staff, ['isread' => 1]);
        $second = $this->notification($staff, ['isread_inline' => 1]);
        $other = $this->notification($this->staff(), ['isread' => 1]);
        $this->actingAs($staff, 'staff')->post('/admin/misc/mark_all_notifications_as_read_inline')->assertRedirect();
        $this->postJson('/admin/misc/mark_all_notifications_as_read_inline')->assertOk();
        foreach ([$first, $second] as $id) {
            $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 1, 'isread_inline' => 1], 'legacy');
        }
        $this->assertDatabaseHas('notifications', ['id' => $other, 'isread' => 1, 'isread_inline' => 0], 'legacy');
        $this->get('/admin/notifications?status=unread')->assertOk()->assertSee('No notifications found.');
    }

    public function test_notification_text_is_translated_and_escaped_with_safe_related_links(): void
    {
        $staff = $this->staff();
        $this->notification($staff, [
            'description' => 'not_goal_message_success',
            'additional_data' => serialize(['Income <script>alert(1)</script>', 100, 101.25, '2026-12-01', '2026-12-08']),
            'link' => '#taskid=19', 'fromuserid' => 2, 'from_fullname' => '<img src=x onerror=alert(2)>',
        ]);
        $this->actingAs($staff, 'staff')->get('/admin/notifications')->assertOk()
            ->assertSee('Congratulations! We achieved new goal.')->assertSee('101.25')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('&lt;img src=x onerror=alert(2)&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x onerror=alert(2)>', false)
            ->assertSee('href="'.route('staff.tasks.show', 19).'"', false);
    }

    public function test_notification_read_posts_are_csrf_protected(): void
    {
        $this->enableWrites();
        $staff = $this->staff();
        $id = $this->notification($staff);
        $this->actingAs($staff, 'staff');
        $this->app->instance('env', 'local');
        try {
            $this->post('/admin/notifications/'.$id.'/read')->assertStatus(419);
            $this->assertDatabaseHas('notifications', ['id' => $id, 'isread' => 0], 'legacy');
            $this->withSession(['_token' => 'valid-token'])->post('/admin/notifications/'.$id.'/read', ['_token' => 'valid-token'])->assertRedirect();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_malformed_nested_and_object_serialized_data_never_instantiates_objects(): void
    {
        NotificationWakeupProbe::$awakened = false;
        $presentation = app(NotificationPresentation::class);
        foreach (['broken', serialize([new NotificationWakeupProbe]), serialize([['nested']]),
            'a:1:{i:0;R:1;}', 'a:1:{i:0;s:200:"short";}', str_repeat('x', 16385),
            serialize(new NotificationWakeupProbe)] as $data) {
            $result = $presentation->forNotification((object) ['description' => 'not_goal_message_success', 'additional_data' => $data, 'link' => null]);
            $this->assertTrue($result['details_unavailable']);
            $this->assertStringContainsString('Congratulations!', $result['message']);
        }
        $this->assertFalse(NotificationWakeupProbe::$awakened);
        $staff = $this->staff();
        $this->notification($staff, ['description' => 'not_goal_message_success', 'additional_data' => 'broken']);
        $this->actingAs($staff, 'staff')->get('/admin/notifications')->assertOk()->assertSee('Some notification details are unavailable.');
    }

    public function test_scalar_data_handles_utf8_quotes_and_language_markers_and_unknown_modules(): void
    {
        $message = app(NotificationPresentation::class)->forNotification((object) [
            'description' => 'not_unknown_module', 'link' => null,
            'additional_data' => serialize(['München "quoted"', '<lang>project_status_2</lang>', 12, 1.5, false, true, null]),
        ]);
        $this->assertSame('Unknown Module: München "quoted" · Project Status 2 · 12 · 1.5 ·  · 1 · ', $message['message']);
        $this->assertFalse($message['details_unavailable']);
    }

    #[DataProvider('unsafeLinks')]
    public function test_unmapped_or_unsafe_legacy_links_are_not_clickable(string $link): void
    {
        $this->assertNull(app(NotificationPresentation::class)->url($link));
    }

    /** @return array<string, array{string}> */
    public static function unsafeLinks(): array
    {
        return [
            'absolute URL' => ['https://example.test/admin/tasks/task/1'],
            'protocol relative' => ['//example.test/path'],
            'script scheme' => ['javascript:alert(1)'],
            'traversal' => ['projects/view/../delete/1'],
            'mutating legacy GET' => ['goals/delete/1'],
            'query suffix' => ['tasks/task/1?next=//example.test'],
            'encoded slash' => ['tasks/task/%2f%2fexample.test'],
            'control characters' => ["tasks/task/1\n"],
            'unmigrated calendar' => ['utilities/calendar?eventid=2'],
        ];
    }

    private function enableWrites(): void
    {
        config(['legacy.database.writes_enabled' => true, 'legacy.database.read_only' => false]);
    }

    private function staff(bool $admin = false): Staff
    {
        return Staff::query()->findOrFail(DB::connection('legacy')->table('staff')->insertGetId(['admin' => $admin]));
    }

    /** @param array<string, mixed> $values */
    private function notification(Staff $staff, array $values = []): int
    {
        return DB::connection('legacy')->table('notifications')->insertGetId(array_replace([
            'description' => 'A notification', 'touserid' => $staff->getKey(),
        ], $values));
    }
}

final class NotificationWakeupProbe
{
    public static bool $awakened = false;

    public function __wakeup(): void
    {
        self::$awakened = true;
    }
}
