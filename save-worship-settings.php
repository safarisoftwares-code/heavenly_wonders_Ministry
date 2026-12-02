<?php
require_once dirname(__DIR__) . '/private-config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$authFile = dirname(__DIR__) . '/media-auth.json';
$settingsFile = __DIR__ . '/worship-settings.json';
$audioDir = __DIR__ . '/audio/';

$action = isset($_POST['action']) ? $_POST['action'] : '';

// Auth required ONLY for save. get is public so the homepage can read settings.
if ($action === 'save') {
    $pass = isset($_POST['password']) ? $_POST['password'] : '';
    if ($pass === '') { echo json_encode(['success'=>false, 'message'=>'No password']); exit; }
    if (!file_exists($authFile)) { echo json_encode(['success'=>false, 'message'=>'Auth missing']); exit; }
    $auth = json_decode(file_get_contents($authFile), true);
    if (!is_array($auth) || empty($auth['hash']) || !password_verify($pass, $auth['hash'])) {
        http_response_code(401); echo json_encode(['success'=>false, 'message'=>'Unauthorized']); exit;
    }
}

// Helper: read current settings, with defaults
function readSettings($file) {
    if (!file_exists($file)) return ['volume'=>0.4, 'autoplay'=>false, 'current'=>'', 'playlist'=>[]];
    $d = json_decode(file_get_contents($file), true);
    if (!is_array($d)) return ['volume'=>0.4, 'autoplay'=>false, 'current'=>'', 'playlist'=>[]];
    if (!isset($d['volume'])) $d['volume'] = 0.4;
    if (!isset($d['autoplay'])) $d['autoplay'] = false;
    if (!isset($d['current'])) $d['current'] = '';
    if (!isset($d['playlist']) || !is_array($d['playlist'])) $d['playlist'] = [];
    return $d;
}

// Helper: validate a filename is a simple, existing audio file
function validAudioName($name, $audioDir) {
    if (!is_string($name) || $name === '') return false;
    if (strpos($name, '/') !== false || strpos($name, '\\') !== false || strpos($name, '..') !== false) return false;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp3','m4a','wav','ogg'])) return false;
    if (!file_exists($audioDir . $name)) return false;
    return true;
}

if ($action === 'save') {
    $data = readSettings($settingsFile);

    // Only update what's sent (old clients send only volume + autoplay)
    if (isset($_POST['volume'])) {
        $vol = round((float)$_POST['volume'], 2);
        if ($vol < 0) $vol = 0;
        if ($vol > 1) $vol = 1;
        $data['volume'] = $vol;
    }
    if (isset($_POST['autoplay'])) {
        $data['autoplay'] = ($_POST['autoplay'] === '1' || $_POST['autoplay'] === 'true') ? true : false;
    }

    // New: current track (single filename)
    if (isset($_POST['current'])) {
        $c = $_POST['current'];
        if ($c === '') {
            $data['current'] = '';
        } elseif (validAudioName($c, $audioDir)) {
            $data['current'] = $c;
        } else {
            echo json_encode(['success'=>false, 'message'=>'Invalid or missing current track: '.$c]);
            exit;
        }
    }

    // New: playlist (JSON array of filenames)
    if (isset($_POST['playlist'])) {
        $raw = $_POST['playlist'];
        $items = is_array($raw) ? $raw : json_decode($raw, true);
        if (!is_array($items)) {
            echo json_encode(['success'=>false, 'message'=>'Invalid playlist format']);
            exit;
        }
        $clean = [];
        foreach ($items as $it) {
            if (validAudioName($it, $audioDir)) $clean[] = $it;
        }
        $data['playlist'] = array_values(array_unique($clean));
    }

    file_put_contents($settingsFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    echo json_encode(['success'=>true, 'message'=>'Worship settings saved.', 'data'=>$data]);
    exit;
}

if ($action === 'get') {
    $data = readSettings($settingsFile);
    echo json_encode($data);
    exit;
}

echo json_encode(['success'=>false, 'message'=>'Unknown action']);