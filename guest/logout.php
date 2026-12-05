<?php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GuestAuth.php';

GuestAuth::logout();
header('Location: ' . BASE_URL . '/guest/login.php');
exit;
