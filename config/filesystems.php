<?php
$mediaProxyPath = env('MEDIA_PROXY_PATH');
$mediaProxyUrl = $mediaProxyPath
    ? (rtrim((string) env('APP_URL', ''), '/') !== ''
        ? rtrim((string) env('APP_URL', ''), '/') . '/' . trim((string) $mediaProxyPath, '/')
        : '/' . trim((string) $mediaProxyPath, '/'))
    : null;
$supabasePublicUrl = env('AWS_ENDPOINT') && str_contains((string) env('AWS_ENDPOINT'), 'supabase.co')
    ? str_replace('/s3', '/object/public/' . env('AWS_BUCKET'), (string) env('AWS_ENDPOINT'))
    : null;
return [
    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */
    'default' => env('FILESYSTEM_DISK', 'local'),
    'media_proxy_path' => $mediaProxyPath,
    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */
    'disks' => [
        'local' => ['driver' => 'local', 'root' => env('FILESYSTEM_LOCAL_ROOT', storage_path('app/private')), 'serve' => true, 'throw' => false, 'report' => false],
        'private' => env('PRIVATE_DISK_DRIVER', env('FILESYSTEM_DISK', 'local')) === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_PRIVATE_BUCKET') ?: env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ] : ['driver' => 'local', 'root' => env('FILESYSTEM_LOCAL_ROOT', storage_path('app/private')), 'visibility' => 'private', 'throw' => false, 'report' => false],
        's3_private' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_PRIVATE_BUCKET') ?: env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],
        'public' => env('PUBLIC_DISK_DRIVER', env('FILESYSTEM_DISK', 'local')) === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => $mediaProxyUrl ?: (env('AWS_URL') ?: $supabasePublicUrl),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ] : ['driver' => 'local', 'root' => storage_path('app/public'), 'url' => env('APP_URL').'/storage', 'visibility' => 'public', 'throw' => false, 'report' => false],
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => $mediaProxyUrl ?: (env('AWS_URL') ?: $supabasePublicUrl),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],
    ],
    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */
    'links' => [public_path('storage') => storage_path('app/public')],
];
