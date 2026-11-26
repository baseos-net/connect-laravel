<?php

namespace BaseOS\Connect\Handlers;

use BaseOS\Connect\Contracts\ContentHandler;
use BaseOS\Connect\Events\ContentReceived;
use BaseOS\Connect\Exceptions\ReceiverException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mặc định: lưu vào model Eloquent theo `baseos-connect.eloquent` (chỉ ghi cột có thật trong bảng).
 * Chưa cấu hình model → phát event ContentReceived; listener gán $event->result.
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
        $published = ($data['state'] ?? 'draft') === 'published';

        /** @var Model $model */
        $model = $this->find($modelClass, (string) ($data['remote_id'] ?? ''), (string) ($content['content_id'] ?? ''))
            ?? new $modelClass;
        $columns = $this->columns($model);

        $attrs = [];
        foreach ((array) $cfg['map'] as $source => $column) {
            $value = Arr::get($content, $source);
            if ($column && $value !== null && in_array($column, $columns, true)) {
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
        if (! empty($status['column']) && in_array($status['column'], $columns, true)) {
            $attrs[$status['column']] = $published ? ($status['published'] ?? 'published') : ($status['draft'] ?? 'draft');
        }
        $publishedAt = $cfg['published_at'] ?? null;
        if ($publishedAt && in_array($publishedAt, $columns, true) && $published && empty($model->{$publishedAt})) {
            $attrs[$publishedAt] = now();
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

        $model = $this->find($modelClass, $remoteId, '') ?? throw new ReceiverException('post.not_found', 'Bài không tồn tại.');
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

        $model = $this->find($modelClass, $remoteId, '') ?? throw new ReceiverException('post.not_found', 'Bài không tồn tại.');
        $status = (array) config('baseos-connect.eloquent.status', []);
        $value = ! empty($status['column']) ? $model->{$status['column']} : null;

        return $this->snapshot($model, $value === ($status['draft'] ?? 'draft') ? 'draft' : 'published');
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

    protected function find(string $modelClass, string $remoteId, string $contentId): ?Model
    {
        /** @var Model $probe */
        $probe = new $modelClass;
        if ($remoteId !== '') {
            $found = $modelClass::query()->find($remoteId);
            if ($found) {
                return $found;
            }
        }
        $key = (string) config('baseos-connect.eloquent.key', 'baseos_content_id');
        if ($contentId !== '' && in_array($key, $this->columns($probe), true)) {
            return $modelClass::query()->where($key, $contentId)->first();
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

        return [
            'remote_id' => (string) $model->getKey(),
            'url' => url((string) $path),
            'status' => $status,
            'content_id' => $contentId,
            'modified_at' => optional($model->updated_at ?? null)->toIso8601String(),
            'found' => true,
        ];
    }
}
