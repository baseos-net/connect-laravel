# baseos/connect-laravel

<p align="center">
  <strong>BaseOS Connect for Laravel</strong><br/>
  <em>One command. Content approved in BaseOS appears on your site.</em>
</p>

<p align="center">
  <a href="https://baseos.net/connect">Docs</a> ·
  <a href="https://github.com/baseos-net/connect-laravel">GitHub</a> ·
  <a href="https://github.com/baseos-net/connect-spec">Protocol 2.1</a>
</p>

---

### English

Connect a Laravel site to **[BaseOS](https://baseos.net)** so approved articles publish automatically — HMAC-signed commands, no shared passwords in the browser.

#### Quick start

```bash
composer require baseos/connect-laravel
php artisan baseos:connect
```

1. The CLI opens BaseOS (or prints a link).
2. Click **Allow connection**.
3. Credentials are written to `.env` — you never copy a secret.

Point posts at your model:

```dotenv
BASEOS_CONNECT_MODEL="App\Models\Post"
```

Only real table columns are written (`title`, `slug`, `content`, …). Map fields in `config/baseos-connect.php` (`php artisan baseos:install`).

| Command | Purpose |
|---------|---------|
| `baseos:connect` | One-click device flow (`--site=`, `--api=`) |
| `baseos:pair XXXX-XXXX` | Manual pairing fallback |
| `baseos:doctor` | Health check |
| `baseos:install` | Publish config |

**Security:** BaseOS calls `POST {APP_URL}/baseos/commands` (Standard Webhooks HMAC). Sites can only pair to a BaseOS project that owns the same domain.

Custom storage: listen for `BaseOS\Connect\Events\ContentReceived`, or set `BASEOS_CONNECT_HANDLER`.

---

### Tiếng Việt

Kết nối website Laravel với **[BaseOS](https://baseos.net)** — bài duyệt xong tự đăng lên site. Lệnh ký HMAC; không chép khóa qua trình duyệt.

#### Bắt đầu nhanh

```bash
composer require baseos/connect-laravel
php artisan baseos:connect
```

1. Lệnh mở BaseOS (hoặc in link).
2. Bấm **Cho phép kết nối**.
3. Khóa ghi vào `.env` — không cần dán tay.

Chọn model lưu bài:

```dotenv
BASEOS_CONNECT_MODEL="App\Models\Post"
```

Package chỉ ghi cột có thật. Đổi ánh xạ: `php artisan baseos:install`.

| Lệnh | Việc |
|------|------|
| `baseos:connect` | Kết nối một chạm |
| `baseos:pair XXXX-XXXX` | Ghép bằng mã (dự phòng) |
| `baseos:doctor` | Kiểm tra |
| `baseos:install` | Xuất cấu hình |

**Bảo mật:** BaseOS gọi `POST {APP_URL}/baseos/commands` (HMAC). Website chỉ ghép được dự án sở hữu đúng tên miền.

Tự xử lý: event `ContentReceived` hoặc `BASEOS_CONNECT_HANDLER`.

---

### Links

| | |
|--|--|
| Packagist | `baseos/connect-laravel` |
| Source | https://github.com/baseos-net/connect-laravel |
| Org | https://github.com/baseos-net |
| Protocol | https://github.com/baseos-net/connect-spec |
