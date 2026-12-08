<?php

namespace App\Http\Controllers\Admin;

use App\Application\Departments\DeleteDepartment;
use App\Application\Departments\ManageDepartment;
use App\Application\ReferenceData\MutationResult;
use App\Contracts\DepartmentMailbox;
use App\Exceptions\MailboxConnectionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageDepartmentRequest;
use App\Http\Requests\Admin\ProbeDepartmentMailboxRequest;
use App\Infrastructure\Legacy\CodeIgniterEncrypter;
use App\Models\Department;
use App\Models\Staff;
use App\ValueObjects\MailboxCredentials;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $departments = Department::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('host', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();
        $ticketCounts = DB::connection('legacy')->table('tickets')
            ->whereIn('department', $departments->getCollection()->modelKeys())
            ->selectRaw('department, COUNT(*) AS aggregate')
            ->groupBy('department')
            ->pluck('aggregate', 'department');
        $emailExistsAsStaff = DB::connection('legacy')->table('departments')
            ->whereNotNull('email')
            ->whereIn('email', DB::connection('legacy')->table('staff')->select('email'))
            ->exists();

        return view('admin.departments.index', [
            'departments' => $departments,
            'emailExistsAsStaff' => $emailExistsAsStaff,
            'search' => $search,
            'ticketCounts' => $ticketCounts,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled')
                && ! config('legacy.database.read_only'),
        ]);
    }

    public function manage(ManageDepartmentRequest $request, ManageDepartment $manageDepartment): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $departmentId = $request->integer('id');
        $department = $departmentId > 0 ? Department::query()->findOrFail($departmentId) : null;
        $result = $manageDepartment->handle($request->validated(), $staff, $department);

        return to_route('staff.departments.index')->with(
            'status',
            $result === MutationResult::Created ? 'Department added successfully.' : 'Department updated successfully.',
        );
    }

    public function destroy(
        Request $request,
        Department $department,
        DeleteDepartment $deleteDepartment,
    ): RedirectResponse {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $result = $deleteDepartment->handle($department, $staff);

        if ($result === MutationResult::Referenced) {
            return to_route('staff.departments.index')->withErrors([
                'department' => 'This department is referenced by a ticket and cannot be deleted.',
            ]);
        }

        return to_route('staff.departments.index')->with('status', 'Department deleted.');
    }

    public function emailExists(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'departmentid' => ['nullable', 'integer'],
            'email' => ['required', 'email:rfc', 'max:100'],
        ]);
        $exists = Department::query()
            ->where('email', $validated['email'])
            ->when(
                isset($validated['departmentid']),
                fn ($query) => $query->whereKeyNot($validated['departmentid']),
            )
            ->exists();

        return response()->json(! $exists);
    }

    public function folders(
        ProbeDepartmentMailboxRequest $request,
        DepartmentMailbox $mailbox,
        CodeIgniterEncrypter $encrypter,
    ): JsonResponse {
        try {
            return response()->json($mailbox->folders($this->credentials($request, $encrypter)));
        } catch (MailboxConnectionException $exception) {
            return response()->json(['alert_type' => 'warning', 'message' => $exception->getMessage()], 422);
        }
    }

    public function testConnection(
        ProbeDepartmentMailboxRequest $request,
        DepartmentMailbox $mailbox,
        CodeIgniterEncrypter $encrypter,
    ): JsonResponse {
        try {
            $mailbox->assertConnection(
                $this->credentials($request, $encrypter),
                $request->string('folder', 'INBOX')->toString() ?: 'INBOX',
            );

            return response()->json(['alert_type' => 'success', 'message' => 'Email connection is working.']);
        } catch (MailboxConnectionException $exception) {
            return response()->json(['alert_type' => 'warning', 'message' => $exception->getMessage()], 422);
        }
    }

    private function credentials(
        ProbeDepartmentMailboxRequest $request,
        CodeIgniterEncrypter $encrypter,
    ): MailboxCredentials {
        $password = $request->string('password')->toString();
        if ($password === '' && $request->integer('departmentid') > 0) {
            $department = Department::query()->findOrFail($request->integer('departmentid'));
            $password = $encrypter->decrypt($department->getRawOriginal('password')) ?? '';
        }

        if ($password === '') {
            throw ValidationException::withMessages(['password' => 'A mailbox password is required.']);
        }

        return new MailboxCredentials(
            username: $request->string('username')->toString() ?: $request->string('email')->toString(),
            password: $password,
            host: $request->string('host')->toString(),
            encryption: $request->string('encryption')->toString(),
        );
    }
}
