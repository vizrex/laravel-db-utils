<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Google\Client as GoogleClient;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Spatie\FlysystemDropbox\DropboxAdapter;
use Vizrex\LaravelDbUtils\LaravelDbUtilsProvider;

class ProviderTest extends TestCase
{
    public function test_it_registers_the_commands(): void
    {
        $commands = Artisan::all();

        $this->assertArrayHasKey('db:backup', $commands);
        $this->assertArrayHasKey('db:restore', $commands);
        $this->assertArrayHasKey('db:create', $commands);
    }

    public function test_config_works_without_being_published(): void
    {
        $this->assertSame(storage_path('app/backups'), config('dbutils.backup.path'));
        $this->assertFalse(config('dbutils.backup.compress'));
        $this->assertSame('3306', config('dbutils.create.port'));
    }

    public function test_config_can_be_published_by_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(LaravelDbUtilsProvider::class, 'dbutils-config');

        $this->assertSame([config_path('dbutils.php')], array_values($paths));
        $this->assertFileExists(array_key_first($paths));
    }

    public function test_translations_are_loaded(): void
    {
        $this->assertSame('Restoring database...', __('dbutils::strings.restoring_db'));
    }

    public function test_it_registers_the_dropbox_driver(): void
    {
        config()->set('filesystems.disks.dropbox', ['driver' => 'dropbox', 'token' => 'fake-token']);

        $this->assertInstanceOf(DropboxAdapter::class, Storage::disk('dropbox')->getAdapter());
    }

    public function test_google_driver_uploads_into_the_configured_folder_id(): void
    {
        $requests = [];
        $this->fakeGoogle($requests, ['access_token' => 'fake', 'expires_in' => 3600]);

        $this->assertTrue(Storage::disk('google')->put('backup.sql', 'SELECT 1;'));

        $uploads = array_values(array_filter($requests, fn (string $r) => str_contains($r, '/upload/drive/v3/files')));

        $this->assertCount(1, $uploads);
        $this->assertStringContainsString('"parents":["FOLDER-ID-123"]', $uploads[0]);
        $this->assertStringContainsString('"name":"backup.sql"', $uploads[0]);

        // No folder named after the ID may be created.
        $this->assertEmpty(array_filter($requests, fn (string $r) => str_contains($r, 'vnd.google-apps.folder"')
            && str_starts_with($r, 'POST')));
    }

    public function test_google_driver_fails_loudly_on_bad_credentials(): void
    {
        $requests = [];
        $this->fakeGoogle($requests, ['error' => 'invalid_grant']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invalid_grant');

        Storage::disk('google');
    }

    /**
     * @param  list<string>  $requests  Filled with every request sent to Google.
     * @param  array<string, mixed>  $tokenResponse
     */
    private function fakeGoogle(array &$requests, array $tokenResponse): void
    {
        $handler = function (RequestInterface $request) use (&$requests, $tokenResponse) {
            $url = (string) $request->getUri();
            $requests[] = $request->getMethod().' '.$url."\n".$request->getBody();

            $body = match (true) {
                str_contains($url, 'token') => $tokenResponse,
                str_contains($url, '/upload/') => [
                    'id' => 'new-file',
                    'name' => 'backup.sql',
                    'mimeType' => 'application/sql',
                    'parents' => ['FOLDER-ID-123'],
                ],
                default => ['files' => [], 'permissions' => []],
            };

            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode($body)));
        };

        $this->app->bind(GoogleClient::class, function () use ($handler) {
            $client = new GoogleClient();
            $client->setHttpClient(new HttpClient([
                'handler' => HandlerStack::create($handler),
                'base_uri' => 'https://www.googleapis.com/',
                'http_errors' => false,
            ]));

            return $client;
        });

        config()->set('filesystems.disks.google', [
            'driver' => 'google',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'refreshToken' => 'refresh',
            'folderId' => 'FOLDER-ID-123',
        ]);
    }
}
