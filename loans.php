<?php
session_start();
require_once __DIR__ . '/admin_access.php';
require_once "DBconnect.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $interest_rate = (float) $_POST['interest_rate'];
    $interest_type = $_POST['interest_type']; 
    $loan_type     = $_POST['loan_type'];    

    $is_installment = ($loan_type === 'installment') ? 1 : 0;
    $is_lump_sum    = ($loan_type === 'lump_sum')    ? 1 : 0;

    $stmt = $conn->prepare("
        INSERT INTO Loan (interest_rate, interest_type, is_installment, is_lump_sum)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("dsii", $interest_rate, $interest_type, $is_installment, $is_lump_sum);

    if ($stmt->execute()) {
        $message = "Loan #" . $stmt->insert_id . " created successfully.";
    } else {
        $message = "Error creating loan: " . $stmt->error;
    }
}

$loans = $conn->query("
    SELECT
        l.loan_id,
        COALESCE(a.loan_amount, 0) AS principal,
        l.interest_rate,
        l.interest_type,
        CASE
            WHEN a.loan_amount IS NULL THEN 0
            WHEN l.interest_type = 'Simple'
                THEN ROUND(a.loan_amount * (l.interest_rate / 100), 2)
            ELSE
                ROUND(a.loan_amount * (POW(1 + (l.interest_rate / 100) / 12, 12) - 1), 2)
        END AS interest_amount,
        CASE
            WHEN l.is_installment = 1 THEN 'Installment'
            ELSE 'Lump Sum'
        END AS loan_type
    FROM Loan l
    LEFT JOIN Funds f ON l.loan_id = f.loan_id
    LEFT JOIN Application a ON f.application_id = a.trans_id
    GROUP BY l.loan_id, a.loan_amount, l.interest_rate, l.interest_type, l.is_installment
    ORDER BY l.loan_id DESC
");
?>

<!DOCTYPE html>
<html>
<head><title>Loan Management</title></head>
<body>
    <h2>Create a Loan</h2>
    <?php if ($message) echo "<p><strong>" . htmlspecialchars($message) . "</strong></p>"; ?>

    <form method="post"><input type="hidden" name="admin_form_token" value="<?= htmlspecialchars($_SESSION['admin_form_token'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="admin_form_token" value="<?= htmlspecialchars($_SESSION['admin_form_token'], ENT_QUOTES, 'UTF-8') ?>">
        <label>Interest Rate (%):
            <input type="number" step="0.01" min="0" name="interest_rate" required>
        </label><br><br>

        <label>Interest Type:
            <select name="interest_type" required>
                <option value="Simple">Simple</option>
                <option value="Compound">Compound</option>
            </select>
        </label><br><br>

        <label>Loan Type:</label>
        <input type="radio" name="loan_type" value="installment" checked> Installment
        <input type="radio" name="loan_type" value="lump_sum"> Lump Sum
        <br><br>

        <button type="submit">Create Loan</button>
    </form>

    <h2>All Loans &amp; Derived Interest</h2>
    <table border="1" cellpadding="8">
        <tr>
            <th>Loan ID</th>
            <th>Principal</th>
            <th>Interest Rate</th>
            <th>Interest Type</th>
            <th>Derived Interest Amount</th>
            <th>Loan Type</th>
        </tr>
        <?php while ($row = $loans->fetch_assoc()): ?>
        <tr>
            <td><?= $row['loan_id'] ?></td>
            <td>$<?= number_format($row['principal'], 2) ?></td>
            <td><?= $row['interest_rate'] ?>%</td>
            <td><?= htmlspecialchars($row['interest_type']) ?></td>
            <td>$<?= number_format($row['interest_amount'], 2) ?></td>
            <td><?= $row['loan_type'] ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
