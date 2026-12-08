<?php

namespace Tests\Feature;

use App\Application\Goals\GoalNotificationCandidateReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class GoalsNotificationCandidatesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'legacy.enabled' => true,
            'legacy.database.connection' => 'legacy',
            'legacy.database.read_only' => false,
            'legacy.database.writes_enabled' => false,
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
            $table->increments('id');
            $table->string('name');
            $table->text('value')->nullable();
        });
        Schema::connection('legacy')->create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('total', 11, 2)->default(0);
            $table->date('date');
            $table->unsignedInteger('sale_agent')->default(0);
            $table->unsignedInteger('status')->default(0);
        });
        Schema::connection('legacy')->create('invoicepaymentrecords', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('invoiceid');
            $table->decimal('amount', 11, 2);
            $table->date('date');
        });
        Schema::connection('legacy')->create('leads', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('date_converted')->nullable();
            $table->unsignedInteger('status')->default(0);
            $table->unsignedInteger('assigned')->default(0);
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('clients', function (Blueprint $table): void {
            $table->increments('userid');
            $table->dateTime('datecreated');
            $table->unsignedInteger('leadid')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('dateadded');
            $table->date('datestart');
            $table->unsignedInteger('contract_type')->default(0);
            $table->boolean('trash')->default(false);
            $table->unsignedInteger('addedfrom')->default(0);
        });
        Schema::connection('legacy')->create('estimates', function (Blueprint $table): void {
            $table->increments('id');
            $table->dateTime('invoiced_date')->nullable();
            $table->unsignedInteger('invoiceid')->nullable();
            $table->unsignedInteger('addedfrom')->default(0);
            $table->unsignedInteger('sale_agent')->default(0);
        });
    }

    public function test_command_reports_legacy_deadline_decisions_without_mutating_goals(): void
    {
        DB::connection('legacy')->table('clients')->insert([
            ['datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 9],
            ['datecreated' => '2026-12-05 10:00:00', 'leadid' => null, 'addedfrom' => 9],
        ]);
        $this->goal(['achievement' => 2, 'end_date' => '2026-12-08']);
        $this->goal(['achievement' => 3, 'end_date' => '2026-12-07']);
        $this->goal(['achievement' => 2, 'end_date' => '2026-12-08', 'notify_when_achieve' => false]);
        $this->goal(['achievement' => 3, 'end_date' => '2026-12-08']);
        $this->goal(['goal_type' => 99, 'end_date' => '2026-12-08']);
        $this->goal(['notified' => true]);

        $this->artisan('migration:goals-notification-candidates', ['--date' => '2026-12-08'])
            ->expectsTable(
                ['Goal ID', 'Type', 'Total', 'Target', 'Percent', 'Legacy decision'],
                [
                    ['1', '4', '2.00', '2.00', '100.00', 'notify_success'],
                    ['2', '4', '2.00', '3.00', '66.67', 'notify_failed'],
                    ['3', '4', '2.00', '2.00', '100.00', 'mark_success_without_notification'],
                    ['4', '4', '2.00', '3.00', '66.67', 'pending'],
                    ['5', '99', 'n/a', '100.00', '0.00', 'unsupported_goal_type'],
                ],
            )
            ->expectsOutputToContain('no goal rows were changed')
            ->assertSuccessful();

        $this->assertSame(5, DB::connection('legacy')->table('goals')->where('notified', 0)->count());
        $this->assertSame(1, DB::connection('legacy')->table('goals')->where('notified', 1)->count());
    }

    public function test_calculates_each_builtin_goal_type_using_legacy_scopes(): void
    {
        DB::connection('legacy')->table('invoices')->insert([
            ['id' => 1, 'total' => 100, 'date' => '2026-12-04', 'sale_agent' => 9, 'status' => 2],
            ['id' => 2, 'total' => 200, 'date' => '2026-12-05', 'sale_agent' => 9, 'status' => 5],
        ]);
        DB::connection('legacy')->table('invoicepaymentrecords')->insert([
            ['invoiceid' => 1, 'amount' => 50, 'date' => '2026-12-04'],
        ]);
        DB::connection('legacy')->table('leads')->insert([
            ['id' => 1, 'date_converted' => '2026-12-04 12:00:00', 'status' => 1, 'assigned' => 0, 'addedfrom' => 9],
        ]);
        DB::connection('legacy')->table('clients')->insert([
            ['datecreated' => '2026-12-04 12:00:00', 'leadid' => 1, 'addedfrom' => 9],
            ['datecreated' => '2026-12-05 12:00:00', 'leadid' => null, 'addedfrom' => 9],
        ]);
        DB::connection('legacy')->table('contracts')->insert([
            ['dateadded' => '2026-12-04 12:00:00', 'datestart' => '2026-12-05', 'contract_type' => 4, 'trash' => 0, 'addedfrom' => 9],
        ]);
        DB::connection('legacy')->table('estimates')->insert([
            ['invoiced_date' => '2026-12-04 12:00:00', 'invoiceid' => 1, 'addedfrom' => 9, 'sale_agent' => 9],
            ['invoiced_date' => '2026-12-05 12:00:00', 'invoiceid' => 2, 'addedfrom' => 9, 'sale_agent' => 9],
        ]);

        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $goalType) {
            $this->goal([
                'goal_type' => $goalType,
                'contract_type' => 4,
                'staff_id' => 9,
                'achievement' => 999,
                'end_date' => '2026-12-31',
            ]);
        }

        $report = collect(app(GoalNotificationCandidateReport::class)
            ->forDate(CarbonImmutable::parse('2026-12-08')))
            ->keyBy('goal_type');

        $this->assertSame(50.0, $report[1]['total']);
        $this->assertSame(1.0, $report[2]['total']);
        $this->assertSame(1.0, $report[3]['total']);
        $this->assertSame(2.0, $report[4]['total']);
        $this->assertSame(1.0, $report[5]['total']);
        $this->assertSame(1.0, $report[6]['total']);
        $this->assertSame(1.0, $report[7]['total']);
        $this->assertSame(300.0, $report[8]['total']);
    }

    public function test_deadline_comparison_uses_the_evaluation_timezone(): void
    {
        $this->goal(['achievement' => 1, 'end_date' => '2026-12-08']);
        DB::connection('legacy')->table('clients')->insert([
            'datecreated' => '2026-12-04 10:00:00', 'leadid' => null, 'addedfrom' => 0,
        ]);
        $report = app(GoalNotificationCandidateReport::class);
        $today = CarbonImmutable::parse('2026-12-08', 'Asia/Kuala_Lumpur');
        $this->assertSame('notify_success', $report->forDate($today)[0]['decision']);
        $this->goal(['achievement' => 2, 'end_date' => '2026-12-07']);
        $this->assertSame('notify_failed', $report->forDate($today)[1]['decision']);
    }

    public function test_command_rejects_invalid_evaluation_date(): void
    {
        $this->artisan('migration:goals-notification-candidates', ['--date' => '2026-02-30'])
            ->expectsOutputToContain('valid YYYY-MM-DD')
            ->assertFailed();
    }

    public function test_default_evaluation_date_uses_legacy_timezone_setting(): void
    {
        DB::connection('legacy')->table('options')->insert(['name' => 'default_timezone', 'value' => 'Asia/Kuala_Lumpur']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 17:00:00 UTC'));

        try {
            $this->assertSame(
                '2026-12-08',
                app(GoalNotificationCandidateReport::class)->legacyToday()->toDateString(),
            );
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
