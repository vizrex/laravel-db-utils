<?php

namespace Vizrex\LaravelDbUtils\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class CreateDatabase extends Command
{
    /**
     * @var string
     */
    protected $signature = 'db:create
            {new_database : Name of the database to create}
            {username : A user that is allowed to create databases}
            {--password= : Password for the user}
            {--host= : Database host}
            {--port= : Database port}
            {--new_user= : If provided, this user is created and granted all privileges on the new database}
            {--new_password= : Password for the new user}
            {--set_env=true : Whether to write the database variables to .env. It accepts true or false}';

    /**
     * @var string
     */
    protected $description = 'Create a MySQL database, optionally with a new user';

    public function handle(): int
    {
        $database = (string) $this->argument('new_database');
        $host = (string) ($this->option('host') ?: config('dbutils.create.host'));
        $port = (string) ($this->option('port') ?: config('dbutils.create.port'));
        $username = (string) $this->argument('username');
        $password = (string) $this->option('password');
        $newUser = (string) $this->option('new_user');
        $newPassword = (string) $this->option('new_password');

        // Both are checked before anything is created on the server.
        $setEnv = $this->shouldSetEnv();
        $envFile = $this->laravel->environmentFilePath();

        if ($setEnv && ! is_file($envFile)) {
            throw new RuntimeException(__('dbutils::strings.path_not_found', ['target' => $envFile]));
        }

        $pdo = $this->connect($host, $port, $username, $password);

        $this->info(__('dbutils::strings.creating_db', ['target' => $database]));
        $this->runStatement(
            $pdo,
            'CREATE DATABASE '.$this->quoteIdentifier($database).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            'db_creation_failed',
            $database,
        );
        $this->info(__('dbutils::strings.db_created', ['target' => $database]));

        if ($newUser !== '') {
            $account = $pdo->quote($newUser).'@'.$pdo->quote($host);

            $this->info(__('dbutils::strings.creating_new_user', ['target' => $newUser]));
            $this->runStatement(
                $pdo,
                'CREATE USER '.$account.' IDENTIFIED BY '.$pdo->quote($newPassword),
                'user_creation_failed',
                $newUser,
            );
            $this->info(__('dbutils::strings.user_created', ['target' => $newUser]));

            // "_" and "%" are wildcards in the database name of a GRANT.
            $pattern = $this->quoteIdentifier(addcslashes($database, '\\_%'));

            $this->runStatement(
                $pdo,
                'GRANT ALL PRIVILEGES ON '.$pattern.'.* TO '.$account,
                'grant_failed',
                $newUser,
            );
            $this->info(__('dbutils::strings.privileges_granted', ['target' => $newUser]));
        }

        if ($setEnv) {
            $this->writeEnv($envFile, [
                'DB_DATABASE' => $database,
                'DB_HOST' => $host,
                'DB_PORT' => $port,
                'DB_USERNAME' => $newUser !== '' ? $newUser : $username,
                'DB_PASSWORD' => $newUser !== '' ? $newPassword : $password,
            ]);
        }

        return self::SUCCESS;
    }

    private function shouldSetEnv(): bool
    {
        $value = strtolower((string) $this->option('set_env'));

        if ($value !== '' && $value !== 'true' && $value !== 'false') {
            throw new InvalidArgumentException(__('dbutils::strings.invalid_option_value', ['target' => '--set_env']));
        }

        return $value !== 'false';
    }

    private function connect(string $host, string $port, string $username, string $password): PDO
    {
        try {
            return DB::build([
                'driver' => 'mysql',
                'host' => $host,
                'port' => $port,
                'database' => '',
                'username' => $username,
                'password' => $password,
                'charset' => 'utf8mb4',
            ])->getPdo();
        } catch (Throwable $e) {
            throw new RuntimeException(__('dbutils::strings.server_connection_failure', [
                'target' => $host.':'.$port,
                'reason' => $e->getMessage(),
            ]), previous: $e);
        }
    }

    /**
     * Runs a statement without putting its SQL, which may contain a password, into errors.
     */
    private function runStatement(PDO $pdo, string $sql, string $failureMessage, string $target): void
    {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            throw new RuntimeException(__('dbutils::strings.'.$failureMessage, [
                'target' => $target,
                'reason' => $e->getMessage(),
            ]));
        }
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function writeEnv(string $envFile, array $variables): void
    {
        $backupDirectory = $this->laravel->storagePath('dotenv-editor/backups');
        $backup = $backupDirectory.'/.env.backup_'.date('Y_m_d_His');

        File::ensureDirectoryExists($backupDirectory);

        if (! File::copy($envFile, $backup)) {
            throw new RuntimeException(__('dbutils::strings.env_backup_failed', ['target' => $backup]));
        }

        // Laravel's writer produces unreadable lines for some values, such as a
        // password containing both quote characters. It is given placeholders to
        // position the keys, which are then replaced with escaped values.
        $placeholders = [];
        $replacements = [];

        foreach ($variables as $key => $value) {
            $placeholder = 'dbutils'.bin2hex(random_bytes(8));
            $placeholders[$key] = $placeholder;
            $replacements[$placeholder] = $this->formatEnvValue($value);
        }

        Env::writeVariables($placeholders, $envFile, true);
        File::put($envFile, strtr(File::get($envFile), $replacements));

        $this->info(__('dbutils::strings.env_updated', ['target' => $backup]));
    }

    private function formatEnvValue(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_.:\/-]*$/', $value) === 1) {
            return $value;
        }

        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$', "\n" => '\\n', "\r" => '\\r']).'"';
    }
}
