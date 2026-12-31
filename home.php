<?php
session_start();
require_once __DIR__ . '/account_access.php';

if (!isset($_SESSION['user_id'], $_SESSION['account_type'])) {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$accountType = $_SESSION['account_type'] === 'admin' ? 'Administrator' : 'End user';
$adminPost = null;
$openRequests = null;
if ($_SESSION['account_type'] === 'user') {
    require_once __DIR__ . '/DBconnect.php';
    require_once __DIR__ . '/funding_helpers.php';
    $openRequests = lender_notification_count($conn, $userId);
}
if ($_SESSION['account_type'] === 'admin') {
    require_once __DIR__ . '/DBconnect.php';
    $stmt = $conn->prepare('SELECT `post` FROM `Admin` WHERE `ID` = ?');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($adminPost);
        $stmt->fetch();
        $stmt->close();
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <header class="site_header">
        <nav class="site_nav" aria-label="Main navigation">
            <a class="brand" href="home.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
            <ul class="nav_link">
                <li><a class="active" href="home.php">Home</a></li>
                <li><a href="show_lender.php">Lender</a></li>
                <?php if ($openRequests !== null): ?><li><a href="lender_fund_loan.php">Funding requests (<?= $openRequests ?>)</a></li><?php endif; ?>
                <?php if ($_SESSION['account_type'] === 'admin'): ?>
                    <li><a href="admin_monitor.php">Account monitoring</a></li>
                    <li><a href="admin_check_applications.php">Applications</a></li>
                    <li><a href="admin_loan_monitor.php">Loan monitoring</a></li>
                    <li><a href="admin_report_monitor.php">Report monitoring</a></li>
                <?php endif; ?>
                <li><a href="profile.php">Profile</a></li>
            </ul>
        </nav>
    </header>
    <main class="landing_main app_main">
        <section class="signin_card card_medium">
            <div class="signin_intro">
                <span class="signin_icon" aria-hidden="true">✓</span>
                <div>
                    <h1>Welcome to FundPeer</h1>
                    <p>You are signed in as <?php echo htmlspecialchars($accountType, ENT_QUOTES, 'UTF-8'); ?> (ID <?php echo $_SESSION['account_type'] === 'admin' ? 'A-' : 'U-'; ?><?php echo $userId; ?>).</p>
                    <?php if ($openRequests): ?>
                        <p role="status"><a href="lender_fund_loan.php">Notification: <?= $openRequests ?> approved application(s) need funding.</a></p>
                    <?php endif; ?>
                    <?php if ($_SESSION['account_type'] === 'admin'): ?>
                        <p>Job position: <?php echo htmlspecialchars(trim((string) $adminPost) !== '' ? (string) $adminPost : 'Not specified', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
