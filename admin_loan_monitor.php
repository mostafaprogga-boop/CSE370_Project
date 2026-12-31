<?php
session_start();
require_once __DIR__ . '/DBconnect.php';

$adminId = (int) ($_SESSION['admin_id'] ?? 0);
if ($adminId < 1 && ($_SESSION['account_type'] ?? '') === 'admin') {
    $adminId = (int) ($_SESSION['user_id'] ?? 0);
}
if ($adminId < 1) {
    http_response_code(403);
    exit('Admins only. Please log in.');
}
$_SESSION['loan_monitor_token'] ??= bin2hex(random_bytes(32));

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['loan_monitor_token'], $token) || !$loanId || $loanId < 1) {
        http_response_code(400);
        exit('Invalid request.');
    }

    if ($action === 'monitor') {
        $stmt = $conn->prepare('INSERT IGNORE INTO Looks_After (Loan_ID, Admin_id) SELECT LoanID, ? FROM Loan WHERE LoanID = ?');
        if ($stmt) {
            $stmt->bind_param('ii', $adminId, $loanId);
            $stmt->execute();
            $stmt->close();
        }
    } elseif ($action === 'void') {
        // A loan can only be voided by an admin who is assigned to look after it.
        $stmt = $conn->prepare('UPDATE Loan SET is_void = 1 WHERE LoanID = ? AND EXISTS (SELECT 1 FROM Looks_After WHERE Loan_ID = ? AND Admin_id = ?)');
        if ($stmt) {
            $stmt->bind_param('iii', $loanId, $loanId, $adminId);
            $stmt->execute();
            if ($stmt->affected_rows < 1) {
                $error = 'Assign this loan to your monitoring list before voiding it, or it may already be void.';
            }
            $stmt->close();
        } else {
            $error = 'Could not update the loan. Confirm the schema migration has been applied.';
        }
    }
}

$loans = [];
$query = $conn->prepare("
    SELECT l.LoanID, l.interest_rate, l.interest_type, l.LenderID, l.is_void,
           lender.email AS lender_email,
           COALESCE(activity.application_ids, '') AS application_ids,
           COALESCE(activity.funding_rows, 0) AS funding_rows,
           EXISTS (SELECT 1 FROM Looks_After la WHERE la.Loan_ID = l.LoanID AND la.Admin_id = ?) AS monitored_by_you
    FROM Loan l
    LEFT JOIN End_User lender ON lender.ID = l.LenderID
    LEFT JOIN (
        SELECT f.LoanId, GROUP_CONCAT(DISTINCT f.ApplicationID ORDER BY f.ApplicationID SEPARATOR ', ') AS application_ids,
               COUNT(*) AS funding_rows
        FROM Funds f
        GROUP BY f.LoanId
    ) activity ON activity.LoanId = l.LoanID
    ORDER BY l.LoanID DESC
");
if (!$query) {
    http_response_code(500);
    exit('Could not load loans. Confirm loan_monitor_schema.sql has been applied and the database matches the provided schema.');
}
$query->bind_param('i', $adminId);
$query->execute();
$result = $query->get_result();
if ($result) {
    $loans = $result->fetch_all(MYSQLI_ASSOC);
}
$query->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Loan monitoring | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="admin_monitor.php">Accounts</a></li><li><a class="active" href="admin_loan_monitor.php">Loans</a></li></ul></nav></header>
    <main class="workspace_main"><section class="workspace_card">
    <h1>Loan monitoring</h1>
    <p>Assign loans to your oversight list. Only an admin assigned to a loan can void it.</p>
    <?php if ($error !== ''): ?><p class="workspace_error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if (!$loans): ?>
        <p>No loans found.</p>
    <?php else: ?>
    <div class="workspace_table_wrap"><table class="workspace_table">
        <thead><tr><th>Loan ID</th><th>Lender</th><th>Rate</th><th>Type</th><th>Applications</th><th>Funding records</th><th>Status</th><th>Your oversight</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($loans as $loan): ?>
            <tr>
                <td><?= h($loan['LoanID']) ?></td>
                <td><?= h($loan['LenderID']) ?><?= $loan['lender_email'] !== null ? ' · ' . h($loan['lender_email']) : '' ?></td>
                <td><?= h($loan['interest_rate']) ?>%</td>
                <td><?= h($loan['interest_type']) ?></td>
                <td><?= h($loan['application_ids'] !== '' ? $loan['application_ids'] : '—') ?></td>
                <td><?= h($loan['funding_rows']) ?></td>
                <td class="<?= (int) $loan['is_void'] === 1 ? 'void' : '' ?>"><?= (int) $loan['is_void'] === 1 ? 'Null and void' : 'Active' ?></td>
                <td><?= (int) $loan['monitored_by_you'] === 1 ? 'Assigned to you' : 'Not assigned' ?></td>
                <td>
                    <?php if (!(int) $loan['monitored_by_you']): ?>
                    <form method="post">
                        <input type="hidden" name="token" value="<?= h($_SESSION['loan_monitor_token']) ?>">
                        <input type="hidden" name="loan_id" value="<?= h($loan['LoanID']) ?>">
                        <button class="workspace_button" name="action" value="monitor">Look after loan</button>
                    </form>
                    <?php elseif (!(int) $loan['is_void']): ?>
                    <form method="post" onsubmit="return confirm('Mark loan #<?= (int) $loan['LoanID'] ?> as null and void? This cannot be undone here.');">
                        <input type="hidden" name="token" value="<?= h($_SESSION['loan_monitor_token']) ?>">
                        <input type="hidden" name="loan_id" value="<?= h($loan['LoanID']) ?>">
                        <button class="workspace_button workspace_button_danger" name="action" value="void">Make null and void</button>
                    </form>
                    <?php else: ?>—<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    </section></main>
</body>
</html>
