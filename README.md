# Campus Energy Twin — Hệ thống Quản lý Điện năng Phòng học và Ký túc xá

Đồ án cơ sở ngành: **Smart Energy Monitoring Dashboard for Campus Dormitories and Classrooms**. Hệ thống tiếp nhận dữ liệu telemetry điện từ vi điều khiển ESP32, lưu trữ chuỗi thời gian thô, phát hiện bất thường tự động (`hybrid-v1`), tổng hợp sản lượng theo giờ/ngày/tháng và trực quan hóa trạng thái phòng trên mô hình không gian **Three.js**.

---

## Kiến trúc hệ thống

~~~text
SCT-013 / PZEM / ATM90E32
           │
         ESP32
           │ MQTT hoặc HTTPS
           ▼
 Mosquitto + MQTT collector
           │ POST /backend/api/ingest.php
           ▼
 MySQL ── anomaly detector ── aggregate workers
           │
           ▼
 PHP API + Three.js + Chart.js
~~~

Dashboard hiện cung cấp HTTP ingestion để dễ thử nghiệm. Khi dùng MQTT, một worker Python/Node.js chỉ cần subscribe topic rồi chuyển payload nguyên trạng đến endpoint ingestion hoặc ghi qua service riêng.

---

## Yêu cầu môi trường

- **PHP 8.1+** (bật extension `pdo_mysql`)
- **MySQL 8+** hoặc **MariaDB 10.4+**
- **Apache / XAMPP**
- **Node.js 18+** *(tùy chọn, dùng để chạy unit test giao diện)*
- Trình duyệt hiện đại hỗ trợ **WebGL**

> **Lưu ý:** Bootstrap 5, Chart.js và Three.js được tải qua CDN (jsDelivr) nên máy xem dashboard cần kết nối Internet. Có thể tải các thư viện này về `frontend/assets/vendor/` nếu cần triển khai hoàn toàn ngoại tuyến.

---

## Cài đặt nhanh trên XAMPP

1. Mở **XAMPP Control Panel**, khởi động **Apache** và **MySQL**.
2. Truy cập `http://localhost/phpmyadmin`, tạo cơ sở dữ liệu (mặc định `quan_ly_dien_nang`, collation `utf8mb4_unicode_ci`), chọn tab **Import** và nạp tệp `database/database.sql`.
3. Nếu MySQL không dùng tài khoản mặc định của XAMPP (`root` / mật khẩu rỗng), cấu hình lại trong `backend/config/database.php` hoặc đặt các biến môi trường `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`.
4. Tạo tài khoản quản trị đầu tiên từ PowerShell tại thư mục gốc dự án. Mật khẩu được nhập dạng bảo mật, không nằm trong lịch sử lệnh:

