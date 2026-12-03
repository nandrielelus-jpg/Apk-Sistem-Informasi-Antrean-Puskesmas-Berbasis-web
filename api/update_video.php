<?php
/**
 * API: Update Link Video YouTube untuk Layar TV Antrean
 * Menyimpan konfigurasi video ke config/video_settings.json
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

function extractYoutubeId($url) {
    $url = trim($url ?? '');
    // Jika user langsung memasukkan 11 karakter ID video
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $url)) {
        return $url;
    }
    // Pattern lengkap untuk semua format link YouTube (watch, youtu.be, shorts, embed, live)
    $pattern = '%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?|live|shorts)/|.*[?&]v=)|youtu\.be/)([^"&?/\s]{11})%i';
    if (preg_match($pattern, $url, $match)) {
        return $match[1];
    }
    return '';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $url = $input['youtube_url'] ?? '';

    $videoId = extractYoutubeId($url);
    if (!$videoId) {
        echo json_encode([
            'success' => false,
            'message' => 'Format link YouTube tidak valid. Harap masukkan link video YouTube yang benar (contoh: https://www.youtube.com/watch?v=... atau https://youtu.be/...)'
        ]);
        exit;
    }

    $configPath = __DIR__ . '/../config/video_settings.json';
    $data = [
        'youtube_url' => $url,
        'video_id'    => $videoId,
        'updated_at'  => date('Y-m-d H:i:s')
    ];

    $saved = file_put_contents($configPath, json_encode($data, JSON_PRETTY_PRINT));
    if ($saved !== false) {
        echo json_encode([
            'success'  => true,
            'message'  => 'Link video YouTube berhasil diperbarui!',
            'video_id' => $videoId,
            'embed_url'=> "https://www.youtube.com/embed/{$videoId}?autoplay=1&mute=1&loop=1&playlist={$videoId}&controls=0&modestbranding=1&rel=0"
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Gagal menyimpan ke file konfigurasi.'
        ]);
    }
    exit;
}

// GET: Ambil video yang sedang aktif
$configPath = __DIR__ . '/../config/video_settings.json';
$currentUrl = 'https://www.youtube.com/watch?v=jfKfPfyJRdk';
$currentId = 'jfKfPfyJRdk';

if (file_exists($configPath)) {
    $cfg = json_decode(file_get_contents($configPath), true);
    if (!empty($cfg['youtube_url'])) {
        $currentUrl = $cfg['youtube_url'];
        $currentId  = $cfg['video_id'] ?? extractYoutubeId($currentUrl);
    }
}

echo json_encode([
    'youtube_url' => $currentUrl,
    'video_id'    => $currentId,
    'embed_url'   => "https://www.youtube.com/embed/{$currentId}?autoplay=1&mute=1&loop=1&playlist={$currentId}&controls=0&modestbranding=1&rel=0"
]);
