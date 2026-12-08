<?php
// app/services/CloudinaryService.php

class CloudinaryService
{
    private string $cloudName;
    private string $apiKey;
    private string $apiSecret;

    public function __construct()
    {
        $this->cloudName = trim((string)(getenv('CLOUDINARY_CLOUD_NAME') ?: ''));
        $this->apiKey    = trim((string)(getenv('CLOUDINARY_API_KEY') ?: ''));
        $this->apiSecret = trim((string)(getenv('CLOUDINARY_API_SECRET') ?: ''));
    }

    public function isConfigured(): bool
    {
        return $this->cloudName !== '' && $this->apiKey !== '' && $this->apiSecret !== '';
    }

    /**
     * Upload file lên Cloudinary bằng Signed Upload API (chữ ký SHA-1 chuẩn Cloudinary).
     * Trả về: ['status' => 'success', 'secure_url' => ..., 'public_id' => ..., 'resource_type' => ...]
     * hoặc ['status' => 'error', 'message' => ...]
     */
    public function uploadFile(
        string $localFilePath,
        string $folder = 'shoe_warehouse/products',
        string $resourceType = 'image'
    ): array {
        if (!$this->isConfigured()) {
            return ['status' => 'error', 'message' => 'Cloudinary chưa được cấu hình biến môi trường.'];
        }
        if (!is_file($localFilePath) || !is_readable($localFilePath)) {
            return ['status' => 'error', 'message' => 'Không tìm thấy file cục bộ để tải lên Cloudinary.'];
        }

        $timestamp = time();
        $paramsToSign = [
            'folder'    => trim($folder, '/'),
            'timestamp' => $timestamp,
        ];
        ksort($paramsToSign);

        $signParts = [];
        foreach ($paramsToSign as $k => $v) {
            $signParts[] = $k . '=' . $v;
        }
        $signature = sha1(implode('&', $signParts) . $this->apiSecret);

        $endpoint = sprintf(
            'https://api.cloudinary.com/v1_1/%s/%s/upload',
            rawurlencode($this->cloudName),
            rawurlencode($resourceType)
        );

        $mime = function_exists('mime_content_type')
            ? (@mime_content_type($localFilePath) ?: 'application/octet-stream')
            : 'application/octet-stream';

        $postFields = [
            'file'      => new CURLFile($localFilePath, $mime, basename($localFilePath)),
            'api_key'   => $this->apiKey,
            'timestamp' => $timestamp,
            'folder'    => $paramsToSign['folder'],
            'signature' => $signature,
        ];

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $raw      = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log('[CloudinaryService] cURL upload error: ' . $curlErr);
            return ['status' => 'error', 'message' => 'Không kết nối được tới Cloudinary.'];
        }

        $decoded = json_decode($raw, true);
        if ($httpCode !== 200 || !is_array($decoded) || empty($decoded['secure_url'])) {
            $errMsg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
            error_log('[CloudinaryService] Upload failed: ' . $errMsg);
            return ['status' => 'error', 'message' => 'Upload Cloudinary thất bại: ' . $errMsg];
        }

        return [
            'status'        => 'success',
            'secure_url'    => (string)$decoded['secure_url'],
            'public_id'     => (string)($decoded['public_id'] ?? ''),
            'resource_type' => (string)($decoded['resource_type'] ?? $resourceType),
        ];
    }

    /**
     * Xóa asset cũ trên Cloudinary theo public_id (an toàn, không throw).
     */
    public function deleteByPublicId(string $publicId, string $resourceType = 'image'): bool
    {
        if (!$this->isConfigured() || trim($publicId) === '') {
            return false;
        }

        $timestamp = time();
        $signature = sha1("public_id={$publicId}&timestamp={$timestamp}" . $this->apiSecret);
        $endpoint = sprintf(
            'https://api.cloudinary.com/v1_1/%s/%s/destroy',
            rawurlencode($this->cloudName),
            rawurlencode($resourceType)
        );

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'public_id' => $publicId,
            'api_key'   => $this->apiKey,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $raw = curl_exec($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) && (($decoded['result'] ?? '') === 'ok');
    }

    /**
     * Trích xuất public_id từ secure_url của Cloudinary (ví dụ: https://res.cloudinary.com/<cloud>/image/upload/v123/shoe_warehouse/products/abc.jpg)
     */
    public static function extractPublicIdFromUrl(?string $url): ?string
    {
        if (!$url || !preg_match('#^https?://res\.cloudinary\.com/[^/]+/(?:image|raw|video)/upload/(?:v\d+/)?(.+?)\.[a-zA-Z0-9]+(?:\?.*)?$#', $url, $m)) {
            return null;
        }
        return $m[1];
    }
}
