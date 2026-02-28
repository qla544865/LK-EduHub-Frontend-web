<?php

require_once __DIR__ . '/config.php';

function h($s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function ensure_session(): void {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
  }
}

function base_path(): string {
  global $APP_BASE_PATH;
  $bp = $APP_BASE_PATH ?? '';
  if ($bp === '/') $bp = '';
  return rtrim($bp, '/');
}

function url(string $path): string {
  $bp = base_path();
  if ($path === '') return $bp ?: '/';
  // absolute url
  if (preg_match('#^https?://#i', $path)) return $path;
  if ($path[0] !== '/') $path = '/' . $path;
  return ($bp ? $bp : '') . $path;
}

function redirect(string $path): void {
  header('Location: ' . url($path));
  exit;
}

function flash_set(string $type, string $msg): void {
  ensure_session();
  $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array {
  ensure_session();
  if (empty($_SESSION['flash'])) return null;
  $f = $_SESSION['flash'];
  unset($_SESSION['flash']);
  return $f;
}

function auto_close_expired_weeks(): void {
  // Auto khóa các tuần đã qua hạn (end_date < hôm nay)
  try {
    q("UPDATE thi_dua_weeks SET status='CLOSED' WHERE end_date < CURRENT_DATE AND status='OPEN'");
  } catch (Throwable $e) {
    // ignore
  }
}

function week_is_locked(array $week): bool {
  $status = strtoupper((string)($week['status'] ?? ''));
  if ($status !== 'OPEN') return true;

  $end = $week['end_date'] ?? null;
  if (!$end) return false;

  try {
    $today = new DateTimeImmutable('today');
    $endDate = new DateTimeImmutable((string)$end);
    // nếu hôm nay đã qua end_date => lock
    return $today > $endDate;
  } catch (Throwable $e) {
    return false;
  }
}

// ------------------------------
// Attendance helpers
// ------------------------------
// App settings (stored in DB)
function app_setting_get(string $key, ?string $default = null): ?string {
  try {
    $row = one('SELECT value FROM app_settings WHERE key=:k', [':k'=>$key]);
    if (!$row) return $default;
    $v = (string)($row['value'] ?? '');
    return $v === '' ? $default : $v;
  } catch (Throwable $e) {
    return $default;
  }
}

function app_setting_set(string $key, string $value): void {
  // upsert
  q(
    "INSERT INTO app_settings(key, value) VALUES (:k,:v)
     ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value, updated_at=NOW()",
    [':k'=>$key, ':v'=>$value]
  );
}

function attendance_deadline_str(): string {
  // DB override > config fallback
  global $ATTENDANCE_DEADLINE;
  $v = app_setting_get('attendance_deadline', trim((string)$ATTENDANCE_DEADLINE));
  $v = trim((string)$v);
  if (!preg_match('/^\d{2}:\d{2}$/', $v)) $v = '07:30';
  return $v;
}

function today_ymd(): string {
  return (new DateTime('now'))->format('Y-m-d');
}

function attendance_deadline_ts(string $dateYmd): int {
  $hm = attendance_deadline_str();
  $dt = new DateTime($dateYmd . ' ' . $hm . ':00');
  return $dt->getTimestamp();
}

function attendance_deadline_passed(string $dateYmd): bool {
  return time() >= attendance_deadline_ts($dateYmd);
}

function get_category_id_by_name(string $name): ?int {
  static $cache = [];
  if (isset($cache[$name])) return $cache[$name];
  $row = one('SELECT category_id FROM thi_dua_categories WHERE name=:n LIMIT 1', [':n'=>$name]);
  $cache[$name] = $row ? (int)$row['category_id'] : null;
  return $cache[$name];
}

// Create a PENDING class penalty if a class hasn't submitted attendance after deadline.
// Safe to call repeatedly.
function ensure_attendance_missing_penalty(int $class_id, int $week_id, string $dateYmd): void {
  // category name must exist in sample_data.sql / migrations
  $catId = get_category_id_by_name('Điểm danh: Không điểm danh');
  if (!$catId) return;

  // avoid duplicates: 1 penalty per class per date
  $exists = one(
    "SELECT r.record_id
     FROM thi_dua_records r
     WHERE r.class_id=:c AND r.week_id=:w AND r.category_id=:cat
       AND (r.description = :d OR r.description ILIKE :dlike)
     LIMIT 1",
    [':c'=>$class_id, ':w'=>$week_id, ':cat'=>$catId, ':d'=>'Ngày '.$dateYmd, ':dlike'=>'%'.$dateYmd.'%']
  );
  if ($exists) return;

  q(
    "INSERT INTO thi_dua_records(student_id, class_id, category_id, score_snapshot, description, status, week_id, created_by)
     SELECT NULL, :c, :cat, (SELECT score FROM thi_dua_categories WHERE category_id=:cat), :desc, 'PENDING', :w, NULL",
    [':c'=>$class_id, ':cat'=>$catId, ':desc'=>'Ngày '.$dateYmd, ':w'=>$week_id]
  );
}

function require_week_open(array $week, string $redirectTo = '/public/weeks.php'): void {
  if (week_is_locked($week)) {
    flash_set('warning', 'Tuần này đã khóa (hết hạn hoặc đã đóng). Không thể chỉnh sửa.');
    redirect($redirectTo);
  }
}

// ---------- Upload evidence ----------
function ensure_dir(string $dir): void {
  if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
  }
}

// Save uploaded files as attachments for a record
// Returns array of saved URLs
function save_record_attachments(int $record_id, array $files, string $source = 'web'): array {
  global $UPLOAD_DIR, $APP_BASE_PATH;

  if ($record_id <= 0) return [];
  if (empty($files) || empty($files['name'])) return [];

  $saved = [];
  $baseFs = rtrim($UPLOAD_DIR, '/');
  $recordFs = $baseFs . '/records/' . $record_id;
  ensure_dir($recordFs);

  $names = is_array($files['name']) ? $files['name'] : [$files['name']];
  $tmps  = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
  $errs  = is_array($files['error']) ? $files['error'] : [$files['error']];
  $types = is_array($files['type']) ? $files['type'] : [$files['type']];

  for ($i=0; $i<count($names); $i++) {
    if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
    $orig = (string)($names[$i] ?? 'file');
    $tmp  = (string)($tmps[$i] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) continue;

    // sanitize filename
    $safe = preg_replace('/[^a-zA-Z0-9._-]+/u', '_', $orig);
    $safe = trim($safe, '_');
    if ($safe === '') $safe = 'evidence';
    $ext = pathinfo($safe, PATHINFO_EXTENSION);
    $stem = pathinfo($safe, PATHINFO_FILENAME);
    $final = $stem . '_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)),0,8);
    if ($ext) $final .= '.' . $ext;

    $dest = $recordFs . '/' . $final;
    if (!move_uploaded_file($tmp, $dest)) continue;

    $url = rtrim($APP_BASE_PATH, '/') . '/uploads/records/' . $record_id . '/' . $final;
    $saved[] = ['url'=>$url, 'type'=>$types[$i] ?? null, 'source'=>$source];
  }

  return $saved;
}
