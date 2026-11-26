<?php

namespace BaseOS\Connect\Console;

use Illuminate\Console\Command;

class ConnectInstallCommand extends Command
{
    protected $signature = 'baseos:install';

    protected $aliases = ['connect:install'];

    protected $description = 'Xuất file cấu hình BaseOS Connect (tùy chọn — mặc định đã chạy được)';

    public function handle(): int
    {
        $this->call('vendor:publish', [
            '--provider' => 'BaseOS\\Connect\\ConnectServiceProvider',
            '--tag' => 'baseos-connect-config',
        ]);
        $this->info('Đã tạo config/baseos-connect.php. Tiếp theo: php artisan baseos:connect');

        return self::SUCCESS;
    }
}
