<x-admin-layout title="Estimate Requests" heading="Estimate Requests" description="Quote requests submitted through public forms.">
    @if ($staff->isAdministrator())<div class="mc-form-actions"><a class="mc-customer-back" href="{{ route('staff.estimate-requests.statuses.index') }}">Manage statuses</a><a class="mc-customer-back" href="{{ route('staff.estimate-requests.forms.index') }}">Request forms</a></div>@endif
    <section class="mc-widget mc-customer-panel"><h2>Overview</h2><div class="mc-customer-records">
        @foreach ($statuses as $status)<a class="mc-customer-group" href="{{ route('staff.estimate-requests.index', ['status' => $status->id]) }}">{{ $status->name }} · {{ $statusCounts[$status->id] ?? 0 }}</a>@endforeach
    </div></section>
    <section class="mc-widget"><h2>Requests</h2>
        <form method="GET" action="{{ route('staff.estimate-requests.index') }}" class="mc-directory-search">
            <label for="request-search">Search email</label><input id="request-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="request-status">Status</label><select id="request-status" name="status"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected($statusId == $status->id)>{{ $status->name }}</option>@endforeach</select>
            @if ($staff->canPerform('view', 'estimate_request'))<label for="request-assigned">Assigned</label><select id="request-assigned" name="assigned"><option value="">All staff</option>@foreach ($staffMembers as $person)<option value="{{ $person->staffid }}" @selected($assignedId == $person->staffid)>{{ trim($person->firstname.' '.$person->lastname) }}</option>@endforeach</select>@endif
            <button class="mc-primary-action" type="submit">Filter</button>
        </form>
        <div class="mc-project-list">
            @forelse ($requests as $estimateRequest)<article class="mc-project-item mc-lead-item">
                <a href="{{ route('staff.estimate-requests.show', $estimateRequest) }}">#{{ $estimateRequest->id }} · {{ $estimateRequest->email }}</a>
                <span>{{ $estimateRequest->form?->name ?: 'Form unavailable' }}</span>
                <span>{{ $estimateRequest->statusRecord?->name ?: 'Status unavailable' }}</span>
                <span>{{ $estimateRequest->assignee ? trim($estimateRequest->assignee->firstname.' '.$estimateRequest->assignee->lastname) : 'Unassigned' }}</span>
                <span>{{ $estimateRequest->date_added?->format('d-m-Y H:i') }}</span>
            </article>@empty<p class="mc-empty mc-directory-empty">No estimate requests found.</p>@endforelse
        </div>
        @if ($requests->hasPages())<div class="mc-pagination">{{ $requests->links() }}</div>@endif
    </section>
</x-admin-layout>
