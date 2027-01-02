# nvduy

Portfolio và sổ tay học tập của Nguyễn Vũ Duy, sinh viên Trí Tuệ Nhân Tạo Ứng Dụng. Website viết bằng PHP thuần và MySQL, có trang quản trị để tự cập nhật nội dung.

**Xem website:** <https://nvduy.42web.io>

## Tính năng

**Trang công khai**

- **Trang chủ, giới thiệu và CV:** nội dung đọc từ cơ sở dữ liệu. CV có thể in hoặc tải PDF.
- **Dự án:** lọc theo chủ đề, có nút mở website, xem mã nguồn và đọc bài viết liên quan.
- **Blog:** viết bằng Markdown, có chuỗi bài, mục lục, công thức toán, biểu đồ và tệp đính kèm. Tìm kiếm được cả khi gõ không dấu.
- **AI Lab:** mô phỏng K-Means, K-Medians và thuật toán tìm đường A\*, chạy từng bước ngay trên trình duyệt.
- Giao diện sáng và tối, `sitemap.xml`, `robots.txt` và ảnh xem trước khi chia sẻ liên kết.

**Trang quản trị (`/admin`)**

- Quản lý bài viết, chuỗi bài, danh mục, dự án, hồ sơ, CV, AI Lab, hình ảnh và tệp đính kèm.
- Xem trước Markdown trước khi đăng.
- Xuất bản sao lưu cơ sở dữ liệu ra file `.sql`.

## Công nghệ

| Phần | Công nghệ |
|---|---|
| Máy chủ | PHP 8, PDO, Apache (`mod_rewrite`) |
| Dữ liệu | MySQL hoặc MariaDB |
| Giao diện | HTML, CSS, JavaScript thuần |
| Thư viện đi kèm | KaTeX (công thức toán), jsPDF (xuất CV) |

Không cần Composer, npm hay bước build để chạy website.

## Cài đặt trên XAMPP

Cần XAMPP có PHP 8 trở lên. Đã chạy thử với PHP 8.2 và MariaDB 10.4.

1. Tải mã nguồn vào thư mục `htdocs` của XAMPP:

   ```
   git clone https://github.com/vuduy67ai/nvduy.git
   ```

2. Mở phpMyAdmin, tạo cơ sở dữ liệu tên `nvduy` với bảng mã `utf8mb4_unicode_ci`, chọn nó rồi nhập file `database/cai-dat.sql`.

3. Chép `src/config.example.php` thành `src/config.php`, sau đó sửa thông tin MySQL nếu cần.

4. Bật Apache và MySQL, rồi mở <http://localhost/nvduy>.

Nếu đổi tên thư mục, hãy sửa `APP_BASE_URL` và `APP_URL` trong `src/config.php` cho khớp.

### Tạo tài khoản quản trị đầu tiên

Bước này chỉ dùng được khi bảng `users` còn trống.

1. Tạo mã kích hoạt bằng PowerShell. Sửa đường dẫn nếu XAMPP nằm ở ổ khác:

   ```powershell
   C:\xampp\php\php.exe -r '$c=bin2hex(random_bytes(24)); echo $c, PHP_EOL, hash(\"sha256\", $c);'
   ```

2. Lệnh in ra hai dòng. Dòng đầu là mã kích hoạt, hãy giữ riêng. Dòng thứ hai điền vào `ADMIN_SETUP_HASH` trong `src/config.php`.

3. Mở <http://localhost/nvduy/admin/login.php>, nhập mã kích hoạt, tên đăng nhập và mật khẩu từ 12 ký tự.

## Cấu hình

Các giá trị nằm trong `src/config.php`. File này chứa mật khẩu nên đã được chặn trong `.gitignore`.

| Khóa | Ý nghĩa |
|---|---|
| `APP_DEBUG` | `true` để hiện lỗi khi phát triển. Trên hosting luôn để `false`. |
| `APP_BASE_URL` | Thư mục con của website, ví dụ `/nvduy`. Để trống nếu chạy ở gốc tên miền. |
| `APP_URL` | Địa chỉ đầy đủ của website. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Thông tin kết nối MySQL. |
| `ADMIN_SETUP_HASH` | Chỉ cần khi tạo tài khoản quản trị đầu tiên. |

## Cơ sở dữ liệu

File `database/cai-dat.sql` tạo 10 bảng trống, không kèm bài viết, dự án hay tài khoản. Bản sao lưu đầy đủ không đưa lên repo vì có dữ liệu cá nhân và mật khẩu đã băm.

| Bảng | Nội dung |
|---|---|
| `users` | Tài khoản quản trị |
| `profile` | Hồ sơ, CV, kỹ năng, phần giới thiệu |
| `projects` | Dự án |
| `posts`, `categories`, `series` | Bài viết, danh mục, chuỗi bài |
| `files` | Tệp đính kèm của bài viết |
| `ai_labs` | Nội dung và cấu hình mô phỏng |
| `media_assets`, `media_slots` | Thư viện ảnh và vị trí hiển thị |

Bản cài cũ có thể thiếu hai bảng `media_*`. Khi đó các trang công khai vẫn chạy, chỉ mục **Giao diện & Hình ảnh** trong trang quản trị chưa dùng được. Chạy hai lệnh tạo bảng ở cuối file `database/cai-dat.sql` để bổ sung.

## Cấu trúc thư mục

```
nvduy/
├── database/          File SQL tạo bảng cho lần cài đầu tiên
├── public/            Trang công khai
│   ├── admin/         Trang quản trị
│   ├── assets/        CSS, JavaScript, phông chữ, hình ảnh
│   └── uploads/       Ảnh và tệp tải lên
└── src/               Mã xử lý, trình duyệt không truy cập trực tiếp được
    ├── layout/        Phần đầu, chân trang và khung quản trị
    └── config.example.php
```

## Bảo mật

- Mật khẩu được băm bằng `password_hash`. Tài khoản bị khóa 15 phút sau 5 lần đăng nhập sai liên tiếp.
- Biểu mẫu quản trị có mã chống CSRF. Phiên đăng nhập hết hạn sau 30 phút không thao tác.
- Truy vấn dùng prepared statement. Nội dung Markdown được lọc HTML trước khi hiển thị.
- Tệp tải lên được kiểm tra định dạng, giới hạn 10 MB và đổi tên ngẫu nhiên.

## Dự án liên quan

[NVDUY LAB](https://vuduy67ai.github.io/nvduy-lab/) là phòng thí nghiệm thuật toán riêng, viết bằng React và TypeScript. AI Lab trên website này có liên kết sang đó để thử thêm.

## Giấy phép thư viện

KaTeX, jsPDF và các phông chữ giữ giấy phép gốc, đặt cùng thư mục với từng thư viện trong `public/assets`.
