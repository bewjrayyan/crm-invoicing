<x-admin-layout title="Contracts" heading="Contracts" description="Contract register from the Laravel database clone.">
    <section class="mc-widget mc-customer-panel"><h2>Overview</h2><div class="mc-customer-records">
        <a class="mc-customer-group" href="{{ route('staff.contracts.index', ['status' => 'active']) }}">Active · {{ $counts['active'] }}</a>
        <a class="mc-customer-group" href="{{ route('staff.contracts.index', ['status' => 'expired']) }}">Expired · {{ $counts['expired'] }}</a>
        <a class="mc-customer-group" href="{{ route('staff.contracts.index', ['status' => 'trash']) }}">Trash · {{ $counts['trash'] }}</a>
    </div></section>
    <section class="mc-widget"><h2>All contracts</h2>
        <form method="GET" action="{{ route('staff.contracts.index') }}" class="mc-directory-search mc-sales-filters">
            <label for="contract-search">Subject or customer</label><input id="contract-search" name="q" value="{{ $search }}" maxlength="100">
            <label for="contract-status">Status</label><select id="contract-status" name="status"><option value="">All</option>@foreach (['active' => 'Active', 'expired' => 'Expired', 'trash' => 'Trash', 'signed' => 'Signed', 'unsigned' => 'Unsigned'] as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
            <label for="contract-type">Type</label><select id="contract-type" name="type"><option value="">All</option>@foreach ($types as $type)<option value="{{ $type->id }}" @selected($typeId == $type->id)>{{ $type->name }}</option>@endforeach</select>
            @if ($clientId)<input type="hidden" name="client_id" value="{{ $clientId }}">@endif
            <button type="submit" class="mc-primary-action">Filter</button>
            @if ($search || $status || $typeId || $clientId)<a href="{{ route('staff.contracts.index') }}">Clear</a>@endif
        </form>
        <div class="mc-sales-table-wrap"><table class="mc-sales-table"><thead><tr><th scope="col">Subject</th><th scope="col">Customer</th><th scope="col">Type</th><th scope="col">Value</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Signature</th></tr></thead><tbody>
            @forelse ($contracts as $contract)
                <tr><td><a href="{{ route('staff.contracts.show', $contract) }}">{{ $contract->subject ?: 'Contract #'.$contract->id }}</a>@if ($contract->trash)<p class="mc-sales-item-note">Trash</p>@endif</td><td>{{ $contract->customer?->company ?: 'Customer #'.$contract->client }}</td><td>{{ $contract->contractType?->name ?: '—' }}</td><td>{{ $contract->contract_value === null ? '—' : number_format((float) $contract->contract_value, 2) }}</td><td>{{ $contract->datestart?->format('d-m-Y') ?: '—' }}</td><td>{{ $contract->dateend?->format('d-m-Y') ?: '—' }}</td><td>{{ $contract->signed || $contract->marked_as_signed || $contract->signature ? 'Signed' : 'Unsigned' }}</td></tr>
            @empty<tr><td colspan="7" class="mc-empty">No visible contracts found.</td></tr>@endforelse
        </tbody></table></div>
        @if ($contracts->hasPages())<div class="mc-pagination">{{ $contracts->links() }}</div>@endif
    </section>
</x-admin-layout>
