<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

function auth_start(): void {
  ensure_session();
}

function is_logged_in(): bool {
  auth_start();
  return !empty($_SESSION['user_id']);
}

function require_login(): void {
  if (!is_logged_in()) {
    flash_set('warning', 'Vui lòng đăng nhập trước.');
    redirect('/public/login.php');
  }
}

function current_user(): ?array {
  auth_start();
  if (empty($_SESSION['user_id'])) return null;
  return [
    'user_id' => (int)$_SESSION['user_id'],
    'username' => (string)($_SESSION['username'] ?? ''),
    'role' => (string)($_SESSION['role'] ?? 'Admin'),
  ];
}

// ------------------------------
// Roles helpers
// ------------------------------
function user_role(): string {
  $u = current_user();
  return strtoupper((string)($u['role'] ?? 'ADMIN'));
}

function has_role(string ...$roles): bool {
  $r = user_role();
  foreach ($roles as $x) {
    if ($r === strtoupper(trim($x))) return true;
  }
  return false;
}

function require_role(string ...$roles): void {
  if (!has_role(...$roles)) {
    flash_set('danger','Bạn không có quyền truy cập trang này.');
    redirect('/public/index.php');
  }
}

// Resolve which class a user is allowed to operate on (attendance/score)
// - ADMIN: any (returns null)
// - HOMEROOM_TEACHER: the class where classes.homeroom_teacher_id = user_id
// - CLASS_LEADER: the class where students.user_id = user_id (assume 1 class)
function user_scoped_class_id(): ?int {
  $u = current_user();
  if (!$u) return null;
  $uid = (int)$u['user_id'];
  $role = user_role();
  if ($role === 'ADMIN') return null;

  if ($role === 'HOMEROOM_TEACHER') {
    $row = one('SELECT class_id FROM classes WHERE homeroom_teacher_id=:u ORDER BY class_id LIMIT 1', [':u'=>$uid]);
    return $row ? (int)$row['class_id'] : null;
  }

  if ($role === 'CLASS_LEADER') {
    $row = one('SELECT class_id FROM students WHERE user_id=:u ORDER BY student_id LIMIT 1', [':u'=>$uid]);
    return $row ? (int)$row['class_id'] : null;
  }

  return null;
}

function login_attempt(string $username, string $password): bool {
  $u = one('SELECT user_id, username, password_hash, role, status FROM users WHERE username = :u LIMIT 1', [':u' => $username]);
  if (!$u) return false;
  if (($u['status'] ?? 'ACTIVE') !== 'ACTIVE') return false;

  $stored = (string)$u['password_hash'];
  $ok = false;

  // 1) Cho phép "password_hash" lưu plain (vì schema m có UPDATE password_hash='123456')
  if (hash_equals($stored, $password)) {
    $ok = true;
  }

  // 2) Nếu stored là hash (bcrypt/argon), hỗ trợ password_verify
  if (!$ok) {
    $info = password_get_info($stored);
    if (!empty($info['algo'])) {
      $ok = password_verify($password, $stored);
    }
  }

  if (!$ok) return false;

  auth_start();
  $_SESSION['user_id'] = (int)$u['user_id'];
  $_SESSION['username'] = (string)$u['username'];
  $_SESSION['role'] = (string)$u['role'];
  return true;
}

function logout_now(): void {
  auth_start();
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
  }
  session_destroy();
}
