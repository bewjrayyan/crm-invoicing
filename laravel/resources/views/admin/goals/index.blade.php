<x-admin-layout title="Goals" heading="Goals" description="Track team and staff goals.">
    <section class="mc-widget">
        <div class="mc-customer-toolbar"><h2>All goals</h2>@if ($writesEnabled && auth('staff')->user()->canPerform('create', 'goals'))<a class="mc-primary-action" href="{{ route('staff.goals.create') }}">New goal</a>@endif</div>
        <form method="GET" action="{{ route('staff.goals.index') }}" class="mc-directory-search mc-sales-filters">
            <label for="goal-search">Subject</label><input id="goal-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="goal-type">Type</label><select id="goal-type" name="type"><option value="">All types</option>@foreach ($types as $key => $label)<option value="{{ $key }}" @selected($type == $key)>{{ $label }}</option>@endforeach</select>
            <label for="goal-notified">Notification status</label><select id="goal-notified" name="notified"><option value="">All</option><option value="0" @selected($notified === '0')>Not processed</option><option value="1" @selected($notified === '1')>Processed</option></select>
            <button class="mc-primary-action" type="submit">Filter</button><a href="{{ route('staff.goals.index') }}">Clear</a>
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Subject</th><th scope="col">Type</th><th scope="col">Target</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Notification status</th></tr></thead><tbody>
            @forelse ($goals as $goal)
                <tr><td><a href="{{ route('staff.goals.show', $goal->id) }}">{{ $goal->subject }}</a></td><td>{{ $types[$goal->goal_type] ?? 'Module type #'.$goal->goal_type }}</td><td>{{ number_format($goal->achievement) }}</td><td>{{ $goal->start_date }}</td><td>{{ $goal->end_date }}</td><td>{{ $goal->notified ? 'Processed' : 'Not processed' }}</td></tr>
            @empty<tr><td colspan="6" class="mc-empty">No goals found.</td></tr>@endforelse
        </tbody></table></div>
        @if ($goals->hasPages())<div class="mc-pagination">{{ $goals->links() }}</div>@endif
    </section>
</x-admin-layout>
