# Campus Energy Twin

MVP cho đồ án **Smart Energy Monitoring Dashboard for Campus Dormitories and Classrooms**. Hệ thống nhận telemetry điện từ ESP32, lưu dữ liệu thô, phát hiện bất thường, tổng hợp theo giờ/ngày/tháng và hiển thị trạng thái phòng trên mô hình Three.js.

## Kiến trúc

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

Dashboard hiện cung cấp HTTP ingestion để dễ thử nghiệm. Khi dùng MQTT, một worker Python/Node.js chỉ cần subscribe topic rồi chuyển payload giống nguyên trạng đến endpoint ingestion hoặc ghi qua một service riêng.

## Yêu cầu

- PHP 8.1+ với pdo_mysql
- MySQL 8+ hoặc MariaDB 10.4+
- Apache/XAMPP
- Trình duyệt hiện đại có WebGL

Bootstrap, Chart.js và Three.js được tải từ jsDelivr nên máy xem dashboard cần truy cập Internet. Có thể tải các thư viện này vào frontend/assets/vendor nếu cần chạy hoàn toàn ngoại tuyến.

## Cài đặt nhanh trên XAMPP

1. Khởi động Apache và MySQL.
2. Mở phpMyAdmin, chọn mục **Import**, sau đó import database/database.sql.
3. Nếu MySQL không dùng tài khoản mặc định của XAMPP, đặt các biến môi trường DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME.
4. Tạo dữ liệu mô phỏng:

~~~powershell
php backend/scripts/generate_data.php --days=14
~~~

5. Truy cập:

~~~text
http://localhost/quan-ly-dien-nang/
~~~

Lược đồ cũ của dự án không tương thích đầy đủ với bản MVP này. Nếu đã import phiên bản cũ nhưng chưa có dữ liệu cần giữ, hãy tạo lại database bằng database/database.sql.

## Tùy chỉnh giao diện

Mở mục **Giao diện** trên thanh điều hướng hoặc truy cập `index.php?page=theme`. Chọn bộ màu Slate & Emerald, Graphite & Cyan hoặc Industrial Light; có thể chỉnh riêng 9 màu bằng bảng chọn màu hoặc mã HEX.

Thay đổi được áp dụng ngay cho toàn bộ giao diện, biểu đồ và mô hình 3D. Lựa chọn được lưu trong localStorage của trình duyệt, giữ khi tải lại trang và đồng bộ giữa các tab cùng website. Nút **Khôi phục mặc định** đưa giao diện về Slate & Emerald. Phần xem trước dùng dữ liệu minh họa.

## Telemetry ESP32

Endpoint:

~~~text
POST /quan-ly-dien-nang/backend/api/ingest.php
Content-Type: application/json
X-Device-Token: demo-P101-token
~~~

Payload mẫu:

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

Token demo có dạng demo-{ROOM_CODE}-token, ví dụ demo-P201-token. Đây chỉ là token phục vụ trình diễn; khi triển khai thực tế cần tạo token ngẫu nhiên riêng cho từng thiết bị và chỉ lưu SHA-256 trong bảng devices.

Topic MQTT đề xuất:

~~~text
campus/{building}/{room}/telemetry
~~~

## API

| Endpoint | Chức năng |
|---|---|
| GET backend/api/live_metrics.php | Trạng thái mới nhất của mọi phòng |
| GET backend/api/get_power_data.php | Chuỗi thời gian raw, 5 phút, giờ, ngày hoặc tháng |
| GET backend/api/get_anomalies.php | Danh sách bất thường |
| POST backend/api/get_anomalies.php | Xác nhận một cảnh báo |
| POST backend/api/ingest.php | Nhận telemetry đã xác thực từ thiết bị |

Ví dụ truy vấn:

~~~text
backend/api/get_power_data.php?room_id=1&interval=hourly&from=2026-11-01&to=2026-11-11
~~~

## Phát hiện bất thường

Pipeline hybrid-v1 kết hợp:

- Vượt rooms.max_power
- Tăng tải đột ngột so với mẫu trước
- Rolling Z-score trên cửa sổ gần nhất
- Tải cao ban đêm đối với phòng học/phòng máy
- Khoảng trống telemetry dài hơn chu kỳ dự kiến

Các ngưỡng nằm trong bảng settings (có thể chỉnh trực tiếp tại `index.php?page=settings`). Endpoint ingestion chạy phát hiện theo thời gian thực; script batch dùng để quét lại dữ liệu lịch sử:

~~~powershell
php backend/scripts/detect_anomalies.php --days=7
~~~

## Tổng hợp dữ liệu

Các bảng room_statistics_hourly, room_statistics_daily và room_statistics_monthly giúp báo cáo không phải quét toàn bộ telemetry. Chạy thủ công:

~~~powershell
php backend/scripts/aggregate.php --days=90
~~~

Trong môi trường thật nên đặt lịch:

- Mỗi 5 phút: kiểm tra thiết bị mất dữ liệu.
- Mỗi giờ: làm mới hourly và chạy detection.
- Mỗi ngày: làm mới daily.
- Ngày đầu tháng: làm mới monthly.

Các thao tác tổng hợp sử dụng upsert nên có thể chạy lại an toàn.

## Cấu trúc chính

Hệ thống được tổ chức theo 3 thư mục lớn (`backend/`, `frontend/`, `database/`) kết hợp mô hình MVC và kiến trúc 3 lớp:

~~~text
index.php                    Front Controller (điểm vào duy nhất cho giao diện web)
backend/
  bootstrap.php              Nạp cấu hình, helper và autoloader OOP
  config/                    database.php (Singleton PDO), routes.php (định tuyến URL)
  core/                      BaseController, BaseModel, Router
  controllers/               Dashboard, Room, Anomaly, Report, Settings, Theme, Api
  models/                    RoomModel, PowerReadingModel, AnomalyModel, SettingModel
  services/                  AnomalyDetectorService (Z-score), AggregationService
  includes/                  Hàm tiện ích dùng chung & wrapper tương thích
  api/                       REST ingestion và query JSON
  scripts/                   Simulator và batch jobs (CLI)
frontend/
  views/                     Layouts (header, footer) và giao diện từng trang
  assets/                    CSS, Three.js dashboard, biểu đồ báo cáo, theme JS
database/
  database.sql               Lược đồ CSDL quan hệ cùng dữ liệu cấu hình mẫu
tests/
  theme.test.cjs             Kiểm thử tự động giao diện (node --test)
~~~

## Lưu ý phần cứng

Clamp SCT-013 chỉ đo dòng điện. Để đo công suất tác dụng và kWh chính xác, nên dùng module đo cách ly như PZEM-004T, ATM90E32 hoặc ADE7953. Không nối điện lưới trực tiếp vào ADC của ESP32.
