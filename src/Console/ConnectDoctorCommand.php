<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use Illuminate\Console\Command;

class ConnectDoctorCommand extends Command
{
    protected $signature = 'baseos:doctor';

    protected $aliases = ['connect:doctor'];

    protected $description = 'Kiểm tra kết nối BaseOS Connect';

    public function handle(): int
    {
        $id = (string) config('baseos-connect.connection_id');
        $secret = (string) config('baseos-connect.secret');

        if ($id === '' || $secret === '') {
            $this->error('Chưa kết nối. Chạy: php artisan baseos:connect');

            return self::FAILURE;
        }

        $site = rtrim((string) config('app.url'), '/');
        $receiver = $site.'/'.ltrim((string) config('baseos-connect.receiver_path', '/baseos'), '/');

        try {
            $res = (new Client((string) config('baseos-connect.api_base')))->hello($id, $secret, $site, $receiver);
        } catch (\Throwable $e) {
            $this->error('Base OS từ chối: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('✓ Kết nối hoạt động (giao thức '.($res['protocol'] ?? '2.1').', trạng thái '.($res['status'] ?? '—').').');
        $this->line('  Địa chỉ nhận lệnh: '.$receiver.'/commands');
        if (! config('baseos-connect.eloquent.model')) {
            $this->warn('  Chưa đặt BASEOS_CONNECT_MODEL — bài sẽ chỉ phát event ContentReceived.');
        }

        return self::SUCCESS;
    }
}
