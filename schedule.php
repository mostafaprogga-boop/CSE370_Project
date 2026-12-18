<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php');
    exit;
}

require __DIR__ . '/DBconnect.php';
$userId = (int) $_SESSION['user_id'];
$isBorrower = false;
$userStmt = $conn->prepare('SELECT `is Borrower` FROM `end user` WHERE `ID` = ?');
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$userStmt->bind_result($borrowerFlag);
$hasUser = $userStmt->fetch();
$userStmt->close();
if (!$hasUser) {
    header('Location: index.php');
    exit;
}
$isBorrower = (int) $borrowerFlag === 1;

$scheduleStmt = $conn->prepare('SELECT `Trans_ID`, `amount_Paid`, `OverDue`, `DeadLine`, `Due_Payment` FROM `Schedule` WHERE `User_ID` = ? AND NOT (`Due_Payment` = 0.00 AND `OverDue` = 0.00) ORDER BY `DeadLine`, `Trans_ID`');
$scheduleStmt->bind_param('i', $userId);
$scheduleStmt->execute();
$scheduleStmt->bind_result($transactionId, $amountPaid, $overdue, $deadline, $duePayment);
$schedules = [];
while ($scheduleStmt->fetch()) {
    $penalty = 0;
    if ($isBorrower && (float) $overdue !== 0.0 && $deadline < date('Y-m-d')) {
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
        'penalty' => $penalty,
    ];
}
$scheduleStmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedules | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="show_lender.php">Lender</a></li><li><a href="profile.php">Profile</a></li></ul>
    </nav></header>
    <main class="landing_main"><section class="signin_card">
        <div class="signin_intro"><span class="signin_icon" aria-hidden="true">▦</span><div><h1>Your schedules</h1><p>Outstanding transactions for User ID <?php echo $userId; ?>.</p></div></div>
        <div class="table_wrap"><table>
            <thead><tr><th scope="col">Transaction ID</th><th scope="col">Amount Paid</th><th scope="col">Overdue</th><th scope="col">Deadline</th><th scope="col">Due Payment</th><?php if ($isBorrower): ?><th scope="col">Penalty</th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$schedules): ?><tr><td colspan="<?php echo $isBorrower ? 6 : 5; ?>">No outstanding schedules found.</td></tr>
            <?php else: foreach ($schedules as $schedule): ?>
                <tr><td><?php echo (int) $schedule['transaction_id']; ?></td><td>৳<?php echo number_format((float) $schedule['amount_paid'], 2); ?></td><td>৳<?php echo number_format((float) $schedule['overdue'], 2); ?></td><td><?php echo htmlspecialchars($schedule['deadline'], ENT_QUOTES, 'UTF-8'); ?></td><td>৳<?php echo number_format((float) $schedule['due_payment'], 2); ?></td><?php if ($isBorrower): ?><td>৳<?php echo number_format((float) $schedule['penalty'], 2); ?></td><?php endif; ?></tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table></div>
    </section></main>
</body>
</html>
