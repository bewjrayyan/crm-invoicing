<x-admin-layout :title="$record ? 'Edit goal' : 'New goal'" :heading="$record ? 'Edit goal' : 'New goal'">
    <section class="mc-widget mc-customer-panel">
        <a href="{{ $record ? route('staff.goals.show', $record->id) : route('staff.goals.index') }}">Back to goals</a>
        @if ($errors->any())<div role="alert" class="mc-empty"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ $record ? route('staff.goals.update', $record->id) : route('staff.goals.store') }}" class="mc-customer-form">@csrf
            <div class="mc-customer-form-grid">
                <div class="mc-form-field"><label for="goal-subject">Subject *</label><input id="goal-subject" name="subject" value="{{ old('subject', $record?->subject) }}" maxlength="400" required></div>
                <div class="mc-form-field"><label for="goal-type">Type *</label><select id="goal-type" name="goal_type" required>@foreach ($types as $key => $label)<option value="{{ $key }}" @selected(old('goal_type', $record?->goal_type) == $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="goal-target">Target *</label><input id="goal-target" type="number" name="achievement" min="1" max="2147483647" step="1" value="{{ old('achievement', $record?->achievement) }}" required></div>
                <div class="mc-form-field"><label for="goal-staff">Staff</label><select id="goal-staff" name="staff_id"><option value="0">All staff</option>@foreach ($members as $member)<option value="{{ $member->staffid }}" @selected(old('staff_id', $record?->staff_id) == $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="goal-start">Start date *</label><input id="goal-start" type="date" name="start_date" value="{{ old('start_date', $record?->start_date) }}" required></div>
                <div class="mc-form-field"><label for="goal-end">End date *</label><input id="goal-end" type="date" name="end_date" value="{{ old('end_date', $record?->end_date) }}" required></div>
                <div class="mc-form-field"><label for="goal-contract">Contract type (required for contract goals)</label><select id="goal-contract" name="contract_type"><option value="0">Not selected</option>@foreach ($contractTypes as $contractType)<option value="{{ $contractType->id }}" @selected(old('contract_type', $record?->contract_type) == $contractType->id)>{{ $contractType->name }}</option>@endforeach</select></div>
            </div>
            <div class="mc-form-field"><label for="goal-description">Description</label><textarea id="goal-description" name="description" rows="4" maxlength="10000">{{ old('description', $record?->description) }}</textarea></div>
            <fieldset class="mc-group-field"><legend>Notification preferences</legend>
                <input type="hidden" name="notify_when_achieve" value="0"><label><input type="checkbox" name="notify_when_achieve" value="1" @checked(old('notify_when_achieve', $record?->notify_when_achieve ?? true))> Notify when achieved</label>
                <input type="hidden" name="notify_when_fail" value="0"><label><input type="checkbox" name="notify_when_fail" value="1" @checked(old('notify_when_fail', $record?->notify_when_fail ?? true))> Notify when failed</label>
            </fieldset>
            <label><input type="checkbox" name="acknowledge_notifications" value="1" required> I understand this Laravel action saves preferences only; goal notifications are not sent.</label>
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Save goal</button></div>
        </form>
    </section>
</x-admin-layout>
