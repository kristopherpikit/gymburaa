<?php
$password = 'Staff.gymbura!';  // Or 'Gymbura123!' for members
$hash = password_hash($password, PASSWORD_DEFAULT);
echo "Generated hash: " . $hash;
?>