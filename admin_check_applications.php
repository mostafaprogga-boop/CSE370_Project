<?php
session_start();
require_once "DBconnect.php";

$admin_id = $_SESSION['admin_id'] ?? (($_SESSION['account_type'] ?? '') === 'admin' ? $_SESSION['user_id'] : 1);
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $trans_id     = (int) $_POST['trans_id'];
    $applicant_id = (int) $_POST['applicant_id'];
    $loan_amount  = (float) $_POST['loan_amount'];
    $due_date     = $_POST['due_date'];
    $action       = $_POST['action']; // 'approve' or 'reject'

    $is_approved = ($action === 'approve') ? 1 : 0;
    $is_rejected = ($action === 'reject')  ? 1 : 0;

    $conn->begin_transaction();
    try {
        // 1. Update application status and optional admin edits
        $stmt1 = $conn->prepare("
            UPDATE Application
            SET loan_amount = ?, Due_date = ?, is_Approved = ?, is_Rejected = ?
            WHERE TransID = ?
        ");
        $stmt1->bind_param("dsiii", $loan_amount, $due_date, $is_approved, $is_rejected, $trans_id);
        $stmt1->execute();

        // 2. Log admin review in Checks (INSERT IGNORE avoids duplicate PK error on re-check)
        $stmt2 = $conn->prepare("
            INSERT IGNORE INTO Checks (TransId, Admin_id)
            VALUES (?, ?)
        ");
        $stmt2->bind_param("ii", $trans_id, $admin_id);
        $stmt2->execute();

        // 3. If approved, add to borrower's Schedule and Borrowing_history
        if ($is_approved === 1) {
            $stmt3 = $conn->prepare("
                INSERT IGNORE INTO Schedule
                    (UserID, did_borrow, did_lend, transID, amount_paid, over_due, dead_line, Due_payment)
                VALUES (?, 1, 0, ?, 0.00, 0.00, ?, ?)
            ");
            $stmt3->bind_param("iisd", $applicant_id, $trans_id, $due_date, $loan_amount);
            $stmt3->execute();

            $stmt4 = $conn->prepare("
                INSERT IGNORE INTO Borrowing_history (user_id, borrower_transId)
                VALUES (?, ?)
            ");
            $stmt4->bind_param("ii", $applicant_id, $trans_id);
            $stmt4->execute();
        }

        $conn->commit();
        $message = "Application #$trans_id " . ($is_approved ? "approved" : "rejected") . ".";
    } catch (Exception $e) {
        $conn->rollback();
        $message = "Error updating application: " . $e->getMessage();
    }
}

$pending = $conn->query("
    SELECT TransID, applicantID, loan_amount, Due_date
    FROM Application
    WHERE is_Approved = 0 AND is_Rejected = 0
    ORDER BY Due_date ASC
");
?>

<!DOCTYPE html>
<html>
<head><title>Check Applications</title></head>
<body>
    <h2>Pending Loan Applications</h2>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <table border="1" cellpadding="8">
        <tr>
            <th>Trans ID</th>
            <th>Applicant ID</th>
            <th>Loan Amount</th>
            <th>Due Date</th>
            <th>Action</th>
        </tr>
        <?php while ($row = $pending->fetch_assoc()): ?>
        <tr>
            <form method="POST">
                <td>
                    <?= $row['TransID'] ?>
                    <input type="hidden" name="trans_id" value="<?= $row['TransID'] ?>">
                    <input type="hidden" name="applicant_id" value="<?= $row['applicantID'] ?>">
                </td>
                <td><?= $row['applicantID'] ?></td>
                <td>
                    <input type="number" step="0.01" name="loan_amount" value="<?= $row['loan_amount'] ?>" required>
                </td>
                <td>
                    <input type="date" name="due_date" value="<?= $row['Due_date'] ?>" required>
                </td>
                <td>
                    <button type="submit" name="action" value="approve">Approve</button>
                    <button type="submit" name="action" value="reject">Reject</button>
                </td>
            </form>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
