<?php
require_once __DIR__ . '/../../config/database.php';

class TicketModel
{
    private $conn;

    public function __construct()
    {
        $this->conn = getConnection();
    }

    /**
     * Chức năng: Lấy danh sách nhân viên để phân công.
     * Tác dụng: Dùng để fill dữ liệu vào thẻ <select> khi tạo hoặc chuyển phiếu.
     */
    public function getStaffs()
    {
        $sql = "SELECT user_id, full_name 
                FROM users 
                WHERE role = 'STAFF' AND is_deleted = false AND status = true";

        $result = pg_query($this->conn, $sql);
        return $result ? (pg_fetch_all($result) ?: []) : [];
    }

    /**
     * Chức năng: Lấy danh sách các Hãng giày đang kinh doanh.
     * Tác dụng: Dùng để fill dữ liệu vào combobox chọn Hãng khi tạo phiếu.
     */
    public function getBrands()
    {
        $sql = "SELECT category_id, category_name, supplier_id 
                FROM categories 
                WHERE is_deleted = false AND status = true";

        $result = pg_query($this->conn, $sql);
        return $result ? (pg_fetch_all($result) ?: []) : [];
    }

    /**
     * Chức năng: Lấy danh sách Mẫu giày dựa theo ID Hãng.
     * Tác dụng: Cập nhật động dữ liệu cho combobox Mẫu giày sau khi đã chọn Hãng.
     */
    public function getProductsByBrand($brand_id)
    {
        $sql = "SELECT product_id, product_name 
                FROM products 
                WHERE category_id = $1 AND is_deleted = false";

        $result = pg_query_params($this->conn, $sql, [$brand_id]);
        return $result ? (pg_fetch_all($result) ?: []) : [];
    }

