<?php
// config/QRconfig.php
// Ưu tiên biến môi trường QR_BASE_URL (ví dụ: https://shoe-warehouse.onrender.com/)
// Nếu chưa khai báo, tự động nhận diện từ request hiện tại (hỗ trợ proxy HTTPS của Render)
$baseUrl = trim((string)(getenv('QR_BASE_URL') ?: ''));

if ($baseUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/';
}

if ($baseUrl !== '') {
    $baseUrl = rtrim($baseUrl, '/') . '/';
}

return [
    'BASE_URL' => $baseUrl,
];
