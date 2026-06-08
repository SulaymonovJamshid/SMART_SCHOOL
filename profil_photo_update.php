<?php
require_once 'config.php';
require_once 'upload_handler.php';

requireLogin();

$user = currentUser();

$sid = (int)($_POST['sid'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['photo'])) {

    $result = uploadProfilePhoto($sid, $_FILES['photo'], $user['id']);

    if ($result['success']) {
        header("Location: dashboard.php?tab=profile&success=photo");
        exit;
    } else {
        header("Location: dashboard.php?tab=profile&error=" . urlencode($result['error']));
        exit;
    }
}

header("Location: dashboard.php");
exit;