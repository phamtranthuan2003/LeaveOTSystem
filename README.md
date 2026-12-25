# Everland Group — Leave & OT

Ứng dụng nội bộ quản lý nghỉ phép, làm thêm giờ (OT), luồng phê duyệt và quỹ phép cho Everland Group. Giao diện và nghiệp vụ được xây dựng bằng Laravel; dữ liệu được lưu qua Eloquent ORM.

## Công nghệ

- PHP `^8.2`, Laravel `^12.0`.
- MySQL/MariaDB hoặc SQLite.
- Blade; các trang ứng dụng dùng CSS/JavaScript tĩnh trong `public/css/` và `public/js/`. Vite/Tailwind được cấu hình riêng cho `resources/`.
- PhpSpreadsheet dùng cho một số chức năng nhập/xuất Excel.
- Giao diện mặc định tiếng Việt, múi giờ `Asia/Ho_Chi_Minh`.

## Chức năng

- Đăng nhập và phân quyền theo vai trò; toàn bộ quyền, kể cả quyền xoá nhật ký và duyệt vượt cấp, được khai báo trong `config/permissions.php` và hiển thị tại màn vai trò. Admin luôn toàn quyền; quyền mặc định được khai báo theo từng vai trò.
- Tạo, theo dõi, chỉnh sửa hoặc huỷ đơn nghỉ; các nhóm đơn gồm nghỉ phép, đi muộn/về sớm, đi công tác và quên chấm công. Danh mục loại nghỉ có thể cấu hình.
- Đăng ký OT theo ngày và khung giờ; loại ngày, số giờ và hệ số được tính dựa trên lịch/ngày lễ và cấu hình hệ thống.
- Duyệt nhiều cấp theo quan hệ quản lý của nhân sự; HR và admin có thể xem, duyệt thay và duyệt toàn bộ chuỗi. Các vai trò khác chỉ thấy đơn ở bước đang được phân công.
- Quỹ phép cá nhân và toàn công ty: khởi tạo, cộng phép định kỳ, chuyển phép theo cấu hình, điều chỉnh và ghi nhật ký.
- Lịch nghỉ/OT, thông báo trong ứng dụng, email, báo cáo, audit log.
- Quản trị nhân sự, phòng ban dạng cây, loại nghỉ, ngày lễ, vai trò/quyền và cấu hình.
- Nhập/xuất dữ liệu quản trị qua CSV/Excel; báo cáo có thể xuất Excel.

Khi gửi đơn thuộc loại trừ quỹ, số ngày được giữ/trừ khỏi quỹ tại thời điểm gửi; nếu đơn bị từ chối hoặc huỷ thì quỹ được hoàn lại. Tệp đính kèm được lưu dưới `public/uploads/attachments/`.

## Yêu cầu

- PHP 8.2 trở lên và các PHP extension cần thiết cho Laravel/PhpSpreadsheet.
- Composer 2.
- MySQL/MariaDB hoặc SQLite.
- Node.js và npm chỉ cần nếu phát triển hoặc build các entrypoint Vite; không bắt buộc để chạy các trang nghiệp vụ hiện tại.

## Cài đặt chạy local

Trong PowerShell tại thư mục dự án:

```powershell
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
}
php artisan key:generate
```

### Cấu hình database

`.env.example` dùng SQLite. Laravel mặc định đọc file `database/database.sqlite`; tạo file này nếu chưa có:

```powershell
if (!(Test-Path database/database.sqlite)) {
    New-Item database/database.sqlite -ItemType File
}
```

Để dùng MySQL/MariaDB, sửa các giá trị tương ứng trong `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=leave_ot_system
DB_USERNAME=root
DB_PASSWORD=
```

Chọn database trống khi cài mới. Sau đó chạy migration và dữ liệu mẫu:

```powershell
php artisan migrate --seed
```

> **Cẩn trọng với dữ liệu:** `--seed` thêm tài khoản và đơn mẫu; không chạy trên database đang dùng hoặc production nếu chưa hiểu tác động. `php artisan migrate:fresh --seed` sẽ xoá toàn bộ bảng và dữ liệu trước khi tạo lại.

### Cài frontend và chạy ứng dụng

```powershell
php artisan serve
```

Mở `http://127.0.0.1:8000`. Layout ứng dụng nạp `public/css/app.css` và `public/js/app.js`; hiện `@vite` chỉ xuất hiện trong `welcome.blade.php`, không nằm trên luồng route nghiệp vụ. Vì vậy không cần build Vite để chạy ứng dụng hiện tại.

Nếu chỉnh các entrypoint Vite (`resources/css/app.css`, `resources/js/app.js`) hoặc làm việc với trang welcome, cài và build riêng:

```powershell
npm install
npm run build
```

Khi phát triển các entrypoint đó, dùng `npm run dev` trong một terminal riêng. Với Apache/XAMPP, document root của virtual host nên trỏ thẳng tới thư mục `public/`; không trỏ web root vào thư mục gốc dự án.

### Tài khoản dữ liệu mẫu

