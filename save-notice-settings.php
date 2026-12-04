<?php
require_once dirname(__DIR__) . '/private-config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$settingsFile = __DIR__ . '/notice-settings.json';

$pass = isset($_POST['password']) ? $_POST['password'] : '';

if (isset($_POST['action']) && $_POST['action'] === 'get') {
    if (file_exists($settingsFile)) {
        echo file_get_contents($settingsFile);
    } else {
        echo json_encode(['speed'=>5, 'autoRotate'=>true]);
    }
    exit;
}

// Public GET for homepage (no auth needed)
if (isset($_GET['public']) && $_GET['public'] === '1') {
    if (file_exists($settingsFile)) {
        echo file_get_contents($settingsFile);
    } else {
        echo json_encode(['speed'=>5, 'autoRotate'=>true]);
    }
    exit;
}

// For save action, check ADMIN password
if ($pass === '' || $pass !== $ADMIN_PASSWORD) {
    http_response_code(401);
    echo json_encode(['success'=>false, 'message'=>'Unauthorized. Please log in again.']);
    exit;
}

if (isset($_POST['action']) && $_POST['action'] === 'save') {
    $speed = isset($_POST['speed']) ? (int)$_POST['speed'] : 5;
    $autoRotate = isset($_POST['autoRotate']) ? (bool)$_POST['autoRotate'] : true;
    if ($speed < 2) $speed = 2;
    if ($speed > 60) $speed = 60;
    $data = ['speed' => $speed, 'autoRotate' => $autoRotate];
    file_put_contents($settingsFile, json_encode($data), LOCK_EX);
    echo json_encode(['success'=>true, 'message'=>'Notice settings saved.']);
    exit;
}

echo json_encode(['success'=>false, 'message'=>'Unknown action']);