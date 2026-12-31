<?php
session_start();

// Only log out on a form submitted from the profile page.
$token = $_POST['token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token)
    || !hash_equals($_SESSION['profile_token'] ?? '', $token) || $token === '') {
    header('Location: index.php');
    exit;
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
}
session_destroy();
header('Location: index.php');
exit;
