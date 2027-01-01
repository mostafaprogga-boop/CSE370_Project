<?php
session_start();
if (($_SESSION['account_type'] ?? '') !== 'user' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    header('Location: index.php#signin');
    exit;
}
require_once 'DBconnect.php';

$lender_id = (int) $_SESSION['user_id'];
$role = $conn->prepare("SELECT is_lender FROM End_User WHERE ID = ?");
$role->bind_param('i', $lender_id);
$role->execute();
$role->bind_result($is_lender);
if (!$role->fetch() || (int) $is_lender !== 1) {
    exit('Only registered lenders can fund loans.');
}
$role->close();

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app_id = (int) $_POST['application_id'];
    $rate   = (float) $_POST['interest_rate'];
    $type   = in_array($_POST['interest_type'] ?? '', ['Simple', 'Compound'], true) ? $_POST['interest_type'] : 'Simple';

    $conn->begin_transaction();
    try {
        $chk = $conn->prepare("SELECT 1 FROM Funds WHERE ApplicationID = ? LIMIT 1");
        $chk->bind_param('i', $app_id);
        $chk->execute();
        if ($chk->fetch()) throw new Exception('Already funded.');
        $chk->close();

        $s0 = $conn->prepare("SELECT loan_amount, Due_date FROM Application WHERE TransID = ? AND is_Approved = 1");
        $s0->bind_param('i', $app_id);
        $s0->execute();
        $s0->bind_result($amount, $due_date);
        if (!$s0->fetch()) throw new Exception('Approved application not found.');
        $s0->close();

        $s1 = $conn->prepare("UPDATE End_User SET Balance = Balance - ? WHERE ID = ? AND Balance >= ?");
        $s1->bind_param('did', $amount, $lender_id, $amount);
        $s1->execute();
        if ($s1->affected_rows === 0) throw new Exception('Insufficient balance.');

        $s2 = $conn->prepare("INSERT INTO Loan (interest_rate, interest_type, LenderID, is_void) VALUES (?, ?, ?, 0)");
        $s2->bind_param('dsi', $rate, $type, $lender_id);
        $s2->execute();
        $loan_id = $conn->insert_id;

        $s3 = $conn->prepare("INSERT INTO Funds (LenderID, ApplicationID, LoanId) VALUES (?, ?, ?)");
        $s3->bind_param('iii', $lender_id, $app_id, $loan_id);
        $s3->execute();

        $s4 = $conn->prepare("INSERT IGNORE INTO Lending_history (user_id, lender_transId) VALUES (?, ?)");
        $s4->bind_param('ii', $lender_id, $app_id);
        $s4->execute();

        $s5 = $conn->prepare("INSERT IGNORE INTO Schedule (UserID, did_borrow, did_lend, transID, amount_paid, over_due, dead_line, Due_payment) VALUES (?, 0, 1, ?, ?, 0.00, ?, 0.00)");
        $s5->bind_param('iids', $lender_id, $app_id, $amount, $due_date);
        $s5->execute();

        $s6 = $conn->prepare("INSERT INTO Report (report_TransId, status, generates_loanID) VALUES (?, 'active', ?)");
        $s6->bind_param('ii', $app_id, $loan_id);
        $s6->execute();
        $report_id = $conn->insert_id;

        $conn->commit();
        $message = "Funded App #$app_id (Loan #$loan_id, Report #$report_id).";
    } catch (Exception $e) {
        $conn->rollback();
        $message = 'Funding failed: ' . $e->getMessage();
    }
}

$approved = $conn->query("
    SELECT a.TransID, a.loan_amount, a.Due_date FROM Application a
    WHERE a.is_Approved = 1 AND NOT EXISTS (SELECT 1 FROM Funds f WHERE f.ApplicationID = a.TransID)
    ORDER BY a.Due_date ASC
");

$tot = $conn->prepare("SELECT COALESCE(SUM(a.loan_amount), 0) FROM Funds f JOIN Application a ON a.TransID = f.ApplicationID WHERE f.LenderID = ?");
$tot->bind_param('i', $lender_id);
$tot->execute();
$tot->bind_result($total_funded);
$tot->fetch();
$tot->close();
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>Fund Approved Loans</title></head>
<body>
    <p><a href="home.php">Home</a></p>
    <h2>Approved Applications Open for Funding</h2>
    <p>Total Funded: <strong>৳<?= number_format((float) $total_funded, 2) ?></strong></p>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>
    <table border="1" cellpadding="8">
        <tr><th>App ID</th><th>Amount</th><th>Due Date</th><th>Fund</th></tr>
        <?php while ($row = $approved->fetch_assoc()): ?>
        <tr>
            <td><?= (int) $row['TransID'] ?></td>
            <td>৳<?= number_format((float) $row['loan_amount'], 2) ?></td>
            <td><?= htmlspecialchars($row['Due_date']) ?></td>
            <td>
                <form method="POST">
                    <input type="hidden" name="application_id" value="<?= (int) $row['TransID'] ?>">
                    <input type="number" step="0.01" min="0" name="interest_rate" value="8.50" required>
                    <select name="interest_type"><option>Simple</option><option>Compound</option></select>
                    <button type="submit">Fund Loan</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
