<?php

namespace App\Console\Commands;

use App\Infrastructure\Legacy\LegacyApplicationInventory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('migration:inventory {--json : Print the complete machine-readable inventory}')]
#[Description('Inventory the uploaded CodeIgniter application')]
class MigrationInventoryCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LegacyApplicationInventory $inventory): int
    {
        $result = $inventory->inspect();

        if ($this->option('json')) {
            $this->line(json_encode(
                $result,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            '%s %s application inventory',
            $result['framework']['name'],
            $result['framework']['version'] ?? 'unknown',
        ));

        $this->table(
            ['Area', 'Count'],
            collect($result)
                ->except(['framework', 'dependencies'])
                ->map(fn (array $items, string $area): array => [$area, count($items)])
                ->push(['dependencies', count($result['dependencies'])])
                ->values()
                ->all(),
        );

        return self::SUCCESS;
    }
}
