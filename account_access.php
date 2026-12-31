<?php
// Invalidate sessions when an administrator deletes the end-user account.
if (($_SESSION['account_type'] ?? '') === 'user' && (int) ($_SESSION['user_id'] ?? 0) > 0) {
    require_once __DIR__ . '/DBconnect.php';
    $accountId = (int) $_SESSION['user_id'];
    $accountCheck = $conn->prepare('SELECT ID FROM End_User WHERE ID = ?');
    $accountCheck->bind_param('i', $accountId);
    $accountCheck->execute();
    $accountCheck->store_result();
    $accountExists = $accountCheck->num_rows > 0;
    $accountCheck->close();
    if (!$accountExists) {
        unset($_SESSION['user_id'], $_SESSION['account_type']);
        session_regenerate_id(true);
        $_SESSION['login_error'] = 'This account no longer exists.';
        header('Location: index.php');
        exit;
    }
}
