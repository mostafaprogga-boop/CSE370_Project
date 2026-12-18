<?php
session_start();

$errorMessage = '';
$success = false;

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
            if ($success) {
                break;
            }
        }
        $conn->close();
    }

    if (!$success) {
        $errorMessage = 'The User ID or Password is wrong';
    }
} else {
    $errorMessage = 'The User ID or Password is wrong';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <main class="landing_main">
        <section class="signin_card" aria-live="polite">
            <div class="signin_intro">
                <span class="signin_icon" aria-hidden="true"><?php echo $success ? '✓' : '!'; ?></span>
                <div>
                    <h1><?php echo $success ? 'Welcome to FundPeer' : 'Sign in failed'; ?></h1>
                    <p><?php echo $success ? 'You have signed in successfully.' : htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
            <?php if (!$success): ?>
                <a class="primary_action" href="index.php#signin">Try again <span aria-hidden="true">→</span></a>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
