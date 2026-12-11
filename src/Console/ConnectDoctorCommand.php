<?php

namespace BaseOS\Connect\Console;

use BaseOS\Connect\Client;
use BaseOS\Connect\Support\CredentialStore;
use BaseOS\Connect\Support\SiteUrl;
use Illuminate\Console\Command;

class ConnectDoctorCommand extends Command
{
    protected $signature = 'baseos:doctor {--connection= : Chỉ kiểm tra một connection_id}';

    protected $aliases = ['connect:doctor'];

    protected $description = 'Kiểm tra kết nối BaseOS Connect (hỗ trợ hub nhiều connection)';

    public function handle(): int
    {
        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);
        $all = $store->all();

        if ($all === []) {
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

        $filter = trim((string) $this->option('connection'));
        if ($filter !== '') {
            if (! isset($all[$filter])) {
                $this->error('Không thấy connection_id='.$filter.' trong credential store.');

                return self::FAILURE;
            }
            $all = [$filter => $all[$filter]];
        }

        $apiBase = (string) config('baseos-connect.api_base');
        $failed = 0;
        $total = $store->count();

        $this->line('  Credential store: '.$store->path().' ('.$total.' connection(s))');

        foreach ($all as $id => $row) {
            // Mỗi website dùng địa chỉ của chính nó. Không dùng APP_URL chung — tránh ghi đè website khác trên Base OS.
            $site = trim((string) ($row['site_url'] ?? ''));
            if ($site === '' && $total === 1) {
                // BC: store một slot từ bản cũ (website duy nhất trên máy).
                $site = rtrim((string) config('app.url'), '/');
            }
            if ($site === '') {
                $failed++;
                $this->error('  ✗ '.$id.' — chưa có site_url (kết nối cũ). Ghép lại: php artisan baseos:connect --site=https://ten-mien-cua-website.com');

                continue;
            }

            $receiver = trim((string) ($row['receiver_url'] ?? '')) ?: SiteUrl::receiverFor($site);
            $secret = (string) ($row['secret'] ?? '');
            $api = (string) ($row['api_base'] ?? $apiBase);
            $this->line('  · '.$id.' → '.$site);
            try {
                $res = (new Client($api !== '' ? $api : $apiBase))->hello($id, $secret, $site, $receiver);
                $this->info('  ✓ '.$id.' — giao thức '.($res['protocol'] ?? '2.1').', trạng thái '.($res['status'] ?? '—'));
            } catch (\Throwable $e) {
                $failed++;
                $this->error('  ✗ '.$id.' — '.$e->getMessage());
            }
        }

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

        if ($envIssues !== [] || $failed > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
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
