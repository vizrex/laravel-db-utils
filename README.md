# Laravel DB Utils

[![Latest Version](https://img.shields.io/packagist/v/vizrex/laravel-db-utils.svg)](https://packagist.org/packages/vizrex/laravel-db-utils)
[![Total Downloads](https://img.shields.io/packagist/dt/vizrex/laravel-db-utils.svg)](https://packagist.org/packages/vizrex/laravel-db-utils)
[![PHP Version](https://img.shields.io/packagist/dependency-v/vizrex/laravel-db-utils/php.svg)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Artisan commands to create, back up and restore MySQL databases in Laravel, with optional upload of backups to Dropbox and Google Drive.

| Command | What it does |
| --- | --- |
| [`db:create`](#dbcreate) | Creates a database, optionally with a new user, and writes the credentials to `.env` |
| [`db:backup`](#dbbackup) | Dumps the database to a file, optionally compresses it and uploads it |
| [`db:restore`](#dbrestore) | Restores a SQL file into the database |

## Requirements

- PHP 8.3 or later
- Laravel 13
- MySQL 8
- `mysqldump` (for `db:backup`) and `mysql` (for `db:restore`) available in `PATH`
- `tar` with `xz` support, if you compress backups

## Installation

```bash
composer require vizrex/laravel-db-utils --with-all-dependencies
```

`--with-all-dependencies` is needed because the Dropbox client this package uses (`spatie/dropbox-api`) supports Guzzle 7 but not yet Guzzle 8. If your application has Guzzle 8 installed, Composer will move it to Guzzle 7, which Laravel 13 supports.

The service provider is registered automatically.

## Configuration

`db:backup` and `db:restore` always use the `mysql` connection from `config/database.php`, even if your default connection is a different one.

To change the defaults, publish the configuration file:

```bash
php artisan vendor:publish --tag=dbutils-config
```

| Key in `config/dbutils.php` | Environment variable | Default | Used by |
| --- | --- | --- | --- |
| `backup.path` | `DB_UTILS_BACKUP_PATH` | `storage/app/backups` | `db:backup` |
| `backup.compress` | — | `false` | `db:backup` |
| `backup.upload` | — | `false` | `db:backup` |
| `create.host` | `DB_UTILS_CREATE_HOST` | `localhost` | `db:create` |
| `create.port` | `DB_UTILS_CREATE_PORT` | `3306` | `db:create` |

## Commands

### db:create

Creates a database with the `utf8mb4` character set and `utf8mb4_unicode_ci` collation.

```bash
php artisan db:create <new_database> <username> [options]
```

| Argument / option | Description |
| --- | --- |
| `new_database` | Name of the database to create |
| `username` | An existing user that is allowed to create databases (and users, with `--new_user`) |
| `--password=` | Password of that user |
| `--host=` | Database host. Defaults to `create.host` |
| `--port=` | Database port. Defaults to `create.port` |
| `--new_user=` | Create this user and grant it all privileges on the new database |
| `--new_password=` | Password for the new user |
| `--set_env=` | `true` (default) or `false`: whether to write the connection details to `.env` |

Examples:

```bash
# Create a database and point .env at it
php artisan db:create shop root --password=secret

# Create a database with its own user
php artisan db:create shop root --password=secret --new_user=shop_user --new_password=another-secret

# Leave .env untouched
php artisan db:create shop root --password=secret --set_env=false
```

The new user is created for the host given by `--host`, for example `'shop_user'@'localhost'`. If your application connects from a different machine than the database server, create the user manually.

Unless `--set_env=false` is given, these variables are written to `.env`:

- `DB_DATABASE`
- `DB_HOST`
- `DB_PORT`
- `DB_USERNAME` (the new user, if one was created)
- `DB_PASSWORD`

`DB_CONNECTION` is not changed. The previous `.env` is first copied to `storage/dotenv-editor/backups/`. These copies contain secrets, so keep that directory out of version control.

### db:backup

Dumps the database of the `mysql` connection.

```bash
php artisan db:backup [options]
```

| Option | Description |
| --- | --- |
| `--path=` | An existing directory to write the backup to. Defaults to `backup.path`, which is created if missing |
| `--ignore_tables=` | Comma separated list of tables to leave out |
| `--compress=` | `true` or `false`: compress to `.tar.xz` and delete the `.sql` file. Defaults to `backup.compress` |
| `--upload=` | `true` or `false`: upload to Dropbox and Google Drive. Defaults to `backup.upload` |

Examples:

```bash
php artisan db:backup
php artisan db:backup --path=/var/backups --compress=true
php artisan db:backup --ignore_tables=sessions,cache --compress=true --upload=true
```

Files are named after the time of the backup and the database, for example `2026_12_11_02_30_00_123456_shop.sql`.

To back up every night, add this to `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('db:backup --compress=true')->daily();
```

### db:restore

Restores a `.sql` file into the database of the `mysql` connection.

```bash
php artisan db:restore <path>
```

> **Warning:** if the database is not empty, you are asked to confirm, and answering `yes` **drops all its tables and views** before the file is imported. Take a fresh backup first.

Any answer other than `yes` aborts without changing anything. This includes running with `--no-interaction`.

Compressed backups must be extracted first:

```bash
tar -xJf 2026_12_11_02_30_00_123456_shop.sql.tar.xz
php artisan db:restore 2026_12_11_02_30_00_123456_shop.sql
```

## Uploading to Dropbox and Google Drive

`--upload=true` sends the backup to **both** services, so both disks must be configured. Add them to the `disks` array in `config/filesystems.php`:

```php
'dropbox' => [
    'driver' => 'dropbox',
    'token' => env('DROPBOX_TOKEN'),
],

'google' => [
    'driver' => 'google',
    'clientId' => env('GOOGLE_DRIVE_CLIENT_ID'),
    'clientSecret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
    'refreshToken' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
    'folderId' => env('GOOGLE_DRIVE_FOLDER_ID'),
],
```

Then set the values in `.env`:

```dotenv
DROPBOX_TOKEN=

GOOGLE_DRIVE_CLIENT_ID=
GOOGLE_DRIVE_CLIENT_SECRET=
GOOGLE_DRIVE_REFRESH_TOKEN=
GOOGLE_DRIVE_FOLDER_ID=
```

`folderId` is the ID of the destination folder, the last part of its URL in Google Drive. Leave it empty to upload to the root of the drive. [This guide](https://gist.github.com/sergomet/f234cc7a8351352170eb547cccd65011) explains how to obtain the Google credentials.

If an upload fails, the command exits with an error and the local backup file is kept.

## Upgrading from 1.x

1. Upgrade your application to Laravel 13 and PHP 8.3 or later.
2. Run `composer require vizrex/laravel-db-utils:^2.0 --with-all-dependencies`.
3. The default backup directory is now `storage/app/backups`. If you published `config/dbutils.php` with 1.x, it still contains the old default, `/securetv/dbutils/backups/`, so update `backup.path`.
4. `--set_env=false` now works. In 1.x, `.env` was always overwritten.

Command names, arguments, options, configuration keys and disk settings are unchanged. See the [changelog](CHANGELOG.md) for everything else.

## Testing

```bash
composer install
composer test
composer lint
```

Tests that need a MySQL server are skipped unless you point them at one. They create and drop a database and a user, so use a disposable server:

```bash
DBUTILS_TEST_MYSQL_HOST=127.0.0.1 \
DBUTILS_TEST_MYSQL_PORT=3306 \
DBUTILS_TEST_MYSQL_USERNAME=root \
DBUTILS_TEST_MYSQL_PASSWORD=secret \
composer test
```

## License

Released under the [MIT License](LICENSE). Copyright © 2018 Vizrex (Private) Limited.
