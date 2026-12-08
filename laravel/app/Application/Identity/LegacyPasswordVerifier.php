<?php

namespace App\Application\Identity;

use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class LegacyPasswordVerifier
{
    public function check(string $plainText, string $hash): bool
    {
        if ($hash === '') {
            return false;
        }

        if (preg_match('/^\$2[aby]\$\d{2}\$/', $hash) === 1) {
            $verified = crypt($plainText, $hash);

            return is_string($verified)
                && strlen($verified) === strlen($hash)
                && hash_equals($hash, $verified);
        }

        try {
            return Hash::check($plainText, $hash);
        } catch (RuntimeException) {
            return false;
        }
    }
}
