@php
    $editing = $role !== null;
    $selected = old('permissions', $role?->permissions ?? []);
    $canWrite = $writesEnabled && auth('staff')->user()->canPerform($editing ? 'edit' : 'create', 'roles');
@endphp

<x-admin-layout :title="$editing ? 'Edit role' : 'New role'" :heading="$editing ? 'Edit '.$role->name : 'New role'" description="Choose the exact capabilities inherited by staff assigned to this role.">
    @unless ($writesEnabled)
        <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100" role="note">Roles are read-only until their Laravel write cutover is enabled.</div>
    @endunless

    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
        <form method="POST" action="{{ $editing ? route('staff.roles.update', $role) : route('staff.roles.store') }}" class="grid gap-5 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
            @csrf
            <label class="grid gap-1 text-sm text-slate-200">
                Role name
                <input name="name" value="{{ old('name', $role?->name) }}" required maxlength="150" @disabled(! $canWrite) class="min-h-11 rounded-lg border border-slate-700 bg-slate-950 px-3 text-white disabled:opacity-60">
            </label>

            @if ($editing && $role->staff->isNotEmpty())
                <div class="rounded-xl border border-amber-400/30 bg-amber-400/10 p-4 text-sm text-amber-100">
                    <p>Changing a role does not alter existing staff permission rows unless you select this option.</p>
                    <label class="mt-3 flex min-h-11 items-center gap-3">
                        <input type="checkbox" name="update_staff_permissions" value="1" @checked(old('update_staff_permissions')) @disabled(! $canWrite) class="size-5 rounded border-slate-600 bg-slate-950">
                        Replace permissions for all {{ $role->staff->count() }} assigned staff
                    </label>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-800" data-role-capabilities>
                <div class="grid grid-cols-[minmax(10rem,0.7fr)_minmax(0,1.3fr)] bg-slate-950 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-400">
                    <span>Feature</span><span>Capabilities</span>
                </div>
                <div class="divide-y divide-slate-800">
                    @foreach ($capabilityGroups as $feature => $group)
                        <fieldset class="grid gap-3 p-4 sm:grid-cols-[minmax(10rem,0.7fr)_minmax(0,1.3fr)]">
                            <legend class="sr-only">{{ $group['name'] }}</legend>
                            <p class="font-semibold text-white">{{ $group['name'] }}</p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($group['capabilities'] as $capability => $definition)
                                    @php($notApplicable = $definition['not_applicable'] ?? false)
                                    <label class="flex min-h-11 items-start gap-3 rounded-lg border border-slate-800 px-3 py-2 text-sm {{ $notApplicable ? 'opacity-50' : '' }}">
                                        <input type="checkbox" name="permissions[{{ $feature }}][]" value="{{ $capability }}" data-feature="{{ $feature }}" data-capability="{{ $capability }}" @checked(in_array($capability, $selected[$feature] ?? [], true)) @disabled(! $canWrite || $notApplicable) class="mt-0.5 size-5 rounded border-slate-600 bg-slate-950">
                                        <span>{{ $definition['name'] }}
                                            @if (isset($group['help'][$capability]))<span class="mt-1 block text-xs leading-5 text-slate-400">{{ $group['help'][$capability] }}</span>@endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </div>

            @if ($canWrite)
                <div class="flex justify-end"><button class="min-h-11 rounded-lg bg-blue-600 px-5 font-semibold text-white hover:bg-blue-500">Save role</button></div>
            @endif
        </form>

        <aside class="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
            <h2 class="font-semibold text-white">Assigned staff</h2>
            @if ($editing)
                <ul class="mt-4 divide-y divide-slate-800">
                    @forelse ($role->staff as $member)
                        <li class="py-3 text-sm"><span class="font-medium text-white">{{ $member->firstname }} {{ $member->lastname }}</span><span class="mt-1 block break-all text-slate-400">{{ $member->email }}</span></li>
                    @empty
                        <li class="py-3 text-sm text-slate-400">No staff use this role.</li>
                    @endforelse
                </ul>
            @else
                <p class="mt-3 text-sm leading-6 text-slate-400">Staff assignments will appear after the role is created and selected on a staff profile.</p>
            @endif
        </aside>
    </div>
</x-admin-layout>
