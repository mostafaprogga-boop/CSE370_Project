<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type'])) {
    header('Location: index.php');
    exit;
}
require __DIR__ . '/DBconnect.php';
$userId = (int) $_SESSION['user_id'];
$isAdmin = $_SESSION['account_type'] === 'admin';
$message = '';
$error = '';
$balance = null;
$post = null;
$isLender = false;
$isBorrower = false;
$table = $isAdmin ? 'Admin' : 'End_User';
$fields = $isAdmin
    ? '`phone`, `password`, `email`, `Data_of_Birth`, `NID`, `post`'
    : '`phone`, `password`, `email`, `Data_of_Birth`, `NID`, `Balance`';
$stmt = $conn->prepare("SELECT $fields FROM `$table` WHERE `ID` = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$stmt->bind_result($phone, $passwordHash, $email, $dob, $nid, $extra);
$hasUser = $stmt->fetch();
$stmt->close();
if ($isAdmin) { $post = $extra; } else { $balance = $extra; }
if (!$isAdmin && $hasUser) {
    $roleStmt = $conn->prepare('SELECT `is_lender`, `is_borrower` FROM `End_User` WHERE `ID` = ?');
    $roleStmt->bind_param('i', $userId);
    $roleStmt->execute();
    $roleStmt->bind_result($lenderFlag, $borrowerFlag);
    if ($roleStmt->fetch()) {
        $isLender = (int) $lenderFlag === 1;
        $isBorrower = (int) $borrowerFlag === 1;
    }
    $roleStmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasUser) {
    $newPhone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    $newEmail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $newDob = is_string($_POST['date_of_birth'] ?? null) ? trim($_POST['date_of_birth']) : '';
    $newNid = is_string($_POST['nid'] ?? null) ? trim($_POST['nid']) : '';
    $newBalance = is_string($_POST['balance'] ?? null) ? trim($_POST['balance']) : '';
    $newPost = is_string($_POST['post'] ?? null) ? trim($_POST['post']) : '';
    $newPassword = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $birth = DateTime::createFromFormat('!Y-m-d', $newDob);
    $validBirth = $birth && $birth->format('Y-m-d') === $newDob && $birth->diff(new DateTime('today'))->y >= 18;

    $invalidBalance = !$isAdmin && (!is_numeric($newBalance) || (float)$newBalance < 0);
    if ($newPhone === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL) || $newNid === '' || !$validBirth || $invalidBalance) {
        $error = 'Enter valid profile details. Date of birth must indicate age 18 or older, and balance cannot be negative.';
    } else {
        $updatedPassword = $newPassword === '' ? $passwordHash : password_hash($newPassword, PASSWORD_DEFAULT);
        if ($isAdmin) {
            $update = $conn->prepare('UPDATE `Admin` SET `phone` = ?, `password` = ?, `email` = ?, `Data_of_Birth` = ?, `NID` = ?, `post` = ? WHERE `ID` = ?');
            $update->bind_param('ssssssi', $newPhone, $updatedPassword, $newEmail, $newDob, $newNid, $newPost, $userId);
        } else {
            $update = $conn->prepare('UPDATE `End_User` SET `phone` = ?, `password` = ?, `email` = ?, `Data_of_Birth` = ?, `NID` = ?, `Balance` = ? WHERE `ID` = ?');
            $update->bind_param('sssssdi', $newPhone, $updatedPassword, $newEmail, $newDob, $newNid, $newBalance, $userId);
        }
        if ($update->execute()) {
            $message = 'Profile updated.';
            $phone = $newPhone; $email = $newEmail; $dob = $newDob; $nid = $newNid; $passwordHash = $updatedPassword;
            if ($isAdmin) { $post = $newPost; } else { $balance = $newBalance; }
        } else {
            $error = $update->errno === 1062 ? 'That phone number, email, or NID is already in use.' : 'Could not update the profile.';
        }
        $update->close();
    }
}
$conn->close();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Profile | FundPeer</title><link rel="stylesheet" href="css/style.css"></head>
<body class="home_page"><header class="site_header"><nav class="site_nav"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="show_lender.php">Lender</a></li><li><a class="active" href="profile.php">Profile</a></li></ul></nav></header>
<main class="landing_main"><section class="signin_card"><div class="signin_intro"><span class="signin_icon">●</span><div><h1>Your profile</h1><p><?php echo $isAdmin ? 'Admin ID: ' : 'User ID: '; ?><?php echo $userId; ?><?php if (!$isAdmin): ?> · Balance: <?php echo htmlspecialchars((string)$balance, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></p></div></div>
<?php if (!$isAdmin): ?>
<p class="signup_prompt"><a href="schedule.php">See Schedules</a></p>
<?php if ($isBorrower): ?><p class="signup_prompt"><a href="loan_application.php">Apply for a loan</a></p><p class="signup_prompt"><a href="history.php?type=borrowing">See borrowing history</a></p><?php endif; ?>
<?php if ($isLender): ?><p class="signup_prompt"><a href="history.php?type=lending">See lending history</a></p><?php endif; ?>
<?php endif; ?>
<?php if ($message) echo '<p role="status">'.htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</p>'; if ($error) echo '<p role="alert">'.htmlspecialchars($error, ENT_QUOTES, 'UTF-8').'</p>'; ?>
<form class="stacked_form" method="post"><label for="phone">Phone</label><input id="phone" name="phone" required value="<?php echo htmlspecialchars((string)$phone, ENT_QUOTES, 'UTF-8'); ?>"><label for="password">New password (leave blank to keep current)</label><input id="password" name="password" type="password" autocomplete="new-password"><label for="email">Email</label><input id="email" name="email" type="email" required value="<?php echo htmlspecialchars((string)$email, ENT_QUOTES, 'UTF-8'); ?>"><label for="date_of_birth">Date of birth</label><input id="date_of_birth" name="date_of_birth" type="date" required value="<?php echo htmlspecialchars((string)$dob, ENT_QUOTES, 'UTF-8'); ?>"><label for="nid">NID</label><input id="nid" name="nid" required value="<?php echo htmlspecialchars((string)$nid, ENT_QUOTES, 'UTF-8'); ?>"><?php if ($isAdmin): ?><label for="post">Post</label><input id="post" name="post" required value="<?php echo htmlspecialchars((string)$post, ENT_QUOTES, 'UTF-8'); ?>"><?php else: ?><label for="balance">Balance</label><input id="balance" name="balance" type="number" min="0" step="0.01" required value="<?php echo htmlspecialchars((string)$balance, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?><button class="signin_button" type="submit">Save profile</button></form></section></main></body></html>

