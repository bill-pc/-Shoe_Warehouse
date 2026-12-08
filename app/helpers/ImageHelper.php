<?php
// app/helpers/ImageHelper.php

if (!function_exists('resolveAssetUrl')) {
    /**
     * Tự động phân biệt URL Cloudinary (https://...) và đường dẫn file local cũ.
     */
    function resolveAssetUrl(?string $value, string $localPrefix, string $defaultFile): string
    {
        $val = trim((string)($value ?? ''));
        if ($val === '') {
            return $localPrefix . $defaultFile;
        }
        if (preg_match('#^https?://#i', $val)) {
            return $val;
        }
        $cleanName = basename(str_replace('\\', '/', $val));
        return $localPrefix . rawurlencode($cleanName);
    }
}
