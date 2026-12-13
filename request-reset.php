<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

$allowedEmail = 'heavenlywondersministry@gmail.com';
$dataFile = __DIR__ . '/reset-tokens.json';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$email = isset($_POST['email']) ? trim($_POST['email']) : '';

if (strtolower($email) !== strtolower($allowedEmail)) {
    // If the email is wrong, still return a fake success to prevent email enumeration
    echo json_encode(['success' => true, 'code' => null]);
    exit;
}

// Generate a 6-digit code
$code = sprintf("%06d", mt_rand(1, 999999));
$expires = time() + (15 * 60); // 15 minutes

$tokens = [];
if (file_exists($dataFile)) {
    $tokens = json_decode(file_get_contents($dataFile), true) ?: [];
}
$tokens[$email] = ['code' => $code, 'expires' => $expires];
file_put_contents($dataFile, json_encode($tokens), LOCK_EX);

echo json_encode(['success' => true, 'code' => $code]);