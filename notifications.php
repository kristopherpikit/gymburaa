<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

$notifStmt = $db->prepare("SELECT * FROM notifications WHERE member_id = :id OR member_id IS NULL ORDER BY sent_at DESC");
$notifStmt->execute(['id' => $userId]);
$notifications = $notifStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Notifications</title></head>
<body>
    <h1>Notifications</h1>
    <ul>
        <?php foreach ($notifications as $n): ?>
            <li>
                <strong><?php echo $n['subject']; ?></strong> (<?php echo $n['sent_at']; ?>)<br>
                <?php echo nl2br(htmlspecialchars($n['message'])); ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <a href="home.php">Back</a>
</body>
</html>