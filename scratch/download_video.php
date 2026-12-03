<?php
$dir = __DIR__ . '/../assets/video';
if (!is_dir($dir)) mkdir($dir, 0777, true);

$url = 'https://upload.wikimedia.org/wikipedia/commons/transcoded/f/fb/Wash_Your_Hands.webm/Wash_Your_Hands.webm.480p.vp9.webm';
$target = $dir . '/cuci_tangan.webm';

echo "Downloading from $url ...\n";
$ctx = stream_context_create([
    'http' => [
        'timeout' => 20,
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) HealthEducationDownloader/1.0'
    ]
]);

$content = @file_get_contents($url, false, $ctx);
if ($content && strlen($content) > 10000) {
    file_put_contents($target, $content);
    echo "SUCCESS: Saved to $target (" . strlen($content) . " bytes)\n";
} else {
    echo "FAILED: Could not download or content too small\n";
}

