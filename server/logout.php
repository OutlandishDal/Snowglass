<?php
require __DIR__ . '/inc/bootstrap.php';
check_csrf();
start_session();
$_SESSION = [];
session_destroy();
redirect('login.php');
