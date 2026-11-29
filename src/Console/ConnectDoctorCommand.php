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

        $envIssues = $this->scanEnvFile(base_path('.env'));
        foreach ($envIssues as $issue) {
            $this->error('  '.$issue['message']);
            if (! empty($issue['fix'])) {
                $this->line('  Sửa thành: '.$issue['fix']);
            }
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

        $model = (string) config('baseos-connect.eloquent.model');
        if ($model === '') {
            $this->warn('  Chưa đặt BASEOS_CONNECT_MODEL — bài sẽ chỉ phát event ContentReceived.');
            $this->line('  Ví dụ: BASEOS_CONNECT_MODEL="App\\\\Models\\\\Article"');
        } elseif (! class_exists($model)) {
            $this->error('  BASEOS_CONNECT_MODEL='.$model.' — class không tồn tại.');
            $this->line('  Kiểm tra tên model Eloquent thật trên website.');
        } else {
            $this->line('  Model lưu bài: '.$model);
        }

        return $envIssues === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<array{code: string, message: string, fix: ?string}>
     */
    private function scanEnvFile(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }
        $issues = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (! str_starts_with(ltrim($line), 'BASEOS_CONNECT_MODEL=')) {
                continue;
            }
            $raw = trim(substr($line, strlen('BASEOS_CONNECT_MODEL=')));
            // Unquoted value with backslash → dotenv fatal trước khi Laravel boot.
            if ($raw !== '' && $raw[0] !== '"' && $raw[0] !== "'" && str_contains($raw, '\\')) {
                $issues[] = [
                    'code' => 'config.env_invalid',
                    'message' => 'BASEOS_CONNECT_MODEL chưa được quote — .env có thể làm website HTTP 500.',
                    'fix' => 'BASEOS_CONNECT_MODEL="App\\\\Models\\\\Article"',
                ];
            }
        }

        return $issues;
    }
}
