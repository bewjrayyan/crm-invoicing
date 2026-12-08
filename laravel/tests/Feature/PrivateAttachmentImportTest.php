<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PrivateAttachmentImportTest extends TestCase
{
    private string $sourceRoot;

    private string $destinationRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceRoot = storage_path('framework/testing/private-import-source');
        $this->destinationRoot = storage_path('framework/testing/private-import-destination');
        File::ensureDirectoryExists($this->sourceRoot.'/uploads/invoices/12');
        File::ensureDirectoryExists($this->destinationRoot);

        config([
            'legacy.path' => $this->sourceRoot,
            'database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'tbl'],
            'filesystems.disks.local.root' => $this->destinationRoot,
        ]);
        DB::purge('legacy');
        Storage::forgetDisk('local');

        Schema::connection('legacy')->create('files', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('rel_type');
            $table->unsignedInteger('rel_id');
            $table->string('file_name');
            $table->string('external')->nullable();
        });
        Schema::connection('legacy')->create('project_files', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('project_id');
            $table->string('file_name');
            $table->string('external')->nullable();
        });
        Schema::connection('legacy')->create('ticket_attachments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ticketid');
            $table->string('file_name');
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sourceRoot);
        File::deleteDirectory($this->destinationRoot);

        parent::tearDown();
    }

    public function test_import_is_dry_run_by_default_then_copies_and_verifies_without_changing_source(): void
    {
        $source = $this->sourceRoot.'/uploads/invoices/12/invoice.pdf';
        File::put($source, 'original invoice');
        DB::connection('legacy')->table('files')->insert([
            'rel_type' => 'invoice', 'rel_id' => 12, 'file_name' => 'invoice.pdf',
        ]);

        $this->artisan('migration:import-private-attachments', ['--type' => 'invoices'])->assertExitCode(0);
        $this->assertFileDoesNotExist($this->destinationRoot.'/attachments/invoices/12/invoice.pdf');

        $this->artisan('migration:import-private-attachments', ['--type' => 'invoices', '--apply' => true])->assertExitCode(0);
        $this->assertSame('original invoice', File::get($source));
        $this->assertSame('original invoice', File::get($this->destinationRoot.'/attachments/invoices/12/invoice.pdf'));

        $this->artisan('migration:import-private-attachments', ['--type' => 'invoices', '--apply' => true])->assertExitCode(0);
    }

    public function test_import_never_overwrites_conflicting_destination_or_uses_source_outside_clone(): void
    {
        File::put($this->sourceRoot.'/uploads/invoices/12/invoice.pdf', 'source');
        DB::connection('legacy')->table('files')->insert([
            'rel_type' => 'invoice', 'rel_id' => 12, 'file_name' => 'invoice.pdf',
        ]);
        File::ensureDirectoryExists($this->destinationRoot.'/attachments/invoices/12');
        File::put($this->destinationRoot.'/attachments/invoices/12/invoice.pdf', 'different');

        $this->artisan('migration:import-private-attachments', ['--type' => 'invoices', '--apply' => true])->assertExitCode(1);
        $this->assertSame('different', File::get($this->destinationRoot.'/attachments/invoices/12/invoice.pdf'));

        config(['legacy.path' => sys_get_temp_dir()]);
        $this->artisan('migration:import-private-attachments', ['--type' => 'invoices', '--apply' => true])->assertExitCode(1);
    }
}
