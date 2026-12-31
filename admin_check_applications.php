<?php
session_start();
require_once __DIR__ . '/admin_access.php';
require_once "DBconnect.php";


$admin_id = (int) $_SESSION['user_id'];
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $trans_id    = (int) $_POST['trans_id'];
    $loan_amount = (float) $_POST['loan_amount'];
    $due_date    = $_POST['due_date'];
    $action      = $_POST['action']; // 'approve' or 'reject'

    $is_approved = ($action === 'approve') ? 1 : 0;
    $is_rejected = ($action === 'reject')  ? 1 : 0;

    $conn->begin_transaction();
    try {
        // 1. Update application status and optional admin edits
        $stmt1 = $conn->prepare("
            UPDATE Application
            SET loan_amount = ?, due_date = ?, is_approved = ?, is_rejected = ?
            WHERE trans_id = ?
        ");
        $stmt1->bind_param("dsiii", $loan_amount, $due_date, $is_approved, $is_rejected, $trans_id);
        $stmt1->execute();

        // 2. Log admin review in Checks (INSERT IGNORE avoids duplicate PK error on re-check)
        $stmt2 = $conn->prepare("
            INSERT IGNORE INTO Checks (admin_id, trans_id)
            VALUES (?, ?)
        ");
        $stmt2->bind_param("ii", $admin_id, $trans_id);
        $stmt2->execute();

        $conn->commit();
        $message = "Application #$trans_id " . ($is_approved ? "approved" : "rejected") . ".";
    } catch (Exception $e) {
        $conn->rollback();
        $message = "Error updating application: " . $e->getMessage();
    }
}

$pending = $conn->query("
    SELECT trans_id, loan_amount, due_date
    FROM Application
    WHERE is_approved = 0 AND is_rejected = 0
    ORDER BY due_date ASC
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
            <th>Loan Amount</th>
            <th>Due Date</th>
            <th>Action</th>
        </tr>
        <?php while ($row = $pending->fetch_assoc()): ?>
        <tr>
            <form method="post"><input type="hidden" name="admin_form_token" value="<?= htmlspecialchars($_SESSION['admin_form_token'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="admin_form_token" value="<?= htmlspecialchars($_SESSION['admin_form_token'], ENT_QUOTES, 'UTF-8') ?>">
                <td>
                    <?= $row['trans_id'] ?>
                    <input type="hidden" name="trans_id" value="<?= $row['trans_id'] ?>">
                </td>
                <td>
                    <input type="number" step="0.01" name="loan_amount" value="<?= $row['loan_amount'] ?>" required>
                </td>
                <td>
                    <input type="date" name="due_date" value="<?= $row['due_date'] ?>" required>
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
