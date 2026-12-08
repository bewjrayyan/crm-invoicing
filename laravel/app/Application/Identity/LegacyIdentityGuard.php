<?php

namespace App\Application\Identity;

enum LegacyIdentityGuard: string
{
    case Client = 'client';
    case Staff = 'staff';
}
