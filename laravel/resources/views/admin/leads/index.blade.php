<x-admin-layout title="Leads" heading="Leads" description="Lead directory from the Laravel database clone.">
    <section class="mc-widget mc-customer-panel">
        <h2>Lead overview</h2>
        <div class="mc-customer-records">
            @foreach ($statuses as $status)
                <a class="mc-customer-group" href="{{ route('staff.leads.index', ['status' => $status->id]) }}">{{ $status->name }} · {{ $statusCounts[$status->id] ?? 0 }}</a>
            @endforeach
        </div>
    </section>
    <section class="mc-widget">
        <h2>All leads</h2>
        @if (config('legacy.leads.record_writes_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'))
            <a class="mc-primary-action" href="{{ route('staff.leads.create') }}">Add lead</a>
        @endif
        <form method="GET" action="{{ route('staff.leads.index') }}" class="mc-directory-search">
            <label for="lead-search">Search leads</label><input id="lead-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="lead-status">Status</label><select id="lead-status" name="status"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected($statusId == $status->id)>{{ $status->name }}</option>@endforeach</select>
            <label for="lead-source">Source</label><select id="lead-source" name="source"><option value="">All sources</option>@foreach ($sources as $source)<option value="{{ $source->id }}" @selected($sourceId == $source->id)>{{ $source->name }}</option>@endforeach</select>
            <button type="submit" class="mc-primary-action">Filter</button>
        </form>
        <div class="mc-project-list">
            @forelse ($leads as $lead)
                <article class="mc-project-item mc-lead-item"><a href="{{ route('staff.leads.show', $lead) }}">{{ $lead->name }}</a><span>{{ $lead->company ?: '—' }}</span><span>{{ $lead->leadStatus?->name ?: 'Unknown' }}</span><span>{{ $lead->leadSource?->name ?: '—' }}</span><span>{{ $lead->assignee ? trim($lead->assignee->firstname.' '.$lead->assignee->lastname) : 'Unassigned' }}</span><span>{{ $lead->dateadded?->format('d-m-Y') }}</span></article>
            @empty
                <p class="mc-empty mc-directory-empty">No leads found.</p>
            @endforelse
        </div>
        @if ($leads->hasPages())<div class="mc-pagination">{{ $leads->links() }}</div>@endif
    </section>
</x-admin-layout>
