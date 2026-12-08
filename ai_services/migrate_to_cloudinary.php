<?php
/**
 * Script Migration ảnh cũ (products, categories, documents) lên Cloudinary.
 * Chạy an toàn nhiều lần: tự động bỏ qua bản ghi đã là URL https://,
 * không xóa file gốc, và lưu file mapping JSON để đối chiếu.
 *
 * Cách chạy:
 *   php ai_services/migrate_to_cloudinary.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script chỉ được phép chạy qua CLI.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/services/CloudinaryService.php';

$cloud = new CloudinaryService();
if (!$cloud->isConfigured()) {
    fwrite(STDERR, "[LOI] Thieu bien moi truong CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET.\n");
    exit(1);
}

$conn = getConnection();
$publicDir = realpath(__DIR__ . '/../public');
$mapping = [];

$targets = [
    [
        'table'         => 'products',
        'id_col'        => 'product_id',
        'col'           => 'product_image',
        'local_prefix'  => $publicDir . '/assets/img_product/',
        'cloud_folder'  => 'shoe_warehouse/products',
        'resource_type' => 'image',
        'skip_values'   => ['default_shoe.png', 'default_shoe.jpg'],
    ],
    [
        'table'         => 'categories',
        'id_col'        => 'category_id',
        'col'           => 'logo',
        'local_prefix'  => $publicDir . '/assets/img_logo/',
        'cloud_folder'  => 'shoe_warehouse/logos',
        'resource_type' => 'image',
        'skip_values'   => ['default_brand.png', 'default_brand.jpg'],
    ],
    [
        'table'         => 'documents',
        'id_col'        => 'document_id',
        'col'           => 'file_path',
        'local_prefix'  => $publicDir . '/',
        'cloud_folder'  => 'shoe_warehouse/documents',
        'resource_type' => 'auto',
        'skip_values'   => [],
    ],
];

foreach ($targets as $cfg) {
    echo "=== Migrating {$cfg['table']}.{$cfg['col']} ===\n";
    $sql = "SELECT {$cfg['id_col']} AS id, {$cfg['col']} AS val FROM {$cfg['table']} WHERE {$cfg['col']} IS NOT NULL AND TRIM({$cfg['col']}) <> ''";
    $res = pg_query($conn, $sql);
    $rows = $res ? (pg_fetch_all($res) ?: []) : [];

    $ok = 0; $skip = 0; $miss = 0; $fail = 0;
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $val = trim((string)$r['val']);

        if (preg_match('#^https?://#i', $val) || in_array($val, $cfg['skip_values'], true)) {
            $skip++;
            continue;
        }

        $localPath = $cfg['local_prefix'] . ltrim(str_replace('\\', '/', $val), '/');
        if (!is_file($localPath)) {
            echo "  [MISS] {$cfg['table']}#{$id}: khong tim thay file {$val}\n";
            $miss++;
            continue;
        }

        $up = $cloud->uploadFile($localPath, $cfg['cloud_folder'], $cfg['resource_type']);
        if (($up['status'] ?? '') !== 'success') {
            echo "  [FAIL] {$cfg['table']}#{$id}: " . ($up['message'] ?? 'Unknown error') . "\n";
            $fail++;
            continue;
        }

        $upd = pg_query_params(
            $conn,
            "UPDATE {$cfg['table']} SET {$cfg['col']} = $1 WHERE {$cfg['id_col']} = $2",
            [$up['secure_url'], $id]
        );
        if ($upd) {
            $ok++;
            $mapping[] = [
                'table'      => $cfg['table'],
                'id'         => $id,
                'old_path'   => $val,
                'secure_url' => $up['secure_url'],
                'public_id'  => $up['public_id'],
            ];
            echo "  [OK] {$cfg['table']}#{$id} -> {$up['secure_url']}\n";
        } else {
            $fail++;
        }
    }
    echo "Tong ket {$cfg['table']}: OK={$ok}, Skip={$skip}, Missing={$miss}, Fail={$fail}\n\n";
}

$mapFile = __DIR__ . '/cloudinary_migration_mapping.json';
file_put_contents($mapFile, json_encode($mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo "Da luu mapping tai: {$mapFile}\n";
