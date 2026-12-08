<?php

namespace App\Application\Announcements;

use App\Application\ReferenceData\MutationResult;
use App\Events\AnnouncementCreated;
use App\Events\AnnouncementUpdated;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\Announcement;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageAnnouncement
{
    public function __construct(
        private LegacyActivityLogger $activityLogger,
        private LegacyHtmlPurifier $purifier,
    ) {}

    /** @return array{MutationResult, Announcement} */
    public function handle(
        string $name,
        string $message,
        bool $showToStaff,
        bool $showToClients,
        bool $showAuthor,
        Staff $actor,
        ?Announcement $announcement = null,
    ): array {
        $creating = $announcement === null;
        [$result, $announcement] = DB::connection('legacy')->transaction(function () use ($name, $message, $showToStaff, $showToClients, $showAuthor, $actor, $announcement, $creating): array {
            $announcement ??= new Announcement;
            $attributes = [
                'name' => trim($name),
                'message' => $this->purifier->purify($message),
                'showtostaff' => $showToStaff,
                'showtousers' => $showToClients,
                'showname' => $showAuthor,
            ];
            if ($creating) {
                $attributes['dateadded'] = now();
                $attributes['userid'] = trim($actor->firstname.' '.$actor->lastname);
            }
            $announcement->forceFill($attributes);

            if (! $announcement->isDirty()) {
                return [MutationResult::Unchanged, $announcement];
            }

            $announcement->save();
            $this->activityLogger->record(
                $creating ? "New Announcement Added [{$announcement->name}]" : "Announcement Updated [{$announcement->name}]",
                $actor,
            );

            return [$creating ? MutationResult::Created : MutationResult::Updated, $announcement];
        });

        match ($result) {
            MutationResult::Created => AnnouncementCreated::dispatch((int) $announcement->getKey()),
            MutationResult::Updated => AnnouncementUpdated::dispatch((int) $announcement->getKey()),
            default => null,
        };

        return [$result, $announcement];
    }
}
