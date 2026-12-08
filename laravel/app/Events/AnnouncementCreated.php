<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class AnnouncementCreated
{
    use Dispatchable;

    public function __construct(public readonly int $announcementId) {}
}
