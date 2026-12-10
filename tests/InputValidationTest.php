<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

class InputValidationTest extends TestCase
{
    public function test_restore_rejects_a_missing_file(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not exist');

        $this->artisan('db:restore', ['path' => $this->workspace.'/missing.sql'])->run();
    }

    public function test_restore_rejects_a_directory(): void
    {
        $this->expectException(RuntimeException::class);

        $this->artisan('db:restore', ['path' => $this->workspace])->run();
    }

    public function test_restore_rejects_an_archive_before_touching_the_database(): void
    {
        Process::fake();
        $archive = $this->workspace.'/backup.sql.tar.xz';
        touch($archive);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is compressed');

        $this->artisan('db:restore', ['path' => $archive])->run();
    }

    public function test_create_rejects_an_invalid_set_env_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->artisan('db:create', ['new_database' => 'x', 'username' => 'root', '--set_env' => 'maybe'])->run();
    }
}
