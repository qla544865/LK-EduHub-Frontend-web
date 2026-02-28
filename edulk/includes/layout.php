<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

function nav_item(string $label, string $href, bool $on): string {
  $cls = $on ? 'nav-item active' : 'nav-item';
  return "<a class='{$cls}' href='" . h(url($href)) . "'>" . h($label) . "</a>";
}

function page_header(string $title, array $opts = []): void {
  global $APP_NAME, $APP_PRIMARY, $APP_PRIMARY_2;
  $user = current_user();
  $f = flash_get();
  $active = $opts['active'] ?? '';
  $full = $title ? ($title . ' • ' . $APP_NAME) : $APP_NAME;

  echo "<!doctype html><html lang='vi'><head>";
  echo "<meta charset='utf-8'/><meta name='viewport' content='width=device-width, initial-scale=1'/>";
  echo "<title>" . h($full) . "</title>";

  echo "<style>
:root{
  --p:" . h($APP_PRIMARY) . ";
  --p2:" . h($APP_PRIMARY_2) . ";
  --bg:#f6f9ff;
  --card:#ffffff;
  --txt:#0f172a;
  --muted:#475569;
  --bd:rgba(15,23,42,.12);
  --ring:rgba(22,100,255,.18);
  --shadow:0 18px 45px rgba(2,6,23,.10);
  --r:18px;
}
*{box-sizing:border-box}
html,body{height:100%}
body{
  margin:0;
  font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial;
  background:
    radial-gradient(900px 500px at 15% 10%, rgba(44,179,255,.20), transparent 60%),
    radial-gradient(1000px 600px at 90% 0%, rgba(22,100,255,.12), transparent 58%),
    var(--bg);
  color:var(--txt);
}
a{color:var(--p);text-decoration:none}
a:hover{opacity:.92}

button:disabled,input:disabled,select:disabled{opacity:.55;cursor:not-allowed}
.btn:disabled{box-shadow:none}
.container{max-width:1120px;margin:0 auto;padding:18px 18px 36px}
.topbar{
  position:sticky;top:0;z-index:50;
  background:rgba(246,249,255,.82);
  backdrop-filter: blur(10px);
  border-bottom:1px solid rgba(15,23,42,.10);
}
.topbar-inner{max-width:1120px;margin:0 auto;padding:12px 18px;display:flex;align-items:center;gap:12px}
.brand{display:flex;align-items:center;gap:10px;font-weight:900;letter-spacing:.2px}
.logo{
  width:38px;height:38px;border-radius:14px;
  background:linear-gradient(135deg,var(--p),var(--p2));
  box-shadow:0 14px 30px rgba(22,100,255,.22);
}
.nav{margin-left:auto;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.nav-item{
  padding:9px 12px;border-radius:999px;
  border:1px solid rgba(15,23,42,.10);
  background:rgba(255,255,255,.75);
  font-weight:800;font-size:13px;color:rgba(15,23,42,.78);
}
.nav-item.active{
  color:var(--p);
  border-color:rgba(22,100,255,.30);
  background:rgba(22,100,255,.08);
}
.userbox{display:flex;align-items:center;gap:10px;margin-left:10px}
.badge{
  font-size:12px;font-weight:900;
  padding:6px 10px;border-radius:999px;
  background:rgba(44,179,255,.14);
  border:1px solid rgba(44,179,255,.28);
  color:#035d8d;
}
.btn{
  display:inline-flex;align-items:center;justify-content:center;gap:8px;
  border:none;cursor:pointer;
  border-radius:14px;padding:10px 14px;
  font-weight:900;
  color:white;
  background:linear-gradient(135deg,var(--p),var(--p2));
  box-shadow:0 16px 30px rgba(22,100,255,.20);
}
.btn:hover{filter:saturate(1.05)}
.btn:active{transform:translateY(1px)}
.btn.ghost{
  color:rgba(15,23,42,.82);
  background:rgba(255,255,255,.85);
  border:1px solid rgba(15,23,42,.12);
  box-shadow:none;
}
.btn.danger{background:linear-gradient(135deg,#ff3b6b,#ff9b3b)}
.h1{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin:18px 0 14px}
.h1 h1{margin:0;font-size:28px;letter-spacing:-.5px}
.sub{color:var(--muted);font-size:14px;margin-top:6px}
.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:14px}
.card{
  grid-column:span 12;
  background:var(--card);
  border:1px solid rgba(15,23,42,.10);
  border-radius:var(--r);
  box-shadow:var(--shadow);
  overflow:hidden;
}
.card .hd{padding:14px 16px;border-bottom:1px solid rgba(15,23,42,.08);display:flex;align-items:center;justify-content:space-between;gap:10px}
.card .bd{padding:16px}
.row{display:flex;gap:10px;flex-wrap:wrap}
.field{display:flex;flex-direction:column;gap:6px;min-width:180px;flex:1}
label{font-size:12px;color:rgba(15,23,42,.65);font-weight:900}
input,select,textarea{
  padding:11px 12px;border-radius:14px;
  border:1px solid rgba(15,23,42,.16);
  background:white;color:var(--txt);
  outline:none;
}
input:focus,select:focus,textarea:focus{
  border-color:rgba(22,100,255,.45);
  box-shadow:0 0 0 4px var(--ring);
}
.table{width:100%;border-collapse:separate;border-spacing:0 10px}
.table th{font-size:12px;text-align:left;color:rgba(15,23,42,.55);font-weight:900;padding:0 10px}
.table td{padding:12px 10px;background:white;border:1px solid rgba(15,23,42,.10)}
.table tr td:first-child{border-radius:14px 0 0 14px}
.table tr td:last-child{border-radius:0 14px 14px 0}
.chip{font-size:12px;font-weight:900;padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,.12);background:rgba(15,23,42,.03);color:rgba(15,23,42,.75)}
.chip.ok{border-color:rgba(34,197,94,.30);background:rgba(34,197,94,.10);color:#0f5a2a}
.chip.good{background:#eafff1;border:1px solid rgba(22,163,74,.25);color:#166534;}
.chip.warn{border-color:rgba(245,158,11,.35);background:rgba(245,158,11,.12);color:#7a4b00}
.chip.bad{border-color:rgba(239,68,68,.30);background:rgba(239,68,68,.10);color:#7a0b0b}
.notice{margin:14px 0}
@media (max-width:560px){.nav{display:none}}
</style>";

  echo "<script>window.APP_BASE=" . json_encode(base_path()) . ";</script>";
  echo "</head><body>";

  echo "<div class='topbar'><div class='topbar-inner'>";
  echo "<div class='brand'><div class='logo'></div><div>" . h($APP_NAME) . "</div></div>";

  if ($user) {
    echo "<div class='nav'>";
    echo nav_item('Tuần', '/public/weeks.php', $active === 'weeks');
    echo nav_item('Lớp', '/public/classes.php', $active === 'classes');
    echo nav_item('Xếp hạng', '/public/leaderboard.php', $active === 'leaderboard');
    echo nav_item('Biểu đồ', '/public/charts.php', $active === 'charts');
    // Điểm danh
    // - Lớp trưởng: được điểm danh (attendance.php)
    // - Admin: chỉ xem + đặt deadline + sinh phạt (attendance_admin.php)
    if (function_exists('has_role') && has_role('ADMIN')) {
      echo nav_item('Điểm danh', '/public/attendance_admin.php', $active === 'attendance');
    } else if (function_exists('has_role') && has_role('CLASS_LEADER')) {
      echo nav_item('Điểm danh', '/public/attendance.php', $active === 'attendance');
    }
    // Duyệt: ADMIN only
    if (function_exists('has_role') && has_role('ADMIN')) {
      echo nav_item('Duyệt', '/public/approvals.php', $active === 'approvals');
    }
    echo "</div>";

    echo "<div class='userbox'>";
    echo "<div class='badge'>" . h($user['username']) . " • " . h($user['role']) . "</div>";
    echo "<a class='btn ghost' href='" . h(url('/public/logout.php')) . "'>Đăng xuất</a>";
    echo "</div>";
  }

  echo "</div></div>";

  echo "<div class='container'>";

  if ($f) {
    $type = $f['type'] ?? 'info';
    $cls = 'chip';
    if ($type === 'success') $cls .= ' ok';
    else if ($type === 'warning') $cls .= ' warn';
    else if ($type === 'danger') $cls .= ' bad';
    echo "<div class='notice'><span class='{$cls}'>" . h($f['msg'] ?? '') . "</span></div>";
  }
}

function page_footer(): void {
  echo "</div></body></html>";
}
