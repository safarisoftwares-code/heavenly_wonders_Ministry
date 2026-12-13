<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

$dataFile = __DIR__ . '/reset-tokens.json';
$allowedEmail = 'heavenlywondersministry@gmail.com';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$code = isset($_POST['code']) ? trim($_POST['code']) : '';

if (strtolower($email) !== strtolower($allowedEmail)) {
    echo json_encode(['success' => false, 'message' => 'Invalid code.']);
    exit;
}

if (!file_exists($dataFile)) {
    echo json_encode(['success' => false, 'message' => 'No reset request found.']);
    exit;
}

$tokens = json_decode(file_get_contents($dataFile), true) ?: [];
$saved = isset($tokens[$email]) ? $tokens[$email] : null;

if (!$saved || $saved['code'] !== $code) {
    echo json_encode(['success' => false, 'message' => 'Incorrect code.']);
    exit;
}

if (time() > $saved['expires']) {
    echo json_encode(['success' => false, 'message' => 'Code has expired. Please request a new one.']);
    exit;
}

// Code is valid. Generate a temporary session token for the password update step.
$resetToken = bin2hex(random_bytes(16));
$tokens[$email] = ['reset_token' => $resetToken, 'expires' => time() + (10 * 60)]; // 10 mins to change password
file_put_contents($dataFile, json_encode($tokens), LOCK_EX);

echo json_encode(['success' => true, 'reset_token' => $resetToken]);