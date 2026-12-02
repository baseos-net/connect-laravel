<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use BaseOS\Connect\Support\CredentialStore;
use Illuminate\Console\Command;

/**
 * php artisan baseos:connect — mở link, bấm «Cho phép» trên Base OS, xong.
 */
class ConnectCommand extends Command
{
    protected $signature = 'baseos:connect
        {--site= : Địa chỉ website (mặc định APP_URL)}
        {--api= : Máy chủ Base OS (mặc định BASEOS_CONNECT_API)}
        {--no-browser : Không tự mở trình duyệt}
        {--print : Chỉ in biến môi trường, không ghi .env}';

    protected $description = 'Kết nối website Laravel với Base OS (một lần bấm «Cho phép»)';

    public function handle(): int
    {
        $site = rtrim((string) ($this->option('site') ?: config('app.url')), '/');
        if ($site === '' || str_contains($site, 'localhost') && ! $this->option('site')) {
            $this->warn('APP_URL đang là '.($site ?: '(trống)').'. Dùng --site=https://ten-mien-cua-ban.com nếu website đã có tên miền.');
        }
        $receiver = $site.'/'.ltrim((string) config('baseos-connect.receiver_path', '/baseos'), '/');
        $client = new Client((string) ($this->option('api') ?: config('baseos-connect.api_base')));

        try {
            $device = $client->deviceCode($site, $receiver);
        } catch (\Throwable $e) {
            $this->error('Không bắt đầu được: '.$e->getMessage());

            return self::FAILURE;
        }

        $link = (string) $device['verification_uri_complete'];
        $this->newLine();
        $this->line('  <fg=green;options=bold>BaseOS Connect</>');
        $this->line('  Mở liên kết sau và bấm <options=bold>Cho phép kết nối</>:');
        $this->newLine();
        $this->line('  <href='.$link.'>'.$link.'</>');
        $this->newLine();
        $this->line('  Mã xác nhận: <options=bold>'.$device['user_code'].'</>');
        $this->newLine();

        if (! $this->option('no-browser')) {
            $this->openBrowser($link);
        }

        $deadline = time() + (int) ($device['expires_in'] ?? 900);
        $interval = max(2, (int) ($device['interval'] ?? 3));
        $this->output->write('  Đang chờ bạn cho phép');

        while (time() < $deadline) {
            sleep($interval);
            $result = $client->deviceToken((string) $device['device_code'], $receiver);

            if ($result['state'] === 'approved') {
                $this->newLine(2);

                return $this->finish($client, $result['credentials'] ?? [], $site, $receiver);
            }
            if ($result['state'] === 'slow_down') {
                $interval += 2;

                continue;
            }
            if ($result['state'] !== 'authorization_pending') {
                $this->newLine();
                $this->error($result['message'] ?? 'Kết nối không thành công.');

                return self::FAILURE;
            }
            $this->output->write('.');
        }

        $this->newLine();
        $this->error('Hết thời gian chờ. Chạy lại: php artisan baseos:connect');

        return self::FAILURE;
    }

    /** @param  array<string, mixed>  $cred */
    private function finish(Client $client, array $cred, string $site, string $receiver): int
    {
        $connectionId = (string) ($cred['connection_id'] ?? '');
        $secret = (string) ($cred['secret'] ?? '');
        $api = (string) ($cred['api_url'] ?? $client->api());
        $protocol = (string) ($cred['protocol'] ?? '2.1');
        $project = (string) data_get($cred, 'project.name', '');

        if ($this->option('print')) {
            $this->info('  ✓ Đã kết nối'.($project !== '' ? ' với dự án «'.$project.'»' : '').'.');
            $this->line('  Thêm / cập nhật (khóa bí mật chỉ hiện một lần):');
            $this->line('  BASEOS_CONNECT_API='.$api);
            $this->line('  BASEOS_CONNECTION_ID='.$connectionId);
            $this->line('  BASEOS_CONNECT_SECRET='.$secret);
            $this->line('  BASEOS_CONNECT_PROTOCOL='.$protocol);
            $this->line('  (Hub đa brand: chạy không --print để upsert vào credentials store.)');

            return self::SUCCESS;
        }

        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);
        $store->upsertFromPair([
            'connection_id' => $connectionId,
            'secret' => $secret,
            'protocol' => $protocol,
            'api_base' => $api,
        ], writeEnv: true);

        $this->info('  ✓ Đã kết nối'.($project !== '' ? ' với dự án «'.$project.'»' : '').'.');
        $this->line('  Đã lưu credential (connection_id='.$connectionId.'). Tổng: '.$store->count().' connection(s).');
        if (app()->configurationIsCached()) {
            $this->call('config:clear');
        }

        try {
            (new Client($api))->hello($connectionId, $secret, $site, $receiver);
        } catch (\Throwable $e) {
            $this->warn('  Base OS chưa gọi được website ('.$e->getMessage().') — kiểm tra lại sau bằng php artisan baseos:doctor.');
        }

        if (! config('baseos-connect.eloquent.model') && config('baseos-connect.handler') === \BaseOS\Connect\Handlers\EloquentContentHandler::class) {
            $this->newLine();
            $this->line('  Bước cuối: chọn nơi lưu bài — thêm vào .env, ví dụ:');
            $this->line('  BASEOS_CONNECT_MODEL="App\\Models\\Post"');
        }

        return self::SUCCESS;
    }

    private function openBrowser(string $url): void
    {
        if (! $this->input->isInteractive()) {
            return;
        }
        $cmd = match (PHP_OS_FAMILY) {
            'Darwin' => 'open',
            'Windows' => 'start ""',
            default => 'xdg-open',
        };
        if (PHP_OS_FAMILY === 'Linux' && ! getenv('DISPLAY') && ! getenv('WAYLAND_DISPLAY')) {
            return;
        }
        @exec($cmd.' '.escapeshellarg($url).' > /dev/null 2>&1 &');
    }
}
