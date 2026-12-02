<?php

return [
    // Máy chủ Base OS. `php artisan baseos:connect` tự ghi các biến dưới đây vào .env.
    'api_base' => env('BASEOS_CONNECT_API', 'https://baseos.net/api/connect/v1'),
    // Single-slot BC (migrated into credentials store on first boot). Prefer the JSON store for hubs.
    'connection_id' => env('BASEOS_CONNECTION_ID'),
    'secret' => env('BASEOS_CONNECT_SECRET'),
    'protocol' => env('BASEOS_CONNECT_PROTOCOL', '2.1'),

    /*
    | Multi-connection hub: many BaseOS projects → one Laravel codebase / receiver.
    | Pairing upserts into this JSON file keyed by connection_id (header baseos-connection).
    | Empty path → storage/app/baseos-connect/credentials.json
    */
    'credentials_path' => env('BASEOS_CONNECT_CREDENTIALS_PATH'),

    // Base OS gửi lệnh đăng bài tới {APP_URL}{receiver_path}/commands (đã tắt CSRF, xác thực bằng chữ ký HMAC).
    'receiver_path' => env('BASEOS_CONNECT_RECEIVER_PATH', '/baseos'),
    'routes' => (bool) env('BASEOS_CONNECT_ROUTES', true),

    /*
    | Nơi lưu bài. Mặc định: model Eloquent bên dưới (nếu có), không thì phát event
    | BaseOS\Connect\Events\ContentReceived để bạn tự xử lý.
    | Có thể thay bằng class riêng implements BaseOS\Connect\Contracts\ContentHandler.
    */
    'handler' => env('BASEOS_CONNECT_HANDLER', BaseOS\Connect\Handlers\EloquentContentHandler::class),

    'eloquent' => [
        'model' => env('BASEOS_CONNECT_MODEL'), // vd. App\Models\Post
        'key' => 'baseos_content_id',           // cột lưu mã bài Base OS (tạo nếu chưa có)
        'map' => [
            'title' => 'title',
            'slug' => 'slug',
            'body_html' => 'content',
            'excerpt' => 'excerpt',
            'seo.title' => 'meta_title',
            'seo.description' => 'meta_description',
            'featured_media.url' => 'thumbnail',
        ],
        // Giá trị cố định ghi mọi bài (vd. project_id cho hub) — không ghi đè map/content.
        'constants' => [
            // 'project_id' => 5,
        ],
        // Scope tenant / multi-site (WHERE khi find/resolve + ghi khi upsert).
        'scope' => [
            // 'site_id' => 1,
        ],
        'status' => [
            'column' => 'status',
            'published' => 'published',
            'draft' => 'draft',
        ],
        'published_at' => 'published_at',
        'url' => '/{slug}', // đường dẫn công khai của bài
    ],
];
