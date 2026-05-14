<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Allowed absolute path prefixes (remote server)
    |--------------------------------------------------------------------------
    |
    | Comma-separated absolute path prefixes on the remote host. Use a single
    | "/" to allow any path the SSH user can access. Narrower examples:
    | /etc/nginx,/opt,/var/www
    |
    */
    'allowed_roots' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'SERVER_REMOTE_FILE_ROOTS',
            '/'
        ))
    ))),

    'max_read_bytes' => max(1024, (int) env('SERVER_REMOTE_FILE_MAX_READ', 524_288)),

    'max_backup_download_bytes' => max(1048576, (int) env('SERVER_REMOTE_FILE_MAX_BACKUP_DOWNLOAD_BYTES', 536_870_912)),

    'max_write_bytes' => max(1024, (int) env('SERVER_REMOTE_FILE_MAX_WRITE', 524_288)),

    /*
    |--------------------------------------------------------------------------
    | Blocked path prefixes (remote)
    |--------------------------------------------------------------------------
    |
    | Comma-separated absolute prefixes hidden from the file browser (e.g.
    | /mnt for host mounts). Still use Terminal for full shell access.
    |
    */
    'blocked_path_prefixes' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'SERVER_REMOTE_FILE_BLOCKED_PREFIXES',
            '/mnt'
        ))
    ))),

];
