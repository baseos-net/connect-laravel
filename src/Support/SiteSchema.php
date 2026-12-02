<?php

namespace BaseOS\Connect\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only CMS field discovery for BaseOS Connect settings UI / AI suggest (approve-only).
 * Never exposes secrets or full DB dumps — only configured model columns + declared maps.
 */
final class SiteSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function describe(): array
    {
        $modelClass = (string) config('baseos-connect.eloquent.model', '');
        $map = (array) config('baseos-connect.eloquent.map', []);
        $handler = (string) config('baseos-connect.handler', '');
        $customHandler = $handler !== '' && ! str_contains($handler, 'EloquentContentHandler');

        $columns = [];
        $fillable = [];
        if ($modelClass !== '' && class_exists($modelClass)) {
            /** @var Model $probe */
            $probe = new $modelClass;
            try {
                $columns = Schema::connection($probe->getConnectionName())->getColumnListing($probe->getTable());
            } catch (\Throwable) {
                $columns = [];
            }
            $fillable = method_exists($probe, 'getFillable') ? $probe->getFillable() : [];
        }

        $writable = [];
        foreach ($map as $contractField => $column) {
            if (! is_string($contractField) || ! is_string($column) || $column === '') {
                continue;
            }
            $writable[] = [
                'contract_field' => $contractField,
                'column' => $column,
                'column_exists' => in_array($column, $columns, true),
            ];
        }

        $suggestedFieldMap = [];
        foreach ($map as $from => $to) {
            if (is_string($from) && is_string($to) && $to !== '') {
                $suggestedFieldMap[$from] = $to;
            }
        }

        return [
            'flavor' => 'laravel',
            'receiver_version' => \BaseOS\Connect\Client::VERSION,
            'storage_profile' => $customHandler ? 'custom_handler' : 'flat_eloquent',
            'requires_tenant_default' => false,
            'handler' => $handler !== '' ? class_basename($handler) : null,
            'model' => $modelClass !== '' ? $modelClass : null,
            'table_columns' => array_values(array_slice($columns, 0, 80)),
            'fillable' => array_values(array_slice($fillable, 0, 80)),
            'contract_writable' => $writable,
            'suggested_field_map' => $suggestedFieldMap,
            'suggested_defaults' => array_filter([
                'source' => 'baseos',
            ]),
            'url_pattern' => (string) config('baseos-connect.eloquent.url', '/{slug}'),
            'notes' => $customHandler
                ? ['Website dùng ContentHandler tùy chỉnh — field_map phẳng có thể không đủ cho translations/SEO/media.']
                : ['Profile flat Eloquent: map contract → cột bảng model. Graph đa bảng cần custom handler.'],
        ];
    }
}
