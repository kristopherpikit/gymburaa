<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$id = (int)$_GET['id'] ?? 0;
$error = '';
$success = '';

// Fetch plan
$stmt = $db->prepare("SELECT * FROM plans WHERE id = :id");
$stmt->execute(['id' => $id]);
$plan = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$plan) {
    $error = "Plan not found.";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$error) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = (float)$_POST['price'];
    $validity_period = $_POST['validity_period'];
    $validity_value = (int)$_POST['validity_value'];
    $is_walkin = isset($_POST['is_walkin']) ? 1 : 0;

    if (empty($name) || empty($description) || $price <= 0 || $validity_value <= 0) {
        $error = "Invalid input.";
    } else {
        $stmt = $db->prepare("
            UPDATE plans SET name = :name, description = :description, price = :price,
            validity_period = :validity_period, validity_value = :validity_value, is_walkin = :is_walkin
            WHERE id = :id
        ");
        $params = [
            'name' => $name,
            'description' => $description,
            'price' => $price,
            'validity_period' => $validity_period,
            'validity_value' => $validity_value,
            'is_walkin' => $is_walkin,
            'id' => $id
        ];
        if ($stmt->execute($params)) {
            $success = "Plan updated successfully.";
        } else {
            $error = "Failed to update plan.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Edit Plan</title></head>
<body>
    <h1>Edit Plan</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($success) echo "<p style='color:green;'>$success</p>"; ?>
    <?php if ($plan): ?>
        <form method="POST">
            <label>Name:</label><input type="text" name="name" value="<?php echo htmlspecialchars($plan['name']); ?>" required><br>
            <label>Description:</label><textarea name="description" required><?php echo htmlspecialchars($plan['description']); ?></textarea><br>
            <label>Price (post-tax):</label><input type="number" step="0.01" name="price" value="<?php echo $plan['price']; ?>" required><br>
            <label>Validity Period:</label>
            <select name="validity_period" required>
                <option value="days" <?php if ($plan['validity_period'] == 'days') echo 'selected'; ?>>Days</option>
                <option value="weeks" <?php if ($plan['validity_period'] == 'weeks') echo 'selected'; ?>>Weeks</option>
                <option value="months" <?php if ($plan['validity_period'] == 'months') echo 'selected'; ?>>Months</option>
            </select><br>
            <label>Validity Value (e.g., 30):</label><input type="number" name="validity_value" value="<?php echo $plan['validity_value']; ?>" required><br>
            <label>Is Walk-in Plan?</label><input type="checkbox" name="is_walkin" <?php if ($plan['is_walkin']) echo 'checked'; ?>><br>
            <button type="submit">Update</button>
        </form>
    <?php endif; ?>
    <a href="plan_management.php">Back</a>
</body>
</html>