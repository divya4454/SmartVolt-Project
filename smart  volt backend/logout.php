<?php
require_once __DIR__ . '/db.php';

auth_logout($_SESSION['access_token'] ?? null);

session_start();
set_flash('info', 'You have been logged out.');
redirect('login.php');
