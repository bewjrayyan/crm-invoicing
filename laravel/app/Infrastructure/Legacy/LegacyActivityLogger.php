<?php

namespace App\Infrastructure\Legacy;

use App\Models\ActivityLog;
use App\Models\Staff;

final class LegacyActivityLogger
{
    public function record(string $description, Staff $staff): void
    {
        $activity = new ActivityLog;
        $activity->forceFill([
            'description' => $description,
            'date' => now(),
            'staffid' => (string) $staff->getKey(),
        ]);
        $activity->save();
    }
}
