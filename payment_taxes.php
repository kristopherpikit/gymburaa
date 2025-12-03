<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Fetch taxes (assume one main tax for simplicity; add more if needed)
$taxStmt = $db->query("SELECT * FROM taxes LIMIT 1");
$tax = $taxStmt->fetch(PDO::FETCH_ASSOC);

// Fetch payment methods
$payStmt = $db->query("SELECT * FROM payment_methods ORDER BY name");
$methods = $payStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle tax update
if (isset($_POST['update_tax'])) {
    $name = trim($_POST['tax_name']);
    $percentage = (float)$_POST['percentage'];
    $description = trim($_POST['tax_desc']);

    if ($percentage < 0 || $percentage > 100) {
        $error = "Invalid tax percentage.";
    } else {
        if ($tax) {
            $stmt = $db->prepare("UPDATE taxes SET name = :name, percentage = :percentage, description = :description WHERE id = :id");
            $params = ['name' => $name, 'percentage' => $percentage, 'description' => $description, 'id' => $tax['id']];
        } else {
            $stmt = $db->prepare("INSERT INTO taxes (name, percentage, description) VALUES (:name, :percentage, :description)");
            $params = ['name' => $name, 'percentage' => $percentage, 'description' => $description];
        }
        if ($stmt->execute($params)) {
            $success = "Tax updated.";
            header('Location: payment_taxes.php');
            exit;
        } else {
            $error = "Failed to update tax.";
        }
    }
}

// Handle add payment method
if (isset($_POST['add_method'])) {
    $name = trim($_POST['method_name']);
    $description = trim($_POST['method_desc']);
    $qrPath = null;
    if (isset($_FILES['qr_image']) && $_FILES['qr_image']['error'] == 0) {
        $qrPath = uploadFile($_FILES['qr_image'], '../uploads/qrs/');
    }
    $stmt = $db->prepare("INSERT INTO payment_methods (name, description, qr_image) VALUES (:name, :description, :qr_image)");
    if ($stmt->execute(['name' => $name, 'description' => $description, 'qr_image' => $qrPath])) {
        $success = "Payment method added.";
        header('Location: payment_taxes.php');
        exit;
    } else {
        $error = "Failed to add method.";
    }
}

// Handle delete method
if (isset($_GET['delete_method'])) {
    $deleteId = (int)$_GET['delete_method'];
    $deleteStmt = $db->prepare("DELETE FROM payment_methods WHERE id = :id");
    if ($deleteStmt->execute(['id' => $deleteId])) {
        $success = "Method deleted.";
        header('Location: payment_taxes.php');
        exit;
    } else {
        $error = "Failed to delete.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Payment & Taxes</title></head>
<body>
    <h1>Payment & Taxes</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($success) echo "<p style='color:green;'>$success</p>"; ?>
    <h2>Edit Tax</h2>
    <form method="POST">
        <label>Name:</label><input type="text" name="tax_name" value="<?php echo $tax['name'] ?? ''; ?>" required><br>
        <label>Percentage:</label><input type="number" step="0.01" name="percentage" value="<?php echo $tax['percentage'] ?? 0; ?>" required><br>
        <label>Description:</label><textarea name="tax_desc"><?php echo $tax['description'] ?? ''; ?></textarea><br>
        <button type="submit" name="update_tax">Update Tax</button>
    </form>
    <h2>Payment Methods</h2>
    <form method="POST" enctype="multipart/form-data">
        <label>Name:</label><input type="text" name="method_name" required><br>
        <label>Description:</label><textarea name="method_desc"></textarea><br>
        <label>QR Image:</label><input type="file" name="qr_image"><br>
        <button type="submit" name="add_method">Add Method</button>
    </form>
    <table border="1">
        <tr><th>Name</th><th>Description</th><th>QR</th><th>Actions</th></tr>
        <?php foreach ($methods as $m): ?>
            <tr>
                <td><?php echo htmlspecialchars($m['name']); ?></td>
                <td><?php echo htmlspecialchars($m['description']); ?></td>
                <td><?php if ($m['qr_image']) echo '<img src="../' . $m['qr_image'] . '" width="50">'; ?></td>
                <td><a href="?delete_method=<?php echo $m['id']; ?>" onclick="return confirm('Sure?');">Delete</a></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <a href="dashboard.php">Back</a>
</body>
</html>