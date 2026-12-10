<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Vizrex\LaravelDbUtils\Support\MySqlClient;

class MySqlClientTest extends TestCase
{
    public function test_option_file_contains_escaped_credentials_and_port(): void
    {
        $contents = MySqlClient::forConnection('mysql')->optionFileContents();

        $this->assertSame(
            "[client]\nuser=\"shop_user\"\npassword=\"se cret\\\"'\\\\#\"\nhost=\"db.example.test\"\nport=\"3307\"\n",
            $contents,
        );
    }

    public function test_socket_takes_precedence_over_host_and_port(): void
    {
        $client = new MySqlClient([
            'username' => 'root',
            'password' => '',
            'host' => 'ignored',
            'port' => '3306',
            'unix_socket' => '/run/mysqld.sock',
        ]);

        $this->assertSame(
            "[client]\nuser=\"root\"\npassword=\"\"\nhost=\"localhost\"\nsocket=\"/run/mysqld.sock\"\n",
            $client->optionFileContents(),
        );
    }

    public function test_password_is_only_in_a_private_file_that_is_removed(): void
    {
        $seen = [];

        Process::fake(function (PendingProcess $process) use (&$seen) {
            $file = substr($process->command[1], strlen('--defaults-extra-file='));
            $seen = [
                'command' => implode(' ', $process->command),
                'file' => $file,
                'mode' => fileperms($file) & 0777,
                'contents' => file_get_contents($file),
            ];

            return Process::result();
        });

        MySqlClient::forConnection('mysql')->run('mysql', ['shop']);

        $this->assertStringNotContainsString('se cret', $seen['command']);
        $this->assertStringContainsString('se cret', $seen['contents']);
        $this->assertSame(0600, $seen['mode']);
        $this->assertFileDoesNotExist($seen['file']);
        $this->assertDirectoryDoesNotExist(dirname($seen['file']));
    }
}
