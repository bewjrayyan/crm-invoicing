<?php

namespace Tests\Feature;

use Tests\TestCase;

class MigrationFoundationTest extends TestCase
{
    public function test_laravel_foundation_page_is_available(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('MediaCreative is running on Laravel locally.');
    }

    public function test_migration_status_detects_the_legacy_application_without_exposing_credentials(): void
    {
        $this->get('/migration/status')
            ->assertOk()
            ->assertJsonPath('runtime.framework', 'Laravel')
            ->assertJsonPath('legacy.framework', 'CodeIgniter')
            ->assertJsonPath('legacy.version', '3.1.11')
            ->assertJsonPath('legacy.detected', true)
            ->assertJsonPath('legacy.mode', 'reference-only')
            ->assertJsonPath('database.connection', 'legacy')
            ->assertJsonPath('database.read_only', true)
            ->assertJsonMissingPath('database.password')
            ->assertJsonMissingPath('database.username')
            ->assertJsonMissingPath('database.host');
    }
}
