<?php
session_start();
require_once __DIR__ . '/DBconnect.php';

$adminId = ($_SESSION['account_type'] ?? '') === 'admin' ? (int) ($_SESSION['user_id'] ?? 0) : 0;
if ($adminId < 1) {
    http_response_code(403);
    exit('Admins only. Please log in.');
}
$_SESSION['loan_monitor_token'] ??= bin2hex(random_bytes(32));

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Run one prepared statement and return its first row, if it has a result.
function run(mysqli $conn, string $sql, string $types, ...$values): ?array
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

// Delete a loan and reverse the money it moved. Returns a message for the admin.
function void_loan(mysqli $conn, int $loanId, int $adminId): string
{
    $loan = run($conn, 'SELECT l.lenderID, f.ApplicationID FROM Loan l
        LEFT JOIN Funds f ON f.LoanId = l.loanID AND f.LenderID = l.lenderID
        WHERE l.loanID = ? AND EXISTS (SELECT 1 FROM Looks_After la WHERE la.Loan_ID = l.loanID AND la.Admin_id = ?)
        FOR UPDATE', 'ii', $loanId, $adminId);
    if (!$loan) {
        return 'You can only void an existing loan that you are looking after.';
    }
    if (run($conn, "SELECT ReportId FROM Report WHERE generates_loanID = ? AND status = 'Paid' LIMIT 1", 'i', $loanId)) {
        return 'A paid loan cannot be voided.';
    }

    $lenderId = (int) $loan['lenderID'];
    if ($loan['ApplicationID'] !== null) {
        $transId = (int) $loan['ApplicationID'];
        $application = run($conn, 'SELECT applicantID FROM Application WHERE TransID = ? FOR UPDATE', 'i', $transId);
        $share = run($conn, 'SELECT Due_payment FROM Schedule WHERE UserID = ? AND transID = ? AND did_lend = 1 FOR UPDATE', 'ii', $lenderId, $transId);
        if ($application && $share) {
            // Return the outstanding amount from the borrower to the lender.
            $amount = $share['Due_payment'];
            run($conn, 'UPDATE End_User SET Balance = Balance - ? WHERE ID = ?', 'si', $amount, (int) $application['applicantID']);
            run($conn, 'UPDATE End_User SET Balance = Balance + ? WHERE ID = ?', 'si', $amount, $lenderId);
        }
        run($conn, 'DELETE FROM Schedule WHERE UserID = ? AND transID = ? AND did_lend = 1', 'ii', $lenderId, $transId);
        run($conn, 'DELETE FROM Lending_history WHERE user_id = ? AND lender_transId = ?', 'ii', $lenderId, $transId);
        run($conn, 'DELETE FROM Funds WHERE LoanId = ? AND LenderID = ?', 'ii', $loanId, $lenderId);
    }
    // The report stays as a record. Looks_After rows are removed by cascade.
    run($conn, "UPDATE Report SET status = 'Cancelled' WHERE generates_loanID = ?", 'i', $loanId);
    run($conn, 'DELETE FROM Loan WHERE loanID = ?', 'i', $loanId);
    return "Loan #$loanId was voided and deleted.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['loan_monitor_token'], $token) || !$loanId || $loanId < 1) {
        http_response_code(400);
        exit('Invalid request.');
    }

    try {
        if ($action === 'monitor') {
            run($conn, 'INSERT IGNORE INTO Looks_After (Loan_ID, Admin_id) SELECT loanID, ? FROM Loan WHERE loanID = ?', 'ii', $adminId, $loanId);
            $_SESSION['loan_monitor_message'] = "You are now looking after loan #$loanId.";
        } elseif ($action === 'void') {
            $conn->begin_transaction();
            $_SESSION['loan_monitor_message'] = void_loan($conn, $loanId, $adminId);
            $conn->commit();
        }
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $_SESSION['loan_monitor_message'] = 'Could not update the loan. Please try again.';
    }
    header('Location: admin_loan_monitor.php');
    exit;
}

$message = $_SESSION['loan_monitor_message'] ?? '';
unset($_SESSION['loan_monitor_message']);

$stmt = $conn->prepare('
    SELECT l.loanID, l.lenderID, l.interest_rate, l.interest_type,
           (SELECT GROUP_CONCAT(f.ApplicationID) FROM Funds f WHERE f.LoanId = l.loanID) AS application_id,
           (SELECT r.status FROM Report r WHERE r.generates_loanID = l.loanID LIMIT 1) AS status,
           (SELECT GROUP_CONCAT(la.Admin_id ORDER BY la.Admin_id SEPARATOR \', \') FROM Looks_After la WHERE la.Loan_ID = l.loanID) AS admins,
           EXISTS (SELECT 1 FROM Looks_After la WHERE la.Loan_ID = l.loanID AND la.Admin_id = ?) AS mine
    FROM Loan l
    ORDER BY l.loanID DESC');
$stmt->bind_param('i', $adminId);
$stmt->execute();
$loans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Loan monitoring | FundPeer</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1100px; margin: 2rem auto; padding: 0 1rem; color: #20242a; }
        .scroll { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #d8dce2; padding: .55rem; text-align: left; }
        th { background: #f4f6f8; }
    </style>
</head>
<body>
    <p><a href="home.php">Home</a> · <a href="loans.php">Loans and interest</a></p>
    <h1>Loan monitoring</h1>
    <p>Only an admin looking after a loan can void it.</p>
    <?php if ($message !== ''): ?><p role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if (!$loans): ?>
        <p>No loans found.</p>
    <?php else: ?>
    <div class="scroll"><table>
        <thead><tr><th>Loan ID</th><th>Lender ID</th><th>Application</th><th>Rate</th><th>Type</th><th>Status</th><th>Looked after by</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($loans as $loan): ?>
            <tr>
                <td><?= h($loan['loanID']) ?></td>
                <td><?= h($loan['lenderID']) ?></td>
                <td><?= h($loan['application_id'] ?? '—') ?></td>
                <td><?= h($loan['interest_rate']) ?>%</td>
                <td><?= h($loan['interest_type']) ?></td>
                <td><?= h($loan['status'] ?? 'No report') ?></td>
                <td><?= h($loan['admins'] !== null ? 'Admin ' . $loan['admins'] : 'Nobody yet') ?></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="token" value="<?= h($_SESSION['loan_monitor_token']) ?>">
                        <input type="hidden" name="loan_id" value="<?= (int) $loan['loanID'] ?>">
                        <?php if (!(int) $loan['mine']): ?>
                            <button name="action" value="monitor">Look after loan</button>
                        <?php elseif ($loan['status'] !== 'Paid'): ?>
                            <button name="action" value="void" onclick="return confirm('Void and permanently delete loan #<?= (int) $loan['loanID'] ?>?')">Make null and void</button>
                        <?php else: ?>—<?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</body>
</html>
