<?php

namespace Vizrex\LaravelDbUtils\Support;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs the MySQL command line tools using the credentials of a Laravel connection.
 *
 * Credentials are passed through a temporary option file readable only by the
 * current user, so the password never appears in the process list.
 */
class MySqlClient
{
    /**
     * @param  array<string, mixed>  $config  A Laravel database connection configuration.
     */
    public function __construct(private readonly array $config)
    {
    }

    public static function forConnection(string $name): self
    {
        return new self(DB::connection($name)->getConfig());
    }

    public function database(): string
    {
        return (string) ($this->config['database'] ?? '');
    }

    /**
     * @param  list<string>  $arguments
     * @param  resource|string|null  $input
     */
    public function run(string $binary, array $arguments, mixed $input = null): ProcessResult
    {
        $directory = sys_get_temp_dir().'/dbutils-'.bin2hex(random_bytes(8));
        $optionFile = $directory.'/client.cnf';

        if (! mkdir($directory, 0700)) {
            throw new RuntimeException(__('dbutils::strings.temp_file_failed'));
        }

        try {
            if (! touch($optionFile)
                || ! chmod($optionFile, 0600)
                || file_put_contents($optionFile, $this->optionFileContents()) === false) {
                throw new RuntimeException(__('dbutils::strings.temp_file_failed'));
            }

            // HOME points at the empty temporary directory so that a ~/.my.cnf
            // cannot override the credentials of the Laravel connection.
            $process = Process::forever()->env(['HOME' => $directory]);

            if ($input !== null) {
                $process->input($input);
            }

            // --defaults-extra-file is only accepted as the first argument.
            return $process->run([$binary, '--defaults-extra-file='.$optionFile, ...$arguments]);
        } finally {
            if (is_file($optionFile)) {
                unlink($optionFile);
            }

            rmdir($directory);
        }
    }

    public function optionFileContents(): string
    {
        $options = [
            'user' => $this->config['username'] ?? null,
            'password' => $this->config['password'] ?? '',
        ];

        if (! empty($this->config['unix_socket'])) {
            $options['host'] = 'localhost';
            $options['socket'] = $this->config['unix_socket'];
        } else {
            // Laravel allows a list of hosts; use the first one.
            $options['host'] = Arr::first(Arr::wrap($this->config['host'] ?? null));
            $options['port'] = $this->config['port'] ?? null;
        }

        $lines = ['[client]'];

        foreach ($options as $key => $value) {
            if ($value !== null && ($value !== '' || $key === 'password')) {
                $lines[] = $key.'="'.$this->escape((string) $value).'"';
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function escape(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r']);
    }
}
