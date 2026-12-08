<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class CustomerGroupDeleted
{
    use Dispatchable;

    public function __construct(public readonly int $groupId) {}
}
