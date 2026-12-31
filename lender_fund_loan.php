<?php
session_start();
require_once __DIR__ . '/account_access.php';
if (($_SESSION['account_type'] ?? '') !== 'user' || (int) ($_SESSION['user_id'] ?? 0) < 1) {
    http_response_code(403);
    exit('Lenders only. Please log in.');
}
require_once __DIR__ . '/DBconnect.php';
require_once __DIR__ . '/funding_helpers.php';

$lenderId = (int) $_SESSION['user_id'];
if (lender_notification_count($conn, $lenderId) === null) {
    http_response_code(403);
    exit('Lenders only.');
}
$_SESSION['fund_token'] ??= bin2hex(random_bytes(32));

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Work in whole paisa to avoid rounding errors.
function to_cents($value): int
{
    return (int) round((float) $value * 100);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['fund_token'], $token)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    $applicationId = (int) ($_POST['application_id'] ?? 0);
    $input = is_string($_POST['funded_amount'] ?? null) ? trim($_POST['funded_amount']) : '';
    $rate = is_string($_POST['interest_rate'] ?? null) ? trim($_POST['interest_rate']) : '';
    $interestType = $_POST['interest_type'] ?? '';

    if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $input) !== 1 || to_cents($input) <= 0) {
        $message = 'Enter a funding amount greater than zero.';
    } elseif (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $rate) !== 1 || (float) $rate > 100
        || !in_array($interestType, ['Simple', 'Compound'], true)) {
        $message = 'Choose an interest rate from 0 to 100 and an interest type.';
    } else {
        try {
            $conn->begin_transaction();

            // Locking the application stops two lenders from over-funding it.
            $stmt = $conn->prepare('SELECT loan_amount, Due_date FROM Application WHERE TransID = ? AND is_Approved = 1 AND is_Rejected = 0 AND Due_date > CURDATE() AND applicantID <> ? FOR UPDATE');
            $stmt->bind_param('ii', $applicationId, $lenderId);
            $stmt->execute();
            $application = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$application) {
                throw new RuntimeException('This application is not open for funding.');
            }

            $stmt = $conn->prepare('SELECT COALESCE(SUM(Due_payment + amount_paid), 0) AS funded FROM Schedule WHERE transID = ? AND did_lend = 1');
            $stmt->bind_param('i', $applicationId);
            $stmt->execute();
            $funded = $stmt->get_result()->fetch_assoc()['funded'];
            $stmt->close();

            $remaining = to_cents($application['loan_amount']) - to_cents($funded);
            if ($remaining <= 0) {
                throw new RuntimeException('This application is already fully funded.');
            }
            if (to_cents($input) > $remaining) {
                throw new RuntimeException('Only ' . number_format($remaining / 100, 2) . ' is still needed.');
            }

            $stmt = $conn->prepare('SELECT LoanId FROM Funds WHERE LenderID = ? AND ApplicationID = ? LIMIT 1');
            $stmt->bind_param('ii', $lenderId, $applicationId);
            $stmt->execute();
            $alreadyFunded = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($alreadyFunded) {
                throw new RuntimeException('You have already funded this application.');
            }

            $stmt = $conn->prepare('UPDATE End_User SET Balance = Balance - ? WHERE ID = ? AND Balance >= ?');
            $stmt->bind_param('sis', $input, $lenderId, $input);
            $stmt->execute();
            $paid = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$paid) {
                throw new RuntimeException('Your balance is too low for this amount.');
            }

            // Credit the borrower in the same transaction.
            $stmt = $conn->prepare('UPDATE End_User u JOIN Application a ON a.applicantID = u.ID SET u.Balance = u.Balance + ? WHERE a.TransID = ?');
            $stmt->bind_param('si', $input, $applicationId);
            $stmt->execute();
            $stmt->close();

            // Every funding generates its own loan, linked to the application through Funds.
            // IDs still named in a report are not reused after a loan is deleted.
            $loanId = (int) $conn->query('SELECT GREATEST(COALESCE((SELECT MAX(loanID) FROM Loan), 0), COALESCE((SELECT MAX(generates_loanID) FROM Report), 0)) + 1 AS id')->fetch_assoc()['id'];
            $stmt = $conn->prepare('INSERT INTO Loan (loanID, lenderID, interest_rate, interest_type) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('iiss', $loanId, $lenderId, $rate, $interestType);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare('INSERT INTO Funds (LenderID, ApplicationID, LoanId) VALUES (?, ?, ?)');
            $stmt->bind_param('iii', $lenderId, $applicationId, $loanId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare('INSERT INTO Schedule (UserID, did_borrow, did_lend, transID, amount_paid, over_due, dead_line, Due_payment)
                VALUES (?, 0, 1, ?, 0, 0, ?, ?)
                ON DUPLICATE KEY UPDATE did_lend = 1, Due_payment = VALUES(Due_payment)');
            $stmt->bind_param('iiss', $lenderId, $applicationId, $application['Due_date'], $input);
            $stmt->execute();
            $stmt->close();

            // The report is saved in the same transaction as its loan.
            $reportId = (int) $conn->query('SELECT COALESCE(MAX(ReportId), 0) + 1 AS id FROM Report FOR UPDATE')->fetch_assoc()['id'];
            $stmt = $conn->prepare("INSERT INTO Report (ReportId, report_TransId, status, generates_loanID) VALUES (?, ?, 'Active', ?)");
            $stmt->bind_param('iii', $reportId, $applicationId, $loanId);
            $stmt->execute();
            $stmt->close();

            // Assign the new loan to the admin looking after the fewest loans.
            $stmt = $conn->prepare('INSERT INTO Looks_After (Loan_ID, Admin_id)
                SELECT ?, ad.ID FROM Admin ad LEFT JOIN Looks_After la ON la.Admin_id = ad.ID
                GROUP BY ad.ID ORDER BY COUNT(la.Loan_ID), ad.ID LIMIT 1');
            $stmt->bind_param('i', $loanId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $message = 'You funded ৳' . number_format((float) $input, 2) . " for application #$applicationId. Loan #$loanId created.";
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $message = 'Funding failed. Please try again.';
        } catch (RuntimeException $e) {
            $conn->rollback();
            $message = $e->getMessage();
        }
    }
    $_SESSION['fund_message'] = $message;
    header('Location: lender_fund_loan.php');
    exit;
}

$message = $_SESSION['fund_message'] ?? '';
unset($_SESSION['fund_message']);
$requests = open_requests($conn, $lenderId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Funding requests | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav" aria-label="Main navigation">
        <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
        <ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="schedule.php">Schedules</a></li><li><a href="profile.php">Profile</a></li></ul>
    </nav></header>
    <main class="landing_main app_main"><section class="signin_card card_wide">
        <div class="signin_intro"><span class="signin_icon" aria-hidden="true">৳</span><div><h1>Funding requests</h1><p>Fund part or all of an approved application, or leave it for other lenders.</p></div></div>
        <?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif; ?>
        <?php if (!$requests): ?>
            <p>No applications need funding right now.</p>
        <?php else: ?>
        <div class="table_wrap"><table>
            <thead><tr><th>Application</th><th>Requested</th><th>Still needed</th><th>Due date</th><th>Your amount</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $row): $remaining = (to_cents($row['loan_amount']) - to_cents($row['funded'])) / 100; ?>
                <tr>
                    <td><?= (int) $row['TransID'] ?></td>
                    <td>৳<?= number_format((float) $row['loan_amount'], 2) ?></td>
                    <td>৳<?= number_format($remaining, 2) ?></td>
                    <td><?= h($row['Due_date']) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="token" value="<?= h($_SESSION['fund_token']) ?>">
                            <input type="hidden" name="application_id" value="<?= (int) $row['TransID'] ?>">
                            <input type="number" name="funded_amount" min="0.01" max="<?= number_format($remaining, 2, '.', '') ?>" step="0.01" aria-label="Amount for application <?= (int) $row['TransID'] ?>" required>
                            <input type="number" name="interest_rate" min="0" max="100" step="0.01" placeholder="Rate %" aria-label="Interest rate" required>
                            <select name="interest_type" aria-label="Interest type"><option>Simple</option><option>Compound</option></select>
                            <button type="submit">Fund</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section></main>
</body>
</html>
