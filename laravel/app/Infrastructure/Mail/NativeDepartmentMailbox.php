<?php

namespace App\Infrastructure\Mail;

use App\Contracts\DepartmentMailbox;
use App\Exceptions\MailboxConnectionException;
use App\ValueObjects\MailboxCredentials;

final class NativeDepartmentMailbox implements DepartmentMailbox
{
    public function folders(MailboxCredentials $credentials): array
    {
        [$connection, $mailbox] = $this->connect($credentials);

        try {
            $folders = imap_getmailboxes($connection, $mailbox, '*');

            if ($folders === false) {
                throw new MailboxConnectionException($this->lastError('Unable to read mailbox folders.'));
            }

            return array_values(array_map(
                static fn (object $folder): string => substr($folder->name, strlen($mailbox)),
                array_filter($folders, static fn (object $folder): bool => ($folder->attributes & LATT_NOSELECT) === 0),
            ));
        } finally {
            imap_close($connection);
        }
    }

    public function assertConnection(MailboxCredentials $credentials, string $folder): void
    {
        [$connection, $mailbox] = $this->connect($credentials, $folder);

        try {
            if (imap_status($connection, $mailbox.$folder, SA_MESSAGES) === false) {
                throw new MailboxConnectionException($this->lastError("Mailbox folder '{$folder}' does not exist."));
            }
        } finally {
            imap_close($connection);
        }
    }

    /** @return array{0: mixed, 1: string} */
    private function connect(MailboxCredentials $credentials, string $folder = ''): array
    {
        if (! function_exists('imap_open')) {
            throw new MailboxConnectionException('The PHP IMAP extension is required for mailbox testing.');
        }

        $flags = '/imap';
        if (in_array($credentials->encryption, ['tls', 'ssl'], true)) {
            $flags .= '/'.$credentials->encryption.'/novalidate-cert';
        }

        $mailbox = sprintf('{%s:%d%s}', $credentials->host, $credentials->port, $flags);
        $connection = @imap_open($mailbox.$folder, $credentials->username, $credentials->password, 0, 1);

        if ($connection === false) {
            throw new MailboxConnectionException($this->lastError('Unable to connect to the mailbox.'));
        }

        imap_errors();
        imap_alerts();

        return [$connection, $mailbox];
    }

    private function lastError(string $fallback): string
    {
        $error = imap_last_error();

        return is_string($error) && $error !== '' ? $error : $fallback;
    }
}
