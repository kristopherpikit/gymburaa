<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();

// Revenue calculations
$daily = $db->query("SELECT SUM(total_amount) FROM transactions WHERE DATE(transaction_date) = CURDATE()")->fetchColumn() ?? 0;
$weekly = $db->query("SELECT SUM(total_amount) FROM transactions WHERE WEEK(transaction_date) = WEEK(CURDATE())")->fetchColumn() ?? 0;
$monthly = $db->query("SELECT SUM(total_amount) FROM transactions WHERE MONTH(transaction_date) = MONTH(CURDATE())")->fetchColumn() ?? 0;
$yearly = $db->query("SELECT SUM(total_amount) FROM transactions WHERE YEAR(transaction_date) = YEAR(CURDATE())")->fetchColumn() ?? 0;
$lifetime = $db->query("SELECT SUM(total_amount) FROM transactions")->fetchColumn() ?? 0;

// Mini daily logs
$logsStmt = $db->query("SELECT d.*, u.photo FROM daily_logs d LEFT JOIN users u ON d.member_id = u.id ORDER BY d.log_time DESC LIMIT 5");
$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);

// Active staff
$staffStmt = $db->query("SELECT first_name, last_name, photo FROM users WHERE role IN ('admin', 'staff') AND online_status = 1");
$activeStaff = $staffStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Admin Dashboard</title></head>
<body>
    <h1>Admin Dashboard</h1>
    <a href="create_staff.php">Create Staff</a> 
    <a href="plan_management.php">Plans</a> 
    <a href="payment_taxes.php">Payments & Taxes</a> 
    <a href="gym_daily_logs.php">Daily Logs</a> 
    <a href="transaction_history.php">Transaction History</a> 
    <a href="members.php">Member Lists</a> 
       <a href="../logout.php">Logout</a>
    <h2>Overall Revenue</h2>
    <div style="display:flex; justify-content:space-around;">
        <div style="border:1px solid #ccc; padding:10px;">Daily: P<?php echo number_format($daily, 2); ?></div>
        <div style="border:1px solid #ccc; padding:10px;">Weekly: P<?php echo number_format($weekly, 2); ?></div>
        <div style="border:1px solid #ccc; padding:10px;">Monthly: P<?php echo number_format($monthly, 2); ?></div>
        <div style="border:1px solid #ccc; padding:10px;">Yearly: P<?php echo number_format($yearly, 2); ?></div>
        <div style="border:1px solid #ccc; padding:10px;">Lifetime: P<?php echo number_format($lifetime, 2); ?></div>
    </div>
    <h2>Mini Daily Logs</h2>
    <ul>
        <?php foreach ($logs as $log): ?>
            <li><?php echo $log['name']; ?> (<?php echo $log['log_time']; ?>) <?php if ($log['photo']) echo '<img src="../' . $log['photo'] . '" width="30">'; ?></li>
        <?php endforeach; ?>
    </ul>
    <h2>Today's Active Staff</h2>
    <ul>
        <?php foreach ($activeStaff as $s): ?>
            <li><?php echo $s['first_name'] . ' ' . $s['last_name']; ?> <?php if ($s['photo']) echo '<img src="../' . $s['photo'] . '" width="30">'; ?></li>
        <?php endforeach; ?>
    </ul>
</body>
</html>