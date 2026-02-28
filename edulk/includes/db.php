<?php
require_once __DIR__ . '/config.php';

/**
 * PDO Postgres singleton
 */
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;

  global $host, $port, $dbname, $user, $pass;
  $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};options='--client_encoding=UTF8'";

  $pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);

  return $pdo;
}

/**
 * Bind param đúng kiểu để Postgres khỏi “ambiguous parameter”
 */
function bind_params(PDOStatement $stmt, array $params): void {
  foreach ($params as $k => $v) {
    // đảm bảo placeholder luôn có dấu :
    $key = is_int($k) ? $k + 1 : (str_starts_with((string)$k, ':') ? (string)$k : ':' . (string)$k);

    if ($v === null) {
      $stmt->bindValue($key, null, PDO::PARAM_NULL);
      continue;
    }

    if (is_bool($v)) {
      $stmt->bindValue($key, $v, PDO::PARAM_BOOL);
      continue;
    }

    // int thật sự
    if (is_int($v)) {
      $stmt->bindValue($key, $v, PDO::PARAM_INT);
      continue;
    }

    // numeric string kiểu "100" => ép int để khỏi bị hiểu text
    if (is_string($v) && preg_match('/^-?\d+$/', $v)) {
      $stmt->bindValue($key, (int)$v, PDO::PARAM_INT);
      continue;
    }

    // float (PDO không có PARAM_FLOAT) => bind string nhưng OK vì là số có dấu chấm
    if (is_float($v)) {
      $stmt->bindValue($key, (string)$v, PDO::PARAM_STR);
      continue;
    }

    // còn lại
    $stmt->bindValue($key, (string)$v, PDO::PARAM_STR);
  }
}

/**
 * Helper chạy query có params
 */
function q(string $sql, array $params = []): PDOStatement {
  $stmt = db()->prepare($sql);

  if (!empty($params)) {
    bind_params($stmt, $params);
  }

  $stmt->execute();
  return $stmt;
}

/**
 * Fetch 1 dòng
 */
function one(string $sql, array $params = []): ?array {
  $row = q($sql, $params)->fetch();
  return $row ?: null;
}

/**
 * Fetch nhiều dòng
 */
function all_rows(string $sql, array $params = []): array {
  return q($sql, $params)->fetchAll();
}
