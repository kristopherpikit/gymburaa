<?php
session_start();
require_once 'includes/db.php';

if (isset($_SESSION['user_id'])) {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("UPDATE users SET online_status = 0 WHERE id = :id");
    $stmt->execute(['id' => $_SESSION['user_id']]);
}

session_destroy();
header('Location: login.php');
exit;
?>