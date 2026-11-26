<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use BaseOS\Connect\Support\EnvWriter;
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

        $values = [
            'BASEOS_CONNECT_API' => $client->api(),
            'BASEOS_CONNECTION_ID' => (string) ($data['connection_id'] ?? ''),
            'BASEOS_CONNECT_SECRET' => (string) ($data['secret'] ?? ''),
            'BASEOS_CONNECT_PROTOCOL' => (string) ($data['protocol'] ?? '2.1'),
        ];
        if (EnvWriter::put(base_path('.env'), $values)) {
            $this->info('✓ Đã kết nối và ghi cấu hình vào .env.');
        } else {
            $this->info('✓ Đã kết nối. Thêm vào .env:');
            foreach ($values as $k => $v) {
                $this->line("{$k}={$v}");
            }
        }

        return self::SUCCESS;
    }
}
