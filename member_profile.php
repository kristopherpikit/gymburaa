<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$memberId = (int)$_GET['id'] ?? 0;

if ($memberId <= 0) {
    die("Invalid member ID.");
}

$memberStmt = $db->prepare("SELECT * FROM users WHERE id = :id AND role = 'member'");
$memberStmt->execute(['id' => $memberId]);
$member = $memberStmt->fetch(PDO::FETCH_ASSOC);
if (!$member) {
    die("Member not found.");
}

$subStmt = $db->prepare("SELECT * FROM subscriptions WHERE member_id = :id ORDER BY start_date DESC LIMIT 1");
$subStmt->execute(['id' => $memberId]);
$subscription = $subStmt->fetch(PDO::FETCH_ASSOC);

$daysLeft = $subscription ? max(0, (strtotime($subscription['end_date']) - time()) / 86400) : 0;
$status = $daysLeft > 0 ? 'active' : 'expired';

// Attendance for calendar (current month)
$month = date('m');
$year = date('Y');
$attendStmt = $db->prepare("SELECT DATE(check_in) as date FROM attendance WHERE user_id = :id AND MONTH(check_in) = :month AND YEAR(check_in) = :year");
$attendStmt->execute(['id' => $memberId, 'month' => $month, 'year' => $year]);
$attendedDates = array_column($attendStmt->fetchAll(PDO::FETCH_ASSOC), 'date');

$totalStmt = $db->prepare("SELECT COUNT(DISTINCT DATE(check_in)) FROM attendance WHERE user_id = :id");
$totalStmt->execute(['id' => $memberId]);
$totalDays = $totalStmt->fetchColumn();

$monthlyStmt = $db->prepare("SELECT COUNT(DISTINCT DATE(check_in)) FROM attendance WHERE user_id = :id AND MONTH(check_in) = :month AND YEAR(check_in) = :year");
$monthlyStmt->execute(['id' => $memberId, 'month' => $month, 'year' => $year]);
$monthlyDays = $monthlyStmt->fetchColumn();

// Renewal logic
$plansStmt = $db->query("SELECT id, name, price, validity_period, validity_value FROM plans WHERE is_walkin = 0 ORDER BY name");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);

