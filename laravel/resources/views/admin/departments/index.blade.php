<x-admin-layout
    title="Departments"
    heading="Departments"
    description="Manage support departments, client visibility, calendars, and email-to-ticket mailboxes."
>
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="note">
            Departments are read-only until their Laravel write cutover is enabled.
        </div>
    @endunless

    @if ($emailExistsAsStaff)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100" role="alert">
            A department email is also assigned to a staff account. Use distinct addresses to prevent ticket import conflicts.
        </div>
    @endif

    @if ($writesEnabled)
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6" aria-labelledby="new-department-title">
            <h2 id="new-department-title" class="text-lg font-semibold text-white">Add department</h2>
            <div class="mt-5">
                @include('admin.departments.partials.form')
            </div>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-800 bg-slate-900" aria-labelledby="department-list-title">
        <div class="flex flex-col gap-4 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div>
                <h2 id="department-list-title" class="text-lg font-semibold text-white">Department list</h2>
                <p class="mt-1 text-sm text-slate-400">{{ $departments->total() }} departments</p>
            </div>
            <form method="GET" action="{{ route('staff.departments.index') }}" class="flex gap-2">
                <label for="department-search" class="sr-only">Search departments</label>
                <input id="department-search" name="q" value="{{ $search }}" placeholder="Search name, email, or host" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white outline-none placeholder:text-slate-500 focus:border-blue-400 focus:ring-2 focus:ring-blue-400/30 sm:w-72">
                <button class="min-h-11 cursor-pointer rounded-lg border border-slate-700 px-4 font-medium text-slate-200 transition hover:bg-slate-800">Search</button>
            </form>
        </div>

        <div class="divide-y divide-slate-800">
            @forelse ($departments as $department)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                    <div class="min-w-0">
                        <h3 class="wrap-anywhere font-semibold text-white">{{ $department->name }}</h3>
                        <p class="mt-1 wrap-anywhere text-sm text-slate-400">
                            {{ $department->email ?: 'No mailbox configured' }}
                            <span aria-hidden="true">·</span>
                            {{ $ticketCounts->get($department->getKey(), 0) }} linked tickets
                        </p>
                        @if ($department->hidefromclient)
                            <span class="mt-2 inline-flex rounded-full bg-slate-800 px-2 py-1 text-xs text-slate-300">Hidden from clients</span>
                        @endif
                    </div>
                    @if ($writesEnabled)
                        <div class="flex flex-wrap justify-end gap-2">
                            <details class="w-full sm:w-auto">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-center rounded-lg border border-slate-700 px-3 font-medium text-slate-200 transition hover:bg-slate-800">Edit</summary>
                                <div class="mt-3 rounded-xl border border-slate-700 bg-slate-950 p-4 sm:w-[38rem]">
                                    @include('admin.departments.partials.form', ['department' => $department])
                                </div>
                            </details>
                            <form method="POST" action="{{ route('staff.departments.destroy', $department) }}" data-confirm="Delete {{ $department->name }}? This cannot be undone.">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-11 cursor-pointer rounded-lg border border-red-400/40 px-3 font-medium text-red-200 transition hover:bg-red-400/10">Delete</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No departments found.</p>
            @endforelse
        </div>

        @if ($departments->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $departments->links() }}</div>
        @endif
    </section>
</x-admin-layout>
