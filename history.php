<?php
session_start();
require_once __DIR__ . '/account_access.php';
if (($_SESSION['account_type'] ?? '') !== 'user' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    header('Location: index.php');
    exit;
}
$type = $_GET['type'] ?? '';
if (!is_string($type) || !in_array($type, ['borrowing', 'lending'], true)) {
    http_response_code(404);
    exit('History type not found.');
}
require_once __DIR__ . '/DBconnect.php';
$id = (int) $_SESSION['user_id'];
require_once __DIR__ . '/history_helpers.php';
settle_histories($conn, $id);
$borrowing = $type === 'borrowing';
$role = $borrowing ? 'is_borrower' : 'is_lender';
$stmt = $conn->prepare("SELECT `$role` FROM End_User WHERE ID = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$stmt->bind_result($allowed);
$found = $stmt->fetch();
$stmt->close();
if (!$found || !(int) $allowed) {
    http_response_code(403);
    exit('This history is not available for your account.');
}
$table = $borrowing ? 'Borrowing_history' : 'Lending_history';
$column = $borrowing ? 'borrower_transId' : 'lender_transId';
$owner = $borrowing ? ' AND a.applicantID = h.user_id' : '';
$stmt = $conn->prepare("SELECT a.TransID, a.applicantID, a.loan_amount, a.Due_date, a.is_Approved, a.is_Rejected FROM `$table` h JOIN Application a ON a.TransID = h.`$column` $owner WHERE h.user_id = ? ORDER BY a.TransID DESC");
$stmt->bind_param('i', $id);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$total = 0;
foreach ($rows as $row) {
    if ((int) $row['is_Approved'] === 1 && (int) $row['is_Rejected'] === 0) {
        $total += (int) str_replace('.', '', $row['loan_amount']);
    }
}
function history_escape($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$title = $borrowing ? 'Borrowing history' : 'Lending history';
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $title ?> | FundPeer</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet"><link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>"></head>
<body class="home_page"><header class="site_header"><nav class="site_nav" aria-label="Main navigation"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="profile.php">Profile</a></li><li><a href="schedule.php">Schedules</a></li></ul></nav></header>
<main class="landing_main app_main"><section class="signin_card card_wide">
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">↺</span><div><h1><?= $title ?></h1><p>User ID U-<?= $id ?></p></div></div>
    <?php if ($borrowing): ?><p class="summary_pill">Total borrowed (settled transactions) · <strong>৳<?= number_format($total / 100, 2) ?></strong></p><?php endif; ?>
    <?php if (!$rows): ?><p>No transactions found.</p><?php else: ?>
    <div class="table_wrap"><table><thead><tr><th>Transaction ID</th><th>Applicant ID</th><th>Application amount</th><th>Due date</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $row): ?>
        <tr><td><?= history_escape($row['TransID']) ?></td><td><?= history_escape($row['applicantID']) ?></td><td>৳<?= number_format((float) $row['loan_amount'], 2) ?></td><td><?= history_escape($row['Due_date']) ?></td><td><?= (int) $row['is_Rejected'] === 1 ? 'Rejected' : ((int) $row['is_Approved'] === 1 ? 'Approved' : 'Pending') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section></main></body></html>