$methodStmt = $db->query("SELECT id, name FROM payment_methods ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);

$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

$renewSuccess = '';
$renewError = '';
$renewTransactionId = '';
$renewPlanDetails = [];
$renewMethodName = '';
$renewPrice = 0;
$renewAmountBeforeTax = 0;
$renewTaxAmount = 0;
$renewCashPaid = null;
$renewChangeGiven = null;
$renewReferenceNumber = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['renew'])) {
    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    if ($planId <= 0 || $paymentMethodId <= 0) {
        $renewError = "Required fields missing.";
    } else {
        $planStmt = $db->prepare("SELECT name, price, validity_period, validity_value FROM plans WHERE id = :id");
        $planStmt->execute(['id' => $planId]);
        $renewPlanDetails = $planStmt->fetch(PDO::FETCH_ASSOC);
        if (!$renewPlanDetails) {
            $renewError = "Invalid plan selected.";
        } else {
            $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
            $methodStmt->execute(['id' => $paymentMethodId]);
            $renewMethodName = $methodStmt->fetchColumn();
            if (!$renewMethodName) {
                $renewError = "Invalid payment method selected.";
            } else {
                $renewPrice = (float)$renewPlanDetails['price'];

                // Tax breakdown
                $taxRate = $taxPercent / 100;
                $renewAmountBeforeTax = $renewPrice / (1 + $taxRate);
                $renewTaxAmount = $renewPrice - $renewAmountBeforeTax;

                // Payment details
                $renewCashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
                $renewChangeGiven = $renewCashPaid ? $renewCashPaid - $renewPrice : null;
                $isCash = strtolower($renewMethodName) == 'cash';

                if ($isCash && ($renewCashPaid === null || $renewCashPaid < $renewPrice)) {
                    $renewError = "Invalid cash amount.";
                } else {
                    $renewReferenceNumber = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
                    $proofPath = null;
                    if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) {
                        $proofPath = uploadFile($_FILES['proof_image'], '../uploads/proofs/');
                    }
                    if (!$isCash && (empty($renewReferenceNumber) || !$proofPath)) {
                        $renewError = "Reference number and proof required for e-wallet.";
                    } else {
                        // Calculate new dates
                        $startDate = new DateTime();
                        $intervalSpec = 'P' . $renewPlanDetails['validity_value'] . strtoupper(substr($renewPlanDetails['validity_period'], 0, 1));
                        $interval = new DateInterval($intervalSpec);
                        $endDate = clone $startDate;
                        $endDate->add($interval);

                        // Update or insert subscription
                        if ($subscription) {
                            $updateSub = $db->prepare("UPDATE subscriptions SET plan_id = :plan_id, start_date = :start, end_date = :end, status = 'active' WHERE member_id = :member_id");
                            $updateSub->execute(['plan_id' => $planId, 'start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d'), 'member_id' => $memberId]);
                        } else {
                            $insertSub = $db->prepare("INSERT INTO subscriptions (member_id, plan_id, start_date, end_date, status) VALUES (:member_id, :plan_id, :start, :end, 'active')");
                            $insertSub->execute(['member_id' => $memberId, 'plan_id' => $planId, 'start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d')]);
                        }

                        // Insert transaction
                        $renewTransactionId = 'TX' . time() . rand(1000, 9999);
                        $transStmt = $db->prepare("
                            INSERT INTO transactions (transaction_id, staff_id, customer_id, plan_id, amount_before_tax, tax_amount, total_amount,
                            payment_method, cash_paid, change_given, reference_number, proof_image)
                            VALUES (:trans_id, :staff_id, :customer_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)
                        ");
                        $transStmt->execute([
                            'trans_id' => $renewTransactionId,
                            'staff_id' => $_SESSION['user_id'],
                            'customer_id' => $memberId,
                            'plan_id' => $planId,
                            'before_tax' => $renewAmountBeforeTax,
                            'tax' => $renewTaxAmount,
                            'total' => $renewPrice,
                            'method' => $renewMethodName,
                            'cash_paid' => $renewCashPaid,
                            'change' => $renewChangeGiven,
                            'ref' => $renewReferenceNumber,
                            'proof' => $proofPath
                        ]);

                        $renewSuccess = "Membership renewed! New End Date: " . $endDate->format('Y-m-d');
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Member Profile</title></head>
<body>
    <h1>Member Profile: <?php echo $member['first_name'] . ' ' . $member['last_name']; ?></h1>
    <p>Photo: <?php if ($member['photo']) echo '<img src="../' . $member['photo'] . '" width="100">'; ?></p>
    <p>Address: <?php echo $member['address']; ?></p>
    <p>Age: <?php echo $member['age']; ?></p>
    <p>Birthday: <?php echo $member['birthday']; ?></p>
    <p>Gender: <?php echo $member['gender']; ?></p>
    <p>Email: <?php echo $member['email']; ?></p>
    <p>Phone: <?php echo $member['phone']; ?></p>
    <p>Height: <?php echo $member['height']; ?> cm</p>
    <p>Weight: <?php echo $member['weight']; ?> kg</p>
    <p>Emergency Contact: <?php echo $member['emergency_name'] . ' (' . $member['emergency_relationship'] . ') - ' . $member['emergency_contact']; ?></p>
    <p>Status: <?php echo $status; ?></p>
    <p>Days Left: <?php echo $daysLeft; ?></p>

    <h2>Attendance Calendar (<?php echo date('F Y'); ?>)</h2>
    <table border="1">
        <tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr>
        <tr>
            <?php
            $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
            $firstDay = (int)date('w', strtotime("$year-$month-01"));
            for ($i = 0; $i < $firstDay; $i++) echo '<td></td>';
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $color = in_array($dateStr, $attendedDates) ? 'style="background:green;color:white;"' : '';
                echo "<td $color>$day</td>";
                if (($day + $firstDay - 1) % 7 == 6) echo '</tr><tr>';
            }
            ?>
        </tr>
    </table>
    <p>Total Days Attended: <?php echo $totalDays; ?></p>
    <p>Monthly Attendance: <?php echo $monthlyDays; ?></p>

    <button onclick="downloadId()">Download ID</button>
    <script>
    function downloadId() {
        var idContent = 'GYMBURA\n<?php echo $member['first_name'] . ' ' . $member['last_name']; ?>\nMember ID: <?php echo $memberId; ?>\nValidity Duration: <?php echo $subscription['end_date'] ?? 'N/A'; ?>';
        var blob = new Blob([idContent], {type: 'text/plain'});
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'member_id.txt'; // Change to .jpg for image later
        a.click();
    }
    </script>

    <?php if ($status == 'expired'): ?>
        <h2>Renew Subscription</h2>
        <?php if ($renewError) echo "<p style='color:red;'>$renewError</p>"; ?>
        <?php if ($renewSuccess) echo "<p style='color:green;'>$renewSuccess</p>"; ?>
        <form method="POST" enctype="multipart/form-data">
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
            <button type="submit" name="renew">Renew</button>
        </form>
        <script>
        function togglePaymentFields(value) {
            if (!value) return;
            var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
            var type = selectedOption ? selectedOption.getAttribute('data-type') : '';
            document.getElementById('cash_fields').style.display = type === 'cash' ? 'block' : 'none';
            document.getElementById('ewallet_fields').style.display = type === 'ewallet' ? 'block' : 'none';
        }
        </script>
        <?php if ($renewSuccess): ?>
            <div id="receipt" style="border:1px solid black; padding:10px;">
                Gymbura Official Receipt<br>
                Date and Time: <?php echo date('Y-m-d H:i:s'); ?><br>
                Transaction ID: <?php echo $renewTransactionId; ?><br>
                Name: <?php echo $member['first_name'] . ' ' . $member['last_name']; ?><br>
                Plan Name: <?php echo $renewPlanDetails['name']; ?><br>
                Price before taxes: P<?php echo number_format($renewAmountBeforeTax, 2); ?><br>
                Additional Tax (<?php echo $taxPercent; ?>%): P<?php echo number_format($renewTaxAmount, 2); ?><br>
                Total: P<?php echo number_format($renewPrice, 2); ?><br>
                Payment Method: <?php echo $renewMethodName; ?><br>
                <?php if (strtolower($renewMethodName) == 'cash'): ?>
                    Cash: P<?php echo number_format($renewCashPaid, 2); ?><br>
                    Change: P<?php echo number_format($renewChangeGiven, 2); ?><br>
                <?php elseif ($renewReferenceNumber): ?>
                    Reference number: <?php echo $renewReferenceNumber; ?><br>
                <?php endif; ?>
                --Members Credentials--<br>
                Member ID#: <?php echo $memberId; ?><br>
                Congrats <?php echo $member['first_name'] . ' ' . $member['last_name']; ?> your membership is renewed.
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
    <?php endif; ?>
    <a href="members.php">Back to Members List</a>
</body>
</html>