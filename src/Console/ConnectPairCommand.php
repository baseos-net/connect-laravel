<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use BaseOS\Connect\Support\CredentialStore;
use BaseOS\Connect\Console\Concerns\ResolvesConnectSite;
use BaseOS\Connect\Support\SiteUrl;
use Illuminate\Console\Command;

/**
 * Dự phòng: ghép bằng mã 8 ký tự tạo trên Base OS (hub: luôn kèm --site).
 */
class ConnectPairCommand extends Command
{
    use ResolvesConnectSite;

    protected $signature = 'baseos:pair {code : Mã ghép XXXX-XXXX} {--site=} {--api=}';

    protected $aliases = ['connect:pair'];

    protected $description = 'Kết nối bằng mã ghép (khi không mở được trình duyệt)';

    public function handle(): int
    {
        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);

        $site = $this->resolveConnectSite($store);
        if ($site === null) {
            return self::FAILURE;
        }
        $receiver = SiteUrl::receiverFor($site);
        $client = new Client((string) ($this->option('api') ?: config('baseos-connect.api_base')));

        try {
            $data = $client->pair((string) $this->argument('code'), $site, $receiver);
        } catch (\Throwable $e) {
            $this->error('Không kết nối được: '.$e->getMessage());

            return self::FAILURE;
        }

        $connectionId = (string) ($data['connection_id'] ?? '');
        $secret = (string) ($data['secret'] ?? '');

        $store->upsertFromPair([
            'connection_id' => $connectionId,
            'secret' => $secret,
            'protocol' => (string) ($data['protocol'] ?? '2.1'),
            'api_base' => $client->api(),
            'site_url' => $site,
            'receiver_url' => $receiver,
        ], writeEnv: true);

        $this->info('✓ Đã kết nối website '.$site.' (connection_id='.$connectionId.'). Tổng: '.$store->count().' connection(s).');

        try {
            $client->hello($connectionId, $secret, $site, $receiver);
        } catch (\Throwable $e) {
            $this->warn('  Base OS chưa gọi được website ('.$e->getMessage().') — kiểm tra lại bằng php artisan baseos:doctor.');
        }

        return self::SUCCESS;
    }

}
