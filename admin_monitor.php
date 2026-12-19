<?php
session_start();
$db = new mysqli("localhost", "root", "", "p2p_lending"); // change db name
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}
$admin_id = $_SESSION['user_id'] ?? 1; // replace with your real admin login check

// restrict / unrestrict
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)$_POST['user_id'];

    if ($_POST['action'] === 'restrict') {
        $reason = $_POST['reason'];
        $db->begin_transaction();
        $s = $db->prepare("UPDATE End_User SET status='restricted' WHERE ID=?");
        $s->bind_param("i", $uid); $s->execute();
        $s = $db->prepare("INSERT INTO Monitors (User_ID, Admin_ID, reason) VALUES (?,?,?)
                           ON DUPLICATE KEY UPDATE reason=?");
        $s->bind_param("iiss", $uid, $admin_id, $reason, $reason); $s->execute();
        $db->commit();
    } else {
        $db->begin_transaction();
        $s = $db->prepare("UPDATE End_User SET status='active' WHERE ID=?");
        $s->bind_param("i", $uid); $s->execute();
        $s = $db->prepare("UPDATE Monitors SET reason=NULL WHERE User_ID=?");
        $s->bind_param("i", $uid); $s->execute();
        $db->commit();
    }
    header("Location: admin_monitor.php"); exit;
}

// all end users + their activity summary
$res = $db->query("
  SELECT e.ID AS user_id, e.email, e.Balance AS balance, e.status,
         COUNT(a.TransID) AS total_apps,
         COALESCE(SUM(a.loan_amount),0) AS total_requested
  FROM End_User e
  LEFT JOIN Application a ON a.applicantID = e.ID
  GROUP BY e.ID, e.email, e.Balance, e.status
");
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>Monitor End Users</title>
</head>
<body>
<h2>Monitor End Users</h2>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th><th>Email</th><th>Balance</th><th>Applications</th>
    <th>Total Requested</th><th>Status</th><th>Action</th>
  </tr>
  <?php while ($r = $res->fetch_assoc()): ?>
  <tr>
    <td><?= $r['user_id'] ?></td>
    <td><?= htmlspecialchars($r['email']) ?></td>
    <td><?= $r['balance'] ?></td>
    <td><?= $r['total_apps'] ?></td>
    <td><?= $r['total_requested'] ?></td>
    <td><?= $r['status'] ?></td>
    <td>
      <form method="post">
        <input type="hidden" name="user_id" value="<?= $r['user_id'] ?>">
        <?php if ($r['status'] === 'active'): ?>
          <input name="reason" placeholder="Reason" required>
          <button name="action" value="restrict">Restrict</button>
        <?php else: ?>
          <button name="action" value="unrestrict">Unrestrict</button>
        <?php endif; ?>
      </form>
    </td>
  </tr>
  <?php endwhile; ?>
</table>
</body>
</html>