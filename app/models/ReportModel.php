<?php
require_once __DIR__ . '/../../config/database.php';

class ReportModel
{
    private $conn;

    public function __construct()
    {
        $this->conn = getConnection();
    }

    // --- NHÓM 1: KPI TỔNG QUÁT ---
    public function getGeneralStats($start_date = null, $end_date = null)
    {
        $stats = [];
        $sql_stock = "SELECT SUM(stock) as total FROM product_variants WHERE is_deleted = false";
        $res_stock = pg_query($this->conn, $sql_stock);
        $stats['total_stock'] = pg_fetch_assoc($res_stock)['total'] ?? 0;

        $sql_tx = "SELECT 
                    SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) as total_imp,
                    SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) as total_exp
                  FROM transactions";

        if ($start_date && $end_date) {
            $sql_tx .= " WHERE created_at BETWEEN $1 AND $2";
            $res_tx = pg_query_params($this->conn, $sql_tx, [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        } else {
            $sql_tx .= " WHERE date_trunc('month', created_at) = date_trunc('month', CURRENT_DATE)";
            $res_tx = pg_query($this->conn, $sql_tx);
        }
        $row_tx = pg_fetch_assoc($res_tx);
        $stats['period_imports'] = $row_tx['total_imp'] ?? 0;
        $stats['period_exports'] = $row_tx['total_exp'] ?? 0;


        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        $sql_shortage = "SELECT pv.stock, COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                         FROM product_variants pv
                         JOIN products p ON pv.product_id = p.product_id
                         JOIN categories c ON p.category_id = c.category_id
                         LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                         WHERE pv.is_deleted = false AND p.is_deleted = false AND c.is_deleted = false";
        $res_shortage = pg_query($this->conn, $sql_shortage);
        $shortageRows = $res_shortage ? (pg_fetch_all($res_shortage) ?: []) : [];
        $shortageCount = 0;
        foreach ($shortageRows as $r) {
            $m = calculateSmartStockMetrics($r['stock'], $r['total_export_30d']);
            if ($m['is_warning']) {
                $shortageCount++;
            }
        }
        $stats['shortage_count'] = $shortageCount;

        return $stats;
    }

    // --- NHÓM 2: GOM NHÓM & CHI TIẾT THEO NGÀY (CHO BẢNG VÀ MODAL) ---
    public function getActivitySummaryByRange($start, $end)
    {
        // CHỈ GOM THEO NGÀY
        $sql = "SELECT 
                DATE(created_at) as work_date,
                SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) as total_import,
                SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) as total_export,
                COUNT(transaction_id) as total_transactions
            FROM transactions 
            WHERE created_at BETWEEN $1 AND $2
            GROUP BY work_date
            ORDER BY work_date DESC";

        $res = pg_query_params($this->conn, $sql, [$start . ' 00:00:00', $end . ' 23:59:59']);
        return pg_fetch_all($res) ?: [];
    }

    // Hàm lấy chi tiết của TOÀN BỘ ngày đó
    public function getDetailsByDate($date, $productId = null)
    {
        $sql = "SELECT t.created_at, t.transaction_type, t.quantity,
                   p.product_name, c.category_name as brand, pv.size, pv.color, u.full_name as staff
            FROM transactions t
            JOIN product_variants pv ON t.variant_id = pv.variant_id
            JOIN products p ON pv.product_id = p.product_id
            JOIN categories c ON p.category_id = c.category_id
            JOIN users u ON t.user_id = u.user_id
            WHERE DATE(t.created_at) = $1";

        $params = [$date];
        if ($productId) {
            $sql .= " AND pv.product_id = $2";
            $params[] = $productId;
        }

        $sql .= " ORDER BY t.created_at ASC";
        $res = pg_query_params($this->conn, $sql, $params);
        return pg_fetch_all($res) ?: [];
    }

    // --- NHÓM 3: CÁC HÀM PHÂN TÍCH CHUYÊN SÂU (ĐÃ KHÔI PHỤC) ---
    public function getTopSelling($limit = 4)
    {
        $sql = "SELECT p.product_name, SUM(t.quantity) as total_sold
            FROM transactions t
            JOIN product_variants pv ON t.variant_id = pv.variant_id
            JOIN products p ON pv.product_id = p.product_id
            WHERE t.transaction_type = 'EXPORT'
            GROUP BY p.product_id, p.product_name
            ORDER BY total_sold DESC LIMIT $1";

        // LỖI Ở ĐÂY: Sửa pg_query thành pg_query_params để nó nhận tham số $1
        $res = pg_query_params($this->conn, $sql, [(int)$limit]);
        return pg_fetch_all($res) ?: [];
    }

    public function getHeatmapData()
    {
        $sql = "SELECT variant_id, COUNT(*) as activity_count FROM transactions 
                GROUP BY variant_id ORDER BY activity_count DESC";
        return pg_fetch_all(pg_query($this->conn, $sql)) ?: [];
    }

    public function getVariantFlowDetail($start_date = null, $end_date = null)
    {
        $whereDate = '';
        $params = [];
        if ($start_date && $end_date) {
            $whereDate = "WHERE t.created_at BETWEEN $1 AND $2";
            $params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];
        }

        $sql = "WITH TopProducts AS (
                    SELECT p.product_id, SUM(t.quantity) as total_vol
                    FROM transactions t
                    JOIN product_variants pv ON t.variant_id = pv.variant_id
                    JOIN products p ON pv.product_id = p.product_id
                    {$whereDate}
                    GROUP BY p.product_id ORDER BY total_vol DESC LIMIT 5
                )
                SELECT p.product_name, pv.size, pv.color, tp.total_vol,
                       SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END) as imp,
                       SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END) as exp
                FROM transactions t 
                JOIN product_variants pv ON t.variant_id = pv.variant_id
                JOIN products p ON pv.product_id = p.product_id
                JOIN TopProducts tp ON p.product_id = tp.product_id
                {$whereDate}
                GROUP BY p.product_name, pv.size, pv.color, tp.total_vol
                ORDER BY tp.total_vol DESC, (SUM(t.quantity)) DESC";

        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    // --- NHÓM 4: PHỤC VỤ BIỂU ĐỒ ---
    public function getTop5BusiestDays($start_date = null, $end_date = null)
    {
        $sql = "SELECT 
                DATE(created_at) as work_date, 
                SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) as total_import,
                SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) as total_export,
                SUM(quantity) as total_vol
            FROM transactions";

        $params = [];
        if ($start_date && $end_date) {
            $sql .= " WHERE created_at BETWEEN $1 AND $2";
            $params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];
        }

        $sql .= " GROUP BY work_date 
                  ORDER BY total_vol DESC 
                  LIMIT 5";

        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getTop5ProductFlow($start_date = null, $end_date = null)
    {
        $sql = "SELECT p.product_name, 
                SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END) as total_import,
                SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END) as total_export
                FROM transactions t 
                JOIN product_variants pv ON t.variant_id = pv.variant_id
                JOIN products p ON pv.product_id = p.product_id";

        $params = [];
        if ($start_date && $end_date) {
            $sql .= " WHERE t.created_at BETWEEN $1 AND $2";
            $params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];
        }

        $sql .= " GROUP BY p.product_name ORDER BY (SUM(t.quantity)) DESC LIMIT 5";

        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getMonthlyTrend()
    {
        $sql = "SELECT to_char(created_at, 'Mon') as month_name, 
                SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) as imp, 
                SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) as exp 
                FROM transactions 
                WHERE created_at > CURRENT_DATE - INTERVAL '6 months' 
                GROUP BY month_name, date_trunc('month', created_at) 
                ORDER BY date_trunc('month', created_at) ASC";
        return pg_fetch_all(pg_query($this->conn, $sql)) ?: [];
    }

    public function getBrandDistribution()
    {
        $sql = "SELECT c.category_name as brand, SUM(pv.stock) as total_stock 
                FROM product_variants pv 
                JOIN products p ON pv.product_id = p.product_id 
                JOIN categories c ON p.category_id = c.category_id 
                WHERE pv.is_deleted = false GROUP BY c.category_name";
        return pg_fetch_all(pg_query($this->conn, $sql)) ?: [];
    }

    public function getDetailedInventory()
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        $sql = "SELECT pv.variant_id, COALESCE(pv.sku, 'N/A') as sku, p.product_id, p.product_name, p.product_image,
                       pv.size, pv.color, pv.stock, c.category_name,
                       COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                FROM product_variants pv
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE pv.is_deleted = false AND p.is_deleted = false AND c.is_deleted = false
                ORDER BY p.product_name ASC, pv.color ASC, pv.size ASC";
        $rows = pg_fetch_all(pg_query($this->conn, $sql)) ?: [];

        foreach ($rows as &$row) {
            $metrics = calculateSmartStockMetrics($row['stock'], $row['total_export_30d']);
            $row = array_merge($row, $metrics);
        }
        unset($row);

        return $rows;
    }

    public function getStaffPerformance($start_date = null, $end_date = null)
    {
        $sql = "SELECT u.full_name, COUNT(t.transaction_id) as total_tx 
                FROM transactions t JOIN users u ON t.user_id = u.user_id";

        $params = [];
        if ($start_date && $end_date) {
            $sql .= " WHERE t.created_at BETWEEN $1 AND $2";
            $params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];
        }

        $sql .= " GROUP BY u.full_name ORDER BY total_tx DESC LIMIT 3";

        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    // --- CÁC HÀM PHỤC VỤ XUẤT BÁO CÁO EXCEL ---

    /**
     * Sheet 1: Danh sách các hãng kèm thống kê SKU sắp hết, tồn kho cao, hết hàng
     */
    public function getExcelBrandSummary()
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        $sql = "SELECT
                    c.category_id,
                    c.category_name AS brand,
                    p.product_id,
                    pv.variant_id,
                    COALESCE(pv.stock, 0) AS stock,
                    COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                FROM categories c
                LEFT JOIN products p ON c.category_id = p.category_id AND p.is_deleted = false
                LEFT JOIN product_variants pv ON p.product_id = pv.product_id AND pv.is_deleted = false
                LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE c.is_deleted = false
                ORDER BY c.category_name ASC";

        $res = pg_query($this->conn, $sql);
        $rows = $res ? (pg_fetch_all($res) ?: []) : [];

        $brands = [];
        foreach ($rows as $row) {
            $bName = $row['brand'];
            if (!isset($brands[$bName])) {
                $brands[$bName] = [
                    'brand'          => $bName,
                    'product_ids'    => [],
                    'total_quantity' => 0,
                    'low_stock_cnt'  => 0,
                    'high_stock_cnt' => 0,
                    'out_stock_cnt'  => 0,
                ];
            }
            if (!empty($row['product_id'])) {
                $brands[$bName]['product_ids'][$row['product_id']] = true;
            }
            if (!empty($row['variant_id'])) {
                $stock = (int)$row['stock'];
                $brands[$bName]['total_quantity'] += $stock;
                $m = calculateSmartStockMetrics($stock, (int)$row['total_export_30d']);
                if ($m['status_code'] === 'OUT_OF_STOCK') {
                    $brands[$bName]['out_stock_cnt']++;
                } elseif ($m['status_code'] === 'LOW_STOCK') {
                    $brands[$bName]['low_stock_cnt']++;
                } elseif ($m['status_code'] === 'HIGH_STOCK') {
                    $brands[$bName]['high_stock_cnt']++;
                }
            }
        }

        $result = [];
        foreach ($brands as $b) {
            $result[] = [
                'brand'          => $b['brand'],
                'total_products' => count($b['product_ids']),
                'total_quantity' => $b['total_quantity'],
                'low_stock_cnt'  => $b['low_stock_cnt'],
                'high_stock_cnt' => $b['high_stock_cnt'],
                'out_stock_cnt'  => $b['out_stock_cnt'],
            ];
        }
        return $result;
    }

    /**
     * Sheet 2: Tồn kho theo hãng (đầy đủ 12 cột: tồn tháng trước, nhập/xuất trong tháng, tồn hiện tại, số ngày tồn, vị trí, trạng thái)
     */
    public function getExcelInventory($startDate = null, $endDate = null)
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        $start = $startDate ? ($startDate . ' 00:00:00') : date('Y-m-01 00:00:00');
        $end = $endDate ? ($endDate . ' 23:59:59') : date('Y-m-d 23:59:59');

        $sql = "SELECT
                    pv.variant_id,
                    COALESCE(pv.sku, 'N/A') AS sku,
                    c.category_name AS brand,
                    p.product_name,
                    pv.color,
                    pv.size,
                    pv.stock AS total_quantity,
                    COALESCE(exp30.total_export_30d, 0) AS total_export_30d,
                    COALESCE(m_tx.month_import, 0) AS month_import,
                    COALESCE(m_tx.month_export, 0) AS month_export,
                    first_imp.first_import_at
                FROM product_variants pv
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                LEFT JOIN (
                    SELECT
                        variant_id,
                        SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) AS month_import,
                        SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) AS month_export
                    FROM transactions
                    WHERE created_at BETWEEN $1 AND $2
                    GROUP BY variant_id
                ) m_tx ON pv.variant_id = m_tx.variant_id
                LEFT JOIN (
                    SELECT variant_id, MIN(created_at) AS first_import_at
                    FROM transactions
                    WHERE transaction_type = 'IMPORT'
                    GROUP BY variant_id
                ) first_imp ON pv.variant_id = first_imp.variant_id
                WHERE pv.is_deleted = false AND p.is_deleted = false AND c.is_deleted = false
                ORDER BY c.category_name ASC, p.product_name ASC, pv.color ASC, pv.size ASC";

        $res = pg_query_params($this->conn, $sql, [$start, $end]);
        $rows = $res ? (pg_fetch_all($res) ?: []) : [];

        // Quét vị trí lưu trữ & ngày nhập sớm nhất trên kệ từ shelves.layout
        $locsByVariant = [];
        $earliestShelfDateByVariant = [];
        $resShelves = pg_query($this->conn, "SELECT shelf_name, layout FROM shelves WHERE is_deleted = true");
        if ($resShelves) {
            while ($sRow = pg_fetch_assoc($resShelves)) {
                $sName = $sRow['shelf_name'];
                $layout = json_decode($sRow['layout'], true);
                if (!is_array($layout)) continue;
                foreach ($layout as $tier => $slots) {
                    if (!is_array($slots)) continue;
                    foreach ($slots as $slotKey => $slotItems) {
                        if (!is_array($slotItems)) continue;
                        foreach ($slotItems as $sItem) {
                            $vid = is_array($sItem) ? (int)($sItem['variant_id'] ?? 0) : (int)$sItem;
                            if ($vid <= 0) continue;
                            $locLabel = "Kệ {$sName}_{$tier}-{$slotKey}";
                            $locsByVariant[$vid][$locLabel] = ($locsByVariant[$vid][$locLabel] ?? 0) + 1;

                            if (is_array($sItem) && !empty($sItem['created_at'])) {
                                $dt = $sItem['created_at'];
                                if (!isset($earliestShelfDateByVariant[$vid]) || $dt < $earliestShelfDateByVariant[$vid]) {
                                    $earliestShelfDateByVariant[$vid] = $dt;
                                }
                            }
                        }
                    }
                }
            }
        }

        $nowTs = time();
        foreach ($rows as &$row) {
            $vid = (int)$row['variant_id'];
            $curStock = (int)$row['total_quantity'];
            $mImp = (int)$row['month_import'];
            $mExp = (int)$row['month_export'];

            // Tồn tháng trước = Tồn hiện tại - Nhập trong tháng + Xuất trong tháng
            $row['prev_month_stock'] = max(0, $curStock - $mImp + $mExp);

            // Số ngày tồn kho = ngày hiện tại - ngày đầu tiên biến thể được lưu vào kho (lấy ngày nhỏ nhất giữa lịch sử nhập và trên kệ)
            $candidates = [];
            if (!empty($row['first_import_at'])) $candidates[] = $row['first_import_at'];
            if (!empty($earliestShelfDateByVariant[$vid])) $candidates[] = $earliestShelfDateByVariant[$vid];
            $importDateStr = !empty($candidates) ? min($candidates) : null;

            if ($curStock > 0 && !empty($importDateStr)) {
                $ts = strtotime($importDateStr);
                $row['days_in_stock'] = $ts ? max(0, (int)floor(($nowTs - $ts) / 86400)) : 0;
            } else {
                $row['days_in_stock'] = 0;
            }

            // Vị trí lưu trữ
            if (!empty($locsByVariant[$vid])) {
                $parts = [];
                foreach ($locsByVariant[$vid] as $locLbl => $cnt) {
                    $parts[] = "{$locLbl} ({$cnt})";
                }
                $row['storage_locations'] = implode(', ', $parts);
            } else {
                $row['storage_locations'] = $curStock > 0 ? 'Chưa xếp kệ' : '-';
            }

            $metrics = calculateSmartStockMetrics($curStock, (int)$row['total_export_30d']);
            $row['stock_after_export'] = $metrics['stock_after_export'];
            $row['min_stock'] = $metrics['min_stock'];
            $row['normal_stock'] = $metrics['normal_stock'];
            $row['target_stock'] = $metrics['target_stock'];
            $row['suggested_import'] = $metrics['suggested_import'];
            $row['status_code'] = $metrics['status_code'];
            $row['status_label'] = $metrics['status_label'];
        }
        unset($row);

        return $rows;
    }

    /**
     * Sheet 3 & 4: Thông tin nhập kho / xuất kho chi tiết kèm tồn trước & tồn sau mỗi giao dịch
     */
    public function getExcelTransactionReport($type, $startDate = null, $endDate = null)
    {
        $tType = strtoupper($type);
        $params = [$tType];
        $dateFilter = '';
        if ($startDate && $endDate) {
            $dateFilter = " AND tx.created_at BETWEEN $2 AND $3";
            $params[] = $startDate . ' 00:00:00';
            $params[] = $endDate . ' 23:59:59';
        }

        // Tính chính xác tồn trước & tồn sau tại thời điểm giao dịch bằng Window Function ngược từ pv.stock hiện tại
        $sql = "WITH tx_running AS (
                    SELECT
                        t.transaction_id,
                        t.variant_id,
                        t.transaction_type,
                        t.quantity,
                        t.user_id,
                        t.reference_id,
                        t.created_at,
                        pv.stock AS current_stock,
                        COALESCE(
                            SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE -t.quantity END)
                            OVER (
                                PARTITION BY t.variant_id
                                ORDER BY t.created_at DESC, t.transaction_id DESC
                                ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                            ),
                            0
                        ) AS net_after
                    FROM transactions t
                    JOIN product_variants pv ON t.variant_id = pv.variant_id
                )
                SELECT
                    COALESCE(tk.ticket_code, tx.reference_id, 'N/A') AS ticket_code,
                    COALESCE(tk.batch_code, 'N/A') AS batch_code,
                    tx.created_at AS tx_date,
                    COALESCE(pv.sku, 'N/A') AS sku,
                    c.category_name AS brand,
                    p.product_name,
                    pv.color,
                    pv.size,
                    tx.quantity AS total_quantity,
                    GREATEST(0, tx.current_stock - tx.net_after) AS stock_after,
                    GREATEST(0,
                        CASE
                            WHEN tx.transaction_type = 'IMPORT' THEN (tx.current_stock - tx.net_after) - tx.quantity
                            ELSE (tx.current_stock - tx.net_after) + tx.quantity
                        END
                    ) AS stock_before,
                    COALESCE(u.full_name, 'N/A') AS staff_name,
                    COALESCE(tk.status, 'Đã hoàn thành') AS ticket_status
                FROM tx_running tx
                JOIN product_variants pv ON tx.variant_id = pv.variant_id
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN users u ON tx.user_id = u.user_id
                LEFT JOIN tickets tk ON tx.reference_id = tk.ticket_code
                WHERE tx.transaction_type = $1 {$dateFilter}
                ORDER BY tx.created_at DESC, tx.transaction_id DESC";

        $res = pg_query_params($this->conn, $sql, $params);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Sheet 5: Thống kê sức chứa kho (Tổng số kệ, tổng ô, ô đang dùng, ô trống, tỷ lệ sử dụng sức chứa)
     */
    public function getExcelWarehouseCapacity()
    {
        $sql = "SELECT shelf_id, max_capacity_per_slot, layout
                FROM shelves
                WHERE is_deleted = true AND status = true";
        $res = pg_query($this->conn, $sql);
        $shelves = $res ? (pg_fetch_all($res) ?: []) : [];

        $totalShelves = count($shelves);
        $totalSlots = 0;
        $usedSlots = 0;
        $totalCapacity = 0;
        $totalUsedQty = 0;

        foreach ($shelves as $s) {
            $maxCap = max(1, (int)$s['max_capacity_per_slot']);
            $layout = json_decode($s['layout'], true);
            if (!is_array($layout)) continue;
            foreach ($layout as $slots) {
                if (!is_array($slots)) continue;
                foreach ($slots as $items) {
                    $totalSlots++;
                    $totalCapacity += $maxCap;
                    $cnt = is_array($items) ? count($items) : 0;
                    if ($cnt > 0) {
                        $usedSlots++;
                        $totalUsedQty += $cnt;
                    }
                }
            }
        }

        $emptySlots = max(0, $totalSlots - $usedSlots);
        $usageRate = $totalCapacity > 0 ? round(($totalUsedQty / $totalCapacity) * 100, 2) : 0;

        return [
            'total_shelves'  => $totalShelves,
            'total_slots'    => $totalSlots,
            'total_capacity' => $totalCapacity,
            'used_slots'     => $usedSlots,
            'empty_slots'    => $emptySlots,
            'usage_rate_pct' => $usageRate,
        ];
    }

    /**
     * Sheet Biểu đồ: So sánh lượt xuất nhập giữa các sản phẩm theo Tuần này vs Tuần trước hoặc Tháng này vs Tháng trước
     */
    public function getExcelPeriodComparison($period = 'week')
    {
        if ($period === 'month') {
            $curCond = "date_trunc('month', t.created_at) = date_trunc('month', CURRENT_DATE)";
            $prevCond = "date_trunc('month', t.created_at) = date_trunc('month', CURRENT_DATE - INTERVAL '1 month')";
            $rangeCond = "t.created_at >= date_trunc('month', CURRENT_DATE - INTERVAL '1 month')";
        } else {
            $curCond = "date_trunc('week', t.created_at) = date_trunc('week', CURRENT_DATE)";
            $prevCond = "date_trunc('week', t.created_at) = date_trunc('week', CURRENT_DATE - INTERVAL '7 days')";
            $rangeCond = "t.created_at >= date_trunc('week', CURRENT_DATE - INTERVAL '7 days')";
        }

        $sql = "SELECT
                    p.product_name,
                    pv.color,
                    pv.size,
                    COALESCE(SUM(CASE WHEN {$curCond} AND t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS current_import,
                    COALESCE(SUM(CASE WHEN {$curCond} AND t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS current_export,
                    COALESCE(SUM(CASE WHEN {$prevCond} AND t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS prev_import,
                    COALESCE(SUM(CASE WHEN {$prevCond} AND t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS prev_export
                FROM transactions t
                JOIN product_variants pv ON t.variant_id = pv.variant_id
                JOIN products p ON pv.product_id = p.product_id
                WHERE {$rangeCond} AND p.is_deleted = false AND pv.is_deleted = false
                GROUP BY pv.variant_id, p.product_name, pv.color, pv.size
                HAVING SUM(t.quantity) > 0
                ORDER BY SUM(t.quantity) DESC
                LIMIT 10";

        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Sheet Danh sách nhân viên: Kèm số phiếu nhập/xuất đã thực hiện và tổng số lượng nhập/xuất
     */
    public function getExcelEmployees()
    {
        $sql = "SELECT
                    u.user_id,
                    u.full_name,
                    u.role,
                    u.phone_number,
                    u.address,
                    u.status,
                    u.created_at,
                    COALESCE(tk_stats.import_tickets, 0) AS import_tickets,
                    COALESCE(tk_stats.export_tickets, 0) AS export_tickets,
                    COALESCE(tx_stats.total_import_qty, 0) AS total_import_qty,
                    COALESCE(tx_stats.total_export_qty, 0) AS total_export_qty
                FROM users u
                LEFT JOIN (
                    SELECT
                        staff_id,
                        COUNT(*) FILTER (WHERE ticket_type = 'IMPORT' AND status IN ('Đã hoàn thành', 'Có sai lệch')) AS import_tickets,
                        COUNT(*) FILTER (WHERE ticket_type = 'EXPORT' AND status IN ('Đã hoàn thành', 'Có sai lệch')) AS export_tickets
                    FROM tickets
                    WHERE is_deleted = false
                    GROUP BY staff_id
                ) tk_stats ON u.user_id = tk_stats.staff_id
                LEFT JOIN (
                    SELECT
                        user_id,
                        SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END) AS total_import_qty,
                        SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END) AS total_export_qty
                    FROM transactions
                    GROUP BY user_id
                ) tx_stats ON u.user_id = tx_stats.user_id
                WHERE u.is_deleted = false
                ORDER BY u.user_id ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }



    // --- CẤP 1: Lấy tổng hợp theo Brand ---
    public function getBrandDetail($type)
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $minRatio = (float)getSmartStockConfig()['min_stock_ratio'];
        $exportSubquery = getExport30DaysSqlSubquery();

        if ($type === 'stock') {
            $sql = "SELECT c.category_id, c.category_name as brand, SUM(pv.stock) as total 
                FROM categories c 
                JOIN products p ON c.category_id = p.category_id 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                WHERE pv.is_deleted = false AND pv.status = true 
                  AND p.is_deleted = false AND p.status = true
                  AND c.is_deleted = false AND c.status = true
                GROUP BY c.category_id, c.category_name";
        } elseif ($type === 'shortage') {
            $sql = "SELECT c.category_id, c.category_name as brand, COUNT(pv.variant_id) as total 
                FROM categories c 
                JOIN products p ON c.category_id = p.category_id 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE exp30.total_export_30d > 0
                  AND pv.stock < CEIL(exp30.total_export_30d * {$minRatio})
                  AND pv.is_deleted = false AND pv.status = true
                  AND p.is_deleted = false AND p.status = true
                  AND c.is_deleted = false AND c.status = true
                GROUP BY c.category_id, c.category_name";
        } else {
            $tType = strtoupper($type); // IMPORT hoặc EXPORT
            $sql = "SELECT c.category_id, c.category_name as brand, SUM(t.quantity) as total 
                FROM categories c 
                JOIN products p ON c.category_id = p.category_id 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                JOIN transactions t ON pv.variant_id = t.variant_id 
                WHERE t.transaction_type = '$tType' 
                  AND date_trunc('month', t.created_at) = date_trunc('month', CURRENT_DATE)
                  AND pv.is_deleted = false AND p.is_deleted = false AND c.is_deleted = false
                GROUP BY c.category_id, c.category_name";
        }
        $res = pg_query($this->conn, $sql);
        return pg_fetch_all($res) ?: [];
    }

    // --- CẤP 2: Lấy danh sách sản phẩm theo từng Brand ---
    public function getProductsByBrand($brandId, $type)
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $minRatio = (float)getSmartStockConfig()['min_stock_ratio'];
        $exportSubquery = getExport30DaysSqlSubquery();

        if ($type === 'stock') {
            $sql = "SELECT p.product_id, p.product_name, SUM(pv.stock) as total 
                FROM products p 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                WHERE p.category_id = $1 AND pv.is_deleted = false AND pv.status = true
                  AND p.is_deleted = false AND p.status = true
                GROUP BY p.product_id, p.product_name";
        } elseif ($type === 'shortage') {
            $sql = "SELECT p.product_id, p.product_name, COUNT(pv.variant_id) as total 
                FROM products p 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE p.category_id = $1
                  AND exp30.total_export_30d > 0
                  AND pv.stock < CEIL(exp30.total_export_30d * {$minRatio})
                  AND pv.is_deleted = false AND pv.status = true
                  AND p.is_deleted = false AND p.status = true
                GROUP BY p.product_id, p.product_name";
        } else {
            $tType = strtoupper($type);
            $sql = "SELECT p.product_id, p.product_name, SUM(t.quantity) as total 
                FROM products p 
                JOIN product_variants pv ON p.product_id = pv.product_id 
                JOIN transactions t ON pv.variant_id = t.variant_id 
                WHERE p.category_id = $1 AND t.transaction_type = '$tType' 
                  AND date_trunc('month', t.created_at) = date_trunc('month', CURRENT_DATE)
                  AND pv.is_deleted = false AND p.is_deleted = false
                GROUP BY p.product_id, p.product_name";
        }
        $res = pg_query_params($this->conn, $sql, [$brandId]);
        return pg_fetch_all($res) ?: [];
    }

    // --- CẤP 3: Lấy chi tiết biến thể (Size/Color) của một sản phẩm ---
    public function getVariantsByProduct($productId, $type)
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $minRatio = (float)getSmartStockConfig()['min_stock_ratio'];
        $exportSubquery = getExport30DaysSqlSubquery();

        if ($type === 'stock') {
            $sql = "SELECT size, color, stock as total 
                FROM product_variants 
                WHERE product_id = $1 AND is_deleted = false AND status = true";
        } elseif ($type === 'shortage') {
            $sql = "SELECT pv.size, pv.color, pv.stock as total 
                FROM product_variants pv
                JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE pv.product_id = $1
                  AND exp30.total_export_30d > 0
                  AND pv.stock < CEIL(exp30.total_export_30d * {$minRatio})
                  AND pv.is_deleted = false AND pv.status = true";
        } else {
            $tType = strtoupper($type);
            $sql = "SELECT pv.size, pv.color, SUM(t.quantity) as total 
                FROM product_variants pv 
                JOIN transactions t ON pv.variant_id = t.variant_id 
                WHERE pv.product_id = $1 AND t.transaction_type = '$tType' 
                  AND date_trunc('month', t.created_at) = date_trunc('month', CURRENT_DATE)
                  AND pv.is_deleted = false
                GROUP BY pv.size, pv.color";
        }
        $res = pg_query_params($this->conn, $sql, [$productId]);
        return pg_fetch_all($res) ?: [];
    }

    /**
     * BỔ SUNG CHO DASHBOARD: Lấy thống kê số lượng nhập, xuất và tổng giao dịch ngày hôm nay
     */
    public function getTodayStats()
    {
        $sql = "SELECT 
                    COALESCE(SUM(CASE WHEN transaction_type = 'IMPORT' THEN quantity ELSE 0 END), 0) as total_import,
                    COALESCE(SUM(CASE WHEN transaction_type = 'EXPORT' THEN quantity ELSE 0 END), 0) as total_export,
                    COUNT(transaction_id) as total_transactions
                FROM transactions 
                WHERE DATE(created_at) = CURRENT_DATE";
        $res = pg_query($this->conn, $sql);
        return pg_fetch_assoc($res) ?: ['total_import' => 0, 'total_export' => 0, 'total_transactions' => 0];
    }

    /**
     * THỐNG KÊ TÀI CHÍNH KHO: Giá trị tồn kho, giá trị nhập/xuất trong giai đoạn, biên bản nhập đủ/lệch
     */
    public function getFinancialStats(string $startDate, string $endDate): array
    {
        $rStock = pg_query($this->conn, "SELECT COALESCE(SUM(stock * COALESCE(import_price, 0)), 0) AS val FROM product_variants WHERE is_deleted = false");
        $stockValue = $rStock ? (float)pg_fetch_result($rStock, 0, 'val') : 0;

        $rTx = pg_query_params(
            $this->conn,
            "SELECT
                COALESCE(SUM(CASE WHEN tr.transaction_type = 'IMPORT' THEN tr.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS import_val,
                COALESCE(SUM(CASE WHEN tr.transaction_type = 'EXPORT' THEN tr.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS export_val
             FROM transactions tr
             JOIN product_variants pv ON tr.variant_id = pv.variant_id
             WHERE DATE(tr.created_at) BETWEEN $1 AND $2",
            [$startDate, $endDate]
        );
        $txRow = $rTx ? pg_fetch_assoc($rTx) : ['import_val' => 0, 'export_val' => 0];

        $rRec = pg_query_params(
            $this->conn,
            "SELECT
                COUNT(DISTINCT wr.record_id) AS total_records,
                COUNT(DISTINCT CASE WHEN EXISTS (
                    SELECT 1 FROM warehouse_record_details d WHERE d.record_id = wr.record_id AND d.actual_qty <> d.expected_qty
                ) THEN wr.record_id END) AS diff_records
             FROM warehouse_records wr
             WHERE wr.record_type = 'IMPORT' AND DATE(wr.confirmed_at) BETWEEN $1 AND $2",
            [$startDate, $endDate]
        );
        $recRow = $rRec ? pg_fetch_assoc($rRec) : ['total_records' => 0, 'diff_records' => 0];

        return [
            'total_stock_value'   => $stockValue,
            'period_import_value' => (float)($txRow['import_val'] ?? 0),
            'period_export_value' => (float)($txRow['export_val'] ?? 0),
            'total_records'       => (int)($recRow['total_records'] ?? 0),
            'diff_records'        => (int)($recRow['diff_records'] ?? 0),
        ];
    }

    /**
     * THỐNG KÊ GIÁ TRỊ NHẬP HÀNG THEO NHÀ CUNG CẤP (dựa trên Biên bản nhập kho thực tế)
     */
    public function getSupplierImportStats(string $startDate, string $endDate): array
    {
        $sql = "SELECT
                    COALESCE(NULLIF(t.supplier_name, ''), 'Chưa rõ NCC') AS supplier_name,
                    COUNT(DISTINCT wr.record_id) AS record_count,
                    COALESCE(SUM(wrd.expected_qty), 0) AS total_expected,
                    COALESCE(SUM(wrd.actual_qty), 0) AS total_actual,
                    COALESCE(SUM(wrd.actual_qty * COALESCE(pv.import_price, 0)), 0) AS total_value
                FROM warehouse_records wr
                JOIN tickets t ON wr.ticket_id = t.ticket_id
                JOIN warehouse_record_details wrd ON wr.record_id = wrd.record_id
                JOIN product_variants pv ON wrd.variant_id = pv.variant_id
                WHERE wr.record_type = 'IMPORT'
                  AND t.is_deleted = false
                  AND DATE(wr.confirmed_at) BETWEEN $1 AND $2
                GROUP BY COALESCE(NULLIF(t.supplier_name, ''), 'Chưa rõ NCC')
                ORDER BY total_value DESC";
        $res = pg_query_params($this->conn, $sql, [$startDate, $endDate]);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * THỐNG KÊ KỆ HÀNG: Số kệ, sức chứa tổng kho, sức chứa & mức sử dụng từng kệ
     */
    public function getShelfCapacityStats(): array
    {
        $sql = "SELECT shelf_id, shelf_name, total_tiers, slots_per_tier, max_capacity_per_slot, layout, status
                FROM shelves
                WHERE is_deleted = true
                ORDER BY shelf_name ASC";
        $res = pg_query($this->conn, $sql);
        $rows = $res ? (pg_fetch_all($res) ?: []) : [];

        $totalShelves = count($rows);
        $activeShelves = 0;
        $totalCapacity = 0;
        $totalUsed = 0;
        $shelves = [];

        foreach ($rows as $row) {
            $tiers = (int)($row['total_tiers'] ?? 0);
            $slots = (int)($row['slots_per_tier'] ?? 0);
            $maxPerSlot = (int)($row['max_capacity_per_slot'] ?? 0);
            $capacity = $tiers * $slots * $maxPerSlot;
            $isActive = ($row['status'] === 't' || $row['status'] === true || $row['status'] === '1' || $row['status'] === 1);

            $used = 0;
            $layout = json_decode((string)($row['layout'] ?? ''), true);
            if (is_array($layout)) {
                foreach ($layout as $tierSlots) {
                    if (!is_array($tierSlots)) continue;
                    foreach ($tierSlots as $items) {
                        if (is_array($items)) {
                            $used += count($items);
                        }
                    }
                }
            }

            if ($isActive) {
                $activeShelves++;
            }
            $totalCapacity += $capacity;
            $totalUsed += $used;

            $available = max(0, $capacity - $used);
            $rate = $capacity > 0 ? round(($used / $capacity) * 100, 1) : 0.0;

            $shelves[] = [
                'shelf_id'              => (int)$row['shelf_id'],
                'shelf_name'            => $row['shelf_name'],
                'total_tiers'           => $tiers,
                'slots_per_tier'        => $slots,
                'max_capacity_per_slot' => $maxPerSlot,
                'capacity'              => $capacity,
                'used'                  => $used,
                'available'             => $available,
                'occupancy_rate'        => $rate,
                'status'                => $isActive,
            ];
        }

        $totalAvailable = max(0, $totalCapacity - $totalUsed);
        $overallRate = $totalCapacity > 0 ? round(($totalUsed / $totalCapacity) * 100, 1) : 0.0;

        return [
            'total_shelves'   => $totalShelves,
            'active_shelves'  => $activeShelves,
            'total_capacity'  => $totalCapacity,
            'total_used'      => $totalUsed,
            'total_available' => $totalAvailable,
            'occupancy_rate'  => $overallRate,
            'shelves'         => $shelves,
        ];
    }

    /**
     * THỐNG KÊ SỐ NHÀ CUNG CẤP HIỆN TẠI & XẾP HẠNG GIÁ TRỊ NHẬP / XUẤT TỪ LỚN ĐẾN BÉ
     * Theo 4 cấp: Nhà cung cấp, Hãng (Danh mục), Sản phẩm, Biến thể
     */
    public function getValueRankingStats(string $startDate, string $endDate): array
    {
        $fromTs = $startDate . ' 00:00:00';
        $toTs   = $endDate . ' 23:59:59';

        // 1. Tổng số nhà cung cấp hiện tại
        $resSupCnt = pg_query(
            $this->conn,
            "SELECT COUNT(*) AS total_suppliers,
                    COUNT(*) FILTER (WHERE status = true) AS active_suppliers
             FROM suppliers
             WHERE is_deleted = false"
        );
        $supCntRow = $resSupCnt ? (pg_fetch_assoc($resSupCnt) ?: []) : [];

        // 2. Xếp hạng theo Nhà cung cấp (dựa trên transactions + liên kết supplier qua category/supplier)
        $sqlSup = "SELECT
                       COALESCE(NULLIF(s.supplier_name, ''), 'Chưa gắn NCC') AS name,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS import_qty,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS import_value,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS export_qty,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS export_value,
                       COALESCE(SUM(t.quantity * COALESCE(pv.import_price, 0)), 0) AS total_value
                   FROM transactions t
                   JOIN product_variants pv ON t.variant_id = pv.variant_id
                   JOIN products p ON pv.product_id = p.product_id
                   JOIN categories c ON p.category_id = c.category_id
                   LEFT JOIN suppliers s ON c.supplier_id = s.supplier_id
                   WHERE t.created_at BETWEEN $1 AND $2
                   GROUP BY COALESCE(NULLIF(s.supplier_name, ''), 'Chưa gắn NCC')
                   ORDER BY total_value DESC, import_value DESC";
        $resSup = pg_query_params($this->conn, $sqlSup, [$fromTs, $toTs]);

        // 3. Xếp hạng theo Hãng (Danh mục)
        $sqlBrand = "SELECT
                         c.category_name AS name,
                         COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS import_qty,
                         COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS import_value,
                         COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS export_qty,
                         COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS export_value,
                         COALESCE(SUM(t.quantity * COALESCE(pv.import_price, 0)), 0) AS total_value
                     FROM transactions t
                     JOIN product_variants pv ON t.variant_id = pv.variant_id
                     JOIN products p ON pv.product_id = p.product_id
                     JOIN categories c ON p.category_id = c.category_id
                     WHERE t.created_at BETWEEN $1 AND $2
                     GROUP BY c.category_id, c.category_name
                     ORDER BY total_value DESC, import_value DESC";
        $resBrand = pg_query_params($this->conn, $sqlBrand, [$fromTs, $toTs]);

        // 4. Xếp hạng theo Sản phẩm
        $sqlProd = "SELECT
                        p.product_name AS name,
                        c.category_name AS brand,
                        COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS import_qty,
                        COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS import_value,
                        COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS export_qty,
                        COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS export_value,
                        COALESCE(SUM(t.quantity * COALESCE(pv.import_price, 0)), 0) AS total_value
                    FROM transactions t
                    JOIN product_variants pv ON t.variant_id = pv.variant_id
                    JOIN products p ON pv.product_id = p.product_id
                    JOIN categories c ON p.category_id = c.category_id
                    WHERE t.created_at BETWEEN $1 AND $2
                    GROUP BY p.product_id, p.product_name, c.category_name
                    ORDER BY total_value DESC, import_value DESC";
        $resProd = pg_query_params($this->conn, $sqlProd, [$fromTs, $toTs]);

        // 5. Xếp hạng theo Biến thể
        $sqlVar = "SELECT
                       COALESCE(pv.sku, 'N/A') AS sku,
                       c.category_name AS brand,
                       p.product_name AS product_name,
                       pv.color,
                       pv.size,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity ELSE 0 END), 0) AS import_qty,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'IMPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS import_value,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity ELSE 0 END), 0) AS export_qty,
                       COALESCE(SUM(CASE WHEN t.transaction_type = 'EXPORT' THEN t.quantity * COALESCE(pv.import_price, 0) ELSE 0 END), 0) AS export_value,
                       COALESCE(SUM(t.quantity * COALESCE(pv.import_price, 0)), 0) AS total_value
                   FROM transactions t
                   JOIN product_variants pv ON t.variant_id = pv.variant_id
                   JOIN products p ON pv.product_id = p.product_id
                   JOIN categories c ON p.category_id = c.category_id
                   WHERE t.created_at BETWEEN $1 AND $2
                   GROUP BY pv.variant_id, pv.sku, c.category_name, p.product_name, pv.color, pv.size
                   ORDER BY total_value DESC, import_value DESC";
        $resVar = pg_query_params($this->conn, $sqlVar, [$fromTs, $toTs]);

        return [
            'total_suppliers'  => (int)($supCntRow['total_suppliers'] ?? 0),
            'active_suppliers' => (int)($supCntRow['active_suppliers'] ?? 0),
            'by_supplier'      => $resSup ? (pg_fetch_all($resSup) ?: []) : [],
            'by_brand'         => $resBrand ? (pg_fetch_all($resBrand) ?: []) : [],
            'by_product'       => $resProd ? (pg_fetch_all($resProd) ?: []) : [],
            'by_variant'       => $resVar ? (pg_fetch_all($resVar) ?: []) : [],
        ];
    }

    /**
     * THỐNG KÊ TỔNG QUAN NHÂN SỰ CHO DASHBOARD ADMIN
     */
    public function getHrSummaryStats(): array
    {
        $sql = "SELECT
                    COUNT(*) AS total_users,
                    COUNT(*) FILTER (WHERE status = true) AS active_users,
                    COUNT(*) FILTER (WHERE status = false OR status IS NULL) AS inactive_users
                FROM users
                WHERE is_deleted = false";
        $res = pg_query($this->conn, $sql);
        $row = $res ? (pg_fetch_assoc($res) ?: []) : [];
        return [
            'total_users'    => (int)($row['total_users'] ?? 0),
            'active_users'   => (int)($row['active_users'] ?? 0),
            'inactive_users' => (int)($row['inactive_users'] ?? 0),
        ];
    }

    /**
     * THỐNG KÊ DASHBOARD CHO NHÂN VIÊN KHO (STAFF)
     */
    public function getStaffDashboardStats(int $staffId): array
    {
        $rTk = pg_query_params(
            $this->conn,
            "SELECT
                COUNT(*) FILTER (WHERE UPPER(ticket_type) = 'IMPORT') AS today_import,
                COUNT(*) FILTER (WHERE UPPER(ticket_type) = 'EXPORT') AS today_export
             FROM tickets
             WHERE is_deleted = false
               AND staff_id = $1
               AND DATE(created_at) = CURRENT_DATE",
            [$staffId]
        );
        $tkRow = $rTk ? (pg_fetch_assoc($rTk) ?: []) : [];

        $rRec = pg_query_params(
            $this->conn,
            "SELECT
                COUNT(DISTINCT wr.record_id) FILTER (WHERE UPPER(wr.record_type) = 'IMPORT') AS diff_import,
                COUNT(DISTINCT wr.record_id) FILTER (WHERE UPPER(wr.record_type) = 'EXPORT') AS diff_export
             FROM warehouse_records wr
             JOIN warehouse_record_details wrd ON wr.record_id = wrd.record_id
             WHERE wr.staff_id = $1
               AND wrd.expected_qty <> wrd.actual_qty",
            [$staffId]
        );
        $recRow = $rRec ? (pg_fetch_assoc($rRec) ?: []) : [];

        return [
            'today_import_tickets' => (int)($tkRow['today_import'] ?? 0),
            'today_export_tickets' => (int)($tkRow['today_export'] ?? 0),
            'diff_import_records'  => (int)($recRow['diff_import'] ?? 0),
            'diff_export_records'  => (int)($recRow['diff_export'] ?? 0),
        ];
    }

    /**
     * THỐNG KÊ DASHBOARD CHO KẾ TOÁN (ACCOUNTANT)
     */
    public function getAccountantDashboardStats(): array
    {
        // 1. Tổng đơn hàng cần tạo (đề nghị nhập đã duyệt chưa có purchase_orders)
        $rPo = pg_query(
            $this->conn,
            "SELECT COUNT(*) AS c
             FROM requests r
             WHERE r.is_deleted = false
               AND UPPER(r.request_type) = 'IMPORT'
               AND r.status = 'Đã duyệt'
               AND NOT EXISTS (SELECT 1 FROM purchase_orders po WHERE po.request_id = r.request_id)"
        );
        $poNeeded = $rPo ? (int)pg_fetch_result($rPo, 0, 'c') : 0;

        // 2a. Phiếu nhập cần tạo (đơn mua hàng chưa có phiếu nhập)
        $rImpTk = pg_query(
            $this->conn,
            "SELECT COUNT(*) AS c
             FROM purchase_orders po
             WHERE NOT EXISTS (
                 SELECT 1 FROM tickets t
                 WHERE t.order_id = po.order_id AND t.is_deleted = false AND UPPER(t.ticket_type) = 'IMPORT'
             )"
        );
        $impTkNeeded = $rImpTk ? (int)pg_fetch_result($rImpTk, 0, 'c') : 0;

        // 2b. Phiếu xuất cần tạo (đề nghị xuất đã duyệt chưa có phiếu xuất)
        $rExpTk = pg_query(
            $this->conn,
            "SELECT COUNT(*) AS c
             FROM requests r
             WHERE r.is_deleted = false
               AND UPPER(r.request_type) = 'EXPORT'
               AND r.status = 'Đã duyệt'
               AND NOT EXISTS (
                   SELECT 1 FROM tickets t
                   WHERE t.request_id = r.request_id AND t.is_deleted = false AND UPPER(t.ticket_type) = 'EXPORT'
               )"
        );
        $expTkNeeded = $rExpTk ? (int)pg_fetch_result($rExpTk, 0, 'c') : 0;

        // 3. Biên bản nhập / xuất cần tạo (phiếu đang 'Chờ lập biên bản' chưa có warehouse_records)
        $rRec = pg_query(
            $this->conn,
            "SELECT
                COUNT(*) FILTER (WHERE UPPER(t.ticket_type) = 'IMPORT') AS imp_rec,
                COUNT(*) FILTER (WHERE UPPER(t.ticket_type) = 'EXPORT') AS exp_rec
             FROM tickets t
             WHERE t.is_deleted = false
               AND t.status = 'Chờ lập biên bản'
               AND NOT EXISTS (SELECT 1 FROM warehouse_records wr WHERE wr.ticket_id = t.ticket_id)"
        );
        $recRow = $rRec ? (pg_fetch_assoc($rRec) ?: []) : [];

        return [
            'po_needed'             => $poNeeded,
            'import_tickets_needed' => $impTkNeeded,
            'export_tickets_needed' => $expTkNeeded,
            'import_records_needed' => (int)($recRow['imp_rec'] ?? 0),
            'export_records_needed' => (int)($recRow['exp_rec'] ?? 0),
        ];
    }

    /**
     * THỐNG KÊ PHIẾU ĐỀ NGHỊ CẦN DUYỆT CHO CHỦ CỬA HÀNG (OWNER)
     */
    public function getOwnerPendingRequestStats(): array
    {
        $res = pg_query(
            $this->conn,
            "SELECT
                COUNT(*) FILTER (WHERE UPPER(request_type) = 'IMPORT') AS imp_cnt,
                COUNT(*) FILTER (WHERE UPPER(request_type) = 'EXPORT') AS exp_cnt
             FROM requests
             WHERE is_deleted = false
               AND status IN ('Chờ duyệt', 'Đang xử lý')"
        );
        $row = $res ? (pg_fetch_assoc($res) ?: []) : [];
        $imp = (int)($row['imp_cnt'] ?? 0);
        $exp = (int)($row['exp_cnt'] ?? 0);
        return [
            'import_pending' => $imp,
            'export_pending' => $exp,
            'total_pending'  => $imp + $exp,
        ];
    }
}