~~~powershell
$securePassword = Read-Host 'Mật khẩu admin (ít nhất 12 ký tự)' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
$phpPath = (Get-Command php.exe -ErrorAction SilentlyContinue).Source
if (-not $phpPath) { $phpPath = 'D:\xampp\php\php.exe' }
try {
    [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer) |
        & $phpPath backend/scripts/create_user.php --username=admin --role=admin
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
~~~

5. Đồng bộ dữ liệu lịch sử từ API simulator và tổng hợp số liệu *(cần kết nối Internet; nếu máy chưa cấu hình biến môi trường `PATH` cho PHP, hãy thay `php` bằng đường dẫn đầy đủ như `D:\xampp\php\php.exe` hoặc `C:\xampp\php\php.exe`)*:

~~~powershell
# Đồng bộ dữ liệu lịch sử từ simulator trong 14 ngày gần nhất
php backend/scripts/sync_simulator.php --mode=history --days=14

# Tổng hợp số liệu giờ, ngày, tháng
php backend/scripts/aggregate.php --days=90
~~~

`backend/scripts/generate_data.php` chỉ là lựa chọn tạo dữ liệu tổng hợp cục bộ khi cần demo ngoại tuyến hoặc kiểm thử; không chạy cùng với đồng bộ simulator trừ khi chủ động muốn trộn hai nguồn dữ liệu.

6. Truy cập hệ thống trên trình duyệt và đăng nhập bằng tài khoản vừa tạo:

~~~text
http://localhost/quan-ly-dien-nang/
~~~

*(Lưu ý: Lược đồ CSDL các phiên bản thử nghiệm cũ không tương thích đầy đủ với bản này. Nếu đã import bản cũ, hãy xóa và tạo lại database từ `database/database.sql`.)*

---

## Đăng nhập và phân quyền

Người dùng có thể tự đăng ký từ liên kết ở trang đăng nhập; mọi tài khoản tự đăng ký luôn nhận vai trò `viewer`. Admin có thể tạo tài khoản đầu tiên bằng CLI `backend/scripts/create_user.php --username=<tên> --role=<vai trò>` (truyền mật khẩu qua stdin), sau đó quản lý toàn bộ danh sách tài khoản (thêm, sửa, đổi vai trò, khóa/mở khóa, xóa) trực tiếp tại trang **Phân quyền** (`index.php?page=users`). Menu ảnh đại diện mở trang **Thông tin tài khoản** (`index.php?page=account` — xem hồ sơ, quyền hạn và đổi mật khẩu) và nút đăng xuất. Vai trò:

| Vai trò | Quyền |
|---|---|
| `admin` | Toàn quyền, gồm quản lý phòng/thiết bị, tài khoản/phân quyền và cấu hình |
| `operator` | Xem dữ liệu, đồng bộ simulator và xác nhận cảnh báo |
| `viewer` | Chỉ xem Dashboard, phòng, cảnh báo, báo cáo và giao diện |

Tài khoản đầu tiên bắt buộc là `admin`; mật khẩu tối thiểu 12 ký tự. Không có tài khoản hoặc mật khẩu mặc định. API telemetry `ingest.php` vẫn xác thực riêng bằng token thiết bị.

---

## Tùy chỉnh giao diện

Mở mục **Giao diện** trên thanh điều hướng hoặc truy cập `index.php?page=theme`. Hệ thống hỗ trợ chọn nhanh 3 bộ màu (**Slate & Emerald**, **Graphite & Cyan**, **Industrial Light**) hoặc tùy chỉnh riêng **9 biến màu** bằng bảng chọn màu / mã HEX.

Thay đổi được áp dụng tức thì cho toàn bộ giao diện, biểu đồ Chart.js và mô hình 3D; lưu trong `localStorage` của trình duyệt và đồng bộ giữa các tab. Giao diện mặc định là *Industrial Light*; nút **Khôi phục mặc định** đưa bảng màu về *Industrial Light*.

---

## Giao tiếp Telemetry ESP32

- **Endpoint:**

~~~http
POST /quan-ly-dien-nang/backend/api/ingest.php
Content-Type: application/json
X-Device-Token: demo-P101-token
~~~

- **Payload mẫu:**

~~~json
{
  "device_id": "ESP32-P101",
  "timestamp": "2026-11-11T10:15:00Z",
  "sequence": 10452,
  "voltage_v": 221.7,
  "current_a": 2.45,
  "active_power_w": 513.8,
  "power_factor": 0.946,
  "frequency_hz": 50.02,
  "energy_total_kwh": 148.327,
  "signal_rssi": -61,
  "firmware_version": "1.0.0"
}
~~~

> Token demo có dạng `demo-{ROOM_CODE}-token` (ví dụ `demo-P201-token`) chỉ dùng để trình diễn. Khi triển khai thực tế, hệ thống sinh token ngẫu nhiên riêng cho từng thiết bị và chỉ lưu mã băm **SHA-256** trong bảng `devices`.

- **Topic MQTT đề xuất:**

~~~text
campus/{building}/{room}/telemetry
~~~

---

## Danh sách API

| Phương thức & Endpoint | Chức năng |
|---|---|
| `GET backend/api/live_metrics.php` | Trạng thái tiêu thụ điện mới nhất của mọi phòng |
| `GET backend/api/get_power_data.php` | Chuỗi thời gian `raw`, `5m`, `hourly`, `daily` hoặc `monthly` |
| `GET backend/api/get_anomalies.php` | Lấy danh sách cảnh báo bất thường |
| `POST backend/api/get_anomalies.php` | Xác nhận (`acknowledge`) một cảnh báo |
| `POST backend/api/ingest.php` | Tiếp nhận bản tin telemetry đã xác thực từ thiết bị |
| `POST backend/api/sync_simulator.php` | Đồng bộ ngay dữ liệu giả lập theo scenario đã chọn trên Dashboard |

Trên Dashboard, chọn `normal`, `peak` hoặc `outage` trong mục **Scenario đồng hồ điện** rồi nhấn **Áp dụng & đồng bộ ngay**. Yêu cầu được bảo vệ bằng CSRF token của phiên.

Scenario `outage` tạo cảnh báo nghiêm trọng **Mất điện**, đánh dấu phòng trên Dashboard và trang Phòng, đồng thời giữ thiết bị ở trạng thái trực tuyến nếu công tơ vẫn gửi dữ liệu. Cảnh báo tự chuyển sang đã xử lý khi nhận được mẫu đo không còn outage. Khi cập nhật cơ sở dữ liệu cũ, nạp lại `database/database.sql` để bổ sung loại cảnh báo `power_outage`.

Script `backend/scripts/sync_simulator.php` gửi `rooms.room_code` tới API giả lập. Mã phòng mẫu ký túc xá là `KTX-B203`, thống nhất với ví dụ trong tài liệu API; khi nâng cấp từ dữ liệu mẫu cũ, chạy lại `database/database.sql` để đổi `KT-B205` (nếu `KTX-B203` chưa tồn tại).

Đồng bộ thủ công qua CLI:

~~~powershell
# Đồng bộ số đo realtime cho mọi phòng
php backend/scripts/sync_simulator.php --mode=realtime --scenario=normal

# Đồng bộ một phòng theo scenario đã chọn
php backend/scripts/sync_simulator.php --mode=realtime --scenario=peak --room=KTX-B203

# Đồng bộ lịch sử trong 7 ngày gần nhất
php backend/scripts/sync_simulator.php --mode=history --days=7
~~~

Trên Windows, đăng ký tác vụ đồng bộ mỗi 5 phút với scenario `normal`:

~~~powershell
$projectRoot = (Get-Location).Path
$phpPath = (Get-Command php.exe).Source
$syncScript = Join-Path $projectRoot 'backend\scripts\sync_simulator.php'
$action = New-ScheduledTaskAction -Execute $phpPath -Argument "`"$syncScript`" --mode=realtime --scenario=normal" -WorkingDirectory $projectRoot
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)
$trigger.Repetition.StopAtDurationEnd = $false
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 4)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName 'CampusEnergySimulatorSync' -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Periodically sync simulator telemetry to Campus Energy Twin.' -Force
~~~

Chạy các lệnh từ thư mục gốc dự án trong PowerShell. Tác vụ bắt đầu sau một phút, chạy dưới tài khoản Windows hiện tại và chỉ chạy khi tài khoản đó đang đăng nhập. Dùng `Get-ScheduledTask -TaskName CampusEnergySimulatorSync` để kiểm tra; sửa `-Minutes 5` và `--scenario=normal` để thay đổi chu kỳ hoặc scenario.

Ví dụ truy vấn chuỗi thời gian:

~~~text
backend/api/get_power_data.php?room_id=1&interval=hourly&from=2026-11-01&to=2026-11-11
~~~

---

## Phát hiện bất thường (`hybrid-v1`)

Pipeline kết hợp 5 quy tắc và mô hình thống kê:

1. Vượt công suất thiết kế của phòng (`rooms.max_power`).
2. Tăng tải đột ngột so với mẫu đo liền trước (`sudden_spike`).
3. **Rolling Z-score** trên cửa sổ mẫu gần nhất.
4. Tiêu thụ cao bất thường vào ban đêm đối với phòng học/phòng thực hành (`night_high`).
5. Khoảng trống dữ liệu telemetry dài hơn chu kỳ dự kiến (`missing_data`).

Các ngưỡng cảnh báo được lưu trong bảng `settings` (có thể chỉnh trực tiếp tại `index.php?page=settings`). Endpoint ingestion thực hiện phát hiện theo thời gian thực; script CLI dùng để quét lại dữ liệu lịch sử:

~~~powershell
php backend/scripts/detect_anomalies.php --days=7
~~~

---

## Tổng hợp dữ liệu (Aggregation)

Các bảng `room_statistics_hourly`, `room_statistics_daily` và `room_statistics_monthly` lưu số liệu tổng hợp sẵn giúp màn hình báo cáo truy vấn nhanh mà không phải quét toàn bộ bảng dữ liệu thô:

~~~powershell
php backend/scripts/aggregate.php --days=90
~~~

Khi vận hành thực tế, nên thiết lập tác vụ định kỳ (Cron / Task Scheduler):
- **Mỗi 5 phút:** Kiểm tra thiết bị mất kết nối/thiếu dữ liệu.
- **Mỗi giờ:** Làm mới thống kê `hourly` và chạy kiểm tra bất thường.
- **Mỗi ngày:** Làm mới thống kê `daily`.
- **Ngày đầu tháng:** Làm mới thống kê `monthly`.

*(Các thao tác tổng hợp đều dùng cơ chế `UPSERT` nên có thể chạy lại nhiều lần an toàn.)*

---

## Kiểm thử hệ thống

~~~powershell
# Kiểm tra cú pháp toàn bộ tệp PHP
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

# Kiểm thử bộ ánh xạ và xác thực dữ liệu simulator
php tests/simulator_sync.test.php

# Đánh giá detector trên dữ liệu mô phỏng có nhãn (script tự rollback dữ liệu thử)
php tests/evaluate_anomaly_accuracy.php

# Kiểm thử đăng nhập và phân quyền (dùng transaction rồi rollback)
php tests/auth.test.php

# Chạy kiểm thử tự động mô-đun giao diện
node --test tests/theme.test.cjs
~~~

Chỉ số từ `evaluate_anomaly_accuracy.php` phản ánh bộ dữ liệu mô phỏng có nhãn, không thay thế đánh giá trên telemetry thực tế.

---

## Cấu trúc thư mục

Hệ thống được tổ chức theo 3 phân vùng chính (`backend/`, `frontend/`, `database/`) kết hợp mô hình MVC và kiến trúc 3 lớp:

~~~text
index.php                    Front Controller (điểm vào duy nhất cho giao diện web)
backend/
  bootstrap.php              Nạp cấu hình, helper và autoloader OOP
  config/                    database.php (Singleton PDO), routes.php (định tuyến URL)
  core/                      BaseController, BaseModel, Router
  controllers/               Auth, User, Dashboard, Room, Anomaly, Report, Settings, Theme, Api
  models/                    UserModel, RoomModel, PowerReadingModel, AnomalyModel, SettingModel
  services/                  AuthService, AnomalyDetectorService, AggregationService, Simulator*
  includes/                  Hàm tiện ích dùng chung & wrapper tương thích
  api/                       REST ingestion, đồng bộ simulator và query JSON
  scripts/                   Simulator, tạo user và batch jobs (CLI)
frontend/
  views/                     Layouts (header, footer) và giao diện từng trang
  assets/                    CSS, Three.js dashboard, biểu đồ báo cáo, auth.js, theme JS
database/
  database.sql               Lược đồ CSDL quan hệ cùng dữ liệu cấu hình mẫu
tests/
  auth.test.php              Kiểm thử đăng nhập, phân quyền và CRUD tài khoản
  evaluate_anomaly_accuracy.php  Đánh giá độ chính xác phát hiện bất thường
  simulator_sync.test.php    Kiểm thử dữ liệu và chuyển đổi simulator
  theme.test.cjs             Kiểm thử tự động giao diện (node --test)
~~~

---

## Lưu ý phần cứng

Cảm biến dòng kẹp **SCT-013** chỉ đo cường độ dòng điện. Để đo chính xác công suất tác dụng ($W$), hệ số công suất ($\cos\varphi$) và điện năng tiêu thụ ($\text{kWh}$), nên sử dụng các module đo lường cách ly chuyên dụng như **PZEM-004T**, **ATM90E32** hoặc **ADE7953**. Tuyệt đối không nối điện lưới $220\text{V}$ trực tiếp vào chân ADC của ESP32.

---

## Thông tin thực hiện

- **Sinh viên:** Võ Quốc Việt — MSSV: `65134318` (Lớp `65.CNTT-1`, Ngành Công nghệ phần mềm)
- **Đơn vị:** Khoa Công nghệ Thông tin — Trường Đại học Nha Trang
- **Học phần:** Đồ án cơ sở ngành