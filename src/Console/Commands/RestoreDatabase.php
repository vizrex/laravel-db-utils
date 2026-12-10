<?php

namespace Vizrex\LaravelDbUtils\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use Vizrex\LaravelDbUtils\Support\MySqlClient;

class RestoreDatabase extends Command
{
    /**
     * @var string
     */
    protected $signature = 'db:restore {path : The SQL file to restore}';

    /**
     * @var string
     */
    protected $description = 'Restore a SQL file into the application\'s MySQL database';

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            throw new RuntimeException(__('dbutils::strings.path_not_found', ['target' => $path]));
        }

        // Checked before anything is dropped: an archive cannot be imported.
        if (str_ends_with($path, '.tar.xz')) {
            throw new RuntimeException(__('dbutils::strings.file_is_compressed', ['target' => $path]));
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException(__('dbutils::strings.file_not_readable', ['target' => $path]));
        }

        try {
            return $this->restore($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @param  resource  $stream
     */
    private function restore($stream): int
    {
        $client = MySqlClient::forConnection('mysql');
        $database = $client->database();

        if ($database === '') {
            throw new RuntimeException(__('dbutils::strings.database_not_configured'));
        }

        $this->info(__('dbutils::strings.connecting_to_db', ['target' => $database]));

        // Every query goes to the "mysql" connection, which is also the one
        // the file is imported into, whatever the default connection is.
        $connection = DB::connection('mysql');

        try {
            $connection->getPdo();
        } catch (Throwable $e) {
            throw new RuntimeException(__('dbutils::strings.db_connection_failure', ['target' => $database]), previous: $e);
        }

        $schema = $connection->getSchemaBuilder();

        if ($schema->getTableListing($database) !== [] || $schema->getViews($database) !== []) {
            if ($this->ask(__('dbutils::strings.confirm_drop_tables')) !== 'yes') {
                $this->error(__('dbutils::strings.no_tables_dropped_aborted'));

                return self::FAILURE;
            }

            $schema->dropAllViews();
            $schema->dropAllTables();

            $this->info(__('dbutils::strings.existing_db_tables_dropped'));
        }

        $this->info(__('dbutils::strings.restoring_db'));

        $result = $client->run('mysql', [$database], $stream);

        if ($result->failed()) {
            throw new RuntimeException(__('dbutils::strings.db_restore_failed', ['reason' => trim($result->errorOutput())]));
        }

        $this->info(__('dbutils::strings.db_restored_successfully'));

        return self::SUCCESS;
    }
}
