<?php
require_once dirname(__DIR__) . '/private-config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

function respond($ok, $msg, $extra = []) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header_remove('Content-Type');
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra));
    exit;
}

function readMeta($file) {
    if (!file_exists($file)) return ['playlist' => [], 'current' => ''];
    $d = json_decode(file_get_contents($file), true);
    if (!is_array($d)) return ['playlist' => [], 'current' => ''];
    if (!isset($d['playlist']) || !is_array($d['playlist'])) $d['playlist'] = [];
    if (!isset($d['current'])) $d['current'] = '';
    return $d;
}
function writeMeta($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function humanSize($bytes) {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    return round($bytes / 1048576, 1) . ' MB';
}

function isAudioFile($path) {
    $fh = @fopen($path, 'rb');
    if (!$fh) return false;
    $head = fread($fh, 12);
    fclose($fh);
    if (strlen($head) < 4) return false;
    if (substr($head, 0, 3) === 'ID3') return 'mp3';
    if (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0) return 'mp3';
    if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') return 'm4a';
    if (substr($head, 0, 4) === 'RIFF' && strlen($head) >= 12 && substr($head, 8, 4) === 'WAVE') return 'wav';
    if (substr($head, 0, 4) === 'OggS') return 'ogg';
    return false;
}

$authFile  = dirname(__DIR__) . '/media-auth.json';
$audioDir  = __DIR__ . '/audio/';
$metaFile  = dirname(__DIR__) . '/music-meta.json';

$pass = isset($_POST['password']) ? $_POST['password'] : '';
if ($pass === '') respond(false, 'No media password provided.');
if (!file_exists($authFile)) respond(false, 'Media password not set. Ask Admin.');
$auth = json_decode(file_get_contents($authFile), true);
if (!is_array($auth) || empty($auth['hash']) || !password_verify($pass, $auth['hash'])) {
    http_response_code(401);
    respond(false, 'Unauthorized: Incorrect media password.');
}

if (!is_dir($audioDir)) {
    if (!@mkdir($audioDir, 0755, true)) respond(false, 'Cannot create audio folder.');
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($action === 'list') {
    $out = [];
    foreach (scandir($audioDir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, ['mp3','m4a','wav','ogg'])) {
            $full = $audioDir . $f;
            $out[] = [
                'name' => $f,
                'size' => filesize($full),
                'sizeHuman' => humanSize(filesize($full)),
                'time' => filemtime($full)
            ];
        }
    }
    usort($out, function($a, $b) { return $b['time'] - $a['time']; });
    $meta = readMeta($metaFile);
    respond(true, 'OK', ['files' => $out, 'meta' => $meta]);
}

if ($action === 'upload') {
    if (!isset($_FILES['audio'])) respond(false, 'No file received.');
    $f = $_FILES['audio'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            respond(false, 'File too large. Server limit: ' . ini_get('upload_max_filesize'));
        }
        respond(false, 'Upload failed with code ' . $f['error']);
    }
    if ($f['size'] > 30 * 1024 * 1024) respond(false, 'File too large. Max 30 MB.');
    $detected = isAudioFile($f['tmp_name']);
    if ($detected === false) respond(false, 'Not a valid audio file (MP3, M4A, WAV, or OGG).');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp3','m4a','wav','ogg'])) $ext = $detected;
    $base = pathinfo($f['name'], PATHINFO_FILENAME);
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $base);
    $base = trim($base, '-');
    $base = substr($base, 0, 60);
    if ($base === '') $base = 'track';
    $final = $base . '.' . $ext;
    $n = 1;
    while (file_exists($audioDir . $final)) {
        $final = $base . '-' . $n . '.' . $ext;
        $n++;
    }
    $target = $audioDir . $final;
    if (!move_uploaded_file($f['tmp_name'], $target)) respond(false, 'Could not save the file.');
    $meta = readMeta($metaFile);
    if (!in_array($final, $meta['playlist'])) {
        $meta['playlist'][] = $final;
        if ($meta['current'] === '') $meta['current'] = $final;
        writeMeta($metaFile, $meta);
    }
    respond(true, 'Uploaded: ' . $final, ['file' => $final, 'sizeHuman' => humanSize(filesize($target))]);
}

if ($action === 'delete') {
    $name = isset($_POST['file']) ? $_POST['file'] : '';
    if ($name === '') respond(false, 'No file specified.');
    if (strpos($name, '/') !== false || strpos($name, '\\') !== false || strpos($name, '..') !== false) {
        respond(false, 'Invalid filename.');
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp3','m4a','wav','ogg'])) respond(false, 'Invalid file type.');
    $target = realpath($audioDir . $name);
    $realDir = realpath($audioDir);
    if ($target === false || strpos($target, $realDir) !== 0) respond(false, 'File not found.');
    if (!@unlink($target)) respond(false, 'Could not delete the file.');
    $meta = readMeta($metaFile);
    $meta['playlist'] = array_values(array_filter($meta['playlist'], function($x) use ($name) { return $x !== $name; }));
    if ($meta['current'] === $name) $meta['current'] = count($meta['playlist']) > 0 ? $meta['playlist'][0] : '';
    writeMeta($metaFile, $meta);
    respond(true, 'Deleted: ' . $name, ['meta' => $meta]);
}

if ($action === 'playlist_get') {
    $meta = readMeta($metaFile);
    respond(true, 'OK', ['meta' => $meta]);
}

if ($action === 'playlist_set') {
    $meta = readMeta($metaFile);
    if (isset($_POST['current'])) {
        $c = $_POST['current'];
        if ($c !== '' && (strpos($c, '/') !== false || strpos($c, '..') !== false)) {
            respond(false, 'Invalid current track.');
        }
        if ($c !== '' && !file_exists($audioDir . $c)) {
            respond(false, 'Current track does not exist on server.');
        }
        $meta['current'] = $c;
    }
    if (isset($_POST['playlist'])) {
        $raw = $_POST['playlist'];
        $items = is_array($raw) ? $raw : json_decode($raw, true);
        if (!is_array($items)) respond(false, 'Invalid playlist format.');
        $clean = [];
        foreach ($items as $it) {
            if (!is_string($it)) continue;
            if (strpos($it, '/') !== false || strpos($it, '..') !== false) continue;
            if (!file_exists($audioDir . $it)) continue;
            $clean[] = $it;
        }
        $meta['playlist'] = array_values(array_unique($clean));
    }
    writeMeta($metaFile, $meta);
    respond(true, 'Playlist saved.', ['meta' => $meta]);
}

respond(false, 'Unknown action.');