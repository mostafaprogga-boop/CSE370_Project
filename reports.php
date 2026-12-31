<?php
session_start();
require_once "DBconnect.php";

$message = "";

// Update report status
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $report_id = (int) $_POST['report_id'];
    $status    = $_POST['status'];

    $allowed = ['active', 'paid', 'cancelled'];
    if (in_array($status, $allowed, true)) {
        $stmt = $conn->prepare("UPDATE Report SET status = ? WHERE ReportId = ?");
        $stmt->bind_param("si", $status, $report_id);
        if ($stmt->execute()) {
            $message = "Report #$report_id status updated to '$status'.";
        } else {
            $message = "Error updating report: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Optional status filter
$filter = $_GET['status'] ?? 'all';
$sql = "
    SELECT
        r.ReportId,
        r.report_TransId,
        r.generates_loanID,
        r.status,
        a.loan_amount,
        a.Due_date,
        l.interest_rate,
        l.interest_type
    FROM Report r
    LEFT JOIN Application a ON r.report_TransId = a.TransID
    LEFT JOIN Loan l ON r.generates_loanID = l.LoanID
";

if (in_array($filter, ['active', 'paid', 'cancelled'], true)) {
    $sql .= " WHERE r.status = ?";
    $stmt = $conn->prepare($sql . " ORDER BY r.ReportId DESC");
    $stmt->bind_param("s", $filter);
    $stmt->execute();
    $reports = $stmt->get_result();
} else {
    $reports = $conn->query($sql . " ORDER BY r.ReportId DESC");
}
?>

<!DOCTYPE html>
<html>
<head><title>Loan Reports</title></head>
<body>
    <h2>Loan Reports</h2>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <p>
        Filter:
        <a href="reports.php?status=all">All</a> |
        <a href="reports.php?status=active">Active</a> |
        <a href="reports.php?status=paid">Paid</a> |
        <a href="reports.php?status=cancelled">Cancelled</a>
    </p>

    <table border="1" cellpadding="8">
        <tr>
            <th>Report ID</th>
            <th>Transaction ID (App)</th>
            <th>Loan ID</th>
            <th>Loan Amount</th>
            <th>Interest</th>
            <th>Due Date</th>
            <th>Status</th>
            <th>Update Status</th>
        </tr>
        <?php while ($row = $reports->fetch_assoc()): ?>
        <tr>
            <td><?= $row['ReportId'] ?></td>
            <td><?= $row['report_TransId'] ?></td>
            <td><?= $row['generates_loanID'] ?></td>
            <td>৳<?= number_format((float) ($row['loan_amount'] ?? 0), 2) ?></td>
            <td><?= $row['interest_rate'] ?? '0' ?>% (<?= htmlspecialchars($row['interest_type'] ?? '—') ?>)</td>
            <td><?= $row['Due_date'] ?? '—' ?></td>
            <td><strong><?= ucfirst(htmlspecialchars($row['status'])) ?></strong></td>
            <td>
                <form method="POST">
                    <input type="hidden" name="report_id" value="<?= $row['ReportId'] ?>">
                    <select name="status">
                        <option value="active" <?= $row['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="paid" <?= $row['status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                        <option value="cancelled" <?= $row['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                    <button type="submit">Save</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
