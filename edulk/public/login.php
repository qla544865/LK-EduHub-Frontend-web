<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

if (is_logged_in()) redirect('/public/weeks.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $password = trim($_POST['password'] ?? '');

  if ($username === '' || $password === '') {
    flash_set('warning', 'Vui lòng nhập đầy đủ tài khoản và mật khẩu.');
  } else if (login_attempt($username, $password)) {
    flash_set('success', 'Đăng nhập thành công.');
    redirect('/public/weeks.php');
  } else {
    flash_set('danger', 'Sai tài khoản hoặc mật khẩu.');
  }
}

page_header('Đăng nhập');
?>

<div class="grid">
  <div class="card" style="grid-column:span 12;max-width:560px;margin:0 auto">
    <div class="hd">
      <div>
        <div style="font-weight:900;font-size:18px">Đăng nhập</div>
        <div class="muted" style="font-size:13px;margin-top:4px">Đăng nhập để sử dụng hệ thống chấm thi đua.</div>
      </div>
      <span class="chip ok">EDULK</span>
    </div>
    <div class="bd">
      <form method="post">
        <div class="row">
          <div class="field">
            <label>Username</label>
            <input name="username" placeholder="Tên đăng nhập" autocomplete="username" required>
          </div>
          <div class="field">
            <label>Password</label>
            <input type="password" name="password" placeholder="••••••" autocomplete="current-password" required>
          </div>
        </div>
        <div class="row" style="margin-top:14px">
          <button class="btn" type="submit">Vào chấm thi đua</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php page_footer(); ?>
