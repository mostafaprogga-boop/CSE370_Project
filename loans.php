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
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
        .table_wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #d8dce2; padding: .55rem; text-align: left; }
    </style>
</head>
<body>
    <p><a href="home.php">Home</a> · <a href="admin_loan_monitor.php">Loan monitoring</a></p>
    <h1>Loans and derived interest</h1>
    <?php render_loan_table($loans); ?>
</body>
</html>
