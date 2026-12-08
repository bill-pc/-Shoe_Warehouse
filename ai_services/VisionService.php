<?php
// ai_services/VisionService.php

class VisionService
{
    /**
     * Gọi Flask AI Service (chạy trên laptop qua ngrok HTTPS hoặc localhost)
     * để tách nền RemBG + trích xuất Vector CLIP ViT-B/16 (512 chiều).
     */
    public function generateVector($imagePath)
    {
        $fullImagePath = realpath($imagePath);
        if (!$fullImagePath || !is_file($fullImagePath) || !is_readable($fullImagePath)) {
            return ["status" => "error", "message" => "Không tìm thấy ảnh hợp lệ để nhận diện."];
        }

        // Đọc URL và API Key từ biến môi trường (Render Environment Variables)
        $baseUrl = rtrim(trim((string)(getenv('AI_API_URL') ?: 'http://127.0.0.1:5000')), '/');
        $apiKey  = trim((string)(getenv('AI_API_KEY') ?: ''));
        $timeout = (int)(getenv('AI_API_TIMEOUT') ?: 90);
        if ($timeout < 10) {
            $timeout = 90;
        }

        $url = $baseUrl . '/scan';
        $isLocal = (bool)preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?$#i', $baseUrl);

        $headers = [
            'ngrok-skip-browser-warning: true',
            'Accept: application/json',
        ];
        if ($apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $apiKey;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);

        if ($isLocal) {
            // Chạy local XAMPP: gửi đường dẫn file để tương thích ngược (và giữ hành vi ghi đè ảnh sạch nền)
            $payload = json_encode(['image_path' => $fullImagePath]);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($payload);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        } else {
            // Chạy Render -> ngrok -> Laptop: gửi trực tiếp file ảnh dạng multipart/form-data
            $mime = function_exists('mime_content_type') ? (@mime_content_type($fullImagePath) ?: 'application/octet-stream') : 'application/octet-stream';
            $cfile = new CURLFile($fullImagePath, $mime, basename($fullImagePath));
            curl_setopt($ch, CURLOPT_POSTFIELDS, ['image' => $cfile]);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $result   = curl_exec($ch);
        $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($result === false) {
            error_log('[VisionService] cURL error to ' . $url . ': ' . $error);
            return [
                "status"  => "error",
                "message" => "Dịch vụ nhận diện AI tạm thời không khả dụng (không kết nối được tới AI Server). Vui lòng kiểm tra Flask & ngrok trên máy chủ AI."
            ];
        }

        if ($httpcode === 401 || $httpcode === 403) {
            error_log('[VisionService] Unauthorized response from AI Server (HTTP ' . $httpcode . ')');
            return [
                "status"  => "error",
                "message" => "Xác thực kết nối AI Server thất bại. Vui lòng kiểm tra cấu hình AI_API_KEY."
            ];
        }

        if ($httpcode !== 200) {
            error_log('[VisionService] AI Server HTTP ' . $httpcode . ': ' . substr((string)$result, 0, 200));
            return [
                "status"  => "error",
                "message" => "Dịch vụ nhận diện AI tạm thời gặp lỗi (HTTP $httpcode). Vui lòng thử lại sau."
            ];
        }

        $decodedResponse = json_decode($result, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($decodedResponse['status'])) {
            // Nếu AI Server trả về ảnh đã tách nền (chế độ Render -> ngrok), ghi đè lại ảnh sạch nền trắng
            if (($decodedResponse['status'] ?? '') === 'success' && !empty($decodedResponse['cleaned_image_base64'])) {
                $cleanBytes = base64_decode((string)$decodedResponse['cleaned_image_base64'], true);
                if ($cleanBytes !== false && strlen($cleanBytes) > 0 && is_writable($fullImagePath)) {
                    @file_put_contents($fullImagePath, $cleanBytes);
                }
                unset($decodedResponse['cleaned_image_base64']);
            }
            return $decodedResponse;
        }

        error_log('[VisionService] Invalid JSON from AI Server: ' . substr((string)$result, 0, 200));
        return [
            "status"  => "error",
            "message" => "Dữ liệu AI trả về không đúng định dạng. Vui lòng kiểm tra trạng thái ngrok/Flask."
        ];
    }
}
