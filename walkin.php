<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

// Enable error display
ini_set('display_errors', 1);
error_reporting(E_ALL);

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

// Initialize receipt vars
$transactionId = '';
$temporaryId = '';
$planDetails = [];
$methodName = '';
$price = 0;
$amountBeforeTax = 0;
$taxAmount = 0;
$cashPaid = null;
$changeGiven = null;
$referenceNumber = '';

// Fetch walk-in plans
$plansStmt = $db->query("SELECT id, name, price FROM plans WHERE is_walkin = 1 ORDER BY name");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($plans)) {
    $error .= "No walk-in plans available. Create one as admin.<br>";
}

// Fetch payment methods
$methodStmt = $db->query("SELECT id, name FROM payment_methods ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($methods)) {
    $error .= "No payment methods available. Add as admin.<br>";
}

// Fetch tax percentage
$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

echo "Debug: Page loaded. Plans: " . count($plans) . ", Methods: " . count($methods) . "<br>";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    echo "Debug: POST method detected. Submitted data: " . print_r($_POST, true) . "<br>";

    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    echo "Debug: Plan ID: $planId, Method ID: $paymentMethodId<br>";

    if ($planId <= 0) {
        $error .= "Select a plan.<br>";
    }
    if ($paymentMethodId <= 0) {
        $error .= "Select a payment method.<br>";
    }

    if (empty($error)) {
        echo "Debug: Basic validation passed.<br>";

        // Fetch plan
        $planStmt = $db->prepare("SELECT name, price FROM plans WHERE id = :id AND is_walkin = 1");
        $planStmt->execute(['id' => $planId]);
        $planDetails = $planStmt->fetch(PDO::FETCH_ASSOC);
        if (!$planDetails) {
            $error .= "Invalid plan.<br>";
        } else {
            echo "Debug: Plan fetched ({$planDetails['name']}, price: {$planDetails['price']}).<br>";
        }

        // Fetch method
        $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
        $methodStmt->execute(['id' => $paymentMethodId]);
        $methodName = $methodStmt->fetchColumn();
        if (!$methodName) {
            $error .= "Invalid method.<br>";
        } else {
            echo "Debug: Method fetched ($methodName).<br>";
        }

        if (empty($error)) {
            $price = (float)$planDetails['price'];

            // Tax
            $taxRate = $taxPercent / 100;
            $amountBeforeTax = $price / (1 + $taxRate);
            $taxAmount = $price - $amountBeforeTax;
            echo "Debug: Tax calculated (rate: $taxPercent%, amount: $taxAmount).<br>";

            // Payment details
            $cashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
            $changeGiven = $cashPaid ? $cashPaid - $price : null;
            $isCash = strtolower($methodName) == 'cash';

            if ($isCash && ($cashPaid === null || $cashPaid < $price)) {
                $error .= "Cash must be at least P" . number_format($price, 2) . ".<br>";
            } else {
                echo "Debug: Cash validation passed.<br>";
            }

            $referenceNumber = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
            $proofPath = null;
            if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) {
                $proofPath = uploadFile($_FILES['proof_image'], '../uploads/proofs/');
                echo "Debug: Proof uploaded: $proofPath<br>";
            } else if (!$isCash) {
                $error .= "Proof image required for e-wallet.<br>";
            }

            if (!$isCash && empty($referenceNumber)) {
                $error .= "Reference number required for e-wallet.<br>";
            } else {
                echo "Debug: All validation passed.<br>";

                // Generate IDs
                $temporaryId = 'TEMP' . time() . rand(1000, 9999);
                $transactionId = 'TX' . time() . rand(1000, 9999);
                echo "Debug: IDs generated (temp: $temporaryId, trans: $transactionId).<br>";

                // Insert transaction
                $transStmt = $db->prepare("
                    INSERT INTO transactions (transaction_id, staff_id, is_walkin, temporary_id, plan_id, amount_before_tax, tax_amount, total_amount,
                    payment_method, cash_paid, change_given, reference_number, proof_image)
                    VALUES (:trans_id, :staff_id, 1, :temp_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)
                ");
                $transParams = [
                    'trans_id' => $transactionId,
                    'staff_id' => $_SESSION['user_id'],
                    'temp_id' => $temporaryId,
                    'plan_id' => $planId,
                    'before_tax' => $amountBeforeTax,
                    'tax' => $taxAmount,
                    'total' => $price,
                    'method' => $methodName,
                    'cash_paid' => $cashPaid,
                    'change' => $changeGiven,
                    'ref' => $referenceNumber,
                    'proof' => $proofPath
                ];
                if ($transStmt->execute($transParams)) {
                    echo "Debug: Transaction inserted.<br>";

                    // Log daily
                    $logStmt = $db->prepare("INSERT INTO daily_logs (name, temporary_id, log_time) VALUES ('Walk-in', :temp_id, NOW())");
                    $logStmt->execute(['temp_id' => $temporaryId]);
                    echo "Debug: Daily log inserted.<br>";

                    $successMessage = "Walk-in processed successfully! Temporary ID: $temporaryId";
                    echo "Debug: Success message set – receipt should show below.<br>";
                } else {
                    $error .= "Transaction insert failed: " . print_r($transStmt->errorInfo(), true) . "<br>";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Walk-in Customer</title></head>
<body>
    <h1>Walk-in Customer</h1>
    <?php if ($error) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if ($successMessage) echo "<p style='color:green;'>$successMessage</p>"; ?>
    <form method="POST" enctype="multipart/form-data" action="">
        <label>Choose Walk-in Plan:</label>
        <select name="plan_id" required>
            <option value="">Select Plan</option>
            <?php foreach ($plans as $p): ?>
                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> (P<?php echo number_format($p['price'], 2); ?>)</option>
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
            <label>Cash Paid:</label><input type="number" step="0.01" name="cash_paid" min="0" required><br>
        </div>
        <div id="ewallet_fields" style="display:none;">
            <label>Reference Number:</label><input type="text" name="reference_number" required><br>
            <label>Proof Image:</label><input type="file" name="proof_image" required><br>
        </div>
        <button type="submit">Process Walk-in</button>
    </form>
    <a href="home.php">Back to Home</a>

    <script>
    function togglePaymentFields(value) {
    if (!value) return;
    var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
    var type = selectedOption ? selectedOption.getAttribute('data-type') : '';

    var cashFields = document.getElementById('cash_fields');
    var ewalletFields = document.getElementById('ewallet_fields');

    cashFields.style.display = type === 'cash' ? 'block' : 'none';
    ewalletFields.style.display = type === 'ewallet' ? 'block' : 'none';

    // Dynamically set/remove required
    var cashInput = cashFields.querySelector('input[name="cash_paid"]');
    var refInput = ewalletFields.querySelector('input[name="reference_number"]');
    var proofInput = ewalletFields.querySelector('input[name="proof_image"]');

    if (type === 'cash') {
        cashInput.required = true;
        refInput.required = false;
        proofInput.required = false;
    } else if (type === 'ewallet') {
        cashInput.required = false;
        refInput.required = true;
        proofInput.required = true;
    } else {
        cashInput.required = false;
        refInput.required = false;
        proofInput.required = false;
    }
}
    </script>

    <?php if ($successMessage): ?>
        <div id="receipt" style="border:1px solid black; padding:10px; margin-top:20px;">
            Gymbura Official Receipt<br>
            Date and Time: <?php echo date('Y-m-d H:i:s'); ?><br>
            Transaction ID: <?php echo $transactionId; ?><br>
            Name: Walk-in<br>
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
            --Walk-in Credentials--<br>
            Temporary ID#: <?php echo $temporaryId; ?><br>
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