<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$search = trim($_GET['search'] ?? '');
$where = $search ? "AND (first_name LIKE :search OR last_name LIKE :search OR email LIKE :search)" : '';
$params = $search ? ['search' => "%$search%"] : [];

$membersStmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name, u.photo, s.status, DATEDIFF(s.end_date, CURDATE()) as days_left
    FROM users u LEFT JOIN subscriptions s ON u.id = s.member_id
    WHERE u.role = 'member' $where ORDER BY u.created_at DESC
");
$membersStmt->execute($params);
$members = $membersStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Members List</title></head>
<body>
    <h1>Members</h1>
    <form method="GET">
        <label>Search:</label><input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"><button type="submit">Search</button>
    </form>
    <table border="1">
        <tr><th>Photo</th><th>Name</th><th>Status</th><th>Days Left</th><th>Actions</th></tr>
        <?php foreach ($members as $m): ?>
            <tr>
                <td><?php if ($m['photo']) echo '<img src="../' . $m['photo'] . '" width="50">'; ?></td>
                <td><?php echo $m['first_name'] . ' ' . $m['last_name']; ?></td>
                <td><?php echo $m['status']; ?></td>
                <td><?php echo $m['days_left'] > 0 ? $m['days_left'] : 'Expired'; ?></td>
                <td><a href="member_profile.php?id=<?php echo $m['id']; ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <a href="home.php">Back</a>
</body>
</html>