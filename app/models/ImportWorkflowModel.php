<?php
// app/models/ImportWorkflowModel.php
require_once __DIR__ . '/../../config/database.php';

class ImportWorkflowModel
{
    private $conn;

    public function __construct()
    {
        $this->conn = getConnection();
    }

    public function getConnection()
    {
        return $this->conn;
    }

    /**
     * Lấy danh sách nhân viên kho đang hoạt động (dùng cho phân công linh hoạt)
     */
    public function getActiveStaffs(): array
    {
        $sql = "SELECT user_id, full_name FROM users
                WHERE UPPER(role) = 'STAFF' AND status = true AND is_deleted = false
                ORDER BY full_name ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy danh sách Kế toán đang hoạt động để Chủ cửa hàng chỉ định khi duyệt phiếu đề nghị
     */
    public function getActiveAccountants(): array
    {
        $sql = "SELECT user_id, full_name FROM users
                WHERE UPPER(role) = 'ACCOUNTANT' AND status = true AND is_deleted = false
                ORDER BY full_name ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Quản lý Nhà cung cấp (CRUD cho OWNER)
     */
    public function getSuppliers(string $search = ''): array
    {
        if ($search !== '') {
            $sql = "SELECT s.supplier_id, s.supplier_name, s.address, s.phone, s.status, s.created_at,
                           COALESCE(STRING_AGG(c.category_name, ', ' ORDER BY c.category_name), '') AS brands_list
                    FROM suppliers s
                    LEFT JOIN categories c ON c.supplier_id = s.supplier_id AND c.is_deleted = false
                    WHERE s.is_deleted = false
                      AND (s.supplier_name ILIKE $1 OR COALESCE(s.address, '') ILIKE $1 OR COALESCE(s.phone, '') ILIKE $1 OR CAST(s.supplier_id AS TEXT) = $2)
                    GROUP BY s.supplier_id, s.supplier_name, s.address, s.phone, s.status, s.created_at
                    ORDER BY s.supplier_id ASC";
            $res = pg_query_params($this->conn, $sql, ['%' . $search . '%', $search]);
        } else {
            $sql = "SELECT s.supplier_id, s.supplier_name, s.address, s.phone, s.status, s.created_at,
                           COALESCE(STRING_AGG(c.category_name, ', ' ORDER BY c.category_name), '') AS brands_list
                    FROM suppliers s
                    LEFT JOIN categories c ON c.supplier_id = s.supplier_id AND c.is_deleted = false
                    WHERE s.is_deleted = false
                    GROUP BY s.supplier_id, s.supplier_name, s.address, s.phone, s.status, s.created_at
                    ORDER BY s.supplier_id ASC";
            $res = pg_query($this->conn, $sql);
        }
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function addSupplier(string $name, string $address, string $phone = ''): bool
    {
        $sql = "INSERT INTO suppliers (supplier_name, address, phone) VALUES ($1, $2, $3)";
        $res = pg_query_params($this->conn, $sql, [trim($name), trim($address), trim($phone)]);
        return (bool)$res;
    }

    public function updateSupplier(int $supplierId, string $name, string $address, string $phone = ''): bool
    {
        $sql = "UPDATE suppliers SET supplier_name = $1, address = $2, phone = $3 WHERE supplier_id = $4 AND is_deleted = false";
        $res = pg_query_params($this->conn, $sql, [trim($name), trim($address), trim($phone), $supplierId]);
        return $res && pg_affected_rows($res) > 0;
    }

    /**
     * Kiểm tra nhà cung cấp đã có dữ liệu cấp dưới / chứng từ liên quan hay chưa
     */
    public function hasSupplierLinkedData(int $supplierId): ?string
    {
        $rCat = pg_query_params($this->conn, "SELECT COUNT(*) AS c FROM categories WHERE supplier_id = $1 AND is_deleted = false", [$supplierId]);
        if ($rCat && (int)pg_fetch_result($rCat, 0, 'c') > 0) {
            return 'đang có danh mục hãng giày liên kết';
        }
        $rReq = pg_query_params($this->conn, "SELECT COUNT(*) AS c FROM requests WHERE supplier_id = $1 AND is_deleted = false", [$supplierId]);
        if ($rReq && (int)pg_fetch_result($rReq, 0, 'c') > 0) {
            return 'đã phát sinh phiếu đề nghị nhập';
        }
        $rPo = pg_query_params($this->conn, "SELECT COUNT(*) AS c FROM purchase_orders WHERE supplier_id = $1", [$supplierId]);
        if ($rPo && (int)pg_fetch_result($rPo, 0, 'c') > 0) {
            return 'đã phát sinh đơn mua hàng';
        }
        $rTk = pg_query_params($this->conn, "SELECT COUNT(*) AS c FROM tickets WHERE supplier_id = $1 AND is_deleted = false", [$supplierId]);
        if ($rTk && (int)pg_fetch_result($rTk, 0, 'c') > 0) {
            return 'đã phát sinh phiếu nhập kho';
        }
        return null;
    }

    public function toggleSupplierStatus(int $supplierId): ?bool
    {
        $res = pg_query_params(
            $this->conn,
            "UPDATE suppliers SET status = NOT COALESCE(status, true) WHERE supplier_id = $1 AND is_deleted = false RETURNING status",
            [$supplierId]
        );
        if (!$res || pg_num_rows($res) === 0) return null;
        $val = pg_fetch_result($res, 0, 'status');
        return ($val === 't' || $val === true);
    }

    public function deleteSupplier(int $supplierId): bool
    {
        $sql = "UPDATE suppliers SET is_deleted = true WHERE supplier_id = $1";
        $res = pg_query_params($this->conn, $sql, [$supplierId]);
        return $res && pg_affected_rows($res) > 0;
    }

    /**
     * Quản lý Giá nhập biến thể sản phẩm (dành cho OWNER)
     */
    public function getCategoriesForPricing(): array
    {
        $sql = "SELECT c.category_id, c.category_name, c.logo,
                       COUNT(DISTINCT p.product_id) AS product_count
                FROM categories c
                LEFT JOIN products p ON c.category_id = p.category_id AND p.is_deleted = false
                WHERE c.is_deleted = false
                GROUP BY c.category_id, c.category_name, c.logo
                ORDER BY c.category_name ASC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getProductsByCategoryForPricing(int $categoryId): array
    {
        $sql = "SELECT p.product_id, p.product_name, p.product_image, c.category_name,
                       COUNT(pv.variant_id) AS variant_count,
                       COALESCE(MIN(pv.import_price), 0) AS min_price,
                       COALESCE(MAX(pv.import_price), 0) AS max_price
                FROM products p
                JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN product_variants pv ON p.product_id = pv.product_id AND pv.is_deleted = false
                WHERE p.category_id = $1 AND p.is_deleted = false
                GROUP BY p.product_id, p.product_name, p.product_image, c.category_name
                ORDER BY p.product_name ASC";
        $res = pg_query_params($this->conn, $sql, [$categoryId]);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getVariantsByProductForPricing(int $productId): array
    {
        $sql = "SELECT pv.variant_id, pv.sku, pv.color, pv.size, pv.stock, COALESCE(pv.import_price, 0) AS import_price,
                       p.product_name, p.product_image, c.category_name AS brand
                FROM product_variants pv
                JOIN products p ON pv.product_id = p.product_id
                JOIN categories c ON p.category_id = c.category_id
                WHERE pv.product_id = $1 AND pv.is_deleted = false
                ORDER BY pv.color ASC, pv.size ASC";
        $res = pg_query_params($this->conn, $sql, [$productId]);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function updateVariantPrices(array $prices): bool
    {
        if (empty($prices)) return false;
        pg_query($this->conn, 'BEGIN');
        try {
            foreach ($prices as $variantId => $price) {
                $vid = (int)$variantId;
                $cleanStr = preg_replace('/[^\d]/', '', (string)$price);
                $val = $cleanStr !== '' ? max(0, (float)$cleanStr) : 0;
                if ($vid <= 0) continue;
                $res = pg_query_params(
                    $this->conn,
                    "UPDATE product_variants SET import_price = $1 WHERE variant_id = $2 AND is_deleted = false",
                    [$val, $vid]
                );
                if (!$res) {
                    throw new Exception('Lỗi cập nhật giá biến thể #' . $vid);
                }
            }
            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            error_log('updateVariantPrices error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lấy danh sách phiếu nhập theo phạm vi hiển thị của từng vai trò
     * - OWNER: Tất cả phiếu nhập (từ Đề nghị nhập -> Đã hoàn thành, bao gồm Không duyệt & Có sai lệch)
     * - ACCOUNTANT (mode = 'payments'): Phiếu từ trạng thái Đã duyệt trở đi (ưu tiên Đã duyệt, Chờ nhập hàng...)
     * - ACCOUNTANT (mode = 'reconcile'): Phiếu từ trạng thái Đã nhập, Có sai lệch, Đã hoàn thành (chỉ phiếu gốc parent_ticket_id IS NULL)
     */
    public function getImportTicketsByScope(string $role, string $mode = 'all', string $filterStatus = '', string $search = ''): array
    {
        $role = strtoupper($role);
        $conditions = ["t.ticket_type = 'IMPORT'", "t.is_deleted = false"];
        $params = [];
        $pIdx = 1;

        if ($role === 'ACCOUNTANT') {
            if ($mode === 'payments') {
                // Chỉ thấy phiếu sau khi OWNER duyệt (không tính phiếu nhập bù)
                $conditions[] = "t.parent_ticket_id IS NULL";
                $conditions[] = "t.status IN ('Chờ lệnh chi', 'Chờ duyệt chi', 'Từ chối chi', 'Chờ cập nhật chứng từ', 'Đã thanh toán', 'Chờ nhập hàng', 'Đang xử lý', 'Tạm ngừng', 'Đã nhập', 'Có sai lệch', 'Đã hoàn thành')";
            } elseif ($mode === 'reconcile') {
                $conditions[] = "t.parent_ticket_id IS NULL";
                $conditions[] = "t.status IN ('Đã nhập', 'Có sai lệch', 'Đã hoàn thành')";
            } else {
                $conditions[] = "t.status IN ('Chờ lệnh chi', 'Chờ duyệt chi', 'Từ chối chi', 'Chờ cập nhật chứng từ', 'Đã thanh toán', 'Chờ nhập hàng', 'Đang xử lý', 'Tạm ngừng', 'Đã nhập', 'Có sai lệch', 'Đã hoàn thành')";
            }
        } elseif ($role === 'MANAGER') {
            $conditions[] = "t.status IN ('Chờ duyệt', 'Từ chối duyệt', 'Chờ lệnh chi', 'Chờ duyệt chi', 'Từ chối chi', 'Chờ cập nhật chứng từ', 'Đã thanh toán', 'Chờ nhập hàng', 'Đang xử lý', 'Tạm ngừng', 'Đã nhập', 'Có sai lệch', 'Đã hoàn thành')";
        }

        if ($filterStatus !== '') {
            $conditions[] = "t.status = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }

        if ($search !== '') {
            $conditions[] = "(t.ticket_code ILIKE \${$pIdx} OR COALESCE(t.supplier_name, '') ILIKE \${$pIdx} OR COALESCE(t.batch_code, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
                    t.*,
                    u_mgr.full_name AS manager_name,
                    u_stf.full_name AS staff_name,
                    u_app.full_name AS approved_by_name,
                    pt.ticket_code AS parent_ticket_code,
                    sup.address AS supplier_address,
                    (SELECT d.file_name FROM documents d WHERE d.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) AND d.document_type = 'HOA_DON_NHAP_HANG' ORDER BY d.uploaded_at DESC LIMIT 1) AS invoice_file_name,
                    (SELECT d.file_path FROM documents d WHERE d.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) AND d.document_type = 'HOA_DON_NHAP_HANG' ORDER BY d.uploaded_at DESC LIMIT 1) AS invoice_file_path,
                    (SELECT COUNT(*) FROM documents d WHERE d.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) AND d.document_type = 'HOA_DON_NHAP_HANG') AS invoice_count,
                    (SELECT pr.payment_id FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) ORDER BY pr.payment_id DESC LIMIT 1) AS latest_payment_id,
                    (SELECT pr.payment_code FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) ORDER BY pr.payment_id DESC LIMIT 1) AS latest_payment_code,
                    (SELECT pr.status FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) ORDER BY pr.payment_id DESC LIMIT 1) AS latest_payment_status,
                    (SELECT pr.amount FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id) ORDER BY pr.payment_id DESC LIMIT 1) AS latest_payment_amount,
                    (SELECT COALESCE(SUM(pr.amount), 0) FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id)) AS total_paid_amount,
                    (SELECT COUNT(*) FROM payment_records pr WHERE pr.ticket_id = COALESCE(t.parent_ticket_id, t.ticket_id)) AS payment_count,
                    (SELECT COUNT(*) FROM receipt_records rr WHERE rr.ticket_id = t.ticket_id OR rr.ticket_id IN (SELECT ct.ticket_id FROM tickets ct WHERE ct.parent_ticket_id = t.ticket_id AND ct.is_deleted = false)) AS receipt_count,
                    (SELECT COUNT(*) FROM tickets ct WHERE ct.parent_ticket_id = t.ticket_id AND ct.is_deleted = false) AS child_ticket_count
                FROM tickets t
                LEFT JOIN users u_mgr ON t.manager_id = u_mgr.user_id
                LEFT JOIN users u_stf ON t.staff_id = u_stf.user_id
                LEFT JOIN users u_app ON t.approved_id = u_app.user_id
                LEFT JOIN tickets pt ON t.parent_ticket_id = pt.ticket_id
                LEFT JOIN suppliers sup ON t.supplier_id = sup.supplier_id
                WHERE {$whereSql}
                ORDER BY t.created_at DESC, t.ticket_id DESC";

        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy đầy đủ thông tin một phiếu nhập kèm chi tiết sản phẩm, chứng từ và đơn mua hàng liên kết
     */
    public function getFullTicketBundle(int $ticketId): ?array
    {
        $sql = "SELECT
                    t.*,
                    u_mgr.full_name AS manager_name,
                    u_stf.full_name AS staff_name,
                    u_acc.full_name AS accountant_name,
                    po.order_code,
                    COALESCE(po.supplier_address, sup.address) AS supplier_address,
                    ir.request_code,
                    ir.buyer_unit,
                    ir.buyer_address
                FROM tickets t
                LEFT JOIN users u_mgr ON t.manager_id = u_mgr.user_id
                LEFT JOIN users u_stf ON t.staff_id = u_stf.user_id
                LEFT JOIN users u_acc ON t.accountant_id = u_acc.user_id
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN suppliers sup ON COALESCE(t.supplier_id, po.supplier_id, ir.supplier_id) = sup.supplier_id
                WHERE t.ticket_id = $1 AND t.is_deleted = false
                LIMIT 1";
        $res = pg_query_params($this->conn, $sql, [$ticketId]);
        $ticket = $res ? pg_fetch_assoc($res) : null;
        if (!$ticket) return null;

        $sqlDetails = "SELECT
                            td.detail_id, td.ticket_id, td.variant_id, td.quantity, td.processed_qty, td.note,
                            pv.sku, pv.color, pv.size, COALESCE(pv.import_price, 0) AS import_price,
                            p.product_id, p.product_name, p.product_image,
                            c.category_name AS brand
                       FROM ticket_details td
                       JOIN product_variants pv ON td.variant_id = pv.variant_id
                       JOIN products p ON pv.product_id = p.product_id
                       JOIN categories c ON p.category_id = c.category_id
                       WHERE td.ticket_id = $1
                       ORDER BY td.detail_id ASC";
        $resDetails = pg_query_params($this->conn, $sqlDetails, [$ticketId]);
        $details = $resDetails ? (pg_fetch_all($resDetails) ?: []) : [];

        $sqlDocs = "SELECT d.*, u.full_name AS uploaded_by_name
                    FROM documents d
                    LEFT JOIN users u ON d.uploaded_by = u.user_id
                    WHERE d.ticket_id = $1
                    ORDER BY d.uploaded_at DESC, d.document_id DESC";
        $resDocs = pg_query_params($this->conn, $sqlDocs, [$ticketId]);
        $documents = $resDocs ? (pg_fetch_all($resDocs) ?: []) : [];

        return [
            'ticket'         => $ticket,
            'root_ticket_id' => (int)$ticket['ticket_id'],
            'details'        => $details,
            'documents'      => $documents,
        ];
    }

    /**
     * OWNER phê duyệt phiếu đề nghị nhập (bảng requests -> 'Đã duyệt')
     */
    /**
     * Tính tổng sức chứa kho, tồn kho hiện tại và sức chứa còn trống
     */
    public function getWarehouseCapacityStats(): array
    {
        $rCap = pg_query(
            $this->conn,
            "SELECT COALESCE(SUM(COALESCE(total_tiers, 0) * COALESCE(slots_per_tier, 0) * COALESCE(max_capacity_per_slot, 0)), 0) AS total_capacity
             FROM shelves
             WHERE is_deleted = true"
        );
        $totalCap = $rCap ? (int)pg_fetch_result($rCap, 0, 'total_capacity') : 0;

        $rStk = pg_query($this->conn, "SELECT COALESCE(SUM(COALESCE(stock, 0)), 0) AS current_stock FROM product_variants");
        $curStock = $rStk ? (int)pg_fetch_result($rStk, 0, 'current_stock') : 0;

        return [
            'total_capacity'     => $totalCap,
            'current_stock'      => $curStock,
            'remaining_capacity' => max(0, $totalCap - $curStock),
        ];
    }

    public function approveTicket(int $requestId, int $ownerId, ?array $docData = null, string $note = '', ?int $accountantId = null): bool
    {
        pg_query($this->conn, 'BEGIN');
        try {
            $sqlUpd = "UPDATE requests
                       SET status = 'Đã duyệt',
                           approved_id = $1,
                           approved_at = CURRENT_TIMESTAMP,
                           note = CASE WHEN $2 <> '' THEN COALESCE(note || E'\n', '') || $2 ELSE note END
                       WHERE request_id = $3 AND is_deleted = false AND status IN ('Chờ duyệt', 'Đang xử lý')
                       RETURNING request_type";
            $resUpd = pg_query_params($this->conn, $sqlUpd, [$ownerId, $note, $requestId]);
            if (!$resUpd || pg_num_rows($resUpd) === 0) {
                pg_query($this->conn, 'ROLLBACK');
                return false;
            }
            $reqType = pg_fetch_result($resUpd, 0, 'request_type');
            // Kiểm tra sức chứa kho khi Chủ duyệt phiếu đề nghị NHẬP
            if ($reqType === 'IMPORT') {
                $rSumReq = pg_query_params($this->conn, "SELECT COALESCE(SUM(quantity), 0) AS total_qty FROM request_details WHERE request_id = $1", [$requestId]);
                $totalReqQty = $rSumReq ? (int)pg_fetch_result($rSumReq, 0, 'total_qty') : 0;
                $cap = $this->getWarehouseCapacityStats();
                if ($cap['total_capacity'] > 0 && $totalReqQty > $cap['remaining_capacity']) {
                    pg_query($this->conn, 'ROLLBACK');
                    return false;
                }
            }
            // Giữ tồn kho (reserved_stock) NGAY KHI phiếu đề nghị xuất được Chủ cửa hàng phê duyệt
            if ($reqType === 'EXPORT') {
                $rDet = pg_query_params($this->conn, "SELECT variant_id, quantity FROM request_details WHERE request_id = $1", [$requestId]);
                $items = $rDet ? (pg_fetch_all($rDet) ?: []) : [];
                foreach ($items as $it) {
                    $vid = (int)$it['variant_id'];
                    $qty = (int)$it['quantity'];
                    if ($vid <= 0 || $qty <= 0) continue;
                    $rStk = pg_query_params(
                        $this->conn,
                        "SELECT stock, COALESCE(reserved_stock, 0) AS reserved_stock FROM product_variants WHERE variant_id = $1 FOR UPDATE",
                        [$vid]
                    );
                    $row = $rStk ? pg_fetch_assoc($rStk) : null;
                    $avail = $row ? ((int)$row['stock'] - (int)$row['reserved_stock']) : 0;
                    if (!$row || $qty > $avail) {
                        pg_query($this->conn, 'ROLLBACK');
                        return false;
                    }
                    pg_query_params(
                        $this->conn,
                        "UPDATE product_variants SET reserved_stock = COALESCE(reserved_stock, 0) + $1 WHERE variant_id = $2",
                        [$qty, $vid]
                    );
                }
            }
            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return false;
        }
    }

    /**
     * OWNER không phê duyệt phiếu đề nghị nhập/xuất (bảng requests -> 'Từ chối duyệt')
     */
    public function rejectTicket(int $requestId, int $ownerId, string $reason = ''): bool
    {
        $noteAppend = $reason !== '' ? '[Từ chối duyệt] ' . $reason : '[Từ chối duyệt]';
        $sql = "UPDATE requests
                SET status = 'Từ chối duyệt',
                    approved_id = $1,
                    approved_at = CURRENT_TIMESTAMP,
                    note = CASE WHEN note IS NULL OR note = '' THEN $2 ELSE note || E'\n' || $2 END
                WHERE request_id = $3 AND is_deleted = false AND status IN ('Chờ duyệt', 'Đang xử lý')";
        $res = pg_query_params($this->conn, $sql, [$ownerId, $noteAppend, $requestId]);
        return $res && pg_affected_rows($res) > 0;
    }

    /**
     * Khi OWNER mở xem phiếu đề nghị đang 'Chờ duyệt' -> chuyển sang 'Đang xử lý' để khóa sửa/xóa
     */
    public function markRequestInReview(int $requestId): bool
    {
        $res = pg_query_params(
            $this->conn,
            "UPDATE requests SET status = 'Đang xử lý' WHERE request_id = $1 AND is_deleted = false AND status = 'Chờ duyệt'",
            [$requestId]
        );
        return $res && pg_affected_rows($res) > 0;
    }

    /**
     * Sinh mã phiếu chi tự động: PC-YYYYMMDD-XXX
     */
    public function generatePaymentCode(): string
    {
        $prefix = 'PC-' . date('Ymd') . '-';
        $res = pg_query_params($this->conn, "SELECT COUNT(*) AS cnt FROM payment_records WHERE payment_code LIKE $1", [$prefix . '%']);
        $row = $res ? pg_fetch_assoc($res) : ['cnt' => 0];
        $next = (int)$row['cnt'] + 1;
        return $prefix . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * ACCOUNTANT lập phiếu chi và ghi nhận công nợ -> chuyển trạng thái phiếu thành 'Chờ nhập hàng'
     */
    public function createPaymentRecord(int $ticketId, int $accountantId, array $data, ?array $docData = null): bool
    {
        pg_query($this->conn, 'BEGIN');
        try {
            // Kiểm tra phiếu là phiếu gốc và đang ở trạng thái Đã duyệt (hoặc Chờ nhập hàng nếu thanh toán bổ sung)
            $resTk = pg_query_params(
                $this->conn,
                "SELECT ticket_id, parent_ticket_id, supplier_id, supplier_name, status FROM tickets WHERE ticket_id = $1 AND is_deleted = false LIMIT 1",
                [$ticketId]
            );
            $tk = $resTk ? pg_fetch_assoc($resTk) : null;
            if (!$tk || !empty($tk['parent_ticket_id'])) {
                throw new Exception('Phiếu nhập bù không được tạo phiếu chi mới.');
            }
            if (!in_array($tk['status'], ['Chờ lệnh chi', 'Từ chối chi'], true)) {
                throw new Exception('Chỉ tạo lệnh chi cho phiếu đang ở trạng thái Chờ lệnh chi hoặc Từ chối chi.');
            }

            $paymentCode = $this->generatePaymentCode();
            $supplierId = !empty($tk['supplier_id']) ? (int)$tk['supplier_id'] : null;
            $supplierName = trim($data['supplier_name'] ?? '') ?: ($tk['supplier_name'] ?? 'Chưa rõ');
            $payerUnit = trim($data['payer_unit'] ?? '') ?: 'Cửa hàng Giày';
            $payerAddress = trim($data['payer_address'] ?? '') ?: '12 Nguyễn Văn Bảo, phường Hạnh Thông, TP.HCM';
            $receiverAddress = trim($data['receiver_address'] ?? '');
            $paymentType = trim($data['payment_type'] ?? '') ?: 'Thanh toán cho nhà cung cấp';

            $sqlPay = "INSERT INTO payment_records
                           (ticket_id, payment_code, payment_date, payer_unit, payer_address, supplier_id, supplier_name, receiver_address, payment_type, amount, bank_reference, status, created_by, note)
                       VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, NULL, 'Chờ duyệt chi', $11, $12)";
            $resPay = pg_query_params($this->conn, $sqlPay, [
                $ticketId,
                $paymentCode,
                $data['payment_date'],
                $payerUnit,
                $payerAddress,
                $supplierId,
                $supplierName,
                $receiverAddress,
                $paymentType,
                (float)$data['amount'],
                $accountantId,
                trim($data['note'] ?? ''),
            ]);
            if (!$resPay) {
                throw new Exception('Lỗi lưu lệnh chi.');
            }

            pg_query_params($this->conn, "UPDATE tickets SET status = 'Chờ duyệt chi' WHERE ticket_id = $1", [$ticketId]);

            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            error_log('createPaymentRecord error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lấy danh sách Phiếu chi tiền cho Chủ cửa hàng duyệt (phân loại trong trang Duyệt phiếu)
     */
    public function getPaymentRecordsForOwner(string $filterStatus = '', string $search = ''): array
    {
        $conditions = [
            "t.ticket_type = 'IMPORT'",
            "t.is_deleted = false",
            "t.parent_ticket_id IS NULL",
            "t.status NOT IN ('Chờ duyệt', 'Từ chối duyệt')"
        ];
        $params = [];
        $pIdx = 1;
        if ($filterStatus !== '') {
            $conditions[] = "COALESCE(pr.status, t.status) = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }
        if ($search !== '') {
            $conditions[] = "(COALESCE(pr.payment_code, '') ILIKE \${$pIdx} OR t.ticket_code ILIKE \${$pIdx} OR COALESCE(t.request_code, '') ILIKE \${$pIdx} OR COALESCE(pr.supplier_name, t.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
                    pr.payment_id,
                    pr.payment_code,
                    pr.payment_date,
                    pr.payer_unit,
                    pr.payer_address,
                    pr.receiver_address,
                    pr.payment_type,
                    pr.amount,
                    pr.bank_reference,
                    pr.note,
                    COALESCE(pr.status, t.status) AS status,
                    COALESCE(pr.supplier_name, t.supplier_name) AS supplier_name,
                    t.ticket_id,
                    COALESCE(t.request_code, t.ticket_code) AS ticket_code,
                    COALESCE(u_cr.full_name, u_acc.full_name) AS created_by_name,
                    u_ap.full_name AS approved_by_name,
                    (SELECT d.file_name FROM documents d WHERE d.ticket_id = t.ticket_id AND d.document_type = 'HOA_DON_NHAP_HANG' ORDER BY d.uploaded_at DESC LIMIT 1) AS invoice_file_name,
                    (SELECT d.file_path FROM documents d WHERE d.ticket_id = t.ticket_id AND d.document_type = 'HOA_DON_NHAP_HANG' ORDER BY d.uploaded_at DESC LIMIT 1) AS invoice_file_path,
                    (SELECT d.file_name FROM documents d WHERE d.ticket_id = t.ticket_id AND d.document_type = 'CHUNG_TU_THANH_TOAN' ORDER BY d.uploaded_at DESC LIMIT 1) AS proof_file_name,
                    (SELECT d.file_path FROM documents d WHERE d.ticket_id = t.ticket_id AND d.document_type = 'CHUNG_TU_THANH_TOAN' ORDER BY d.uploaded_at DESC LIMIT 1) AS proof_file_path
                FROM tickets t
                LEFT JOIN LATERAL (
                    SELECT * FROM payment_records p2 WHERE p2.ticket_id = t.ticket_id ORDER BY p2.payment_id DESC LIMIT 1
                ) pr ON true
                LEFT JOIN users u_cr ON pr.created_by = u_cr.user_id
                LEFT JOIN users u_acc ON t.accountant_id = u_acc.user_id
                LEFT JOIN users u_ap ON pr.approved_id = u_ap.user_id
                WHERE {$whereSql}
                ORDER BY COALESCE(pr.created_at, t.approved_at, t.created_at) DESC, t.ticket_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Đếm số phiếu đề nghị chờ OWNER duyệt
     */
    public function getOwnerPendingCounts(): array
    {
        $r1 = pg_query($this->conn, "SELECT COUNT(*) AS c FROM requests WHERE request_type = 'IMPORT' AND is_deleted = false AND status = 'Chờ duyệt'");
        return [
            'import'  => $r1 ? (int)pg_fetch_result($r1, 0, 'c') : 0,
            'payment' => 0,
        ];
    }

    /**
     * OWNER duyệt / không duyệt phiếu chi tiền
     * - Duyệt: chuyển payment_records.status -> 'Chờ cập nhật chứng từ'
     * - Không duyệt: chuyển payment_records.status -> 'Không duyệt'
     */
    public function reviewPaymentRecord(int $paymentId, int $ownerId, bool $approve, string $note = ''): bool
    {
        $newStatus = $approve ? 'Chờ cập nhật chứng từ' : 'Từ chối chi';
        $noteAppend = trim($note) !== '' ? (($approve ? '[Duyệt chi] ' : '[Từ chối chi] ') . trim($note)) : '';
        $sql = "UPDATE payment_records
                SET status = $1,
                    approved_id = $2,
                    approved_at = CURRENT_TIMESTAMP,
                    note = CASE WHEN $3 <> '' THEN CASE WHEN note IS NULL OR note = '' THEN $3 ELSE note || E'\n' || $3 END ELSE note END
                WHERE payment_id = $4 AND status IN ('Chờ duyệt chi', 'Từ chối chi')
                RETURNING ticket_id";
        $res = pg_query_params($this->conn, $sql, [$newStatus, $ownerId, $noteAppend, $paymentId]);
        if ($res && ($row = pg_fetch_assoc($res))) {
            $ticketNewStatus = $approve ? 'Chờ cập nhật chứng từ' : 'Từ chối chi';
            pg_query_params(
                $this->conn,
                "UPDATE tickets SET status = $1 WHERE ticket_id = $2",
                [$ticketNewStatus, (int)$row['ticket_id']]
            );
            return true;
        }
        return false;
    }

    /**
     * ACCOUNTANT cập nhật Mã giao dịch ngân hàng & Chứng từ chuyển khoản sau khi OWNER duyệt phiếu chi
     * -> payment_records.status = 'Đã thanh toán' & tickets.status = 'Chờ nhập hàng'
     */
    public function updatePaymentProof(int $paymentId, int $accountantId, string $bankReference, array $docData): bool
    {
        pg_query($this->conn, 'BEGIN');
        try {
            $resPr = pg_query_params(
                $this->conn,
                "SELECT payment_id, ticket_id, payment_code, status FROM payment_records WHERE payment_id = $1 LIMIT 1",
                [$paymentId]
            );
            $pr = $resPr ? pg_fetch_assoc($resPr) : null;
            if (!$pr || $pr['status'] !== 'Chờ cập nhật chứng từ') {
                throw new Exception('Phiếu chi chưa ở trạng thái Chờ cập nhật chứng từ.');
            }

            $resUpdPay = pg_query_params(
                $this->conn,
                "UPDATE payment_records SET bank_reference = $1, status = 'Đã thanh toán' WHERE payment_id = $2",
                [trim($bankReference), $paymentId]
            );
            if (!$resUpdPay) {
                throw new Exception('Lỗi cập nhật mã giao dịch ngân hàng.');
            }

            $resDoc = pg_query_params(
                $this->conn,
                "INSERT INTO documents (ticket_id, document_type, document_code, file_name, file_path, uploaded_by, note)
                 VALUES ($1, 'CHUNG_TU_THANH_TOAN', $2, $3, $4, $5, $6)",
                [
                    (int)$pr['ticket_id'],
                    $pr['payment_code'],
                    $docData['file_name'],
                    $docData['file_path'],
                    $accountantId,
                    'Chứng từ chuyển khoản cho ' . $pr['payment_code'],
                ]
            );
            if (!$resDoc) {
                throw new Exception('Lỗi lưu file chứng từ chuyển khoản.');
            }

            // Chuyển phiếu nhập sang Đã thanh toán (để Quản lý chọn tạo phiếu nhập kho -> Chờ nhập hàng)
            pg_query_params(
                $this->conn,
                "UPDATE tickets SET status = 'Đã thanh toán' WHERE ticket_id = $1 AND status IN ('Chờ cập nhật chứng từ', 'Chờ duyệt chi', 'Chờ lệnh chi')",
                [(int)$pr['ticket_id']]
            );

            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            error_log('updatePaymentProof error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * ACCOUNTANT xác nhận đối soát chứng từ (Khớp -> Đã hoàn thành cả phiếu gốc & phiếu bù; Có sai lệch -> Có sai lệch)
     */
    public function submitReconciliation(int $rootTicketId, int $accountantId, string $result, string $note = ''): array
    {
        if (!in_array($result, ['Khớp', 'Có sai lệch'], true)) {
            return ['status' => 'error', 'message' => 'Kết quả đối soát không hợp lệ.'];
        }

        $bundle = $this->getFullTicketBundle($rootTicketId);
        if (!$bundle) {
            return ['status' => 'error', 'message' => 'Không tìm thấy phiếu nhập.'];
        }

        if ($result === 'Khớp' && !$bundle['all_matched']) {
            return ['status' => 'error', 'message' => 'Số lượng thực nhận theo từng biến thể chưa khớp hoàn toàn với hóa đơn gốc, không thể xác nhận Khớp!'];
        }

        pg_query($this->conn, 'BEGIN');
        try {
            $sqlRec = "INSERT INTO reconciliation_records (ticket_id, reconciled_by, result, note)
                       VALUES ($1, $2, $3, $4)";
            $resRec = pg_query_params($this->conn, $sqlRec, [$rootTicketId, $accountantId, $result, $note]);
            if (!$resRec) {
                throw new Exception('Lỗi lưu kết quả đối soát.');
            }

            $newStatus = ($result === 'Khớp') ? 'Đã hoàn thành' : 'Có sai lệch';
            $resUpdRoot = pg_query_params($this->conn, "UPDATE tickets SET status = $1 WHERE ticket_id = $2", [$newStatus, $rootTicketId]);
            if (!$resUpdRoot) {
                throw new Exception('Lỗi cập nhật trạng thái phiếu gốc.');
            }

            // Nếu Khớp -> chuyển luôn các phiếu nhập bù liên quan sang Đã hoàn thành
            if ($result === 'Khớp') {
                pg_query_params(
                    $this->conn,
                    "UPDATE tickets SET status = 'Đã hoàn thành' WHERE parent_ticket_id = $1 AND is_deleted = false",
                    [$rootTicketId]
                );
            }

            pg_query($this->conn, 'COMMIT');
            return ['status' => 'success', 'message' => $result === 'Khớp' ? 'Đã xác nhận khớp và hoàn thành phiếu!' : 'Đã ghi nhận sai lệch và chuyển về Chủ cửa hàng!'];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Tạo phiếu nhập bù từ phiếu gốc đang có trạng thái 'Có sai lệch'
     * - Tự động tính số lượng còn thiếu theo từng biến thể
     * - Kế thừa supplier_name, parent_ticket_id, liên kết hóa đơn & phiếu chi gốc (0 đồng, không tạo phiếu chi mới)
     * - Cho phép chọn nhân viên nhận hàng linh hoạt
     * - Trạng thái ban đầu của phiếu nhập bù: 'Chờ nhập hàng' (vì đã thanh toán đợt 1)
     */
    public function createSupplementaryTicket(int $parentTicketId, int $creatorId, int $staffId, string $note = ''): array
    {
        $bundle = $this->getFullTicketBundle($parentTicketId);
        if (!$bundle) {
            return ['status' => 'error', 'message' => 'Không tìm thấy phiếu gốc.'];
        }

        $parent = $bundle['ticket'];
        if (!empty($parent['parent_ticket_id'])) {
            return ['status' => 'error', 'message' => 'Chỉ tạo phiếu nhập bù từ phiếu nhập gốc.'];
        }
        if ($parent['status'] !== 'Có sai lệch') {
            return ['status' => 'error', 'message' => 'Chỉ tạo phiếu nhập bù khi phiếu gốc đang ở trạng thái Có sai lệch.'];
        }

        // Lọc các biến thể còn thiếu
        $missingItems = [];
        foreach ($bundle['reconciliation_summary'] as $row) {
            if ($row['missing_qty'] > 0) {
                $missingItems[] = $row;
            }
        }
        if (empty($missingItems)) {
            return ['status' => 'error', 'message' => 'Không còn sản phẩm nào thiếu để tạo phiếu nhập bù.'];
        }

        pg_query($this->conn, 'BEGIN');
        try {
            $childCount = count($bundle['child_tickets']) + 1;
            $newTicketCode = $parent['ticket_code'] . '-BU' . $childCount;
            $batchCode = ($parent['batch_code'] ?: 'LO') . '-BU' . $childCount;

            $sqlIns = "INSERT INTO tickets
                           (ticket_code, ticket_type, status, manager_id, staff_id, batch_code, supplier_id, supplier_name, parent_ticket_id, approved_id, approved_at, note)
                       VALUES ($1, 'IMPORT', 'Chờ nhập hàng', $2, $3, $4, $5, $6, $7, $8, $9, $10)
                       RETURNING ticket_id";
            $resIns = pg_query_params($this->conn, $sqlIns, [
                $newTicketCode,
                $creatorId,
                $staffId,
                $batchCode,
                !empty($parent['supplier_id']) ? (int)$parent['supplier_id'] : null,
                $parent['supplier_name'],
                $parentTicketId,
                $parent['approved_id'],
                $parent['approved_at'],
                $note !== '' ? $note : ('Phiếu nhập bù đợt ' . ($childCount + 1) . ' từ ' . $parent['ticket_code'] . ' (Thanh toán: 0 đồng)'),
            ]);
            if (!$resIns) {
                throw new Exception('Lỗi tạo phiếu nhập bù.');
            }
            $newRow = pg_fetch_assoc($resIns);
            $newTicketId = (int)$newRow['ticket_id'];

            $sqlDet = "INSERT INTO ticket_details (ticket_id, variant_id, quantity, processed_qty) VALUES ($1, $2, $3, 0)";
            foreach ($missingItems as $m) {
                $resDet = pg_query_params($this->conn, $sqlDet, [$newTicketId, (int)$m['variant_id'], (int)$m['missing_qty']]);
                if (!$resDet) {
                    throw new Exception('Lỗi lưu chi tiết phiếu nhập bù.');
                }
            }

            pg_query($this->conn, 'COMMIT');
            return [
                'status' => 'success',
                'message' => "Đã tạo phiếu nhập bù {$newTicketCode} (0 đồng) thành công!",
                'ticket_id' => $newTicketId,
                'ticket_code' => $newTicketCode,
            ];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Sinh mã Đơn mua hàng tự động: PO-YYMMDD-0001
     */
    public function generatePurchaseOrderCode(): string
    {
        $prefix = 'PO-' . date('ymd') . '-';
        $res = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(order_code, $1, '')::integer), 0) + 1 AS next_id FROM purchase_orders WHERE order_code ~ ('^' || $1 || '[0-9]+$')",
            [$prefix]
        );
        $row = $res ? pg_fetch_assoc($res) : ['next_id' => 1];
        return $prefix . str_pad((string)($row['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Khởi tạo Đơn mua hàng từ Phiếu đề nghị nhập đã được Chủ cửa hàng duyệt
     */
    /**
     * Sinh mã phiếu đề nghị nhập: DNPN-yymmdd-0001
     */
    public function generateImportRequestCode(): string
    {
        $prefix = 'DNPN-' . date('ymd') . '-';
        $res = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(request_code, $1, '')::integer), 0) + 1 AS next_id FROM requests WHERE request_code ~ ('^' || $1 || '[0-9]+$')",
            [$prefix]
        );
        $row = $res ? pg_fetch_assoc($res) : ['next_id' => 1];
        return $prefix . str_pad((string)($row['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tạo mới Phiếu đề nghị nhập vào bảng import_requests + import_request_details
     */
    public function createImportRequest(
        string $requestCode,
        int $managerId,
        ?int $supplierId,
        string $supplierName,
        ?int $approvedId,
        string $note,
        array $details,
        string $buyerUnit = 'Cửa hàng Giày',
        string $buyerAddress = '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM'
    ) {
        if (empty($details)) return false;
        // Cộng dồn số lượng nếu cùng variant_id xuất hiện nhiều dòng
        $mergedDetails = [];
        foreach ($details as $it) {
            $vid = (int)($it['variant_id'] ?? 0);
            $qty = (int)($it['quantity'] ?? 0);
            if ($vid <= 0 || $qty <= 0) continue;
            $mergedDetails[$vid] = ($mergedDetails[$vid] ?? 0) + $qty;
        }
        if (empty($mergedDetails)) return false;

        // RÀNG BUỘC: Tất cả sản phẩm/biến thể trong phiếu đề nghị phải đã được gán giá nhập (> 0)
        foreach ($mergedDetails as $vid => $qty) {
            $rCheckP = pg_query_params(
                $this->conn,
                "SELECT COALESCE(pv.import_price, 0) AS p, pv.sku, p.product_name
                 FROM product_variants pv
                 JOIN products p ON pv.product_id = p.product_id
                 WHERE pv.variant_id = $1 LIMIT 1",
                [$vid]
            );
            $pRow = $rCheckP ? pg_fetch_assoc($rCheckP) : null;
            if (!$pRow || (float)$pRow['p'] <= 0) {
                $lbl = $pRow ? ($pRow['product_name'] . ' (' . ($pRow['sku'] ?: ('#' . $vid)) . ')') : ('#' . $vid);
                return "Sản phẩm {$lbl} chưa được gán giá nhập! Vui lòng vào Quản lý giá sản phẩm để thiết lập giá trước khi tạo phiếu đề nghị.";
            }
        }
        pg_query($this->conn, 'BEGIN');
        try {
            if (!empty($supplierId) && trim($supplierName) === '') {
                $rS = pg_query_params($this->conn, "SELECT supplier_name FROM suppliers WHERE supplier_id = $1 LIMIT 1", [(int)$supplierId]);
                if ($rS && ($sr = pg_fetch_assoc($rS))) {
                    $supplierName = $sr['supplier_name'];
                }
            }
            $resIns = pg_query_params(
                $this->conn,
                "INSERT INTO requests (request_code, request_type, supplier_id, supplier_name, manager_id, approved_id, status, note, buyer_unit, buyer_address)
                 VALUES ($1, 'IMPORT', $2, $3, $4, $5, 'Chờ duyệt', $6, $7, $8)
                 RETURNING request_id",
                [
                    $requestCode,
                    !empty($supplierId) ? (int)$supplierId : null,
                    $supplierName,
                    $managerId,
                    !empty($approvedId) ? (int)$approvedId : null,
                    $note,
                    trim($buyerUnit) !== '' ? trim($buyerUnit) : 'Cửa hàng Giày',
                    trim($buyerAddress) !== '' ? trim($buyerAddress) : '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM',
                ]
            );
            if (!$resIns) throw new Exception('Không thể tạo phiếu đề nghị.');
            $requestId = (int)pg_fetch_result($resIns, 0, 'request_id');

            foreach ($mergedDetails as $vid => $qty) {
                $rPrice = pg_query_params($this->conn, "SELECT COALESCE(import_price, 0) AS p FROM product_variants WHERE variant_id = $1", [$vid]);
                $unitPrice = $rPrice ? (float)pg_fetch_result($rPrice, 0, 'p') : 0;
                $resD = pg_query_params(
                    $this->conn,
                    "INSERT INTO request_details (request_id, variant_id, quantity, unit_price) VALUES ($1, $2, $3, $4)",
                    [$requestId, $vid, $qty, $unitPrice]
                );
                if (!$resD) throw new Exception('Lỗi lưu chi tiết đề nghị.');
            }
            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            error_log('createImportRequest error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cập nhật Phiếu đề nghị nhập (chỉ khi đang 'Chờ duyệt') — cho phép sửa người duyệt, ghi chú và sản phẩm bên trong
     */
    public function updateImportRequest(int $requestId, ?int $approvedId, string $note, array $details, ?string $buyerUnit = null, ?string $buyerAddress = null): array
    {
        $rStatus = pg_query_params($this->conn, "SELECT status FROM requests WHERE request_id = $1 AND is_deleted = false LIMIT 1", [$requestId]);
        $curStatus = $rStatus && pg_num_rows($rStatus) > 0 ? pg_fetch_result($rStatus, 0, 'status') : null;
        if ($curStatus !== 'Chờ duyệt') {
            return ['status' => 'error', 'message' => 'Chỉ được phép chỉnh sửa phiếu đề nghị khi đang ở trạng thái Chờ duyệt!'];
        }

        $mergedDetails = [];
        foreach ($details as $it) {
            $vid = (int)($it['variant_id'] ?? 0);
            $qty = (int)($it['quantity'] ?? 0);
            if ($vid <= 0 || $qty <= 0) continue;
            $mergedDetails[$vid] = ($mergedDetails[$vid] ?? 0) + $qty;
        }
        if (empty($mergedDetails)) {
            return ['status' => 'error', 'message' => 'Phiếu đề nghị phải có ít nhất 1 sản phẩm với số lượng > 0!'];
        }

        foreach ($mergedDetails as $vid => $qty) {
            $rP = pg_query_params($this->conn, "SELECT COALESCE(import_price, 0) AS p FROM product_variants WHERE variant_id = $1", [$vid]);
            if (!$rP || (float)pg_fetch_result($rP, 0, 'p') <= 0) {
                return ['status' => 'error', 'message' => "Biến thể #{$vid} chưa được gán giá nhập (> 0 đ)!"];
            }
        }

        pg_query($this->conn, 'BEGIN');
        try {
            $resUpd = pg_query_params(
                $this->conn,
                "UPDATE requests
                 SET approved_id = $1,
                     note = $2,
                     buyer_unit = COALESCE($3, buyer_unit),
                     buyer_address = COALESCE($4, buyer_address)
                 WHERE request_id = $5 AND status = 'Chờ duyệt' AND is_deleted = false",
                [
                    !empty($approvedId) ? (int)$approvedId : null,
                    $note,
                    $buyerUnit !== null ? (trim($buyerUnit) !== '' ? trim($buyerUnit) : 'Cửa hàng Giày') : null,
                    $buyerAddress !== null ? (trim($buyerAddress) !== '' ? trim($buyerAddress) : '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM') : null,
                    $requestId,
                ]
            );
            if (!$resUpd || pg_affected_rows($resUpd) === 0) {
                throw new Exception('Phiếu đề nghị đã chuyển trạng thái, không thể chỉnh sửa!');
            }
            pg_query_params($this->conn, "DELETE FROM request_details WHERE request_id = $1", [$requestId]);
            foreach ($mergedDetails as $vid => $qty) {
                $rPrice = pg_query_params($this->conn, "SELECT COALESCE(import_price, 0) AS p FROM product_variants WHERE variant_id = $1", [$vid]);
                $unitPrice = $rPrice ? (float)pg_fetch_result($rPrice, 0, 'p') : 0;
                $resD = pg_query_params(
                    $this->conn,
                    "INSERT INTO request_details (request_id, variant_id, quantity, unit_price) VALUES ($1, $2, $3, $4)",
                    [$requestId, $vid, $qty, $unitPrice]
                );
                if (!$resD) throw new Exception('Lỗi cập nhật chi tiết sản phẩm.');
            }
            pg_query($this->conn, 'COMMIT');
            return ['status' => 'success', 'message' => 'Đã cập nhật phiếu đề nghị thành công!'];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Xóa mềm phiếu đề nghị nhập (chỉ khi Chờ duyệt)
     */
    public function deleteImportRequest(int $requestId): bool
    {
        $res = pg_query_params(
            $this->conn,
            "UPDATE requests SET is_deleted = true WHERE request_id = $1 AND status = 'Chờ duyệt'",
            [$requestId]
        );
        return $res && pg_affected_rows($res) > 0;
    }

    /**
     * Lấy danh sách Phiếu đề nghị nhập (cho Quản lý & Chủ cửa hàng)
     */
    public function getImportRequests(
        string $filterStatus = '',
        string $search = '',
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $managerId = null
    ): array {
        $conditions = ["ir.is_deleted = false", "ir.request_type = 'IMPORT'"];
        $params = [];
        $pIdx = 1;

        if ($filterStatus !== '') {
            $conditions[] = "ir.status = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }
        if ($search !== '') {
            $conditions[] = "(ir.request_code ILIKE \${$pIdx} OR COALESCE(ir.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if (!empty($startDate)) {
            $conditions[] = "DATE(ir.created_at) >= \${$pIdx}";
            $params[] = $startDate;
            $pIdx++;
        }
        if (!empty($endDate)) {
            $conditions[] = "DATE(ir.created_at) <= \${$pIdx}";
            $params[] = $endDate;
            $pIdx++;
        }
        if (!empty($managerId)) {
            $conditions[] = "ir.manager_id = \${$pIdx}";
            $params[] = $managerId;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
                    ir.*,
                    ir.request_id AS ticket_id,
                    ir.request_code AS ticket_code,
                    u_mgr.full_name AS manager_name,
                    u_app.full_name AS approved_by_name,
                    sup.address AS supplier_address,
                    po.order_id,
                    po.order_code
                FROM requests ir
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_app ON ir.approved_id = u_app.user_id
                LEFT JOIN suppliers sup ON ir.supplier_id = sup.supplier_id
                LEFT JOIN purchase_orders po ON po.request_id = ir.request_id
                WHERE {$whereSql}
                ORDER BY ir.created_at DESC, ir.request_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy đầy đủ chi tiết 1 Phiếu đề nghị nhập (kèm sản phẩm & đơn mua hàng nếu có)
     */
    public function getFullRequestBundle(int $requestId): ?array
    {
        $sql = "SELECT
                    ir.*,
                    ir.request_id AS ticket_id,
                    ir.request_code AS ticket_code,
                    u_mgr.full_name AS manager_name,
                    u_app.full_name AS approved_by_name,
                    sup.address AS supplier_address
                FROM requests ir
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_app ON ir.approved_id = u_app.user_id
                LEFT JOIN suppliers sup ON ir.supplier_id = sup.supplier_id
                WHERE ir.request_id = $1 AND ir.is_deleted = false
                LIMIT 1";
        $res = pg_query_params($this->conn, $sql, [$requestId]);
        $req = $res ? pg_fetch_assoc($res) : null;
        if (!$req) return null;

        $sqlDetails = "SELECT
                            d.detail_id, d.request_id, d.variant_id, d.quantity, d.supplier_id,
                            COALESCE(sup_d.supplier_name, '') AS supplier_name,
                            COALESCE(d.unit_price, pv.import_price, 0) AS import_price,
                            pv.sku, pv.color, pv.size,
                            COALESCE(pv.stock, 0) AS stock,
                            COALESCE(pv.reserved_stock, 0) AS reserved_stock,
                            GREATEST(0, COALESCE(pv.stock, 0) - COALESCE(pv.reserved_stock, 0)) AS available_stock,
                            p.product_id, p.product_name, p.product_image,
                            c.category_name AS brand
                       FROM request_details d
                       JOIN product_variants pv ON d.variant_id = pv.variant_id
                       JOIN products p ON pv.product_id = p.product_id
                       JOIN categories c ON p.category_id = c.category_id
                       LEFT JOIN suppliers sup_d ON d.supplier_id = sup_d.supplier_id
                       WHERE d.request_id = $1
                       ORDER BY d.detail_id ASC";
        $resDetails = pg_query_params($this->conn, $sqlDetails, [$requestId]);
        $details = $resDetails ? (pg_fetch_all($resDetails) ?: []) : [];

        $resPo = pg_query_params(
            $this->conn,
            "SELECT po.*, u_cr.full_name AS created_by_name, u_st.full_name AS staff_name
             FROM purchase_orders po
             LEFT JOIN users u_cr ON po.created_by = u_cr.user_id
             LEFT JOIN users u_st ON po.staff_id = u_st.user_id
             WHERE po.request_id = $1 LIMIT 1",
            [$requestId]
        );
        $po = $resPo ? (pg_fetch_assoc($resPo) ?: null) : null;

        return [
            'ticket'             => $req,
            'request'            => $req,
            'details'            => $details,
            'documents'          => [],
            'purchase_order'     => $po,
            'warehouse_capacity' => $this->getWarehouseCapacityStats(),
        ];
    }

    /**
     * Lấy đầy đủ chi tiết 1 Đơn mua hàng theo order_id
     */
    public function getFullPurchaseOrderBundle(int $orderId): ?array
    {
        $sql = "SELECT
                    po.*,
                    ir.request_code,
                    ir.note AS request_note,
                    ir.approved_at,
                    ir.buyer_unit,
                    ir.buyer_address,
                    u_cr.full_name AS created_by_name,
                    u_mgr.full_name AS manager_name,
                    u_ap.full_name AS approved_by_name,
                    u_st.full_name AS staff_name,
                    t.ticket_id,
                    t.ticket_code,
                    t.status AS ticket_status
                FROM purchase_orders po
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN users u_cr ON po.created_by = u_cr.user_id
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_ap ON ir.approved_id = u_ap.user_id
                LEFT JOIN users u_st ON po.staff_id = u_st.user_id
                LEFT JOIN tickets t ON t.order_id = po.order_id AND t.is_deleted = false
                WHERE po.order_id = $1
                LIMIT 1";
        $res = pg_query_params($this->conn, $sql, [$orderId]);
        $po = $res ? pg_fetch_assoc($res) : null;
        if (!$po) return null;

        $details = [];
        if (!empty($po['request_id'])) {
            $sqlD = "SELECT
                        d.detail_id, d.variant_id, d.quantity, d.supplier_id,
                        COALESCE(sup_d.supplier_name, '') AS supplier_name,
                        COALESCE(d.unit_price, pv.import_price, 0) AS import_price,
                        pv.sku, pv.color, pv.size,
                        p.product_id, p.product_name, p.product_image,
                        c.category_name AS brand
                     FROM request_details d
                     JOIN product_variants pv ON d.variant_id = pv.variant_id
                     JOIN products p ON pv.product_id = p.product_id
                     JOIN categories c ON p.category_id = c.category_id
                     LEFT JOIN suppliers sup_d ON d.supplier_id = sup_d.supplier_id
                     WHERE d.request_id = $1
                     ORDER BY d.detail_id ASC";
            $resD = pg_query_params($this->conn, $sqlD, [(int)$po['request_id']]);
            $details = $resD ? (pg_fetch_all($resD) ?: []) : [];
        }

        return [
            'purchase_order' => $po,
            'ticket'         => [
                'ticket_id'        => $po['ticket_id'] ?? null,
                'ticket_code'      => $po['ticket_code'] ?? $po['request_code'],
                'request_code'     => $po['request_code'],
                'status'           => $po['ticket_status'] ?? '',
                'approved_by_name' => $po['approved_by_name'] ?? '-',
            ],
            'details'        => $details,
        ];
    }

    /**
     * Lấy danh sách Phiếu đề nghị nhập đã duyệt nhưng chưa có Đơn mua hàng
     */
    public function getApprovedRequestsWithoutPo(): array
    {
        $sql = "SELECT ir.request_id, ir.request_code, ir.supplier_name, ir.created_at
                FROM requests ir
                LEFT JOIN purchase_orders po ON po.request_id = ir.request_id
                WHERE ir.request_type = 'IMPORT'
                  AND ir.is_deleted = false
                  AND ir.status = 'Đã duyệt'
                  AND po.order_id IS NULL
                ORDER BY ir.created_at DESC, ir.request_id DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Lấy danh sách Đơn mua hàng đã tạo nhưng chưa có Phiếu nhập kho
     */
    public function getPurchaseOrdersWithoutTicket(): array
    {
        $sql = "SELECT po.order_id, po.order_code, po.supplier_name, po.total_amount, po.created_at, ir.request_code
                FROM purchase_orders po
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN tickets t ON t.order_id = po.order_id AND t.is_deleted = false
                WHERE t.ticket_id IS NULL AND po.status <> 'Đã tạo phiếu nhập'
                ORDER BY po.created_at DESC, po.order_id DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Khởi tạo Đơn mua hàng từ Phiếu đề nghị nhập (requests) đã được Chủ cửa hàng duyệt
     */
    public function createPurchaseOrderFromTicket(int $requestId, int $creatorId, int $staffId = 0, string $customNote = ''): array
    {
        $resReq = pg_query_params(
            $this->conn,
            "SELECT ir.*, s.address AS supplier_address
             FROM requests ir
             LEFT JOIN suppliers s ON ir.supplier_id = s.supplier_id
             WHERE ir.request_id = $1 AND ir.is_deleted = false LIMIT 1",
            [$requestId]
        );
        $req = $resReq ? pg_fetch_assoc($resReq) : null;
        if (!$req) {
            return ['status' => 'error', 'message' => 'Không tìm thấy phiếu đề nghị.'];
        }
        if ($req['status'] !== 'Đã duyệt') {
            return ['status' => 'error', 'message' => 'Chỉ khởi tạo đơn hàng sau khi Chủ cửa hàng đã duyệt phiếu đề nghị!'];
        }

        // Kiểm tra đã tạo đơn hàng chưa
        $resCheck = pg_query_params($this->conn, "SELECT order_code FROM purchase_orders WHERE request_id = $1 LIMIT 1", [$requestId]);
        if ($resCheck && ($ex = pg_fetch_assoc($resCheck))) {
            return ['status' => 'error', 'message' => 'Phiếu này đã được khởi tạo đơn hàng (' . $ex['order_code'] . ')!'];
        }

        // Tính tổng tiền từ request_details
        $resSum = pg_query_params(
            $this->conn,
            "SELECT COALESCE(SUM(d.quantity * COALESCE(d.unit_price, pv.import_price, 0)), 0) AS total_amt
             FROM request_details d
             JOIN product_variants pv ON d.variant_id = pv.variant_id
             WHERE d.request_id = $1",
            [$requestId]
        );
        $totalAmount = $resSum ? (float)pg_fetch_result($resSum, 0, 'total_amt') : 0;

        $orderCode = $this->generatePurchaseOrderCode();
        $resIns = pg_query_params(
            $this->conn,
            "INSERT INTO purchase_orders (order_code, request_id, supplier_id, supplier_name, supplier_address, staff_id, total_amount, status, created_by, note)
             VALUES ($1, $2, $3, $4, $5, $6, $7, 'Đã khởi tạo', $8, $9)
             RETURNING order_id",
            [
                $orderCode,
                $requestId,
                !empty($req['supplier_id']) ? (int)$req['supplier_id'] : null,
                $req['supplier_name'] ?? '',
                $req['supplier_address'] ?? '',
                $staffId > 0 ? $staffId : null,
                $totalAmount,
                $creatorId,
                $customNote !== '' ? $customNote : ($req['note'] ?? ''),
            ]
        );
        if (!$resIns) {
            return ['status' => 'error', 'message' => 'Lỗi khởi tạo đơn hàng.'];
        }
        return ['status' => 'success', 'message' => "Đã tạo đơn mua hàng {$orderCode} thành công!", 'order_code' => $orderCode];
    }

    /**
     * Kế toán tạo Phiếu nhập kho thực tế (bảng tickets + ticket_details) từ Đơn mua hàng + chỉ định nhân viên
     */
    public function createImportTicketFromPurchaseOrder(int $orderId, int $accountantId, int $staffId = 0, string $customNote = ''): array
    {
        if ($staffId <= 0) {
            return ['status' => 'error', 'message' => 'Vui lòng chỉ định nhân viên thực hiện phiếu nhập kho!'];
        }
        $resPo = pg_query_params(
            $this->conn,
            "SELECT po.*, ir.request_code, ir.manager_id,
                    (SELECT t.ticket_id FROM tickets t WHERE t.order_id = po.order_id AND t.is_deleted = false LIMIT 1) AS existing_ticket_id
             FROM purchase_orders po
             JOIN requests ir ON po.request_id = ir.request_id
             WHERE po.order_id = $1 LIMIT 1",
            [$orderId]
        );
        $po = $resPo ? pg_fetch_assoc($resPo) : null;
        if (!$po) {
            return ['status' => 'error', 'message' => 'Không tìm thấy đơn mua hàng tương ứng.'];
        }
        if (!empty($po['existing_ticket_id']) || $po['status'] === 'Đã tạo phiếu nhập') {
            return ['status' => 'error', 'message' => 'Đơn mua hàng này đã được tạo phiếu nhập kho rồi!'];
        }

        // Lấy chi tiết sản phẩm từ request_details
        $resItems = pg_query_params(
            $this->conn,
            "SELECT variant_id, quantity FROM request_details WHERE request_id = $1 ORDER BY detail_id ASC",
            [(int)$po['request_id']]
        );
        $items = $resItems ? (pg_fetch_all($resItems) ?: []) : [];
        if (empty($items)) {
            return ['status' => 'error', 'message' => 'Đơn mua hàng không có chi tiết sản phẩm.'];
        }

        // Sinh mã phiếu nhập kho PN-yymmdd-0001 và mã lô hàng LO-yymmdd-0001
        $pnPrefix = 'PN-' . date('ymd') . '-';
        $rPn = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(ticket_code, $1, '')::integer), 0) + 1 AS next_id FROM tickets WHERE ticket_code ~ ('^' || $1 || '[0-9]+$')",
            [$pnPrefix]
        );
        $ticketCode = $pnPrefix . str_pad((string)($rPn ? pg_fetch_result($rPn, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        $loPrefix = 'LO-' . date('ymd') . '-';
        $rLo = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(batch_code, $1, '')::integer), 0) + 1 AS next_id FROM tickets WHERE batch_code ~ ('^' || $1 || '[0-9]+$')",
            [$loPrefix]
        );
        $batchCode = $loPrefix . str_pad((string)($rLo ? pg_fetch_result($rLo, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        pg_query($this->conn, "BEGIN");
        try {
            $resTk = pg_query_params(
                $this->conn,
                "INSERT INTO tickets (ticket_code, batch_code, ticket_type, status, manager_id, staff_id, accountant_id, supplier_id, supplier_name, order_id, note)
                 VALUES ($1, $2, 'IMPORT', 'Chờ nhập hàng', $3, $4, $5, $6, $7, $8, $9)
                 RETURNING ticket_id",
                [
                    $ticketCode,
                    $batchCode,
                    !empty($po['manager_id']) ? (int)$po['manager_id'] : null,
                    $staffId,
                    $accountantId,
                    !empty($po['supplier_id']) ? (int)$po['supplier_id'] : null,
                    $po['supplier_name'] ?? '',
                    $orderId,
                    $customNote !== '' ? $customNote : ($po['note'] ?? ''),
                ]
            );
            if (!$resTk) throw new Exception('Không thể tạo phiếu nhập kho.');
            $newTicketId = (int)pg_fetch_result($resTk, 0, 'ticket_id');

            foreach ($items as $it) {
                $rDet = pg_query_params(
                    $this->conn,
                    "INSERT INTO ticket_details (ticket_id, variant_id, quantity, processed_qty) VALUES ($1, $2, $3, 0)",
                    [$newTicketId, (int)$it['variant_id'], (int)$it['quantity']]
                );
                if (!$rDet) throw new Exception('Lỗi sao chép chi tiết sản phẩm sang phiếu nhập kho.');
            }

            pg_query_params(
                $this->conn,
                "UPDATE purchase_orders SET status = 'Đã tạo phiếu nhập', staff_id = $1 WHERE order_id = $2",
                [$staffId, $orderId]
            );
            pg_query($this->conn, "COMMIT");
            return [
                'status'      => 'success',
                'message'     => "Đã tạo phiếu nhập kho ({$ticketCode}) thành công! Trạng thái: Chờ nhập hàng.",
                'ticket_id'   => $newTicketId,
                'staff_id'    => $staffId,
                'ticket_code' => $ticketCode,
            ];
        } catch (Exception $e) {
            pg_query($this->conn, "ROLLBACK");
            return ['status' => 'error', 'message' => 'Lỗi khi tạo phiếu nhập kho: ' . $e->getMessage()];
        }
    }

    /**
     * Lấy danh sách Đơn mua hàng (có lọc mã đơn/mã phiếu/NCC và khoảng ngày)
     */
    public function getPurchaseOrders(string $search = '', string $fromDate = '', string $toDate = '', string $filterStatus = ''): array
    {
        $conditions = ["1=1"];
        $params = [];
        $pIdx = 1;

        if ($search !== '') {
            $conditions[] = "(po.order_code ILIKE \${$pIdx} OR COALESCE(ir.request_code, '') ILIKE \${$pIdx} OR COALESCE(po.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($filterStatus !== '') {
            $conditions[] = "po.status = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(po.created_at) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(po.created_at) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT po.*,
                       COALESCE(ir.request_code, t.ticket_code, '') AS request_code,
                       t.ticket_code,
                       t.status AS ticket_status,
                       COALESCE(t.is_diff, false) AS is_diff,
                       u_cr.full_name AS created_by_name,
                       u_ap.full_name AS approved_by_name,
                       u_st.full_name AS staff_name
                FROM purchase_orders po
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN tickets t ON t.order_id = po.order_id AND t.is_deleted = false
                LEFT JOIN users u_cr ON po.created_by = u_cr.user_id
                LEFT JOIN users u_ap ON ir.approved_id = u_ap.user_id
                LEFT JOIN users u_st ON po.staff_id = u_st.user_id
                WHERE {$whereSql}
                ORDER BY po.created_at DESC, po.order_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    // =========================================================================
    // BIÊN BẢN KHO (warehouse_records & warehouse_record_details)
    // =========================================================================

    /**
     * Lấy danh sách phiếu nhập đang ở trạng thái 'Chờ lập biên bản' (chưa có biên bản nhập kho)
     */
    public function getTicketsWaitingForRecord(): array
    {
        $sql = "SELECT t.ticket_id, t.ticket_code, t.supplier_name, t.completed_at, u_st.full_name AS staff_name
                FROM tickets t
                LEFT JOIN warehouse_records wr ON wr.ticket_id = t.ticket_id AND wr.record_type = 'IMPORT'
                LEFT JOIN users u_st ON t.staff_id = u_st.user_id
                WHERE t.ticket_type = 'IMPORT'
                  AND t.is_deleted = false
                  AND t.status = 'Chờ lập biên bản'
                  AND wr.record_id IS NULL
                ORDER BY t.completed_at DESC, t.ticket_id DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Kế toán lập Biên bản nhập kho từ Phiếu nhập đã hoàn tất quét kho + đính kèm Hóa đơn mua hàng
     */
    public function createWarehouseRecordFromTicket(int $ticketId, int $accountantId, string $note = '', ?array $invoiceDoc = null, array $accActualQty = []): array
    {
        if (!$invoiceDoc || empty($invoiceDoc['file_path'])) {
            return ['status' => 'error', 'message' => 'Vui lòng đính kèm Hóa đơn mua hàng khi lập biên bản nhập kho!'];
        }
        $resTk = pg_query_params(
            $this->conn,
            "SELECT t.*,
                    (SELECT wr.record_id FROM warehouse_records wr WHERE wr.ticket_id = t.ticket_id AND wr.record_type = 'IMPORT' LIMIT 1) AS existing_record_id
             FROM tickets t
             WHERE t.ticket_id = $1 AND t.ticket_type = 'IMPORT' AND t.is_deleted = false LIMIT 1",
            [$ticketId]
        );
        $tk = $resTk ? pg_fetch_assoc($resTk) : null;
        if (!$tk) {
            return ['status' => 'error', 'message' => 'Không tìm thấy phiếu nhập kho.'];
        }
        if (!empty($tk['existing_record_id'])) {
            return ['status' => 'error', 'message' => 'Phiếu nhập kho này đã được lập biên bản rồi!'];
        }

        $resDet = pg_query_params(
            $this->conn,
            "SELECT variant_id, quantity, COALESCE(processed_qty, 0) AS actual_qty, note FROM ticket_details WHERE ticket_id = $1 ORDER BY detail_id ASC",
            [$ticketId]
        );
        $items = $resDet ? (pg_fetch_all($resDet) ?: []) : [];
        if (empty($items)) {
            return ['status' => 'error', 'message' => 'Phiếu nhập kho không có chi tiết sản phẩm.'];
        }

        // Ràng buộc: SL thực tế Kế toán đếm phải khớp với SL Nhân viên nhập kho đã đếm
        foreach ($items as $it) {
            $vid = (int)$it['variant_id'];
            $staffQty = (int)$it['actual_qty'];
            if (array_key_exists($vid, $accActualQty) || array_key_exists((string)$vid, $accActualQty)) {
                $accQty = (int)($accActualQty[$vid] ?? $accActualQty[(string)$vid]);
                if ($accQty !== $staffQty) {
                    return ['status' => 'error', 'message' => 'Số lượng có chênh lệch với Nhân viên nhập kho, vui lòng kiểm tra lại'];
                }
            }
        }

        $recPrefix = 'BBN-' . date('ymd') . '-';
        $rNext = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(record_code, $1, '')::integer), 0) + 1 AS next_id FROM warehouse_records WHERE record_code ~ ('^' || $1 || '[0-9]+$')",
            [$recPrefix]
        );
        $recordCode = $recPrefix . str_pad((string)($rNext ? pg_fetch_result($rNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        $invPrefix = 'HDM-' . date('ymd') . '-';
        $rInvNext = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(document_code, $1, '')::integer), 0) + 1 AS next_id FROM documents WHERE document_code ~ ('^' || $1 || '[0-9]+$')",
            [$invPrefix]
        );
        $invCode = $invPrefix . str_pad((string)($rInvNext ? pg_fetch_result($rInvNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        pg_query($this->conn, 'BEGIN');
        try {
            $resRec = pg_query_params(
                $this->conn,
                "INSERT INTO warehouse_records (record_code, record_type, ticket_id, staff_id, status, confirmed_at, note)
                 VALUES ($1, 'IMPORT', $2, $3, 'Hoàn thành', CURRENT_TIMESTAMP, $4)
                 RETURNING record_id",
                [$recordCode, $ticketId, !empty($tk['staff_id']) ? (int)$tk['staff_id'] : null, $note !== '' ? $note : ($tk['note'] ?? '')]
            );
            if (!$resRec) throw new Exception('Không thể tạo biên bản nhập kho.');
            $recordId = (int)pg_fetch_result($resRec, 0, 'record_id');

            foreach ($items as $it) {
                $vid = (int)$it['variant_id'];
                $finalActual = isset($accActualQty[$vid]) && $accActualQty[$vid] !== '' ? max(0, (int)$accActualQty[$vid]) : (int)$it['actual_qty'];
                $rD = pg_query_params(
                    $this->conn,
                    "INSERT INTO warehouse_record_details (record_id, variant_id, expected_qty, actual_qty, note) VALUES ($1, $2, $3, $4, $5)",
                    [$recordId, $vid, (int)$it['quantity'], $finalActual, $it['note'] ?? null]
                );
                if (!$rD) throw new Exception('Lỗi lưu chi tiết biên bản nhập kho.');
            }

            $resDoc = pg_query_params(
                $this->conn,
                "INSERT INTO documents (ticket_id, document_type, document_code, file_name, file_path, uploaded_by, note)
                 VALUES ($1, 'HOA_DON_NHAP_HANG', $2, $3, $4, $5, $6)",
                [$ticketId, $invCode, $invoiceDoc['file_name'], $invoiceDoc['file_path'], $accountantId, $note]
            );
            if (!$resDoc) throw new Exception('Lỗi lưu hóa đơn mua hàng.');

            // Chốt tồn kho, đẩy giày lên kệ, ghi lịch sử transactions và xóa bảng tạm ticket_import_temp
            require_once __DIR__ . '/ImportModel.php';
            $importModel = new ImportModel();
            $importModel->commitStockAndShelves($ticketId, !empty($tk['staff_id']) ? (int)$tk['staff_id'] : $accountantId);

            pg_query_params(
                $this->conn,
                "UPDATE tickets SET status = 'Đã hoàn thành', accountant_id = COALESCE(accountant_id, $1) WHERE ticket_id = $2",
                [$accountantId, $ticketId]
            );
            if (!empty($tk['order_id'])) {
                pg_query_params(
                    $this->conn,
                    "UPDATE purchase_orders SET status = 'Hoàn thành' WHERE order_id = $1",
                    [(int)$tk['order_id']]
                );
            }
            pg_query($this->conn, 'COMMIT');
            return [
                'status'      => 'success',
                'message'     => "Đã lập biên bản nhập kho ({$recordCode}), chốt tồn kho và lưu hóa đơn mua hàng ({$invCode}) thành công!",
                'record_code' => $recordCode,
                'staff_id'    => !empty($tk['staff_id']) ? (int)$tk['staff_id'] : 0,
            ];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getWarehouseRecords(
        string $recordType = 'IMPORT',
        string $search = '',
        string $fromDate = '',
        string $toDate = '',
        ?int $staffId = null,
        string $filterStatus = ''
    ): array {
        $conditions = ["wr.record_type = $1", "t.is_deleted = false"];
        $params = [$recordType];
        $pIdx = 2;

        if ($search !== '') {
            $conditions[] = "(wr.record_code ILIKE \${$pIdx} OR t.ticket_code ILIKE \${$pIdx} OR COALESCE(t.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($filterStatus === 'diff') {
            $conditions[] = "EXISTS (SELECT 1 FROM warehouse_record_details wrd2 WHERE wrd2.record_id = wr.record_id AND wrd2.actual_qty <> wrd2.expected_qty)";
        } elseif ($filterStatus === 'match') {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM warehouse_record_details wrd2 WHERE wrd2.record_id = wr.record_id AND wrd2.actual_qty <> wrd2.expected_qty)";
        } elseif ($filterStatus !== '') {
            $conditions[] = "wr.status = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(wr.confirmed_at) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(wr.confirmed_at) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }
        if (!empty($staffId)) {
            $conditions[] = "wr.staff_id = \${$pIdx}";
            $params[] = $staffId;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT wr.*,
                       t.ticket_code,
                       t.batch_code,
                       t.supplier_name,
                       po.order_code,
                       ir.request_code,
                       ir.export_type,
                       u_st.full_name AS staff_name,
                       (SELECT COALESCE(SUM(wrd.expected_qty), 0) FROM warehouse_record_details wrd WHERE wrd.record_id = wr.record_id) AS total_expected,
                       (SELECT COALESCE(SUM(wrd.actual_qty), 0) FROM warehouse_record_details wrd WHERE wrd.record_id = wr.record_id) AS total_actual,
                       EXISTS (SELECT 1 FROM warehouse_record_details wrd3 WHERE wrd3.record_id = wr.record_id AND wrd3.actual_qty <> wrd3.expected_qty) AS has_diff
                FROM warehouse_records wr
                JOIN tickets t ON wr.ticket_id = t.ticket_id
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON COALESCE(po.request_id, t.request_id) = ir.request_id
                LEFT JOIN users u_st ON wr.staff_id = u_st.user_id
                WHERE {$whereSql}
                ORDER BY wr.confirmed_at DESC, wr.record_id DESC";
        $res = pg_query_params($this->conn, $sql, $params);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getFullWarehouseRecordBundle(int $recordId): ?array
    {
        $sql = "SELECT wr.*,
                       t.ticket_code,
                       t.batch_code,
                       t.supplier_name,
                       po.order_code,
                       po.supplier_address,
                       ir.request_code,
                       ir.export_type,
                       ir.buyer_unit,
                       ir.buyer_address,
                       u_st.full_name AS staff_name,
                       u_mgr.full_name AS manager_name,
                       u_acc.full_name AS accountant_name
                FROM warehouse_records wr
                JOIN tickets t ON wr.ticket_id = t.ticket_id
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON COALESCE(po.request_id, t.request_id) = ir.request_id
                LEFT JOIN users u_st ON wr.staff_id = u_st.user_id
                LEFT JOIN users u_mgr ON t.manager_id = u_mgr.user_id
                LEFT JOIN users u_acc ON t.accountant_id = u_acc.user_id
                WHERE wr.record_id = $1
                LIMIT 1";
        $res = pg_query_params($this->conn, $sql, [$recordId]);
        $rec = $res ? pg_fetch_assoc($res) : null;
        if (!$rec) return null;

        $sqlD = "SELECT wrd.*,
                        pv.sku, pv.color, pv.size, COALESCE(pv.import_price, 0) AS import_price,
                        p.product_name, p.product_image,
                        c.category_name AS brand
                 FROM warehouse_record_details wrd
                 JOIN product_variants pv ON wrd.variant_id = pv.variant_id
                 JOIN products p ON pv.product_id = p.product_id
                 JOIN categories c ON p.category_id = c.category_id
                 WHERE wrd.record_id = $1
                 ORDER BY wrd.record_detail_id ASC";
        $resD = pg_query_params($this->conn, $sqlD, [$recordId]);
        $details = $resD ? (pg_fetch_all($resD) ?: []) : [];

        return [
            'record'  => $rec,
            'details' => $details,
        ];
    }

    // =========================================================================
    // ĐỐI CHIẾU & ĐỐI SOÁT CHỨNG TỪ (3 BẢNG: ĐỀ NGHỊ - ĐƠN MUA - BIÊN BẢN NHẬP)
    // =========================================================================

    public function getReconcileTickets(string $search = '', string $fromDate = '', string $toDate = ''): array
    {
        $conditions = [
            "t.ticket_type = 'IMPORT'",
            "t.is_deleted = false",
            "t.status IN ('Chờ đối soát', 'Đã nhập', 'Có sai lệch', 'Đã hoàn thành')"
        ];
        $params = [];
        $pIdx = 1;

        if ($search !== '') {
            $conditions[] = "(t.ticket_code ILIKE \${$pIdx} OR COALESCE(po.order_code, '') ILIKE \${$pIdx} OR COALESCE(ir.request_code, '') ILIKE \${$pIdx} OR COALESCE(t.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(COALESCE(wr.confirmed_at, t.completed_at, t.created_at)) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(COALESCE(wr.confirmed_at, t.completed_at, t.created_at)) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT t.ticket_id,
                       t.ticket_code,
                       t.status AS ticket_status,
                       t.supplier_name,
                       t.completed_at,
                       po.order_id,
                       po.order_code,
                       ir.request_id,
                       ir.request_code,
                       wr.record_id,
                       wr.record_code,
                       wr.confirmed_at,
                       u_st.full_name AS staff_name,
                       rr.reconciliation_id,
                       rr.reconciliation_code,
                       rr.result AS reconcile_result,
                       rr.reconciled_at
                FROM tickets t
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN LATERAL (
                    SELECT * FROM warehouse_records w2 WHERE w2.ticket_id = t.ticket_id AND w2.record_type = 'IMPORT' ORDER BY w2.record_id DESC LIMIT 1
                ) wr ON true
                LEFT JOIN LATERAL (
                    SELECT * FROM reconciliation_records r2 WHERE r2.ticket_id = t.ticket_id ORDER BY r2.reconciliation_id DESC LIMIT 1
                ) rr ON true
                LEFT JOIN users u_st ON t.staff_id = u_st.user_id
                WHERE {$whereSql}
                ORDER BY COALESCE(wr.confirmed_at, t.completed_at, t.created_at) DESC, t.ticket_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getReconciliationCompareBundle(int $ticketId): ?array
    {
        $sql = "SELECT t.ticket_id, t.ticket_code, t.batch_code, t.status AS ticket_status, t.supplier_name, t.completed_at, t.order_id,
                       po.order_code, po.total_amount, po.created_at AS order_created_at, po.supplier_address, po.request_id,
                       u_po.full_name AS order_creator_name,
                       ir.request_code, ir.created_at AS request_created_at, ir.approved_at,
                       u_mgr.full_name AS manager_name,
                       u_app.full_name AS approved_by_name,
                       wr.record_id, wr.record_code, wr.confirmed_at, wr.status AS record_status,
                       u_st.full_name AS staff_name
                FROM tickets t
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN users u_po ON po.created_by = u_po.user_id
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_app ON ir.approved_id = u_app.user_id
                LEFT JOIN LATERAL (
                    SELECT * FROM warehouse_records w2 WHERE w2.ticket_id = t.ticket_id AND w2.record_type = 'IMPORT' ORDER BY w2.record_id DESC LIMIT 1
                ) wr ON true
                LEFT JOIN users u_st ON COALESCE(wr.staff_id, t.staff_id) = u_st.user_id
                WHERE t.ticket_id = $1 AND t.is_deleted = false
                LIMIT 1";
        $res = pg_query_params($this->conn, $sql, [$ticketId]);
        $header = $res ? pg_fetch_assoc($res) : null;
        if (!$header) return null;

        // 1 & 2. Chi tiết Phiếu đề nghị & Đơn mua hàng (cùng từ request_details)
        $requestItems = [];
        if (!empty($header['request_id'])) {
            $resReq = pg_query_params(
                $this->conn,
                "SELECT d.variant_id, d.quantity, COALESCE(d.unit_price, pv.import_price, 0) AS unit_price,
                        pv.sku, pv.color, pv.size, p.product_name, p.product_image, c.category_name AS brand
                 FROM request_details d
                 JOIN product_variants pv ON d.variant_id = pv.variant_id
                 JOIN products p ON pv.product_id = p.product_id
                 JOIN categories c ON p.category_id = c.category_id
                 WHERE d.request_id = $1
                 ORDER BY d.detail_id ASC",
                [(int)$header['request_id']]
            );
            $requestItems = $resReq ? (pg_fetch_all($resReq) ?: []) : [];
        }

        // 3. Chi tiết Biên bản nhập kho (warehouse_record_details)
        $recordItems = [];
        if (!empty($header['record_id'])) {
            $resRec = pg_query_params(
                $this->conn,
                "SELECT wrd.variant_id, wrd.expected_qty, wrd.actual_qty, wrd.note,
                        pv.sku, pv.color, pv.size, p.product_name, p.product_image, c.category_name AS brand
                 FROM warehouse_record_details wrd
                 JOIN product_variants pv ON wrd.variant_id = pv.variant_id
                 JOIN products p ON pv.product_id = p.product_id
                 JOIN categories c ON p.category_id = c.category_id
                 WHERE wrd.record_id = $1
                 ORDER BY wrd.record_detail_id ASC",
                [(int)$header['record_id']]
            );
            $recordItems = $resRec ? (pg_fetch_all($resRec) ?: []) : [];
        }

        // 4. Phiếu đối soát mới nhất (nếu đã lưu)
        $resRr = pg_query_params(
            $this->conn,
            "SELECT rr.*, u.full_name AS reconciled_by_name
             FROM reconciliation_records rr
             LEFT JOIN users u ON rr.reconciled_by = u.user_id
             WHERE rr.ticket_id = $1
             ORDER BY rr.reconciliation_id DESC LIMIT 1",
            [$ticketId]
        );
        $reconciliation = $resRr ? (pg_fetch_assoc($resRr) ?: null) : null;

        // 5. Hóa đơn mua hàng mới nhất (nếu đã tải lên)
        $resInv = pg_query_params(
            $this->conn,
            "SELECT d.*, u.full_name AS uploaded_by_name
             FROM documents d
             LEFT JOIN users u ON d.uploaded_by = u.user_id
             WHERE d.ticket_id = $1 AND d.document_type = 'HOA_DON_NHAP_HANG'
             ORDER BY d.uploaded_at DESC, d.document_id DESC LIMIT 1",
            [$ticketId]
        );
        $invoice = $resInv ? (pg_fetch_assoc($resInv) ?: null) : null;

        return [
            'header'         => $header,
            'request_items'  => $requestItems,
            'order_items'    => $requestItems,
            'record_items'   => $recordItems,
            'reconciliation' => $reconciliation,
            'invoice'        => $invoice,
        ];
    }

    public function saveReconciliationRecord(int $ticketId, int $accountantId, string $result, string $note = '', ?array $invoiceDoc = null): array
    {
        if (!in_array($result, ['Khớp dữ liệu', 'Không khớp dữ liệu'], true)) {
            return ['status' => 'error', 'message' => 'Vui lòng chọn kết quả đối chiếu (Khớp dữ liệu / Không khớp dữ liệu).'];
        }
        $prefix = 'DS-' . date('ymd') . '-';
        $rNext = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(reconciliation_code, $1, '')::integer), 0) + 1 AS next_id FROM reconciliation_records WHERE reconciliation_code ~ ('^' || $1 || '[0-9]+$')",
            [$prefix]
        );
        $code = $prefix . str_pad((string)($rNext ? pg_fetch_result($rNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        pg_query($this->conn, 'BEGIN');
        try {
            $resIns = pg_query_params(
                $this->conn,
                "INSERT INTO reconciliation_records (reconciliation_code, ticket_id, reconciled_by, result, note)
                 VALUES ($1, $2, $3, $4, $5)
                 RETURNING reconciliation_id",
                [$code, $ticketId, $accountantId, $result, $note]
            );
            if (!$resIns) throw new Exception('Không thể lưu phiếu đối soát chứng từ.');

            // Lưu hóa đơn mua hàng vào bảng documents nếu có tải lên
            if ($invoiceDoc && !empty($invoiceDoc['file_path'])) {
                $invPrefix = 'HDM-' . date('ymd') . '-';
                $rInvNext = pg_query_params(
                    $this->conn,
                    "SELECT COALESCE(MAX(REPLACE(document_code, $1, '')::integer), 0) + 1 AS next_id FROM documents WHERE document_code ~ ('^' || $1 || '[0-9]+$')",
                    [$invPrefix]
                );
                $invCode = $invPrefix . str_pad((string)($rInvNext ? pg_fetch_result($rInvNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);
                $resDoc = pg_query_params(
                    $this->conn,
                    "INSERT INTO documents (ticket_id, document_type, document_code, file_name, file_path, uploaded_by, note)
                     VALUES ($1, 'HOA_DON_NHAP_HANG', $2, $3, $4, $5, $6)",
                    [
                        $ticketId,
                        $invCode,
                        $invoiceDoc['file_name'],
                        $invoiceDoc['file_path'],
                        $accountantId,
                        $note,
                    ]
                );
                if (!$resDoc) throw new Exception('Không thể lưu hóa đơn mua hàng.');
            }

            pg_query_params(
                $this->conn,
                "UPDATE tickets SET status = 'Đã hoàn thành' WHERE ticket_id = $1",
                [$ticketId]
            );
            pg_query_params(
                $this->conn,
                "UPDATE warehouse_records SET status = 'Hoàn thành' WHERE ticket_id = $1 AND record_type = 'IMPORT'",
                [$ticketId]
            );
            pg_query($this->conn, 'COMMIT');
            return ['status' => 'success', 'message' => "Đã lưu phiếu đối soát {$code} ({$result}) và chuyển cho Chủ cửa hàng!"];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Lấy danh sách Hóa đơn mua hàng (documents với document_type = 'HOA_DON_NHAP_HANG')
     */
    public function getPurchaseInvoices(string $search = '', string $fromDate = '', string $toDate = ''): array
    {
        $conditions = ["d.document_type = 'HOA_DON_NHAP_HANG'", "t.is_deleted = false"];
        $params = [];
        $pIdx = 1;

        if ($search !== '') {
            $conditions[] = "(COALESCE(d.document_code, '') ILIKE \${$pIdx} OR t.ticket_code ILIKE \${$pIdx} OR COALESCE(po.order_code, '') ILIKE \${$pIdx} OR COALESCE(t.supplier_name, '') ILIKE \${$pIdx} OR d.file_name ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(d.uploaded_at) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(d.uploaded_at) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT d.*,
                       t.ticket_code,
                       t.supplier_name,
                       t.completed_at AS received_at,
                       po.order_code,
                       po.supplier_address,
                       ir.buyer_unit,
                       ir.buyer_address,
                       u.full_name AS uploaded_by_name,
                       u_st.full_name AS staff_name
                FROM documents d
                JOIN tickets t ON d.ticket_id = t.ticket_id
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN users u ON d.uploaded_by = u.user_id
                LEFT JOIN users u_st ON t.staff_id = u_st.user_id
                WHERE {$whereSql}
                ORDER BY d.uploaded_at DESC, d.document_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function getAllReconciliations(string $search = '', string $resultFilter = '', string $fromDate = '', string $toDate = ''): array
    {
        $conditions = ["t.is_deleted = false"];
        $params = [];
        $pIdx = 1;

        if ($search !== '') {
            $conditions[] = "(COALESCE(rr.reconciliation_code, '') ILIKE \${$pIdx} OR t.ticket_code ILIKE \${$pIdx} OR COALESCE(po.order_code, '') ILIKE \${$pIdx} OR COALESCE(ir.request_code, '') ILIKE \${$pIdx} OR COALESCE(t.supplier_name, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($resultFilter !== '') {
            $conditions[] = "rr.result = \${$pIdx}";
            $params[] = $resultFilter;
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(rr.reconciled_at) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(rr.reconciled_at) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT rr.*,
                       t.ticket_code,
                       t.supplier_name,
                       po.order_code,
                       ir.request_code,
                       wr.record_code,
                       u_acc.full_name AS reconciled_by_name
                FROM reconciliation_records rr
                JOIN tickets t ON rr.ticket_id = t.ticket_id
                LEFT JOIN purchase_orders po ON t.order_id = po.order_id
                LEFT JOIN requests ir ON po.request_id = ir.request_id
                LEFT JOIN LATERAL (
                    SELECT * FROM warehouse_records w2 WHERE w2.ticket_id = t.ticket_id AND w2.record_type = 'IMPORT' ORDER BY w2.record_id DESC LIMIT 1
                ) wr ON true
                LEFT JOIN users u_acc ON rr.reconciled_by = u_acc.user_id
                WHERE {$whereSql}
                ORDER BY rr.reconciled_at DESC, rr.reconciliation_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    /**
     * Kế toán mở khóa Phiếu nhập kho đang 'Chờ lập biên bản' về lại 'Đang xử lý'
     * để nhân viên có thể chỉnh sửa lại số lượng/vị trí trước khi lập biên bản.
     */
    public function unlockImportTicketForStaff(int $ticketId): array
    {
        $resCheck = pg_query_params(
            $this->conn,
            "SELECT ticket_id, ticket_code, staff_id, status FROM tickets WHERE ticket_id = $1 AND ticket_type = 'IMPORT' AND is_deleted = false",
            [$ticketId]
        );
        $tk = $resCheck ? pg_fetch_assoc($resCheck) : null;
        if (!$tk) {
            return ['status' => 'error', 'message' => 'Không tìm thấy phiếu nhập kho!'];
        }
        if ($tk['status'] !== 'Chờ lập biên bản') {
            return ['status' => 'error', 'message' => 'Chỉ có thể mở khóa phiếu đang ở trạng thái Chờ lập biên bản!'];
        }
        $resUp = pg_query_params(
            $this->conn,
            "UPDATE tickets SET status = 'Đang xử lý' WHERE ticket_id = $1 AND status = 'Chờ lập biên bản' AND is_deleted = false",
            [$ticketId]
        );
        if (!$resUp || pg_affected_rows($resUp) <= 0) {
            return ['status' => 'error', 'message' => 'Không thể mở khóa phiếu nhập kho!'];
        }
        return [
            'status'      => 'success',
            'message'     => "Đã mở khóa phiếu {$tk['ticket_code']} để nhân viên chỉnh sửa lại!",
            'staff_id'    => (int)($tk['staff_id'] ?? 0),
            'ticket_code' => $tk['ticket_code'],
        ];
    }

    // =========================================================================
    // QUY TRÌNH XUẤT KHO 5 BƯỚC (Tách biệt hoàn toàn, không ảnh hưởng nhập kho)
    // =========================================================================

    public function generateExportRequestCode(): string
    {
        $prefix = 'DNX-' . date('ymd') . '-';
        $res = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(request_code, $1, '')::integer), 0) + 1 AS next_id
             FROM requests
             WHERE request_code ~ ('^' || $1 || '[0-9]+$')",
            [$prefix]
        );
        $nextId = $res ? (int)pg_fetch_result($res, 0, 'next_id') : 1;
        return $prefix . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);
    }

    public function getExportRequests(string $filterStatus = '', string $search = '', string $fromDate = '', string $toDate = ''): array
    {
        $conditions = ["ir.is_deleted = false", "ir.request_type = 'EXPORT'"];
        $params = [];
        $pIdx = 1;

        if ($filterStatus !== '') {
            $conditions[] = "ir.status = \${$pIdx}";
            $params[] = $filterStatus;
            $pIdx++;
        }
        if ($search !== '') {
            $conditions[] = "(ir.request_code ILIKE \${$pIdx} OR COALESCE(ir.receiver_address, '') ILIKE \${$pIdx} OR COALESCE(ir.export_type, '') ILIKE \${$pIdx})";
            $params[] = '%' . $search . '%';
            $pIdx++;
        }
        if ($fromDate !== '') {
            $conditions[] = "DATE(ir.created_at) >= \${$pIdx}";
            $params[] = $fromDate;
            $pIdx++;
        }
        if ($toDate !== '') {
            $conditions[] = "DATE(ir.created_at) <= \${$pIdx}";
            $params[] = $toDate;
            $pIdx++;
        }

        $whereSql = implode(' AND ', $conditions);
        $sql = "SELECT
                    ir.*,
                    ir.request_id AS ticket_id,
                    ir.request_code AS ticket_code,
                    u_mgr.full_name AS manager_name,
                    u_app.full_name AS approved_by_name,
                    (SELECT COUNT(*) FROM request_details d WHERE d.request_id = ir.request_id) AS item_count,
                    (SELECT COALESCE(SUM(d.quantity), 0) FROM request_details d WHERE d.request_id = ir.request_id) AS total_quantity
                FROM requests ir
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_app ON ir.approved_id = u_app.user_id
                WHERE {$whereSql}
                ORDER BY ir.created_at DESC, ir.request_id DESC";
        $res = !empty($params) ? pg_query_params($this->conn, $sql, $params) : pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function createExportRequest(
        string $requestCode,
        int $managerId,
        ?int $approvedId,
        string $exportType,
        string $receiverAddress,
        string $note,
        array $details,
        ?int $supplierId = null,
        string $supplierName = ''
    ) {
        if (empty($details)) return false;
        $mergedDetails = [];
        foreach ($details as $it) {
            $vid = (int)($it['variant_id'] ?? 0);
            $qty = (int)($it['quantity'] ?? 0);
            if ($vid <= 0 || $qty <= 0) continue;
            $mergedDetails[$vid] = ($mergedDetails[$vid] ?? 0) + $qty;
        }
        if (empty($mergedDetails)) return false;

        pg_query($this->conn, 'BEGIN');
        try {
            // Kiểm tra tồn kho khả dụng (stock - reserved_stock) và giữ tồn kho (reserved_stock)
            foreach ($mergedDetails as $vid => $qty) {
                $rStk = pg_query_params(
                    $this->conn,
                    "SELECT pv.stock, COALESCE(pv.reserved_stock, 0) AS reserved_stock, pv.sku, p.product_name
                     FROM product_variants pv
                     JOIN products p ON pv.product_id = p.product_id
                     WHERE pv.variant_id = $1 FOR UPDATE",
                    [$vid]
                );
                $row = $rStk ? pg_fetch_assoc($rStk) : null;
                $avail = $row ? ((int)$row['stock'] - (int)$row['reserved_stock']) : 0;
                if (!$row || $qty > $avail) {
                    pg_query($this->conn, 'ROLLBACK');
                    $lbl = $row ? ($row['product_name'] . ' (' . ($row['sku'] ?: ('#' . $vid)) . ')') : ('#' . $vid);
                    return "Sản phẩm {$lbl} chỉ còn {$avail} đôi khả dụng, không thể tạo đề nghị xuất {$qty} đôi!";
                }
            }

            if (!empty($supplierId) && trim($supplierName) === '') {
                $rS = pg_query_params($this->conn, "SELECT supplier_name FROM suppliers WHERE supplier_id = $1 LIMIT 1", [(int)$supplierId]);
                if ($rS && ($sr = pg_fetch_assoc($rS))) {
                    $supplierName = $sr['supplier_name'];
                }
            }
            $resIns = pg_query_params(
                $this->conn,
                "INSERT INTO requests (request_code, request_type, supplier_id, supplier_name, manager_id, approved_id, status, note, export_type, receiver_address)
                 VALUES ($1, 'EXPORT', $2, $3, $4, $5, 'Chờ duyệt', $6, $7, $8)
                 RETURNING request_id",
                [
                    $requestCode,
                    !empty($supplierId) ? (int)$supplierId : null,
                    $supplierName,
                    $managerId,
                    !empty($approvedId) ? (int)$approvedId : null,
                    $note,
                    trim($exportType) !== '' ? trim($exportType) : 'Xuất kho kiêm vận chuyển nội bộ',
                    trim($receiverAddress),
                ]
            );
            if (!$resIns) throw new Exception('Không thể tạo phiếu đề nghị xuất.');
            $requestId = (int)pg_fetch_result($resIns, 0, 'request_id');

            foreach ($mergedDetails as $vid => $qty) {
                $rPrice = pg_query_params($this->conn, "SELECT COALESCE(import_price, 0) AS p FROM product_variants WHERE variant_id = $1", [$vid]);
                $unitPrice = $rPrice ? (float)pg_fetch_result($rPrice, 0, 'p') : 0;
                pg_query_params(
                    $this->conn,
                    "INSERT INTO request_details (request_id, variant_id, quantity, unit_price) VALUES ($1, $2, $3, $4)",
                    [$requestId, $vid, $qty, $unitPrice]
                );
            }
            pg_query($this->conn, 'COMMIT');
            return true;
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            error_log('createExportRequest error: ' . $e->getMessage());
            return false;
        }
    }

    public function updateExportRequest(
        int $requestId,
        ?int $approvedId,
        string $exportType,
        string $receiverAddress,
        string $note,
        array $details
    ): array {
        $rStatus = pg_query_params($this->conn, "SELECT status FROM requests WHERE request_id = $1 AND request_type = 'EXPORT' AND is_deleted = false LIMIT 1", [$requestId]);
        $curStatus = $rStatus && pg_num_rows($rStatus) > 0 ? pg_fetch_result($rStatus, 0, 'status') : null;
        if ($curStatus !== 'Chờ duyệt') {
            return ['status' => 'error', 'message' => 'Chỉ được phép chỉnh sửa phiếu đề nghị xuất khi đang ở trạng thái Chờ duyệt!'];
        }

        $mergedDetails = [];
        foreach ($details as $it) {
            $vid = (int)($it['variant_id'] ?? 0);
            $qty = (int)($it['quantity'] ?? 0);
            if ($vid <= 0 || $qty <= 0) continue;
            $mergedDetails[$vid] = ($mergedDetails[$vid] ?? 0) + $qty;
        }
        if (empty($mergedDetails)) {
            return ['status' => 'error', 'message' => 'Phiếu đề nghị xuất phải có ít nhất 1 sản phẩm với số lượng > 0!'];
        }

        pg_query($this->conn, 'BEGIN');
        try {
            foreach ($mergedDetails as $vid => $qty) {
                $rStk = pg_query_params(
                    $this->conn,
                    "SELECT pv.stock, COALESCE(pv.reserved_stock, 0) AS reserved_stock, pv.sku, p.product_name
                     FROM product_variants pv
                     JOIN products p ON pv.product_id = p.product_id
                     WHERE pv.variant_id = $1 FOR UPDATE",
                    [$vid]
                );
                $row = $rStk ? pg_fetch_assoc($rStk) : null;
                $avail = $row ? ((int)$row['stock'] - (int)$row['reserved_stock']) : 0;
                if (!$row || $qty > $avail) {
                    throw new Exception("Sản phẩm " . ($row['product_name'] ?? ('#' . $vid)) . " chỉ còn {$avail} đôi khả dụng!");
                }
            }

            $resUpd = pg_query_params(
                $this->conn,
                "UPDATE requests
                 SET approved_id = $1, export_type = $2, receiver_address = $3, note = $4
                 WHERE request_id = $5 AND status = 'Chờ duyệt' AND is_deleted = false",
                [!empty($approvedId) ? (int)$approvedId : null, trim($exportType) ?: 'Xuất kho kiêm vận chuyển nội bộ', trim($receiverAddress), $note, $requestId]
            );
            if (!$resUpd || pg_affected_rows($resUpd) === 0) {
                throw new Exception('Phiếu đề nghị đã chuyển trạng thái, không thể chỉnh sửa!');
            }

            pg_query_params($this->conn, "DELETE FROM request_details WHERE request_id = $1", [$requestId]);
            foreach ($mergedDetails as $vid => $qty) {
                $rPrice = pg_query_params($this->conn, "SELECT COALESCE(import_price, 0) AS p FROM product_variants WHERE variant_id = $1", [$vid]);
                $unitPrice = $rPrice ? (float)pg_fetch_result($rPrice, 0, 'p') : 0;
                pg_query_params(
                    $this->conn,
                    "INSERT INTO request_details (request_id, variant_id, quantity, unit_price) VALUES ($1, $2, $3, $4)",
                    [$requestId, $vid, $qty, $unitPrice]
                );
            }
            pg_query($this->conn, 'COMMIT');
            return ['status' => 'success', 'message' => 'Đã cập nhật phiếu đề nghị xuất thành công!'];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function deleteExportRequest(int $requestId): bool
    {
        $res = pg_query_params(
            $this->conn,
            "UPDATE requests SET is_deleted = true WHERE request_id = $1 AND request_type = 'EXPORT' AND status = 'Chờ duyệt' AND is_deleted = false",
            [$requestId]
        );
        return $res && pg_affected_rows($res) > 0;
    }

    public function getApprovedExportRequestsWithoutTicket(): array
    {
        $sql = "SELECT ir.request_id, ir.request_code, ir.export_type, ir.receiver_address, ir.created_at,
                       u_mgr.full_name AS manager_name, u_app.full_name AS approved_by_name
                FROM requests ir
                LEFT JOIN users u_mgr ON ir.manager_id = u_mgr.user_id
                LEFT JOIN users u_app ON ir.approved_id = u_app.user_id
                LEFT JOIN tickets t ON t.request_id = ir.request_id AND t.ticket_type = 'EXPORT' AND t.is_deleted = false
                WHERE ir.request_type = 'EXPORT' AND ir.status = 'Đã duyệt' AND ir.is_deleted = false AND t.ticket_id IS NULL
                ORDER BY ir.created_at DESC, ir.request_id DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function createExportTicketFromRequest(int $requestId, int $accountantId, int $staffId, string $customNote = ''): array
    {
        if ($requestId <= 0 || $staffId <= 0) {
            return ['status' => 'error', 'message' => 'Vui lòng chọn Phiếu đề nghị xuất đã duyệt và Nhân viên thực hiện!'];
        }
        $rReq = pg_query_params(
            $this->conn,
            "SELECT * FROM requests WHERE request_id = $1 AND request_type = 'EXPORT' AND is_deleted = false LIMIT 1",
            [$requestId]
        );
        $req = $rReq ? pg_fetch_assoc($rReq) : null;
        if (!$req) return ['status' => 'error', 'message' => 'Không tìm thấy phiếu đề nghị xuất.'];
        if ($req['status'] !== 'Đã duyệt') return ['status' => 'error', 'message' => 'Chỉ được tạo phiếu xuất kho từ phiếu đề nghị xuất đã duyệt!'];

        $rDup = pg_query_params(
            $this->conn,
            "SELECT ticket_code FROM tickets WHERE request_id = $1 AND ticket_type = 'EXPORT' AND is_deleted = false LIMIT 1",
            [$requestId]
        );
        if ($rDup && ($dup = pg_fetch_assoc($rDup))) {
            return ['status' => 'error', 'message' => "Phiếu đề nghị này đã được tạo phiếu xuất ({$dup['ticket_code']})!"];
        }

        $rDet = pg_query_params($this->conn, "SELECT variant_id, quantity FROM request_details WHERE request_id = $1 ORDER BY detail_id ASC", [$requestId]);
        $items = $rDet ? (pg_fetch_all($rDet) ?: []) : [];
        if (empty($items)) return ['status' => 'error', 'message' => 'Phiếu đề nghị xuất không có sản phẩm nào!'];

        $prefix = 'PX-' . date('ymd') . '-';
        $rNext = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(ticket_code, $1, '')::integer), 0) + 1 AS next_id FROM tickets WHERE ticket_code ~ ('^' || $1 || '[0-9]+$')",
            [$prefix]
        );
        $ticketCode = $prefix . str_pad((string)($rNext ? pg_fetch_result($rNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);
        $batchCode = 'LOX-' . date('ymd') . '-' . str_pad((string)($rNext ? pg_fetch_result($rNext, 0, 'next_id') : 1), 3, '0', STR_PAD_LEFT);

        pg_query($this->conn, 'BEGIN');
        try {
            $resTk = pg_query_params(
                $this->conn,
                "INSERT INTO tickets (ticket_code, batch_code, ticket_type, status, manager_id, staff_id, accountant_id, request_id, note)
                 VALUES ($1, $2, 'EXPORT', 'Chờ xử lý', $3, $4, $5, $6, $7)
                 RETURNING ticket_id",
                [
                    $ticketCode,
                    $batchCode,
                    !empty($req['manager_id']) ? (int)$req['manager_id'] : null,
                    $staffId,
                    $accountantId,
                    $requestId,
                    $customNote !== '' ? $customNote : ($req['note'] ?? ''),
                ]
            );
            if (!$resTk) throw new Exception('Không thể tạo phiếu xuất kho.');
            $ticketId = (int)pg_fetch_result($resTk, 0, 'ticket_id');

            foreach ($items as $it) {
                pg_query_params(
                    $this->conn,
                    "INSERT INTO ticket_details (ticket_id, variant_id, quantity, processed_qty) VALUES ($1, $2, $3, 0)",
                    [$ticketId, (int)$it['variant_id'], (int)$it['quantity']]
                );
            }
            pg_query($this->conn, 'COMMIT');
            return [
                'status'      => 'success',
                'message'     => "Đã tạo Phiếu xuất kho ({$ticketCode}) và bàn giao nhân viên thành công!",
                'ticket_id'   => $ticketId,
                'ticket_code' => $ticketCode,
                'staff_id'    => $staffId,
            ];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getExportTicketsWaitingForRecord(): array
    {
        $sql = "SELECT t.ticket_id, t.ticket_code, t.batch_code, t.completed_at, t.note,
                       u_st.full_name AS staff_name, ir.request_code
                FROM tickets t
                LEFT JOIN users u_st ON t.staff_id = u_st.user_id
                LEFT JOIN requests ir ON t.request_id = ir.request_id
                LEFT JOIN warehouse_records wr ON wr.ticket_id = t.ticket_id AND wr.record_type = 'EXPORT'
                WHERE t.ticket_type = 'EXPORT' AND t.status = 'Chờ lập biên bản' AND t.is_deleted = false AND wr.record_id IS NULL
                ORDER BY t.completed_at DESC, t.ticket_id DESC";
        $res = pg_query($this->conn, $sql);
        return $res ? (pg_fetch_all($res) ?: []) : [];
    }

    public function createExportWarehouseRecordFromTicket(int $ticketId, int $accountantId, string $note = '', array $accActualQty = []): array
    {
        $resTk = pg_query_params(
            $this->conn,
            "SELECT t.*,
                    (SELECT wr.record_id FROM warehouse_records wr WHERE wr.ticket_id = t.ticket_id AND wr.record_type = 'EXPORT' LIMIT 1) AS existing_record_id
             FROM tickets t
             WHERE t.ticket_id = $1 AND t.ticket_type = 'EXPORT' AND t.is_deleted = false LIMIT 1",
            [$ticketId]
        );
        $tk = $resTk ? pg_fetch_assoc($resTk) : null;
        if (!$tk) return ['status' => 'error', 'message' => 'Không tìm thấy phiếu xuất kho.'];
        if (!empty($tk['existing_record_id'])) return ['status' => 'error', 'message' => 'Phiếu xuất kho này đã được lập biên bản rồi!'];

        $resDet = pg_query_params(
            $this->conn,
            "SELECT variant_id, quantity, COALESCE(processed_qty, 0) AS actual_qty, note FROM ticket_details WHERE ticket_id = $1 ORDER BY detail_id ASC",
            [$ticketId]
        );
        $items = $resDet ? (pg_fetch_all($resDet) ?: []) : [];
        if (empty($items)) return ['status' => 'error', 'message' => 'Phiếu xuất kho không có chi tiết sản phẩm.'];

        // Ràng buộc: SL thực tế Kế toán đếm phải khớp với SL Nhân viên xuất kho đã đếm
        foreach ($items as $it) {
            $vid = (int)$it['variant_id'];
            $staffQty = (int)$it['actual_qty'];
            if (array_key_exists($vid, $accActualQty) || array_key_exists((string)$vid, $accActualQty)) {
                $accQty = (int)($accActualQty[$vid] ?? $accActualQty[(string)$vid]);
                if ($accQty !== $staffQty) {
                    return ['status' => 'error', 'message' => 'Số lượng có chênh lệch với Nhân viên xuất kho, vui lòng kiểm tra lại'];
                }
            }
        }

        $recPrefix = 'BBX-' . date('ymd') . '-';
        $rNext = pg_query_params(
            $this->conn,
            "SELECT COALESCE(MAX(REPLACE(record_code, $1, '')::integer), 0) + 1 AS next_id FROM warehouse_records WHERE record_code ~ ('^' || $1 || '[0-9]+$')",
            [$recPrefix]
        );
        $recordCode = $recPrefix . str_pad((string)($rNext ? pg_fetch_result($rNext, 0, 'next_id') : 1), 4, '0', STR_PAD_LEFT);

        pg_query($this->conn, 'BEGIN');
        try {
            $resRec = pg_query_params(
                $this->conn,
                "INSERT INTO warehouse_records (record_code, record_type, ticket_id, staff_id, status, confirmed_at, note)
                 VALUES ($1, 'EXPORT', $2, $3, 'Hoàn thành', CURRENT_TIMESTAMP, $4)
                 RETURNING record_id",
                [$recordCode, $ticketId, !empty($tk['staff_id']) ? (int)$tk['staff_id'] : null, $note !== '' ? $note : ($tk['note'] ?? '')]
            );
            if (!$resRec) throw new Exception('Không thể tạo biên bản xuất kho.');
            $recordId = (int)pg_fetch_result($resRec, 0, 'record_id');

            foreach ($items as $it) {
                pg_query_params(
                    $this->conn,
                    "INSERT INTO warehouse_record_details (record_id, variant_id, expected_qty, actual_qty, note)
                     VALUES ($1, $2, $3, $4, $5)",
                    [$recordId, (int)$it['variant_id'], (int)$it['quantity'], (int)$it['actual_qty'], $it['note'] ?? '']
                );
            }

            // Chốt tồn kho, trừ hàng trên kệ, ghi transactions
            require_once __DIR__ . '/ExportModel.php';
            $exportModel = new ExportModel();
            $exportModel->commitExportStockAndShelves($ticketId, !empty($tk['staff_id']) ? (int)$tk['staff_id'] : $accountantId);

            pg_query_params(
                $this->conn,
                "UPDATE tickets SET status = 'Đã hoàn thành', accountant_id = COALESCE(accountant_id, $1) WHERE ticket_id = $2",
                [$accountantId, $ticketId]
            );
            pg_query($this->conn, 'COMMIT');
            return [
                'status'      => 'success',
                'message'     => "Đã lập biên bản xuất kho ({$recordCode}) và cập nhật tồn kho thành công!",
                'record_code' => $recordCode,
                'staff_id'    => !empty($tk['staff_id']) ? (int)$tk['staff_id'] : 0,
            ];
        } catch (Exception $e) {
            pg_query($this->conn, 'ROLLBACK');
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function unlockExportTicketForStaff(int $ticketId): array
    {
        $resCheck = pg_query_params(
            $this->conn,
            "SELECT ticket_id, ticket_code, staff_id, status FROM tickets WHERE ticket_id = $1 AND ticket_type = 'EXPORT' AND is_deleted = false",
            [$ticketId]
        );
        $tk = $resCheck ? pg_fetch_assoc($resCheck) : null;
        if (!$tk) return ['status' => 'error', 'message' => 'Không tìm thấy phiếu xuất kho!'];
        if ($tk['status'] !== 'Chờ lập biên bản') return ['status' => 'error', 'message' => 'Chỉ có thể mở khóa phiếu đang ở trạng thái Chờ lập biên bản!'];

        $resUp = pg_query_params(
            $this->conn,
            "UPDATE tickets SET status = 'Đang xử lý' WHERE ticket_id = $1 AND status = 'Chờ lập biên bản' AND is_deleted = false",
            [$ticketId]
        );
        if (!$resUp || pg_affected_rows($resUp) <= 0) {
            return ['status' => 'error', 'message' => 'Không thể mở khóa phiếu xuất kho!'];
        }
        return [
            'status'      => 'success',
            'message'     => "Đã mở khóa phiếu xuất {$tk['ticket_code']} để nhân viên chỉnh sửa lại!",
            'staff_id'    => (int)($tk['staff_id'] ?? 0),
            'ticket_code' => $tk['ticket_code'],
        ];
    }
}
