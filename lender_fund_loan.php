<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php#signin');
    exit;
}
require_once __DIR__ . '/DBconnect.php';
$lenderId = (int) $_SESSION['user_id'];
$error = '';
$success = $_SESSION['fund_success'] ?? '';
unset($_SESSION['fund_success']);
$_SESSION['fund_token'] ??= bin2hex(random_bytes(32));

$user = $conn->prepare('SELECT is_lender, is_restricted FROM End_User WHERE ID = ?');
$user->bind_param('i', $lenderId);
$user->execute();
$user->bind_result($isLender, $isRestricted);
$validLender = $user->fetch() && (int) $isLender === 1 && (int) $isRestricted === 0;
$user->close();
if (!$validLender) {
    http_response_code(403);
    exit('An active lender account is required.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $applicationId = filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT);
    $loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);
    if (!is_string($token) || !hash_equals($_SESSION['fund_token'], $token) || !$applicationId || !$loanId) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $conn->begin_transaction();
    try {
        $application = $conn->prepare('SELECT loan_amount FROM Application WHERE TransID = ? AND is_Approved = 1 AND is_Rejected = 0 FOR UPDATE');
        $application->bind_param('i', $applicationId);
        $application->execute();
        $application->bind_result($amount);
        if (!$application->fetch()) {
            throw new RuntimeException('This application is not approved or is no longer available.');
        }
        $application->close();

        $loan = $conn->prepare('SELECT LoanID FROM Loan WHERE LoanID = ? AND lenderID = ? AND is_void = 0 FOR UPDATE');
        $loan->bind_param('ii', $loanId, $lenderId);
        $loan->execute();
        $loan->store_result();
        $validLoan = $loan->num_rows === 1;
        $loan->close();
        if (!$validLoan) {
            throw new RuntimeException('Choose an active loan owned by your lender account.');
        }

        $debit = $conn->prepare('UPDATE End_User SET Balance = Balance - ? WHERE ID = ? AND is_lender = 1 AND is_restricted = 0 AND Balance >= ?');
        $debit->bind_param('did', $amount, $lenderId, $amount);
        $debit->execute();
        if ($debit->affected_rows !== 1) {
            throw new RuntimeException('Insufficient balance to fund this application.');
        }
        $debit->close();

        $fund = $conn->prepare('INSERT INTO Funds (LenderID, ApplicationID, LoanId) VALUES (?, ?, ?)');
        $fund->bind_param('iii', $lenderId, $applicationId, $loanId);
        if (!$fund->execute()) {
            throw new RuntimeException($fund->errno === 1062 ? 'This loan has already been used to fund this application.' : 'Could not save the funding record.');
        }
        $fund->close();

        $history = $conn->prepare('INSERT IGNORE INTO Lending_history (user_id, lender_transId) VALUES (?, ?)');
        $history->bind_param('ii', $lenderId, $applicationId);
        $history->execute();
        $history->close();
        $conn->commit();
        $_SESSION['fund_success'] = 'Funded application #' . $applicationId . ' for $' . number_format((float) $amount, 2) . '.';
        header('Location: lender_fund_loan.php');
        exit;
    } catch (Throwable $exception) {
        $conn->rollback();
        $error = $exception->getMessage();
    }
}

$totalStmt = $conn->prepare('SELECT COALESCE(SUM(a.loan_amount), 0) FROM Funds f JOIN Application a ON a.TransID = f.ApplicationID WHERE f.LenderID = ?');
$totalStmt->bind_param('i', $lenderId);
$totalStmt->execute();
$totalStmt->bind_result($totalFunded);
$totalStmt->fetch();
$totalStmt->close();
$applications = $conn->query('SELECT a.TransID, a.loan_amount, a.Due_date FROM Application a WHERE a.is_Approved = 1 AND a.is_Rejected = 0 ORDER BY a.Due_date, a.TransID')->fetch_all(MYSQLI_ASSOC);
$loanStmt = $conn->prepare('SELECT LoanID FROM Loan WHERE lenderID = ? AND is_void = 0 ORDER BY LoanID DESC');
$loanStmt->bind_param('i', $lenderId);
$loanStmt->execute();
$loanOptions = $loanStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$loanStmt->close();
$conn->close();

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Fund applications | FundPeer</title><link rel="stylesheet" href="css/style.css"></head>
<body class="home_page">
<header class="site_header"><nav class="site_nav"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="loans.php">Loans</a></li><li><a href="profile.php">Profile</a></li></ul></nav></header>
<main class="workspace_main"><section class="workspace_card"><h1>Fund approved applications</h1><p>Total funded through your account: <strong>$<?= number_format((float) $totalFunded, 2) ?></strong></p>
<?php if ($success !== ''): ?><p class="workspace_notice" role="status"><?= h($success) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="workspace_error" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (!$applications): ?><p>No approved applications are available.</p><?php elseif (!$loanOptions): ?><p>Create an active loan first, then come back to fund an approved application.</p><?php else: ?>
<div class="workspace_table_wrap"><table class="workspace_table"><thead><tr><th>Application ID</th><th>Requested amount</th><th>Due date</th><th>Fund</th></tr></thead><tbody>
<?php foreach ($applications as $application): ?><tr><td><?= h($application['TransID']) ?></td><td>$<?= number_format((float) $application['loan_amount'], 2) ?></td><td><?= h($application['Due_date']) ?></td><td>
<form method="post" class="workspace_actions"><input type="hidden" name="token" value="<?= h($_SESSION['fund_token']) ?>"><input type="hidden" name="application_id" value="<?= h($application['TransID']) ?>"><select name="loan_id" required><option value="">Choose your active loan</option><?php foreach ($loanOptions as $loan): ?><option value="<?= h($loan['LoanID']) ?>">Loan #<?= h($loan['LoanID']) ?></option><?php endforeach; ?></select><button class="workspace_button" type="submit">Fund</button></form>
</td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section></main></body></html>
