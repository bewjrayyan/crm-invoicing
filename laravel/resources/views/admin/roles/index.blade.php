<x-admin-layout title="Roles" heading="Staff roles" description="Manage reusable staff capability sets while preserving current staff assignments.">
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Roles are read-only until their Laravel write cutover is enabled.</div>
    @endunless

    <section class="rounded-2xl border border-slate-800 bg-slate-900">
        <div class="flex flex-col gap-3 border-b border-slate-800 p-5 sm:flex-row sm:items-end sm:justify-between">
            <form method="GET" class="flex grow gap-2">
                <label for="role-search" class="sr-only">Search roles</label>
                <input id="role-search" name="q" value="{{ $search }}" placeholder="Search role names" class="min-h-11 min-w-0 grow rounded-lg border border-slate-700 bg-slate-950 px-3">
                <button class="rounded-lg border border-slate-700 px-4">Search</button>
            </form>
            @if ($writesEnabled && auth('staff')->user()->canPerform('create', 'roles'))
                <a href="{{ route('staff.roles.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">New role</a>
            @endif
        </div>

        <div class="divide-y divide-slate-800">
            @forelse ($roles as $role)
                <article class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div>
                        <h2 class="break-words font-semibold text-white">{{ $role->name }}</h2>
                        <p class="mt-1 text-sm text-slate-400">{{ $role->staff_count }} assigned staff</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <a href="{{ route('staff.roles.edit', $role) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-700 px-3">View</a>
                        @if ($writesEnabled && auth('staff')->user()->canPerform('delete', 'roles'))
                            <form method="POST" action="{{ route('staff.roles.destroy', $role) }}" data-confirm="Delete {{ $role->name }}?">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-11 rounded-lg border border-red-400/40 px-3 text-red-200">Delete</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="p-10 text-center text-slate-400">No roles found.</p>
            @endforelse
        </div>

        @if ($roles->hasPages())
            <div class="border-t border-slate-800 p-5">{{ $roles->links() }}</div>
        @endif
    </section>
</x-admin-layout>
