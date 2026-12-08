<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

#[Signature('migration:import-private-attachments {--apply : Copy verified files into Laravel private storage} {--type= : Restrict to leads, contracts, tickets, projects, invoices, estimates, or expenses}')]
#[Description('Copy attachment binaries from this clone into Laravel private storage; dry-run by default')]
class ImportPrivateAttachments extends Command
{
    private const TYPES = ['leads', 'contracts', 'tickets', 'projects', 'invoices', 'estimates', 'expenses'];

    public function handle(): int
    {
        $typeFilter = (string) ($this->option('type') ?? '');
        if ($typeFilter !== '' && ! in_array($typeFilter, self::TYPES, true)) {
            $this->error('Unknown attachment type.');

            return self::FAILURE;
        }

        $sourceRoot = realpath((string) config('legacy.path'));
        $cloneRoot = realpath(dirname(base_path()));
        if ($sourceRoot === false || $cloneRoot === false
            || ($sourceRoot !== $cloneRoot && ! str_starts_with($sourceRoot, $cloneRoot.DIRECTORY_SEPARATOR))) {
            $this->error('The source must be this migration clone, not the original application.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $counts = array_fill_keys(['pending', 'copied', 'existing', 'missing', 'unsafe', 'external', 'conflict', 'failed'], 0);

        foreach (self::TYPES as $type) {
            if ($typeFilter !== '' && $type !== $typeFilter) {
                continue;
            }

            foreach ($this->records($type)->cursor() as $record) {
                $this->import($sourceRoot, $type, $record, $apply, $counts);
            }
        }

        $this->table(['Result', 'Count'], collect($counts)->map(fn (int $count, string $result): array => [$result, $count])->values()->all());
        $this->info($apply ? 'Import complete. Source files were not changed.' : 'Dry run only. Use --apply to copy files.');

        return $counts['conflict'] > 0 || $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function records(string $type): Builder
    {
        $connection = DB::connection('legacy');

        return match ($type) {
            'projects' => $connection->table('project_files')->selectRaw('project_id as record_id, file_name, external'),
            'tickets' => $connection->table('ticket_attachments')->selectRaw('ticketid as record_id, file_name'),
            default => $connection->table('files')->where('rel_type', rtrim($type, 's'))
                ->selectRaw('rel_id as record_id, file_name, external'),
        };
    }

    /** @param array<string, int> $counts */
    private function import(string $sourceRoot, string $type, object $record, bool $apply, array &$counts): void
    {
        if (! empty($record->external)) {
            $counts['external']++;

            return;
        }

        $id = (int) $record->record_id;
        $name = (string) $record->file_name;
        if ($id < 1 || $name === '' || basename($name) !== $name || str_contains($name, '\\')) {
            $counts['unsafe']++;

            return;
        }

        $source = $sourceRoot.'/uploads/'.$type.'/'.$id.'/'.$name;
        if (! is_file($source)) {
            $counts['missing']++;

            return;
        }
        if (realpath($source) !== $source || ! is_readable($source)) {
            $counts['unsafe']++;

            return;
        }

        $key = 'attachments/'.$type.'/'.$id.'/'.$name;
        $disk = Storage::disk('local');
        $destination = $disk->path($key);
        $root = rtrim($disk->path(''), '/');
        if (realpath($root) !== $root || ! str_starts_with($destination, $root.'/')
            || ! $this->hasSafeParents(dirname($destination), $root)) {
            $counts['unsafe']++;

            return;
        }
        if (file_exists($destination) || is_link($destination)) {
            if (is_file($destination) && realpath($destination) === $destination
                && hash_file('sha256', $source) === hash_file('sha256', $destination)) {
                $counts['existing']++;
            } else {
                $counts['conflict']++;
                $this->warn("Existing destination conflicts: {$type}/{$id}/{$name}");
            }

            return;
        }

        if (! $apply) {
            $counts['pending']++;

            return;
        }

        try {
            $stream = fopen($source, 'rb');
            if ($stream === false) {
                throw new \RuntimeException('Cannot open source file.');
            }
            try {
                if (! $disk->put($key, $stream, ['visibility' => 'private'])) {
                    throw new \RuntimeException('Copy failed.');
                }
            } finally {
                fclose($stream);
            }

            if (! is_file($destination) || realpath($destination) !== $destination
                || hash_file('sha256', $source) !== hash_file('sha256', $destination)) {
                $disk->delete($key);
                throw new \RuntimeException('Copied file failed SHA-256 verification.');
            }
            $counts['copied']++;
        } catch (Throwable $exception) {
            $counts['failed']++;
            $this->error("Unable to copy {$type}/{$id}/{$name}: {$exception->getMessage()}");
        }
    }

    private function hasSafeParents(string $directory, string $root): bool
    {
        while ($directory !== $root) {
            if (file_exists($directory) || is_link($directory)) {
                if (! is_dir($directory) || realpath($directory) !== $directory) {
                    return false;
                }
            }
            $directory = dirname($directory);
        }

        return true;
    }
}
