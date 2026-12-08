<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class AnnouncementUpdated
{
    use Dispatchable;

    public function __construct(public readonly int $announcementId) {}
}
