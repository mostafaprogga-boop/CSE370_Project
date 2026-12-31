<?php
session_start();
$userId = is_string($_POST['user_id'] ?? null) ? trim($_POST['user_id']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$type = $_POST['account_type'] ?? '';
$tables = ['user' => 'End_User', 'admin' => 'Admin'];

if (ctype_digit($userId) && (int) $userId > 0 && $password !== '' && is_string($type) && isset($tables[$type])) {
    require __DIR__ . '/DBconnect.php';
    $id = (int) $userId;
    $table = $tables[$type];
    $stmt = $conn->prepare("SELECT `password` FROM `$table` WHERE `ID` = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->bind_result($stored);
    $found = $stmt->fetch();
    $stmt->close();
    $valid = $found && (password_verify($password, $stored)
        || (password_get_info($stored)['algo'] === null && hash_equals($stored, $password)));
    if ($valid) {
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $id, 'account_type' => $type];
        header('Location: home.php');
        exit;
    }
}
$_SESSION['login_error'] = 'The account type, ID or password is wrong.';
header('Location: index.php');
exit;
