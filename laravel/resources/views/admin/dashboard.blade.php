<x-admin-layout title="Dashboard" :heading="'Welcome, '.$staff->firstname" dashboard>
    @php
        $kpiTones = ['danger', 'success', 'primary', 'purple'];
        $kpiIcons = ['sales', 'leads', 'projects', 'tasks'];
        $canSeeInvoices = $staff->isAdministrator() || $staff->canPerform('view', 'invoices') || $staff->canPerform('view_own', 'invoices');
    @endphp
    <div class="mc-dashboard">
        <section class="hero mc-dashboard-hero" aria-labelledby="dashboard-heading">
            <div class="hero-text">
                <span class="eyebrow">{{ now()->format('l · F j · Y') }}</span>
                <h1 id="dashboard-heading" class="hero-title">Welcome back, <span class="accent">{{ $staff->firstname }}</span></h1>
                <p class="hero-sub">Your MediaCreative CRM activity at a glance.</p>
            </div>
            <div class="hero-actions">
                @if ($canSeeInvoices)<a class="btn btn--ghost" href="{{ route('staff.invoices.index') }}">View invoices</a>@endif
                <a class="btn btn--primary" href="{{ route('staff.tasks.index') }}">My tasks</a>
            </div>
        </section>

        @if ($summary['stats'])
            <section class="kpi-grid mc-dashboard-kpis" aria-label="CRM key metrics">
                @foreach ($summary['stats'] as $index => $stat)
                    <article class="kpi-card c-{{ $kpiTones[$index] }}">
                        <div class="kpi-top"><div class="kpi-identity"><span class="kpi-icon {{ $kpiTones[$index] }}"><x-admin-icon :name="$kpiIcons[$index]" /></span><span class="kpi-label">{{ $stat['label'] }}</span></div></div>
                        <strong class="kpi-value">{{ number_format($stat['value']) }}</strong>
                        <div class="mc-progress" aria-hidden="true"><span style="width:{{ $stat['total'] > 0 ? min(100, round($stat['value'] / $stat['total'] * 100)) : 0 }}%;background:{{ $stat['color'] }}"></span></div>
                        <div class="kpi-compare">of <strong>{{ number_format($stat['total']) }}</strong> records</div>
                    </article>
                @endforeach
            </section>
        @endif

        <div class="mc-dashboard-panels">
            <section class="card mc-dashboard-card mc-dashboard-wide" aria-labelledby="invoice-overview-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Sales</span><h2 id="invoice-overview-heading" class="card-title">Invoice overview</h2></div></div>
                <div class="mc-overview-grid">
                    @forelse ($summary['invoiceStatuses'] as $status)
                        <div class="mc-overview-item"><span>{{ $status['label'] }}</span><strong>{{ number_format($status['count']) }}</strong><div class="mc-progress"><span style="width:{{ $summary['stats'][0]['total'] > 0 ? min(100, round($status['count'] / $summary['stats'][0]['total'] * 100)) : 0 }}%;background:{{ $status['color'] }}"></span></div></div>
                    @empty
                        <p class="mc-empty">Invoice data is unavailable.</p>
                    @endforelse
                </div>
            </section>

            <section class="card mc-dashboard-card" aria-labelledby="projects-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Projects</span><h2 id="projects-heading" class="card-title">My Projects</h2></div><span class="mc-widget-note">Latest projects</span></div>
                <div class="mc-widget-body">
                    @forelse ($summary['projects'] as $project)
                        @if ($loop->first)<div class="mc-table-head"><span>Name</span><span>Status</span><span>Start Date</span></div>@endif
                        <div class="mc-table-row"><span><a href="{{ route('staff.projects.show', $project->id) }}">{{ $project->name }}</a></span><span>{{ match ((int) $project->status) { 1 => 'Not Started', 2 => 'In Progress', 3 => 'On Hold', 4 => 'Finished', 5 => 'Cancelled', default => 'Unknown' } }}</span><span>{{ $project->start_date }}</span></div>
                    @empty
                        <p class="mc-empty">No projects found.</p>
                    @endforelse
                </div>
            </section>

            <section class="card mc-dashboard-card" aria-labelledby="todos-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Personal</span><h2 id="todos-heading" class="card-title">My To Do Items</h2></div></div>
                <div class="mc-widget-body"><h3>Latest to do's</h3>
                    @forelse ($summary['todos'] as $todo)<p class="mc-todo">{{ $todo->description }}</p>@empty<p class="mc-empty">No todos found</p>@endforelse
                </div>
            </section>

            <section class="card mc-dashboard-card" aria-labelledby="calendar-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Schedule</span><h2 id="calendar-heading" class="card-title">{{ now()->format('F Y') }}</h2></div></div>
                <div class="mc-calendar"><div class="mc-calendar-week">@foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $day)<strong>{{ $day }}</strong>@endforeach</div><div class="mc-calendar-days">@for ($blank = 0; $blank < now()->startOfMonth()->dayOfWeek; $blank++)<span aria-hidden="true"></span>@endfor @for ($day = 1; $day <= now()->daysInMonth; $day++)<span @class(['is-today' => $day === now()->day])>{{ $day }}</span>@endfor</div></div>
            </section>

            <section class="card mc-dashboard-card" aria-labelledby="announcements-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Updates</span><h2 id="announcements-heading" class="card-title">Announcements</h2></div><a class="card-action" href="{{ route('staff.announcements.index') }}">View all →</a></div>
                <div class="mc-widget-body">
                    @forelse ($announcements as $announcement)<p><a class="mc-widget-link" href="{{ route('staff.announcements.show', $announcement) }}">{{ $announcement->name }}</a></p>@empty<p class="mc-empty">No new announcements</p>@endforelse
                </div>
            </section>

            <section class="card mc-dashboard-card mc-dashboard-wide" aria-labelledby="quick-access-heading">
                <div class="card-head"><div class="card-title-wrap"><span class="eyebrow">Workspace</span><h2 id="quick-access-heading" class="card-title">Quick access</h2></div></div>
                <div class="mc-widget-body mc-quick-links">
                    @if ($staff->canPerform('view', 'customers'))<a href="{{ route('staff.customers.index') }}">Customers</a>@endif
                    <a href="{{ route('staff.announcements.index') }}">Announcements</a>
                    @if ($staff->canPerform('view', 'knowledge_base'))<a href="{{ route('staff.knowledge-base.articles.index') }}">Knowledge Base</a>@endif
                </div>
            </section>
        </div>
    </div>
</x-admin-layout>
