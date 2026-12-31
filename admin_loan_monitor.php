<?php
session_start();
require_once __DIR__ . '/admin_access.php';
require_once __DIR__ . '/DBconnect.php';

$adminId = (int) $_SESSION['user_id'];

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function run_query(mysqli $conn, string $sql, string $types, ...$values): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
}

// Delete a loan and reverse its funding. Call inside a transaction.
function void_loan(mysqli $conn, int $loanId, int $adminId): void
{
    $loan = run_query($conn, 'SELECT l.lenderID FROM Loan l JOIN Looks_After la ON la.Loan_ID = l.loanID AND la.Admin_id = ? WHERE l.loanID = ? FOR UPDATE', 'ii', $adminId, $loanId)->get_result()->fetch_assoc();
    if (!$loan) {
        throw new RuntimeException('You can only void a loan that you look after.');
    }
    $lenderId = (int) $loan['lenderID'];

    $report = run_query($conn, 'SELECT status FROM Report WHERE generates_loanID = ? FOR UPDATE', 'i', $loanId)->get_result()->fetch_assoc();
    if ($report && $report['status'] === 'Paid') {
        throw new RuntimeException('A paid loan cannot be voided.');
    }

    $funds = run_query($conn, 'SELECT ApplicationID FROM Funds WHERE LoanId = ? AND LenderID = ?', 'ii', $loanId, $lenderId)->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($funds as $fund) {
        $applicationId = (int) $fund['ApplicationID'];
        $application = run_query($conn, 'SELECT applicantID FROM Application WHERE TransID = ? FOR UPDATE', 'i', $applicationId)->get_result()->fetch_assoc();
        $share = run_query($conn, 'SELECT Due_payment FROM Schedule WHERE UserID = ? AND transID = ? AND did_lend = 1 FOR UPDATE', 'ii', $lenderId, $applicationId)->get_result()->fetch_assoc();

        if ($application && $share) {
            // Return the outstanding money from the borrower to the lender.
            $amount = $share['Due_payment'];
            $borrowerId = (int) $application['applicantID'];
            run_query($conn, 'UPDATE End_User SET Balance = Balance - ? WHERE ID = ?', 'si', $amount, $borrowerId);
            run_query($conn, 'UPDATE End_User SET Balance = Balance + ? WHERE ID = ?', 'si', $amount, $lenderId);
        }
        run_query($conn, 'DELETE FROM Schedule WHERE UserID = ? AND transID = ? AND did_lend = 1 AND did_borrow = 0', 'ii', $lenderId, $applicationId);
        run_query($conn, 'DELETE FROM Lending_history WHERE user_id = ? AND lender_transId = ?', 'ii', $lenderId, $applicationId);
    }

    run_query($conn, 'DELETE FROM Funds WHERE LoanId = ? AND LenderID = ?', 'ii', $loanId, $lenderId);
    // The report is kept as a record of the cancelled loan.
    run_query($conn, "UPDATE Report SET status = 'Cancelled' WHERE generates_loanID = ?", 'i', $loanId);
    run_query($conn, 'DELETE FROM Loan WHERE loanID = ?', 'i', $loanId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loanId = (int) ($_POST['loan_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $message = 'Invalid request.';
    try {
        if ($action === 'monitor') {
            run_query($conn, 'INSERT IGNORE INTO Looks_After (Loan_ID, Admin_id) SELECT loanID, ? FROM Loan WHERE loanID = ?', 'ii', $adminId, $loanId);
            $message = "You are now looking after loan #$loanId.";
        } elseif ($action === 'void') {
            $conn->begin_transaction();
            void_loan($conn, $loanId, $adminId);
            $conn->commit();
            $message = "Loan #$loanId was voided and deleted.";
        }
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $message = 'Could not update the loan. Please try again.';
    } catch (RuntimeException $e) {
        $conn->rollback();
        $message = $e->getMessage();
    }
    $_SESSION['loan_message'] = $message;
    header('Location: admin_loan_monitor.php');
    exit;
}

$message = $_SESSION['loan_message'] ?? '';
unset($_SESSION['loan_message']);
$loans = run_query($conn, '
    SELECT l.loanID, l.lenderID, l.interest_rate, l.interest_type,
           (SELECT GROUP_CONCAT(f.ApplicationID) FROM Funds f WHERE f.LoanId = l.loanID) AS applications,
           (SELECT r.status FROM Report r WHERE r.generates_loanID = l.loanID LIMIT 1) AS status,
           (SELECT GROUP_CONCAT(la.Admin_id ORDER BY la.Admin_id) FROM Looks_After la WHERE la.Loan_ID = l.loanID) AS admins,
           EXISTS (SELECT 1 FROM Looks_After la WHERE la.Loan_ID = l.loanID AND la.Admin_id = ?) AS mine
    FROM Loan l
    ORDER BY l.loanID DESC', 'i', $adminId)->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Loan monitoring | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link">
            <li><a href="home.php">Home</a></li>
            <li><a href="admin_monitor.php">Account monitoring</a></li>
            <li><a href="admin_check_applications.php">Applications</a></li>
            <li><a class="active" href="admin_loan_monitor.php">Loan monitoring</a></li>
            <li><a href="admin_report_monitor.php">Report monitoring</a></li>
            <li><a href="profile.php">Profile</a></li>
        </ul>
    </nav></header>
    <main class="landing_main app_main"><section class="signin_card card_wide">
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">▤</span><div><h1>Loan monitoring</h1><p>You can void only the loans you look after. Voiding deletes the loan and returns the money to the lender.</p></div></div>
    <div class="action_links"><a href="loans.php">View loans and derived interest →</a></div>
    <?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if (!$loans): ?>
        <p>No loans found.</p>
    <?php else: ?>
    <div class="scroll"><table>
        <tr><th>Loan ID</th><th>Lender ID</th><th>Application</th><th>Rate</th><th>Interest type</th><th>Status</th><th>Admin IDs</th><th>Action</th></tr>
        <?php foreach ($loans as $loan): ?>
        <tr>
            <td><?= (int) $loan['loanID'] ?></td>
            <td><?= (int) $loan['lenderID'] ?></td>
            <td><?= h($loan['applications'] ?? '—') ?></td>
            <td><?= h($loan['interest_rate']) ?>%</td>
            <td><?= h($loan['interest_type']) ?></td>
            <td><?= h($loan['status'] ?? 'No report') ?></td>
            <td><?= h($loan['admins'] ?? 'None') ?></td>
            <td>
                <form method="post">
                    <input type="hidden" name="admin_form_token" value="<?= h($_SESSION['admin_form_token']) ?>">
                    <input type="hidden" name="loan_id" value="<?= (int) $loan['loanID'] ?>">
                    <?php if (!(int) $loan['mine']): ?>
                        <button name="action" value="monitor">Look after loan</button>
                    <?php elseif ($loan['status'] !== 'Paid'): ?>
                        <button name="action" value="void" onclick="return confirm('Void and permanently delete this loan?')">Make null and void</button>
                    <?php endif; ?>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
    </section></main>
</body>
</html>
