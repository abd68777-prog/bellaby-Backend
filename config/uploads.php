<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upload Storage
    |--------------------------------------------------------------------------
    |
    | The disks of config/filesystems.php that keep uploaded files. Private
    | files are read through a signed link; the images of the public website
    | have a permanent one. For S3 or a compatible service (Cloudflare R2,
    | MinIO, ...) set them to "s3" and "s3_public".
    |
    */

    'private_disk' => env('UPLOADS_DISK', 'local'),

    'public_disk' => env('UPLOADS_PUBLIC_DISK', 'public'),

    'signed_url_minutes' => 15,

];
