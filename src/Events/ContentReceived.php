<?php

namespace BaseOS\Connect\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Phát khi Base OS gửi lệnh đăng / đổi trạng thái bài.
 * Listener có thể gán $event->result (snapshot) nếu tự lưu bài.
 */
class ContentReceived
{
    use Dispatchable;

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    /** @param  array<string, mixed>  $data */
    public function __construct(
        public string $type,
        public array $data,
    ) {}
}
