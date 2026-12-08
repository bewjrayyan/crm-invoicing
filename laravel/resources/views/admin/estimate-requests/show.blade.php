<x-admin-layout title="Estimate Request #{{ $estimateRequest->id }}" :heading="'Estimate Request #'.$estimateRequest->id" description="Submission, assignment and current status.">
    <a class="mc-customer-back" href="{{ route('staff.estimate-requests.index') }}">← Estimate Requests</a>
    @if ($errors->any())<div class="mc-alert mc-alert-warning" role="alert">{{ $errors->first() }}</div>@endif
    <section class="mc-widget mc-customer-panel"><h2>Request details</h2><dl class="mc-customer-fields">
        @foreach (['Email' => $estimateRequest->email, 'Form' => $estimateRequest->form?->name ?: 'Form unavailable', 'Status' => $estimateRequest->statusRecord?->name ?: '—', 'Assigned' => $estimateRequest->assignee ? trim($estimateRequest->assignee->firstname.' '.$estimateRequest->assignee->lastname) : 'Unassigned', 'Received' => $estimateRequest->date_added?->format('d-m-Y H:i'), 'Estimated' => $estimateRequest->date_estimated?->format('d-m-Y H:i')] as $label => $value)
            <div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
        @endforeach
        @foreach ($submission as $field)<div class="mc-customer-field"><dt>{{ $field['label'] }}</dt><dd style="white-space:pre-line">{{ $field['value'] ?: '—' }}</dd></div>@endforeach
    </dl></section>
    @if (($matchingContact && $staff->canPerform('view', 'customers')) || ($matchingLead && $staff->canPerform('view', 'leads')))
        <section class="mc-widget mc-customer-panel"><h2>Related records</h2><div class="mc-customer-records">
            @if ($matchingContact && $staff->canPerform('view', 'customers'))
                <a class="mc-customer-group" href="{{ route('staff.customers.show', $matchingContact->userid) }}">Customer contact: {{ trim($matchingContact->firstname.' '.$matchingContact->lastname) }}</a>
            @endif
            @if ($matchingLead && $staff->canPerform('view', 'leads'))
                <a class="mc-customer-group" href="{{ route('staff.leads.show', $matchingLead->id) }}">Lead: {{ $matchingLead->name }}</a>
            @endif
        </div></section>
    @endif
    @if ($canEdit)
        <section class="mc-widget mc-customer-panel"><h2>Manage request</h2>
            <form method="POST" action="{{ route('staff.estimate-requests.status.update', $estimateRequest) }}" class="mc-customer-form">@csrf
                <div class="mc-form-field"><label for="estimate-request-status">Status</label><select id="estimate-request-status" name="status" required>@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected(old('status', $estimateRequest->status) == $status->id)>{{ $status->name }}</option>@endforeach</select></div>
                <label><input type="checkbox" name="integration_gap_acknowledged" value="1" required> I understand legacy module hooks are not run.</label>
                <button type="submit" class="mc-primary-action">Save status</button>
            </form>
            <form method="POST" action="{{ route('staff.estimate-requests.assigned.update', $estimateRequest) }}" class="mc-customer-form">@csrf
                <div class="mc-form-field"><label for="estimate-request-assigned">Assigned staff</label><select id="estimate-request-assigned" name="assigned" required><option value="0">Unassigned</option>@foreach ($staffMembers as $person)<option value="{{ $person->staffid }}" @selected(old('assigned', $estimateRequest->assigned) == $person->staffid)>{{ trim($person->firstname.' '.$person->lastname) }}</option>@endforeach</select></div>
                <label><input type="checkbox" name="integration_gap_acknowledged" value="1" required> I understand assignment email and realtime notification are not sent.</label>
                <button type="submit" class="mc-primary-action">Save assignment</button>
            </form>
        </section>
    @endif
    <section class="mc-widget mc-customer-panel"><h2>Tags</h2><div class="mc-customer-records">@forelse ($tags as $tag)<span class="mc-customer-group">{{ $tag }}</span>@empty<p class="mc-empty">No tags.</p>@endforelse</div>
        @if ($canEdit)<form method="POST" action="{{ route('staff.estimate-requests.tags.update', $estimateRequest) }}" class="mc-customer-form">@csrf
            <label for="estimate-request-tags">Comma-separated tags</label><input id="estimate-request-tags" name="tags" maxlength="2200" value="{{ old('tags', $tags->implode(', ')) }}">
            @error('tags')<small class="text-danger" role="alert">{{ $message }}</small>@enderror
            <button type="submit" class="mc-primary-action">Save tags</button>
        </form>@endif
    </section>
    <section class="mc-widget mc-customer-panel"><h2>Attachments</h2><div class="mc-customer-records">
        @forelse ($attachments as $attachment)
            <p>
                @if (in_array($attachment->id, $downloadableAttachmentIds, true))
                    <a href="{{ route('staff.estimate-requests.attachments.download', [$estimateRequest, $attachment->id]) }}">{{ $attachment->file_name }}</a>
                @else
                    {{ $attachment->file_name }} · File not yet imported into Laravel private storage
                @endif
            </p>
        @empty
            <p class="mc-empty">No attachments.</p>
        @endforelse
    </div></section>
    @if ($canDelete)
        <section class="mc-widget mc-customer-panel"><h2>Delete request</h2>
            <p>Deletion removes the request, tags and attachment records. Imported files move to private recovery storage; requests with missing attachments cannot be deleted.</p>
            <form method="POST" action="{{ route('staff.estimate-requests.destroy', $estimateRequest) }}" data-confirm="Permanently delete this estimate request?">@csrf @method('DELETE')
                <label><input type="checkbox" name="integration_gap_acknowledged" value="1" required> I understand the legacy before-delete hook is not run.</label>
                <button type="submit" class="mc-ticket-delete">Delete request</button>
            </form>
        </section>
    @endif
</x-admin-layout>
