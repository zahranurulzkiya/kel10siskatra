<?php
/**
 * SISKATRA - Fix Assets Helper
 * Helper untuk menangani masalah assets yang broken
 */

function getAsset($filename, $fallback_html = '📦') {
    $possible_paths = [
        'assets/' . $filename,
        'uploads/' . $filename,
        '../assets/' . $filename,
        './assets/' . $filename
    ];
    
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    
    return false;
}

function displayImage($filename, $alt = 'Image', $class = '', $fallback = '📦') {
    $path = getAsset($filename);
    
    if ($path) {
        return '<img src="' . htmlspecialchars($path) . '" alt="' . htmlspecialchars($alt) . '" class="' . $class . '">';
    } else {
        return '<div class="' . $class . '" style="display: flex; align-items: center; justify-content: center; font-size: 24px;">' . $fallback . '</div>';
    }
}

function getLogo() {
    $logos = [
        'logo_siskatra_text.png',
        'logo_siskatra_text.gif',
        'logo_siskatrabaru.png',
        'logo_siskatrabaru.jpg'
    ];
    
    foreach ($logos as $logo) {
        $path = getAsset($logo);
        if ($path) return $path;
    }
    
    return false;
}
?>