<?php

namespace App\ValueObjects;

final readonly class MailboxCredentials
{
    public function __construct(
        public string $username,
        public string $password,
        public string $host,
        public string $encryption,
        public int $port = 993,
    ) {}
}
