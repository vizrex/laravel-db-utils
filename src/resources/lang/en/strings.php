<?php

return [
    // Shared
    'path_not_found' => "The given path ':target' does not exist.",
    'file_not_readable' => "The file ':target' could not be read.",
    'invalid_option_value' => "Invalid value given for option ':target'. Please provide 'true' or 'false'.",
    'temp_file_failed' => 'Could not create a temporary MySQL option file.',

    // db:backup
    'directory_created' => 'Directory :target has been created.',
    'directory_not_created' => 'Directory :target could not be created.',
    'backing_up_db' => 'Backing up the database...',
    'db_backup_stored_at' => 'Database backup file stored at: :target',
    'db_backup_failed' => 'An error occurred while backing up the database: :reason',
    'compressing_backup_file' => 'Compressing the backup file...',
    'compressed_file_stored_at' => 'Compressed backup file stored at: :target',
    'compression_failed' => 'An error occurred while compressing the backup file: :reason',
    'deleting_original_file' => 'Removing the original backup file...',
    'delete_failed' => 'The file :target could not be deleted.',
    'uploading_to_dropbox' => 'Uploading file to Dropbox...',
    'uploading_to_google_drive' => 'Uploading file to Google Drive...',
    'done_uploading' => 'File uploaded.',
    'upload_failed' => "Upload to the ':disk' disk failed: :reason",
    'write_rejected' => 'The disk rejected the file.',
    'google_auth_failed' => 'Google Drive authentication failed: :reason',

    // db:restore
    'file_is_compressed' => "':target' is compressed. Extract it with 'tar -xJf' and restore the .sql file.",
    'database_not_configured' => 'No database name is configured for the mysql connection.',
    'connecting_to_db' => 'Connecting to database :target...',
    'db_connection_failure' => 'Could not connect to database :target.',
    'confirm_drop_tables' => 'Warning: the database is not empty. Drop all existing tables and views before restoring? (yes/no)',
    'existing_db_tables_dropped' => 'All existing tables and views dropped.',
    'no_tables_dropped_aborted' => 'No tables were dropped, restore aborted.',
    'restoring_db' => 'Restoring database...',
    'db_restored_successfully' => 'Database has been restored successfully.',
    'db_restore_failed' => 'An error occurred while restoring the database: :reason',

    // db:create
    'server_connection_failure' => 'Could not connect to the database server at :target: :reason',
    'creating_db' => 'Creating database :target...',
    'db_created' => 'Database created successfully: :target',
    'db_creation_failed' => 'Could not create database :target: :reason',
    'creating_new_user' => 'Creating new user :target...',
    'user_created' => 'New user created successfully: :target',
    'user_creation_failed' => 'Could not create user :target: :reason',
    'privileges_granted' => 'Privileges on the new database granted to: :target',
    'grant_failed' => 'Could not grant privileges to user :target: :reason',
    'env_backup_failed' => 'Could not back up .env to :target, so it was left unchanged.',
    'env_updated' => '.env updated. The previous version is saved at: :target',
];
