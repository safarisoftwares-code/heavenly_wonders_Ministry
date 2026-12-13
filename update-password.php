<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

$dataFile = __DIR__ . '/reset-tokens.json';
$configFile = dirname(__DIR__) . '/private-config.php'; // Path to your private config
$allowedEmail = 'heavenlywondersministry@gmail.com';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$token = isset($_POST['reset_token']) ? $_POST['reset_token'] : '';
$newPass = isset($_POST['new_password']) ? $_POST['new_password'] : '';

if (strlen($newPass) < 8) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters.']);
    exit;
}

$tokens = file_exists($dataFile) ? (json_decode(file_get_contents($dataFile), true) ?: []) : [];
$saved = isset($tokens[$allowedEmail]) ? $tokens[$allowedEmail] : null;

if (!$saved || !isset($saved['reset_token']) || $saved['reset_token'] !== $token) {
    echo json_encode(['success' => false, 'message' => 'Invalid or expired reset session.']);
    exit;
}

if (time() > $saved['expires']) {
    echo json_encode(['success' => false, 'message' => 'Reset session expired.']);
    exit;
}

// Read the config file
if (!file_exists($configFile)) {
    echo json_encode(['success' => false, 'message' => 'Config file not found.']);
    exit;
}

$config = file_get_contents($configFile);
$safePass = addslashes($newPass);

// Replace the $ADMIN_PASSWORD line
$newConfig = preg_replace(
    '/\$ADMIN_PASSWORD\s*=\s*[\'"][^\'"]*[\'"]\s*;/',
    '$ADMIN_PASSWORD = \'' . $safePass . '\';',
    $config
);

if ($newConfig === $config) {
    echo json_encode(['success' => false, 'message' => 'Could not find ADMIN_PASSWORD in config.']);
    exit;
}

// Save the config
if (file_put_contents($configFile, $newConfig, LOCK_EX) === false) {
    echo json_encode(['success' => false, 'message' => 'Could not write to config file.']);
    exit;
}

// Clear the token
unset($tokens[$allowedEmail]);
file_put_contents($dataFile, json_encode($tokens), LOCK_EX);

echo json_encode(['success' => true, 'message' => 'Password updated successfully.']);