<?php
// EDULK Thi Đua - Config (PostgreSQL)

$host   = "localhost";
$port   = 5432;
$dbname = "edulk"; // Tên DB (edulk / exam ...)
$user   = "postgres";
$pass   = "!xNq!TRWY.AuD9U";

// Nếu m đặt project trong: htdocs/edulk/... thì base path là /edulk
// Nếu chạy ở root domain (/) thì để "".
$APP_BASE_PATH = "/edulk";

// Base score cho mỗi lớp mỗi tuần
$THIDUA_BASE_SCORE = 100;

// Attendance deadline (local time). After this time, classes that haven't submitted
// attendance can be penalized (pending -> admin approve).
// Format: 'HH:MM' (24h)
$ATTENDANCE_DEADLINE = '07:30';

// App
$APP_NAME = "EDULK Thi Đua";
$APP_PRIMARY = "#1664ff"; // xanh dương
$APP_PRIMARY_2 = "#2cb3ff"; // xanh nhạt

// Prod default
$APP_DEBUG = false;

// Uploads (evidence)
// Files will be stored under: /edulk/uploads/records/{record_id}/...
$UPLOAD_DIR = __DIR__ . '/../uploads';
