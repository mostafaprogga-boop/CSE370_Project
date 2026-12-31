<?php
session_start();
require __DIR__ . '/DBconnect.php';
require_once __DIR__ . '/recovery_sms.php';
$_SESSION['recovery_csrf'] ??= bin2hex(random_bytes(32));
$countries = ['880' => 'Bangladesh', '91' => 'India', '92' => 'Pakistan', '1' => 'US / Canada', '44' => 'United Kingdom', '971' => 'United Arab Emirates'];
$message = '';
$stage = 'phone';
if (isset($_SESSION['recovery_verified']) && $_SESSION['recovery_verified']['expires'] > time()) {
    $stage = 'reset';
} elseif (isset($_SESSION['recovery_nonce']) && $_SESSION['recovery_nonce']['expires'] > time()) {
    $stage = 'code';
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
        unset($_SESSION['recovery_nonce'], $_SESSION['recovery_verified']);
        $stage = 'phone';
    } elseif ($action === 'send') {
        unset($_SESSION['recovery_nonce'], $_SESSION['recovery_verified']);
        $stage = 'phone';
        $country = is_string($_POST['country'] ?? null) ? $_POST['country'] : '';
        $raw = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
        $type = $_POST['account_type'] ?? '';
        $tables = ['user' => 'End_User', 'admin' => 'Admin'];
        $digits = preg_replace('/[\s()-]/', '', $raw);
        if (!isset($countries[$country]) || !is_string($type) || !isset($tables[$type]) || !preg_match('/^\+?\d{7,15}$/', $digits)) {
            $message = 'Select a country and enter a valid phone number.';
        } else {
            $national = ltrim($digits, '+');
            if (str_starts_with($digits, '+')) {
                $national = str_starts_with($national, $country) ? substr($national, strlen($country)) : '';
            } else {
                $national = preg_replace('/^0/', '', $national);
            }
            $phone = '+' . $country . $national;
            if (!preg_match('/^\+[1-9]\d{7,14}$/', $phone) || $national === '') {
                $message = 'Enter a valid number for the selected country.';
            } else {
                // Existing Bangladesh accounts store local numbers without a country code.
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
                } elseif (!getenv('TWILIO_ACCOUNT_SID') || !getenv('TWILIO_AUTH_TOKEN') || !getenv('TWILIO_FROM_NUMBER')) {
                    $message = 'SMS recovery is not configured. Contact the administrator.';
                } else {
                    $key = hash('sha256', $phone);
                    $nonce = bin2hex(random_bytes(32));
                    $nonceHash = hash('sha256', $nonce);
                    $code = (string) random_int(100000, 999999);
                    $codeHash = password_hash($code, PASSWORD_DEFAULT);
                    $id = (int) $matches[0]['ID'];
                    $now = time();
                    $expires = $now + 600;
                    $conn->begin_transaction();
                    try {
                        $insert = $conn->prepare("INSERT IGNORE INTO account_recovery_challenge (phone_hash, nonce_hash, account_type, account_id, code_hash, expires_at, window_start) VALUES (?, '', '', 0, '', 0, ?)");
                        $insert->bind_param('si', $key, $now);
                        $insert->execute();
                        $lock = $conn->prepare('SELECT window_start, requests FROM account_recovery_challenge WHERE phone_hash = ? FOR UPDATE');
                        $lock->bind_param('s', $key);
                        $lock->execute();
                        $limits = $lock->get_result()->fetch_assoc();
                        $newWindow = $now - (int) $limits['window_start'] >= 900;
                        $start = $newWindow ? $now : (int) $limits['window_start'];
                        $count = $newWindow ? 0 : (int) $limits['requests'];
                        if ($count >= 3) {
                            $conn->rollback();
                            $message = 'Too many requests. Try again in 15 minutes.';
                        } else {
                            $count++;
                            $update = $conn->prepare('UPDATE account_recovery_challenge SET nonce_hash = ?, account_type = ?, account_id = ?, code_hash = ?, expires_at = ?, attempts = 0, window_start = ?, requests = ? WHERE phone_hash = ?');
                            $update->bind_param('ssisiiis', $nonceHash, $type, $id, $codeHash, $expires, $start, $count, $key);
                            $update->execute();
                            $conn->commit();
                            if (send_recovery_sms($phone, $code)) {
                                $_SESSION['recovery_nonce'] = ['key' => $key, 'nonce' => $nonce, 'expires' => $expires];
                                $stage = 'code';
                                $message = 'Verification code sent by SMS.';
                            } else {
                                $message = 'SMS could not be sent. Please try again later.';
                            }
                        }
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $message = 'Recovery is temporarily unavailable.';
                    }
                }
            }
        }
    } elseif ($action === 'verify' && $stage === 'code') {
        $challenge = $_SESSION['recovery_nonce'];
        $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('SELECT * FROM account_recovery_challenge WHERE phone_hash = ? FOR UPDATE');
            $stmt->bind_param('s', $challenge['key']);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if (!$row || !hash_equals($row['nonce_hash'], hash('sha256', $challenge['nonce'])) || (int) $row['expires_at'] <= time() || (int) $row['attempts'] >= 5) {
                unset($_SESSION['recovery_nonce']);
                $stage = 'phone';
                $message = 'Code expired or too many attempts. Request a new code.';
            } elseif (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['code_hash'])) {
                $attempt = $conn->prepare('UPDATE account_recovery_challenge SET attempts = attempts + 1 WHERE phone_hash = ?');
                $attempt->bind_param('s', $challenge['key']);
                $attempt->execute();
                $message = 'Incorrect verification code.';
            } else {
                $clear = $conn->prepare("UPDATE account_recovery_challenge SET nonce_hash = '', code_hash = '', expires_at = 0 WHERE phone_hash = ?");
                $clear->bind_param('s', $challenge['key']);
                $clear->execute();
                $_SESSION['recovery_verified'] = ['type' => $row['account_type'], 'id' => (int) $row['account_id'], 'expires' => time() + 600];
                unset($_SESSION['recovery_nonce']);
                $stage = 'reset';
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            $message = 'Verification is temporarily unavailable.';
        }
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
            unset($_SESSION['recovery_verified']);
            session_regenerate_id(true);
            $stage = 'done';
            $message = 'Password updated. You can now sign in.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Account recovery | FundPeer</title><link rel="stylesheet" href="css/style.css"></head>
<body class="home_page"><main class="landing_main"><section class="signin_card">
    <h1>Account recovery</h1>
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
        <?php if ($stage === 'code' || $stage === 'reset'): ?><button name="action" value="restart" formnovalidate>Start again</button><?php endif; ?>
    </form>
    <p><a href="index.php#signin">Back to sign in</a></p>
</section></main></body></html>