Chỉ áp dụng sau khi chạy seeder trên database dùng thử: `database/seeders/UserSeeder.php` tạo 22 tài khoản mẫu, trong đó admin là `admin@everland.vn`, mật khẩu ban đầu `Everland@123`. Seeder áp cùng mật khẩu này cho các tài khoản mẫu khác. Hãy đổi mật khẩu nếu tiếp tục sử dụng dữ liệu mẫu; không xem đây là thông tin đăng nhập của database đang vận hành.

Để email hoạt động, cấu hình các biến `MAIL_*` trong `.env` theo SMTP của môi trường. Không đưa thông tin xác thực SMTP, `APP_KEY` hoặc mật khẩu thật vào Git.

## Scheduler

`routes/console.php` đăng ký hai lệnh theo múi giờ ứng dụng:

| Thời gian | Lệnh | Tác dụng |
|---|---|---|
| 00:05 hằng ngày | `leave:accrue-annual` | Cộng phép năm loại `CL` theo kỳ; không cộng trùng kỳ |
| 00:10 hằng ngày | `leave:refill-forgot-attendance` | Kiểm tra và cấp lại lượt quên chấm công theo tháng |

Phép năm và nghỉ việc có lương dùng chung một loại phép duy nhất: mã `CL`. Scheduler cộng dồn một ngày phép `CL` mỗi tháng cho nhân sự đủ điều kiện; cơ chế chống cộng trùng theo kỳ vẫn được áp dụng.

Để Laravel thực thi lịch, cần có tiến trình scheduler chạy liên tục khi phát triển (`php artisan schedule:work`) hoặc cấu hình Task Scheduler/cron gọi `php artisan schedule:run` mỗi phút. **Trên máy Windows đã kiểm tra ngày 14/12/2026, task `LeaveOTSystem-Laravel-Scheduler` đang Disabled**, vì vậy hai tác vụ định kỳ hiện không tự chạy trên máy đó.

### Sao lưu database hằng ngày trên Windows/XAMPP

Trong PowerShell, tại thư mục dự án, đăng ký tác vụ chạy lúc 00:00 hằng ngày:

```powershell
powershell -ExecutionPolicy Bypass -File .\database\backup-database.ps1 -Install
```

Script đọc thông tin kết nối MySQL/MariaDB từ `.env`, dùng `mysqldump.exe` trong XAMPP (hoặc `PATH`) và lưu file theo dạng `database\Backup\database_YYYY-MM-DD_HH-mm-ss.sql`. Sau mỗi lần sao lưu thành công, script chỉ giữ backup của hôm nay và hai ngày trước đó; các file và thư mục backup cũ hơn có đúng định dạng tên do script tạo sẽ bị xóa. Máy cần bật, dịch vụ MySQL phải chạy và tài khoản Windows cần đăng nhập; Task Scheduler được cấu hình chạy bù khi máy hoạt động trở lại, đồng thời đánh thức máy nếu thiết lập nguồn cho phép. Chạy script không có `-Install` để tạo bản sao lưu ngay. Không đưa các file backup vào Git.

## Database của workspace hiện tại

Đã kiểm tra kết nối Laravel trực tiếp ngày 14/12/2026: workspace đang dùng MySQL database `leave_ot_system`. Database có 106 tài khoản đang hoạt động, 8 vai trò, 35 đơn vị (level sâu nhất là 3), 8 loại nghỉ và chưa có đơn nghỉ/OT. Có 35 migration đã chạy; migration hợp nhất AL/CL và migration bổ sung quyền tường minh hiện đang **Pending** và chưa được áp dụng lên database này. Database hiện tại đã dùng `CL` cho phép năm. Sao lưu database trước khi chạy `php artisan migrate` trên môi trường có dữ liệu.

## Kiểm tra và lệnh hữu ích

```powershell
php artisan test
php artisan route:list
php artisan schedule:list
php artisan optimize:clear
```

Không chạy lệnh `migrate:fresh` trên dữ liệu cần giữ. Sao lưu database trước khi migration hoặc triển khai.

## Cấu trúc chính

```text
app/Console/Commands/   Lệnh Artisan và các tác vụ định kỳ
app/Http/Controllers/   Xử lý HTTP và các màn hình quản trị
app/Models/             Eloquent models
app/Services/           Nghiệp vụ duyệt, quỹ phép, tính ngày/giờ, file và audit
config/permissions.php  Danh sách quyền và quyền mặc định theo vai trò
database/migrations/    Schema và các thay đổi database
database/seeders/       Danh mục, tài khoản và dữ liệu demo
resources/              CSS/JS nguồn và Blade views
routes/web.php          Routes web
routes/console.php      Lệnh và lịch chạy định kỳ
```

Tài liệu kiến trúc và luồng xử lý chi tiết hơn: [`docs/HE_THONG.md`](docs/HE_THONG.md).

## Triển khai

- Đặt `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` và thông tin database phù hợp môi trường.
- Trỏ web server vào `public/`; cấp quyền ghi cần thiết cho `storage/` và `public/uploads/attachments/`.
- Cấu hình SMTP nếu cần gửi email; thiết lập backup database và lịch chạy Laravel Scheduler.
- Không commit `.env` hoặc dữ liệu chứa thông tin xác thực.
