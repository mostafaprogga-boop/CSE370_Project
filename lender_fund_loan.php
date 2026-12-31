<?php
session_start();
require_once "DBconnect.php";

$lender_id = $_SESSION['user_id'] ?? 1;
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $application_id = (int) $_POST['application_id'];
    $interest_rate  = (float) $_POST['interest_rate'];
    $interest_type  = $_POST['interest_type']; // 'Simple' or 'Compound'

    $conn->begin_transaction();
    try {
        // 1. Get approved application amount & due date
        $stmt0 = $conn->prepare("
            SELECT loan_amount, Due_date
            FROM Application
            WHERE TransID = ? AND is_Approved = 1
        ");
        $stmt0->bind_param("i", $application_id);
        $stmt0->execute();
        $stmt0->bind_result($loan_amount, $due_date);
        if (!$stmt0->fetch()) {
            $stmt0->close();
            throw new Exception("Approved application not found.");
        }
        $stmt0->close();

        // 2. Deduct lender balance if they are a lender with enough funds
        $stmt1 = $conn->prepare("
            UPDATE End_User
            SET Balance = Balance - ?
            WHERE ID = ? AND is_lender = 1 AND Balance >= ?
        ");
        $stmt1->bind_param("did", $loan_amount, $lender_id, $loan_amount);
        $stmt1->execute();
        if ($stmt1->affected_rows === 0) {
            throw new Exception("Insufficient balance or account is not a registered lender.");
        }
        $stmt1->close();

        // 3. Create Loan (with is_void = 0)
        $stmt2 = $conn->prepare("
            INSERT INTO Loan (interest_rate, interest_type, LenderID, is_void)
            VALUES (?, ?, ?, 0)
        ");
        $stmt2->bind_param("dsi", $interest_rate, $interest_type, $lender_id);
        $stmt2->execute();
        $loan_id = $conn->insert_id;
        $stmt2->close();

        // 4. Record link in Funds
        $stmt3 = $conn->prepare("
            INSERT INTO Funds (LenderID, ApplicationID, LoanId)
            VALUES (?, ?, ?)
        ");
        $stmt3->bind_param("iii", $lender_id, $application_id, $loan_id);
        $stmt3->execute();
        $stmt3->close();

        // 5. Record in Lending_history
        $stmt4 = $conn->prepare("
            INSERT IGNORE INTO Lending_history (user_id, lender_transId)
            VALUES (?, ?)
        ");
        $stmt4->bind_param("ii", $lender_id, $application_id);
        $stmt4->execute();
        $stmt4->close();

        // 6. Add to lender's Schedule
        $stmt5 = $conn->prepare("
            INSERT IGNORE INTO Schedule
                (UserID, did_borrow, did_lend, transID, amount_paid, over_due, dead_line, Due_payment)
            VALUES (?, 0, 1, ?, ?, 0.00, ?, 0.00)
        ");
        $stmt5->bind_param("iids", $lender_id, $application_id, $loan_amount, $due_date);
        $stmt5->execute();
        $stmt5->close();

        // 7. Auto-generate Report
        $stmt6 = $conn->prepare("
            INSERT INTO Report (report_TransId, status, generates_loanID)
            VALUES (?, 'active', ?)
        ");
        $stmt6->bind_param("ii", $application_id, $loan_id);
        $stmt6->execute();
        $report_id = $conn->insert_id;
        $stmt6->close();

        $conn->commit();
        $message = "Successfully funded Application #$application_id (Loan #$loan_id, Report #$report_id created).";
    } catch (Exception $e) {
        $conn->rollback();
        $message = "Funding failed: " . $e->getMessage();
    }
}

$approved = $conn->query("
    SELECT TransID, loan_amount, Due_date
    FROM Application
    WHERE is_Approved = 1
    ORDER BY Due_date ASC
");

$totals = $conn->prepare("
    SELECT COALESCE(SUM(a.loan_amount), 0) AS total_funded
    FROM Funds f
    JOIN Application a ON a.TransID = f.ApplicationID
    WHERE f.LenderID = ?
");
$totals->bind_param("i", $lender_id);
$totals->execute();
$total_funded = $totals->get_result()->fetch_assoc()['total_funded'];
$totals->close();
?>

<!DOCTYPE html>
<html>
<head><title>Fund Approved Loans</title></head>
<body>
    <h2>Approved Applications Open for Funding</h2>
    <p>Your Total Funded Amount: <strong>৳<?= number_format($total_funded, 2) ?></strong></p>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <table border="1" cellpadding="8">
        <tr>
            <th>Application ID</th>
            <th>Requested Amount</th>
            <th>Due Date</th>
            <th>Fund</th>
        </tr>
        <?php while ($row = $approved->fetch_assoc()): ?>
        <tr>
            <td><?= $row['TransID'] ?></td>
            <td>৳<?= number_format($row['loan_amount'], 2) ?></td>
            <td><?= $row['Due_date'] ?></td>
            <td>
                <form method="POST">
                    <input type="hidden" name="application_id" value="<?= $row['TransID'] ?>">
                    <input type="number" step="0.01" min="0" name="interest_rate" placeholder="Rate %" value="8.50" required>
                    <select name="interest_type" required>
                        <option value="Simple">Simple</option>
                        <option value="Compound">Compound</option>
                    </select>
                    <button type="submit">Fund Loan</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
