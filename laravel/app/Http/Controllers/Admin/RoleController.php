<?php

namespace App\Http\Controllers\Admin;

use App\Application\ReferenceData\MutationResult;
use App\Application\Staff\DeleteRole;
use App\Application\Staff\ManageRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageRoleRequest;
use App\Models\Role;
use App\Models\Staff;
use App\Support\StaffCapabilityRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RoleController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $roles = Role::query()->withCount('staff')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.roles.index', compact('roles', 'search') + [
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function create(StaffCapabilityRegistry $capabilities): View
    {
        return $this->form(null, $capabilities);
    }

    public function edit(Role $role, StaffCapabilityRegistry $capabilities): View
    {
        return $this->form($role, $capabilities);
    }

    public function store(ManageRoleRequest $request, ManageRole $manage): RedirectResponse
    {
        return $this->persist($request, $manage);
    }

    public function update(ManageRoleRequest $request, ManageRole $manage, Role $role): RedirectResponse
    {
        return $this->persist($request, $manage, $role);
    }

    private function form(?Role $role, StaffCapabilityRegistry $capabilities): View
    {
        $role?->load(['staff' => fn ($query) => $query->orderBy('firstname')->orderBy('lastname')]);

        return view('admin.roles.edit', [
            'role' => $role,
            'capabilityGroups' => $capabilities->all(),
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    private function persist(ManageRoleRequest $request, ManageRole $manage, ?Role $role = null): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        [$result, $savedRole] = $manage->handle(
            $request->string('name')->toString(),
            $request->array('permissions'),
            $staff,
            $role,
            $request->boolean('update_staff_permissions'),
        );

        $message = match ($result) {
            MutationResult::Created => 'Role added successfully.',
            MutationResult::Updated => 'Role updated successfully.',
            default => 'No role changes were needed.',
        };

        return to_route('staff.roles.edit', $savedRole)->with('status', $message);
    }

    public function destroy(Request $request, Role $role, DeleteRole $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $result = $delete->handle($role, $staff);

        return to_route('staff.roles.index')->with(
            $result === MutationResult::Referenced ? 'warning' : 'status',
            $result === MutationResult::Referenced ? 'This role is referenced by staff and cannot be deleted.' : 'Role deleted.',
        );
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
