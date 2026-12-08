<?php
// config/database.php
date_default_timezone_set('Asia/Ho_Chi_Minh');

function getConnection() {
    // 1. Ưu tiên biến môi trường DATABASE_URL khi chạy trên Render (Internal Database URL)
    $databaseUrl = getenv('DATABASE_URL');

    if (!empty($databaseUrl)) {
        $parts = parse_url($databaseUrl);
        if ($parts !== false && !empty($parts['host'])) {
            $host = $parts['host'];
            $port = $parts['port'] ?? 5432;
            $dbname = ltrim($parts['path'] ?? '', '/');
            $user = isset($parts['user']) ? rawurldecode($parts['user']) : '';
            $pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

            $conn_string = "host={$host} port={$port} dbname={$dbname} user={$user} password={$pass}";
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $queryParams);
                if (!empty($queryParams['sslmode'])) {
                    $conn_string .= " sslmode=" . $queryParams['sslmode'];
                }
            }
            $connection = @pg_connect($conn_string);
        } else {
            $connection = @pg_connect($databaseUrl);
        }
    } else {
        // 2. Chạy Local bằng XAMPP: sử dụng PostgreSQL localhost
        $conn_string = "host=localhost port=5432 dbname=shoe_warehouse_ai user=admin_shoe_shop password=123456";
        $connection = @pg_connect($conn_string);
    }

    if (!$connection) {
        error_log("PostgreSQL connection failed.");
        die("Kết nối PostgreSQL thất bại!");
    }

    // Đồng bộ múi giờ Việt Nam (UTC+7) cho toàn bộ session PostgreSQL trên Render
    @pg_query($connection, "SET TIME ZONE 'Asia/Ho_Chi_Minh'");

    // 3. Khởi tạo Session nếu chưa có
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // 4. Thiết lập user_id cho PostgreSQL Audit Log (truy vấn tham số an toàn)
    $userId = isset($_SESSION['user_id'])
        ? (string) $_SESSION['user_id']
        : '0';

    pg_query_params(
        $connection,
        "SELECT set_config('audit.user_id', $1, false)",
        [$userId]
    );

    return $connection;
}

function closeConnection($connection) {
    if ($connection) {
        pg_close($connection);
    }
}
