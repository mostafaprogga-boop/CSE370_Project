<?php
session_start();
require_once "DBconnect.php";

$lender_id = $_SESSION['user_id'] ?? 1;
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $interest_rate = (float) $_POST['interest_rate'];
    $interest_type = $_POST['interest_type'];

    $stmt = $conn->prepare("
        INSERT INTO Loan (interest_rate, interest_type, LenderID, is_void)
        VALUES (?, ?, ?, 0)
    ");
    $stmt->bind_param("dsi", $interest_rate, $interest_type, $lender_id);

    if ($stmt->execute()) {
        $message = "Loan #" . $stmt->insert_id . " created successfully.";
    } else {
        $message = "Error creating loan: " . $stmt->error;
    }
    $stmt->close();
}

$loans = $conn->query("
    SELECT
        l.LoanID,
        l.LenderID,
        COALESCE(a.loan_amount, 0) AS principal,
        l.interest_rate,
        l.interest_type,
        l.is_void,
        CASE
            WHEN a.loan_amount IS NULL THEN 0
            WHEN l.interest_type = 'Simple'
                THEN ROUND(a.loan_amount * (l.interest_rate / 100), 2)
            ELSE
                ROUND(a.loan_amount * (POW(1 + (l.interest_rate / 100) / 12, 12) - 1), 2)
        END AS interest_amount
    FROM Loan l
    LEFT JOIN Funds f ON l.LoanID = f.LoanId
    LEFT JOIN Application a ON f.ApplicationID = a.TransID
    ORDER BY l.LoanID DESC
");
?>

<!DOCTYPE html>
<html>
<head><title>Loan Management</title></head>
<body>
    <h2>Create a Loan</h2>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <form method="POST">
        <label>Interest Rate (%):
            <input type="number" step="0.01" min="0" name="interest_rate" required>
        </label><br><br>

        <label>Interest Type:
            <select name="interest_type" required>
                <option value="Simple">Simple</option>
                <option value="Compound">Compound</option>
            </select>
        </label><br><br>

        <button type="submit">Create Loan</button>
    </form>

    <h2>All Loans &amp; Derived Interest</h2>
    <table border="1" cellpadding="8">
        <tr>
            <th>Loan ID</th>
            <th>Lender ID</th>
            <th>Principal</th>
            <th>Interest Rate</th>
            <th>Interest Type</th>
            <th>Derived Interest Amount</th>
            <th>Status</th>
        </tr>
        <?php while ($row = $loans->fetch_assoc()): ?>
        <tr>
            <td><?= $row['LoanID'] ?></td>
            <td><?= $row['LenderID'] ?></td>
            <td>৳<?= number_format($row['principal'], 2) ?></td>
            <td><?= $row['interest_rate'] ?>%</td>
            <td><?= htmlspecialchars($row['interest_type']) ?></td>
            <td>৳<?= number_format($row['interest_amount'], 2) ?></td>
            <td><?= (int) $row['is_void'] === 1 ? 'Null and void' : 'Active' ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
