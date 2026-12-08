<?php

namespace App\Http\Controllers\Admin;

use App\Application\Announcements\AnnouncementFeed;
use App\Application\Dashboard\AdminDashboardSummary;
use App\Application\Dashboard\GoalsDashboardWidget;
use App\Http\Controllers\Controller;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, AnnouncementFeed $feed, AdminDashboardSummary $summary, GoalsDashboardWidget $goalsWidget): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return view('admin.dashboard', [
            'staff' => $staff,
            'announcements' => $staff->is_not_staff ? collect() : $feed->undismissed((int) $staff->getKey(), true, 5),
            'summary' => $summary->for($staff),
            'goals' => $goalsWidget->for($staff),
        ]);
    }
}
