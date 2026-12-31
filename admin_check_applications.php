<?php
session_start();
require_once __DIR__ . '/admin_access.php';
require_once __DIR__ . '/DBconnect.php';

$adminId = (int) $_SESSION['user_id'];

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $transId = (int) ($_POST['trans_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $amount = is_string($_POST['loan_amount'] ?? null) ? trim($_POST['loan_amount']) : '';
    $dueDate = is_string($_POST['due_date'] ?? null) ? trim($_POST['due_date']) : '';
    $date = DateTime::createFromFormat('!Y-m-d', $dueDate);
    $validInput = preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) === 1 && (float) $amount > 0
        && $date && $date->format('Y-m-d') === $dueDate && $dueDate > date('Y-m-d');

    if ($transId < 1 || !in_array($action, ['save', 'approve', 'reject'], true)) {
        $message = 'Invalid request.';
    } elseif ($action !== 'reject' && !$validInput) {
        $message = 'Enter an amount greater than zero and a due date after today.';
    } else {
        try {
            $conn->begin_transaction();

            // Lock the row so two admins cannot decide the same application.
            $stmt = $conn->prepare('SELECT applicantID, loan_amount, Due_date FROM Application WHERE TransID = ? AND is_Approved = 0 AND is_Rejected = 0 FOR UPDATE');
            $stmt->bind_param('i', $transId);
            $stmt->execute();
            $application = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$application) {
                $conn->rollback();
                $message = "Application #$transId is no longer pending.";
            } else {
                $applicantId = (int) $application['applicantID'];
                // A rejection keeps the values the borrower submitted.
                if ($action === 'reject') {
                    $amount = $application['loan_amount'];
                    $dueDate = $application['Due_date'];
                }
                $approved = $action === 'approve' ? 1 : 0;
                $rejected = $action === 'reject' ? 1 : 0;

                $stmt = $conn->prepare('UPDATE Application SET loan_amount = ?, Due_date = ?, is_Approved = ?, is_Rejected = ? WHERE TransID = ?');
                $stmt->bind_param('ssiii', $amount, $dueDate, $approved, $rejected, $transId);
                $stmt->execute();
                $stmt->close();

                if ($approved) {
                    $stmt = $conn->prepare('INSERT INTO Schedule (UserID, did_borrow, did_lend, transID, amount_paid, over_due, dead_line, Due_payment)
                        VALUES (?, 1, 0, ?, 0, 0, ?, ?)
                        ON DUPLICATE KEY UPDATE did_borrow = 1, dead_line = VALUES(dead_line), Due_payment = VALUES(Due_payment)');
                    $stmt->bind_param('iiss', $applicantId, $transId, $dueDate, $amount);
                    $stmt->execute();
                    $stmt->close();
                }

                $stmt = $conn->prepare('INSERT IGNORE INTO Checks (TransId, Admin_id) VALUES (?, ?)');
                $stmt->bind_param('ii', $transId, $adminId);
                $stmt->execute();
                $stmt->close();

                $conn->commit();
                $done = ['save' => 'updated', 'approve' => 'approved and added to the schedule', 'reject' => 'rejected'];
                $message = "Application #$transId {$done[$action]}.";
            }
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $message = 'Could not update the application. Please try again.';
        }
    }

    $_SESSION['check_message'] = $message;
    header('Location: admin_check_applications.php');
    exit;
}

$message = $_SESSION['check_message'] ?? '';
unset($_SESSION['check_message']);
$pending = $conn->query('SELECT TransID, applicantID, loan_amount, Due_date FROM Application WHERE is_Approved = 0 AND is_Rejected = 0 ORDER BY Due_date, TransID')->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Check applications | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link">
            <li><a href="home.php">Home</a></li>
            <li><a href="admin_monitor.php">Account monitoring</a></li>
            <li><a class="active" href="admin_check_applications.php">Applications</a></li>
            <li><a href="admin_loan_monitor.php">Loan monitoring</a></li>
            <li><a href="admin_report_monitor.php">Report monitoring</a></li>
            <li><a href="profile.php">Profile</a></li>
        </ul>
    </nav></header>
    <main class="landing_main app_main"><section class="signin_card card_wide">
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">✓</span><div><h1>Pending loan applications</h1><p>Review amounts, adjust due dates, and approve or reject requests.</p></div></div>
    <?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif; ?>
    <?php if (!$pending): ?>
        <p>No pending applications.</p>
    <?php else: ?>
    <div class="scroll"><table>
        <tr><th>Transaction ID</th><th>Applicant ID</th><th>Amount</th><th>Due date</th><th>Action</th></tr>
        <?php foreach ($pending as $row): $formId = 'application_' . (int) $row['TransID']; ?>
        <tr>
            <td><?= (int) $row['TransID'] ?></td>
            <td><?= (int) $row['applicantID'] ?></td>
            <td><input form="<?= $formId ?>" type="number" step="0.01" min="0.01" name="loan_amount" value="<?= h($row['loan_amount']) ?>" required></td>
            <td><input form="<?= $formId ?>" type="date" name="due_date" value="<?= h($row['Due_date']) ?>" required></td>
            <td>
                <form id="<?= $formId ?>" method="post">
                    <input type="hidden" name="admin_form_token" value="<?= h($_SESSION['admin_form_token']) ?>">
                    <input type="hidden" name="trans_id" value="<?= (int) $row['TransID'] ?>">
                    <button name="action" value="save">Save changes</button>
                    <button name="action" value="approve">Approve</button>
                    <button name="action" value="reject" formnovalidate>Reject</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
    </section></main>
</body>
</html>
