<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Mockery;
use RuntimeException;

class BackupDatabaseTest extends TestCase
{
    /** @var list<list<string>> */
    private array $commands = [];

    public function test_it_dumps_into_the_given_directory_without_a_trailing_slash(): void
    {
        $this->fakeProcesses();

        $this->artisan('db:backup', ['--path' => $this->workspace])->assertSuccessful();

        $files = glob($this->workspace.'/*.sql');

        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('/^\d{4}(_\d{2}){5}_\d{6}_shop\.sql$/', basename($files[0]));
        $this->assertSame('mysqldump', $this->commands[0][0]);
        $this->assertContains('--no-tablespaces', $this->commands[0]);
        $this->assertSame('shop', end($this->commands[0]));
    }

    public function test_it_ignores_each_listed_table(): void
    {
        $this->fakeProcesses();

        $this->artisan('db:backup', ['--path' => $this->workspace, '--ignore_tables' => 'cities, invoices,'])
            ->assertSuccessful();

        $ignored = array_values(preg_grep('/^--ignore-table=/', $this->commands[0]));

        $this->assertSame(['--ignore-table=shop.cities', '--ignore-table=shop.invoices'], $ignored);
    }

    public function test_it_creates_the_default_directory(): void
    {
        $this->fakeProcesses();
        config()->set('dbutils.backup.path', $this->workspace.'/nested/backups');

        $this->artisan('db:backup')->assertSuccessful();

        $this->assertCount(1, glob($this->workspace.'/nested/backups/*.sql'));
    }

    public function test_a_failed_dump_leaves_no_partial_file(): void
    {
        $this->fakeProcesses(exitCode: 2);

        try {
            $this->artisan('db:backup', ['--path' => $this->workspace])->run();
            $this->fail('The command should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Access denied', $e->getMessage());
        }

        $this->assertSame([], glob($this->workspace.'/*'));
    }

    public function test_compress_runs_tar_and_removes_the_original(): void
    {
        $this->fakeProcesses();

        $this->artisan('db:backup', ['--path' => $this->workspace, '--compress' => 'true'])->assertSuccessful();

        $this->assertSame(['tar', '-cJf'], array_slice($this->commands[1], 0, 2));
        $this->assertSame([], glob($this->workspace.'/*.sql'));
    }

    public function test_upload_sends_the_file_to_both_disks(): void
    {
        $this->fakeProcesses();
        $dropbox = Storage::fake('dropbox');
        $google = Storage::fake('google');

        $this->artisan('db:backup', ['--path' => $this->workspace, '--upload' => 'true'])->assertSuccessful();

        $file = basename(glob($this->workspace.'/*.sql')[0]);

        $this->assertSame('-- dump', $dropbox->get($file));
        $this->assertSame('-- dump', $google->get($file));
    }

    public function test_a_rejected_upload_is_an_error(): void
    {
        $this->fakeProcesses();
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::set('dropbox', $disk);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Upload to the 'dropbox' disk failed");

        $this->artisan('db:backup', ['--path' => $this->workspace, '--upload' => 'true'])->run();
    }

    public function test_it_rejects_a_non_boolean_option(): void
    {
        Process::fake();

        $this->expectException(InvalidArgumentException::class);

        $this->artisan('db:backup', ['--compress' => 'yes'])->run();
    }

    public function test_it_rejects_a_missing_directory(): void
    {
        Process::fake();

        $this->expectException(RuntimeException::class);

        $this->artisan('db:backup', ['--path' => $this->workspace.'/missing'])->run();
    }

    private function fakeProcesses(int $exitCode = 0): void
    {
        Process::fake(function (PendingProcess $process) use ($exitCode) {
            $this->commands[] = $process->command;

            foreach ($process->command as $argument) {
                if (str_starts_with($argument, '--result-file=')) {
                    file_put_contents(substr($argument, strlen('--result-file=')), '-- dump');
                }
            }

            return Process::result(errorOutput: $exitCode ? 'Access denied' : '', exitCode: $exitCode);
        });
    }
}
