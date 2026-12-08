<x-admin-layout title="Lead" :heading="$lead->name" description="Lead profile and activity.">
    <a class="mc-customer-back" href="{{ route('staff.leads.index') }}">← Leads</a>
    @if (! $lead->date_converted && ! $lead->client_id && auth('staff')->user()?->canPerform('create', 'customers'))
        <a class="mc-primary-action" href="{{ route('staff.leads.convert.create', $lead) }}">Convert to customer</a>
    @endif
    @if (config('legacy.leads.record_writes_enabled') && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'))
        <a class="mc-primary-action" href="{{ route('staff.leads.edit', $lead) }}">Edit lead</a>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Profile</h2><dl class="mc-customer-fields">
        @foreach ([
            'Name' => $lead->name,
            'Company' => $lead->company,
            'Title' => $lead->title,
            'Status' => $lead->leadStatus?->name,
            'Source' => $lead->leadSource?->name,
            'Assigned to' => $lead->assignee ? trim($lead->assignee->firstname.' '.$lead->assignee->lastname) : null,
            'Created by' => $lead->creator ? trim($lead->creator->firstname.' '.$lead->creator->lastname) : null,
            'Email' => $lead->email,
            'Phone' => $lead->phonenumber,
            'Website' => $lead->website,
            'Address' => $lead->address ? strip_tags($lead->address) : null,
            'Lead value' => $lead->lead_value,
            'Added' => $lead->dateadded?->format('d-m-Y H:i'),
            'Last contact' => $lead->lastcontact?->format('d-m-Y H:i'),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    @if ($lead->description)<section class="mc-widget mc-customer-panel"><h2>Description</h2><p class="mc-project-description">{{ strip_tags($lead->description) }}</p></section>@endif
    @if ($leadCustomFields->isNotEmpty() || $tags->isNotEmpty())
        <section class="mc-widget mc-customer-panel"><h2>Tags and custom fields</h2><dl class="mc-customer-fields">
            @if ($tags->isNotEmpty())<div class="mc-customer-field"><dt>Tags</dt><dd>{{ $tags->implode(', ') }}</dd></div>@endif
            @foreach ($leadCustomFields as $field)
                <div class="mc-customer-field"><dt>{{ $field->name }}</dt><dd>{{ $customFields->plainText($leadCustomFieldValues[$field->id] ?? null) ?: '—' }}</dd></div>
            @endforeach
        </dl></section>
    @endif
    <section id="lead-notes" class="mc-widget mc-customer-panel"><h2>Notes</h2><div class="mc-customer-records">
        @if ($notesWritesEnabled)<form method="POST" action="{{ route('staff.leads.notes.store', $lead) }}" class="mc-ticket-note-form">@csrf<label for="lead-note-new">Add note</label><textarea id="lead-note-new" name="description" rows="4" maxlength="10000" required @error('description') aria-invalid="true" aria-describedby="lead-note-error" @enderror>{{ old('description') }}</textarea>@error('description')<span id="lead-note-error" role="alert">{{ $message }}</span>@enderror<label for="lead-contacted-at">Contacted at (optional)</label><input id="lead-contacted-at" type="datetime-local" name="contacted_at" value="{{ old('contacted_at') }}" max="{{ $legacyNow->format('Y-m-d\TH:i') }}" @error('contacted_at') aria-invalid="true" aria-describedby="lead-contacted-error" @enderror>@error('contacted_at')<span id="lead-contacted-error" role="alert">{{ $message }}</span>@enderror<button type="submit" class="mc-primary-action">Add note</button></form>@endif
        @forelse ($notes as $note)
            <article class="mc-ticket-message"><time>{{ $note->dateadded }}</time>@if ($note->date_contacted)<span> · Contacted {{ $note->date_contacted }}</span>@endif<p class="mc-legacy-note-text">{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $note->description ?? '')) }}</p>
                @if ($notesWritesEnabled && ((int) $note->addedfrom === (int) auth('staff')->id() || auth('staff')->user()?->isAdministrator()))
                    <details><summary>Edit note</summary><form method="POST" action="{{ route('staff.leads.notes.update', [$lead, $note->id]) }}" class="mc-ticket-note-form">@csrf @method('PUT')<label for="lead-note-{{ $note->id }}">Note</label><textarea id="lead-note-{{ $note->id }}" name="description" rows="3" maxlength="10000" required>{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $note->description ?? '')) }}</textarea><button type="submit" class="mc-primary-action">Save note</button></form></details>
                    <form method="POST" action="{{ route('staff.leads.notes.destroy', [$lead, $note->id]) }}" data-confirm="Delete this note?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete note</button></form>
                @endif
            </article>
        @empty<p class="mc-empty">No notes recorded.</p>@endforelse
    </div></section>
    <section id="lead-attachments" class="mc-widget mc-customer-panel"><h2>Attachments</h2><div class="mc-customer-records">
        @if ($attachmentWritesEnabled)
            <form method="POST" action="{{ route('staff.leads.attachments.store', $lead) }}" enctype="multipart/form-data" class="mc-ticket-note-form">
                @csrf
                <label for="lead-attachment-file">Add attachment (up to 10 MB)</label><input id="lead-attachment-file" type="file" name="file" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.mp4,.txt" required @error('file') aria-invalid="true" aria-describedby="lead-attachment-file-error" @enderror>@error('file')<span id="lead-attachment-file-error" role="alert">{{ $message }}</span>@enderror
                <button type="submit" class="mc-primary-action">Upload attachment</button>
            </form>
        @endif
        @forelse ($attachments as $attachment)
            <div class="mc-ticket-message">@if (in_array($attachment->id, $downloadableAttachmentIds, true))<a href="{{ route('staff.leads.attachments.download', [$lead, $attachment->id]) }}" aria-label="Download {{ $attachment->file_name }}">{{ $attachment->file_name }}</a>@else<span>{{ $attachment->file_name }} · File unavailable in Laravel storage</span>@endif <time>· {{ $attachment->dateadded }}</time>
                @if ($attachmentWritesEnabled && in_array($attachment->id, $downloadableAttachmentIds, true) && ((int) $attachment->staffid === (int) auth('staff')->id() || auth('staff')->user()?->isAdministrator()))
                    <form method="POST" action="{{ route('staff.leads.attachments.destroy', [$lead, $attachment->id]) }}" data-confirm="Delete this attachment?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete" aria-label="Delete {{ $attachment->file_name }}">Delete attachment</button></form>
                @endif
            </div>
        @empty<p class="mc-empty">No attachments recorded.</p>@endforelse
    </div></section>
    <section id="lead-reminders" class="mc-widget mc-customer-panel"><h2>Reminders</h2><div class="mc-customer-records">
        @if ($reminderWritesEnabled)
            <form method="POST" action="{{ route('staff.leads.reminders.store', $lead) }}" class="mc-ticket-note-form">
                @csrf
                <label for="lead-reminder-date">Remind at</label><input id="lead-reminder-date" type="datetime-local" name="date" value="{{ old('_method') === 'PUT' ? '' : old('date') }}" min="{{ $legacyNow->format('Y-m-d\TH:i') }}" required @if (old('_method') !== 'PUT') @error('date') aria-invalid="true" aria-describedby="lead-reminder-date-error" @enderror @endif>@if (old('_method') !== 'PUT') @error('date')<span id="lead-reminder-date-error" role="alert">{{ $message }}</span>@enderror @endif
                <label for="lead-reminder-staff">Staff member</label><select id="lead-reminder-staff" name="staff" required @if (old('_method') !== 'PUT') @error('staff') aria-invalid="true" aria-describedby="lead-reminder-staff-error" @enderror @endif>@foreach ($activeStaff as $member)<option value="{{ $member->staffid }}" @selected((int) (old('_method') === 'PUT' ? auth('staff')->id() : old('staff', auth('staff')->id())) === (int) $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select>@if (old('_method') !== 'PUT') @error('staff')<span id="lead-reminder-staff-error" role="alert">{{ $message }}</span>@enderror @endif
                <label for="lead-reminder-description">Description</label><textarea id="lead-reminder-description" name="description" rows="3" maxlength="10000" required @if (old('_method') !== 'PUT') @error('description') aria-invalid="true" aria-describedby="lead-reminder-description-error" @enderror @endif>{{ old('_method') === 'PUT' ? '' : old('description') }}</textarea>@if (old('_method') !== 'PUT') @error('description')<span id="lead-reminder-description-error" role="alert">{{ $message }}</span>@enderror @endif
                <label><input type="checkbox" name="notify_by_email" value="1" @checked(old('notify_by_email'))> Notify by email when cron delivery is configured</label>
                <button type="submit" class="mc-primary-action">Add reminder</button>
            </form>
        @endif
        @forelse ($reminders as $reminder)
            @php($reminderAssignee = $reminderStaff->get($reminder->staff))
            @php($editingReminder = old('_method') === 'PUT' && (int) old('reminder_id') === (int) $reminder->id)
            <article class="mc-ticket-message"><time>{{ $reminder->date }}</time><strong>{{ $reminderAssignee ? trim($reminderAssignee->firstname.' '.$reminderAssignee->lastname) : 'Staff #'.$reminder->staff }} · {{ $reminder->isnotified ? 'Notified' : 'Pending' }}</strong><p>{{ strip_tags($reminder->description ?? '') }}</p>
                @if ($reminderWritesEnabled && ((int) $reminder->creator === (int) auth('staff')->id() || auth('staff')->user()?->isAdministrator()))
                    @if (! $reminder->isnotified)
                        <details @if ($editingReminder && $errors->any()) open @endif><summary>Edit reminder</summary><form method="POST" action="{{ route('staff.leads.reminders.update', [$lead, $reminder->id]) }}" class="mc-ticket-note-form">@csrf @method('PUT')<input type="hidden" name="reminder_id" value="{{ $reminder->id }}">
                            <label for="lead-reminder-date-{{ $reminder->id }}">Remind at</label><input id="lead-reminder-date-{{ $reminder->id }}" type="datetime-local" name="date" value="{{ $editingReminder ? old('date') : str_replace(' ', 'T', substr($reminder->date, 0, 16)) }}" required @if ($editingReminder) @error('date') aria-invalid="true" aria-describedby="lead-reminder-date-error-{{ $reminder->id }}" @enderror @endif>@if ($editingReminder) @error('date')<span id="lead-reminder-date-error-{{ $reminder->id }}" role="alert">{{ $message }}</span>@enderror @endif
                            <label for="lead-reminder-staff-{{ $reminder->id }}">Staff member</label><select id="lead-reminder-staff-{{ $reminder->id }}" name="staff" required @if ($editingReminder) @error('staff') aria-invalid="true" aria-describedby="lead-reminder-staff-error-{{ $reminder->id }}" @enderror @endif>@foreach ($activeStaff as $member)<option value="{{ $member->staffid }}" @selected((int) ($editingReminder ? old('staff') : $reminder->staff) === (int) $member->staffid)>{{ trim($member->firstname.' '.$member->lastname) }}</option>@endforeach</select>@if ($editingReminder) @error('staff')<span id="lead-reminder-staff-error-{{ $reminder->id }}" role="alert">{{ $message }}</span>@enderror @endif
                            <label for="lead-reminder-description-{{ $reminder->id }}">Description</label><textarea id="lead-reminder-description-{{ $reminder->id }}" name="description" rows="3" maxlength="10000" required @if ($editingReminder) @error('description') aria-invalid="true" aria-describedby="lead-reminder-description-error-{{ $reminder->id }}" @enderror @endif>{{ $editingReminder ? old('description') : strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $reminder->description ?? '')) }}</textarea>@if ($editingReminder) @error('description')<span id="lead-reminder-description-error-{{ $reminder->id }}" role="alert">{{ $message }}</span>@enderror @endif
                            <label><input type="checkbox" name="notify_by_email" value="1" @checked($editingReminder ? old('notify_by_email') : $reminder->notify_by_email)> Notify by email when cron delivery is configured</label><button type="submit" class="mc-primary-action">Save reminder</button>
                        </form></details>
                    @endif
                    <form method="POST" action="{{ route('staff.leads.reminders.destroy', [$lead, $reminder->id]) }}" data-confirm="Delete this reminder?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete reminder</button></form>
                @endif
            </article>
        @empty<p class="mc-empty">No reminders recorded.</p>@endforelse
    </div></section>
    <section class="mc-widget mc-customer-panel"><h2>Activity</h2><div class="mc-customer-records">@forelse ($activity as $entry)<article class="mc-ticket-message"><time>{{ $entry->date }}</time><strong>{{ $entry->full_name ?: 'System' }}</strong><p>{{ $entry->description }}</p></article>@empty<p class="mc-empty">No activity recorded.</p>@endforelse</div></section>
</x-admin-layout>
