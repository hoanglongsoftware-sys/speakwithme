# SpeakWithMe – Tiếng nói của em

Ứng dụng giao tiếp tăng cường và thay thế (AAC) bằng thẻ hình, nội dung tiếng Việt, dành cho trẻ gặp khó khăn khi diễn đạt bằng lời. React phục vụ giao diện, Laravel cung cấp API cùng miền và MySQL 8 lưu dữ liệu. SQLite dùng được cho demo cục bộ.

## Chạy demo trên Windows

Mở PowerShell tại thư mục chứa `artisan`. Cần PHP 8.4.1 trở lên (đã thử với PHP 8.5 của Laragon), Composer 2 và Node.js 22 trở lên. Bật các phần mở rộng PHP Laravel yêu cầu, gồm `mbstring`, `fileinfo`, `pdo_mysql`, và `pdo_sqlite` khi dùng SQLite. PHP cần cho phép tải tệp đến 8 MB và tổng biểu mẫu đến 14 MB để dùng đầy đủ giới hạn ảnh/âm thanh.

```powershell
composer install
npm.cmd ci
npm.cmd run build
Copy-Item .env.example .env
New-Item -ItemType File database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8172
```

Nếu đã có `.env` hoặc file SQLite, giữ lại và bỏ lệnh tương ứng. Nếu thư mục đã có `vendor` và `public/build` từ phiên bàn giao thì có thể bỏ ba lệnh cài thư viện/build ban đầu. Kiểm tra `php -v` để chắc rằng PowerShell dùng đúng phiên bản PHP. Tại máy phát triển có thể chọn PHP 8.5 cho cửa sổ PowerShell hiện tại như sau.

```powershell
$env:Path = 'C:\laragon\bin\php\php-8.5.7-nts-Win32-vs17-x64;' + $env:Path
```

