<?php

namespace Vizrex\LaravelDbUtils\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Vizrex\LaravelDbUtils\Support\MySqlClient;

class BackupDatabase extends Command
{
    /**
     * @var string
     */
    protected $signature = 'db:backup
            {--path= : The directory to save the backup file in}
            {--ignore_tables= : Comma separated list of tables that should not be included in the backup}
            {--compress= : Whether to compress the backup file. It accepts true or false}
            {--upload= : Whether to upload the backup file to Dropbox and Google Drive. It accepts true or false}';

    /**
     * @var string
     */
    protected $description = 'Back up the application\'s MySQL database';

    public function handle(): int
    {
        $compress = $this->booleanOption('compress', config('dbutils.backup.compress'));
        $upload = $this->booleanOption('upload', config('dbutils.backup.upload'));
        $directory = $this->backupDirectory();

        $file = $this->dump(MySqlClient::forConnection('mysql'), $directory);

        if ($compress) {
            $file = $this->compress($directory, $file);
        }

        if ($upload) {
            $this->upload($directory, $file);
        }

        return self::SUCCESS;
    }

    private function booleanOption(string $name, mixed $default): bool
    {
        $value = strtolower((string) $this->option($name));

        if ($value === '') {
            return filter_var($default, FILTER_VALIDATE_BOOLEAN);
        }

        if ($value !== 'true' && $value !== 'false') {
            throw new InvalidArgumentException(__('dbutils::strings.invalid_option_value', ['target' => '--'.$name]));
        }

        return $value === 'true';
    }

    /**
     * Returns the backup directory with a trailing slash.
     */
    private function backupDirectory(): string
    {
        $path = (string) $this->option('path');

        if ($path !== '') {
            if (! is_dir($path)) {
                throw new RuntimeException(__('dbutils::strings.path_not_found', ['target' => $path]));
            }
        } else {
            $path = (string) config('dbutils.backup.path');

            if (! is_dir($path)) {
                if (! mkdir($path, 0775, true) && ! is_dir($path)) {
                    throw new RuntimeException(__('dbutils::strings.directory_not_created', ['target' => $path]));
                }

                $this->info(__('dbutils::strings.directory_created', ['target' => $path]));
            }
        }

        return rtrim($path, '/').'/';
    }

    /**
     * Dumps the database and returns the name of the created file.
     */
    private function dump(MySqlClient $client, string $directory): string
    {
        $database = $client->database();
        $file = date_create()->format('Y_m_d_H_i_s_u').'_'.$database.'.sql';
        $target = $directory.$file;

        $arguments = [
            '--single-transaction',
            '--no-create-db',
            '--disable-keys',
            // Without this, users lacking the PROCESS privilege cannot dump on MySQL 8.
            '--no-tablespaces',
            '--result-file='.$target,
        ];

        foreach (explode(',', (string) $this->option('ignore_tables')) as $table) {
            if (trim($table) !== '') {
                $arguments[] = '--ignore-table='.$database.'.'.trim($table);
            }
        }

        $arguments[] = $database;

        $this->info(__('dbutils::strings.backing_up_db'));

        $result = $client->run('mysqldump', $arguments);

        if ($result->failed()) {
            if (is_file($target)) {
                unlink($target);
            }

            throw new RuntimeException(__('dbutils::strings.db_backup_failed', ['reason' => trim($result->errorOutput())]));
        }

        $this->info(__('dbutils::strings.db_backup_stored_at', ['target' => $target]));

        return $file;
    }

    /**
     * Compresses the file, removes the original and returns the archive's name.
     */
    private function compress(string $directory, string $file): string
    {
        $archive = $file.'.tar.xz';

        $this->info(__('dbutils::strings.compressing_backup_file'));

        $result = Process::forever()->run(['tar', '-cJf', $directory.$archive, '-C', $directory, $file]);

        if ($result->failed()) {
            if (is_file($directory.$archive)) {
                unlink($directory.$archive);
            }

            throw new RuntimeException(__('dbutils::strings.compression_failed', ['reason' => trim($result->errorOutput())]));
        }

        $this->info(__('dbutils::strings.compressed_file_stored_at', ['target' => $directory.$archive]));
        $this->info(__('dbutils::strings.deleting_original_file'));

        if (is_file($directory.$file) && ! unlink($directory.$file)) {
            throw new RuntimeException(__('dbutils::strings.delete_failed', ['target' => $directory.$file]));
        }

        return $archive;
    }

    private function upload(string $directory, string $file): void
    {
        $disks = [
            'dropbox' => 'uploading_to_dropbox',
            'google' => 'uploading_to_google_drive',
        ];

        foreach ($disks as $disk => $message) {
            $this->info(__('dbutils::strings.'.$message));

            $stream = fopen($directory.$file, 'rb');

            if ($stream === false) {
                throw new RuntimeException(__('dbutils::strings.file_not_readable', ['target' => $directory.$file]));
            }

            try {
                if (! Storage::disk($disk)->put($file, $stream)) {
                    throw new RuntimeException(__('dbutils::strings.write_rejected'));
                }
            } catch (Throwable $e) {
                throw new RuntimeException(__('dbutils::strings.upload_failed', [
                    'disk' => $disk,
                    'reason' => $e->getMessage(),
                ]), previous: $e);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $this->info(__('dbutils::strings.done_uploading'));
        }
    }
}
