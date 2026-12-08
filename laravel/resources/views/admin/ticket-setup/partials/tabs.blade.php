<nav aria-label="Support setup" class="flex flex-wrap gap-2">
    @foreach ([
        'staff.ticket-priorities.index' => 'Priorities',
        'staff.ticket-statuses.index' => 'Statuses',
        'staff.ticket-services.index' => 'Services',
        'staff.predefined-replies.index' => 'Predefined replies',
    ] as $route => $label)
        <a href="{{ route($route) }}" @class([
            'inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium transition',
            'bg-blue-600 text-white' => request()->routeIs(str_replace('.index', '.*', $route)),
            'border border-slate-700 text-slate-200 hover:bg-slate-800' => ! request()->routeIs(str_replace('.index', '.*', $route)),
        ])>{{ $label }}</a>
    @endforeach
</nav>
