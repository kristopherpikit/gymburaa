<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Collect form data
    $role = $_POST['role'];  // 'admin' or 'staff'
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $address = trim($_POST['address']);
    $age = (int)$_POST['age'];
    $birthday = $_POST['birthday'];
    $gender = $_POST['gender'];
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $height = (float)$_POST['height'];
    $weight = (float)$_POST['weight'];
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_contact = trim($_POST['emergency_contact']);
    $emergency_relationship = trim($_POST['emergency_relationship']);

    // Validate (basic)
    if (empty($first_name) || empty($last_name) || empty($email) || empty($phone)) {
        $error = "Required fields missing.";
    } else {
        // Check if email exists
        $checkStmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            $error = "Email already exists.";
        } else {
            // Upload photo
            $photoPath = null;
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                $photoPath = uploadFile($_FILES['photo'], '../uploads/photos/');
            }

            // Default password
            $defaultPass = 'Staff.gymbura!';
            $hashedPass = hashPassword($defaultPass);

            // Insert
            $stmt = $db->prepare("
                INSERT INTO users (role, photo, first_name, last_name, address, age, birthday, gender, email, phone, height, weight,
                emergency_name, emergency_contact, emergency_relationship, password, status)
                VALUES (:role, :photo, :first_name, :last_name, :address, :age, :birthday, :gender, :email, :phone, :height, :weight,
                :emergency_name, :emergency_contact, :emergency_relationship, :password, 'active')
            ");
            $params = [
                'role' => $role,
                'photo' => $photoPath,
                'first_name' => $first_name,
                'last_name' => $last_name,
                'address' => $address,
                'age' => $age,
                'birthday' => $birthday,
                'gender' => $gender,
                'email' => $email,
                'phone' => $phone,
                'height' => $height,
                'weight' => $weight,
                'emergency_name' => $emergency_name,
                'emergency_contact' => $emergency_contact,
                'emergency_relationship' => $emergency_relationship,
                'password' => $hashedPass
            ];
            if ($stmt->execute($params)) {
                $newId = $db->lastInsertId();
                $successMessage = "Account created successfully! Username: $email | Password: $defaultPass | ID: $newId";
            } else {
                $error = "Failed to create account.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Create Staff/Admin</title></head>
<body>
    <h1>Create New Staff or Admin</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($successMessage) echo "<p style='color:green;'>$successMessage</p>"; ?>
    <form method="POST" enctype="multipart/form-data">
        <label>Role:</label>
        <select name="role" required>
            <option value="admin">Admin</option>
            <option value="staff">Staff</option>
        </select><br>
        <label>Photo:</label><input type="file" name="photo"><br>
        <label>First Name:</label><input type="text" name="first_name" required><br>
        <label>Last Name:</label><input type="text" name="last_name" required><br>
        <label>Address:</label><textarea name="address" required></textarea><br>
        <label>Age:</label><input type="number" name="age" required><br>
        <label>Birthday:</label><input type="date" name="birthday" required><br>
        <label>Gender:</label>
        <select name="gender" required>
            <option value="male">Male</option>
            <option value="female">Female</option>
            <option value="other">Other</option>
        </select><br>
        <label>Email (Username):</label><input type="email" name="email" required><br>
        <label>Phone:</label><input type="text" name="phone" required><br>
        <label>Height (cm):</label><input type="number" step="0.01" name="height"><br>
        <label>Weight (kg):</label><input type="number" step="0.01" name="weight"><br>
        <label>Emergency Name:</label><input type="text" name="emergency_name"><br>
        <label>Emergency Contact:</label><input type="text" name="emergency_contact"><br>
        <label>Emergency Relationship:</label><input type="text" name="emergency_relationship"><br>
        <button type="submit">Create Account</button>
    </form>
    <a href="dashboard.php">Back to Dashboard</a>
</body>
</html>