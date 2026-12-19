<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php');
    exit;
}

$historyType = $_GET['type'] ?? '';
$historyOptions = [
    'borrowing' => [
        'title' => 'Borrowing history',
        'role_column' => 'is_borrower',
        'table' => 'Borrowing_history',
        'transaction_column' => 'borrower_transId',
    ],
    'lending' => [
        'title' => 'Lending history',
        'role_column' => 'is_lender',
        'table' => 'Lending_history',
        'transaction_column' => 'lender_transId',
    ],
];
if (!isset($historyOptions[$historyType])) {
    http_response_code(404);
    exit('History type not found.');
}
$history = $historyOptions[$historyType];
$userId = (int) $_SESSION['user_id'];
require __DIR__ . '/DBconnect.php';

$roleStmt = $conn->prepare('SELECT `' . $history['role_column'] . '` FROM `End_User` WHERE `ID` = ?');
$roleStmt->bind_param('i', $userId);
$roleStmt->execute();
$roleStmt->bind_result($roleFlag);
$isAllowed = $roleStmt->fetch() && (int) $roleFlag === 1;
$roleStmt->close();
if (!$isAllowed) {
    $conn->close();
    http_response_code(403);
    exit('This history is not available for your account.');
}

$query = 'SELECT `' . $history['transaction_column'] . '` FROM `' . $history['table'] . '` WHERE `user_id` = ? ORDER BY `' . $history['transaction_column'] . '`';
$historyStmt = $conn->prepare($query);
$transactions = [];
$loadError = false;
if ($historyStmt) {
    $historyStmt->bind_param('i', $userId);
    $historyStmt->execute();
    $historyStmt->bind_result($transactionId);
    while ($historyStmt->fetch()) {
        $transactions[] = $transactionId;
    }
    $historyStmt->close();
} else {
    $loadError = true;
}

if (!$loadError) {
    $scheduleFlag = $historyType === 'borrowing' ? 'did_borrow' : 'did_lend';
    $completedStmt = $conn->prepare('SELECT `transID` FROM `Schedule` WHERE `UserID` = ? AND `' . $scheduleFlag . '` = 1 AND `Due_payment` = 0.00 AND `over_due` = 0.00 ORDER BY `transID`');
    if ($completedStmt) {
        $completedStmt->bind_param('i', $userId);
        $completedStmt->execute();
        $completedStmt->bind_result($completedTransactionId);
        while ($completedStmt->fetch()) {
            $transactions[] = $completedTransactionId;
        }
        $completedStmt->close();
        $transactions = array_values(array_unique($transactions, SORT_REGULAR));
    } else {
        $loadError = true;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($history['title'], ENT_QUOTES, 'UTF-8'); ?> | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="profile.php">Profile</a></li></ul>
    </nav></header>
    <main class="landing_main"><section class="signin_card">
        <div class="signin_intro"><span class="signin_icon" aria-hidden="true">▦</span><div><h1><?php echo htmlspecialchars($history['title'], ENT_QUOTES, 'UTF-8'); ?></h1><p>Transactions for User ID <?php echo $userId; ?>.</p></div></div>
        <?php if ($loadError): ?>
            <p role="alert">Could not load history.</p>
        <?php else: ?>
            <div class="table_wrap"><table>
                <thead><tr><th scope="col">Transaction ID</th></tr></thead>
                <tbody>
                <?php if (!$transactions): ?>
                    <tr><td>No transactions found.</td></tr>
                <?php else: foreach ($transactions as $transactionId): ?>
                    <tr><td><?php echo htmlspecialchars((string) $transactionId, ENT_QUOTES, 'UTF-8'); ?></td></tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section></main>
</body>
</html>
