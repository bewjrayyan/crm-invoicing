<?php

namespace App\Application\Announcements;

use App\Models\Announcement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class AnnouncementFeed
{
    /** @return Collection<int, Announcement> */
    public function undismissed(int $userId, bool $staff, ?int $limit = null): Collection
    {
        $dismissedIds = DB::connection('legacy')->table('dismissed_announcements')
            ->where(['staff' => $staff, 'userid' => $userId])->pluck('announcementid');
        $query = Announcement::query()
            ->where($staff ? 'showtostaff' : 'showtousers', 1)
            ->whereNotIn('announcementid', $dismissedIds)
            ->orderByDesc('dateadded');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }
}
