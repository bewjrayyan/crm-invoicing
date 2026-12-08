<x-admin-layout title="Create Project" heading="Create project" description="Create an internal project on the Laravel database clone.">
    <a class="mc-customer-back" href="{{ route('staff.projects.index') }}">← Projects</a>
    <section class="mc-widget mc-customer-panel">
        <h2>Project details</h2>
        @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert" tabindex="-1"><strong>Check the project details:</strong> {{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('staff.projects.records.store') }}" class="mc-customer-form">
            @csrf
            <div class="mc-customer-form-grid">
                <div class="mc-form-field"><label for="project-name">Project name</label><input id="project-name" name="name" maxlength="600" value="{{ old('name') }}" required>@error('name')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-customer">Customer</label><select id="project-customer" name="clientid" required><option value="">Choose customer</option>@foreach ($customers as $customer)<option value="{{ $customer->userid }}" @selected(old('clientid', request('customer_id')) == $customer->userid)>{{ $customer->company ?: 'Customer #'.$customer->userid }}</option>@endforeach</select>@error('clientid')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-status">Status</label><select id="project-status" name="status" required>@foreach ([1 => 'Not Started', 2 => 'In Progress', 3 => 'On Hold', 4 => 'Finished', 5 => 'Cancelled'] as $id => $label)<option value="{{ $id }}" @selected(old('status', 2) == $id)>{{ $label }}</option>@endforeach</select>@error('status')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-billing">Billing type</label><select id="project-billing" name="billing_type" required>@foreach ([1 => 'Fixed cost', 2 => 'Project hours', 3 => 'Task hours'] as $id => $label)<option value="{{ $id }}" @selected(old('billing_type', 1) == $id)>{{ $label }}</option>@endforeach</select>@error('billing_type')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-start">Start date</label><input id="project-start" name="start_date" type="date" value="{{ old('start_date', now()->toDateString()) }}" required>@error('start_date')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-deadline">Deadline</label><input id="project-deadline" name="deadline" type="date" value="{{ old('deadline') }}">@error('deadline')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-cost">Fixed project cost</label><input id="project-cost" name="project_cost" type="number" min="0" step="0.01" value="{{ old('project_cost') }}">@error('project_cost')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-rate">Hourly rate</label><input id="project-rate" name="project_rate_per_hour" type="number" min="0" step="0.01" value="{{ old('project_rate_per_hour') }}">@error('project_rate_per_hour')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-hours">Estimated hours</label><input id="project-hours" name="estimated_hours" type="number" min="0" step="0.01" value="{{ old('estimated_hours') }}">@error('estimated_hours')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-members">Team members</label><select id="project-members" name="members[]" multiple size="6">@foreach ($staffMembers as $member)<option value="{{ $member->staffid }}" @selected(in_array($member->staffid, old('members', [$staff->getKey()])))>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select><small>The creator is always included so the project remains accessible.</small>@error('members')<small role="alert">{{ $message }}</small>@enderror</div>
                <div class="mc-form-field"><label for="project-description">Description</label><textarea id="project-description" name="description" rows="5" maxlength="30000">{{ old('description') }}</textarea>@error('description')<small role="alert">{{ $message }}</small>@enderror</div>
            </div>
            <p class="mc-empty">Customer-facing project settings start disabled. Creation does not send email or run module hooks; advanced settings, tags and custom fields still require migration.</p>
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Create internal project</button></div>
        </form>
    </section>
</x-admin-layout>
