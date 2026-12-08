@php($editing = $announcement !== null)
<x-admin-layout :title="$editing ? 'Edit announcement' : 'New announcement'" :heading="$editing ? 'Edit announcement' : 'New announcement'" description="Announcement content is sanitized before it is saved and displayed.">
    @unless ($writesEnabled)<div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Announcements are read-only until their Laravel write cutover is enabled.</div>@endunless
    <form method="POST" action="{{ $editing ? route('staff.announcements.update', $announcement) : route('staff.announcements.store') }}" class="grid gap-5 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
        @csrf
        <label class="grid gap-1 text-sm">Name<input name="name" value="{{ old('name', $announcement?->name) }}" required maxlength="300" @disabled(! $writesEnabled) class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3"></label>
        <label class="grid gap-1 text-sm">Message<textarea name="message" rows="12" maxlength="65535" @disabled(! $writesEnabled) class="rounded-lg border border-slate-700 bg-slate-950 p-3">{{ old('message', $announcement?->message) }}</textarea></label>
        <fieldset class="grid gap-3 sm:grid-cols-3"><legend class="sr-only">Announcement visibility</legend>
            <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="showtostaff" value="1" @checked(old('showtostaff', $editing ? $announcement->showtostaff : true)) @disabled(! $writesEnabled) class="size-5">Show to staff</label>
            <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="showtousers" value="1" @checked(old('showtousers', $announcement?->showtousers)) @disabled(! $writesEnabled) class="size-5">Show to clients</label>
            <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="showname" value="1" @checked(old('showname', $announcement?->showname)) @disabled(! $writesEnabled) class="size-5">Show my name</label>
        </fieldset>
        @if ($writesEnabled)<div class="flex justify-end"><button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold">Save announcement</button></div>@endif
    </form>
</x-admin-layout>
