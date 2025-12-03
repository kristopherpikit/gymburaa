<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();

// Fetch logs (newest first)
$logsStmt = $db->query("SELECT d.*, u.photo FROM daily_logs d LEFT JOIN users u ON d.member_id = u.id ORDER BY d.log_time DESC");
$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Daily Logs</title></head>
<body>
    <h1>All Gym Daily Logs</h1>
    <table border="1">
        <tr><th>Name</th><th>Photo</th><th>Time</th><th>ID</th></tr>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><?php echo $log['name']; ?></td>
                <td><?php if ($log['photo']) echo '<img src="../' . $log['photo'] . '" width="50">'; ?></td>
                <td><?php echo $log['log_time']; ?></td>
                <td><?php echo $log['member_id'] ?? $log['temporary_id']; ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <a href="home.php">Back to Home</a>
</body>
</html>