# Bản publish

Repo GitHub / theo dõi publish nằm ở:

`/home/dev/projects/baseos/connect-laravel`

Thư mục `packages/connect-laravel` trong monorepo là bản runtime (Docker, zip, path require). Khi sửa package: sửa ở sibling rồi `rsync` vào đây, hoặc sửa ở đây rồi `rsync` ra sibling trước khi push GitHub.
