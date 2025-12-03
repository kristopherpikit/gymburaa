<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Fetch members for select with emails
$membersStmt = $db->query("SELECT id, first_name, last_name, email FROM users WHERE role = 'member'");
$members = $membersStmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    $memberId = (int)$_POST['member_id'] ?? 0; // 0 for all

    if (empty($subject) || empty($message)) {
        $error = "Subject and message required.";
    } else {
        $recipients = [];
        if ($memberId > 0) {
            // Specific member
            foreach ($members as $m) {
                if ($m['id'] == $memberId) {
                    $recipients[] = ['id' => $m['id'], 'email' => $m['email']];
                    break;
                }
            }
        } else {
            // All members
            foreach ($members as $m) {
                $recipients[] = ['id' => $m['id'], 'email' => $m['email']];
            }
        }

        $sentCount = 0;
        foreach ($recipients as $recipient) {
            if (sendEmail($recipient['email'], $subject, $message)) {
                $sentCount++;
            }
        }

        // Log to DB once for broadcast, or per member for specific (but for simplicity, log once with member_id if specific, null if broadcast)
        $logMemberId = ($memberId > 0) ? $memberId : null;
        $notifStmt = $db->prepare("INSERT INTO notifications (staff_id, member_id, subject, message) VALUES (:staff, :member, :sub, :msg)");
        $notifStmt->execute(['staff' => $_SESSION['user_id'], 'member' => $logMemberId, 'sub' => $subject, 'msg' => $message]);

        $success = "Announcement sent to $sentCount recipient(s).";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Announcements</title></head>
<body>
    <h1>Send Announcement</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($success) echo "<p style='color:green;'>$success</p>"; ?>
    <form method="POST">
        <label>Send to:</label>
        <select name="member_id">
            <option value="0">All Members</option>
            <?php foreach ($members as $m): ?>
                <option value="<?php echo $m['id']; ?>"><?php echo $m['first_name'] . ' ' . $m['last_name']; ?></option>
            <?php endforeach; ?>
        </select><br>
        <label>Subject:</label><input type="text" name="subject" required><br>
        <label>Message:</label><textarea name="message" required></textarea><br>
        <button type="submit">Send</button>
    </form>
    <a href="home.php">Back</a>
</body>
</html>