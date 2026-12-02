<?php

namespace BaseOS\Connect\Handlers;

use BaseOS\Connect\Contracts\ContentHandler;
use BaseOS\Connect\Events\ContentReceived;
use BaseOS\Connect\Exceptions\ReceiverException;
use BaseOS\Connect\Support\EnvWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mặc định: lưu vào model Eloquent theo `baseos-connect.eloquent` (chỉ ghi cột có thật trong bảng).
 * Chưa cấu hình model → phát event ContentReceived; listener gán $event->result.
 *
 * 2.1: find / resolveUrl / rotateSecret + áp options.defaults / constants / field_map / scope.
 */
class EloquentContentHandler implements ContentHandler
{
    public function upsert(array $data): array
    {
        $modelClass = config('baseos-connect.eloquent.model');
        if (! $modelClass) {
            return $this->viaEvent('post.upsert', $data);
        }

        $cfg = (array) config('baseos-connect.eloquent');
        $content = (array) ($data['content'] ?? []);
        $options = (array) ($data['options'] ?? []);
        $published = ($data['state'] ?? 'draft') === 'published';

        /** @var Model $model */
        $model = $this->findModel($modelClass, (string) ($data['remote_id'] ?? ''), (string) ($content['content_id'] ?? ''))
            ?? new $modelClass;
        $columns = $this->columns($model);

        $map = array_merge((array) ($cfg['map'] ?? []), (array) ($options['field_map'] ?? []));
        $attrs = [];
        foreach ($map as $source => $column) {
            $value = Arr::get($content, $source);
            if ($column && $value !== null && in_array($column, $columns, true)) {
                $attrs[$column] = $value;
            }
        }

        // defaults (từ Base OS settings) + constants (cố định trên site) — không ghi đè map đã có giá trị.
        foreach (array_merge(
            (array) ($cfg['constants'] ?? []),
            (array) ($options['defaults'] ?? []),
            Arr::except($options, ['field_map', 'post_type', 'status_map', 'taxonomy_map', 'defaults']),
        ) as $column => $value) {
            if (is_string($column) && $column !== '' && in_array($column, $columns, true) && ! array_key_exists($column, $attrs)) {
                $attrs[$column] = $value;
            }
        }

        // meta bag trong contract 2.1 → cột cùng tên nếu có.
        foreach ((array) ($content['meta'] ?? []) as $column => $value) {
            if (is_string($column) && in_array($column, $columns, true) && ! array_key_exists($column, $attrs)) {
                $attrs[$column] = $value;
            }
        }

        if (! isset($attrs['slug']) && in_array('slug', $columns, true) && ! empty($content['title'])) {
            $attrs['slug'] = Str::slug((string) $content['title']);
        }
        $key = (string) ($cfg['key'] ?? 'baseos_content_id');
        if (in_array($key, $columns, true) && ! empty($content['content_id'])) {
            $attrs[$key] = $content['content_id'];
        }

        $status = (array) ($cfg['status'] ?? []);
        $statusMap = (array) ($options['status_map'] ?? []);
        if (! empty($status['column']) && in_array($status['column'], $columns, true)) {
            $desired = $published ? 'published' : 'draft';
            $attrs[$status['column']] = $statusMap[$desired]
                ?? ($published ? ($status['published'] ?? 'published') : ($status['draft'] ?? 'draft'));
        }
        $publishedAt = $cfg['published_at'] ?? null;
        if ($publishedAt && in_array($publishedAt, $columns, true) && $published && empty($model->{$publishedAt})) {
            $attrs[$publishedAt] = now();
        }

        // Scope tenant (vd. site_id) — luôn áp nếu cấu hình.
        foreach ((array) ($cfg['scope'] ?? []) as $column => $value) {
            if (is_string($column) && in_array($column, $columns, true)) {
                $attrs[$column] = $value;
            }
        }

        $model->forceFill($attrs)->save();

        return $this->snapshot($model, $published ? 'published' : 'draft', $content['content_id'] ?? null);
    }

