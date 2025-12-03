<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Fetch all plans
$plansStmt = $db->query("SELECT * FROM plans ORDER BY created_at DESC");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle delete
if (isset($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];
    $deleteStmt = $db->prepare("DELETE FROM plans WHERE id = :id");
    if ($deleteStmt->execute(['id' => $deleteId])) {
        $success = "Plan deleted successfully.";
        header('Location: plan_management.php'); // Refresh
        exit;
    } else {
        $error = "Failed to delete plan.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Plan Management</title></head>
<body>
    <h1>Plan Management</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($success) echo "<p style='color:green;'>$success</p>"; ?>
    <a href="create_plan.php">Create New Plan</a>
    <table border="1">
        <tr><th>ID</th><th>Name</th><th>Description</th><th>Price</th><th>Validity</th><th>Walk-in?</th><th>Actions</th></tr>
        <?php foreach ($plans as $plan): ?>
            <tr>
                <td><?php echo $plan['id']; ?></td>
                <td><?php echo htmlspecialchars($plan['name']); ?></td>
                <td><?php echo htmlspecialchars($plan['description']); ?></td>
                <td><?php echo $plan['price']; ?></td>
                <td><?php echo $plan['validity_value'] . ' ' . $plan['validity_period']; ?></td>
                <td><?php echo $plan['is_walkin'] ? 'Yes' : 'No'; ?></td>
                <td>
                    <a href="edit_plan.php?id=<?php echo $plan['id']; ?>">Edit</a>
                    <a href="plan_management.php?delete=<?php echo $plan['id']; ?>" onclick="return confirm('Are you sure?');">Delete</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <a href="dashboard.php">Back to Dashboard</a>
</body>
</html>