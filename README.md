# baseos/connect-laravel

Kết nối website Laravel với **Base OS** — bài duyệt xong tự đăng lên website.

## Hai bước

```bash
composer require baseos/connect-laravel
php artisan baseos:connect
```

Lệnh in một liên kết (và tự mở trình duyệt nếu có). Bấm **Cho phép kết nối** trên Base OS —
lệnh tự nhận khóa, ghi vào `.env` và báo Base OS. Không cần chép mã hay khóa.

Chọn nơi lưu bài (một dòng `.env`):

```dotenv
BASEOS_CONNECT_MODEL="App\Models\Post"
```

Package chỉ ghi các cột có thật trong bảng (`title`, `slug`, `content`, `excerpt`, `meta_title`,
`meta_description`, `thumbnail`, `status`, `published_at`, `baseos_content_id`). Đổi ánh xạ:
`php artisan baseos:install` → `config/baseos-connect.php`.

Tự xử lý thay vì Eloquent: lắng nghe `BaseOS\Connect\Events\ContentReceived` và gán `$event->result`,
hoặc đặt `BASEOS_CONNECT_HANDLER` là class implements `BaseOS\Connect\Contracts\ContentHandler`.

## Lệnh

| Lệnh | Việc |
|------|------|
| `baseos:connect` | Kết nối một lần bấm (device flow) — `--site=` nếu APP_URL chưa đúng, `--api=` cho máy chủ khác |
| `baseos:pair XXXX-XXXX` | Dự phòng: ghép bằng mã tạo trên Base OS |
| `baseos:doctor` | Kiểm tra kết nối |
| `baseos:install` | Xuất file cấu hình (tùy chọn) |

## Bảo mật

- Base OS gọi `POST {APP_URL}/baseos/commands`, ký Standard Webhooks HMAC — route không qua CSRF/session.
- Website chỉ ghép được vào dự án Base OS có cùng tên miền (tên miền con → bản thử).
- Mã thiết bị sống 15 phút, dùng một lần; khóa bí mật chỉ trả về cho lệnh đang chờ.

Cùng hợp đồng với `packages/connect-spec` — không tách logic HMAC / ghép nối.
