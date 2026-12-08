<x-admin-layout title="Estimate Request Statuses" heading="Estimate Request Statuses" description="Manage the statuses used by quote requests and forms.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.index') }}">← Estimate Requests</a>
    @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert">{{ $errors->first() }}</div>@endif
    @if (session('error'))<div class="mc-alert mc-alert-warning" role="alert">{{ session('error') }}</div>@endif
    <section class="mc-widget mc-customer-panel"><h2>Statuses</h2><div class="mc-customer-records">
        @foreach ($statuses as $status)
            <div class="mc-customer-field"><span>{{ $status->name }} · {{ $counts[$status->id] ?? 0 }} request(s)@if ($status->flag) · {{ $status->flag }}@endif</span>
                @if ($writesEnabled)
                    <form method="POST" action="{{ route('staff.estimate-requests.statuses.save') }}" class="mc-customer-form">@csrf
                        <input type="hidden" name="id" value="{{ $status->id }}">
                        <label>Name <input name="name" value="{{ $status->name }}" maxlength="50" required></label>
                        <label>Color <input name="color" value="{{ $status->color }}" placeholder="#757575" pattern="#[0-9a-fA-F]{6}"></label>
                        <label>Order <input name="statusorder" type="number" min="0" max="10000" value="{{ $status->statusorder }}"></label>
                        <button type="submit" class="mc-primary-action">Save</button>
                    </form>
                    @if (! $status->flag && ! ($counts[$status->id] ?? 0))<form method="POST" action="{{ route('staff.estimate-requests.statuses.destroy', $status) }}" data-confirm="Delete this unused status?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete</button></form>@endif
                @endif
            </div>
        @endforeach
    </div></section>
    @if ($writesEnabled)<section class="mc-widget mc-customer-panel"><h2>Add status</h2><form method="POST" action="{{ route('staff.estimate-requests.statuses.save') }}" class="mc-customer-form">@csrf
        <div class="mc-customer-form-grid"><div class="mc-form-field"><label for="new-status-name">Name</label><input id="new-status-name" name="name" maxlength="50" required></div><div class="mc-form-field"><label for="new-status-color">Color</label><input id="new-status-color" name="color" placeholder="#757575" pattern="#[0-9a-fA-F]{6}"></div></div>
        <button type="submit" class="mc-primary-action">Add status</button>
    </form></section>@endif
</x-admin-layout>
