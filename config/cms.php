<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Legacy administrator emails
    |--------------------------------------------------------------------------
    |
    | These mailboxes keep administrator access even when the stored role is
    | Author. Leave this empty in production so the role column is the only
    | source of access. Set CMS_LEGACY_SUPER_ADMIN_EMAILS explicitly in local
    | .env when you need the seeded admin@example.com break-glass login.
    |
    */

    'legacy_super_admin_emails' => array_values(array_unique(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('CMS_LEGACY_SUPER_ADMIN_EMAILS', '')),
    )))),

    /*
    |--------------------------------------------------------------------------
    | Block content media maintenance queue
    |--------------------------------------------------------------------------
    |
    | HasBlockContent schedules orphan cleanup and library reference sync on
    | this queue after editorial saves. WordPress imports run maintenance once
    | per post synchronously instead.
    |
    */

    'block_content_media_queue' => env('CMS_BLOCK_CONTENT_MEDIA_QUEUE', 'media'),

];
