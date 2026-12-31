<?php
// Check every protected end-user request so deleted accounts lose session access.
if (($_SESSION['account_type'] ?? '') === 'user') {
    require_once __DIR__ . '/DBconnect.php';
    $id = (int) ($_SESSION['user_id'] ?? 0);
    $stmt = $conn->prepare('SELECT ID FROM End_User WHERE ID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->store_result();
    $exists = $id > 0 && $stmt->num_rows === 1;
    $stmt->close();
    if (!$exists) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['login_error'] = 'This account no longer exists.';
        header('Location: index.php');
        exit;
    }
}
