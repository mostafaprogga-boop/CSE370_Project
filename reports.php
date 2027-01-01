<?php
session_start();
if (($_SESSION['account_type'] ?? '') !== 'admin' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    exit('Admins only. Please log in.');
}
require_once 'DBconnect.php';

$allowed = ['active', 'paid', 'cancelled'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_id = (int) $_POST['report_id'];
    $status = $_POST['status'] ?? '';
    if (in_array($status, $allowed, true)) {
        $stmt = $conn->prepare("UPDATE Report SET status = ? WHERE ReportId = ?");
        $stmt->bind_param('si', $status, $report_id);
        $message = $stmt->execute() ? "Report #$report_id updated to '$status'." : "Error: " . $stmt->error;
    }
}

$filter = $_GET['status'] ?? 'all';
$sql = "SELECT r.ReportId, r.report_TransId, r.generates_loanID, r.status, a.loan_amount, a.Due_date, l.interest_rate, l.interest_type
        FROM Report r
        LEFT JOIN Application a ON r.report_TransId = a.TransID
        LEFT JOIN Loan l ON r.generates_loanID = l.LoanID";

if (in_array($filter, $allowed, true)) {
    $stmt = $conn->prepare($sql . " WHERE r.status = ? ORDER BY r.ReportId DESC");
    $stmt->bind_param('s', $filter);
    $stmt->execute();
    $reports = $stmt->get_result();
} else {
    $reports = $conn->query($sql . " ORDER BY r.ReportId DESC");
}
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>Loan Reports</title></head>
<body>
    <p><a href="home.php">Home</a></p>
    <h2>Loan Reports</h2>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>
    <p>Filter: <a href="?status=all">All</a> | <a href="?status=active">Active</a> | <a href="?status=paid">Paid</a> | <a href="?status=cancelled">Cancelled</a></p>
    <table border="1" cellpadding="8">
        <tr><th>Report ID</th><th>App ID</th><th>Loan ID</th><th>Amount</th><th>Interest</th><th>Due Date</th><th>Status</th><th>Update</th></tr>
        <?php while ($row = $reports->fetch_assoc()): ?>
        <tr>
            <td><?= (int) $row['ReportId'] ?></td>
            <td><?= (int) $row['report_TransId'] ?></td>
            <td><?= (int) $row['generates_loanID'] ?></td>
            <td>৳<?= number_format((float) ($row['loan_amount'] ?? 0), 2) ?></td>
            <td><?= htmlspecialchars($row['interest_rate'] ?? '0') ?>% (<?= htmlspecialchars($row['interest_type'] ?? '—') ?>)</td>
            <td><?= htmlspecialchars($row['Due_date'] ?? '—') ?></td>
            <td><?= ucfirst(htmlspecialchars($row['status'])) ?></td>
            <td>
                <form method="POST">
                    <input type="hidden" name="report_id" value="<?= (int) $row['ReportId'] ?>">
                    <select name="status">
                        <?php foreach ($allowed as $opt): ?>
                            <option value="<?= $opt ?>" <?= $row['status'] === $opt ? 'selected' : '' ?>><?= ucfirst($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Save</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
