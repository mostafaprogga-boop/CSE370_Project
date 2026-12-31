<?php
// Copy a user's settled schedule entries into their histories.
// Settled: nothing due, nothing overdue and the deadline has passed.
// Safe to call repeatedly: existing history rows are ignored.
function settle_histories(mysqli $conn, int $userId): void
{
    $targets = [
        'did_borrow' => 'Borrowing_history (user_id, borrower_transId)',
        'did_lend' => 'Lending_history (user_id, lender_transId)',
    ];
    foreach ($targets as $role => $target) {
        $stmt = $conn->prepare("INSERT IGNORE INTO $target
            SELECT UserID, transID FROM Schedule
            WHERE UserID = ? AND $role = 1 AND Due_payment = 0 AND over_due = 0 AND dead_line < CURDATE()");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
}
