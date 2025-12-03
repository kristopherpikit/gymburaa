<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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
            INSERT INTO plans (name, description, price, validity_period, validity_value, is_walkin)
            VALUES (:name, :description, :price, :validity_period, :validity_value, :is_walkin)
        ");
        $params = [
            'name' => $name,
            'description' => $description,
            'price' => $price,
            'validity_period' => $validity_period,
            'validity_value' => $validity_value,
            'is_walkin' => $is_walkin
        ];
        if ($stmt->execute($params)) {
            $success = "Plan created successfully.";
        } else {
            $error = "Failed to create plan.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Create Plan</title></head>
<body>
    <h1>Create New Plan</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($success) echo "<p style='color:green;'>$success</p>"; ?>
    <form method="POST">
        <label>Name:</label><input type="text" name="name" required><br>
        <label>Description:</label><textarea name="description" required></textarea><br>
        <label>Price (post-tax):</label><input type="number" step="0.01" name="price" required><br>
        <label>Validity Period:</label>
        <select name="validity_period" required>
            <option value="days">Days</option>
            <option value="weeks">Weeks</option>
            <option value="months">Months</option>
        </select><br>
        <label>Validity Value (e.g., 30):</label><input type="number" name="validity_value" required><br>
        <label>Is Walk-in Plan?</label><input type="checkbox" name="is_walkin"><br>
        <button type="submit">Create</button>
    </form>
    <a href="plan_management.php">Back</a>
</body>
</html>