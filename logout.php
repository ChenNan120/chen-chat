<?php
require_once 'config.php';
if (isset($_SESSION['user_id'])) {
    $db = getDB();
    $db->prepare("UPDATE users SET status = 0 WHERE id = ?")->execute([$_SESSION['user_id']]);
}
session_destroy();
header('Location: login.php');
exit;