    public function setState(string $remoteId, string $state): array
    {
        $modelClass = config('baseos-connect.eloquent.model');
        if (! $modelClass) {
            return $this->viaEvent('post.set_state', ['remote_id' => $remoteId, 'state' => $state]);
        }

        $model = $this->findModel($modelClass, $remoteId, '') ?? throw new ReceiverException('post.not_found', 'Bài không tồn tại.');
        if ($state === 'trashed') {
            $model->delete();

            return $this->snapshot($model, 'trashed');
        }

        $status = (array) config('baseos-connect.eloquent.status', []);
        if (! empty($status['column'])) {
            $model->forceFill([$status['column'] => $state === 'published' ? $status['published'] : $status['draft']])->save();
        }

        return $this->snapshot($model, $state === 'published' ? 'published' : 'draft');
    }

    public function fetch(string $remoteId): array
    {
        $modelClass = config('baseos-connect.eloquent.model');
        if (! $modelClass) {
            return $this->viaEvent('post.fetch', ['remote_id' => $remoteId]);
        }

        $model = $this->findModel($modelClass, $remoteId, '') ?? throw new ReceiverException('post.not_found', 'Bài không tồn tại.');
        $status = (array) config('baseos-connect.eloquent.status', []);
        $value = ! empty($status['column']) ? $model->{$status['column']} : null;

        return $this->snapshot($model, $value === ($status['draft'] ?? 'draft') ? 'draft' : 'published');
    }

    /**
     * @param  array<string, mixed>  $data  {idempotency_key?, content_id?, remote_id?}
     * @return array<string, mixed>
     */
    public function find(array $data): array
    {
        $modelClass = config('baseos-connect.eloquent.model');
        if (! $modelClass) {
            return $this->viaEvent('post.find', $data);
        }

        $remoteId = (string) ($data['remote_id'] ?? '');
        $contentId = (string) ($data['content_id'] ?? '');
        $model = $this->findModel($modelClass, $remoteId, $contentId);
        if (! $model) {
            return ['found' => false, 'seen_key' => false];
        }

        $status = (array) config('baseos-connect.eloquent.status', []);
        $value = ! empty($status['column']) ? $model->{$status['column']} : null;
        $snap = $this->snapshot($model, $value === ($status['draft'] ?? 'draft') ? 'draft' : 'published', $contentId ?: null);
        $snap['found'] = true;
        $snap['seen_key'] = $contentId !== '' || $remoteId !== '';

        return $snap;
    }

    /**
     * @param  array<string, mixed>  $data  {url}
     * @return array<string, mixed>
     */
    public function resolveUrl(array $data): array
    {
        $modelClass = config('baseos-connect.eloquent.model');
        if (! $modelClass) {
            return $this->viaEvent('site.resolve_url', $data);
        }

        $url = (string) ($data['url'] ?? '');
        if ($url === '') {
            return ['found' => false];
        }

        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $slug = trim((string) basename(rtrim((string) $path, '/')), '/');
        if ($slug === '') {
            return ['found' => false];
        }

        /** @var Model $probe */
        $probe = new $modelClass;
        $columns = $this->columns($probe);
        if (! in_array('slug', $columns, true)) {
            return ['found' => false];
        }

        $q = $modelClass::query()->where('slug', $slug);
        foreach ((array) config('baseos-connect.eloquent.scope', []) as $column => $value) {
            if (is_string($column) && in_array($column, $columns, true)) {
                $q->where($column, $value);
            }
        }
        $model = $q->first();
        if (! $model) {
            return ['found' => false];
        }

        $status = (array) config('baseos-connect.eloquent.status', []);
        $value = ! empty($status['column']) ? $model->{$status['column']} : null;
        $snap = $this->snapshot($model, $value === ($status['draft'] ?? 'draft') ? 'draft' : 'published');
        $snap['found'] = true;

        return $snap;
    }

