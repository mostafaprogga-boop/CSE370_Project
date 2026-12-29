<?php
session_start();
require_once "DBconnect.php";

// Replace with your actual logged-in lender session check
$lender_id = $_SESSION['user_id'] ?? 1;
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $application_id = (int) $_POST['application_id'];
    $loan_id        = (int) $_POST['loan_id'];
    $funded_amount  = (float) $_POST['funded_amount'];

    if ($funded_amount <= 0) {
        $message = "Funding amount must be greater than 0.";
    } else {
        $loan_check = $conn->prepare("SELECT LoanID FROM Loan WHERE LoanID = ? AND is_void = 0");
        if (!$loan_check) {
            $message = "Loan monitoring schema is not installed. An administrator must apply loan_monitor_schema.sql.";
        } else {
            $loan_check->bind_param("i", $loan_id);
            $loan_check->execute();
            $loan_check->store_result();
            $loan_is_active = $loan_check->num_rows > 0;
            $loan_check->close();
            if (!$loan_is_active) {
                $message = "This loan is null and void or does not exist, so it cannot be funded.";
            }
        }
        if ($message === "") {
        $conn->begin_transaction();
        try {
            $stmt1 = $conn->prepare("
                UPDATE End_User
                SET balance = balance - ?
                WHERE id = ? AND is_lender = 1 AND balance >= ?
            ");
            $stmt1->bind_param("did", $funded_amount, $lender_id, $funded_amount);
            $stmt1->execute();

            if ($stmt1->affected_rows === 0) {
                throw new Exception("Insufficient balance or account is not a registered lender.");
            }

        
            $stmt2 = $conn->prepare("
                INSERT INTO Funds (lender_id, application_id, loan_id, funded_amount)
                VALUES (?, ?, ?, ?)
            ");
            $stmt2->bind_param("iiid", $lender_id, $application_id, $loan_id, $funded_amount);
            $stmt2->execute();

            $stmt3 = $conn->prepare("
                INSERT IGNORE INTO Lending_History (user_id, lending_trans_id)
                VALUES (?, ?)
            ");
            $stmt3->bind_param("ii", $lender_id, $application_id);
            $stmt3->execute();

            $conn->commit();
            $message = "Successfully funded $" . number_format($funded_amount, 2) . " for Application #$application_id.";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Funding failed: " . $e->getMessage();
        }
        }
    }
}

$approved = $conn->query("
    SELECT trans_id, loan_amount, due_date
    FROM Application
    WHERE is_approved = 1
    ORDER BY due_date ASC
");

$loans = $conn->query("SELECT LoanID FROM Loan WHERE is_void = 0 ORDER BY LoanID DESC");
$loan_options = $loans->fetch_all(MYSQLI_ASSOC);

$totals = $conn->prepare("
    SELECT COALESCE(SUM(funded_amount), 0) AS total_funded
    FROM Funds
    WHERE lender_id = ?
");
$totals->bind_param("i", $lender_id);
$totals->execute();
$total_funded = $totals->get_result()->fetch_assoc()['total_funded'];
?>

<!DOCTYPE html>
<html>
<head><title>Fund Approved Loans</title></head>
<body>
    <h2>Approved Applications Open for Funding</h2>
    <p>Your Total Funded Amount: <strong>$<?= number_format($total_funded, 2) ?></strong></p>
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
            <td><?= $row['trans_id'] ?></td>
            <td>$<?= number_format($row['loan_amount'], 2) ?></td>
            <td><?= $row['due_date'] ?></td>
            <td>
                <form method="POST">
                    <input type="hidden" name="application_id" value="<?= $row['trans_id'] ?>">
                    <select name="loan_id" required>
                        <option value="">Select Loan ID</option>
                        <?php foreach ($loan_options as $l): ?>
                            <option value="<?= $l['LoanID'] ?>">Loan #<?= $l['LoanID'] ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" step="0.01" name="funded_amount" placeholder="Amount" required>
                    <button type="submit">Fund Loan</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
