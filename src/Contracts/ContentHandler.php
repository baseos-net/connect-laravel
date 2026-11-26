<?php

namespace BaseOS\Connect\Contracts;

/**
 * Nơi website lưu bài Base OS gửi xuống.
 *
 * Mỗi hàm trả snapshot: remote_id, url, status (published|draft|trashed), content_id?, modified_at?.
 * Ném \BaseOS\Connect\Exceptions\ReceiverException để báo lỗi có mã cho Base OS.
 */
interface ContentHandler
{
    /**
     * @param  array<string, mixed>  $data  {remote_id?, state, content: {content_id, title, slug, body_html, excerpt, seo, taxonomy, featured_media, revision, content_hash}}
     * @return array<string, mixed>
     */
    public function upsert(array $data): array;

    /** @return array<string, mixed> */
    public function setState(string $remoteId, string $state): array;

    /** @return array<string, mixed> */
    public function fetch(string $remoteId): array;
}
