<?php

namespace App\Http\Controllers\Admin;

use App\Application\Announcements\DeleteAnnouncement;
use App\Application\Announcements\DismissAnnouncement;
use App\Application\Announcements\ManageAnnouncement;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageAnnouncementRequest;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Announcement;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $search = trim($request->string('q')->toString());
        $announcements = Announcement::query()
            ->when(! $staff->isAdministrator(), fn ($query) => $query->where('showtostaff', 1))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderByDesc('dateadded')->paginate(25)->withQueryString();
        $dismissedIds = DB::connection('legacy')->table('dismissed_announcements')
            ->where(['staff' => 1, 'userid' => $staff->getKey()])
            ->whereIn('announcementid', $announcements->getCollection()->modelKeys())
            ->pluck('announcementid')->map(fn ($id): int => (int) $id)->all();

        return view('admin.announcements.index', [
            'announcements' => $announcements,
            'dismissedIds' => $dismissedIds,
            'search' => $search,
            'staff' => $staff,
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    public function create(): View
    {
        return $this->form();
    }

    public function edit(Announcement $announcement): View
    {
        return $this->form($announcement);
    }

    public function store(ManageAnnouncementRequest $request, ManageAnnouncement $manage): RedirectResponse
    {
        return $this->persist($request, $manage);
    }

    public function update(ManageAnnouncementRequest $request, ManageAnnouncement $manage, Announcement $announcement): RedirectResponse
    {
        return $this->persist($request, $manage, $announcement);
    }

    public function show(Request $request, Announcement $announcement, LegacyHtmlPurifier $purifier): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_if($staff->is_not_staff, 403);
        abort_if(! $staff->isAdministrator() && ! $announcement->showtostaff, 404);

        return view('admin.announcements.show', [
            'announcement' => $announcement,
            'safeMessage' => $purifier->purify((string) $announcement->message),
            'recentAnnouncements' => Announcement::query()->where('showtostaff', 1)
                ->whereKeyNot($announcement->getKey())->orderByDesc('dateadded')->limit(4)->get(),
            'staff' => $staff,
        ]);
    }

    public function dismiss(Request $request, Announcement $announcement, DismissAnnouncement $dismiss): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_if($staff->is_not_staff || ! $announcement->showtostaff, 404);
        $dismiss->handle($announcement, (int) $staff->getKey(), true);

        return back()->with('status', 'Announcement dismissed.');
    }

    public function destroy(Request $request, Announcement $announcement, DeleteAnnouncement $delete): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $delete->handle($announcement, $staff);

        return to_route('staff.announcements.index')->with('status', 'Announcement deleted.');
    }

    private function form(?Announcement $announcement = null): View
    {
        return view('admin.announcements.edit', [
            'announcement' => $announcement,
            'writesEnabled' => $this->writesEnabled(),
        ]);
    }

    private function persist(ManageAnnouncementRequest $request, ManageAnnouncement $manage, ?Announcement $announcement = null): RedirectResponse
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        [$result, $saved] = $manage->handle(
            $request->string('name')->toString(),
            $request->string('message')->toString(),
            $request->boolean('showtostaff'),
            $request->boolean('showtousers'),
            $request->boolean('showname'),
            $staff,
            $announcement,
        );

        $message = match ($result) {
            MutationResult::Created => 'Announcement added successfully.',
            MutationResult::Updated => 'Announcement updated successfully.',
            default => 'No announcement changes were needed.',
        };

        return to_route('staff.announcements.show', $saved)->with('status', $message);
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
