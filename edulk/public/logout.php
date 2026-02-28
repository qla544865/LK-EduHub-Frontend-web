<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

logout_now();
flash_set('success', 'Đã đăng xuất.');
redirect('/public/login.php');
