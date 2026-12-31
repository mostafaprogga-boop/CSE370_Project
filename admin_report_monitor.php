<?php
session_start();

if (($_SESSION['account_type'] ?? '') !== 'admin' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    http_response_code(403);
    exit('Admins only. Please log in.');
}

require_once __DIR__ . '/DBconnect.php';
$_SESSION['report_token'] ??= bin2hex(random_bytes(32));

function report_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $reportId = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
    $transId = filter_input(INPUT_POST, 'trans_id', FILTER_VALIDATE_INT);
    $status = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : '';
    if (!is_string($token) || !hash_equals($_SESSION['report_token'], $token)
        || $reportId === false || $reportId === null || !$transId
        || !in_array($status, ['Active', 'Paid', 'Cancelled'], true)) {
        http_response_code(400);
        exit('Invalid report update. Status must be Active, Paid or Cancelled.');
    }

    try {
        // A report for a deleted loan can only be Cancelled.
        $stmt = $conn->prepare("UPDATE Report SET status = ? WHERE ReportId = ? AND report_TransId = ? AND (? = 'Cancelled' OR EXISTS (SELECT 1 FROM Loan WHERE Loan.loanID = Report.generates_loanID))");
        $stmt->bind_param('siis', $status, $reportId, $transId, $status);
        $stmt->execute();
        $_SESSION['report_message'] = $stmt->affected_rows > 0 ? 'Report status updated.' : 'No change made. The report may already have that status or no longer exist.';
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $_SESSION['report_message'] = 'Could not update the report status.';
    }
    header('Location: admin_report_monitor.php');
    exit;
}

$message = $_SESSION['report_message'] ?? '';
unset($_SESSION['report_message']);
$result = $conn->query('SELECT r.ReportId, r.report_TransId, r.status, r.generates_loanID, a.applicantID FROM Report r LEFT JOIN Application a ON a.TransID = r.report_TransId ORDER BY r.ReportId DESC, r.report_TransId DESC');
$reports = $result->fetch_all(MYSQLI_ASSOC);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report monitoring | FundPeer</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1100px; margin: 2rem auto; padding: 0 1rem; color: #20242a; }
        .scroll { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #d8dce2; padding: .6rem; text-align: left; }
        th { background: #f4f6f8; }
        input, button { font: inherit; padding: .4rem; }
        button { cursor: pointer; }
    </style>
</head>
<body>
    <p><a href="home.php">Home</a></p>
    <h1>Report monitoring</h1>
    <p>Review reports and update their status when needed.</p>
    <?php if ($message !== ''): ?><p role="status"><?= report_escape($message) ?></p><?php endif; ?>
    <?php if (!$reports): ?>
        <p>No reports found.</p>
    <?php else: ?>
    <div class="scroll"><table>
        <thead><tr><th>Report ID</th><th>Application ID</th><th>Applicant ID</th><th>Loan ID</th><th>Status</th><th>Update status</th></tr></thead>
        <tbody>
        <?php foreach ($reports as $report): ?>
            <tr>
                <td><?= report_escape($report['ReportId']) ?></td>
                <td><?= report_escape($report['report_TransId']) ?></td>
                <td><?= report_escape($report['applicantID']) ?></td>
                <td><?= report_escape($report['generates_loanID']) ?></td>
                <td><?= report_escape($report['status']) ?></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="token" value="<?= report_escape($_SESSION['report_token']) ?>">
                        <input type="hidden" name="report_id" value="<?= report_escape($report['ReportId']) ?>">
                        <input type="hidden" name="trans_id" value="<?= report_escape($report['report_TransId']) ?>">
                        <select name="status" aria-label="Status for report <?= report_escape($report['ReportId']) ?>, application <?= report_escape($report['report_TransId']) ?>">
                            <?php foreach (['Active', 'Paid', 'Cancelled'] as $option): ?>
                                <option<?= $report['status'] === $option ? ' selected' : '' ?>><?= $option ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit">Save</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</body>
</html>
