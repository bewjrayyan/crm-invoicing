<?php

namespace App\Infrastructure\Legacy;

use RuntimeException;

final class CodeIgniterEncrypter
{
    private const CIPHER = 'aes-128-cbc';

    public function encrypt(string $value): string
    {
        $key = $this->key();
        $iv = random_bytes(openssl_cipher_iv_length(self::CIPHER));
        $ciphertext = openssl_encrypt(
            $value,
            self::CIPHER,
            $this->hkdf($key, strlen($key), 'encryption'),
            OPENSSL_RAW_DATA,
            $iv,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Unable to encrypt the legacy credential.');
        }

        $payload = base64_encode($iv.$ciphertext);
        $signature = hash_hmac('sha512', $payload, $this->hkdf($key, 64, 'authentication'));

        return $signature.$payload;
    }

    public function decrypt(?string $payload): ?string
    {
        if ($payload === null || $payload === '') {
            return null;
        }

        $key = $this->key();
        $signature = substr($payload, 0, 128);
        $encoded = substr($payload, 128);
        $expected = hash_hmac('sha512', $encoded, $this->hkdf($key, 64, 'authentication'));

        if (strlen($signature) !== 128 || ! hash_equals($expected, $signature)) {
            throw new RuntimeException('The legacy credential signature is invalid.');
        }

        $encrypted = base64_decode($encoded, true);
        $ivLength = openssl_cipher_iv_length(self::CIPHER);

        if ($encrypted === false || strlen($encrypted) <= $ivLength) {
            throw new RuntimeException('The legacy credential payload is invalid.');
        }

        $plain = openssl_decrypt(
            substr($encrypted, $ivLength),
            self::CIPHER,
            $this->hkdf($key, strlen($key), 'encryption'),
            OPENSSL_RAW_DATA,
            substr($encrypted, 0, $ivLength),
        );

        if ($plain === false) {
            throw new RuntimeException('Unable to decrypt the legacy credential.');
        }

        return $plain;
    }

    private function key(): string
    {
        $key = (string) config('legacy.encryption_key');

        if (strlen($key) !== 32) {
            throw new RuntimeException('LEGACY_ENCRYPTION_KEY must contain the existing 32-character CodeIgniter encryption key.');
        }

        return $key;
    }

    private function hkdf(string $key, int $length, string $info): string
    {
        $digestLength = 64;
        $prk = hash_hmac('sha512', $key, str_repeat("\0", $digestLength), true);
        $derived = '';
        $block = '';

        for ($index = 1; strlen($derived) < $length; $index++) {
            $block = hash_hmac('sha512', $block.$info.chr($index), $prk, true);
            $derived .= $block;
        }

        return substr($derived, 0, $length);
    }
}