    /**
     * @param  array<string, mixed>  $data  {new_secret, valid_from?}
     * @return array<string, mixed>
     */
    public function rotateSecret(array $data): array
    {
        $new = (string) ($data['new_secret'] ?? '');
        if ($new === '' || strlen($new) < 16) {
            throw new ReceiverException('post.invalid', 'new_secret không hợp lệ.');
        }

        $connectionId = trim((string) ($data['_connection_id']
            ?? request()->attributes->get(\BaseOS\Connect\Support\CredentialStore::ATTR_CONNECTION_ID, '')
            ?? config('baseos-connect.connection_id', '')));

        /** @var \BaseOS\Connect\Support\CredentialStore $store */
        $store = app(\BaseOS\Connect\Support\CredentialStore::class);

        if ($connectionId !== '') {
            $store->put(
                $connectionId,
                $new,
                (string) config('baseos-connect.protocol', '2.1'),
                (string) config('baseos-connect.api_base', '') ?: null,
            );
        }

        // Single-slot .env: only rewrite when hub has one connection (multi-cred lives in JSON store).
        if ($store->count() <= 1) {
            EnvWriter::put(base_path('.env'), ['BASEOS_CONNECT_SECRET' => $new]);
        }

        config(['baseos-connect.secret' => $new]);

        return ['ok' => true, 'rotated' => true];
    }

    /** @param  array<string, mixed>  $data */
    protected function viaEvent(string $type, array $data): array
    {
        $event = new ContentReceived($type, $data);
        event($event);

        if (! is_array($event->result)) {
            throw new ReceiverException(
                'receiver.not_configured',
                'Website chưa chọn nơi lưu bài: đặt BASEOS_CONNECT_MODEL trong .env hoặc lắng nghe event ContentReceived.',
            );
        }

        return $event->result;
    }

    protected function findModel(string $modelClass, string $remoteId, string $contentId): ?Model
    {
        /** @var Model $probe */
        $probe = new $modelClass;
        $columns = $this->columns($probe);
        $q = $modelClass::query();

        foreach ((array) config('baseos-connect.eloquent.scope', []) as $column => $value) {
            if (is_string($column) && in_array($column, $columns, true)) {
                $q->where($column, $value);
            }
        }

        if ($remoteId !== '') {
            $found = (clone $q)->where($probe->getKeyName(), $remoteId)->first();
            if ($found) {
                return $found;
            }
        }
        $key = (string) config('baseos-connect.eloquent.key', 'baseos_content_id');
        if ($contentId !== '' && in_array($key, $columns, true)) {
            return (clone $q)->where($key, $contentId)->first();
        }

        return null;
    }

    /** @return list<string> */
    protected function columns(Model $model): array
    {
        static $cache = [];

        return $cache[$model->getTable()] ??= Schema::connection($model->getConnectionName())->getColumnListing($model->getTable());
    }

    /** @return array<string, mixed> */
    protected function snapshot(Model $model, string $status, ?string $contentId = null): array
    {
        $pattern = (string) config('baseos-connect.eloquent.url', '/{slug}');
        $path = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($model->{$m[1]} ?? $model->getKey()), $pattern);
        $columns = $this->columns($model);
        $map = (array) config('baseos-connect.eloquent.map', []);
        $titleCol = (string) ($map['title'] ?? 'title');
        $bodyCol = (string) ($map['body_html'] ?? 'content');
        $thumbCol = (string) ($map['featured_media.url'] ?? 'thumbnail');

        $hasTitle = in_array($titleCol, $columns, true) && filled($model->{$titleCol} ?? null);
        $hasBody = in_array($bodyCol, $columns, true) && filled($model->{$bodyCol} ?? null);
        $hasFeatured = in_array($thumbCol, $columns, true) && filled($model->{$thumbCol} ?? null);
        $warnings = [];
        if (! $hasTitle && ! in_array($titleCol, $columns, true)) {
            $warnings[] = "Cột title «{$titleCol}» không tồn tại trên bảng — kiểm tra field_map / eloquent.map.";
        }
        if (! $hasBody && ! in_array($bodyCol, $columns, true)) {
            $warnings[] = "Cột body «{$bodyCol}» không tồn tại trên bảng — nội dung có thể trống. Dùng custom handler hoặc field_map đúng.";
        }

        return [
            'remote_id' => (string) $model->getKey(),
            'url' => url((string) $path),
            'status' => $status,
            'content_id' => $contentId,
            'modified_at' => optional($model->updated_at ?? null)->toIso8601String(),
            'found' => true,
            'apply' => [
                'storage_profile' => 'flat_eloquent',
                'has_title' => $hasTitle,
                'has_body' => $hasBody,
                'has_featured' => $hasFeatured,
                'warnings' => $warnings,
            ],
        ];
    }
}
