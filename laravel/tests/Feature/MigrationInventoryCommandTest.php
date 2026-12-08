<?php

namespace Tests\Feature;

use App\Infrastructure\Legacy\LegacyApplicationInventory;
use Tests\TestCase;

class MigrationInventoryCommandTest extends TestCase
{
    public function test_command_reports_the_uploaded_legacy_application_inventory(): void
    {
        $this->artisan('migration:inventory')
            ->expectsOutputToContain('CodeIgniter 3.1.11 application inventory')
            ->expectsTable(
                ['Area', 'Count'],
                [
                    ['modules', 9],
                    ['controllers', 83],
                    ['models', 48],
                    ['views', 547],
                    ['services', 76],
                    ['libraries', 177],
                    ['helpers', 49],
                    ['migrations', 240],
                    ['routes', 2],
                    ['configuration', 18],
                    ['dependencies', 31],
                ],
            )
            ->assertSuccessful();
    }

    public function test_inventory_contains_paths_and_dependency_versions(): void
    {
        $inventory = $this->app->make(LegacyApplicationInventory::class)->inspect();

        $this->assertContains('application/controllers/admin/Invoices.php', $inventory['controllers']);
        $this->assertContains('modules/surveys/config/routes.php', $inventory['routes']);
        $this->assertSame('^17.1', $inventory['dependencies']['stripe/stripe-php']);
    }
}
