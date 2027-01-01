<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type'])) {
    header('Location: index.php#signin');
    exit;
}
require_once 'DBconnect.php';

$user_id = (int) $_SESSION['user_id'];
$is_lender = false;
if ($_SESSION['account_type'] === 'user') {
    $r = $conn->prepare("SELECT is_lender FROM End_User WHERE ID = ?");
    $r->bind_param('i', $user_id);
    $r->execute();
    $r->bind_result($flag);
    $is_lender = $r->fetch() && (int) $flag === 1;
    $r->close();
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_lender) {
    $rate = (float) $_POST['interest_rate'];
    $type = in_array($_POST['interest_type'] ?? '', ['Simple', 'Compound'], true) ? $_POST['interest_type'] : 'Simple';
    $stmt = $conn->prepare("INSERT INTO Loan (interest_rate, interest_type, LenderID, is_void) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('dsi', $rate, $type, $user_id);
    $message = $stmt->execute() ? "Loan #" . $stmt->insert_id . " created." : "Error: " . $stmt->error;
}

$loans = $conn->query("
    SELECT l.LoanID, l.LenderID, COALESCE(a.loan_amount, 0) AS principal,
           l.interest_rate, l.interest_type, l.is_void,
           CASE
               WHEN a.loan_amount IS NULL THEN 0
               WHEN l.interest_type = 'Simple' THEN ROUND(a.loan_amount * (l.interest_rate / 100), 2)
               ELSE ROUND(a.loan_amount * (POW(1 + (l.interest_rate / 100) / 12, 12) - 1), 2)
           END AS interest_amount
    FROM Loan l
    LEFT JOIN Funds f ON l.LoanID = f.LoanId
    LEFT JOIN Application a ON f.ApplicationID = a.TransID
    ORDER BY l.LoanID DESC
");
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>Loans</title></head>
<body>
    <p><a href="home.php">Home</a></p>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <?php if ($is_lender): ?>
    <h2>Create a Loan</h2>
    <form method="POST">
        Rate (%): <input type="number" step="0.01" min="0" name="interest_rate" required>
        Type: <select name="interest_type"><option>Simple</option><option>Compound</option></select>
        <button type="submit">Create Loan</button>
    </form>
    <?php endif; ?>

    <h2>All Loans &amp; Derived Interest</h2>
    <table border="1" cellpadding="8">
        <tr><th>Loan ID</th><th>Lender ID</th><th>Principal</th><th>Rate</th><th>Type</th><th>Interest</th><th>Status</th></tr>
        <?php while ($row = $loans->fetch_assoc()): ?>
        <tr>
            <td><?= (int) $row['LoanID'] ?></td>
            <td><?= (int) $row['LenderID'] ?></td>
            <td>৳<?= number_format((float) $row['principal'], 2) ?></td>
            <td><?= htmlspecialchars($row['interest_rate']) ?>%</td>
            <td><?= htmlspecialchars($row['interest_type']) ?></td>
            <td>৳<?= number_format((float) $row['interest_amount'], 2) ?></td>
            <td><?= (int) $row['is_void'] === 1 ? 'Null and void' : 'Active' ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
