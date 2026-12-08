<x-admin-layout title="Ticket" :heading="'#'.$ticket->ticketid.' '.$ticket->subject" description="Ticket conversation and details.">
    <a class="mc-customer-back" href="{{ route('staff.tickets.index') }}">← Support Tickets</a>
    <section class="mc-widget mc-customer-panel"><h2>Ticket details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Customer' => $ticket->customer?->company ?: ($ticket->name ?: $ticket->email),
            'Status' => $ticket->statusRecord?->name ?: 'Status #'.$ticket->status,
            'Priority' => $ticket->priorityRecord?->name ?: 'Priority #'.$ticket->priority,
            'Department' => $ticket->departmentRecord?->name ?: 'Department #'.$ticket->department,
            'Created' => $ticket->date?->format('d-m-Y H:i'),
            'Last reply' => $ticket->lastreply?->format('d-m-Y H:i'),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
        @foreach ($customFieldValues as $field)<div class="mc-customer-field"><dt>{{ $field->name }}</dt><dd class="whitespace-pre-line">@if ($field->url)<a href="{{ $field->url }}" target="_blank" rel="noopener noreferrer">{{ $field->value }}</a>@else{{ $field->value }}@endif</dd></div>@endforeach
    </dl></section>
    @if ($writesEnabled)
        <section class="mc-widget mc-customer-panel"><h2>Change status</h2><form method="POST" action="{{ route('staff.tickets.status.update', $ticket) }}" class="mc-ticket-status-form">@csrf<label for="ticket-status">Status</label><select id="ticket-status" name="status" required>@foreach ($statuses as $status)<option value="{{ $status->ticketstatusid }}" @selected((int) $ticket->status === $status->ticketstatusid)>{{ $status->name }}</option>@endforeach</select><button class="mc-primary-action" type="submit">Save status</button></form></section>
    @endif
    @if ($customFieldWritesEnabled && $editableCustomFields->isNotEmpty())
        <section class="mc-widget mc-customer-panel"><h2>Edit ticket custom fields</h2>
            <form method="POST" action="{{ route('staff.tickets.custom-fields.update', $ticket) }}" class="mc-customer-form">@csrf
                <div class="mc-customer-form-grid">
                    @foreach ($editableCustomFields as $field)
                        @php
                            $key = 'custom_fields.tickets.'.$field->id;
                            $name = 'custom_fields[tickets]['.$field->id.']';
                            $raw = $rawCustomFieldValues[$field->id] ?? $field->default_value ?? '';
                            $plain = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $raw)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $choices = $customFields->options($field);
                            $selected = (array) old($key, array_map('trim', array_filter(explode(',', $raw))));
                            $linkUrl = preg_match('/href=["\']([^"\']+)["\']/i', $raw, $linkMatch) ? html_entity_decode($linkMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
                        @endphp
                        <div class="mc-form-field">
                            <label for="ticket-field-{{ $field->id }}">{{ $field->name }}@if ($field->required) <span aria-hidden="true">*</span>@endif</label>
                            @if ($field->type === 'textarea')
                                <textarea id="ticket-field-{{ $field->id }}" name="{{ $name }}" rows="4" maxlength="10000" @required($field->required)>{{ old($key, $plain) }}</textarea>
                            @elseif (in_array($field->type, ['select', 'multiselect'], true))
                                <select id="ticket-field-{{ $field->id }}" name="{{ $name }}{{ $field->type === 'multiselect' ? '[]' : '' }}" @if ($field->type === 'multiselect') multiple @endif @required($field->required)>
                                    @if ($field->type === 'select')<option value="">Select</option>@endif
                                    @foreach ($choices as $choice)<option value="{{ $choice }}" @selected($field->type === 'multiselect' ? in_array($choice, $selected, true) : old($key, $plain) === $choice)>{{ $choice }}</option>@endforeach
                                </select>
                            @elseif ($field->type === 'checkbox')
                                <div class="mc-group-field"><div>@foreach ($choices as $choice)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>@endforeach</div></div>
                            @elseif ($field->type === 'link')
                                <input id="ticket-field-{{ $field->id }}" type="url" name="{{ $name }}[url]" maxlength="2000" value="{{ old($key.'.url', $linkUrl) }}" placeholder="https://example.com" @required($field->required)>
                                <input type="text" name="{{ $name }}[title]" maxlength="255" value="{{ old($key.'.title', $linkUrl ? $plain : '') }}" placeholder="Link title">
                            @else
                                <input id="ticket-field-{{ $field->id }}" type="{{ match ($field->type) { 'number' => 'number', 'date_picker' => 'date', 'date_picker_time' => 'datetime-local', default => 'text' } }}" name="{{ $name }}" value="{{ old($key, $field->type === 'date_picker_time' ? str_replace(' ', 'T', substr($plain, 0, 16)) : $plain) }}" @if ($field->type === 'number') step="any" @endif @required($field->required)>
                            @endif
                            @error($key)<small class="text-danger" role="alert">{{ $message }}</small>@enderror
                            @error($key.'.url')<small class="text-danger" role="alert">{{ $message }}</small>@enderror
                        </div>
                    @endforeach
                </div>
                @error('custom_fields')<div class="mc-alert mc-alert-warning" role="alert">{{ $message }}</div>@enderror
                <button type="submit" class="mc-primary-action">Save custom fields</button>
            </form>
        </section>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Conversation</h2><div class="mc-customer-records">
        <article class="mc-ticket-message"><strong>{{ $ticket->name ?: $ticket->email ?: 'Customer' }}</strong><time>{{ $ticket->date?->format('d-m-Y H:i') }}</time><div class="mc-ticket-content">{!! $safeTicketMessage !!}</div>
            @foreach ($ticket->attachments->whereNull('replyid') as $attachment)
                <div class="mc-ticket-attachment">@if (in_array($attachment->id, $downloadableAttachmentIds, true))<a href="{{ route('staff.tickets.attachments.download', $attachment) }}">{{ $attachment->file_name }}</a>@else<span>{{ $attachment->file_name }} · File unavailable in Laravel storage</span>@endif
                    @if ($attachmentDeleteEnabled && in_array($attachment->id, $downloadableAttachmentIds, true))<form method="POST" action="{{ route('staff.tickets.attachments.destroy', [$ticket, $attachment]) }}" data-confirm="Delete this attachment?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete attachment</button></form>@endif
                </div>
            @endforeach
        </article>
        @foreach ($ticket->replies as $reply)
            <article class="mc-ticket-message"><strong>{{ $reply->name ?: $reply->email ?: ($reply->admin ? 'Staff #'.$reply->admin : 'Customer') }}</strong><time>{{ $reply->date?->format('d-m-Y H:i') }}</time><div class="mc-ticket-content">{!! $safeReplyMessages[$reply->id] !!}</div>
                @foreach ($ticket->attachments->where('replyid', $reply->id) as $attachment)
                    <div class="mc-ticket-attachment">@if (in_array($attachment->id, $downloadableAttachmentIds, true))<a href="{{ route('staff.tickets.attachments.download', $attachment) }}">{{ $attachment->file_name }}</a>@else<span>{{ $attachment->file_name }} · File unavailable in Laravel storage</span>@endif
                        @if ($attachmentDeleteEnabled && in_array($attachment->id, $downloadableAttachmentIds, true))<form method="POST" action="{{ route('staff.tickets.attachments.destroy', [$ticket, $attachment]) }}" data-confirm="Delete this attachment?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete attachment</button></form>@endif
                    </div>
                @endforeach
            </article>
        @endforeach
    </div>
        @if ($replyWritesEnabled)
            <form method="POST" action="{{ route('staff.tickets.replies.store', $ticket) }}" class="mc-ticket-note-form" enctype="multipart/form-data">@csrf
                <input type="hidden" name="submission_token" value="{{ $replyToken }}">
                <label for="ticket-reply-message">Reply</label>
                <textarea id="ticket-reply-message" name="message" rows="7" maxlength="10000" required>{{ old('message') }}</textarea>
                <label for="ticket-reply-status">Status after reply</label>
                <select id="ticket-reply-status" name="status" required>@foreach ($statuses as $status)<option value="{{ $status->ticketstatusid }}" @selected(old('status', $ticket->status) == $status->ticketstatusid)>{{ $status->name }}</option>@endforeach</select>
                @if ($attachmentWritesEnabled && $maximumAttachments > 0)
                    <label for="ticket-reply-attachments">Attachments (up to {{ $maximumAttachments }}, 10 MB each)</label>
                    <input id="ticket-reply-attachments" type="file" name="attachments[]" multiple>
                    @error('attachments')
                        <span role="alert">{{ $message }}</span>
                    @enderror
                    @error('attachments.0')
                        <span role="alert">{{ $message }}</span>
                    @enderror
                @endif
                <label><input type="checkbox" name="no_email_ack" value="1" required> I understand this reply is saved without sending email or notifications.</label>
                <div class="mc-form-actions"><button type="submit" class="mc-primary-action">Save reply without email</button><button type="submit" name="return_to_list" value="1" class="mc-invoice-secondary">Save and return to list</button></div>
            </form>
        @endif
    </section>
    <section class="mc-widget mc-customer-panel"><h2>Internal notes</h2><div class="mc-customer-records">
        @forelse ($ticket->notes as $note)
            <article class="mc-ticket-message"><strong>{{ trim(($note->author?->firstname ?? 'Staff').' '.($note->author?->lastname ?? '')) }}</strong><time>{{ $note->dateadded?->format('d-m-Y H:i') }}</time><div class="mc-ticket-content">{!! $safeNotes[$note->id] !!}</div>
                @if ($writesEnabled && ($staff->isAdministrator() || (int) $note->addedfrom === (int) $staff->getKey()))
                    <form method="POST" action="{{ route('staff.tickets.notes.update', [$ticket, $note]) }}" class="mc-ticket-note-form">@csrf @method('PUT')<label for="note-{{ $note->id }}">Edit note</label><textarea id="note-{{ $note->id }}" name="description" rows="3" maxlength="10000" required>{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $note->description)) }}</textarea><button type="submit" class="mc-primary-action">Save note</button></form>
                    <form method="POST" action="{{ route('staff.tickets.notes.destroy', [$ticket, $note]) }}">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete note</button></form>
                @endif
            </article>
        @empty
            <p class="mc-empty">No internal notes.</p>
        @endforelse
        @if ($writesEnabled)
            <form method="POST" action="{{ route('staff.tickets.notes.store', $ticket) }}" class="mc-ticket-note-form">@csrf<label for="new-ticket-note">Add internal note</label><textarea id="new-ticket-note" name="description" rows="4" maxlength="10000" required>{{ old('description') }}</textarea><button type="submit" class="mc-primary-action">Add note</button></form>
        @endif
    </div></section>
</x-admin-layout>
