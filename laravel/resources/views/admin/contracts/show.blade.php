<x-admin-layout title="Contract" :heading="$contract->subject ?: 'Contract #'.$contract->id" description="Contract terms, history, and related records.">
    <a class="mc-customer-back" href="{{ route('staff.contracts.index') }}">← Contracts</a>
    <section class="mc-widget mc-customer-panel"><h2>Contract details</h2><dl class="mc-customer-fields">
        @foreach ([
            'Subject' => $contract->subject,
            'Customer' => $contract->customer?->company ?: 'Customer #'.$contract->client,
            'Type' => $contract->contractType?->name,
            'Project' => $contract->project?->name,
            'Start date' => $contract->datestart?->format('d-m-Y'),
            'End date' => $contract->dateend?->format('d-m-Y'),
            'Value' => $contract->contract_value === null ? null : number_format((float) $contract->contract_value, 2),
            'Signature' => $contract->signed || $contract->marked_as_signed || $contract->signature ? 'Signed' : 'Unsigned',
            'Marked as signed' => $contract->marked_as_signed ? 'Yes' : 'No',
            'Trash' => $contract->trash ? 'Yes' : 'No',
            'Visible to customer' => $contract->not_visible_to_client ? 'No' : 'Yes',
            'Created by' => $contract->creator ? trim($contract->creator->firstname.' '.$contract->creator->lastname) : null,
            'Added' => $contract->dateadded?->format('d-m-Y H:i'),
            'Accepted' => $contract->acceptance_date?->format('d-m-Y H:i'),
        ] as $label => $value)<div class="mc-customer-field"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach
    </dl></section>
    @if ($contract->description)<section class="mc-widget mc-customer-panel"><h2>Description</h2><p class="mc-project-description">{{ $contract->description }}</p></section>@endif
    <section class="mc-widget mc-customer-panel"><h2>Terms</h2><div class="mc-contract-content">@if ($safeContent){!! $safeContent !!}@else<p class="mc-empty">No contract terms recorded.</p>@endif</div></section>
    <section class="mc-widget mc-customer-panel"><h2>Renewal history</h2><div class="mc-customer-records">@forelse ($renewals as $renewal)<article class="mc-ticket-message"><strong>{{ $renewal->renewed_by }}</strong><time>{{ $renewal->date_renewed }}</time><p>{{ $renewal->old_start_date }} → {{ $renewal->new_start_date }} · {{ $renewal->old_end_date ?: 'Open end' }} → {{ $renewal->new_end_date ?: 'Open end' }}</p><p>{{ $renewal->old_value ?? '—' }} → {{ $renewal->new_value ?? '—' }}</p></article>@empty<p class="mc-empty">No renewals recorded.</p>@endforelse</div></section>
    <section id="contract-notes" class="mc-widget mc-customer-panel"><h2>Notes</h2><div class="mc-customer-records">
        @if ($notesWritesEnabled)<form method="POST" action="{{ route('staff.contracts.notes.store', $contract) }}" class="mc-ticket-note-form">@csrf<label for="contract-note-new">Add note</label><textarea id="contract-note-new" name="description" rows="4" maxlength="10000" required @error('description') aria-invalid="true" aria-describedby="contract-note-error" @enderror>{{ old('description') }}</textarea>@error('description')<span id="contract-note-error" role="alert">{{ $message }}</span>@enderror<button type="submit" class="mc-primary-action">Add note</button></form>@endif
        @forelse ($notes as $note)
            <article class="mc-ticket-message"><time>{{ $note->dateadded }}</time><p class="mc-legacy-note-text">{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $note->description ?? '')) }}</p>
                @if ($notesWritesEnabled && ((int) $note->addedfrom === (int) auth('staff')->id() || auth('staff')->user()?->isAdministrator()))
                    <details><summary>Edit note</summary><form method="POST" action="{{ route('staff.contracts.notes.update', [$contract, $note->id]) }}" class="mc-ticket-note-form">@csrf @method('PUT')<label for="contract-note-{{ $note->id }}">Note</label><textarea id="contract-note-{{ $note->id }}" name="description" rows="3" maxlength="10000" required>{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $note->description ?? '')) }}</textarea><button type="submit" class="mc-primary-action">Save note</button></form></details>
                    <form method="POST" action="{{ route('staff.contracts.notes.destroy', [$contract, $note->id]) }}" data-confirm="Delete this note?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete note</button></form>
                @endif
            </article>
        @empty<p class="mc-empty">No notes recorded.</p>@endforelse
    </div></section>
    <section class="mc-widget mc-customer-panel"><h2>Comments</h2><div class="mc-customer-records">@forelse ($comments as $comment)<article class="mc-ticket-message"><time>{{ $comment->dateadded }}</time><p>{{ strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $comment->content ?? '')) }}</p></article>@empty<p class="mc-empty">No comments recorded.</p>@endforelse</div></section>
    <section id="contract-attachments" class="mc-widget mc-customer-panel"><h2>Attachments</h2><div class="mc-customer-records">
        @if ($attachmentWritesEnabled)
            <form method="POST" action="{{ route('staff.contracts.attachments.store', $contract) }}" enctype="multipart/form-data" class="mc-ticket-note-form">@csrf<label for="contract-attachment-new">Add attachment (max 10 MB)</label><input id="contract-attachment-new" type="file" name="file" required @error('file') aria-invalid="true" aria-describedby="contract-file-error" @enderror>@error('file')<span id="contract-file-error" role="alert">{{ $message }}</span>@enderror<button type="submit" class="mc-primary-action">Upload</button></form>
        @endif
        @forelse ($attachments as $attachment)
            <p>
                @if (in_array($attachment->id, $downloadableAttachmentIds, true))<a href="{{ route('staff.contracts.attachments.download', [$contract, $attachment->id]) }}">{{ $attachment->file_name }}</a>@else{{ $attachment->file_name }} <small>(file unavailable in Laravel storage)</small>@endif · {{ $attachment->dateadded }}
                @if ($attachmentWritesEnabled && in_array($attachment->id, $downloadableAttachmentIds, true) && (auth('staff')->user()?->isAdministrator() || (int) $attachment->staffid === (int) auth('staff')->id()))<form method="POST" action="{{ route('staff.contracts.attachments.destroy', [$contract, $attachment->id]) }}" data-confirm="Delete this attachment?">@csrf @method('DELETE')<button type="submit" class="mc-ticket-delete">Delete</button></form>@endif
            </p>
        @empty<p class="mc-empty">No attachments recorded.</p>@endforelse
    </div></section>
</x-admin-layout>
