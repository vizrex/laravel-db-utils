<?php

namespace Vizrex\LaravelDbUtils;

use Google\Client as GoogleClient;
use Google\Service\Drive;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use RuntimeException;
use Spatie\Dropbox\Client as DropboxClient;
use Spatie\FlysystemDropbox\DropboxAdapter;
use Vizrex\LaravelDbUtils\Console\Commands\BackupDatabase;
use Vizrex\LaravelDbUtils\Console\Commands\CreateDatabase;
use Vizrex\LaravelDbUtils\Console\Commands\RestoreDatabase;

class LaravelDbUtilsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/dbutils.php', 'dbutils');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/resources/lang', 'dbutils');

        $this->registerDropboxDriver();
        $this->registerGoogleDriver();

        $this->publishes([
            __DIR__.'/config/dbutils.php' => $this->app->configPath('dbutils.php'),
        ], 'dbutils-config');

        $this->commands([
            BackupDatabase::class,
            RestoreDatabase::class,
            CreateDatabase::class,
        ]);
    }

    private function registerDropboxDriver(): void
    {
        Storage::extend('dropbox', function (Application $app, array $config): FilesystemAdapter {
            $config += ['throw' => true];
            $adapter = new DropboxAdapter(new DropboxClient($config['token']));

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }

    private function registerGoogleDriver(): void
    {
        Storage::extend('google', function (Application $app, array $config): FilesystemAdapter {
            $config += ['throw' => true];

            $client = $app->make(GoogleClient::class);
            $client->setClientId($config['clientId']);
            $client->setClientSecret($config['clientSecret']);
            $token = $client->refreshToken($config['refreshToken']);

            if (isset($token['error'])) {
                throw new RuntimeException(__('dbutils::strings.google_auth_failed', [
                    'reason' => $token['error_description'] ?? $token['error'],
                ]));
            }

            // "sharedFolderId" makes the adapter treat the value as a folder ID.
            // Passed as the root argument it would be read as a folder name.
            $options = empty($config['folderId']) ? [] : ['sharedFolderId' => $config['folderId']];
            $adapter = new GoogleDriveAdapter(new Drive($client), null, $options);

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }
}
