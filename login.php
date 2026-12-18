<?php
session_start();

if (isset($_POST['user_id'], $_POST['password'])) {
    $userId = is_string($_POST['user_id']) ? trim($_POST['user_id']) : '';
    $submittedPassword = is_string($_POST['password']) ? $_POST['password'] : '';

    if (ctype_digit($userId) && $submittedPassword !== '') {
        require __DIR__ . '/DBconnect.php';

        $numericUserId = (int) $userId;
        $accountTables = [
            ['table' => 'end user', 'role' => 'user'],
            ['table' => 'Admin', 'role' => 'admin'],
        ];

        foreach ($accountTables as $account) {
            $query = 'SELECT `password` FROM `' . $account['table'] . '` WHERE `ID` = ?';
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param('i', $numericUserId);
                $stmt->execute();
                $stmt->bind_result($storedPassword);

                if ($stmt->fetch()) {
                    // Support password_hash() values and existing plaintext values.
                    $passwordIsValid = password_verify($submittedPassword, $storedPassword)
                        || hash_equals((string) $storedPassword, $submittedPassword);
                    if ($passwordIsValid) {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $numericUserId;
                        $_SESSION['account_type'] = $account['role'];
                        $success = true;
                    }
                }
                $stmt->close();
            }
            if (!empty($success)) {
                break;
            }
        }
        $conn->close();
    }

    if (!empty($success)) {
        header('Location: home.php');
        exit;
    }
}

$_SESSION['login_error'] = 'The User ID or Password is wrong';
header('Location: index.php');
exit;
?>
