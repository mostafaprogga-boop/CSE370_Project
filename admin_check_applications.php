<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'admin') {
    header('Location: index.php#signin');
    exit;
}
require_once __DIR__ . '/DBconnect.php';
$adminId = (int) $_SESSION['user_id'];
$message = $_SESSION['application_review_message'] ?? '';
unset($_SESSION['application_review_message']);
$_SESSION['application_review_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $transId = filter_input(INPUT_POST, 'trans_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['application_review_token'], $token) || !$transId || !in_array($action, ['approve', 'reject'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $approved = $action === 'approve' ? 1 : 0;
    $rejected = $action === 'reject' ? 1 : 0;
    $update = $conn->prepare('UPDATE Application SET is_Approved = ?, is_Rejected = ? WHERE TransID = ? AND is_Approved = 0 AND is_Rejected = 0');
    $update->bind_param('iii', $approved, $rejected, $transId);
    $update->execute();
    if ($update->affected_rows === 1) {
        $check = $conn->prepare('INSERT IGNORE INTO Checks (TransId, Admin_id) VALUES (?, ?)');
        $check->bind_param('ii', $transId, $adminId);
        $check->execute();
        $check->close();
        $_SESSION['application_review_message'] = 'Application #' . $transId . ' ' . ($approved ? 'approved' : 'rejected') . '.';
    } else {
        $_SESSION['application_review_message'] = 'Application was not pending or could not be found.';
    }
    $update->close();
    header('Location: admin_check_applications.php');
    exit;
}

$pending = $conn->query('SELECT TransID, applicantID, loan_amount, Due_date FROM Application WHERE is_Approved = 0 AND is_Rejected = 0 ORDER BY Due_date, TransID')->fetch_all(MYSQLI_ASSOC);
$conn->close();
function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Review applications | FundPeer</title><link rel="stylesheet" href="css/style.css"></head>
<body class="home_page"><header class="site_header"><nav class="site_nav"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="admin_monitor.php">Accounts</a></li><li><a href="admin_loan_monitor.php">Loans</a></li></ul></nav></header>
<main class="workspace_main"><section class="workspace_card"><h1>Review loan applications</h1><p>Approve or reject each pending borrower application.</p>
<?php if ($message !== ''): ?><p class="workspace_notice" role="status"><?= h($message) ?></p><?php endif; ?>
<?php if (!$pending): ?><p>No applications are waiting for review.</p><?php else: ?>
<div class="workspace_table_wrap"><table class="workspace_table"><thead><tr><th>Transaction ID</th><th>Applicant ID</th><th>Amount</th><th>Payment due</th><th>Decision</th></tr></thead><tbody>
<?php foreach ($pending as $application): ?><tr><td><?= h($application['TransID']) ?></td><td><?= h($application['applicantID']) ?></td><td>$<?= number_format((float) $application['loan_amount'], 2) ?></td><td><?= h($application['Due_date']) ?></td><td>
<form method="post" class="workspace_actions"><input type="hidden" name="token" value="<?= h($_SESSION['application_review_token']) ?>"><input type="hidden" name="trans_id" value="<?= h($application['TransID']) ?>"><button class="workspace_button" name="action" value="approve">Approve</button><button class="workspace_button workspace_button_danger" name="action" value="reject">Reject</button></form>
</td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section></main></body></html>
