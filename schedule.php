<?php
session_start();
require_once __DIR__ . '/account_access.php';
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/DBconnect.php';
$userId = (int) $_SESSION['user_id'];
require_once __DIR__ . '/history_helpers.php';
settle_histories($conn, $userId);
$userStmt = $conn->prepare('SELECT `ID` FROM `End_User` WHERE `ID` = ?');
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$userStmt->bind_result($checkedUserId);
$hasUser = $userStmt->fetch();
$userStmt->close();
if (!$hasUser) {
    header('Location: index.php');
    exit;
}
$scheduleStmt = $conn->prepare('SELECT `transID`, `amount_paid`, `over_due`, `dead_line`, `Due_payment`, `did_borrow`, `did_lend` FROM `Schedule` WHERE `UserID` = ? AND NOT (`Due_payment` = 0.00 AND `over_due` = 0.00) ORDER BY `dead_line`, `transID`');
$scheduleStmt->bind_param('i', $userId);
$scheduleStmt->execute();
$scheduleStmt->bind_result($transactionId, $amountPaid, $overdue, $deadline, $duePayment, $didBorrowFlag, $didLendFlag);
$schedules = [];
$showPenaltyColumn = false;
while ($scheduleStmt->fetch()) {
    $didBorrow = (int) $didBorrowFlag === 1;
    if ($didBorrow) {
        $showPenaltyColumn = true;
    }
    $penalty = 0;
    if ($didBorrow && (float) $overdue !== 0.0 && $deadline < date('Y-m-d')) {
        $deadlineDate = new DateTime($deadline);
        $today = new DateTime('today');
        $period = $deadlineDate->diff($today);
        $monthsPassed = ($period->y * 12) + $period->m;
        $anniversary = (clone $deadlineDate)->modify('+' . $monthsPassed . ' months');
        if ($anniversary > $today) {
            $monthsPassed--;
        }
        $penalty = max(0, $monthsPassed) * 1000;
    }
    $schedules[] = [
        'transaction_id' => $transactionId,
        'amount_paid' => $amountPaid,
        'overdue' => $overdue,
        'deadline' => $deadline,
        'due_payment' => $duePayment,
        'did_borrow' => $didBorrow,
        'role' => implode(' / ', array_filter([$didBorrow ? 'Borrower' : '', (int) $didLendFlag === 1 ? 'Lender' : ''])),
        'penalty' => $penalty,
    ];
}
$scheduleStmt->close();
require_once __DIR__ . '/funding_helpers.php';
$loanRows = loan_rows($conn, $userId);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedules | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="show_lender.php">Lender</a></li><li><a href="profile.php">Profile</a></li></ul>
    </nav></header>
    <main class="landing_main app_main"><section class="signin_card card_wide">
        <div class="signin_intro"><span class="signin_icon" aria-hidden="true">▦</span><div><h1>Your schedules</h1><p>Outstanding transactions for User ID <?php echo $userId; ?>.</p></div></div>
        <div class="table_wrap"><table>
            <thead><tr><th scope="col">Role</th><th scope="col">Transaction ID</th><th scope="col">Amount Paid</th><th scope="col">Overdue</th><th scope="col">Deadline</th><th scope="col">Due Payment</th><?php if ($showPenaltyColumn): ?><th scope="col">Penalty</th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$schedules): ?><tr><td colspan="6">No outstanding schedules found.</td></tr>
            <?php else: foreach ($schedules as $schedule): ?>
                <tr><td><?php echo htmlspecialchars($schedule['role'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo (int) $schedule['transaction_id']; ?></td><td>৳<?php echo number_format((float) $schedule['amount_paid'], 2); ?></td><td>৳<?php echo number_format((float) $schedule['overdue'], 2); ?></td><td><?php echo htmlspecialchars($schedule['deadline'], ENT_QUOTES, 'UTF-8'); ?></td><td>৳<?php echo number_format((float) $schedule['due_payment'], 2); ?></td><?php if ($showPenaltyColumn): ?><td><?php if ($schedule['did_borrow']): ?>৳<?php echo number_format((float) $schedule['penalty'], 2); ?><?php endif; ?></td><?php endif; ?></tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table></div>
        <h2>Your loans</h2>
        <?php render_loan_table($loanRows); ?>
    </section></main>
</body>
</html>
