<?php
session_start();
require_once __DIR__ . '/admin_access.php';
require_once __DIR__ . '/DBconnect.php';
require_once __DIR__ . '/funding_helpers.php';

// Loans are created only when a lender funds an application.
$loans = loan_rows($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Loans and interest | FundPeer</title>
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
            <li><a href="admin_check_applications.php">Applications</a></li>
            <li><a class="active" href="admin_loan_monitor.php">Loan monitoring</a></li>
            <li><a href="admin_report_monitor.php">Report monitoring</a></li>
            <li><a href="profile.php">Profile</a></li>
        </ul>
    </nav></header>
    <main class="landing_main app_main"><section class="signin_card card_wide">
    <a class="back_link" href="admin_loan_monitor.php">← Back to loan monitoring</a>
    <div class="signin_intro"><span class="signin_icon" aria-hidden="true">৳</span><div><h1>Loans and derived interest</h1><p>Overview of every funded loan, interest calculation, and report status.</p></div></div>
    <?php render_loan_table($loans); ?>
    </section></main>
</body>
</html>
