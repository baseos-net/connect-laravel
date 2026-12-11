<?php

namespace BaseOS\Connect\Console\Concerns;

use BaseOS\Connect\Support\CredentialStore;
use BaseOS\Connect\Support\SiteUrl;

/**
 * Xác định website sẽ ghép cho baseos:connect / baseos:pair (1.3.0).
 *
 * Hub đã có website khác → bắt buộc --site (không mặc định APP_URL: nhiều brand thường dùng chung
 * APP_URL, và Base OS sẽ thay thế kết nối cũ nếu hai brand trùng scope).
 */
trait ResolvesConnectSite
{
    private function resolveConnectSite(CredentialStore $store): ?string
    {
        $given = trim((string) $this->option('site'));
        if ($given !== '') {
            $site = SiteUrl::normalize($given);
            if ($site === null) {
                $this->error('--site không hợp lệ: '.$given.'. Ví dụ: --site=https://ten-mien-cua-ban.com');

                return null;
            }

            return $site;
        }

        if ($store->hasAny()) {
            $this->error('Máy này đã ghép '.$store->count().' website. Thiếu --site nên không biết ghép website nào.');
            $this->line('  Chạy lại kèm địa chỉ website cần ghép, ví dụ:');
            $this->line('  php artisan '.$this->getName().' --site=https://ten-mien-cua-website.com');

            return null;
        }

        $app = SiteUrl::normalize((string) config('app.url'));
        if ($app === null) {
            $this->error('APP_URL trống. Dùng --site=https://ten-mien-cua-ban.com');

            return null;
        }
        if (str_contains($app, 'localhost')) {
            $this->warn('APP_URL đang là '.$app.'. Dùng --site=https://ten-mien-cua-ban.com nếu website đã có tên miền.');
        }

        return $app;
    }
}
