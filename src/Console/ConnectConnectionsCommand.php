<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Support\CredentialStore;
use Illuminate\Console\Command;

class ConnectConnectionsCommand extends Command
{
    protected $signature = 'baseos:connections
        {action=list : list|remove}
        {id? : connection_id khi action=remove}';

    protected $description = 'Liệt kê / gỡ credential BaseOS Connect trên hub (che secret)';

    public function handle(): int
    {
        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);
        $action = strtolower((string) $this->argument('action'));

        return match ($action) {
            'list' => $this->listConnections($store),
            'remove' => $this->removeConnection($store),
            default => $this->invalidAction($action),
        };
    }

    private function listConnections(CredentialStore $store): int
    {
        $all = $store->all();
        $this->line('Store: '.$store->path());
        if ($all === []) {
            $this->warn('Chưa có connection. Chạy: php artisan baseos:connect');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($all as $id => $row) {
            $secret = (string) ($row['secret'] ?? '');
            $rows[] = [
                $id,
                (string) ($row['site_url'] ?? '— (ghép lại với --site)'),
                $secret !== '' ? substr($secret, 0, 4).'…'.substr($secret, -4) : '(empty)',
                (string) ($row['protocol'] ?? '—'),
                (string) ($row['updated_at'] ?? '—'),
            ];
        }
        $this->table(['connection_id', 'site_url', 'secret', 'protocol', 'updated_at'], $rows);

        return self::SUCCESS;
    }

    private function removeConnection(CredentialStore $store): int
    {
        $id = trim((string) ($this->argument('id') ?? ''));
        if ($id === '') {
            $this->error('Thiếu connection_id. Ví dụ: php artisan baseos:connections remove <uuid>');

            return self::FAILURE;
        }
        if (! $store->remove($id)) {
            $this->error('Không thấy connection_id='.$id);

            return self::FAILURE;
        }
        $this->info('Đã gỡ '.$id.'. Còn lại: '.$store->count());

        return self::SUCCESS;
    }

    private function invalidAction(string $action): int
    {
        $this->error('Action không hợp lệ: '.$action.' (dùng list|remove)');

        return self::FAILURE;
    }
}
