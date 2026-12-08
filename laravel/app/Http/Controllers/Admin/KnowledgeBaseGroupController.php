<?php

namespace App\Http\Controllers\Admin;

use App\Application\KnowledgeBase\DeleteKnowledgeBaseGroup;
use App\Application\KnowledgeBase\ManageKnowledgeBaseGroup;
use App\Application\KnowledgeBase\OrganizeKnowledgeBase;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageKnowledgeBaseGroupRequest;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class KnowledgeBaseGroupController extends Controller
{
    public function index(): View
    {
        return view('admin.knowledge-base.groups', [
            'groups' => KnowledgeBaseGroup::query()->withCount('articles')->orderBy('group_order')->paginate(25),
            'nextOrder' => (int) KnowledgeBaseGroup::query()->max('group_order') + 1,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    public function store(ManageKnowledgeBaseGroupRequest $request, ManageKnowledgeBaseGroup $manage): RedirectResponse
    {
        return $this->persist($request, $manage);
    }

    public function update(ManageKnowledgeBaseGroupRequest $request, ManageKnowledgeBaseGroup $manage, KnowledgeBaseGroup $knowledgeBaseGroup): RedirectResponse
    {
        return $this->persist($request, $manage, $knowledgeBaseGroup);
    }

    public function destroy(Request $request, KnowledgeBaseGroup $knowledgeBaseGroup, DeleteKnowledgeBaseGroup $delete): RedirectResponse
    {
        /** @var Staff $staff */ $staff = $request->user('staff');
        $result = $delete->handle($knowledgeBaseGroup, $staff);

        return to_route('staff.knowledge-base.groups.index')->with(
            $result === MutationResult::Referenced ? 'warning' : 'status',
            $result === MutationResult::Referenced ? 'This knowledge-base group is referenced by articles.' : 'Knowledge-base group deleted.',
        );
    }

    public function status(Request $request, KnowledgeBaseGroup $knowledgeBaseGroup, OrganizeKnowledgeBase $organize): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'boolean']]);
        /** @var Staff $staff */ $staff = $request->user('staff');
        $organize->setGroupStatus($knowledgeBaseGroup, (bool) $data['status'], $staff);

        return response()->json(['success' => true]);
    }

    public function reorder(Request $request, OrganizeKnowledgeBase $organize): JsonResponse
    {
        $data = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['required', 'array', 'size:2'],
            'order.*.0' => ['required', 'integer'],
            'order.*.1' => ['required', 'integer', 'min:0'],
        ]);
        $organize->reorderGroups($data['order']);

        return response()->json(['success' => true]);
    }

    public function color(Request $request, KnowledgeBaseGroup $knowledgeBaseGroup, OrganizeKnowledgeBase $organize): JsonResponse
    {
        $data = $request->validate(['color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $organize->updateGroupColor($knowledgeBaseGroup, $data['color']);

        return response()->json(['success' => true]);
    }

    private function persist(ManageKnowledgeBaseGroupRequest $request, ManageKnowledgeBaseGroup $manage, ?KnowledgeBaseGroup $group = null): RedirectResponse
    {
        /** @var Staff $staff */ $staff = $request->user('staff');
        [$result] = $manage->handle($request->validated(), $staff, $group);

        return to_route('staff.knowledge-base.groups.index')->with('status', $result === MutationResult::Created ? 'Knowledge-base group added.' : ($result === MutationResult::Updated ? 'Knowledge-base group updated.' : 'No changes were needed.'));
    }
}