    /**
     * Chức năng: Sinh tự động mã phiếu Nhập/Xuất kho.
     * Tác dụng: Tạo chuỗi định dạng PN-YYMMDD-XXXX (Nhập) hoặc PX-YYMMDD-XXXX (Xuất) chống trùng lặp.
     */
    public function generateTicketCode($type, $isRequest = false)
    {
        if ($type === 'IMPORT') {
            $typeStr = $isRequest ? 'DNPN-' : 'PN-';
        } else {
            $typeStr = 'PX-';
        }
        $dateStr = date('ymd');
        $prefix = $typeStr . $dateStr . '-';

        $sql = "SELECT COALESCE(MAX(REPLACE(ticket_code, $1, '')::integer), 0) + 1 AS next_id
                FROM tickets
                WHERE ticket_code ~ ('^' || $1 || '[0-9]+$')";

        $result = pg_query_params($this->conn, $sql, [$prefix]);
        $row = $result ? pg_fetch_assoc($result) : ['next_id' => 1];

        return $prefix . str_pad((string)($row['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Lấy danh sách Chủ cửa hàng (OWNER) đang hoạt động để chỉ định duyệt phiếu đề nghị nhập
     */
    public function getOwners()
    {
        $sql = "SELECT user_id, full_name FROM users WHERE UPPER(role) = 'OWNER' AND status = true AND is_deleted = false ORDER BY full_name ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy danh sách Nhà cung cấp đang hoạt động
     */
    public function getSuppliers()
    {
        $sql = "SELECT supplier_id, supplier_name, address FROM suppliers WHERE is_deleted = false AND COALESCE(status, true) = true ORDER BY supplier_name ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy danh sách các phiếu đề nghị nhập đã được duyệt/thanh toán và chưa gán nhân viên kho
     */
    public function getApprovedImportRequests()
    {
        $sql = "SELECT t.ticket_id, t.ticket_code, t.supplier_name, t.status, t.created_at, u.full_name AS approved_by_name
                FROM tickets t
                LEFT JOIN users u ON t.approved_id = u.user_id
                WHERE t.ticket_type = 'IMPORT'
                  AND t.is_deleted = false
                  AND t.parent_ticket_id IS NULL
                  AND t.status = 'Đã thanh toán'
                  AND t.staff_id IS NULL
                ORDER BY t.created_at DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Chuyển phiếu đề nghị nhập đã thanh toán sang phiếu nhập kho (gán mã PN, mã lô PN, nhân viên thực hiện, status = 'Chờ nhập hàng')
     */
    public function assignImportRequestToWarehouse($request_ticket_id, $new_ticket_code, $batch_code, $staff_id, $note = '')
    {
        $noteTrim = trim((string)$note);
        $sql = "UPDATE tickets
                SET request_code = COALESCE(request_code, ticket_code),
                    ticket_code = $1,
                    batch_code = $2,
                    staff_id = $3,
                    status = 'Chờ nhập hàng',
                    note = CASE WHEN $5 <> '' THEN CASE WHEN note IS NULL OR note = '' THEN $5 ELSE note || E'\n' || $5 END ELSE note END
                WHERE ticket_id = $4
                  AND ticket_type = 'IMPORT'
                  AND status = 'Đã thanh toán'
                  AND is_deleted = false";
        $res = pg_query_params($this->conn, $sql, [trim($new_ticket_code), trim($batch_code), (int)$staff_id, (int)$request_ticket_id, $noteTrim]);
        return $res && pg_affected_rows($res) > 0;
    }




    /**
     * Chức năng: Sinh tự động mã Lô hàng cho phiếu Xuất kho.
     * Cấu trúc: LH-YYMMDD-XXX (LH - 6 số ngày tạo - 3 số tự tăng)
     */
    public function generateExportBatchCode()
    {
        $dateStr = date('ymd');
        $prefix = 'LH-' . $dateStr . '-';

        $sql = "SELECT COALESCE(MAX(REPLACE(batch_code, $1, '')::integer), 0) + 1 AS next_id 
                FROM tickets 
                WHERE batch_code LIKE $2";

        $result = pg_query_params($this->conn, $sql, [$prefix, $prefix . '%']);
        $row = pg_fetch_assoc($result);

        return $prefix . str_pad($row['next_id'], 3, '0', STR_PAD_LEFT);
    }

    /**
     * Sinh mã lô hàng tự động cho phiếu Nhập kho: PN-YYMMDD-001
     */
    public function generateImportBatchCode()
    {
        $dateStr = date('ymd');
        $prefix = 'PN-' . $dateStr . '-';

        $sql = "SELECT COALESCE(MAX(REPLACE(batch_code, $1, '')::integer), 0) + 1 AS next_id
                FROM tickets
                WHERE batch_code ~ ('^' || $1 || '[0-9]+$')";

        $result = pg_query_params($this->conn, $sql, [$prefix]);
        $row = $result ? pg_fetch_assoc($result) : ['next_id' => 1];

        return $prefix . str_pad((string)($row['next_id'] ?? 1), 3, '0', STR_PAD_LEFT);
    }


    /**
     * Chức năng: Tìm kiếm các sản phẩm sắp hết hàng / hết hàng theo thuật toán động 30 ngày.
     * Tác dụng: Hiển thị gợi ý nhắc nhở nhập kho dựa trên lịch sử xuất kho 30 ngày gần nhất.
     */
    public function getLowStockSuggestions()
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        $sql = "SELECT pv.variant_id, pv.sku, c.category_name as brand, p.product_name, p.product_image,
                       pv.color, pv.size, pv.stock,
                       COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                FROM product_variants pv
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                WHERE pv.is_deleted = false AND p.is_deleted = false AND c.is_deleted = false
                ORDER BY pv.stock ASC";

        $result = pg_query($this->conn, $sql);
        $rows = $result ? (pg_fetch_all($result) ?: []) : [];

        $suggestions = [];
        foreach ($rows as $row) {
            $metrics = calculateSmartStockMetrics($row['stock'], $row['total_export_30d']);
            if ($metrics['is_warning']) {
                $suggestions[] = array_merge($row, $metrics);
            }
        }
        return $suggestions;
    }


    /**
     * Chức năng: Lấy danh sách Biến thể (Màu, Size) của một Mẫu giày kèm thông số đề xuất thông minh 30 ngày.
     * Tác dụng: Dùng để người quản lý chọn đưa vào phiếu. Nếu là phiếu XUẤT, sẽ trừ đi số hàng đã bị đặt trước (reserved_stock).
     */
    public function getVariantsByProduct($product_id, $type = '')
    {
        require_once __DIR__ . '/../../config/stockconfig.php';
        $exportSubquery = getExport30DaysSqlSubquery();

        if ($type === 'EXPORT') {
            $sql = "SELECT pv.variant_id, pv.sku, pv.color, pv.size, 
                           (pv.stock - COALESCE(pv.reserved_stock, 0)) AS stock, 
                           pv.stock AS physical_stock,
                           COALESCE(pv.import_price, 0) AS import_price,
                           p.product_image,
                           COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                    FROM product_variants pv
                    JOIN products p ON pv.product_id = p.product_id
                    LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                    WHERE pv.product_id = $1 AND pv.is_deleted = false 
                      AND (pv.stock - COALESCE(pv.reserved_stock, 0)) > 0";
        } else {
            $sql = "SELECT pv.variant_id, pv.sku, pv.color, pv.size, pv.stock, COALESCE(pv.import_price, 0) AS import_price, p.product_image,
                           COALESCE(exp30.total_export_30d, 0) AS total_export_30d
                    FROM product_variants pv
                    JOIN products p ON pv.product_id = p.product_id
                    LEFT JOIN ({$exportSubquery}) exp30 ON pv.variant_id = exp30.variant_id
                    WHERE pv.product_id = $1 AND pv.is_deleted = false";
        }

        $result = pg_query_params($this->conn, $sql, [$product_id]);
        $rows = $result ? (pg_fetch_all($result) ?: []) : [];

        foreach ($rows as &$row) {
            $metrics = calculateSmartStockMetrics($row['stock'], $row['total_export_30d']);
            $row = array_merge($row, $metrics);
        }
        unset($row);

        return $rows;
    }

    /**
     * Chức năng: Tạo mới Phiếu Nhập/Xuất kho vào Database.
     * Tác dụng: Lưu phiếu mẹ, lưu các dòng chi tiết, và khóa số lượng tồn kho khả dụng (reserved_stock) nếu là xuất hàng.
     */
    public function createTicket($ticket_code, $batch_code, $type, $manager_id, $staff_id, $details, $supplier_name = null, $note = null, $approved_id = null, $supplier_id = null)
    {
        $staff_id_param = !empty($staff_id) ? $staff_id : null;
        $approved_id_param = !empty($approved_id) ? (int)$approved_id : null;
        $supplier_id_param = !empty($supplier_id) ? (int)$supplier_id : null;
        $initialStatus = ($type === 'IMPORT') ? 'Chờ duyệt' : 'Chờ xử lý';
        $supplierParam = ($supplier_name !== null && trim($supplier_name) !== '') ? trim($supplier_name) : null;
        $noteParam = ($note !== null && trim($note) !== '') ? trim($note) : null;

        // Nếu có supplier_id mà chưa có supplier_name -> tự tra cứu tên NCC từ bảng suppliers
        if ($supplier_id_param !== null && $supplierParam === null) {
            $resSup = pg_query_params($this->conn, "SELECT supplier_name FROM suppliers WHERE supplier_id = $1 LIMIT 1", [$supplier_id_param]);
            if ($resSup && ($supRow = pg_fetch_assoc($resSup))) {
                $supplierParam = $supRow['supplier_name'];
            }
        }

        $requestCodeParam = ($type === 'IMPORT' && strpos(trim($ticket_code), 'DNPN-') === 0) ? trim($ticket_code) : null;

        pg_query($this->conn, "BEGIN");

        try {
            $sqlMaster = "INSERT INTO tickets (ticket_code, request_code, batch_code, ticket_type, status, manager_id, staff_id, supplier_id, supplier_name, note, approved_id) 
                          VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11) RETURNING ticket_id";
            $resMaster = pg_query_params($this->conn, $sqlMaster, [
                trim($ticket_code),
                $requestCodeParam,
                trim($batch_code),
                $type,
                $initialStatus,
                $manager_id,
                $staff_id_param,
                $supplier_id_param,
                $supplierParam,
                $noteParam,
                $approved_id_param
            ]);
            $ticket_id = pg_fetch_result($resMaster, 0, 'ticket_id');

            foreach ($details as $item) {
                if ($type === 'EXPORT') {
                    $checkSql = "SELECT (stock - COALESCE(reserved_stock, 0)) AS available_stock 
                                 FROM product_variants WHERE variant_id = $1 FOR UPDATE";
                    $resCheck = pg_query_params($this->conn, $checkSql, [$item['variant_id']]);
                    $avail = pg_fetch_result($resCheck, 0, 'available_stock');

                    if ($item['quantity'] > $avail) {
                        throw new Exception("out_of_stock");
                    }
                }

                $sqlDetail = "INSERT INTO ticket_details (ticket_id, variant_id, quantity) VALUES ($1, $2, $3)";
                pg_query_params($this->conn, $sqlDetail, [$ticket_id, $item['variant_id'], $item['quantity']]);

                if ($type === 'EXPORT') {
                    $sqlReserve = "UPDATE product_variants SET reserved_stock = reserved_stock + $1 WHERE variant_id = $2";
                    pg_query_params($this->conn, $sqlReserve, [$item['quantity'], $item['variant_id']]);
                }
            }

            pg_query($this->conn, "COMMIT");
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, "ROLLBACK");
            if ($e->getMessage() === 'out_of_stock') {
                return 'out_of_stock';
            }
            return false;
        }
    }

    /**
     * Chức năng: Truy xuất toàn bộ lịch sử Phiếu dành cho giao diện Quản lý.
     * Tác dụng: Trả về danh sách phiếu kèm bộ lọc trạng thái và khoảng thời gian tạo.
     */
    public function updateApproverInTicket($ticket_id, $new_approved_id)
    {
        $sql = "UPDATE requests SET approved_id = $1 WHERE request_id = $2 AND status = 'Chờ duyệt' AND is_deleted = false";
        $res = pg_query_params($this->conn, $sql, [(int)$new_approved_id, (int)$ticket_id]);
        return $res && pg_affected_rows($res) > 0;
    }

    public function getAllTickets($type, $status = '', $start_date = '', $end_date = '', $manager_id = null)
    {
        $sql = "SELECT t.*, u.full_name as staff_name
            FROM tickets t 
            LEFT JOIN users u ON t.staff_id = u.user_id 
            WHERE t.ticket_type = $1 AND t.is_deleted = false";

        $params = [$type];
        $pIdx = 2;

        if (!empty($status)) {
            $sql .= " AND t.status = $" . $pIdx++;
            $params[] = $status;
        }
        if (!empty($start_date)) {
            $sql .= " AND DATE(t.created_at) >= $" . $pIdx++;
            $params[] = $start_date;
        }
        if (!empty($end_date)) {
            $sql .= " AND DATE(t.created_at) <= $" . $pIdx++;
            $params[] = $end_date;
        }
        // Lọc theo manager tạo phiếu nếu có truyền vào
        if (!empty($manager_id)) {
            $sql .= " AND t.manager_id = $" . $pIdx++;
            $params[] = $manager_id;
        }

        $sql .= " ORDER BY t.created_at DESC";

        $result = pg_query_params($this->conn, $sql, $params);
        return $result ? (pg_fetch_all($result) ?: []) : [];
    }


    /**
     * Chức năng: Thay đổi nhân viên phụ trách phiếu (Bàn giao).
     * Tác dụng: Cho phép bàn giao phiếu ở trạng thái PENDING hoặc PAUSED.
     */
    public function updateStaffInTicket($ticket_id, $new_staff_id, $note = null)
    {
        // 1. Lấy staff_id và status hiện tại để kiểm tra an toàn
        $sqlGet = "SELECT staff_id, status FROM tickets WHERE ticket_id = $1 AND is_deleted = false";
        $resGet = pg_query_params($this->conn, $sqlGet, [$ticket_id]);
        $row = $resGet ? pg_fetch_assoc($resGet) : null;
        if (!$row) return false;

        $old_staff_id = $row['staff_id'];
        $status = $row['status'];

        // Quy trình: Chỉ cho phép chỉnh sửa khi phiếu Chờ xử lý, Chờ nhập hàng hoặc Tạm ngừng
        if (!in_array($status, ['Chờ xử lý', 'Chờ nhập hàng', 'Tạm ngừng'], true)) {
            return false;
        }

        // 2. Tiến hành cập nhật staff_id mới (và ghi chú nếu có)
        if ($note !== null) {
            $sql = "UPDATE tickets 
                    SET staff_id = $1, note = $2 
                    WHERE ticket_id = $3 AND status IN ('Chờ xử lý', 'Chờ nhập hàng', 'Tạm ngừng') AND is_deleted = false";
            $result = pg_query_params($this->conn, $sql, [$new_staff_id, $note, $ticket_id]);
        } else {
            $sql = "UPDATE tickets 
                    SET staff_id = $1 
                    WHERE ticket_id = $2 AND status IN ('Chờ xử lý', 'Chờ nhập hàng', 'Tạm ngừng') AND is_deleted = false";
            $result = pg_query_params($this->conn, $sql, [$new_staff_id, $ticket_id]);
        }

        // Trả về staff_id cũ CHỈ KHI thực sự có dòng trong CSDL được cập nhật thành công
        return ($result && pg_affected_rows($result) > 0) ? $old_staff_id : false;
    }


    /**
     * Chức năng: Xóa một tờ phiếu bằng phương pháp Xóa Mềm.
     * Tác dụng: Đánh dấu is_deleted = true. Nếu là phiếu xuất kho, tự động xả số lượng hàng đang bị giữ chỗ (reserved_stock).
     */
    public function softDeleteTicket($ticket_id)
    {
        pg_query($this->conn, "BEGIN");
        try {
            $checkSql = "SELECT staff_id, ticket_type FROM tickets WHERE ticket_id = $1 AND status = 'Chờ xử lý' AND is_deleted = false";
            $resCheck = pg_query_params($this->conn, $checkSql, [$ticket_id]);

            if ($row = pg_fetch_assoc($resCheck)) {
                $staff_id = $row['staff_id'];

                if ($row['ticket_type'] === 'EXPORT') {
                    $details = $this->getTicketDetails($ticket_id);
                    foreach ($details as $item) {
                        pg_query_params($this->conn, "UPDATE product_variants SET reserved_stock = reserved_stock - $1 WHERE variant_id = $2", [$item['quantity'], $item['variant_id']]);
                    }
                }

                $sql = "UPDATE tickets SET is_deleted = true WHERE ticket_id = $1 AND status = 'Chờ xử lý'";
                $result = pg_query_params($this->conn, $sql, [$ticket_id]);
                $affected = pg_affected_rows($result);

                pg_query($this->conn, "COMMIT");

                return ($result && $affected > 0) ? $staff_id : false;
            }

            pg_query($this->conn, "ROLLBACK");
            return false;
        } catch (Exception $e) {
            pg_query($this->conn, "ROLLBACK");
            return false;
        }
    }

    /**
     * Chức năng: Lấy thông tin chi tiết từng đôi giày trong một mã phiếu cụ thể.
     * Tác dụng: Dùng để hiển thị lên Modal xem chi tiết phiếu hoặc đổ vào khung thao tác Quét hàng AI.
     * Lấy thêm product_id, mảng other_variants và vị trí kệ (putaway_locations)
     */
    public function getTicketDetails($ticket_id)
    {
        $sql = "SELECT 
                    td.detail_id,       
                    td.variant_id,      
                    td.quantity, 
                    COALESCE(tit.actual_qty, td.processed_qty, 0) as processed_qty, 
                    tit.temp_id,
                    td.note,
                    td.is_diff,      
                    td.qr_code,  
                    pv.color, 
                    pv.size, 
                    pv.sku,
                    COALESCE(pv.import_price, 0) AS import_price,
                    p.product_id,       
                    p.product_name, 
                    p.product_image, 
                    c.category_name as brand,
                    tit.putaway_locations,
                    t.completed_at as import_date,
                    t.staff_id as staff_id,
                    u.full_name as staff_name
                FROM ticket_details td
                JOIN tickets t ON td.ticket_id = t.ticket_id
                LEFT JOIN users u ON t.staff_id = u.user_id
                JOIN product_variants pv ON td.variant_id = pv.variant_id
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN ticket_import_temp tit ON td.ticket_id = tit.ticket_id AND td.variant_id = tit.variant_id
                WHERE td.ticket_id = $1";

        $result = pg_query_params($this->conn, $sql, [$ticket_id]);
        $items = $result ? (pg_fetch_all($result) ?: []) : [];

        // Map shelf_id -> shelf_name và quét vị trí lưu kho theo ticket_id trong shelves.layout (cho phiếu nhập đã hoàn tất)
        $shelfNameMap = [];
        $shelfLocsByVariant = [];
        $resShelves = pg_query($this->conn, "SELECT shelf_id, shelf_name, layout FROM shelves");
        if ($resShelves) {
            while ($sRow = pg_fetch_assoc($resShelves)) {
                $sName = $sRow['shelf_name'];
                $shelfNameMap[(string)$sRow['shelf_id']] = $sName;

                $layout = json_decode($sRow['layout'], true);
                if (!is_array($layout)) continue;
                foreach ($layout as $tier => $slots) {
                    if (!is_array($slots)) continue;
                    foreach ($slots as $slotKey => $slotItems) {
                        if (!is_array($slotItems)) continue;
                        foreach ($slotItems as $sItem) {
                            if (is_array($sItem) && isset($sItem['ticket_id']) && (int)$sItem['ticket_id'] === (int)$ticket_id) {
                                $vidKey = (string)($sItem['variant_id'] ?? '');
                                if ($vidKey === '') continue;
                                $locKey = "Kệ {$sName}_{$tier}-{$slotKey}";
                                $shelfLocsByVariant[$vidKey][$locKey] = ($shelfLocsByVariant[$vidKey][$locKey] ?? 0) + 1;
                            }
                        }
                    }
                }
            }
        }

        foreach ($items as &$item) {
            $sqlOthers = "SELECT pv.size, pv.color, td.quantity 
                          FROM ticket_details td 
                          JOIN product_variants pv ON td.variant_id = pv.variant_id
                          WHERE td.ticket_id = $1 AND pv.product_id = $2 AND pv.variant_id != $3";
            $resOthers = pg_query_params($this->conn, $sqlOthers, [$ticket_id, $item['product_id'], $item['variant_id']]);
            $item['other_variants'] = $resOthers ? (pg_fetch_all($resOthers) ?: []) : [];

            // Chuẩn hóa danh sách vị trí kệ cố định tại thời điểm lưu phiếu:
            // 1) Ưu tiên putaway_locations (đang xử lý) hoặc snapshot JSON trong ticket_details.note (đã hoàn tất - không đổi khi kho xuất/nhập sau này)
            // 2) Dự phòng quét shelves.layout theo ticket_id cho các phiếu nhập cũ chưa có snapshot
            $formattedLocs = [];
            $rawJson = !empty($item['putaway_locations']) ? $item['putaway_locations'] : ($item['note'] ?? '');
            $trimmedRaw = is_string($rawJson) ? trim($rawJson) : '';
            if ($trimmedRaw !== '' && ($trimmedRaw[0] === '[' || $trimmedRaw[0] === '{')) {
                $decoded = json_decode($trimmedRaw, true);
                if (is_array($decoded)) {
                    $locArray = isset($decoded['locations']) && is_array($decoded['locations']) ? $decoded['locations'] : $decoded;
                    foreach ($locArray as $loc) {
                        if (!is_array($loc)) continue;
                        $sName = $loc['shelf_name'] ?? ($shelfNameMap[(string)($loc['shelf_id'] ?? '')] ?? ('Kệ #' . ($loc['shelf_id'] ?? '?')));
                        $slotPart = $loc['slot_code'] ?? ((isset($loc['tier'], $loc['slot'])) ? "{$loc['tier']}-{$loc['slot']}" : '');
                        $qtyPart = isset($loc['qty']) ? " ({$loc['qty']} đôi)" : '';
                        if ($slotPart !== '') {
                            $formattedLocs[] = "Kệ {$sName}_{$slotPart}{$qtyPart}";
                        }
                    }
                }
            }

            if (empty($formattedLocs)) {
                $vidKey = (string)$item['variant_id'];
                if (!empty($shelfLocsByVariant[$vidKey])) {
                    foreach ($shelfLocsByVariant[$vidKey] as $locLabel => $qtyCount) {
                        $formattedLocs[] = "{$locLabel} ({$qtyCount} đôi)";
                    }
                }
            }

            $item['formatted_locations'] = $formattedLocs;
        }

        return $items;
    }


    /**
     * Chức năng: Đếm tổng số lượng phiếu đang chờ xử lý của một nhân viên.
     * Tác dụng: Đổ số lượng thông báo ra cục màu đỏ (Badge Notification) trên màn hình.
     */
    public function getPendingCounts($staff_id)
    {
        $sql = "SELECT ticket_type, COUNT(*) as total 
            FROM tickets 
            WHERE staff_id = $1 AND status IN ('Chờ xử lý', 'Chờ nhập hàng', 'Tạm ngừng', 'Đang xử lý', 'Chờ lập biên bản') AND is_deleted = false 
            GROUP BY ticket_type";

        $result = pg_query_params($this->conn, $sql, [$staff_id]);
        $counts = ['IMPORT' => 0, 'EXPORT' => 0];

        if ($result) {
            while ($row = pg_fetch_assoc($result)) {
                $counts[$row['ticket_type']] = (int)$row['total'];
            }
        }
        return $counts;
    }

    /**
     * Chức năng: Cập nhật đổi trạng thái của phiếu (Ví dụ: Từ PENDING sang PROCESSING).
     * Tác dụng: Lưu trạng thái mới vào CSDL, dùng chung cho cả nghiệp vụ Nhập và Xuất.
     */
    public function updateTicketStatus($ticket_id, $status)
    {
        $map = [
            'PROCESSING' => 'Đang xử lý',
            'PAUSED'     => 'Tạm ngừng',
            'PENDING'    => 'Chờ xử lý',
            'COMPLETED'  => 'Đã hoàn thành',
        ];
        $vnStatus = $map[strtoupper(trim((string)$status))] ?? $status;
        $sql = "UPDATE tickets
                SET status = $1
                WHERE ticket_id = $2
                  AND is_deleted = false
                  AND status NOT IN ('Chờ lập biên bản', 'Đã hoàn thành', 'Đã nhập')";
        return pg_query_params($this->conn, $sql, [$vnStatus, $ticket_id]);
    }

    /**
     * Chức năng: Lấy lịch sử tất cả các phiếu của riêng một nhân viên.
     * Tác dụng: Hiển thị bảng tổng kết công việc cho nhân viên xem với bộ lọc tùy chỉnh.
     */
    public function getStaffTickets($staff_id, $status = '', $start_date = '', $end_date = '', $ticket_type = '')
    {
        $sql = "SELECT * FROM tickets WHERE staff_id = $1 AND is_deleted = false";
        $params = [$staff_id];
        $pIdx = 2;

        if (!empty($ticket_type)) {
            $sql .= " AND ticket_type = $" . $pIdx++;
            $params[] = strtoupper($ticket_type);
        }
        if (!empty($status)) {
            $sql .= " AND status = $" . $pIdx++;
            $params[] = $status;
        }
        if (!empty($start_date)) {
            $sql .= " AND DATE(created_at) >= $" . $pIdx++;
            $params[] = $start_date;
        }
        if (!empty($end_date)) {
            $sql .= " AND DATE(created_at) <= $" . $pIdx++;
            $params[] = $end_date;
        }

        $sql .= " ORDER BY created_at DESC";

        $result = pg_query_params($this->conn, $sql, $params);
        return $result ? (pg_fetch_all($result) ?: []) : [];
    }
}
