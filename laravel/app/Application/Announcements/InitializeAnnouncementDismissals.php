<?php

namespace App\Application\Announcements;

use Illuminate\Support\Facades\DB;

final class InitializeAnnouncementDismissals
{
    public function handle(int $userId, bool $staff): void
    {
        $audienceColumn = $staff ? 'showtostaff' : 'showtousers';
        $latestId = DB::connection('legacy')->table('announcements')
            ->where($audienceColumn, 1)->max('announcementid');
        if (! $latestId) {
            return;
        }

        $alreadyDismissed = DB::connection('legacy')->table('dismissed_announcements')
            ->where(['staff' => $staff, 'userid' => $userId])->pluck('announcementid');
        $ids = DB::connection('legacy')->table('announcements')
            ->where($audienceColumn, 1)->where('announcementid', '!=', $latestId)
            ->whereNotIn('announcementid', $alreadyDismissed)->pluck('announcementid');

        if ($ids->isNotEmpty()) {
            DB::connection('legacy')->table('dismissed_announcements')->insert(
                $ids->map(fn ($id): array => ['announcementid' => $id, 'staff' => $staff, 'userid' => $userId])->all(),
            );
        }
    }
}
