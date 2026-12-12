<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

$dataFile = __DIR__ . '/prayers.json';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$name    = isset($_POST['name'])    ? trim($_POST['name'])    : '';
$email   = isset($_POST['email'])   ? trim($_POST['email'])   : '';
$phone   = isset($_POST['phone'])   ? trim($_POST['phone'])   : '';
$church  = isset($_POST['church'])  ? trim($_POST['church'])  : '';
$role    = isset($_POST['role'])    ? trim($_POST['role'])    : '';
$request = isset($_POST['request']) ? trim($_POST['request']) : '';

if ($name === '' || $request === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Name and request are required.']);
    exit;
}

// Load existing prayers
$prayers = [];
if (file_exists($dataFile)) {
    $existing = json_decode(file_get_contents($dataFile), true);
    if (is_array($existing)) {
        $prayers = $existing;
    }
}

// Append new prayer
$prayers[] = [
    'date'    => date('Y-m-d H:i:s'),
    'name'    => $name,
    'email'   => $email,
    'phone'   => $phone,
    'church'  => $church,
    'role'    => $role,
    'request' => $request,
    'ip'      => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''
];

$written = @file_put_contents($dataFile, json_encode($prayers, JSON_PRETTY_PRINT), LOCK_EX);

if ($written === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not save your request.']);
    exit;
}

echo json_encode(['success' => true, 'message' => 'Prayer request saved.']);