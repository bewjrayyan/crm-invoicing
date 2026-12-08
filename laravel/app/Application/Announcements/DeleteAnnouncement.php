<?php

namespace App\Application\Announcements;

use App\Application\ReferenceData\MutationResult;
use App\Events\AnnouncementDeleted;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Announcement;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class DeleteAnnouncement
{
    public function __construct(private LegacyActivityLogger $activityLogger) {}

    public function handle(Announcement $announcement, Staff $actor): MutationResult
    {
        $id = (int) $announcement->getKey();
        DB::connection('legacy')->transaction(function () use ($announcement, $actor, $id): void {
            $announcement->delete();
            DB::connection('legacy')->table('dismissed_announcements')->where('announcementid', $id)->delete();
            $this->activityLogger->record("Announcement Deleted [{$id}]", $actor);
        });
        AnnouncementDeleted::dispatch($id);

        return MutationResult::Deleted;
    }
}
