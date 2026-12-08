<?php

namespace App\Application\Identity;

enum AuthenticationResult
{
    case Authenticated;
    case Inactive;
    case InvalidCredentials;
    case RequiresLegacyTwoFactor;
    case Unavailable;
}
