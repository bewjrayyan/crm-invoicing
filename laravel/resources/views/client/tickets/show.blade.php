<x-client-layout :title="'Ticket #'.$ticket->ticketid" :heading="$ticket->subject" :description="'Ticket #'.$ticket->ticketid.' · '.$ticket->statusRecord?->name">
    <a href="{{ route('client.tickets.index') }}" class="inline-flex min-h-11 items-center text-sm text-blue-300 hover:text-blue-200">← All tickets</a>
    <section class="grid gap-4 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:grid-cols-3" aria-label="Ticket details">
        <div><dt class="text-sm text-slate-400">Status</dt><dd class="mt-1 font-medium">{{ $ticket->statusRecord?->name ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Department</dt><dd class="mt-1 font-medium">{{ $ticket->departmentRecord?->name ?: '—' }}</dd></div>
        <div><dt class="text-sm text-slate-400">Priority</dt><dd class="mt-1 font-medium">{{ $ticket->priorityRecord?->name ?: '—' }}</dd></div>
        @foreach ($customFieldValues as $field)<div><dt class="text-sm text-slate-400">{{ $field->name }}</dt><dd class="mt-1 whitespace-pre-line break-words font-medium">@if ($field->url)<a href="{{ $field->url }}" target="_blank" rel="noopener noreferrer" class="text-blue-300 underline">{{ $field->value }}</a>@else{{ $field->value }}@endif</dd></div>@endforeach
    </section>
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900" aria-label="Conversation">
        <h2 class="border-b border-slate-800 px-5 py-4 text-lg font-semibold">Conversation</h2>
        <div class="divide-y divide-slate-800">
            <article class="p-5"><div class="flex flex-wrap justify-between gap-2"><strong>{{ $ticket->name ?: $ticket->email ?: 'Customer' }}</strong><time class="text-sm text-slate-400">{{ $ticket->date?->format('d M Y H:i') }}</time></div><div class="prose prose-invert mt-4 max-w-none break-words text-sm">{!! $safeTicketMessage !!}</div>
                @foreach ($ticket->attachments->whereNull('replyid') as $attachment)
                    @if (in_array($attachment->id, $downloadableAttachmentIds, true))<a class="mt-3 block text-sm text-blue-300 underline" href="{{ route('client.tickets.attachments.download', [$ticket, $attachment]) }}">{{ $attachment->file_name }}</a>@endif
                @endforeach
            </article>
            @foreach ($ticket->replies as $reply)
                <article class="p-5"><div class="flex flex-wrap justify-between gap-2"><strong>{{ $reply->admin ? 'Support team' : ($reply->name ?: 'Customer') }}</strong><time class="text-sm text-slate-400">{{ $reply->date?->format('d M Y H:i') }}</time></div><div class="prose prose-invert mt-4 max-w-none break-words text-sm">{!! $safeReplyMessages[$reply->id] !!}</div>
                    @foreach ($ticket->attachments->where('replyid', $reply->id) as $attachment)
                        @if (in_array($attachment->id, $downloadableAttachmentIds, true))<a class="mt-3 block text-sm text-blue-300 underline" href="{{ route('client.tickets.attachments.download', [$ticket, $attachment]) }}">{{ $attachment->file_name }}</a>@endif
                    @endforeach
                </article>
            @endforeach
        </div>
    </section>
    @if ($replyWritesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="text-lg font-semibold">Reply</h2>
            <form method="POST" action="{{ route('client.tickets.replies.store', $ticket) }}" class="mt-4 grid gap-4">@csrf
                <input type="hidden" name="submission_token" value="{{ $replyToken }}">
                <div><label for="ticket-reply" class="mb-2 block text-sm font-medium">Message</label><textarea id="ticket-reply" name="message" rows="6" maxlength="10000" required aria-describedby="reply-error" class="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-white focus:border-blue-400 focus:outline-none">{{ old('message') }}</textarea>@error('message')<p id="reply-error" class="mt-2 text-sm text-red-300" role="alert">{{ $message }}</p>@enderror</div>
                <label class="flex items-start gap-3 text-sm text-slate-300"><input type="checkbox" name="no_email_ack" value="1" required class="mt-1">I understand this reply is saved without sending an email notification.</label>
                <button type="submit" class="min-h-11 justify-self-start rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-500">Save reply</button>
            </form>
        </section>
    @endif
</x-client-layout>
