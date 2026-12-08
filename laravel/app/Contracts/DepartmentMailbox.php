<?php

namespace App\Contracts;

use App\ValueObjects\MailboxCredentials;

interface DepartmentMailbox
{
    /** @return list<string> */
    public function folders(MailboxCredentials $credentials): array;

    public function assertConnection(MailboxCredentials $credentials, string $folder): void;
}
