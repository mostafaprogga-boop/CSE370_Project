<?php
session_start();
require_once __DIR__ . '/account_access.php';
if (!isset($_SESSION['user_id'], $_SESSION['account_type'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/DBconnect.php';
$lenders = $conn->query('SELECT `ID`, `email`, `phone` FROM `End_User` WHERE `is_lender` = 1 ORDER BY `ID`');
if (!$lenders) {
    $loadError = 'Could not load lender information.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lenders | FundPeer</title>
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
                <li><a href="home.php">Home</a></li>
                <li><a class="active" href="show_lender.php">Lender</a></li>
                <?php if ($_SESSION['account_type'] === 'user'): ?><li><a href="profile.php">Profile</a></li><?php endif; ?>
            </ul>
        </nav>
    </header>
    <main class="landing_main app_main">
        <section class="signin_card card_medium">
            <div class="signin_intro"><span class="signin_icon" aria-hidden="true">↗</span><div><h1>Lenders</h1><p>End users registered as lenders.</p></div></div>
            <?php if (isset($loadError)): ?>
                <p role="alert"><?php echo htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php else: ?>
                <div class="table_wrap">
                    <table>
                        <thead><tr><th scope="col">Lender ID</th><th scope="col">Email</th><th scope="col">Phone</th></tr></thead>
                        <tbody>
                        <?php if ($lenders->num_rows === 0): ?>
                            <tr><td colspan="3">No lenders found.</td></tr>
                        <?php else: ?>
                            <?php while ($lender = $lenders->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo (int) $lender['ID']; ?></td>
                                    <td><?php echo htmlspecialchars($lender['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($lender['phone'], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php $lenders->free(); ?>
            <?php endif; ?>
            <?php $conn->close(); ?>
        </section>
    </main>
</body>
</html>
