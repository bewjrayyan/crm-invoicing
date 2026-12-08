<?php

namespace Tests\Feature;

use App\Application\Notifications\NotificationPresentation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class GoalsNotificationDeliveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => true,
            'legacy.database.writes_enabled' => false,
            'legacy.goals.notification_delivery_enabled' => false,
        ]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('goals', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject');
            $table->text('description');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('goal_type');
            $table->unsignedInteger('contract_type')->default(0);
            $table->unsignedInteger('achievement');
            $table->boolean('notify_when_fail')->default(true);
            $table->boolean('notify_when_achieve')->default(true);
            $table->boolean('notified')->default(false);
            $table->unsignedInteger('staff_id')->default(0);
        });
        Schema::connection('legacy')->create('options', function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->dateTime('datecreated');
            $table->unsignedInteger('leadid')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('staff', function (Blueprint $table): void {
            $table->increments('staffid');
            $table->boolean('active')->default(true);
            $table->boolean('is_not_staff')->default(false);
        });
        Schema::connection('legacy')->create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('isread')->default(0);
            $table->boolean('isread_inline')->default(false);
            $table->dateTime('date');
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

    public function test_delivery_is_opt_in_atomic_and_idempotent(): void
    {
        $this->enableDelivery();
        $this->goal(['achievement' => 2]);
        $this->goal(['achievement' => 3, 'end_date' => '2026-12-07']);
        DB::connection('legacy')->table('clients')->insert([
            ['datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 9],
            ['datecreated' => '2026-12-05 10:00:00', 'leadid' => null, 'addedfrom' => 9],
        ]);
        DB::connection('legacy')->table('staff')->insert([
            ['staffid' => 5, 'active' => 1, 'is_not_staff' => 0],
            ['staffid' => 6, 'active' => 0, 'is_not_staff' => 0],
            ['staffid' => 7, 'active' => 1, 'is_not_staff' => 1],
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'goals_notification_owner', 'value' => 'laravel'],
            ['name' => 'dateformat', 'value' => 'd/m/Y|d/m/Y'],
        ]);

        $this->runDelivery();

        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 1], 'legacy');
        $this->assertDatabaseHas('goals', ['id' => 2, 'notified' => 1], 'legacy');
        $this->assertDatabaseCount('notifications', 2, 'legacy');
        $notifications = DB::connection('legacy')->table('notifications')->orderBy('id')->get();
        $notification = $notifications[0];
        $this->assertSame(5, (int) $notification->touserid);
        $this->assertSame('not_goal_message_success', $notification->description);
        $this->assertSame(1, (int) $notification->fromcompany);
        $this->assertSame(
            serialize(['Increase Customer Number', 2, 2.0, '01/12/2026', '08/12/2026']),
            $notification->additional_data,
        );

        $presentation = app(NotificationPresentation::class)->forNotification($notification);
        $this->assertFalse($presentation['details_unavailable']);
        $this->assertStringContainsString('Increase Customer Number', $presentation['message']);
        $this->assertStringContainsString('01/12/2026', $presentation['message']);
        $this->assertSame('not_goal_message_failed', $notifications[1]->description);

        $this->runDelivery();
        $this->assertDatabaseCount('notifications', 2, 'legacy');
    }

    public function test_delivery_requires_all_write_gates_and_laravel_ownership(): void
    {
        $this->goal(['achievement' => 1]);
        DB::connection('legacy')->table('clients')->insert([
            'datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 9,
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'goals_notification_owner', 'value' => 'legacy'],
        ]);

        $this->runDelivery(false);
        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 0], 'legacy');
        $this->assertDatabaseCount('notifications', 0, 'legacy');

        config([
            'legacy.goals.notification_delivery_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
        $this->runDelivery(false);
        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 0], 'legacy');
        $this->assertDatabaseCount('notifications', 0, 'legacy');
    }

    public function test_disabled_notification_type_is_marked_without_creating_notifications(): void
    {
        $this->enableDelivery();
        $this->goal(['achievement' => 1, 'notify_when_achieve' => false]);
        DB::connection('legacy')->table('clients')->insert([
            'datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 9,
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'goals_notification_owner', 'value' => 'laravel'],
        ]);

        $this->runDelivery();

        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 1], 'legacy');
        $this->assertDatabaseCount('notifications', 0, 'legacy');
    }

    public function test_dry_run_never_changes_goals_or_notifications(): void
    {
        $this->enableDelivery();
        $this->goal(['achievement' => 1]);
        DB::connection('legacy')->table('clients')->insert([
            'datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 9,
        ]);
        DB::connection('legacy')->table('options')->insert([
            ['name' => 'goals_notification_owner', 'value' => 'laravel'],
        ]);

        $this->artisan('migration:goals-notify', ['--date' => '2026-12-08'])
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $this->assertDatabaseHas('goals', ['id' => 1, 'notified' => 0], 'legacy');
        $this->assertDatabaseCount('notifications', 0, 'legacy');
    }

    public function test_apply_rejects_a_historical_date_override(): void
    {
        $this->artisan('migration:goals-notify', ['--apply' => true, '--date' => '2026-12-08'])
            ->expectsOutputToContain('dry runs only')
            ->assertFailed();

        $this->assertDatabaseCount('notifications', 0, 'legacy');
    }

    private function enableDelivery(): void
    {
        config([
            'legacy.goals.notification_delivery_enabled' => true,
            'legacy.database.writes_enabled' => true,
            'legacy.database.read_only' => false,
        ]);
    }

    private function runDelivery(bool $successful = true): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 12:00:00', 'Asia/Kuala_Lumpur'));

        try {
            $command = $this->artisan('migration:goals-notify', ['--apply' => true]);
            if ($successful) {
                $command->assertSuccessful();
            } else {
                $command->assertFailed();
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    /** @param array<string, mixed> $attributes */
    private function goal(array $attributes = []): int
    {
        return DB::connection('legacy')->table('goals')->insertGetId(array_replace([
            'subject' => 'Quarterly goal',
            'description' => '',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-08',
            'goal_type' => 4,
            'contract_type' => 0,
            'achievement' => 100,
            'notify_when_fail' => true,
            'notify_when_achieve' => true,
            'notified' => false,
            'staff_id' => 0,
        ], $attributes));
    }
}
