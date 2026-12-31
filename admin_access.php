<?php
if (($_SESSION['account_type'] ?? '') !== 'admin' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    http_response_code(403);
    exit('Admins only. Please log in.');
}
$_SESSION['admin_form_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['admin_form_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['admin_form_token'], $token)) {
        http_response_code(400);
        exit('Invalid request.');
    }
}
