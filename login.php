<?php
session_start();

if (isset($_POST['user_id'], $_POST['password'])) {
    $userId = is_string($_POST['user_id']) ? trim($_POST['user_id']) : '';
    $submittedPassword = is_string($_POST['password']) ? $_POST['password'] : '';
    $accountRestricted = false;

    if (ctype_digit($userId) && $submittedPassword !== '') {
        require __DIR__ . '/DBconnect.php';

        $numericUserId = (int) $userId;
        $accountTables = [
            ['table' => 'End_User', 'role' => 'user', 'restricted' => true],
            ['table' => 'Admin', 'role' => 'admin', 'restricted' => false],
        ];

        foreach ($accountTables as $account) {
            $columns = $account['restricted'] ? '`password`, `is_restricted`' : '`password`';
            $query = 'SELECT ' . $columns . ' FROM `' . $account['table'] . '` WHERE `ID` = ?';
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param('i', $numericUserId);
                $stmt->execute();
                if ($account['restricted']) {
                    $stmt->bind_result($storedPassword, $isRestricted);
                } else {
                    $stmt->bind_result($storedPassword);
                    $isRestricted = 0;
                }

                if ($stmt->fetch()) {
                    // Support password_hash() values and existing plaintext values.
                    $passwordIsValid = password_verify($submittedPassword, $storedPassword)
                        || hash_equals((string) $storedPassword, $submittedPassword);
                    if ($passwordIsValid && (int) $isRestricted === 1) {
                        $accountRestricted = true;
                    } elseif ($passwordIsValid) {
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
            if ($accountRestricted) {
                break;
            }
        }
        $conn->close();
    }

    if (!empty($success)) {
        header('Location: home.php');
        exit;
    }
    if ($accountRestricted) {
        $_SESSION['login_error'] = 'This end user account is restricted. Contact an administrator.';
        header('Location: index.php#signin');
        exit;
    }
}

$_SESSION['login_error'] = 'The User ID or Password is wrong';
header('Location: index.php');
exit;
?>
