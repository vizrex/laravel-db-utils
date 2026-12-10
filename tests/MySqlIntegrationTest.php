<?php

namespace Vizrex\LaravelDbUtils\Tests;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;

/**
 * Runs the commands against a real MySQL server. Use a disposable one:
 *
 *   DBUTILS_TEST_MYSQL_HOST=127.0.0.1 DBUTILS_TEST_MYSQL_PORT=3306 \
 *   DBUTILS_TEST_MYSQL_USERNAME=root DBUTILS_TEST_MYSQL_PASSWORD=secret vendor/bin/phpunit
 */
class MySqlIntegrationTest extends TestCase
{
    private const DATABASE = 'dbutils_it';

    private const USER = 'dbutils_it_user';

    private const PASSWORD = 'p@ss w\'rd"\\ $HOME ${X} #1';

    private string $host;

    private string $port;

    protected function setUp(): void
    {
        if (! getenv('DBUTILS_TEST_MYSQL_HOST')) {
            $this->markTestSkipped('Set DBUTILS_TEST_MYSQL_HOST to run the MySQL tests.');
        }

        parent::setUp();

        $this->host = getenv('DBUTILS_TEST_MYSQL_HOST');
        $this->port = getenv('DBUTILS_TEST_MYSQL_PORT') ?: '3306';

        $this->dropFixtures();

        file_put_contents($this->workspace.'/.env', "APP_NAME=Test\nDB_CONNECTION=mysql\nDB_PASSWORD=old\n");
        $this->app->useEnvironmentPath($this->workspace);
        $this->app->useStoragePath($this->workspace.'/storage');
    }

    protected function tearDown(): void
    {
        if (isset($this->host)) {
            $this->dropFixtures();
        }

        parent::tearDown();
    }

    public function test_create_backup_and_restore(): void
    {
        $this->createDatabase()->assertSuccessful();

        $env = Dotenv::parse(file_get_contents($this->workspace.'/.env'));

        $this->assertSame(self::DATABASE, $env['DB_DATABASE']);
        $this->assertSame($this->host, $env['DB_HOST']);
        $this->assertSame($this->port, $env['DB_PORT']);
        $this->assertSame(self::USER, $env['DB_USERNAME']);
        $this->assertSame(self::PASSWORD, $env['DB_PASSWORD']);
        $this->assertSame('Test', $env['APP_NAME']);
        $this->assertCount(1, glob($this->workspace.'/storage/dotenv-editor/backups/.env.backup_*'));

        $this->useNewDatabase();
        $this->seedDatabase();

        // The default connection is a different one: restore must not touch it.
        config()->set('database.default', 'testing');
        DB::connection('testing')->statement('CREATE TABLE bystander (id integer)');

        $backups = $this->workspace.'/backups';
        mkdir($backups);

        $this->artisan('db:backup', ['--path' => $backups])->assertSuccessful();
        $dump = glob($backups.'/*.sql')[0];

        DB::connection('mysql')->table('items')->delete();
        DB::connection('mysql')->statement('CREATE TABLE added_later (id int)');

        $this->artisan('db:restore', ['path' => $dump])
            ->expectsQuestion(__('dbutils::strings.confirm_drop_tables'), 'yes')
            ->assertSuccessful();

        $mysql = DB::connection('mysql');

        $this->assertSame(['first', "it's \"second\""], $mysql->table('items')->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, $mysql->table('item_names')->count());
        $this->assertFalse($mysql->getSchemaBuilder()->hasTable('added_later'));
        $this->assertTrue(DB::connection('testing')->getSchemaBuilder()->hasTable('bystander'));
    }

    public function test_ignored_tables_and_compression(): void
    {
        $this->createDatabase()->assertSuccessful();
        $this->useNewDatabase();
        $this->seedDatabase();

        $backups = $this->workspace.'/backups';
        mkdir($backups);

        $this->artisan('db:backup', ['--path' => $backups, '--ignore_tables' => 'secrets', '--compress' => 'true'])
            ->assertSuccessful();

        $archives = glob($backups.'/*.sql.tar.xz');
        $this->assertCount(1, $archives);
        $this->assertSame([], glob($backups.'/*.sql'));

        exec('tar -xJf '.escapeshellarg($archives[0]).' -C '.escapeshellarg($backups));
        $sql = file_get_contents(glob($backups.'/*.sql')[0]);

        $this->assertStringContainsString('CREATE TABLE `items`', $sql);
        $this->assertStringNotContainsString('CREATE TABLE `secrets`', $sql);
    }

    public function test_declining_the_prompt_keeps_the_data(): void
    {
        $this->createDatabase()->assertSuccessful();
        $this->useNewDatabase();
        $this->seedDatabase();
        file_put_contents($this->workspace.'/dump.sql', 'SELECT 1;');

        $this->artisan('db:restore', ['path' => $this->workspace.'/dump.sql'])
            ->expectsQuestion(__('dbutils::strings.confirm_drop_tables'), 'no')
            ->assertFailed();

        $this->assertSame(2, DB::connection('mysql')->table('items')->count());
    }

    public function test_set_env_false_leaves_the_env_file_untouched(): void
    {
        $before = file_get_contents($this->workspace.'/.env');

        $this->createDatabase(['--set_env' => 'false'])->assertSuccessful();

        $this->assertSame($before, file_get_contents($this->workspace.'/.env'));
    }

    /**
     * @param  array<string, string>  $options
     */
    private function createDatabase(array $options = [])
    {
        return $this->artisan('db:create', $options + [
            'new_database' => self::DATABASE,
            'username' => getenv('DBUTILS_TEST_MYSQL_USERNAME') ?: 'root',
            '--password' => (string) getenv('DBUTILS_TEST_MYSQL_PASSWORD'),
            '--host' => $this->host,
            '--port' => $this->port,
            '--new_user' => self::USER,
            '--new_password' => self::PASSWORD,
        ]);
    }

    private function useNewDatabase(): void
    {
        config()->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => $this->host,
            'port' => $this->port,
            'database' => self::DATABASE,
            'username' => self::USER,
            'password' => self::PASSWORD,
        ]);
        DB::purge('mysql');
    }

    private function seedDatabase(): void
    {
        $mysql = DB::connection('mysql');
        $mysql->statement('CREATE TABLE items (id int AUTO_INCREMENT PRIMARY KEY, name varchar(50))');
        $mysql->statement('CREATE TABLE secrets (id int PRIMARY KEY, item_id int, FOREIGN KEY (item_id) REFERENCES items(id))');
        $mysql->statement('CREATE VIEW item_names AS SELECT name FROM items');
        $mysql->table('items')->insert([['name' => 'first'], ['name' => "it's \"second\""]]);
    }

    private function dropFixtures(): void
    {
        $pdo = new \PDO(
            "mysql:host={$this->host};port={$this->port}",
            getenv('DBUTILS_TEST_MYSQL_USERNAME') ?: 'root',
            (string) getenv('DBUTILS_TEST_MYSQL_PASSWORD'),
        );
        $pdo->exec('DROP DATABASE IF EXISTS '.self::DATABASE);
        $pdo->exec('DROP USER IF EXISTS '.self::USER.'@'.$pdo->quote($this->host));
    }
}
