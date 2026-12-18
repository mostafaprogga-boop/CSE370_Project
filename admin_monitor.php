<?php
session_start();
$db = new mysqli("localhost", "root", "", "p2p_lending"); // change db name
$admin_id = $_SESSION['user_id'] ?? 1; // replace with your real login check

// restrict / unrestrict
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)$_POST['user_id'];
    if ($_POST['action'] === 'restrict') {
        $reason = $_POST['reason'];
        $db->begin_transaction();
        $s = $db->prepare("UPDATE EndUser SET status='restricted' WHERE user_id=?");
        $s->bind_param("i", $uid); $s->execute();
        $s = $db->prepare("INSERT INTO AccountRestriction (admin_id, user_id, reason) VALUES (?,?,?)");
        $s->bind_param("iis", $admin_id, $uid, $reason); $s->execute();
        $db->commit();
    } else {
        $db->begin_transaction();
        $s = $db->prepare("UPDATE EndUser SET status='active' WHERE user_id=?");
        $s->bind_param("i", $uid); $s->execute();
        $s = $db->prepare("UPDATE AccountRestriction SET lifted_at=NOW() WHERE user_id=? AND lifted_at IS NULL");
        $s->bind_param("i", $uid); $s->execute();
        $db->commit();
    }
    header("Location: admin_monitor.php"); exit;
}

// all end users + their activity summary
$res = $db->query("
  SELECT u.user_id, u.email, e.balance, e.status,
         COUNT(a.transaction_id) AS total_apps,
         COALESCE(SUM(a.amount),0) AS total_requested
  FROM Users u
  JOIN EndUser e ON e.user_id = u.user_id
  LEFT JOIN Application a ON a.user_id = u.user_id
  GROUP BY u.user_id, u.email, e.balance, e.status
");
?>
<h2>Monitor End Users</h2>
<table border="1" cellpadding="6">
  <tr><th>ID</th><th>Email</th><th>Balance</th><th>Applications</th><th>Total Requested</th><th>Status</th><th>Action</th></tr>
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