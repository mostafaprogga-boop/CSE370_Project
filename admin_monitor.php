<?php
session_start();
require_once __DIR__ . '/DBconnect.php';

$admin = ($_SESSION['account_type'] ?? '') === 'admin' ? (int) ($_SESSION['user_id'] ?? 0) : 0;
if ($admin < 1) {
    http_response_code(403);
    exit('Admins only. Please log in.');
}

$_SESSION['monitor_token'] ??= bin2hex(random_bytes(32));

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function stmt_rows(mysqli $conn, string $sql, string $types = '', ...$values): array
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        exit('Database query could not be prepared. Check that the database matches the project schema.');
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$values);
    }
    if (!$stmt->execute()) {
        http_response_code(500);
        exit('Database query failed. Check that the database matches the project schema.');
    }
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function render_table(array $rows): void
{
    if (!$rows) {
        echo '<p>No records.</p>';
        return;
    }
    echo '<div class="scroll"><table><thead><tr>';
    foreach (array_keys($rows[0]) as $column) {
        echo '<th>' . h($column) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $value) {
            echo '<td>' . h($value) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $uid = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    if (!is_string($token) || !hash_equals($_SESSION['monitor_token'], $token) || !$uid || $uid < 1) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        if (($_POST['confirm_delete'] ?? '') !== 'yes') {
            http_response_code(400);
            exit('Confirm account deletion.');
        }
        try {
            $delete = $conn->prepare('DELETE FROM End_User WHERE ID = ?');
            $delete->bind_param('i', $uid);
            $delete->execute();
            $_SESSION['monitor_message'] = $delete->affected_rows > 0
                ? 'End user account deleted.' : 'End user account not found.';
            $delete->close();
        } catch (mysqli_sql_exception $e) {
            $_SESSION['monitor_message'] = $e->getCode() === 1451
                ? 'This account is referenced by other records and cannot be deleted.'
                : 'Could not delete the account.';
        }
        header('Location: admin_monitor.php');
        exit;
    } elseif ($action === 'monitor') {
        $exists = stmt_rows($conn, 'SELECT ID FROM End_User WHERE ID = ?', 'i', $uid);
        if ($exists) {
            $stmt = $conn->prepare('INSERT IGNORE INTO Monitors (user_id, Admin_id) VALUES (?, ?)');
            if (!$stmt) {
                http_response_code(500);
                exit('Monitoring could not be saved. Check the Monitors table schema.');
            }
            $stmt->bind_param('ii', $uid, $admin);
            $stmt->execute();
            $stmt->close();
            $_SESSION['monitor_message'] = 'Account added to your monitoring list.';
        } else {
            $message = 'End user account not found.';
        }
    }
    header('Location: admin_monitor.php' . ($uid ? '?id=' . $uid : ''));
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$message = $_SESSION['monitor_message'] ?? '';
unset($_SESSION['monitor_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>End user account monitoring</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1050px; margin: 2rem auto; padding: 0 1rem; color: #20242a; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #d8dce2; padding: .55rem; text-align: left; vertical-align: top; }
        th { background: #f4f6f8; }
        .scroll { overflow-x: auto; margin: .75rem 0 1.5rem; }
        .muted { color: #59636e; }
        form { display: inline-block; }
        button { padding: .45rem .7rem; cursor: pointer; }
    </style>
</head>
<body>
<?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif; ?>
<?php if (!$id): ?>
    <h1>End user accounts</h1>
    <p class="muted">Review account roles, balance, overdue payments, and monitoring assignment.</p>
    <?php
    $users = stmt_rows($conn, "
        SELECT u.ID, u.email, u.phone, u.Balance, u.is_lender, u.is_borrower,
               (SELECT COUNT(*) FROM Schedule s
                WHERE s.UserID = u.ID AND s.did_borrow = 1 AND s.dead_line < CURDATE() AND s.Due_payment > 0) AS overdue_payments,
               EXISTS (SELECT 1 FROM Monitors m WHERE m.user_id = u.ID AND m.Admin_id = ?) AS monitored_by_you
        FROM End_User u
        ORDER BY overdue_payments DESC, u.ID
    ", 'i', $admin);
    ?>
    <?php if (!$users): ?>
        <p>No records.</p>
    <?php else: ?>
        <div class="scroll"><table>
            <thead><tr><th>ID</th><th>Email</th><th>Phone</th><th>Balance</th><th>Lender</th><th>Borrower</th><th>Overdue payments</th><th>Monitoring</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= (int) $user['ID'] ?></td>
                    <td><?= h($user['email']) ?></td>
                    <td><?= h($user['phone']) ?></td>
                    <td><?= h($user['Balance']) ?></td>
                    <td><?= (int) $user['is_lender'] ? 'Yes' : 'No' ?></td>
                    <td><?= (int) $user['is_borrower'] ? 'Yes' : 'No' ?></td>
                    <td><?= h($user['overdue_payments']) ?></td>
                    <td><?= (int) $user['monitored_by_you'] ? 'Assigned to you' : 'Unassigned' ?></td>
                    <td>
                        <a href="admin_monitor.php?id=<?= (int) $user['ID'] ?>">View profile</a> ·
                        <a href="admin_monitor.php?id=<?= (int) $user['ID'] ?>#delete">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
<?php else: ?>
    <?php
    $userRows = stmt_rows($conn, 'SELECT ID, phone, email, Data_of_Birth, NID, Balance, is_lender, is_borrower FROM End_User WHERE ID = ?', 'i', $id);
    if (!$userRows) {
        http_response_code(404);
        exit('End user account not found.');
    }
    $user = $userRows[0];
    $monitoring = stmt_rows($conn, 'SELECT EXISTS(SELECT 1 FROM Monitors WHERE user_id = ? AND Admin_id = ?) AS assigned', 'ii', $id, $admin);
    ?>
    <p><a href="admin_monitor.php">Back to all users</a></p>
    <h1>End user #<?= h($user['ID']) ?></h1>
    <p>Email: <?= h($user['email']) ?> · Phone: <?= h($user['phone']) ?> · Date of birth: <?= h($user['Data_of_Birth']) ?> · NID: <?= h($user['NID']) ?></p>
    <p>Balance: <?= h($user['Balance']) ?> · Lender: <?= (int) $user['is_lender'] ? 'Yes' : 'No' ?> · Borrower: <?= (int) $user['is_borrower'] ? 'Yes' : 'No' ?></p>
    <h2 id="delete">Delete account</h2>
    <p>Deletion is permanent. Related records may be deleted through database cascades. Other references may prevent deletion.</p>
    <form method="post">
        <input type="hidden" name="token" value="<?= h($_SESSION['monitor_token']) ?>">
        <input type="hidden" name="user_id" value="<?= h($id) ?>">
        <label><input type="checkbox" name="confirm_delete" value="yes" required> I understand this is permanent.</label>
        <button name="action" value="delete" onclick="return confirm('Permanently delete this account and any cascading records?')">Delete account</button>
    </form>
    <?php if (!(int) $monitoring[0]['assigned']): ?>
        <form method="post">
            <input type="hidden" name="token" value="<?= h($_SESSION['monitor_token']) ?>">
            <input type="hidden" name="user_id" value="<?= h($id) ?>">
            <button type="submit" name="action" value="monitor">Add to my monitoring list</button>
        </form>
    <?php else: ?>
        <p class="muted">This account is assigned to your monitoring list.</p>
    <?php endif; ?>

    <h2>Applications</h2>
    <?php render_table(stmt_rows($conn, 'SELECT TransID, loan_amount, Due_date, is_Approved, is_Rejected FROM Application WHERE applicantID = ? ORDER BY TransID DESC', 'i', $id)); ?>
    <h2>Repayment schedule</h2>
    <?php render_table(stmt_rows($conn, 'SELECT transID, did_borrow, did_lend, amount_paid, over_due, dead_line, Due_payment FROM Schedule WHERE UserID = ? ORDER BY dead_line, transID', 'i', $id)); ?>
    <h2>Lending history</h2>
    <?php render_table(stmt_rows($conn, 'SELECT lender_transId FROM Lending_history WHERE user_id = ? ORDER BY lender_transId DESC', 'i', $id)); ?>
    <h2>Borrowing history</h2>
    <?php render_table(stmt_rows($conn, 'SELECT borrower_transId FROM Borrowing_history WHERE user_id = ? ORDER BY borrower_transId DESC', 'i', $id)); ?>
    <h2>Loans funded by this user</h2>
    <?php render_table(stmt_rows($conn, 'SELECT LenderID, ApplicationID, LoanId FROM Funds WHERE LenderID = ? ORDER BY ApplicationID DESC', 'i', $id)); ?>
    <h2>Reports for this user’s applications</h2>
    <?php render_table(stmt_rows($conn, 'SELECT r.ReportId, r.report_TransId, r.status, r.generates_loanID FROM Report r JOIN Application a ON a.TransID = r.report_TransId WHERE a.applicantID = ? ORDER BY r.ReportId DESC', 'i', $id)); ?>
    <h2>Admin reviews of this user’s applications</h2>
    <?php render_table(stmt_rows($conn, 'SELECT c.TransId, c.Admin_id FROM Checks c JOIN Application a ON a.TransID = c.TransId WHERE a.applicantID = ? ORDER BY c.TransId DESC, c.Admin_id', 'i', $id)); ?>
<?php endif; ?>
</body>
</html>
