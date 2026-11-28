<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

$galleryDir = __DIR__ . '/gallery/';
$thumbsDir  = __DIR__ . '/gallery/thumbs/';
$out = [];

if (is_dir($galleryDir)) {
    $items = [];
    foreach (scandir($galleryDir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'gallery.json' || $f === 'thumbs') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
            $items[] = ['name' => $f, 'time' => filemtime($galleryDir . $f)];
        }
    }
    usort($items, function($a, $b) { return $b['time'] - $a['time']; });
    foreach ($items as $it) {
        $thumbFile = __DIR__ . '/gallery/thumbs/' . $it['name'] . '.jpg';
        $thumbUrl = file_exists($thumbFile)
            ? 'gallery/thumbs/' . rawurlencode($it['name']) . '.jpg'
            : 'gallery/' . rawurlencode($it['name']);
        $out[] = [
            'name'  => $it['name'],
            'thumb' => $thumbUrl,
            'full'  => 'gallery/' . rawurlencode($it['name'])
        ];
    }
}

echo json_encode($out);