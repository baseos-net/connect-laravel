<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use BaseOS\Connect\Support\CredentialStore;
use Illuminate\Console\Command;

/**
 * Dự phòng: ghép bằng mã 8 ký tự tạo trên Base OS.
 */
class ConnectPairCommand extends Command
{
    protected $signature = 'baseos:pair {code : Mã ghép XXXX-XXXX} {--site=} {--api=}';

    protected $aliases = ['connect:pair'];

    protected $description = 'Kết nối bằng mã ghép (khi không mở được trình duyệt)';

    public function handle(): int
    {
        $site = rtrim((string) ($this->option('site') ?: config('app.url')), '/');
        $receiver = $site.'/'.ltrim((string) config('baseos-connect.receiver_path', '/baseos'), '/');
        $client = new Client((string) ($this->option('api') ?: config('baseos-connect.api_base')));

        try {
            $data = $client->pair((string) $this->argument('code'), $site, $receiver);
        } catch (\Throwable $e) {
            $this->error('Không kết nối được: '.$e->getMessage());

            return self::FAILURE;
        }

        $connectionId = (string) ($data['connection_id'] ?? '');
        $secret = (string) ($data['secret'] ?? '');

        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);
        $store->upsertFromPair([
            'connection_id' => $connectionId,
            'secret' => $secret,
            'protocol' => (string) ($data['protocol'] ?? '2.1'),
            'api_base' => $client->api(),
        ], writeEnv: true);

        $this->info('✓ Đã kết nối và lưu credential (connection_id='.$connectionId.'). Tổng: '.$store->count().' connection(s).');

        return self::SUCCESS;
    }
}
