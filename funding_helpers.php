<?php
// An application is open while it is approved, not yet due and not fully funded.
// A lender's funded amount is Due_payment + amount_paid on their Schedule row.
const OPEN_REQUESTS_SQL = "
    SELECT a.TransID, a.applicantID, a.loan_amount, a.Due_date,
           COALESCE(SUM(s.Due_payment + s.amount_paid), 0) AS funded
    FROM Application a
    LEFT JOIN Schedule s ON s.transID = a.TransID AND s.did_lend = 1
    WHERE a.is_Approved = 1 AND a.is_Rejected = 0 AND a.Due_date > CURDATE() AND a.applicantID <> ?
      AND NOT EXISTS (SELECT 1 FROM Funds f WHERE f.ApplicationID = a.TransID AND f.LenderID = ?)
    GROUP BY a.TransID, a.applicantID, a.loan_amount, a.Due_date
    HAVING funded < a.loan_amount
    ORDER BY a.Due_date, a.TransID";

function open_requests(mysqli $conn, int $lenderId): array
{
    $stmt = $conn->prepare(OPEN_REQUESTS_SQL);
    $stmt->bind_param('ii', $lenderId, $lenderId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// Interest is derived, never stored: the annual rate over one year,
// compounded monthly for compound loans.
function interest_amount(float $principal, float $rate, string $type): float
{
    $factor = $type === 'Compound' ? pow(1 + $rate / 1200, 12) - 1 : $rate / 100;
    return round($principal * $factor, 2);
}

// All loans, or only those where the user is the lender or the borrower.
function loan_rows(mysqli $conn, ?int $userId = null): array
{
    $sql = 'SELECT l.loanID, l.lenderID, l.interest_rate, l.interest_type, a.TransID, a.applicantID, r.status,
                   COALESCE(s.Due_payment + s.amount_paid, 0) AS principal
            FROM Loan l
            JOIN Funds f ON f.LoanId = l.loanID AND f.LenderID = l.lenderID
            JOIN Application a ON a.TransID = f.ApplicationID
            LEFT JOIN Report r ON r.generates_loanID = l.loanID
            LEFT JOIN Schedule s ON s.UserID = f.LenderID AND s.transID = f.ApplicationID AND s.did_lend = 1';
    if ($userId !== null) {
        $sql .= ' WHERE l.lenderID = ? OR a.applicantID = ?';
    }
    $stmt = $conn->prepare($sql . ' ORDER BY l.loanID DESC');
    if ($userId !== null) {
        $stmt->bind_param('ii', $userId, $userId);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function render_loan_table(array $rows): void
{
    if (!$rows) {
        echo '<p>No loans yet.</p>';
        return;
    }
    echo '<div class="table_wrap"><table><thead><tr><th>Loan ID</th><th>Lender ID</th><th>Borrower ID</th><th>Application</th><th>Principal</th><th>Rate</th><th>Interest type</th><th>Interest</th><th>Total</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $principal = (float) $row['principal'];
        $interest = interest_amount($principal, (float) $row['interest_rate'], $row['interest_type']);
        $cells = [$row['loanID'], $row['lenderID'], $row['applicantID'], $row['TransID'], '৳' . number_format($principal, 2),
            $row['interest_rate'] . '%', $row['interest_type'],
            '৳' . number_format($interest, 2), '৳' . number_format($principal + $interest, 2), $row['status'] ?? 'No report'];
        echo '<tr>';
        foreach ($cells as $cell) {
            echo '<td>' . htmlspecialchars((string) $cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

// Number of requests to notify a user about, or null if they are not a lender.
function lender_notification_count(mysqli $conn, int $userId): ?int
{
    $stmt = $conn->prepare('SELECT ID FROM End_User WHERE ID = ? AND is_lender = 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $isLender = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $isLender ? count(open_requests($conn, $userId)) : null;
}
