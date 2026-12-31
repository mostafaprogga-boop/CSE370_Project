<?php
session_start();
require_once __DIR__ . '/account_access.php';
$type = $_SESSION['account_type'] ?? '';
$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId < 1 || !in_array($type, ['user', 'admin'], true)) {
    header('Location: index.php');
    exit;
}
require_once __DIR__ . '/DBconnect.php';
require_once __DIR__ . '/account_helpers.php';
$isAdmin = $type === 'admin';
$table = $isAdmin ? 'Admin' : 'End_User';
$birthColumn = $isAdmin ? admin_birth_column($conn) : 'Data_of_Birth';
$extra = $isAdmin ? '`post`' : '`Balance`, `is_lender`, `is_borrower`';
$stmt = $conn->prepare("SELECT phone, password, email, `$birthColumn` AS dob, NID, $extra FROM `$table` WHERE ID = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$user) {
    $_SESSION = [];
    header('Location: index.php');
    exit;
}
$_SESSION['profile_token'] ??= bin2hex(random_bytes(32));
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $phone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $dob = is_string($_POST['date_of_birth'] ?? null) ? trim($_POST['date_of_birth']) : '';
    $nid = is_string($_POST['nid'] ?? null) ? trim($_POST['nid']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!is_string($token) || !hash_equals($_SESSION['profile_token'], $token)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    if ($phone === '' || strlen($phone) > 20 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 100 || $nid === '' || strlen($nid) > 20 || !valid_adult_birth_date($dob)) {
        $error = 'Enter valid contact details, NID and a date of birth indicating age 18 or older.';
    } else {
        $hash = $password === '' ? $user['password'] : password_hash($password, PASSWORD_DEFAULT);
        try {
            $update = $conn->prepare("UPDATE `$table` SET phone = ?, password = ?, email = ?, `$birthColumn` = ?, NID = ? WHERE ID = ?");
            $update->bind_param('sssssi', $phone, $hash, $email, $dob, $nid, $userId);
            $update->execute();
            $update->close();
            $_SESSION['profile_message'] = 'Profile updated.';
            header('Location: profile.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            $error = $e->getCode() === 1062 ? 'That phone number, email or NID is already in use.' : 'Could not update the profile.';
        }
    }
}
$message = $_SESSION['profile_message'] ?? '';
unset($_SESSION['profile_message']);
function profile_escape($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Profile | FundPeer</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet"><link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>"></head>
<body class="home_page">
<header class="site_header"><nav class="site_nav" aria-label="Main navigation"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a class="active" href="profile.php">Profile</a></li></ul></nav></header>
<main class="landing_main app_main"><section class="signin_card card_medium">
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">◉</span><div><h1>Your profile</h1><p><?= $isAdmin ? 'Administrator ID: A-' : 'End user ID: U-' ?><?= $userId ?></p></div></div>
    <?php if ($isAdmin): ?>
        <div class="stat_strip">
            <div class="stat_chip"><span>Role</span><strong>Administrator</strong></div>
            <div class="stat_chip"><span>Job position</span><strong><?= profile_escape(trim((string) $user['post']) !== '' ? $user['post'] : 'Not specified') ?></strong></div>
        </div>
        <div class="action_links">
            <a href="admin_monitor.php">Account monitoring</a>
            <a href="admin_check_applications.php">Applications</a>
            <a href="admin_loan_monitor.php">Loan monitoring</a>
            <a href="admin_report_monitor.php">Report monitoring</a>
        </div>
    <?php else: ?>
        <div class="stat_strip">
            <div class="stat_chip"><span>Balance</span><strong>৳<?= profile_escape($user['Balance']) ?></strong></div>
            <div class="stat_chip"><span>Roles</span><strong><?= trim(((int) $user['is_borrower'] ? 'Borrower ' : '') . ((int) $user['is_lender'] ? 'Lender' : '')) ?></strong></div>
        </div>
        <div class="action_links">
            <a href="schedule.php">Schedules</a>
            <?php if ((int) $user['is_borrower']): ?><a href="loan_application.php">Apply for a loan</a><a href="history.php?type=borrowing">Borrowing history</a><?php endif; ?>
            <?php if ((int) $user['is_lender']): ?><a href="history.php?type=lending">Lending history</a><a href="lender_fund_loan.php">Funding requests</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($message): ?><p role="status"><?= profile_escape($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p role="alert"><?= profile_escape($error) ?></p><?php endif; ?>
    <form class="stacked_form" method="post">
        <input type="hidden" name="token" value="<?= profile_escape($_SESSION['profile_token']) ?>">
        <label for="phone">Phone</label><input id="phone" name="phone" type="tel" maxlength="20" required value="<?= profile_escape($user['phone']) ?>">
        <label for="email">Email</label><input id="email" name="email" type="email" maxlength="100" required value="<?= profile_escape($user['email']) ?>">
        <label for="date_of_birth">Date of birth</label><input id="date_of_birth" name="date_of_birth" type="date" required value="<?= profile_escape($user['dob']) ?>">
        <label for="nid">NID</label><input id="nid" name="nid" maxlength="20" required value="<?= profile_escape($user['NID']) ?>">
        <label for="password">New password (leave blank to keep current)</label><input id="password" name="password" type="password" autocomplete="new-password">
        <button class="signin_button" type="submit">Save profile</button>
    </form>
    <form class="stacked_form" method="post" action="logout.php">
        <input type="hidden" name="token" value="<?= profile_escape($_SESSION['profile_token']) ?>">
        <button class="signin_button btn_logout" type="submit">Log out</button>
    </form>
</section></main></body></html>
