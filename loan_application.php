<?php
session_start();
require_once __DIR__ . '/account_access.php';
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php#signin');
    exit;
}

require_once __DIR__ . '/DBconnect.php';
$userId = (int) $_SESSION['user_id'];
$error = '';
$success = $_SESSION['loan_application_success'] ?? '';
unset($_SESSION['loan_application_success']);
$_SESSION['loan_application_token'] ??= bin2hex(random_bytes(32));

$roleStmt = $conn->prepare('SELECT is_borrower FROM End_User WHERE ID = ?');
if (!$roleStmt) {
    http_response_code(500);
    exit('Could not check borrower account.');
}
$roleStmt->bind_param('i', $userId);
$roleStmt->execute();
$roleStmt->bind_result($borrowerFlag);
$hasAccount = $roleStmt->fetch();
$roleStmt->close();
if (!$hasAccount || (int) $borrowerFlag !== 1) {
    http_response_code(403);
    exit('Only registered borrowers can apply for a loan.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $amountInput = is_string($_POST['loan_amount'] ?? null) ? trim($_POST['loan_amount']) : '';
    $dueDate = is_string($_POST['due_date'] ?? null) ? trim($_POST['due_date']) : '';
    $date = DateTime::createFromFormat('!Y-m-d', $dueDate);
    $validDate = $date && $date->format('Y-m-d') === $dueDate && $dueDate > date('Y-m-d');
    $validAmount = preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $amountInput) === 1 && (float) $amountInput > 0;

    if (!is_string($token) || !hash_equals($_SESSION['loan_application_token'], $token)) {
        http_response_code(400);
        exit('Invalid request. Reload the page and try again.');
    } elseif (!$validAmount) {
        $error = 'Enter a loan amount greater than zero, with up to two decimal places.';
    } elseif (!$validDate) {
        $error = 'Choose a payment due date after today.';
    } else {
        $amount = (float) $amountInput;
        $stmt = $conn->prepare('INSERT INTO Application (applicantID, Due_date, loan_amount, is_Approved, is_Rejected) VALUES (?, ?, ?, 0, 0)');
        if (!$stmt) {
            $error = 'Could not prepare the application. Check the Application table schema.';
        } else {
            $stmt->bind_param('isd', $userId, $dueDate, $amount);
            $conn->begin_transaction();
            try {
                $stmt->execute();
                $transactionId = $conn->insert_id;
                $history = $conn->prepare('INSERT INTO Borrowing_history (user_id, borrower_transId) VALUES (?, ?)');
                $history->bind_param('ii', $userId, $transactionId);
                $history->execute();
                $history->close();
                $conn->commit();
                $_SESSION['loan_application_success'] = 'Application submitted. Transaction ID: ' . $transactionId . '.';
                $stmt->close();
                header('Location: loan_application.php');
                exit;
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $error = 'Could not submit the application. Please try again.';
            }
            $stmt->close();
        }
    }
}

$applications = [];
$listStmt = $conn->prepare('SELECT TransID, loan_amount, Due_date, is_Approved, is_Rejected FROM Application WHERE applicantID = ? ORDER BY TransID DESC');
if ($listStmt) {
    $listStmt->bind_param('i', $userId);
    $listStmt->execute();
    $result = $listStmt->get_result();
    if ($result) {
        $applications = $result->fetch_all(MYSQLI_ASSOC);
    }
    $listStmt->close();
}
$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Apply for a loan | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .application_table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        .application_table th, .application_table td { padding: .7rem; text-align: left; border-bottom: 1px solid #d8dce2; }
        .application_table th { background: #f4f6f8; }
        .table_wrap { overflow-x: auto; }
        .form_message { padding: .75rem; }
    </style>
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="profile.php">Profile</a></li></ul>
    </nav></header>
    <main class="landing_main"><section class="signin_card">
        <div class="signin_intro"><span class="signin_icon" aria-hidden="true">+</span><div><h1>Apply for a loan</h1><p>Enter the amount you need and the payment due date.</p></div></div>
        <?php if ($success !== ''): ?><p class="form_message" role="status"><?= h($success) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="form_message" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form class="stacked_form" method="post" action="loan_application.php">
            <input type="hidden" name="token" value="<?= h($_SESSION['loan_application_token']) ?>">
            <label for="loan_amount">Loan amount</label>
            <input id="loan_amount" name="loan_amount" type="number" min="0.01" step="0.01" required value="<?= h($_POST['loan_amount'] ?? '') ?>">
            <label for="due_date">Payment due date</label>
            <input id="due_date" name="due_date" type="date" min="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required value="<?= h($_POST['due_date'] ?? '') ?>">
            <button class="signin_button" type="submit">Submit application</button>
        </form>
        <h2>Your applications</h2>
        <?php if (!$applications): ?>
            <p>No applications submitted yet.</p>
        <?php else: ?>
            <div class="table_wrap"><table class="application_table"><thead><tr><th>Transaction ID</th><th>Amount</th><th>Due date</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($applications as $application): ?>
                <?php $status = (int) $application['is_Approved'] === 1 ? 'Approved' : ((int) $application['is_Rejected'] === 1 ? 'Rejected' : 'Pending'); ?>
                <tr><td><?= h($application['TransID']) ?></td><td><?= h($application['loan_amount']) ?></td><td><?= h($application['Due_date']) ?></td><td><?= h($status) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section></main>
</body>
</html>
