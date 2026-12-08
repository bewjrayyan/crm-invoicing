<x-admin-layout title="Create Estimate Request Form" heading="Create Estimate Request Form" description="Create a form definition on the Laravel clone.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.forms.index') }}">← Estimate Request Forms</a>
    <section class="mc-widget mc-customer-panel"><h2>New form</h2>
        @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert" tabindex="-1">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('staff.estimate-requests.forms.store') }}" class="mc-customer-form">
            @csrf
            <div class="mc-customer-form-grid">
                <div class="mc-form-field"><label for="new-request-form-name">Form name</label><input id="new-request-form-name" name="name" maxlength="191" value="{{ old('name') }}" required>@error('name')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="new-request-form-status">Default request status</label><select id="new-request-form-status" name="status" required><option value="">Choose status</option>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected(old('status') == $status->id)>{{ $status->name }}</option>@endforeach</select>@error('status')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="new-request-form-responsible">Responsible staff</label><select id="new-request-form-responsible" name="responsible"><option value="">Unassigned</option>@foreach ($staffMembers as $member)<option value="{{ $member->staffid }}" @selected(old('responsible') == $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select>@error('responsible')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="new-request-form-button">Submit button text</label><input id="new-request-form-button" name="submit_btn_name" maxlength="100" value="{{ old('submit_btn_name', 'Submit') }}" required>@error('submit_btn_name')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="new-request-form-success">Success message</label><textarea id="new-request-form-success" name="success_submit_msg" maxlength="10000" rows="4">{{ old('success_submit_msg', 'Thank you for your request.') }}</textarea></div>
            </div>
            <p class="mc-empty">The required email field is added automatically. Public submissions remain disabled until mail, upload, CAPTCHA and module hooks are migrated.</p>
            <div class="mc-form-actions"><button class="mc-primary-action" type="submit">Create form</button></div>
        </form>
    </section>
</x-admin-layout>
