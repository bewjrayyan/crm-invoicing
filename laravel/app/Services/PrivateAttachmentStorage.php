<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class PrivateAttachmentStorage
{
    private const TYPES = ['leads', 'contracts', 'tickets', 'projects', 'invoices', 'estimates', 'expenses', 'estimate_request'];

    public function path(string $type, int $recordId, object $attachment): ?string
    {
        if (! empty($attachment->external) || ! in_array($type, self::TYPES, true)) {
            return null;
        }

        $name = (string) $attachment->file_name;
        if ($name === '' || basename($name) !== $name || str_contains($name, '\\')) {
            return null;
        }

        $path = Storage::disk('local')->path($this->key($type, $recordId, $name));

        return is_file($path) && is_readable($path) && realpath($path) === $path ? $path : null;
    }

    /** @return array{path: string, file_name: string} */
    public function store(string $type, int $recordId, UploadedFile $file): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Unsupported private attachment type.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $stem = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $stem = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $stem), '-_');
        $name = Str::uuid()->toString().'-'.substr($stem ?: 'attachment', 0, 100).'.'.$extension;
        $key = $this->key($type, $recordId, $name);
        $stored = Storage::disk('local')->putFileAs('attachments/'.$type.'/'.$recordId, $file, $name, 'private');
        if ($stored !== $key || $this->path($type, $recordId, (object) ['file_name' => $name]) === null) {
            if ($stored === $key) {
                Storage::disk('local')->delete($key);
            }
            throw new RuntimeException('Unable to store the attachment in Laravel private storage.');
        }

        return ['path' => Storage::disk('local')->path($key), 'file_name' => $name];
    }

    public function delete(string $path): void
    {
        if (! Storage::disk('local')->delete($this->relativeKey($path))) {
            throw new RuntimeException('Unable to remove the attachment after a failed transaction.');
        }
    }

    public function moveToTrash(string $path, string $type, int $recordId): string
    {
        if (! in_array($type, self::TYPES, true)
            || ! str_starts_with($this->relativeKey($path), 'attachments/'.$type.'/'.$recordId.'/')) {
            throw new RuntimeException('Attachment does not belong to this record.');
        }
        $trash = 'attachment-trash/'.$type.'/'.$recordId.'/'.Str::uuid()->toString().'-'.basename($path);
        if (! Storage::disk('local')->move($this->relativeKey($path), $trash)) {
            throw new RuntimeException('Unable to move the attachment to recovery storage.');
        }

        return Storage::disk('local')->path($trash);
    }

    public function restore(string $trashPath, string $originalPath): void
    {
        if (! Storage::disk('local')->move($this->relativeKey($trashPath), $this->relativeKey($originalPath))) {
            throw new RuntimeException('Unable to restore the attachment after a failed delete.');
        }
    }

    private function key(string $type, int $recordId, string $name): string
    {
        return 'attachments/'.$type.'/'.$recordId.'/'.$name;
    }

    private function relativeKey(string $path): string
    {
        $root = rtrim(Storage::disk('local')->path(''), '/').'/';
        if (! str_starts_with($path, $root)) {
            throw new RuntimeException('Attachment path is outside Laravel private storage.');
        }

        return substr($path, strlen($root));
    }
}
