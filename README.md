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

#### Requirements

- PHP **8.2+**
- Laravel **11 / 12 / 13**
- Composer **2.2+** (`composer --version`) — Laravel 13 needs `composer-runtime-api ^2.2`. Composer 2.0.x fails with that error; upgrade first: `sudo composer self-update --2`

#### Quick start

```bash
composer require baseos/connect-laravel
php artisan baseos:connect
```

1. The CLI opens BaseOS (or prints a link).
2. Click **Allow connection**.
3. Credentials are written to `.env` — you never copy a secret.

Point posts at your model (**always quote** — unquoted `\` breaks dotenv and the whole site returns HTTP 500):

```dotenv
BASEOS_CONNECT_MODEL="App\\Models\\Post"
```

`GET /baseos/health` and `site.health` may include `warnings[]` (`config.not_paired`, `config.model_missing`) so BaseOS can show a fix instead of a generic error. `EnvWriter` quotes values with `\`.

Only real table columns are written (`title`, `slug`, `content`, …). Map fields in `config/baseos-connect.php` (`php artisan baseos:install`).

| Command | Purpose |
|---------|---------|
| `baseos:connect` | One-click device flow (`--site=`, `--api=`) |
| `baseos:pair XXXX-XXXX` | Manual pairing fallback |
| `baseos:doctor` | Health check (all connections; `--connection=`) |
| `baseos:connections` | List / remove stored credentials |
| `baseos:install` | Publish config |

#### Multi-brand hub (one Laravel, many domains)

From **1.1.0**, pairing **upserts** into `storage/app/baseos-connect/credentials.json` keyed by `connection_id`. Each BaseOS project keeps its own connection; re-pairing brand B does **not** wipe brand A. Inbound `POST /baseos/commands` resolves the secret via header `baseos-connection`.

From **1.2.0**, `site.schema` returns suggested `field_map` / storage profile (read-only). Upsert snapshots may include `apply: { has_title, has_body, has_featured, warnings }` so BaseOS can soft-warn empty publishes.

```bash
php artisan baseos:connect --site=https://brand-a.com
php artisan baseos:connect --site=https://brand-b.com
php artisan baseos:connections
php artisan baseos:doctor
```

Set `settings.defaults.project_id` on each BaseOS connection so publishes land in the right tenant row. Use BaseOS **Cấu hình đăng bài → Ánh xạ trường** (or custom `ContentHandler`) so title/body/media land in real CMS columns — not only `project_id`.

**Security:** BaseOS calls `POST {APP_URL}/baseos/commands` (Standard Webhooks HMAC). Sites can only pair to a BaseOS project that owns the same domain.

Custom storage: listen for `BaseOS\Connect\Events\ContentReceived`, or set `BASEOS_CONNECT_HANDLER`.

---

### Tiếng Việt

Kết nối website Laravel với **[BaseOS](https://baseos.net)** — bài duyệt xong tự đăng lên site. Lệnh ký HMAC; không chép khóa qua trình duyệt.

#### Yêu cầu

- PHP **8.2+**
- Laravel **11 / 12 / 13**
- Composer **2.2+** (`composer --version`) — Laravel 13 cần `composer-runtime-api ^2.2`. Composer 2.0.x sẽ báo lỗi đó; nâng trước: `sudo composer self-update --2`

#### Bắt đầu nhanh

```bash
composer require baseos/connect-laravel
php artisan baseos:connect
```

1. Lệnh mở BaseOS (hoặc in link).
2. Bấm **Cho phép kết nối**.
3. Khóa ghi vào `.env` — không cần dán tay.

Chọn model lưu bài (**bắt buộc quote** — thiếu ngoặc kép làm site HTTP 500):

```dotenv
BASEOS_CONNECT_MODEL="App\\Models\\Post"
```

`/baseos/health` có thể trả `warnings[]` để BaseOS hiện cách sửa. Package chỉ ghi cột có thật. Đổi ánh xạ: `php artisan baseos:install`.

| Lệnh | Việc |
|------|------|
| `baseos:connect` | Kết nối một chạm |
| `baseos:pair XXXX-XXXX` | Ghép bằng mã (dự phòng) |
| `baseos:doctor` | Kiểm tra (mọi connection; `--connection=`) |
| `baseos:connections` | Liệt kê / gỡ credential |
| `baseos:install` | Xuất cấu hình |

#### Hub đa brand (một Laravel, nhiều domain)

Từ **1.1.0**, mỗi lần `baseos:connect` **thêm/cập nhật** credential trong `storage/app/baseos-connect/credentials.json` theo `connection_id` — không ghi đè brand khác. Kiểm tra: `php artisan baseos:connections` · `baseos:doctor`. Trên BaseOS đặt `defaults.project_id` per connection để bài vào đúng tenant.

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
