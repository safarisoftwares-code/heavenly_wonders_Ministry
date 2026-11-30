<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

$galleryDir = __DIR__ . '/gallery/';
$thumbsDir  = __DIR__ . '/gallery/thumbs/';
$metaFile   = dirname(__DIR__) . '/gallery-meta.json';
$out = [];

$meta = ['order' => 'newest', 'photos' => []];
if (file_exists($metaFile)) {
    $m = json_decode(file_get_contents($metaFile), true);
    if (is_array($m)) {
        if (isset($m['order'])) $meta['order'] = $m['order'];
        if (isset($m['photos']) && is_array($m['photos'])) $meta['photos'] = $m['photos'];
    }
}

if (is_dir($galleryDir)) {
    $items = [];
    foreach (scandir($galleryDir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'gallery.json' || $f === 'thumbs') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) continue;
        $perPhoto = isset($meta['photos'][$f]) ? $meta['photos'][$f] : [];
        $visible = array_key_exists('visible', $perPhoto) ? (bool)$perPhoto['visible'] : true;
        if (!$visible) continue;
        $items[] = ['name' => $f, 'time' => filemtime($galleryDir . $f), 'meta' => $perPhoto];
    }
    usort($items, function($a, $b) use ($meta) {
        if ($meta['order'] === 'oldest') return $a['time'] - $b['time'];
        return $b['time'] - $a['time'];
    });
    foreach ($items as $it) {
        $thumbFile = $thumbsDir . $it['name'] . '.jpg';
        $thumbUrl = file_exists($thumbFile)
            ? 'gallery/thumbs/' . rawurlencode($it['name']) . '.jpg'
            : 'gallery/' . rawurlencode($it['name']);
        $m = $it['meta'];
        $out[] = [
            'name'        => $it['name'],
            'thumb'       => $thumbUrl,
            'full'        => 'gallery/' . rawurlencode($it['name']),
            'caption'     => isset($m['caption']) ? $m['caption'] : '',
            'pos'         => isset($m['pos']) ? $m['pos'] : 'bottom',
            'align'       => isset($m['align']) ? $m['align'] : 'center',
            'size'        => isset($m['size']) ? $m['size'] : 'normal',
            'showCaption' => array_key_exists('showCaption', $m) ? (bool)$m['showCaption'] : true
        ];
    }
}

echo json_encode($out);