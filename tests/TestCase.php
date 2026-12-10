<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Illuminate\Support\Facades\File;
use Orchestra\Testbench\TestCase as Orchestra;
use Vizrex\LaravelDbUtils\LaravelDbUtilsProvider;

abstract class TestCase extends Orchestra
{
    protected string $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = sys_get_temp_dir().'/dbutils-test-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->workspace);
    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            File::deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [LaravelDbUtilsProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => 'db.example.test',
            'port' => '3307',
            'database' => 'shop',
            'username' => 'shop_user',
            'password' => 'se cret"\'\\#',
        ]);
    }
}
