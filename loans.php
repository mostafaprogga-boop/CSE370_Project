<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['account_type']) || $_SESSION['account_type'] !== 'user') {
    header('Location: index.php#signin');
    exit;
}
require_once __DIR__ . '/DBconnect.php';
$userId = (int) $_SESSION['user_id'];
$error = '';
$success = $_SESSION['loan_created'] ?? '';
unset($_SESSION['loan_created']);
$_SESSION['loan_create_token'] ??= bin2hex(random_bytes(32));

$stmt = $conn->prepare('SELECT is_lender, is_restricted FROM End_User WHERE ID = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$stmt->bind_result($isLender, $isRestricted);
$hasAccount = $stmt->fetch();
$stmt->close();
if (!$hasAccount || (int) $isLender !== 1 || (int) $isRestricted === 1) {
    http_response_code(403);
    exit('An active lender account is required to create a loan.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $rateText = is_string($_POST['interest_rate'] ?? null) ? trim($_POST['interest_rate']) : '';
    $interestType = is_string($_POST['interest_type'] ?? null) ? trim($_POST['interest_type']) : '';
    $validRate = preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $rateText) === 1 && (float) $rateText >= 0 && (float) $rateText <= 999.99;
    if (!is_string($token) || !hash_equals($_SESSION['loan_create_token'], $token)) {
        http_response_code(400);
        exit('Invalid request. Reload the page and try again.');
    } elseif (!$validRate || !in_array($interestType, ['Simple', 'Compound'], true)) {
        $error = 'Enter a valid interest rate and choose an interest type.';
    } else {
        $rate = (float) $rateText;
        $insert = $conn->prepare('INSERT INTO Loan (lenderID, interest_rate, interest_type) VALUES (?, ?, ?)');
        if (!$insert) {
            $error = 'Could not prepare the loan. Check the Loan table schema.';
        } else {
            $insert->bind_param('ids', $userId, $rate, $interestType);
            if ($insert->execute()) {
                $_SESSION['loan_created'] = 'Loan #' . $conn->insert_id . ' created and available for admin monitoring.';
                $insert->close();
                header('Location: loans.php');
                exit;
            }
            $insert->close();
            $error = 'Could not create the loan. Please try again.';
        }
    }
}

$list = $conn->prepare('SELECT loanID, interest_rate, interest_type, is_void FROM Loan WHERE lenderID = ? ORDER BY loanID DESC');
$list->bind_param('i', $userId);
$list->execute();
$result = $list->get_result();
$loans = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$list->close();
$conn->close();

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Loans | FundPeer</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <header class="site_header"><nav class="site_nav"><a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a><ul class="nav_link"><li><a href="home.php">Home</a></li><li><a href="profile.php">Profile</a></li></ul></nav></header>
    <main class="workspace_main"><section class="workspace_card">
        <h1>Loan management</h1>
        <p>Create a loan record for your lender account. Admins can assign and monitor it.</p>
        <?php if ($success !== ''): ?><p class="workspace_notice" role="status"><?= h($success) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="workspace_error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form class="workspace_form" method="post">
            <input type="hidden" name="token" value="<?= h($_SESSION['loan_create_token']) ?>">
            <label for="interest_rate">Interest rate (%)</label>
            <input id="interest_rate" type="number" name="interest_rate" min="0" max="999.99" step="0.01" required value="<?= h($_POST['interest_rate'] ?? '') ?>">
            <label for="interest_type">Interest type</label>
            <select id="interest_type" name="interest_type" required><option value="Simple">Simple</option><option value="Compound">Compound</option></select>
            <button class="workspace_button" type="submit">Create loan</button>
        </form>
        <h2>Your loans</h2>
        <?php if (!$loans): ?><p>No loans created yet.</p><?php else: ?>
        <div class="workspace_table_wrap"><table class="workspace_table"><thead><tr><th>Loan ID</th><th>Interest rate</th><th>Interest type</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($loans as $loan): ?><tr><td><?= h($loan['loanID']) ?></td><td><?= h($loan['interest_rate']) ?>%</td><td><?= h($loan['interest_type']) ?></td><td><?= (int) $loan['is_void'] ? 'Null and void' : 'Active' ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section></main>
</body>
</html>