- Client [http://127.0.0.1:8172/](http://127.0.0.1:8172/)
- Admin [http://127.0.0.1:8172/admin](http://127.0.0.1:8172/admin)

Thư mục web của máy chủ phải trỏ vào `public`. Khi chạy từ Laragon/VHost, dùng đường dẫn đó làm document root.

## Dùng MySQL 8

Tạo một cơ sở dữ liệu mới với mã hóa `utf8mb4` và một tài khoản MySQL riêng có quyền trong cơ sở dữ liệu đó. Điền thông tin vào `.env` trước khi chạy migration.

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=speakwithme
DB_USERNAME=speakwithme
DB_PASSWORD="mat-khau-MySQL-cua-ban"
```

Chạy `php artisan config:clear`, sau đó `php artisan migrate --seed` cho demo cục bộ, hoặc `php artisan migrate --force` khi triển khai thực tế. Migration tạo bảng trong cơ sở dữ liệu đang cấu hình. Lệnh này không sao chép dữ liệu SQLite qua MySQL.

## Client dùng ngay, tài khoản là tùy chọn

Vào `/` để sử dụng bảng giao tiếp, ghép/phát câu, yêu thích, lịch, luyện tập, tiến bộ và quản lý hồ sơ trên thiết bị, không cần đăng nhập. Khách chỉ tải danh mục/thẻ chung đã duyệt và bài tập đã xuất bản. Hồ sơ, thẻ chữ/biểu tượng, yêu thích, lịch và tiến bộ của khách lưu trong localStorage của trình duyệt; không gửi tên hồ sơ hay nội dung câu lên server. Kiểm tra đáp án bài công khai qua API không ghi hoạt động vào hồ sơ server.

Xóa dữ liệu trình duyệt sẽ mất dữ liệu khách; các trình duyệt/thiết bị không tự đồng bộ. Không có bước tự nhập dữ liệu khách khi tạo tài khoản. Khi không được phép lưu trên trình duyệt, thao tác lưu sẽ báo lỗi thay vì báo thành công.

Nút **Tạo tài khoản** cho phép người lớn tự đăng ký vai trò phụ huynh hoặc giáo viên, mật khẩu tối thiểu 12 ký tự và nhập lại mật khẩu. Không tự cấp quyền admin/trẻ hoặc quyền đọc hồ sơ đã có. Đăng nhập để dùng hồ sơ server, tải ảnh/âm thanh, gửi thẻ duyệt và chia sẻ quyền giáo viên. Thẻ khách trên thiết bị không phải thẻ đã được admin duyệt. Khách vẫn dùng đầy đủ thẻ chung có ảnh/âm thanh đã duyệt.

Trang `/admin` giữ đăng nhập và API kiểm tra quyền riêng, không có nút truy cập từ client. Thay đổi này không cần migration mới. Khi cập nhật VPS, giữ .env/APP_KEY/database/media; pull code và build Vite, clear cache Laravel rồi restart app. Không chạy lại seed nếu database đã có dữ liệu.

## Tài khoản demo

### Khởi tạo demo trên VPS (database trống)

Không đổi APP_ENV về local và không chạy migrate:fresh. Dùng lệnh riêng:

```bash
php artisan speakwithme:seed-demo --force
```

Lệnh tạo 4 tài khoản (`admin`, `parent`, `teacher`, `child` tại domain email `speakwithme.test`), mỗi tài khoản có mật khẩu ngẫu nhiên riêng, 1 hồ sơ Bạn Mây, 4 nhóm/14 thẻ Unicode, 2 bài tập và 2 hoạt động lịch hôm nay. Không có ảnh trẻ hay thông tin trẻ thật. Mật khẩu VPS KHÔNG phải mật khẩu demo local bên dưới.

Credential chỉ lưu tại `storage/app/private/demo-accounts.json` (quyền 600, ngoài public, bị loại khỏi Git); chủ VPS xem riêng bằng terminal rồi giữ trong trình quản lý mật khẩu. Không gửi credential lên chat hoặc công khai tài khoản admin. `/admin` được mở trực tiếp bằng URL; client không có liên kết sang trang quản trị. API vẫn kiểm tra role, ẩn nút không thay thế phân quyền.

Lệnh từ chối nếu database nghiệp vụ đã có dữ liệu hoặc file credential đã tồn tại. Không tự sửa mật khẩu, reset DB, thêm bản ghi trùng hoặc dùng dữ liệu local. Nếu bị từ chối, giữ dữ liệu và dùng admin/tinker cho thay đổi có chủ đích. Seeder local/testing cũ vẫn giữ nguyên cho bài test.

Với cấu hình VPS đã hướng dẫn, chạy từ root (PHP trong container chạy dưới user dự án):

```bash
docker compose -f /etc/speakwithme/compose.yaml run --rm --no-deps \
  --user "$(id -u speakwithme):$(id -g speakwithme)" \
  app php artisan speakwithme:seed-demo --force
```

Khi cập nhật code: commit/push trên máy phát triển, pull --ff-only bằng user speakwithme khi working tree sạch, npm ci và npm run build, rồi clear cache Laravel/restart riêng app bằng root. Không cần migration mới cho thay đổi seeder/giao diện này. Giữ nguyên .env, APP_KEY, DB và media.

### Demo local/testing

Mật khẩu chung **MayNoi2026!**. Dữ liệu và tài khoản demo chỉ được tạo trong môi trường `local` hoặc `testing`.

| Vai trò | Email | Trang |
| --- | --- | --- |
| Trẻ | child@speakwithme.test | / |
| Phụ huynh | parent@speakwithme.test | / |
| Giáo viên | teacher@speakwithme.test | / |
| Quản trị viên | admin@speakwithme.test | /admin |

## Kịch bản trình diễn

1. Đăng nhập bằng tài khoản trẻ. Chọn **Con**, **Muốn**, **Uống nước**, rồi bấm **Phát câu**. Có thể lọc **Cảm xúc**, **Nhu cầu** hoặc lưu thẻ yêu thích vào **Bộ thẻ của em**.
2. Dùng **Lịch của em** để đánh dấu một hoạt động đã hoàn thành, sau đó mở **Luyện tập** và chọn hình tương ứng với câu hỏi.
3. Với tài khoản phụ huynh hoặc giáo viên, mở **Quản lý** để tạo hồ sơ, đặt tốc độ đọc, thêm việc vào lịch hoặc gửi thẻ mới kèm ảnh và âm thanh. Phụ huynh có thể cấp hoặc thu hồi quyền giáo viên theo email. Tab **Tiến bộ** xem số lượt trong 7 ngày và tối đa 50 sự kiện gần nhất.
4. Trong **Duyệt nội dung** của admin, xem thẻ rồi duyệt hoặc yêu cầu chỉnh sửa. Thẻ cá nhân đã duyệt chỉ hiện trong hồ sơ được liên kết. Khi sửa thẻ, hệ thống chuyển về chờ duyệt. Tab **Tài khoản** hỗ trợ tạo hoặc khóa/mở tài khoản. Khi tạo tài khoản trẻ, lấy mã hồ sơ trên trang **Quản lý**. Tab **Bài tập** hỗ trợ đăng hoặc ẩn bài trắc nghiệm.
5. Dùng `php artisan test` để kiểm tra các luồng có dữ liệu giả. Cấu hình kiểm thử mặc định sử dụng SQLite trong bộ nhớ. `php artisan route:list --path=api` liệt kê các API. Trong trình duyệt, các thao tác thay đổi dữ liệu dùng cookie phiên cùng miền và mã CSRF.

Trình duyệt đọc câu qua Web Speech API và ưu tiên giọng `vi-VN` khi có. Khi chọn đúng một thẻ có tệp thu âm, ứng dụng phát tệp của thẻ. Demo dùng biểu tượng Unicode cho thẻ mẫu. Trước buổi trình diễn, thử phát âm trên thiết bị sẽ dùng.

## Dữ liệu trẻ và môi trường thực tế

Hồ sơ lưu tên gọi và cài đặt tốc độ đọc. Lịch sử lưu loại hoạt động, thời điểm và kết quả luyện tập. Nội dung câu đã ghép không được gửi vào lịch sử. Đường dẫn ảnh/âm thanh kiểm tra quyền mỗi lần truy cập, còn tệp lưu trong vùng riêng của Laravel. Quản trị viên xem nội dung gửi duyệt và số lượng hồ sơ. Trước khi dùng dữ liệu thật, dùng HTTPS, đặt `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`, tạo khóa riêng và thiết lập chính sách đồng ý, sao lưu, lưu giữ và xóa dữ liệu tại đơn vị vận hành. Dùng cơ sở dữ liệu mới và mật khẩu riêng khi triển khai.

Để tạo quản trị viên đầu tiên cho môi trường thực tế, chạy `php artisan tinker` trên máy chủ rồi tạo tài khoản bằng Eloquent. Đặt các trường `name`, `email`, `password` (mật khẩu riêng đã băm bằng `Hash::make`), `role=admin`, `active=true` rồi lưu. Dùng quyền vận hành máy chủ cho bước này.

## Tham chiếu Hội thi Sáng tạo kỹ thuật Ninh Bình 2026–2027

Phạm vi demo dựa trên Điều 3 (Giáo dục và đào tạo), Điều 6 (tính mới, khả năng áp dụng, hiệu quả), và phần minh chứng ở Điều 8 trong PDF thể lệ được cung cấp. Kiểm thử kỹ thuật xác nhận các luồng ứng dụng với dữ liệu giả. Hồ sơ dự thi cần minh chứng triển khai hoặc thử nghiệm thực tế tại Ninh Bình theo thể lệ, có xác nhận phù hợp, và bằng chứng riêng về kết quả áp dụng.
#   s p e a k w i t h m e  
 
