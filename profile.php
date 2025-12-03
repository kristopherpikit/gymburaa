<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch current profile
$profileStmt = $db->prepare("SELECT * FROM users WHERE id = :id");
$profileStmt->execute(['id' => $userId]);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profile'])) {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $address = trim($_POST['address']);
        $age = (int)$_POST['age'];
        $birthday = $_POST['birthday'];
        $gender = $_POST['gender'];
        $phone = trim($_POST['phone']);
        $height = (float)$_POST['height'];
        $weight = (float)$_POST['weight'];
        $emergency_name = trim($_POST['emergency_name']);
        $emergency_contact = trim($_POST['emergency_contact']);
        $emergency_relationship = trim($_POST['emergency_relationship']);

        // Upload new photo if provided
        $photoPath = $profile['photo'];
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
            $photoPath = uploadFile($_FILES['photo'], '../uploads/photos/');
            if (!$photoPath) {
                $error = "Photo upload failed.";
            }
        }

        if (empty($error)) {
            $updateStmt = $db->prepare("
                UPDATE users SET first_name = :first_name, last_name = :last_name, address = :address, age = :age, birthday = :birthday, gender = :gender,
                phone = :phone, height = :height, weight = :weight, emergency_name = :emergency_name, emergency_contact = :emergency_contact, emergency_relationship = :emergency_relationship, photo = :photo
                WHERE id = :id
            ");
            $params = [
                'first_name' => $first_name,
                'last_name' => $last_name,
                'address' => $address,
                'age' => $age,
                'birthday' => $birthday,
                'gender' => $gender,
                'phone' => $phone,
                'height' => $height,
                'weight' => $weight,
                'emergency_name' => $emergency_name,
                'emergency_contact' => $emergency_contact,
                'emergency_relationship' => $emergency_relationship,
                'photo' => $photoPath,
                'id' => $userId
            ];
            if ($updateStmt->execute($params)) {
                $success = "Profile updated successfully.";
                $_SESSION['name'] = $first_name . ' ' . $last_name; // Update session name
            } else {
                $error = "Failed to update profile.";
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPass = trim($_POST['current_password']);
        $newPass = trim($_POST['new_password']);
        $confirmPass = trim($_POST['confirm_password']);

        if (empty($currentPass) || empty($newPass) || empty($confirmPass)) {
            $error = "All password fields required.";
        } elseif ($newPass !== $confirmPass) {
            $error = "New passwords do not match.";
        } else {
            // Verify current password
            $passStmt = $db->prepare("SELECT password FROM users WHERE id = :id");
            $passStmt->execute(['id' => $userId]);
            $hashedPass = $passStmt->fetchColumn();

            if (password_verify($currentPass, $hashedPass)) {
                $newHashedPass = hashPassword($newPass);
                $updatePassStmt = $db->prepare("UPDATE users SET password = :password WHERE id = :id");
                if ($updatePassStmt->execute(['password' => $newHashedPass, 'id' => $userId])) {
                    $success = "Password changed successfully.";
                } else {
                    $error = "Failed to change password.";
                }
            } else {
                $error = "Current password incorrect.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - Gymbura</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="../assets/css/style.css"> <!-- Custom CSS -->
</head>
<body>
    <nav class="navbar navbar-expand-lg">
        <div class="container-fluid">
            <a class="navbar-brand" href="home.php">Gymbura</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="home.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="goals.php">Goals</a></li>
                    <li class="nav-item"><a class="nav-link" href="attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link" href="notifications.php">Notifications</a></li>
                    <li class="nav-item active"><a class="nav-link" href="profile.php">Profile</a></li>
                    <li class="nav-item"><a class="nav-link" href="../logout.php">Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h1>Edit Profile</h1>
        <?php if ($error) echo "<p class='text-danger'>$error</p>"; ?>
        <?php if ($success) echo "<p class='text-success'>$success</p>"; ?>
        <form method="POST" enctype="multipart/form-data" class="mb-4">
            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="photo" class="form-label">Profile Photo</label>
                        <input type="file" class="form-control" id="photo" name="photo">
                        <?php if ($profile['photo']): ?>
                            <img src="../<?php echo $profile['photo']; ?>" alt="Current Photo" class="mt-2 img-fluid" width="200">
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label for="first_name" class="form-label">First Name</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($profile['first_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="last_name" class="form-label">Last Name</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($profile['last_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" required><?php echo htmlspecialchars($profile['address']); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="age" class="form-label">Age</label>
                        <input type="number" class="form-control" id="age" name="age" value="<?php echo $profile['age']; ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="birthday" class="form-label">Birthday</label>
                        <input type="date" class="form-control" id="birthday" name="birthday" value="<?php echo $profile['birthday']; ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="gender" class="form-label">Gender</label>
                        <select class="form-select" id="gender" name="gender" required>
                            <option value="male" <?php if ($profile['gender'] == 'male') echo 'selected'; ?>>Male</option>
                            <option value="female" <?php if ($profile['gender'] == 'female') echo 'selected'; ?>>Female</option>
                            <option value="other" <?php if ($profile['gender'] == 'other') echo 'selected'; ?>>Other</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($profile['phone']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="height" class="form-label">Height (cm)</label>
                        <input type="number" step="0.01" class="form-control" id="height" name="height" value="<?php echo $profile['height']; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="weight" class="form-label">Weight (kg)</label>
                        <input type="number" step="0.01" class="form-control" id="weight" name="weight" value="<?php echo $profile['weight']; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="emergency_name" class="form-label">Emergency Name</label>
                        <input type="text" class="form-control" id="emergency_name" name="emergency_name" value="<?php echo htmlspecialchars($profile['emergency_name']); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="emergency_contact" class="form-label">Emergency Contact</label>
                        <input type="text" class="form-control" id="emergency_contact" name="emergency_contact" value="<?php echo htmlspecialchars($profile['emergency_contact']); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="emergency_relationship" class="form-label">Emergency Relationship</label>
                        <input type="text" class="form-control" id="emergency_relationship" name="emergency_relationship" value="<?php echo htmlspecialchars($profile['emergency_relationship']); ?>">
                    </div>
                </div>
            </div>
            <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
        </form>

        <h2>Change Password</h2>
        <form method="POST">
            <div class="mb-3">
                <label for="current_password" class="form-label">Current Password</label>
                <input type="password" class="form-control" id="current_password" name="current_password" required>
            </div>
            <div class="mb-3">
                <label for="new_password" class="form-label">New Password</label>
                <input type="password" class="form-control" id="new_password" name="new_password" required>
            </div>
            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirm New Password</label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
        </form>
        <a href="home.php" class="btn btn-secondary mt-3">Back to Home</a>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>