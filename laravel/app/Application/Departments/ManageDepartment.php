<?php

namespace App\Application\Departments;

use App\Application\ReferenceData\MutationResult;
use App\Infrastructure\Legacy\CodeIgniterEncrypter;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Department;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

final class ManageDepartment
{
    public function __construct(
        private CodeIgniterEncrypter $encrypter,
        private LegacyActivityLogger $activityLogger,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, Staff $staff, ?Department $department = null): MutationResult
    {
        return DB::connection('legacy')->transaction(function () use ($attributes, $department, $staff): MutationResult {
            $isCreating = $department === null;
            $department ??= new Department;
            $password = (string) ($attributes['password'] ?? '');
            unset($attributes['id'], $attributes['password']);

            $values = [
                'name' => trim((string) $attributes['name']),
                'calendar_id' => $this->nullableString($attributes['calendar_id'] ?? null),
                'hidefromclient' => (bool) ($attributes['hidefromclient'] ?? false),
                'email' => $this->nullableString($attributes['email'] ?? null),
                'imap_username' => $this->nullableString($attributes['imap_username'] ?? null),
                'host' => $this->nullableString($attributes['host'] ?? null),
                'encryption' => (string) ($attributes['encryption'] ?? ''),
                'folder' => $this->nullableString($attributes['folder'] ?? null) ?? 'INBOX',
                'delete_after_import' => (bool) ($attributes['delete_after_import'] ?? false),
            ];

            if ($password !== '') {
                $values['password'] = $this->encrypter->encrypt($password);
            } elseif ($isCreating) {
                $values['password'] = null;
            }

            $department->forceFill($values);
            if (! $department->isDirty()) {
                return MutationResult::Unchanged;
            }

            $department->save();
            $this->activityLogger->record(
                $isCreating
                    ? "New Department Added [{$department->name}, ID: {$department->getKey()}]"
                    : "Department Updated [Name: {$department->name}, ID: {$department->getKey()}]",
                $staff,
            );

            return $isCreating ? MutationResult::Created : MutationResult::Updated;
        });
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
