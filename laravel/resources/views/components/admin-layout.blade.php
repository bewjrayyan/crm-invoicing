@props(['title', 'heading', 'description' => null, 'dashboard' => false])
@php
    $staff = auth('staff')->user();
    $companyName = \Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('options')
        ? \Illuminate\Support\Facades\DB::connection('legacy')->table('options')->where('name', 'companyname')->value('value')
        : config('app.name');
    $canSeeCustomers = $staff?->canPerform('view', 'customers') || $staff?->canPerform('create', 'customers');
    $isAdministrator = $staff?->isAdministrator() ?? false;
    $canSeeInvoices = $staff?->canPerform('view', 'invoices') || $staff?->canPerform('view_own', 'invoices')
        || (\Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('options')
            && \App\Models\LegacyOption::query()->where('name', 'allow_staff_view_invoices_assigned')->value('value') === '1');
    $canSeePayments = $staff?->canPerform('view', 'payments') || $canSeeInvoices;
    $canSeeEstimates = $staff?->canPerform('view', 'estimates') || $staff?->canPerform('view_own', 'estimates')
        || (\Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('options')
            && \App\Models\LegacyOption::query()->where('name', 'allow_staff_view_estimates_assigned')->value('value') === '1');
    $canSeeProposals = $staff?->canPerform('view', 'proposals') || $staff?->canPerform('view_own', 'proposals')
        || (\Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('options')
            && \App\Models\LegacyOption::query()->where('name', 'allow_staff_view_proposals_assigned')->value('value') === '1');
    $canSeeCreditNotes = $staff?->canPerform('view', 'credit_notes') || $staff?->canPerform('view_own', 'credit_notes');
    $notificationNewCount = $staff && \Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('notifications')
        ? \Illuminate\Support\Facades\DB::connection('legacy')->table('notifications')->where('touserid', $staff->getKey())->where('isread', 0)->count()
        : 0;
    $salesNavigation = [
        ['Invoices', 'staff.invoices.index', $canSeeInvoices],
        ['Payments', 'staff.payments.index', $canSeePayments],
        ['Estimates', 'staff.estimates.index', $canSeeEstimates],
        ['Proposals', 'staff.proposals.index', $canSeeProposals],
        ['Credit notes', 'staff.credit-notes.index', $canSeeCreditNotes],
    ];
    $canSeeProjects = $staff?->canPerform('view', 'projects')
        || (\Illuminate\Support\Facades\Schema::connection('legacy')->hasTable('project_members') && $staff?->projects()->exists());
    $navigation = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'staff.dashboard', 'active' => 'staff.dashboard', 'visible' => true],
        ['label' => 'Customers', 'icon' => 'customers', 'route' => 'staff.customers.index', 'active' => 'staff.customers.*', 'visible' => $canSeeCustomers],
        ['label' => 'Sales', 'icon' => 'sales', 'route' => null, 'active' => null, 'visible' => $canSeePayments || $canSeeEstimates || $canSeeProposals || $canSeeCreditNotes],
        ['label' => 'Subscriptions', 'icon' => 'subscriptions', 'route' => null, 'active' => null, 'visible' => true],
        ['label' => 'Expenses', 'icon' => 'expenses', 'route' => 'staff.expenses.index', 'active' => 'staff.expenses.*', 'visible' => $staff?->canPerform('view', 'expenses') || $staff?->canPerform('view_own', 'expenses')],
        ['label' => 'Contracts', 'icon' => 'contracts', 'route' => 'staff.contracts.index', 'active' => 'staff.contracts.*', 'visible' => $staff?->canPerform('view', 'contracts') || $staff?->canPerform('view_own', 'contracts')],
        ['label' => 'Projects', 'icon' => 'projects', 'route' => 'staff.projects.index', 'active' => 'staff.projects.*', 'visible' => $canSeeProjects],
        ['label' => 'Tasks', 'icon' => 'tasks', 'route' => 'staff.tasks.index', 'active' => 'staff.tasks.*', 'visible' => true],
        ['label' => 'Support', 'icon' => 'support', 'route' => 'staff.tickets.index', 'active' => 'staff.tickets.*', 'visible' => $isAdministrator || ! $staff?->is_not_staff || \App\Models\LegacyOption::query()->where('name', 'access_tickets_to_none_staff_members')->value('value') === '1'],
        ['label' => 'Leads', 'icon' => 'leads', 'route' => 'staff.leads.index', 'active' => 'staff.leads.*', 'visible' => ! $staff?->is_not_staff],
        ['label' => 'Estimate Request', 'icon' => 'estimate', 'route' => 'staff.estimate-requests.index', 'active' => 'staff.estimate-requests.*', 'visible' => $staff?->canPerform('view', 'estimate_request') || $staff?->canPerform('view_own', 'estimate_request')],
        ['label' => 'Knowledge Base', 'icon' => 'knowledge', 'route' => 'staff.knowledge-base.articles.index', 'active' => 'staff.knowledge-base.*', 'visible' => $staff?->canPerform('view', 'knowledge_base')],
        ['label' => 'Goals', 'icon' => 'tasks', 'route' => 'staff.goals.index', 'active' => 'staff.goals.*', 'visible' => $staff?->canPerform('view', 'goals')],
        ['label' => 'Utilities', 'icon' => 'utilities', 'route' => null, 'active' => null, 'visible' => true],
        ['label' => 'Reports', 'icon' => 'reports', 'route' => null, 'active' => null, 'visible' => true],
    ];
    $setup = [
        ['Currencies', 'staff.currencies.index'], ['Taxes', 'staff.taxes.index'],
        ['Payment modes', 'staff.payment-modes.index'], ['Expense categories', 'staff.expense-categories.index'],
        ['Contract types', 'staff.contract-types.index'], ['Departments', 'staff.departments.index'],
        ['Support setup', 'staff.ticket-priorities.index'], ['Lead setup', 'staff.lead-sources.index'],
        ['Customer groups', 'staff.customer-groups.index'], ['Roles', 'staff.roles.index'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/adminator.css', 'resources/js/app.js'])
</head>
<body @class(['mc-admin', 'mc-adminator', 'mc-invoice-detail-page' => request()->routeIs('staff.invoices.show')])>
    <a class="mc-skip" href="#main-content">Skip to content</a>
    <div class="mc-shell shell">
    <aside id="admin-sidebar" class="mc-sidebar d-sidebar" aria-label="Administration">
        <a href="{{ route('staff.dashboard') }}" class="mc-brand" aria-label="MediaCreative dashboard"><strong class="brand-name">mediacreative</strong><span class="brand-tag">CRM</span></a>
        <button type="button" class="mc-sidebar-close" aria-label="Close menu" data-admin-menu-close><x-admin-icon name="close" /></button>
        <div class="mc-workspace-name"><x-admin-icon name="customers" /><span>{{ $companyName ?: config('app.name') }}</span></div>
        <nav class="mc-side-nav" aria-label="Main menu">
            <div class="mc-nav-label">Workspace</div>
            @foreach ($navigation as $item)
                @if ($item['visible'])
                    @if ($item['label'] === 'Sales')
                        <details class="mc-setup" @if (request()->routeIs('staff.invoices.*', 'staff.payments.*', 'staff.estimates.*', 'staff.proposals.*', 'staff.credit-notes.*')) open @endif>
                            <summary class="mc-side-link nav-link"><span class="mc-side-icon"><x-admin-icon :name="$item['icon']" /></span><span>Sales</span></summary>
                            <div class="mc-subnav">@foreach ($salesNavigation as [$label, $route, $visible])@if ($visible)<a href="{{ route($route) }}" @class(['is-active' => request()->routeIs(str_replace('.index', '.*', $route))])>{{ $label }}</a>@endif @endforeach</div>
                        </details>
                    @elseif ($item['route'])
                        <a href="{{ route($item['route']) }}" @class(['mc-side-link', 'nav-link', 'is-active' => request()->routeIs(...(array) $item['active'])]) @if (request()->routeIs(...(array) $item['active'])) aria-current="page" @endif><span class="mc-side-icon"><x-admin-icon :name="$item['icon']" /></span><span>{{ $item['label'] }}</span></a>
                    @else
                        <span class="mc-side-link nav-link is-pending" title="Pending Laravel migration"><span class="mc-side-icon"><x-admin-icon :name="$item['icon']" /></span><span>{{ $item['label'] }}</span></span>
                    @endif
                @endif
            @endforeach
            @if ($isAdministrator)
                <div class="mc-nav-label">Administration</div>
                <details class="mc-setup" @if (request()->routeIs('staff.currencies.*', 'staff.taxes.*', 'staff.payment-modes.*', 'staff.customer-groups.*', 'staff.roles.*', 'staff.departments.*')) open @endif>
                    <summary class="mc-side-link nav-link"><span class="mc-side-icon"><x-admin-icon name="settings" /></span><span>Setup</span></summary>
                    <div class="mc-subnav">
                        @foreach ($setup as [$label, $route])
                            <a href="{{ route($route) }}" @class(['is-active' => request()->routeIs($route)])>{{ $label }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        </nav>
        <div class="mc-sidebar-footer sidebar-footer"><div class="mc-profile workspace"><span class="mc-avatar workspace-avatar">{{ mb_strtoupper(mb_substr($staff?->firstname ?? 'A', 0, 1)) }}</span><span class="mc-profile-copy workspace-text"><strong class="workspace-name">{{ trim(($staff?->firstname ?? '').' '.($staff?->lastname ?? '')) }}</strong><small class="workspace-role">{{ $staff?->email }}</small></span></div><small class="mc-company-name">{{ $companyName ?: config('app.name') }}</small></div>
        <form method="POST" action="{{ route('staff.logout') }}" class="mc-signout">@csrf<button type="submit">Sign out</button></form>
    </aside>
    <div class="mc-app-main main">
    <header class="mc-topbar d-topbar">
        <div class="crumbs"><button type="button" class="mc-menu-toggle hamburger" aria-label="Toggle menu" aria-controls="admin-sidebar" aria-expanded="false" data-admin-menu-toggle><x-admin-icon name="menu" /></button><span>{{ request()->routeIs('staff.invoices.*', 'staff.payments.*', 'staff.estimates.*', 'staff.proposals.*', 'staff.credit-notes.*') ? 'Sales' : 'Workspace' }}</span><span class="sep" aria-hidden="true">›</span><span class="current">{{ $title }}</span></div>
        <div class="mc-top-actions topbar-actions"><div class="mc-top-search cmd" aria-hidden="true"><x-admin-icon name="search" /><span>Search...</span></div><a class="mc-top-action icon-btn" href="{{ route('staff.notifications.index') }}" aria-label="Notifications{{ $notificationNewCount ? ', '.$notificationNewCount.' new' : '' }}"><x-admin-icon name="notifications" />@if ($notificationNewCount)<span class="mc-notification-count" aria-hidden="true">{{ $notificationNewCount > 99 ? '99+' : $notificationNewCount }}</span>@endif</a><a class="mc-top-action icon-btn" href="{{ route('staff.tasks.index') }}" aria-label="Tasks"><x-admin-icon name="tasks" /></a><span class="mc-top-avatar avatar" title="{{ trim(($staff?->firstname ?? '').' '.($staff?->lastname ?? '')) }}">{{ mb_strtoupper(mb_substr($staff?->firstname ?? 'A', 0, 1)) }}</span></div>
    </header>
    <main id="main-content" class="mc-main">
        @unless ($dashboard)
            <div class="mc-page-heading"><h1>{{ $heading }}</h1>@if ($description)<p>{{ $description }}</p>@endif</div>
        @endunless
        @if (session('status'))<div class="mc-alert mc-alert-success" role="status">{{ session('status') }}</div>@endif
        @if (session('warning'))<div class="mc-alert mc-alert-warning" role="status">{{ session('warning') }}</div>@endif
        @if ($errors->any())
            <div id="validation-errors" class="mc-alert mc-alert-error" role="alert" tabindex="-1" aria-labelledby="validation-errors-title"><h2 id="validation-errors-title">There is a problem</h2><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        {{ $slot }}
    </main>
    <footer class="mc-admin-footer d-footer"><span>© {{ now()->year }} · Designed by <a href="https://colorlib.com/" target="_blank" rel="noopener noreferrer">Colorlib</a> · MediaCreative CRM</span><span class="d-footer-meta">Adminator · MIT</span></footer>
    </div>
    </div>
    <button type="button" class="mc-menu-backdrop" aria-label="Close menu" data-admin-menu-backdrop></button>
</body>
</html>
