<?php
session_start();
require __DIR__ . '/DBconnect.php';
require_once __DIR__ . '/recovery_sms.php';
$_SESSION['recovery_csrf'] ??= bin2hex(random_bytes(32));
$countries = ['880' => 'Bangladesh', '91' => 'India', '92' => 'Pakistan', '1' => 'US / Canada', '44' => 'United Kingdom', '971' => 'United Arab Emirates'];
$message = '';
$stage = 'phone';
if (($_SESSION['recovery_verified']['expires'] ?? 0) > time()) {
    $stage = 'reset';
} elseif (($_SESSION['recovery_challenge']['expires'] ?? 0) > time() && ($_SESSION['recovery_challenge']['attempts'] ?? 5) < 5) {
    $stage = 'code';
} else {
    unset($_SESSION['recovery_challenge'], $_SESSION['recovery_verified']);
}
function recovery_escape($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['recovery_csrf'], $token)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'restart') {
        unset($_SESSION['recovery_challenge'], $_SESSION['recovery_verified']);
        $stage = 'phone';
    } elseif ($action === 'send' && $stage === 'phone') {
        $country = is_string($_POST['country'] ?? null) ? $_POST['country'] : '';
        $raw = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
        $type = $_POST['account_type'] ?? '';
        $tables = ['user' => 'End_User', 'admin' => 'Admin'];
        $digits = preg_replace('/[\s()-]/', '', $raw);
        if (!isset($countries[$country]) || !is_string($type) || !isset($tables[$type]) || !preg_match('/^\+?\d{7,15}$/', $digits)) {
            $message = 'Select a country and enter a valid phone number.';
        } else {
            $national = ltrim($digits, '+');
            $national = str_starts_with($digits, '+')
                ? (str_starts_with($national, $country) ? substr($national, strlen($country)) : '')
                : preg_replace('/^0/', '', $national);
            $phone = '+' . $country . $national;
            if ($national === '' || !preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
                $message = 'Enter a valid number for the selected country.';
            } else {
                $local = $country === '880' ? '0' . $national : $phone;
                $table = $tables[$type];
                $lookup = $conn->prepare("SELECT ID FROM `$table` WHERE phone IN (?, ?) LIMIT 2");
                $lookup->bind_param('ss', $phone, $local);
                $lookup->execute();
                $matches = $lookup->get_result()->fetch_all(MYSQLI_ASSOC);
                $lookup->close();
                if (!$matches) {
                    $message = 'This number does not have an existing account.';
                } elseif (count($matches) !== 1) {
                    $message = 'This number matches multiple accounts. Contact support.';
                } else {
                    $window = $_SESSION['recovery_window'] ?? ['start' => time(), 'count' => 0];
                    if (time() - $window['start'] >= 900) { $window = ['start' => time(), 'count' => 0]; }
                    if ($window['count'] >= 3) {
                        $message = 'Too many requests. Try again in 15 minutes.';
                    } else {
                        $window['count']++;
                        $_SESSION['recovery_window'] = $window;
                        $code = (string) random_int(100000, 999999);
                        if (send_recovery_sms($phone, $code)) {
                            $_SESSION['recovery_challenge'] = ['type' => $type, 'id' => (int) $matches[0]['ID'],
                                'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + 600, 'attempts' => 0];
                            $stage = 'code';
                            $message = 'Verification code sent by SMS.';
                        } else {
                            $message = 'SMS could not be sent. Check SMS configuration or try again later.';
                        }
                    }
                }
            }
        }
    } elseif ($action === 'verify' && $stage === 'code') {
        $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        $_SESSION['recovery_challenge']['attempts']++;
        $challenge = $_SESSION['recovery_challenge'];
        if (preg_match('/^\d{6}$/', $code) && password_verify($code, $challenge['hash'])) {
            session_regenerate_id(true);
            $_SESSION['recovery_verified'] = ['type' => $challenge['type'], 'id' => $challenge['id'], 'expires' => time() + 600];
            unset($_SESSION['recovery_challenge']);
            $stage = 'reset';
        } elseif ($challenge['attempts'] >= 5) {
            unset($_SESSION['recovery_challenge']);
            $stage = 'phone';
            $message = 'Too many attempts. Request a new code.';
        } else { $message = 'Incorrect verification code.'; }
    } elseif ($action === 'reset' && $stage === 'reset') {
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
        $verified = $_SESSION['recovery_verified'];
        if (strlen($password) < 8 || $password !== $confirm || strlen($password) > 72) {
            $message = 'Enter matching passwords between 8 and 72 bytes.';
        } else {
            $table = ['user' => 'End_User', 'admin' => 'Admin'][$verified['type']];
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE `$table` SET password = ? WHERE ID = ?");
            $stmt->bind_param('si', $hash, $verified['id']);
            $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            unset($_SESSION['recovery_verified']);
            session_regenerate_id(true);
            $stage = 'done';
            $message = $changed ? 'Password updated. You can now sign in.' : 'Account no longer exists.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Account recovery | FundPeer</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet"><link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>"></head>
<body class="home_page"><main class="landing_main app_main"><section class="signin_card">
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">?</span><div><h1>Account recovery</h1><p>Verify your phone number to recover your account.</p></div></div>
    <?php if ($message !== ''): ?><p role="status"><?= recovery_escape($message) ?></p><?php endif; ?>
    <form method="post" class="recovery_form">
        <input type="hidden" name="token" value="<?= recovery_escape($_SESSION['recovery_csrf']) ?>">
        <?php if ($stage === 'phone'): ?>
            <label for="account_type">Account type</label><select id="account_type" name="account_type"><option value="user">End user</option><option value="admin">Administrator</option></select>
            <label for="country">Country code</label><select id="country" name="country"><?php foreach ($countries as $dial => $name): ?><option value="<?= $dial ?>"><?= recovery_escape($name) ?> (+<?= $dial ?>)</option><?php endforeach; ?></select>
            <label for="phone">Phone number</label><input id="phone" name="phone" type="tel" autocomplete="tel-national" required>
            <button class="signin_button" name="action" value="send">Send verification code</button>
        <?php elseif ($stage === 'code'): ?>
            <label for="code">SMS verification code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            <button class="signin_button" name="action" value="verify">Verify code</button>
        <?php elseif ($stage === 'reset'): ?>
            <p>Your <?= $_SESSION['recovery_verified']['type'] === 'admin' ? 'administrator' : 'end user' ?> ID is <?= (int) $_SESSION['recovery_verified']['id'] ?>.</p>
            <label for="new_password">New password</label><input id="new_password" name="password" type="password" minlength="8" autocomplete="new-password" required>
            <label for="confirm">Confirm password</label><input id="confirm" name="confirm" type="password" minlength="8" autocomplete="new-password" required>
            <button class="signin_button" name="action" value="reset">Set new password</button>
        <?php endif; ?>
        <?php if ($stage === 'code' || $stage === 'reset'): ?><button class="btn_secondary" name="action" value="restart" formnovalidate>Start again</button><?php endif; ?>
    </form>
    <p class="signup_prompt"><a href="index.php#signin">Back to sign in</a></p>
</section></main></body></html>
