<?php

namespace App\Application\Announcements;

use App\Application\ReferenceData\MutationResult;
use App\Models\Announcement;
use Illuminate\Support\Facades\DB;

final class DismissAnnouncement
{
    public function handle(Announcement $announcement, int $userId, bool $staff): MutationResult
    {
        $query = DB::connection('legacy')->table('dismissed_announcements')->where([
            'announcementid' => $announcement->getKey(),
            'staff' => $staff,
            'userid' => $userId,
        ]);
        if ($query->exists()) {
            return MutationResult::Unchanged;
        }

        $query->insert([
            'announcementid' => $announcement->getKey(),
            'staff' => $staff,
            'userid' => $userId,
        ]);

        return MutationResult::Created;
    }
}
