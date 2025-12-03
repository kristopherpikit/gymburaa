<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

// Enable error display for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

// Fetch available plans (non-walkin) with price
$plansStmt = $db->query("SELECT id, name, price, validity_period, validity_value FROM plans WHERE is_walkin = 0 ORDER BY name");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch payment methods
$methodStmt = $db->query("SELECT id, name FROM payment_methods ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch tax percentage
$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Collect user details
    $role = 'member';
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
    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    // Validate basics
    if (empty($first_name) || empty($last_name) || empty($email) || empty($phone) || $planId <= 0 || $paymentMethodId <= 0) {
        $error = "Required fields missing.";
    } else {
        // Check email unique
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
            $defaultPass = 'Gymbura123!';
            $hashedPass = hashPassword($defaultPass);

            // Insert user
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

                // Fetch plan details
                $planStmt = $db->prepare("SELECT name, price, validity_period, validity_value FROM plans WHERE id = :id");
                $planStmt->execute(['id' => $planId]);
                $planDetails = $planStmt->fetch(PDO::FETCH_ASSOC);
                if (!$planDetails || !isset($planDetails['price'])) {
                    $error = "Invalid plan selected or price missing.";
                } else {
                    // Calculate dates
                    $startDate = new DateTime();
                    $intervalSpec = 'P' . $planDetails['validity_value'] . strtoupper(substr($planDetails['validity_period'], 0, 1));
                    $interval = new DateInterval($intervalSpec);
                    $endDate = clone $startDate;
                    $endDate->add($interval);

                    // Insert subscription
                    $subStmt = $db->prepare("
                        INSERT INTO subscriptions (member_id, plan_id, start_date, end_date, status)
                        VALUES (:member_id, :plan_id, :start_date, :end_date, 'active')
                    ");
                    $subStmt->execute([
                        'member_id' => $newId,
                        'plan_id' => $planId,
                        'start_date' => $startDate->format('Y-m-d'),
                        'end_date' => $endDate->format('Y-m-d')
                    ]);

                    // Fetch method name
                    $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
                    $methodStmt->execute(['id' => $paymentMethodId]);
                    $methodName = $methodStmt->fetchColumn();
                    if (!$methodName) {
                        $error = "Invalid payment method selected.";
                    } else {
                        $price = (float)$planDetails['price'];

                        // Tax breakdown
                        $taxRate = $taxPercent / 100;
                        $amountBeforeTax = $price / (1 + $taxRate);
                        $taxAmount = $price - $amountBeforeTax;

                        // Payment details validation
                        $cashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
                        $changeGiven = $cashPaid ? $cashPaid - $price : null;
                        if (strtolower($methodName) == 'cash' && ($cashPaid === null || $cashPaid < $price)) {
                            $error = "Invalid cash amount.";
                        } else {
                            $referenceNumber = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
                            $proofPath = null;
                            if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) {
                                $proofPath = uploadFile($_FILES['proof_image'], '../uploads/proofs/');
                            }
                            if (strtolower($methodName) != 'cash' && (empty($referenceNumber) || !$proofPath)) {
                                $error = "Reference number and proof required for e-wallet.";
                            } else {
                                // Insert transaction
                                $transactionId = 'TX' . time() . rand(1000, 9999);
                                $transStmt = $db->prepare("
                                    INSERT INTO transactions (transaction_id, staff_id, customer_id, plan_id, amount_before_tax, tax_amount, total_amount,
                                    payment_method, cash_paid, change_given, reference_number, proof_image)
                                    VALUES (:trans_id, :staff_id, :customer_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)
                                ");
                                
                                $transStmt->execute([
                                    'trans_id' => $transactionId,
                                    'staff_id' => $_SESSION['user_id'],
                                    'customer_id' => $newId,
                                    'plan_id' => $planId,
                                    'before_tax' => $amountBeforeTax,
                                    'tax' => $taxAmount,
                                    'total' => $price,
                                    'method' => $methodName,
                                    'cash_paid' => $cashPaid,
                                    'change' => $changeGiven,
                                    'ref' => $referenceNumber,
                                    'proof' => $proofPath
                                ]);

                                $successMessage = "Member enrolled successfully! Member ID: $newId | Username: $email | Password: $defaultPass | Plan: " . $planDetails['name'] . " (Ends: " . $endDate->format('Y-m-d') . ")";
                            }
                        }
                    }
                }
            } else {
                $error = "Failed to enroll member.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Enroll New Member</title></head>
<body>
    <h1>Enroll New Member</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($successMessage) echo "<p style='color:green;'>$successMessage</p>"; ?>
    <form method="POST" enctype="multipart/form-data">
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
        <label>Choose Plan:</label>
        <select name="plan_id" required>
            <option value="">Select Plan</option>
            <?php foreach ($plans as $p): ?>
                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> (P<?php echo $p['price']; ?>)</option>
            <?php endforeach; ?>
        </select><br>
        <label>Payment Method:</label>
        <select name="payment_method_id" required onchange="togglePaymentFields(this.value)">
            <option value="">Select Method</option>
            <?php foreach ($methods as $m): ?>
                <option value="<?php echo $m['id']; ?>" data-type="<?php echo strtolower($m['name']) == 'cash' ? 'cash' : 'ewallet'; ?>"><?php echo htmlspecialchars($m['name']); ?></option>
            <?php endforeach; ?>
        </select><br>
        <div id="cash_fields" style="display:none;">
            <label>Cash Paid:</label><input type="number" step="0.01" name="cash_paid"><br>
        </div>
        <div id="ewallet_fields" style="display:none;">
            <label>Reference Number:</label><input type="text" name="reference_number"><br>
            <label>Proof Image:</label><input type="file" name="proof_image"><br>
        </div>
        <button type="submit">Enroll</button>  <!-- The button -->
    </form>
    <a href="home.php">Back to Home</a>

    <script>
    function togglePaymentFields(value) {
        if (!value) return;
        var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
        var type = selectedOption ? selectedOption.getAttribute('data-type') : '';
        document.getElementById('cash_fields').style.display = type === 'cash' ? 'block' : 'none';
        document.getElementById('ewallet_fields').style.display = type === 'ewallet' ? 'block' : 'none';
    }
    </script>

    <?php if ($successMessage): ?>
        <div id="receipt" style="border:1px solid black; padding:10px; margin-top:20px;">
            Gymbura Official Receipt<br>
            Date and Time: <?php echo date('Y-m-d H:i:s'); ?><br>
            Transaction ID: <?php echo $transactionId; ?><br>
            Name: <?php echo $first_name . ' ' . $last_name; ?><br>
            Plan Name: <?php echo $planDetails['name']; ?><br>
            Price before taxes: P<?php echo number_format($amountBeforeTax, 2); ?><br>
            Additional Tax (<?php echo $taxPercent; ?>%): P<?php echo number_format($taxAmount, 2); ?><br>
            Total: P<?php echo number_format($price, 2); ?><br>
            Payment Method: <?php echo $methodName; ?><br>
            <?php if (strtolower($methodName) == 'cash'): ?>
                Cash: P<?php echo number_format($cashPaid, 2); ?><br>
                Change: P<?php echo number_format($changeGiven, 2); ?><br>
            <?php elseif ($referenceNumber): ?>
                Reference number: <?php echo $referenceNumber; ?><br>
            <?php endif; ?>
            --Members Credentials--<br>
            Member ID#: <?php echo $newId; ?><br>
            Username: <?php echo $email; ?><br>
            Password: <?php echo $defaultPass; ?><br>
        </div>
        <button onclick="printReceipt()">Print Receipt</button>
        <script>
        function printReceipt() {
            var receipt = document.getElementById('receipt').innerHTML;
            var win = window.open('', '', 'height=500,width=800');
            win.document.write('<html><head><title>Receipt</title></head><body>');
            win.document.write(receipt);
            win.document.write('</body></html>');
            win.print();
            win.close();
        }
        </script>
    <?php endif; ?>
</body>
</html>