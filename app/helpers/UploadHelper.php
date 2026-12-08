<?php
// app/helpers/UploadHelper.php

class UploadHelper
{
    public const DEFAULT_MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    private const ALLOWED_DOC_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx',
        'jpg', 'jpeg', 'png', 'webp', 'jfif', 'gif', 'bmp',
    ];

    private const DANGEROUS_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'phar',
        'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'msi',
        'js', 'mjs', 'html', 'htm', 'svg', 'htaccess',
    ];

    private const ALLOWED_DOC_MIMES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip', // docx/xlsx doi khi nhan dien la application/zip
        'application/x-ole-storage',
        'application/octet-stream', // fallback mot so file Office cu
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/bmp',
        'image/x-ms-bmp',
    ];

    /**
     * Trả về đường dẫn tuyệt đối tới thư mục gốc lưu trữ upload (tương thích Linux & Windows).
     * Ưu tiên biến môi trường UPLOAD_STORAGE_DIR (khi gắn Persistent Disk trên Render).
     */
    public static function getStorageBaseDir(): string
    {
        $envDir = getenv('UPLOAD_STORAGE_DIR');
        if ($envDir !== false && trim($envDir) !== '') {
            return rtrim(str_replace('\\', '/', trim($envDir)), '/');
        }
        $projectRoot = dirname(__DIR__, 2);
        return rtrim(str_replace('\\', '/', $projectRoot), '/') . '/public/uploads';
    }

    /**
     * Xử lý upload file chứng từ/hóa đơn an toàn, chuẩn hóa.
     * Trả về:
     *   - null nếu người dùng không chọn file
     *   - ['error' => '...'] nếu có lỗi
     *   - ['file_name' => ..., 'file_path' => 'uploads/documents/...', 'abs_path' => ...] nếu thành công
     */
    public static function uploadDocument(
        string $fieldName,
        string $prefix = 'DOC',
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        string $subDir = 'documents'
    ): ?array {
        if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
            return null;
        }

        $file = $_FILES[$fieldName];
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errCode === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($errCode !== UPLOAD_ERR_OK) {
            error_log(sprintf('[UploadHelper] Upload failed for field "%s" with PHP error code %d', $fieldName, $errCode));
            return ['error' => self::mapUploadErrorMessage($errCode)];
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        $origName = basename((string)($file['name'] ?? ''));
        $fileSize = (int)($file['size'] ?? 0);

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            error_log(sprintf('[UploadHelper] Invalid uploaded temp file for field "%s"', $fieldName));
            return ['error' => 'File tải lên không hợp lệ. Vui lòng thử lại.'];
        }

        if ($fileSize <= 0) {
            return ['error' => 'File chứng từ rỗng, vui lòng chọn file hợp lệ.'];
        }

        if ($fileSize > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 1);
            return ['error' => "Dung lượng file chứng từ vượt quá giới hạn cho phép ({$maxMb} MB)."];
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || in_array($ext, self::DANGEROUS_EXTENSIONS, true) || !in_array($ext, self::ALLOWED_DOC_EXTENSIONS, true)) {
            return ['error' => 'Chỉ chấp nhận file chứng từ định dạng Ảnh, Word, Excel, PDF!'];
        }

        // Kiểm tra MIME type thực tế của nội dung file
        $detectedMime = self::detectMimeType($tmpName);
        if ($detectedMime !== null && !in_array($detectedMime, self::ALLOWED_DOC_MIMES, true)) {
            error_log(sprintf('[UploadHelper] Blocked disallowed MIME "%s" for ext "%s" (field "%s")', $detectedMime, $ext, $fieldName));
            return ['error' => 'Nội dung file chứng từ không đúng định dạng cho phép!'];
        }

        $cleanSubDir = trim(str_replace(['\\', '..'], ['/', ''], $subDir), '/');
        $targetDir = self::getStorageBaseDir() . ($cleanSubDir !== '' ? '/' . $cleanSubDir : '');

        if (!is_dir($targetDir)) {
            if (!@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
                error_log(sprintf('[UploadHelper] Failed to create upload directory: %s', $targetDir));
                return ['error' => 'Không thể lưu file chứng từ lên máy chủ.'];
            }
        }

        if (!is_writable($targetDir)) {
            error_log(sprintf('[UploadHelper] Upload directory is not writable: %s (uid=%s)', $targetDir, function_exists('posix_geteuid') ? posix_geteuid() : 'n/a'));
            return ['error' => 'Không thể lưu file chứng từ lên máy chủ.'];
        }

        $safePrefix = preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?: 'DOC';
        $safeFileName = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = $targetDir . '/' . $safeFileName;

        if (!@move_uploaded_file($tmpName, $targetPath)) {
            error_log(sprintf('[UploadHelper] move_uploaded_file failed from "%s" to "%s"', $tmpName, $targetPath));
            return ['error' => 'Không thể lưu file chứng từ lên máy chủ.'];
        }

        @chmod($targetPath, 0644);

        // Nếu Cloudinary đã cấu hình -> đẩy chứng từ lên Cloudinary để lưu trữ bền vững trên Render
        require_once __DIR__ . '/../services/CloudinaryService.php';
        $cloud = new CloudinaryService();
        if ($cloud->isConfigured()) {
            $cloudRes = $cloud->uploadFile($targetPath, 'shoe_warehouse/documents', 'auto');
            @unlink($targetPath);
            if (($cloudRes['status'] ?? '') !== 'success') {
                return ['error' => 'Không thể lưu file chứng từ lên hệ thống lưu trữ đám mây.'];
            }
            return [
                'file_name'      => $origName,
                'file_path'      => $cloudRes['secure_url'],
                'abs_path'       => '',
                'cloud_public_id'=> $cloudRes['public_id'] ?? '',
                'cloud_res_type' => $cloudRes['resource_type'] ?? 'auto',
            ];
        }

        return [
            'file_name' => $origName,
            'file_path' => 'uploads/' . ($cleanSubDir !== '' ? $cleanSubDir . '/' : '') . $safeFileName,
            'abs_path'  => $targetPath,
        ];
    }

    /**
     * Xóa file mồ côi nếu lưu database thất bại sau khi đã upload file thành công.
     */
    public static function deleteOrphanFile(?array $uploaded): void
    {
        if (!is_array($uploaded)) {
            return;
        }
        if (!empty($uploaded['cloud_public_id'])) {
            require_once __DIR__ . '/../services/CloudinaryService.php';
            $cloud = new CloudinaryService();
            $cloud->deleteByPublicId((string)$uploaded['cloud_public_id'], (string)($uploaded['cloud_res_type'] ?? 'image'));
        }
        if (!empty($uploaded['abs_path'])) {
            $absPath = (string)$uploaded['abs_path'];
            if (is_file($absPath)) {
                @unlink($absPath);
            }
        }
    }

    private static function detectMimeType(string $filePath): ?string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = @finfo_file($finfo, $filePath);
                @finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }
        return null;
    }

    private static function mapUploadErrorMessage(int $errCode): string
    {
        switch ($errCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'File chứng từ vượt quá dung lượng tối đa máy chủ cho phép.';
            case UPLOAD_ERR_PARTIAL:
                return 'File chứng từ mới được tải lên một phần. Vui lòng thử lại.';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                return 'Máy chủ gặp lỗi tạm thời khi nhận file chứng từ. Vui lòng thử lại sau.';
            default:
                return 'Lỗi tải lên file chứng từ.';
        }
    }
}
