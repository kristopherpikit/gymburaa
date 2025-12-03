<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();

$transStmt = $db->query("SELECT t.*, s.first_name as staff_first, s.last_name as staff_last, c.first_name as customer_first, c.last_name as customer_last, p.name as plan_name
                         FROM transactions t
                         LEFT JOIN users s ON t.staff_id = s.id
                         LEFT JOIN users c ON t.customer_id = c.id
                         LEFT JOIN plans p ON t.plan_id = p.id
                         ORDER BY t.transaction_date DESC");
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Transaction History</title></head>
<body>
    <h1>Transaction History</h1>
    <a href="dashboard.php">Back</a>
    <table border="1">
        <tr><th>Transaction ID</th><th>Date</th><th>Plan</th><th>Amount</th><th>Staff</th><th>Customer</th><th>Details</th></tr>
        <?php foreach ($transactions as $trans): ?>
            <tr onclick="toggleReceipt(<?php echo $trans['id']; ?>)">
                <td><?php echo $trans['transaction_id']; ?></td>
                <td><?php echo $trans['transaction_date']; ?></td>
                <td><?php echo $trans['plan_name']; ?></td>
                <td>P<?php echo number_format($trans['total_amount'], 2); ?></td>
                <td><?php echo $trans['staff_first'] . ' ' . $trans['staff_last']; ?></td>
                <td><?php echo $trans['is_walkin'] ? 'Walk-in' : $trans['customer_first'] . ' ' . $trans['customer_last']; ?></td>
                <td><button onclick="printReceipt(<?php echo $trans['id']; ?>)">Print</button></td>
            </tr>
            <tr id="receipt_row_<?php echo $trans['id']; ?>" style="display:none;">
                <td colspan="7">
                    <div id="receipt_<?php echo $trans['id']; ?>">
                        Gymbura Official Receipt<br>
                        Transaction ID: <?php echo $trans['transaction_id']; ?><br>
                        Date: <?php echo $trans['transaction_date']; ?><br>
                        Name: <?php echo $trans['is_walkin'] ? 'Walk-in' : $trans['customer_first'] . ' ' . $trans['customer_last']; ?><br>
                        Plan Name: <?php echo $trans['plan_name']; ?><br>
                        Price before taxes: P<?php echo number_format($trans['amount_before_tax'], 2); ?><br>
                        Additional Tax: P<?php echo number_format($trans['tax_amount'], 2); ?><br>
                        Total: P<?php echo number_format($trans['total_amount'], 2); ?><br>
                        Payment Method: <?php echo $trans['payment_method']; ?><br>
                        <?php if ($trans['cash_paid']): ?>
                            Cash: P<?php echo number_format($trans['cash_paid'], 2); ?><br>
                            Change: P<?php echo number_format($trans['change_given'], 2); ?><br>
                        <?php endif; ?>
                        <?php if ($trans['reference_number']): ?>
                            Reference number: <?php echo $trans['reference_number']; ?><br>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <script>
    function toggleReceipt(id) {
        var row = document.getElementById('receipt_row_' + id);
        row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
    }

    function printReceipt(id) {
        var receipt = document.getElementById('receipt_' + id).innerHTML;
        var win = window.open();
        win.document.write(receipt);
        win.print();
        win.close();
    }
    </script>
</body>
</html>