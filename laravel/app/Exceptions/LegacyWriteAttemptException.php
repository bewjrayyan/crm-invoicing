<?php

namespace App\Exceptions;

use Exception;

final class LegacyWriteAttemptException extends Exception
{
    public static function forQuery(): self
    {
        return new self('A write query was blocked on the read-only legacy database connection.');
    }
}
