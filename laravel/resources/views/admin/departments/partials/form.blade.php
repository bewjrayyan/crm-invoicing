@php
    $department ??= null;
    $formId = $department ? 'department-'.$department->getKey() : 'department-new';
    $input = 'min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30';
@endphp

<form method="POST" action="{{ route('staff.departments.manage') }}" class="grid gap-5" data-mailbox-form>
    @csrf
    @if ($department)
        <input type="hidden" name="id" value="{{ $department->getKey() }}">
        <input type="hidden" name="departmentid" value="{{ $department->getKey() }}">
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="grid gap-1 text-sm font-medium text-slate-200">
            Department name
            <input name="name" value="{{ $department?->name }}" required maxlength="100" class="{{ $input }}">
        </label>
        <label class="grid gap-1 text-sm font-medium text-slate-200">
            Calendar ID
            <input name="calendar_id" value="{{ $department?->calendar_id }}" class="{{ $input }}">
        </label>
    </div>

    <label class="flex min-h-11 items-center gap-3 text-sm text-slate-200">
        <input type="checkbox" name="hidefromclient" value="1" @checked($department?->hidefromclient) class="size-4 rounded border-slate-600 bg-slate-950 text-blue-600">
        Hide this department from clients
    </label>

    <fieldset class="grid gap-4 rounded-xl border border-slate-800 p-4">
        <legend class="px-2 text-sm font-semibold text-white">Email piping</legend>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="grid gap-1 text-sm text-slate-200">
                Email
                <input type="email" name="email" value="{{ $department?->email }}" maxlength="100" class="{{ $input }}">
            </label>
            <label class="grid gap-1 text-sm text-slate-200">
                IMAP username
                <input name="imap_username" value="{{ $department?->imap_username }}" maxlength="191" autocomplete="username" class="{{ $input }}">
            </label>
            <label class="grid gap-1 text-sm text-slate-200">
                IMAP host
                <input name="host" value="{{ $department?->host }}" maxlength="150" placeholder="imap.example.com" class="{{ $input }}">
            </label>
            <label class="grid gap-1 text-sm text-slate-200">
                Password
                <input type="password" name="password" maxlength="65535" autocomplete="new-password" placeholder="{{ $department ? 'Leave blank to keep current password' : '' }}" class="{{ $input }}">
            </label>
            <label class="grid gap-1 text-sm text-slate-200">
                Encryption
                <select name="encryption" class="{{ $input }}">
                    <option value="" @selected(($department?->encryption ?? '') === '')>None</option>
                    <option value="tls" @selected($department?->encryption === 'tls')>TLS</option>
                    <option value="ssl" @selected($department?->encryption === 'ssl')>SSL</option>
                </select>
            </label>
            <label class="grid gap-1 text-sm text-slate-200">
                Folder
                <input name="folder" value="{{ $department?->folder ?? 'INBOX' }}" maxlength="191" class="{{ $input }}" data-mailbox-folder>
            </label>
        </div>
        <label class="flex min-h-11 items-center gap-3 text-sm text-slate-200">
            <input type="checkbox" name="delete_after_import" value="1" @checked($department?->delete_after_import) class="size-4 rounded border-slate-600 bg-slate-950 text-blue-600">
            Delete messages after successful import
        </label>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-mailbox-action="{{ route('staff.departments.test-connection') }}" class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800">Test connection</button>
            <button type="button" data-mailbox-action="{{ route('staff.departments.folders') }}" data-load-folders class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800">Load folders</button>
            <span class="text-sm text-slate-400" role="status" aria-live="polite" data-mailbox-status></span>
        </div>
    </fieldset>

    @if ($department && str_ends_with(strtolower((string) $department->email), '@gmail.com'))
        <p class="rounded-lg border border-amber-400/30 bg-amber-400/10 px-3 py-2 text-sm text-amber-100">
            Gmail may require an app password and IMAP access enabled on the mailbox.
        </p>
    @endif

    <button class="min-h-11 cursor-pointer justify-self-start rounded-lg bg-blue-600 px-5 font-semibold text-white transition hover:bg-blue-500">
        {{ $department ? 'Save changes' : 'Add department' }}
    </button>
</form>
