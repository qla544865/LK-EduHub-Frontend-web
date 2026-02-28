<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

if (is_logged_in()) redirect('/public/weeks.php');
redirect('/public/login.php');
