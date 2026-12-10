# Changelog

All notable changes to this project are documented in this file. Latest version comes first.

The format is based on [Keep a Changelog](https://keepachangelog.com/) and this project adheres to [Semantic Versioning](https://semver.org/).

## 2.0.0 - 2026-12-11

### Breaking changes
- Requires PHP 8.3 or later and Laravel 13.
- The default backup directory is now `storage/app/backups` (previously `/securetv/dbutils/backups/`).
- Removed the dependencies `vizrex/laraviz`, `jackiedo/dotenv-editor`, `benjamincrozat/laravel-dropbox-driver` and `nao-pon/flysystem-google-drive`. If your application used any of them directly, require it yourself.
- Dropbox now uses `spatie/flysystem-dropbox` and Google Drive uses `masbug/flysystem-google-drive-ext`. Disk configuration keys are unchanged.
- The translation namespace is now `dbutils`.

### Changed
- License changed from proprietary to MIT.
- Configuration no longer needs to be published for the commands to work. It can be published with the `dbutils-config` tag.
- MySQL credentials are passed to `mysql` and `mysqldump` in a temporary file readable only by the current user. A `~/.my.cnf` file is ignored.
- `db:create` talks to the server through PDO and no longer needs the `mysql` client.
- `db:restore` drops views as well as tables before restoring.
- Backups are streamed to Dropbox and Google Drive without being loaded into memory.

### Fixed
- The service provider could not be autoloaded.
- `db:restore` could drop the tables of the default connection while restoring into the `mysql` connection.
- `db:restore` now refuses a missing, non-file or `.tar.xz` path before dropping anything.
- `--set_env=false` was ignored and `.env` was always overwritten.
- `db:create --new_user` failed on MySQL 8.
- Passwords and other values containing spaces, quotes or shell characters broke the commands or could be executed by the shell.
- The database password was visible in the process list.
- `db:backup` and `db:restore` ignored the configured port and Unix socket.
- `db:backup --path` without a trailing slash wrote the file to the wrong place.
- A failed backup left a partial file behind.
- Database users without the `PROCESS` privilege could not take a backup on MySQL 8.
- A failed upload was reported as successful.
- A stray debug message was printed by `db:backup`.

## 1.0.1
- Added 'Host' in db:backup

## 1.0.0
- db:backup
- db:restore
- db:create
- Upload on Google Drive
- Upload on Dropbox
