<nav aria-label="Lead setup" class="flex flex-wrap gap-2">
    <a href="{{ route('staff.lead-sources.index') }}" @class(['inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium', 'bg-blue-600 text-white' => request()->routeIs('staff.lead-sources.*'), 'border border-slate-700 text-slate-200' => ! request()->routeIs('staff.lead-sources.*')])>Sources</a>
    <a href="{{ route('staff.lead-statuses.index') }}" @class(['inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-medium', 'bg-blue-600 text-white' => request()->routeIs('staff.lead-statuses.*'), 'border border-slate-700 text-slate-200' => ! request()->routeIs('staff.lead-statuses.*')])>Statuses</a>
</nav>
