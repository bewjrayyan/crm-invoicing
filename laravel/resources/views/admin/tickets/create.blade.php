<x-admin-layout title="New ticket" heading="New support ticket" description="Create a customer or guest ticket in the Laravel database clone.">
    <a class="mc-customer-back" href="{{ route('staff.tickets.index') }}">← Support tickets</a>
    <section class="mc-widget mc-customer-panel">
        @if ($errors->any())<div class="mc-alert mc-alert-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('staff.tickets.store') }}" class="mc-customer-form" enctype="multipart/form-data">@csrf
            <input type="hidden" name="submission_token" value="{{ $token }}">
            <div class="mc-customer-form-grid">
                <div class="mc-form-field"><label for="ticket-contact">Customer contact</label><select id="ticket-contact" name="contact_id"><option value="">Guest / new email</option>@foreach ($contacts as $contact)<option value="{{ $contact->id }}" @selected(old('contact_id') == $contact->id)>{{ $contact->customer?->company ?: 'Customer #'.$contact->userid }} — {{ $contact->firstname }} {{ $contact->lastname }} ({{ $contact->email }})</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="ticket-name">Guest name</label><input id="ticket-name" name="name" value="{{ old('name') }}" maxlength="200" placeholder="Required for guest tickets"></div>
                <div class="mc-form-field"><label for="ticket-email">Guest email</label><input id="ticket-email" name="email" type="email" value="{{ old('email') }}" maxlength="255" placeholder="Required for guest tickets"></div>
                <div class="mc-form-field"><label for="ticket-department">Department</label><select id="ticket-department" name="department" required><option value="">Select department</option>@foreach ($departments as $department)<option value="{{ $department->departmentid }}" @selected(old('department') == $department->departmentid)>{{ $department->name }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="ticket-priority">Priority</label><select id="ticket-priority" name="priority" required><option value="">Select priority</option>@foreach ($priorities as $priority)<option value="{{ $priority->priorityid }}" @selected(old('priority') == $priority->priorityid)>{{ $priority->name }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="ticket-service">Service</label><select id="ticket-service" name="service"><option value="">None</option>@foreach ($services as $service)<option value="{{ $service->serviceid }}" @selected(old('service') == $service->serviceid)>{{ $service->name }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="ticket-assigned">Assign to staff</label><select id="ticket-assigned" name="assigned"><option value="">Unassigned</option>@foreach ($staffMembers as $person)<option value="{{ $person->staffid }}" @selected(old('assigned') == $person->staffid)>{{ $person->firstname }} {{ $person->lastname }}</option>@endforeach</select></div>
                <div class="mc-form-field"><label for="ticket-subject">Subject</label><input id="ticket-subject" name="subject" value="{{ old('subject') }}" maxlength="300" required></div>
            </div>
            <div class="mc-form-field"><label for="ticket-message">Message</label><textarea id="ticket-message" name="message" rows="8" maxlength="10000" required>{{ old('message') }}</textarea></div>
            @if ($attachmentWritesEnabled && $maximumAttachments > 0)
                <div class="mc-form-field"><label for="ticket-attachments">Attachments (up to {{ $maximumAttachments }}, 10 MB each)</label><input id="ticket-attachments" type="file" name="attachments[]" multiple></div>
            @endif
            <label><input type="checkbox" name="no_email_ack" value="1" required> I understand this ticket is saved without sending email or notifications.</label>
            <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Create ticket without email</button></div>
        </form>
    </section>
</x-admin-layout>
