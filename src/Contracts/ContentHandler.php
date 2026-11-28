<?php

namespace BaseOS\Connect\Contracts;

/**
 * Nơi website lưu bài Base OS gửi xuống.
 *
 * Mỗi hàm trả snapshot: remote_id, url, status (published|draft|trashed), content_id?, modified_at?.
 * Ném \BaseOS\Connect\Exceptions\ReceiverException để báo lỗi có mã cho Base OS.
 *
 * Phương thức find / resolveUrl / rotateSecret là 2.1 — implement optional (ReceiverController
 * kiểm method_exists). EloquentContentHandler có đủ.
 */
interface ContentHandler
{
    /**
     * @param  array<string, mixed>  $data  {remote_id?, state, content, fields_mask?, options?}
     * @return array<string, mixed>
     */
    public function upsert(array $data): array;

    /** @return array<string, mixed> */
    public function setState(string $remoteId, string $state): array;

    /** @return array<string, mixed> */
    public function fetch(string $remoteId): array;
}
