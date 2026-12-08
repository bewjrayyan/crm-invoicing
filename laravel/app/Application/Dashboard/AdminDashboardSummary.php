<?php

namespace App\Application\Dashboard;

use App\Infrastructure\Legacy\LegacyClock;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminDashboardSummary
{
    private const INVOICE_STATUSES = [
        6 => ['Draft', '#98a2b3'],
        1 => ['Unpaid', '#ef4444'],
        3 => ['Partially paid', '#f59e0b'],
        4 => ['Overdue', '#f97316'],
        2 => ['Paid', '#22a06b'],
        5 => ['Cancelled', '#98a2b3'],
    ];

    private const ESTIMATE_STATUSES = [
        1 => 'Draft',
        2 => 'Sent',
        3 => 'Declined',
        4 => 'Accepted',
        5 => 'Expired',
    ];

    public function __construct(private readonly LegacyClock $clock) {}

    /**
     * @return array{
     *     todos: array<int, object>,
     *     projects: array<int, object>,
     *     admin: bool,
     *     analytics: array<string, mixed>
     * }
     */
    public function for(Staff $staff): array
    {
        $database = DB::connection('legacy');
        $schema = Schema::connection('legacy');
        $summary = [
            'todos' => [],
            'projects' => [],
            'admin' => $staff->isAdministrator() && ! $staff->is_not_staff,
            'analytics' => [],
        ];

        if ($schema->hasColumns('todos', ['staffid', 'finished', 'dateadded', 'description'])) {
            $summary['todos'] = $database->table('todos')
                ->where('staffid', $staff->getKey())
                ->where('finished', 0)
                ->orderByDesc('dateadded')
                ->limit(5)
                ->get()
                ->all();
        }

        if (! $summary['admin']) {
            return $summary;
        }

        if ($schema->hasColumns('projects', ['id', 'name', 'status', 'start_date', 'project_created'])) {
            $summary['projects'] = $database->table('projects')
                ->select('id', 'name', 'status', 'start_date')
                ->orderByDesc('project_created')
                ->limit(5)
                ->get()
                ->all();
        }

        $now = $schema->hasTable('options')
            ? CarbonImmutable::instance($this->clock->now())
            : CarbonImmutable::now((string) config('app.timezone', 'UTC'));

        $summary['analytics'] = $this->analytics($now);

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function analytics(CarbonImmutable $now): array
    {
        $database = DB::connection('legacy');
        $schema = Schema::connection('legacy');
        $today = $now->toDateString();
        $currency = $this->defaultCurrency();
        $analytics = [
            'currencyAvailable' => $currency !== null
                && $schema->hasColumns('invoices', ['id', 'date', 'duedate', 'currency', 'total', 'status', 'clientid', 'number']),
            'currencyName' => $currency['name'] ?? null,
            'metrics' => [
                ['label' => 'Invoiced this month', 'value' => '—'],
                ['label' => 'Collected this month', 'value' => '—'],
                ['label' => 'Outstanding receivables', 'value' => '—'],
                ['label' => 'Overdue receivables', 'value' => '—'],
            ],
            'trend' => [],
            'invoiceStatuses' => [],
            'aging' => [],
            'paymentMethods' => [],
            'activeCustomers' => null,
            'pipeline' => ['total' => 0, 'stages' => []],
            'estimates' => ['statuses' => [], 'latest' => []],
            'overdueInvoices' => [],
            'recentActivity' => [],
        ];

        if ($schema->hasColumns('invoices', ['status'])) {
            foreach (self::INVOICE_STATUSES as $status => [$label, $color]) {
                $analytics['invoiceStatuses'][] = [
                    'label' => $label,
                    'count' => (int) $database->table('invoices')->where('status', $status)->count(),
                    'color' => $color,
                ];
            }
        }

        if ($currency !== null && $analytics['currencyAvailable']) {
            $analytics = $this->financialAnalytics($analytics, $currency, $now, $today);
        }

        if ($schema->hasTable('clients')) {
            $customers = $database->table('clients');
            $analytics['activeCustomers'] = Schema::connection('legacy')->hasColumn('clients', 'active')
                ? (int) $customers->where('active', 1)->count()
                : (int) $customers->count();
        }

        if ($schema->hasColumns('leads', ['id', 'status', 'junk', 'lost', 'date_converted', 'client_id'])
            && $schema->hasColumns('leads_status', ['id', 'name', 'statusorder'])) {
            $stages = $database->table('leads')
                ->join('leads_status', 'leads_status.id', '=', 'leads.status')
                ->where('leads.junk', 0)
                ->where('leads.lost', 0)
                ->whereNull('leads.date_converted')
                ->where('leads.client_id', 0)
                ->select('leads_status.id', 'leads_status.name')
                ->selectRaw('COUNT(*) AS total')
                ->groupBy('leads_status.id', 'leads_status.name', 'leads_status.statusorder')
                ->orderBy('leads_status.statusorder')
                ->orderBy('leads_status.id')
                ->get();

            $analytics['pipeline'] = [
                'total' => (int) $stages->sum('total'),
                'stages' => $stages->map(fn (object $stage): array => [
                    'label' => (string) $stage->name,
                    'count' => (int) $stage->total,
                ])->all(),
            ];
        }

        if ($schema->hasColumns('estimates', ['id', 'number', 'date', 'clientid', 'status'])) {
            foreach (self::ESTIMATE_STATUSES as $status => $label) {
                $analytics['estimates']['statuses'][] = [
                    'label' => $label,
                    'count' => (int) $database->table('estimates')->where('status', $status)->count(),
                ];
            }

            $columns = ['id', 'number', 'date', 'clientid', 'status'];
            if ($schema->hasColumn('estimates', 'formatted_number')) {
                $columns[] = 'formatted_number';
            }
            $latest = $database->table('estimates')
                ->select($columns)
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->limit(5)
                ->get();

            if ($latest->isNotEmpty() && $schema->hasColumns('clients', ['userid', 'company'])) {
                $companies = $database->table('clients')
                    ->whereIn('userid', $latest->pluck('clientid')->unique())
                    ->pluck('company', 'userid');
                $latest->each(function (object $estimate) use ($companies): void {
                    $estimate->company = $companies[$estimate->clientid] ?? null;
                });
            }

            $latest->each(function (object $estimate): void {
                $estimate->statusLabel = self::ESTIMATE_STATUSES[$estimate->status] ?? 'Unknown';
            });

            $analytics['estimates']['latest'] = $latest->all();
        }

        if ($schema->hasColumns('activity_log', ['id', 'description', 'date'])) {
            $analytics['recentActivity'] = $database->table('activity_log')
                ->select('description', 'date')
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->limit(8)
                ->get()
                ->map(fn (object $activity): array => [
                    'description' => trim(strip_tags((string) $activity->description)),
                    'date' => (string) $activity->date,
                ])
                ->all();
        }

        return $analytics;
    }

    /**
     * @param  array<string, mixed>  $analytics
     * @param  array{id: int, name: string, symbol: string, decimal: string, thousands: string, placement: string}  $currency
     * @return array<string, mixed>
     */
    private function financialAnalytics(array $analytics, array $currency, CarbonImmutable $now, string $today): array
    {
        $database = DB::connection('legacy');
        $schema = Schema::connection('legacy');
        $currencyIds = $currency['id'] === 0 ? [0] : [0, $currency['id']];
        $firstMonth = $now->startOfMonth()->subMonths(11);
        $periodStart = $firstMonth->toDateString();
        $periodEnd = $now->endOfMonth()->toDateString();

        $invoicedByMonth = $database->table('invoices')
            ->whereIn('currency', $currencyIds)
            ->whereNotIn('status', [5, 6])
            ->whereBetween('date', [$periodStart, $periodEnd])
            ->selectRaw('SUBSTRING(date, 1, 7) AS month_key, SUM(total) AS amount')
            ->groupByRaw('SUBSTRING(date, 1, 7)')
            ->pluck('amount', 'month_key');

        $collectedByMonth = collect();
        if ($schema->hasColumns('invoicepaymentrecords', ['invoiceid', 'date', 'amount'])) {
            $eligibleInvoices = $database->table('invoices')
                ->whereIn('currency', $currencyIds)
                ->whereNotIn('status', [5, 6])
                ->select('id');

            $collectedByMonth = $database->table('invoicepaymentrecords as dashboard_monthly_payments')
                ->joinSub($eligibleInvoices, 'dashboard_currency_invoices', 'dashboard_currency_invoices.id', '=', 'dashboard_monthly_payments.invoiceid')
                ->whereBetween('dashboard_monthly_payments.date', [$periodStart, $periodEnd])
                ->selectRaw('SUBSTRING(date, 1, 7) AS month_key, SUM(amount) AS amount')
                ->groupByRaw('SUBSTRING(date, 1, 7)')
                ->pluck('amount', 'month_key');
        }

        $trend = [];
        for ($offset = 0; $offset < 12; $offset++) {
            $month = $firstMonth->addMonths($offset);
            $key = $month->format('Y-m');
            $trend[] = [
                'label' => $month->format('M'),
                'month' => $key,
                'invoiced' => (float) ($invoicedByMonth[$key] ?? 0),
                'collected' => (float) ($collectedByMonth[$key] ?? 0),
            ];
        }

        $analytics['trend'] = $trend;
        if ($schema->hasColumns('invoicepaymentrecords', ['invoiceid', 'date', 'amount', 'paymentmode'])) {
            $eligibleInvoices = $database->table('invoices')
                ->whereIn('currency', $currencyIds)
                ->whereNotIn('status', [5, 6])
                ->select('id');
            $methods = $database->table('invoicepaymentrecords')
                ->joinSub($eligibleInvoices, 'dashboard_method_invoices', 'dashboard_method_invoices.id', '=', 'invoicepaymentrecords.invoiceid')
                ->whereBetween('invoicepaymentrecords.date', [$periodStart, $periodEnd]);

            if ($schema->hasColumns('payment_modes', ['id', 'name'])) {
                $methods->leftJoin('payment_modes', 'payment_modes.id', '=', 'invoicepaymentrecords.paymentmode')
                    ->select('payment_modes.name', 'invoicepaymentrecords.paymentmode');
                $methods->groupBy('payment_modes.name', 'invoicepaymentrecords.paymentmode');
            } else {
                $methods->select('invoicepaymentrecords.paymentmode')
                    ->groupBy('invoicepaymentrecords.paymentmode');
            }

            $analytics['paymentMethods'] = $methods
                ->selectRaw('SUM(amount) AS total')
                ->orderByDesc('total')
                ->get()
                ->map(fn (object $method): array => [
                    'label' => (string) ($method->name ?: $method->paymentmode ?: 'Unspecified'),
                    'amount' => $this->money((string) $method->total, $currency),
                    'value' => (float) $method->total,
                ])
                ->all();
        }

        $analytics['metrics'][0]['value'] = $this->money((string) ($invoicedByMonth[$now->format('Y-m')] ?? '0'), $currency);
        $analytics['metrics'][1]['value'] = $this->money((string) ($collectedByMonth[$now->format('Y-m')] ?? '0'), $currency);

        $balanceQuery = $this->invoiceBalancesQuery($currencyIds, $schema);
        if ($balanceQuery !== null) {
            $balances = $database->query()->fromSub($balanceQuery, 'dashboard_balances')
                ->where('balance_amount', '>', 0);
            $openBalances = (clone $balances)->whereIn('status', [1, 3, 4]);
            $analytics['metrics'][2]['value'] = $this->money((string) (clone $openBalances)->sum('balance_amount'), $currency);
            $analytics['metrics'][3]['value'] = $this->money((string) (clone $openBalances)
                ->whereNotNull('duedate')
                ->where('duedate', '<', $today)
                ->sum('balance_amount'), $currency);

            $agingBuckets = [
                ['label' => 'Not yet due', 'query' => fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('duedate')->orWhere('duedate', '>=', $today))],
                ['label' => '1–30 days overdue', 'query' => fn (Builder $query) => $query->whereBetween('duedate', [$now->subDays(30)->toDateString(), $now->subDay()->toDateString()])],
                ['label' => '31–60 days overdue', 'query' => fn (Builder $query) => $query->whereBetween('duedate', [$now->subDays(60)->toDateString(), $now->subDays(31)->toDateString()])],
                ['label' => '61–90 days overdue', 'query' => fn (Builder $query) => $query->whereBetween('duedate', [$now->subDays(90)->toDateString(), $now->subDays(61)->toDateString()])],
                ['label' => 'Over 90 days overdue', 'query' => fn (Builder $query) => $query->where('duedate', '<', $now->subDays(90)->toDateString())],
            ];

            foreach ($agingBuckets as $bucket) {
                $query = (clone $openBalances);
                $bucket['query']($query);
                $amount = $query->sum('balance_amount');
                $analytics['aging'][] = [
                    'label' => $bucket['label'],
                    'amount' => $this->money((string) $amount, $currency),
                    'value' => (float) $amount,
                ];
            }

            $overdueInvoices = (clone $openBalances)
                ->whereNotNull('duedate')
                ->where('duedate', '<', $today)
                ->orderBy('dashboard_balances.duedate')
                ->limit(5)
                ->get([
                    'dashboard_balances.id',
                    'dashboard_balances.number',
                    'dashboard_balances.clientid',
                    'dashboard_balances.duedate',
                    'dashboard_balances.balance_amount',
                ])
                ->all();

            if ($schema->hasColumns('clients', ['userid', 'company']) && $overdueInvoices !== []) {
                $companies = $database->table('clients')
                    ->whereIn('userid', array_unique(array_map(fn (object $invoice): int => (int) $invoice->clientid, $overdueInvoices)))
                    ->pluck('company', 'userid');
                foreach ($overdueInvoices as $invoice) {
                    $invoice->company = $companies[$invoice->clientid] ?? '';
                }
            }

            $analytics['overdueInvoices'] = array_map(fn (object $invoice): array => [
                'number' => (int) $invoice->number,
                'duedate' => (string) $invoice->duedate,
                'balance' => $this->money((string) $invoice->balance_amount, $currency),
                'company' => (string) ($invoice->company ?? ''),
            ], $overdueInvoices);
        }

        return $analytics;
    }

    /**
     * @param  list<int>  $currencyIds
     */
    private function invoiceBalancesQuery(array $currencyIds, \Illuminate\Database\Schema\Builder $schema): ?Builder
    {
        if (! $schema->hasColumns('invoices', ['id', 'currency', 'total', 'status', 'clientid', 'number', 'duedate'])) {
            return null;
        }

        $payments = $schema->hasColumns('invoicepaymentrecords', ['invoiceid', 'amount'])
            ? DB::connection('legacy')->table('invoicepaymentrecords')
                ->select('invoiceid')
                ->selectRaw('SUM(amount) AS paid_amount')
                ->groupBy('invoiceid')
            : null;
        $credits = $schema->hasColumns('credits', ['invoice_id', 'amount'])
            ? DB::connection('legacy')->table('credits')
                ->select('invoice_id')
                ->selectRaw('SUM(amount) AS credit_amount')
                ->groupBy('invoice_id')
            : null;

        $database = DB::connection('legacy');
        $query = $database->table('invoices as dashboard_invoices')
            ->whereIn('dashboard_invoices.currency', $currencyIds)
            ->whereNotIn('dashboard_invoices.status', [5, 6])
            ->select([
                'dashboard_invoices.id',
                'dashboard_invoices.number',
                'dashboard_invoices.clientid',
                'dashboard_invoices.duedate',
                'dashboard_invoices.status',
            ]);

        $paymentAmount = '0';
        if ($payments !== null) {
            $query->leftJoinSub($payments, 'dashboard_payments', 'dashboard_payments.invoiceid', '=', 'dashboard_invoices.id');
            $paymentAlias = $database->getQueryGrammar()->wrap('dashboard_payments.paid_amount');
            $paymentAmount = "COALESCE({$paymentAlias}, 0)";
        }

        $creditAmount = '0';
        if ($credits !== null) {
            $query->leftJoinSub($credits, 'dashboard_credits', 'dashboard_credits.invoice_id', '=', 'dashboard_invoices.id');
            $creditAlias = $database->getQueryGrammar()->wrap('dashboard_credits.credit_amount');
            $creditAmount = "COALESCE({$creditAlias}, 0)";
        }

        $invoiceTotal = $database->getQueryGrammar()->wrap('dashboard_invoices.total');
        $balance = "CASE WHEN {$invoiceTotal} - {$paymentAmount} - {$creditAmount} > 0 THEN {$invoiceTotal} - {$paymentAmount} - {$creditAmount} ELSE 0 END";
        $query->selectRaw("{$balance} AS balance_amount");

        return $query;
    }

    /**
     * @return array{id: int, name: string, symbol: string, decimal: string, thousands: string, placement: string}|null
     */
    private function defaultCurrency(): ?array
    {
        $schema = Schema::connection('legacy');
        if (! $schema->hasColumns('currencies', ['id', 'name', 'symbol', 'isdefault'])) {
            return null;
        }

        $currency = DB::connection('legacy')->table('currencies')
            ->where('isdefault', 1)
            ->orderBy('id')
            ->first();

        if ($currency === null) {
            return null;
        }

        return [
            'id' => (int) $currency->id,
            'name' => (string) $currency->name,
            'symbol' => (string) $currency->symbol,
            'decimal' => isset($currency->decimal_separator) && $currency->decimal_separator !== '' ? (string) $currency->decimal_separator : '.',
            'thousands' => isset($currency->thousand_separator) && $currency->thousand_separator !== '' ? (string) $currency->thousand_separator : ',',
            'placement' => (string) ($currency->placement ?? 'before'),
        ];
    }

    /**
     * @param  array{id: int, name: string, symbol: string, decimal: string, thousands: string, placement: string}  $currency
     */
    private function money(string $amount, array $currency): string
    {
        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $amount, $matches)) {
            throw new \InvalidArgumentException('Invalid legacy dashboard monetary amount.');
        }

        $fraction = str_pad($matches[3] ?? '', 2, '0');
        $cents = ((int) $matches[2] * 100) + (int) substr($fraction, 0, 2);
        $formatted = ($matches[1] === '-' ? '-' : '')
            .number_format(intdiv($cents, 100), 0, '', $currency['thousands'])
            .$currency['decimal'].str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

        return $currency['placement'] === 'after'
            ? $formatted.$currency['symbol']
            : $currency['symbol'].$formatted;
    }
}
