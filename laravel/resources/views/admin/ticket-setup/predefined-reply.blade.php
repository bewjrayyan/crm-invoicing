<x-admin-layout
    :title="$predefinedReply ? 'Edit predefined reply' : 'Add predefined reply'"
    :heading="$predefinedReply ? 'Edit predefined reply' : 'Add predefined reply'"
    description="HTML is sanitized before storage so replies remain safe when inserted into ticket conversations."
>
    <div><a href="{{ route('staff.predefined-replies.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-4 text-sm text-slate-200">Back to replies</a></div>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
        <form method="POST" action="{{ route('staff.predefined-replies.manage', $predefinedReply) }}" class="grid gap-5">
            @csrf
            <label class="grid gap-1 text-sm font-medium text-slate-200">Name<input name="name" value="{{ old('name', $predefinedReply?->name) }}" required maxlength="300" class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white"></label>
            <label class="grid gap-1 text-sm font-medium text-slate-200">Message<textarea name="message" rows="14" required maxlength="65535" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white">{{ old('message', $predefinedReply?->message) }}</textarea></label>
            <button class="min-h-11 cursor-pointer justify-self-start rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">{{ $predefinedReply ? 'Save changes' : 'Add reply' }}</button>
        </form>
    </section>
    @if ($predefinedReply)
        <section class="rounded-2xl border border-slate-800 bg-white p-5 text-slate-900" aria-labelledby="reply-preview-title">
            <h2 id="reply-preview-title" class="mb-4 text-sm font-semibold uppercase tracking-wide text-slate-500">Sanitized preview</h2>
            <div class="prose max-w-none">{!! $previewMessage !!}</div>
        </section>
    @endif
</x-admin-layout>
