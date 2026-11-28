<?php
require_once dirname(__DIR__) . '/private-config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

function respond($ok, $msg, $extra = []) {
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra));
    exit;
}

$authFile = dirname(__DIR__) . '/media-auth.json';
$galleryDir = __DIR__ . '/gallery/';
$thumbsDir = $galleryDir . 'thumbs/';

$pass = isset($_POST['password']) ? $_POST['password'] : '';
if ($pass === '') respond(false, 'No media password provided.');
if (!file_exists($authFile)) respond(false, 'Media password not set. Ask Admin.');
$auth = json_decode(file_get_contents($authFile), true);
if (!is_array($auth) || empty($auth['hash']) || !password_verify($pass, $auth['hash'])) {
    http_response_code(401);
    respond(false, 'Unauthorized: Incorrect media password.');
}

if (!is_dir($galleryDir)) {
    if (!@mkdir($galleryDir, 0755, true)) respond(false, 'Cannot create gallery folder.');
}
if (!is_dir($thumbsDir)) {
    @mkdir($thumbsDir, 0755, true);
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

// Helper function to generate thumbnail
function createThumbnail($src, $dest, $maxDim = 400) {
    $info = @getimagesize($src);
    if ($info === false) return false;
    $w = $info[0]; $h = $info[1]; $type = $info[2];
    $ratio = min($maxDim / $w, $maxDim / $h);
    $newW = round($w * $ratio);
    $newH = round($h * $ratio);
    $thumb = imagecreatetruecolor($newW, $newH);
    
    if ($type == IMAGETYPE_JPEG) $source = imagecreatefromjpeg($src);
    elseif ($type == IMAGETYPE_PNG) $source = imagecreatefrompng($src);
    elseif ($type == IMAGETYPE_GIF) $source = imagecreatefromgif($src);
    elseif ($type == IMAGETYPE_WEBP) $source = imagecreatefromwebp($src);
    else return false;

    imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newW, $newH, $w, $h);
    imagejpeg($thumb, $dest, 85); // Save as JPG
    imagedestroy($thumb); imagedestroy($source);
    return true;
}

if ($action === 'list') {
    $out = [];
    foreach (scandir($galleryDir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'gallery.json' || $f === 'thumbs') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
            $out[] = ['name' => $f, 'time' => filemtime($galleryDir . $f)];
        }
    }
    usort($out, function($a, $b) { return $b['time'] - $a['time']; });
    $files = array_map(function($item) { return $item['name']; }, $out);
    respond(true, 'OK', ['files' => $files]);
}

if ($action === 'upload') {
    if (!isset($_FILES['photo'])) respond(false, 'No file received.');
    $f = $_FILES['photo'];
    
    if ($f['error'] !== UPLOAD_ERR_OK) {
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            respond(false, 'File is too large. The server limit is ' . ini_get('upload_max_filesize') . '.');
        }
        respond(false, 'Upload failed with error code ' . $f['error']);
    }
    
    if ($f['size'] > 10 * 1024 * 1024) respond(false, 'File too large. Max 10 MB.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) respond(false, 'Only JPG, PNG, GIF, or WEBP allowed.');
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) respond(false, 'File is not a valid image.');
    $base = pathinfo($f['name'], PATHINFO_FILENAME);
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', $base);
    $base = substr($base, 0, 40);
    if ($base === '') $base = 'photo';
    $final = date('Ymd_His') . '_' . $base . '.' . $ext;
    $target = $galleryDir . $final;
    
    if (!move_uploaded_file($f['tmp_name'], $target)) respond(false, 'Could not save the file.');
    
    // --- AUTO GENERATE THUMBNAIL ---
    $thumbName = $final . '.jpg';
    $thumbPath = $thumbsDir . $thumbName;
    createThumbnail($target, $thumbPath);
    // -------------------------------

    respond(true, 'Uploaded: ' . $final, ['file' => $final]);
}

if ($action === 'thumb_all') {
    $created = 0; $skipped = 0; $failed = 0;
    foreach (scandir($galleryDir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'gallery.json' || $f === 'thumbs') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) continue;
        
        $src = $galleryDir . $f;
        $thumbName = $f . '.jpg';
        $dest = $thumbsDir . $thumbName;
        
        if (file_exists($dest)) {
            $skipped++;
        } else {
            if (createThumbnail($src, $dest)) $created++;
            else $failed++;
        }
    }
    respond(true, "Thumbnails: created $created, skipped $skipped, failed $failed.");
}

if ($action === 'delete') {
    $name = isset($_POST['file']) ? $_POST['file'] : '';
    if ($name === '') respond(false, 'No file specified.');
    if (strpos($name, '/') !== false || strpos($name, '\\') !== false || strpos($name, '..') !== false) {
        respond(false, 'Invalid filename.');
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) respond(false, 'Invalid file type.');
    
    $target = realpath($galleryDir . $name);
    $realDir = realpath($galleryDir);
    if ($target === false || strpos($target, $realDir) !== 0) respond(false, 'File not found.');
    if (!@unlink($target)) respond(false, 'Could not delete the file.');
    
    // Also delete the thumbnail
    $thumbPath = $thumbsDir . $name . '.jpg';
    if (file_exists($thumbPath)) @unlink($thumbPath);
    
    respond(true, 'Deleted: ' . $name);
}

respond(false, 'Unknown action.');