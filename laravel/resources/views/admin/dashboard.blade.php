<x-admin-layout title="Dashboard" :heading="'Welcome, '.$staff->firstname" dashboard>
    @php
        $analytics = $summary['analytics'];
        $trendMax = max(1, (float) collect($analytics['trend'] ?? [])->flatMap(fn ($month) => [$month['invoiced'], $month['collected']])->max());
        $statusMax = max(1, (int) collect($analytics['invoiceStatuses'] ?? [])->max('count'));
        $pipelineMax = max(1, (int) collect($analytics['pipeline']['stages'] ?? [])->max('count'));
        $agingMax = max(1, (float) collect($analytics['aging'] ?? [])->max('value'));
        $paymentMax = max(1, (float) collect($analytics['paymentMethods'] ?? [])->max('value'));
        $estimateStatusMax = max(1, (int) collect($analytics['estimates']['statuses'] ?? [])->max('count'));
        $canSeeInvoices = $staff->isAdministrator() || $staff->canPerform('view', 'invoices') || $staff->canPerform('view_own', 'invoices');
    @endphp

    <div class="mc-dashboard mc-accordee-dashboard">
        <section class="mc-dashboard-hero" aria-labelledby="dashboard-heading">
            <div>
                <span class="mc-dashboard-eyebrow">{{ now()->format('l · F j, Y') }}</span>
                <h1 id="dashboard-heading">Welcome back, <span>{{ $staff->firstname }}</span></h1>
                <p>Revenue, receivables and customer activity from your CRM.</p>
            </div>
            <div class="mc-dashboard-actions">
                @if ($canSeeInvoices)<a class="mc-dashboard-button mc-dashboard-button--quiet" href="{{ route('staff.invoices.index') }}">Invoices</a>@endif
                <a class="mc-dashboard-button mc-dashboard-button--primary" href="{{ route('staff.tasks.index') }}">My tasks</a>
            </div>
        </section>

        @if ($summary['admin'])
            <section class="mc-dashboard-metrics" aria-label="Financial overview">
                @foreach ($analytics['metrics'] as $metric)
                    <article class="mc-dashboard-metric">
                        <span>{{ $metric['label'] }}</span>
                        <strong>{{ $analytics['currencyAvailable'] ? $metric['value'] : '—' }}</strong>
                        @if ($loop->first)
                            <small>{{ now()->format('F Y') }}</small>
                        @elseif ($loop->last)
                            <small>Past-due open invoices</small>
                        @else
                            <small>{{ $analytics['currencyName'] ?? 'Base currency' }}</small>
                        @endif
                    </article>
                @endforeach
            </section>

            @unless ($analytics['currencyAvailable'])
                <p class="mc-dashboard-notice" role="status">Financial totals are unavailable until a default CRM currency and invoice data are available. Amounts are hidden rather than combined across currencies.</p>
            @endunless

            <div class="mc-dashboard-panels">
                <section class="mc-dashboard-panel mc-dashboard-panel--wide" aria-labelledby="revenue-trend-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Performance</span><h2 id="revenue-trend-heading">Invoiced vs collected</h2></div>
                        <span class="mc-dashboard-caption">Last 12 months · {{ $analytics['currencyName'] ?? 'base currency' }}</span>
                    </div>
                    @if ($analytics['currencyAvailable'])
                        <div class="mc-dashboard-chart" role="img" aria-label="Monthly invoiced and collected totals for the last 12 months">
                            @foreach ($analytics['trend'] as $month)
                                <div class="mc-dashboard-chart-month" title="{{ $month['label'] }}: invoiced {{ number_format($month['invoiced'], 2) }}, collected {{ number_format($month['collected'], 2) }}">
                                    <div class="mc-dashboard-chart-bars">
                                        <span class="is-invoiced" style="height:{{ min(100, $month['invoiced'] / $trendMax * 100) }}%;min-height:{{ $month['invoiced'] > 0 ? 2 : 0 }}px"></span>
                                        <span class="is-collected" style="height:{{ min(100, $month['collected'] / $trendMax * 100) }}%;min-height:{{ $month['collected'] > 0 ? 2 : 0 }}px"></span>
                                    </div>
                                    <span class="mc-dashboard-chart-label">{{ $month['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="mc-dashboard-legend"><span><i class="is-invoiced"></i>Invoiced</span><span><i class="is-collected"></i>Collected</span></div>
                    @else
                        <p class="mc-dashboard-empty">Financial chart unavailable until the default currency and invoice data are available.</p>
                    @endif
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="receivables-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Collections</span><h2 id="receivables-heading">Receivables aging</h2></div>
                    </div>
                    @if ($analytics['currencyAvailable'])
                        <div class="mc-dashboard-list">
                            @forelse ($analytics['aging'] as $bucket)
                                <div class="mc-dashboard-aging-row">
                                    <div class="mc-dashboard-row-label"><span>{{ $bucket['label'] }}</span><strong>{{ $bucket['amount'] }}</strong></div>
                                    <div class="mc-dashboard-track"><span style="width:{{ min(100, $bucket['value'] / $agingMax * 100) }}%"></span></div>
                                </div>
                            @empty
                                <p class="mc-dashboard-empty">No open receivables.</p>
                            @endforelse
                        </div>
                    @else
                        <p class="mc-dashboard-empty">Receivables unavailable without the default currency and invoice data.</p>
                    @endif
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="invoice-status-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Sales</span><h2 id="invoice-status-heading">Invoice status</h2></div>
                        @if ($canSeeInvoices)<a class="mc-dashboard-link" href="{{ route('staff.invoices.index') }}">View invoices</a>@endif
                    </div>
                    <div class="mc-dashboard-list">
                        @forelse ($analytics['invoiceStatuses'] as $status)
                            <div class="mc-dashboard-status-row">
                                <div class="mc-dashboard-row-label"><span>{{ $status['label'] }}</span><strong>{{ number_format($status['count']) }}</strong></div>
                                <div class="mc-dashboard-track"><span style="width:{{ min(100, $status['count'] / $statusMax * 100) }}%;background:{{ $status['color'] }}"></span></div>
                            </div>
                        @empty
                            <p class="mc-dashboard-empty">Invoice status data is unavailable.</p>
                        @endforelse
                    </div>
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="payment-methods-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Collections</span><h2 id="payment-methods-heading">Payment methods</h2></div>
                        <span class="mc-dashboard-caption">Last 12 months</span>
                    </div>
                    <div class="mc-dashboard-list">
                        @forelse ($analytics['paymentMethods'] as $method)
                            <div class="mc-dashboard-status-row">
                                <div class="mc-dashboard-row-label"><span>{{ $method['label'] }}</span><strong>{{ $method['amount'] }}</strong></div>
                                <div class="mc-dashboard-track"><span style="width:{{ min(100, $method['value'] / $paymentMax * 100) }}%"></span></div>
                            </div>
                        @empty
                            <p class="mc-dashboard-empty">No payments recorded in the last 12 months.</p>
                        @endforelse
                    </div>
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="pipeline-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Growth</span><h2 id="pipeline-heading">Lead pipeline</h2></div>
                        <strong class="mc-dashboard-panel-total">{{ number_format($analytics['pipeline']['total']) }}</strong>
                    </div>
                    <div class="mc-dashboard-list">
                        @forelse ($analytics['pipeline']['stages'] as $stage)
                            <div class="mc-dashboard-status-row">
                                <div class="mc-dashboard-row-label"><span>{{ $stage['label'] }}</span><strong>{{ number_format($stage['count']) }}</strong></div>
                                <div class="mc-dashboard-track"><span style="width:{{ min(100, $stage['count'] / $pipelineMax * 100) }}%"></span></div>
                            </div>
                        @empty
                            <p class="mc-dashboard-empty">No leads in the active pipeline.</p>
                        @endforelse
                    </div>
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="overdue-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Action needed</span><h2 id="overdue-heading">Overdue invoices</h2></div>
                    </div>
                    <div class="mc-dashboard-record-list">
                        @forelse ($analytics['overdueInvoices'] as $invoice)
                            <article class="mc-dashboard-record">
                                <div><strong>Invoice #{{ $invoice['number'] }}</strong><span>{{ $invoice['company'] ?: 'Customer record' }}</span></div>
                                <div class="mc-dashboard-record-value"><strong>{{ $invoice['balance'] }}</strong><span>Due {{ $invoice['duedate'] }}</span></div>
                            </article>
                        @empty
                            <p class="mc-dashboard-empty">No overdue balances.</p>
                        @endforelse
                    </div>
                </section>

                <section class="mc-dashboard-panel" aria-labelledby="estimates-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Sales</span><h2 id="estimates-heading">Estimate status</h2></div>
                        <span class="mc-dashboard-caption">Latest 5</span>
                    </div>
                    <div class="mc-dashboard-list">
                        @forelse ($analytics['estimates']['statuses'] as $status)
                            <div class="mc-dashboard-status-row">
                                <div class="mc-dashboard-row-label"><span>{{ $status['label'] }}</span><strong>{{ number_format($status['count']) }}</strong></div>
                                <div class="mc-dashboard-track"><span style="width:{{ min(100, $status['count'] / $estimateStatusMax * 100) }}%"></span></div>
                            </div>
                        @empty
                            <p class="mc-dashboard-empty">Estimate status data is unavailable.</p>
                        @endforelse
                    </div>
                    <div class="mc-dashboard-record-list">
                        @forelse ($analytics['estimates']['latest'] as $estimate)
                            <article class="mc-dashboard-record">
                                <div><strong>{{ $estimate->formatted_number ?: $estimate->number }}</strong><span>{{ $estimate->company ?: 'Customer #'.$estimate->clientid }} · {{ $estimate->statusLabel }}</span></div>
                                <div class="mc-dashboard-record-value"><strong>{{ $estimate->date }}</strong><span>Estimate date</span></div>
                            </article>
                        @empty
                            <p class="mc-dashboard-empty">No estimates are available.</p>
                        @endforelse
                    </div>
                </section>

                <section class="mc-dashboard-panel mc-dashboard-panel--wide" aria-labelledby="activity-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">CRM updates</span><h2 id="activity-heading">Recent activity</h2></div>
                    </div>
                    <div class="mc-dashboard-activity">
                        @forelse ($analytics['recentActivity'] as $activity)
                            <article><span class="mc-dashboard-activity-dot" aria-hidden="true"></span><p>{{ $activity['description'] }}</p><time>{{ $activity['date'] }}</time></article>
                        @empty
                            <p class="mc-dashboard-empty">No recent activity recorded.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        @endif

        <div class="mc-dashboard-panels mc-dashboard-personal">
            @if ($summary['projects'] !== [])
                <section class="mc-dashboard-panel" aria-labelledby="projects-heading">
                    <div class="mc-dashboard-panel-heading"><div><span class="mc-dashboard-eyebrow">Workspace</span><h2 id="projects-heading">Latest projects</h2></div></div>
                    <div class="mc-dashboard-record-list">
                        @foreach ($summary['projects'] as $project)
                            <article class="mc-dashboard-record">
                                <div><strong><a href="{{ route('staff.projects.show', $project->id) }}">{{ $project->name }}</a></strong><span>{{ match ((int) $project->status) { 1 => 'Not started', 2 => 'In progress', 3 => 'On hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' } }}</span></div>
                                <div class="mc-dashboard-record-value"><strong>{{ $project->start_date }}</strong><span>Start date</span></div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="mc-dashboard-panel" aria-labelledby="todos-heading">
                <div class="mc-dashboard-panel-heading"><div><span class="mc-dashboard-eyebrow">Personal</span><h2 id="todos-heading">My To Do Items</h2></div><a class="mc-dashboard-link" href="{{ route('staff.tasks.index') }}">My tasks</a></div>
                <div class="mc-dashboard-record-list">
                    @forelse ($summary['todos'] as $todo)
                        <article class="mc-dashboard-record mc-dashboard-todo"><strong>{{ $todo->description }}</strong></article>
                    @empty
                        <p class="mc-dashboard-empty">No open to-do items.</p>
                    @endforelse
                </div>
            </section>

            @if ($summary['admin'])
                <section class="mc-dashboard-panel" aria-labelledby="customers-heading">
                    <div class="mc-dashboard-panel-heading"><div><span class="mc-dashboard-eyebrow">Customers</span><h2 id="customers-heading">Active customers</h2></div></div>
                    <div class="mc-dashboard-customer-count">{{ $analytics['activeCustomers'] === null ? '—' : number_format($analytics['activeCustomers']) }}</div>
                    @if ($staff->canPerform('view', 'customers'))<a class="mc-dashboard-link" href="{{ route('staff.customers.index') }}">Browse customers</a>@endif
                </section>
            @endif

            <section class="mc-dashboard-panel" aria-labelledby="announcements-heading">
                <div class="mc-dashboard-panel-heading"><div><span class="mc-dashboard-eyebrow">Updates</span><h2 id="announcements-heading">Announcements</h2></div><a class="mc-dashboard-link" href="{{ route('staff.announcements.index') }}">View all</a></div>
                <div class="mc-dashboard-record-list">
                    @forelse ($announcements as $announcement)
                        <article class="mc-dashboard-record"><strong><a href="{{ route('staff.announcements.show', $announcement) }}">{{ $announcement->name }}</a></strong></article>
                    @empty
                        <p class="mc-dashboard-empty">No new announcements.</p>
                    @endforelse
                </div>
            </section>

            @if ($goals !== [])
                <section class="mc-dashboard-panel mc-dashboard-panel--wide mc-dashboard-goals" aria-labelledby="goals-heading">
                    <div class="mc-dashboard-panel-heading">
                        <div><span class="mc-dashboard-eyebrow">Targets</span><h2 id="goals-heading">Goals</h2></div>
                        @if ($staff->canPerform('view', 'goals'))<a class="mc-dashboard-link" href="{{ route('staff.goals.index') }}">View all</a>@endif
                    </div>
                    <div class="mc-dashboard-goal-list">
                        @foreach ($goals as $goal)
                            <article class="mc-dashboard-goal">
                                <div class="mc-dashboard-row-label"><div><strong>{{ $goal['type'] }}</strong><span>{{ $goal['subject'] }}</span></div><strong>{{ number_format($goal['total'], in_array($goal['type_id'], [1, 8], true) ? 2 : 0) }}</strong></div>
                                <div class="mc-dashboard-track" role="progressbar" aria-label="{{ $goal['type'] }} progress" aria-valuenow="{{ min(100, max(0, $goal['percent'])) }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ min(100, max(0, $goal['percent'])) }}%"></span></div>
                                <div class="mc-dashboard-row-label"><span>Goal progress</span><strong>{{ $goal['percent_label'] }}%</strong></div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-admin-layout>
