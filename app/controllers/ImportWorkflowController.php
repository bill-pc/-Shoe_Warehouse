<?php
// app/controllers/ImportWorkflowController.php
require_once __DIR__ . '/../models/ImportWorkflowModel.php';

class ImportWorkflowController
{
    private $model;

    public function __construct()
    {
        $this->model = new ImportWorkflowModel();
    }

    /**
     * Tái sử dụng Pusher để đồng bộ trạng thái real-time giữa các vai trò không cần F5
     */
    private function triggerWorkflowPusher(string $actionType, array $payload = []): void
    {
        try {
            $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
            if (file_exists($autoloadPath)) {
                require_once $autoloadPath;
            }
            $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
            if (empty($pusherConfig['key']) || empty($pusherConfig['secret']) || empty($pusherConfig['app_id'])) {
                return;
            }
            $pusher = new \Pusher\Pusher(
                $pusherConfig['key'],
                $pusherConfig['secret'],
                $pusherConfig['app_id'],
                ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]
            );
            $pusher->trigger('warehouse-channel', 'workflow-updated', array_merge(['action' => $actionType], $payload));
        } catch (\Throwable $e) {
            error_log('Pusher workflow error: ' . $e->getMessage());
        }
    }

    private function requireRoles(array $allowedRoles): void
    {
        $role = strtoupper($_SESSION['role'] ?? '');
        if (!in_array($role, $allowedRoles, true)) {
            $_SESSION['error'] = 'Bạn không có quyền truy cập chức năng này!';
            header('Location: index.php');
            exit;
        }
    }

    private function handleDocumentUpload(string $fieldName, string $prefix = 'DOC'): ?array
    {
        require_once __DIR__ . '/../helpers/UploadHelper.php';
        return UploadHelper::uploadDocument($fieldName, $prefix);
    }

    /**
     * Dữ liệu trang OWNER: Theo dõi & Phê duyệt phiếu nhập
     */
    public function ownerImports(): array
    {
        $this->requireRoles(['OWNER']);
        $filterStatus = $_GET['filter_status'] ?? '';
        $search = trim($_GET['search'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');
        $pendingCounts = $this->model->getOwnerPendingCounts();

        $reqType = strtoupper(trim($_GET['req_type'] ?? 'IMPORT'));
        if (!in_array($reqType, ['IMPORT', 'EXPORT'], true)) {
            $reqType = 'IMPORT';
        }
        $tickets = ($reqType === 'EXPORT')
            ? $this->model->getExportRequests($filterStatus, $search, $fromDate, $toDate)
            : $this->model->getImportRequests($filterStatus, $search, $fromDate, $toDate);

        return [
            'tickets'        => $tickets,
            'pending_counts' => $pendingCounts,
            'filter_status'  => $filterStatus,
            'search'         => $search,
            'from_date'      => $fromDate,
            'to_date'        => $toDate,
            'req_type'       => $reqType,
        ];
    }

    /**
     * Dữ liệu trang OWNER: Quản lý nhà cung cấp
     */
    public function ownerSuppliers(): array
    {
        $this->requireRoles(['MANAGER']);
        $search = trim($_GET['search'] ?? '');
        return [
            'suppliers' => $this->model->getSuppliers($search),
            'search'    => $search,
        ];
    }

    private function validateSupplierFields(string $name, string $phone, string $address): ?string
    {
        if ($name === '') {
            return 'Vui lòng nhập Tên nhà cung cấp!';
        }
        if ($phone === '') {
            return 'Vui lòng nhập Số điện thoại!';
        }
        if (!preg_match('/^(03|05|07|08|09)\d{8}$/', $phone)) {
            return 'Số điện thoại không hợp lệ! Phải gồm đúng 10 chữ số và bắt đầu bằng đầu số di động Việt Nam (03, 05, 07, 08, 09).';
        }
        if ($address === '') {
            return 'Vui lòng nhập Địa chỉ nhà cung cấp!';
        }
        $addrLen = mb_strlen($address, 'UTF-8');
        if ($addrLen < 5 || $addrLen > 255) {
            return 'Địa chỉ phải có độ dài từ 5 đến 255 ký tự!';
        }
        if (!preg_match('/^[\p{L}\p{N}\s,\.\/-]+$/u', $address) || !preg_match('/[\p{L}\p{N}]/u', $address)) {
            return 'Địa chỉ chỉ được chứa chữ tiếng Việt, số, khoảng trắng và các ký tự , . / - (không chỉ gồm khoảng trắng hoặc ký tự đặc biệt).';
        }
        return null;
    }

    public function handleAddSupplier(): void
    {
        $this->requireRoles(['MANAGER']);
        $name = trim($_POST['supplier_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $err = $this->validateSupplierFields($name, $phone, $address);
        if ($err !== null) {
            $_SESSION['error'] = $err;
        } else {
            $ok = $this->model->addSupplier($name, $address, $phone);
            $_SESSION[$ok ? 'success' : 'error'] = $ok ? 'Thêm nhà cung cấp thành công!' : 'Lỗi thêm nhà cung cấp.';
        }
        header('Location: index.php?page=owner_suppliers');
        exit;
    }

    public function handleUpdateSupplier(): void
    {
        $this->requireRoles(['MANAGER']);
        $id = (int)($_POST['supplier_id'] ?? 0);
        $name = trim($_POST['supplier_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $linkedReason = $id > 0 ? $this->model->hasSupplierLinkedData($id) : null;
        if ($linkedReason !== null) {
            $_SESSION['error'] = "Không thể chỉnh sửa nhà cung cấp này vì {$linkedReason}!";
            header('Location: index.php?page=owner_suppliers');
            exit;
        }
        $err = $id <= 0 ? 'Mã nhà cung cấp không hợp lệ!' : $this->validateSupplierFields($name, $phone, $address);
        if ($err !== null) {
            $_SESSION['error'] = $err;
        } else {
            $ok = $this->model->updateSupplier($id, $name, $address, $phone);
            $_SESSION[$ok ? 'success' : 'error'] = $ok ? 'Cập nhật nhà cung cấp thành công!' : 'Lỗi cập nhật nhà cung cấp.';
        }
        header('Location: index.php?page=owner_suppliers');
        exit;
    }

    public function handleToggleSupplierStatus(): void
    {
        $this->requireRoles(['MANAGER']);
        $id = (int)($_POST['supplier_id'] ?? 0);
        $newStatus = $id > 0 ? $this->model->toggleSupplierStatus($id) : null;
        if ($newStatus === null) {
            $_SESSION['error'] = 'Không thể cập nhật trạng thái nhà cung cấp.';
        } else {
            $_SESSION['success'] = $newStatus
                ? 'Đã kích hoạt nhà cung cấp hoạt động trở lại!'
                : 'Đã tạm ngưng nhà cung cấp (không thể chọn trong nghiệp vụ mới, giữ nguyên dữ liệu cũ)!';
        }
        header('Location: index.php?page=owner_suppliers');
        exit;
    }

    public function handleDeleteSupplier(): void
    {
        $this->requireRoles(['MANAGER']);
        $id = (int)($_POST['supplier_id'] ?? 0);
        $linkedReason = $id > 0 ? $this->model->hasSupplierLinkedData($id) : null;
        if ($linkedReason !== null) {
            $_SESSION['error'] = "Không thể xóa nhà cung cấp này vì {$linkedReason}!";
            header('Location: index.php?page=owner_suppliers');
            exit;
        }
        $ok = $id > 0 && $this->model->deleteSupplier($id);
        $_SESSION[$ok ? 'success' : 'error'] = $ok ? 'Đã xóa nhà cung cấp!' : 'Không thể xóa nhà cung cấp.';
        header('Location: index.php?page=owner_suppliers');
        exit;
    }

    /**
     * Dữ liệu trang OWNER: Quản lý giá sản phẩm (Danh mục -> Sản phẩm -> Biến thể)
     */
    public function ownerPrices(): array
    {
        $this->requireRoles(['MANAGER']);
        $categoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
        $categories = $this->model->getCategoriesForPricing();
        $products = $categoryId > 0 ? $this->model->getProductsByCategoryForPricing($categoryId) : [];
        $currentCategory = null;
        foreach ($categories as $c) {
            if ((int)$c['category_id'] === $categoryId) {
                $currentCategory = $c;
                break;
            }
        }
        return [
            'categories'       => $categories,
            'products'         => $products,
            'category_id'      => $categoryId,
            'current_category' => $currentCategory,
        ];
    }

    public function getProductVariantsPriceAjax(): void
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        $role = strtoupper($_SESSION['role'] ?? '');
        if ($role !== 'MANAGER') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Không có quyền truy cập.']);
            exit;
        }
        $productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
        if ($productId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Thiếu mã sản phẩm.']);
            exit;
        }
        $variants = $this->model->getVariantsByProductForPricing($productId);
        echo json_encode(['status' => 'success', 'data' => $variants]);
        exit;
    }

    public function handleUpdateVariantPrices(): void
    {
        $this->requireRoles(['MANAGER']);
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $prices = $_POST['prices'] ?? [];
        $ok = is_array($prices) && $this->model->updateVariantPrices($prices);
        $_SESSION[$ok ? 'success' : 'error'] = $ok ? 'Cập nhật giá nhập sản phẩm thành công!' : 'Không thể cập nhật giá sản phẩm.';
        header('Location: index.php?page=owner_prices' . ($categoryId > 0 ? '&category_id=' . $categoryId : ''));
        exit;
    }

    /**
     * Danh sách Đơn mua hàng (dùng chung cho MANAGER: Quản lý đơn hàng & ACCOUNTANT: Quản lý chứng từ -> Đơn mua hàng)
     */
    public function purchaseOrders(): array
    {
        $this->requireRoles(['MANAGER', 'ACCOUNTANT', 'OWNER']);
        $search = trim($_GET['search'] ?? '');
        $filterStatus = trim($_GET['filter_status'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');
        return [
            'orders'            => $this->model->getPurchaseOrders($search, $fromDate, $toDate, $filterStatus),
            'approved_requests' => $this->model->getApprovedRequestsWithoutPo(),
            'search'            => $search,
            'filter_status'     => $filterStatus,
            'from_date'         => $fromDate,
            'to_date'           => $toDate,
        ];
    }

    /**
     * POST: Kế toán tạo Đơn mua hàng từ Phiếu đề nghị nhập đã duyệt
     */
    public function handleCreatePurchaseOrder(): void
    {
        $this->requireRoles(['ACCOUNTANT', 'MANAGER']);
        $requestId = (int)($_POST['request_id'] ?? ($_POST['ticket_id'] ?? 0));
        $note = trim($_POST['note'] ?? '');
        $res = $this->model->createPurchaseOrderFromTicket($requestId, (int)$_SESSION['user_id'], 0, $note);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('po_created', ['request_id' => $requestId, 'order_code' => $res['order_code'] ?? '']);
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=purchase_orders');
        exit;
    }

    /**
     * Kế toán tạo Phiếu nhập kho từ Đơn mua hàng + chỉ định nhân viên -> chuyển vào Quản lý phiếu (Chờ nhập hàng)
     */
    public function handleCreateImportTicketFromPo(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $orderId = (int)($_POST['order_id'] ?? 0);
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        $res = $this->model->createImportTicketFromPurchaseOrder($orderId, (int)$_SESSION['user_id'], $staffId, $note);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_ticket_created', ['order_id' => $orderId, 'ticket_id' => $res['ticket_id'] ?? 0, 'staff_id' => $staffId]);
            // Bắn Pusher trực tiếp cho nhân viên được giao để bật badge đỏ trên nút Nhập kho
            try {
                require_once __DIR__ . '/../../vendor/autoload.php';
                $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
                if (!empty($pusherConfig['key']) && !empty($pusherConfig['secret']) && !empty($pusherConfig['app_id']) && $staffId > 0) {
                    $pusher = new \Pusher\Pusher($pusherConfig['key'], $pusherConfig['secret'], $pusherConfig['app_id'], ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]);
                    $pusher->trigger('warehouse-channel', 'new-ticket-' . $staffId, ['message' => 'Kế toán vừa giao cho bạn 1 phiếu Nhập kho mới (' . ($res['ticket_code'] ?? '') . ')!']);
                    $pusher->trigger('warehouse-channel', 'refresh-badge-' . $staffId, ['refresh' => true]);
                }
            } catch (\Throwable $e) {
            }
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=ticket_create&type=IMPORT&view=warehouse');
        exit;
    }

    /**
     * POST: MANAGER cập nhật phiếu đề nghị xuất (chỉ khi Chờ duyệt)
     */
    public function handleUpdateExportRequest(): void
    {
        $this->requireRoles(['MANAGER']);
        $requestId = (int)($_POST['request_id'] ?? 0);
        $approvedId = !empty($_POST['approved_id']) ? (int)$_POST['approved_id'] : null;
        $exportType = trim($_POST['export_type'] ?? 'Xuất kho kiêm vận chuyển nội bộ');
        $receiverAddress = trim($_POST['receiver_address'] ?? '');
        $note = trim($_POST['note'] ?? '');
        $variantIds = $_POST['variant_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];

        $details = [];
        if (is_array($variantIds) && is_array($quantities)) {
            foreach ($variantIds as $idx => $vid) {
                $v = (int)$vid;
                $q = (int)($quantities[$idx] ?? 0);
                if ($v > 0 && $q > 0) $details[] = ['variant_id' => $v, 'quantity' => $q];
            }
        }
        if ($requestId <= 0) {
            $_SESSION['error'] = 'Thiếu mã phiếu đề nghị xuất cần cập nhật.';
            header('Location: index.php?page=ticket_create&type=EXPORT&view=request');
            exit;
        }
        $res = $this->model->updateExportRequest($requestId, $approvedId, $exportType, $receiverAddress, $note, $details);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_created', ['request_id' => $requestId]);
            $_SESSION['success'] = $res['message'];
        } else {
            $_SESSION['error'] = $res['message'];
        }
        header('Location: index.php?page=ticket_create&type=EXPORT&view=request');
        exit;
    }

    /**
     * POST: ACCOUNTANT tạo Phiếu xuất kho từ Phiếu đề nghị xuất đã duyệt và chỉ định nhân viên
     */
    public function handleCreateExportTicketFromRequest(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $requestId = (int)($_POST['request_id'] ?? 0);
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');

        $res = $this->model->createExportTicketFromRequest($requestId, (int)$_SESSION['user_id'], $staffId, $note);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_ticket_created', [
                'ticket_id'   => $res['ticket_id'] ?? 0,
                'ticket_code' => $res['ticket_code'] ?? '',
            ]);
            if (!empty($res['staff_id'])) {
                try {
                    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
                    if (file_exists($autoloadPath)) require_once $autoloadPath;
                    $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
                    if (!empty($pusherConfig['key']) && !empty($pusherConfig['secret']) && !empty($pusherConfig['app_id'])) {
                        $pusher = new \Pusher\Pusher($pusherConfig['key'], $pusherConfig['secret'], $pusherConfig['app_id'], ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]);
                        $pusher->trigger('warehouse-channel', 'refresh-badge-' . (int)$res['staff_id'], ['refresh' => true]);
                    }
                } catch (\Throwable $e) {
                }
            }
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=ticket_create&type=EXPORT&view=warehouse');
        exit;
    }

    /**
     * POST: ACCOUNTANT mở khóa phiếu xuất kho (Chờ lập biên bản -> Đang xử lý) để nhân viên sửa lại
     */
    public function handleUnlockExportTicket(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        if ($ticketId <= 0) {
            $_SESSION['error'] = 'Thiếu mã phiếu xuất kho!';
            header('Location: index.php?page=ticket_create&type=EXPORT&view=warehouse');
            exit;
        }
        $res = $this->model->unlockExportTicketForStaff($ticketId);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_unlocked', [
                'ticket_id'   => $ticketId,
                'ticket_code' => $res['ticket_code'] ?? '',
                'staff_id'    => (int)($res['staff_id'] ?? 0),
            ]);
            if (!empty($res['staff_id'])) {
                try {
                    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
                    if (file_exists($autoloadPath)) require_once $autoloadPath;
                    $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
                    if (!empty($pusherConfig['key']) && !empty($pusherConfig['secret']) && !empty($pusherConfig['app_id'])) {
                        $pusher = new \Pusher\Pusher($pusherConfig['key'], $pusherConfig['secret'], $pusherConfig['app_id'], ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]);
                        $pusher->trigger('warehouse-channel', 'refresh-badge-' . (int)$res['staff_id'], ['refresh' => true]);
                    }
                } catch (\Throwable $e) {
                }
            }
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=ticket_create&type=EXPORT&view=warehouse');
        exit;
    }

    /**
     * Xuất PDF Đơn mua hàng tự động tải xuống: "Đơn mua hàng <order_code>.pdf"
     */
    public function exportPurchaseOrderPdf(): void
    {
        $this->requireRoles(['MANAGER', 'ACCOUNTANT', 'OWNER']);
        $orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
        if ($orderId <= 0) die('Thiếu mã đơn hàng.');

        $bundle = $this->model->getFullPurchaseOrderBundle($orderId);
        if (!$bundle || empty($bundle['purchase_order'])) {
            die('Không tìm thấy đơn mua hàng.');
        }

        $po = $bundle['purchase_order'];
        $tk = $bundle['ticket'];
        $details = $bundle['details'] ?? [];
        $totalQty = 0;
        $grandTotal = 0;
        foreach ($details as $it) {
            $q = (int)$it['quantity'];
            $p = (float)($it['import_price'] ?? 0);
            $totalQty += $q;
            $grandTotal += ($q * $p);
        }

        if (ob_get_length()) ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đơn mua hàng <?= htmlspecialchars($po['order_code']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4; margin: 14mm; }
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 20px; background: #fff; font-size: 14px; line-height: 1.5; }
        .no-print { text-align: right; margin-bottom: 14px; }
        .btn-dl { padding: 7px 14px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        h2 { text-align: center; margin: 0 0 4px 0; text-transform: uppercase; font-size: 20px; }
        .sub { text-align: center; font-style: italic; color: #444; margin-bottom: 16px; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items-table th, .items-table td { border: 1px solid #222; padding: 6px 8px; }
        .items-table th { background: #f2f2f2; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-grid { width: 100%; margin-top: 34px; text-align: center; }
        .sign-grid td { width: 25%; vertical-align: top; padding: 6px; }
        .sign-space { height: 70px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button class="btn-dl" onclick="downloadPoPdf()">Tải lại PDF</button></div>
    <div id="po-pdf-content">
        <h2>ĐƠN MUA HÀNG</h2>
        <div class="sub">Mã đơn hàng: <strong><?= htmlspecialchars($po['order_code']) ?></strong> &nbsp;|&nbsp; Phiếu đề nghị: <strong><?= htmlspecialchars($tk['request_code'] ?: $tk['ticket_code']) ?></strong></div>

        <table class="info-grid">
            <tr>
                <td style="width: 55%;"><strong>Đơn vị mua hàng:</strong> <?= htmlspecialchars($po['buyer_unit'] ?: 'Cửa hàng Giày') ?></td>
                <td style="width: 45%;"><strong>Ngày lập đơn:</strong> <?= date('d/m/Y', strtotime($po['created_at'])) ?></td>
            </tr>
            <tr>
                <td colspan="2"><strong>Địa chỉ:</strong> <?= htmlspecialchars($po['buyer_address'] ?: '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM') ?></td>
            </tr>
            <tr>
                <td><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($po['supplier_name'] ?: '-') ?></td>
                <td><strong>Người lập đơn:</strong> <?= htmlspecialchars($po['created_by_name'] ?: '-') ?></td>
            </tr>
            <tr>
                <td colspan="2"><strong>Địa chỉ nhà cung cấp:</strong> <?= htmlspecialchars($po['supplier_address'] ?: '-') ?></td>
            </tr>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">STT</th>
                    <th style="width: 15%;">Mã SKU</th>
                    <th style="width: 12%;">Hãng</th>
                    <th>Tên sản phẩm</th>
                    <th style="width: 14%;">Biến thể</th>
                    <th style="width: 7%;">SL</th>
                    <th style="width: 13%;">Đơn giá</th>
                    <th style="width: 15%;">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($details as $idx => $it):
                    $q = (int)$it['quantity'];
                    $p = (float)($it['import_price'] ?? 0);
                ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                        <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                        <td class="text-center"><?= htmlspecialchars(($it['color'] ?: '') . ' - Sz ' . ($it['size'] ?: '')) ?></td>
                        <td class="text-center"><strong><?= $q ?></strong></td>
                        <td class="text-right"><?= number_format($p, 0, ',', '.') ?> đ</td>
                        <td class="text-right"><strong><?= number_format($q * $p, 0, ',', '.') ?> đ</strong></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="5" class="text-right"><strong>TỔNG CỘNG:</strong></td>
                    <td class="text-center"><strong><?= number_format($totalQty) ?></strong></td>
                    <td></td>
                    <td class="text-right"><strong><?= number_format($grandTotal, 0, ',', '.') ?> đ</strong></td>
                </tr>
            </tbody>
        </table>

        <table class="sign-grid">
            <tr>
                <td><strong>Người lập đơn</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($po['created_by_name'] ?: '') ?></strong></td>
                <td><strong>Chủ cửa hàng</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($tk['approved_by_name'] ?: '') ?></strong></td>
                <td><strong>Đại diện nhà cung cấp</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($po['supplier_name'] ?: '') ?></strong></td>
            </tr>
        </table>
    </div>
    <script>
        function downloadPoPdf() {
            const el = document.getElementById('po-pdf-content');
            const fn = <?= json_encode('Đơn mua hàng ' . $po['order_code'] . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            if (typeof html2pdf !== 'undefined') {
                html2pdf().set({ margin: [10, 10, 10, 10], filename: fn, image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, useCORS: true }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } }).from(el).save();
            } else {
                window.print();
            }
        }
        window.addEventListener('load', () => setTimeout(downloadPoPdf, 200));
    </script>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Dữ liệu trang ACCOUNTANT 1: Ghi nhận công nợ & Lập phiếu chi
     */
    public function accountantPayments(): array
    {
        $this->requireRoles(['ACCOUNTANT']);
        $filterStatus = $_GET['filter_status'] ?? '';
        $search = trim($_GET['search'] ?? '');

        return [
            'tickets'       => $this->model->getImportTicketsByScope('ACCOUNTANT', 'payments', $filterStatus, $search),
            'filter_status' => $filterStatus,
            'search'        => $search,
        ];
    }

    /**
     * Dữ liệu trang ACCOUNTANT: Đối chiếu chứng từ (3 bảng: Đề nghị - Đơn mua - Biên bản nhập)
     */
    public function accountantReconcile(): array
    {
        $this->requireRoles(['ACCOUNTANT']);
        $search = trim($_GET['search'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');
        $tickets = $this->model->getReconcileTickets($search, $fromDate, $toDate);
        $selectedTicketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : (!empty($tickets) ? (int)$tickets[0]['ticket_id'] : 0);
        $compare = $selectedTicketId > 0 ? $this->model->getReconciliationCompareBundle($selectedTicketId) : null;

        return [
            'tickets'            => $tickets,
            'selected_ticket_id' => $selectedTicketId,
            'compare'            => $compare,
            'search'             => $search,
            'from_date'          => $fromDate,
            'to_date'            => $toDate,
        ];
    }

    /**
     * Dữ liệu trang OWNER: Danh sách Phiếu đối soát chứng từ (Khớp / Không khớp dữ liệu)
     */
    public function ownerReconciliations(): array
    {
        $this->requireRoles(['OWNER']);
        $search = trim($_GET['search'] ?? '');
        $resultFilter = trim($_GET['result'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');

        return [
            'reconciliations' => $this->model->getAllReconciliations($search, $resultFilter, $fromDate, $toDate),
            'search'          => $search,
            'result_filter'   => $resultFilter,
            'from_date'       => $fromDate,
            'to_date'         => $toDate,
        ];
    }

    /**
     * Danh sách Biên bản nhập kho (dùng chung cho ACCOUNTANT & STAFF)
     */
    public function warehouseRecords(): array
    {
        $this->requireRoles(['ACCOUNTANT', 'STAFF', 'MANAGER', 'OWNER']);
        $recordType = strtoupper($_GET['record_type'] ?? 'IMPORT');
        $search = trim($_GET['search'] ?? '');
        $filterStatus = trim($_GET['filter_status'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');
        $staffId = (strtoupper($_SESSION['role'] ?? '') === 'STAFF') ? (int)$_SESSION['user_id'] : null;

        return [
            'records'         => $this->model->getWarehouseRecords($recordType, $search, $fromDate, $toDate, $staffId, $filterStatus),
            'pending_tickets' => $recordType === 'EXPORT'
                ? $this->model->getExportTicketsWaitingForRecord()
                : $this->model->getTicketsWaitingForRecord(),
            'record_type'     => $recordType,
            'search'          => $search,
            'filter_status'   => $filterStatus,
            'from_date'       => $fromDate,
            'to_date'         => $toDate,
        ];
    }

    /**
     * POST: Kế toán lập Biên bản nhập kho từ Phiếu nhập (Chờ lập biên bản) + đính kèm Hóa đơn mua hàng
     */
    public function handleCreateWarehouseRecord(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $recordType = strtoupper(trim($_POST['record_type'] ?? 'IMPORT'));
        $note = trim($_POST['note'] ?? '');
        $accActualQty = is_array($_POST['acc_actual_qty'] ?? null) ? $_POST['acc_actual_qty'] : [];

        if ($recordType === 'EXPORT') {
            $res = $this->model->createExportWarehouseRecordFromTicket($ticketId, (int)$_SESSION['user_id'], $note, $accActualQty);
        } else {
            $invoiceDoc = $this->handleDocumentUpload('invoice_file', 'HDM');
            if (is_array($invoiceDoc) && isset($invoiceDoc['error'])) {
                $_SESSION['error'] = $invoiceDoc['error'];
                header('Location: index.php?page=warehouse_records&record_type=IMPORT');
                exit;
            }
            $res = $this->model->createWarehouseRecordFromTicket($ticketId, (int)$_SESSION['user_id'], $note, $invoiceDoc, $accActualQty);
            if (($res['status'] ?? '') !== 'success') {
                UploadHelper::deleteOrphanFile($invoiceDoc);
            }
        }
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('record_created', ['ticket_id' => $ticketId, 'record_code' => $res['record_code'] ?? '', 'staff_id' => (int)($res['staff_id'] ?? 0)]);
            if (!empty($res['staff_id'])) {
                try {
                    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
                    if (file_exists($autoloadPath)) require_once $autoloadPath;
                    $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
                    if (!empty($pusherConfig['key']) && !empty($pusherConfig['secret']) && !empty($pusherConfig['app_id'])) {
                        $pusher = new \Pusher\Pusher($pusherConfig['key'], $pusherConfig['secret'], $pusherConfig['app_id'], ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]);
                        $pusher->trigger('warehouse-channel', 'refresh-badge-' . (int)$res['staff_id'], ['refresh' => true]);
                    }
                } catch (\Throwable $e) {
                }
            }
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=warehouse_records&record_type=' . $recordType);
        exit;
    }

    /**
     * POST: Kế toán mở khóa phiếu nhập kho (Chờ lập biên bản -> Đang xử lý) để nhân viên sửa lại
     */
    public function handleUnlockImportTicket(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        if ($ticketId <= 0) {
            $_SESSION['error'] = 'Thiếu mã phiếu nhập kho!';
            header('Location: index.php?page=ticket_create&type=IMPORT&view=warehouse');
            exit;
        }
        $res = $this->model->unlockImportTicketForStaff($ticketId);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_unlocked', [
                'ticket_id'   => $ticketId,
                'ticket_code' => $res['ticket_code'] ?? '',
                'staff_id'    => (int)($res['staff_id'] ?? 0),
            ]);
            if (!empty($res['staff_id'])) {
                try {
                    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
                    if (file_exists($autoloadPath)) require_once $autoloadPath;
                    $pusherConfig = require __DIR__ . '/../../config/pusherconfig.php';
                    if (!empty($pusherConfig['key']) && !empty($pusherConfig['secret']) && !empty($pusherConfig['app_id'])) {
                        $pusher = new \Pusher\Pusher($pusherConfig['key'], $pusherConfig['secret'], $pusherConfig['app_id'], ['cluster' => $pusherConfig['cluster'] ?? 'ap1', 'useTLS' => true]);
                        $pusher->trigger('warehouse-channel', 'refresh-badge-' . (int)$res['staff_id'], ['refresh' => true]);
                    }
                } catch (\Throwable $e) {
                }
            }
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=ticket_create&type=IMPORT&view=warehouse');
        exit;
    }

    /**
     * AJAX: Trả về chi tiết 1 Biên bản nhập kho
     */
    public function getWarehouseRecordAjax(): void
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        $recordId = isset($_GET['record_id']) ? (int)$_GET['record_id'] : 0;
        if ($recordId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Thiếu mã biên bản.']);
            exit;
        }
        $bundle = $this->model->getFullWarehouseRecordBundle($recordId);
        if (!$bundle) {
            echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy biên bản.']);
            exit;
        }
        echo json_encode(['status' => 'success', 'data' => $bundle]);
        exit;
    }

    /**
     * AJAX: Trả về dữ liệu đối chiếu 3 bảng cho 1 ticket_id (dùng cho popup Chủ cửa hàng)
     */
    public function getReconciliationCompareAjax(): void
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;
        if ($ticketId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Thiếu mã phiếu nhập.']);
            exit;
        }
        $bundle = $this->model->getReconciliationCompareBundle($ticketId);
        if (!$bundle) {
            echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy dữ liệu đối soát.']);
            exit;
        }
        echo json_encode(['status' => 'success', 'data' => $bundle]);
        exit;
    }

    /**
     * POST: Kế toán lưu Phiếu đối soát chứng từ (Khớp dữ liệu / Không khớp dữ liệu) + Upload Hóa đơn mua hàng
     */
    public function handleSaveReconciliation(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $result = trim($_POST['result'] ?? '');
        $note = trim($_POST['note'] ?? '');

        $invoiceDoc = $this->handleDocumentUpload('invoice_file', 'HDM');
        if (is_array($invoiceDoc) && isset($invoiceDoc['error'])) {
            $_SESSION['error'] = $invoiceDoc['error'];
            header('Location: index.php?page=accountant_reconcile');
            exit;
        }

        $res = $this->model->saveReconciliationRecord($ticketId, (int)$_SESSION['user_id'], $result, $note, $invoiceDoc);
        if (($res['status'] ?? '') !== 'success') {
            UploadHelper::deleteOrphanFile($invoiceDoc);
        }
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('reconciliation_saved', ['ticket_id' => $ticketId, 'result' => $result]);
        }
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=accountant_reconcile');
        exit;
    }

    /**
     * Danh sách Phiếu đề nghị (Quản lý chứng từ -> Phiếu đề nghị)
     */
    public function accountantRequests(): array
    {
        $this->requireRoles(['ACCOUNTANT', 'OWNER']);
        $search = trim($_GET['search'] ?? '');
        $filterStatus = trim($_GET['filter_status'] ?? '');
        $filterType = strtoupper(trim($_GET['filter_type'] ?? ''));
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');

        $requests = [];
        if ($filterType === '' || $filterType === 'IMPORT') {
            $requests = array_merge($requests, $this->model->getImportRequests($filterStatus, $search, $fromDate ?: null, $toDate ?: null));
        }
        if ($filterType === '' || $filterType === 'EXPORT') {
            $requests = array_merge($requests, $this->model->getExportRequests($filterStatus, $search, $fromDate ?: null, $toDate ?: null));
        }
        usort($requests, fn($a, $b) => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));

        return [
            'requests'      => $requests,
            'search'        => $search,
            'filter_status' => $filterStatus,
            'filter_type'   => $filterType,
            'from_date'     => $fromDate,
            'to_date'       => $toDate,
        ];
    }

    /**
     * Danh sách Hóa đơn mua hàng (Quản lý chứng từ -> Hóa đơn mua hàng)
     */
    public function purchaseInvoices(): array
    {
        $this->requireRoles(['ACCOUNTANT', 'OWNER']);
        $search = trim($_GET['search'] ?? '');
        $fromDate = !empty($_GET['from_date']) ? trim($_GET['from_date']) : date('Y-m-01');
        $toDate = !empty($_GET['to_date']) ? trim($_GET['to_date']) : date('Y-m-d');
        return [
            'invoices'  => $this->model->getPurchaseInvoices($search, $fromDate, $toDate),
            'search'    => $search,
            'from_date' => $fromDate,
            'to_date'   => $toDate,
        ];
    }

    /**
     * Xuất PDF Phiếu đối soát chứng từ: "Phiếu đối soát <ticket_code>.pdf"
     */
    public function exportReconciliationPdf(): void
    {
        $this->requireRoles(['ACCOUNTANT', 'OWNER']);
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;
        if ($ticketId <= 0) die('Thiếu mã phiếu nhập.');
        $bundle = $this->model->getReconciliationCompareBundle($ticketId);
        if (!$bundle) die('Không tìm thấy dữ liệu đối soát.');

        $hd = $bundle['header'] ?? [];
        $rr = $bundle['reconciliation'] ?? [];
        $reqItems = $bundle['request_items'] ?? [];
        $recItems = $bundle['record_items'] ?? [];
        if (ob_get_length()) ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Phiếu đối soát <?= htmlspecialchars($rr['reconciliation_code'] ?? $hd['ticket_code']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 18px; background: #fff; font-size: 13px; line-height: 1.45; }
        .no-print { text-align: right; margin-bottom: 12px; }
        .btn-dl { padding: 6px 14px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        h2 { text-align: center; margin: 0 0 4px 0; text-transform: uppercase; font-size: 18px; }
        h4 { margin: 12px 0 6px 0; font-size: 14px; }
        .sub { text-align: center; font-style: italic; color: #444; margin-bottom: 12px; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .info-grid td { padding: 3px 6px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .items-table th, .items-table td { border: 1px solid #222; padding: 5px 6px; }
        .items-table th { background: #f2f2f2; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-grid { width: 100%; margin-top: 28px; text-align: center; }
        .sign-grid td { width: 50%; vertical-align: top; padding: 8px; }
        .sign-space { height: 64px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button class="btn-dl" onclick="downloadReconPdf()">Tải lại PDF</button></div>
    <div id="recon-pdf-content">
        <h2>BIÊN BẢN ĐỐI SOÁT CHỨNG TỪ NHẬP KHO</h2>
        <div class="sub">Mã đối soát: <strong><?= htmlspecialchars($rr['reconciliation_code'] ?? 'Chưa lưu') ?></strong> &nbsp;|&nbsp; Phiếu nhập: <strong><?= htmlspecialchars($hd['ticket_code'] ?? '-') ?></strong></div>
        <table class="info-grid">
            <tr>
                <td style="width:50%;"><strong>Phiếu đề nghị:</strong> <?= htmlspecialchars($hd['request_code'] ?? '-') ?></td>
                <td style="width:50%;"><strong>Đơn mua hàng:</strong> <?= htmlspecialchars($hd['order_code'] ?? '-') ?></td>
            </tr>
            <tr>
                <td><strong>Biên bản nhập kho:</strong> <?= htmlspecialchars($hd['record_code'] ?? '-') ?></td>
                <td><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($hd['supplier_name'] ?? '-') ?></td>
            </tr>
            <tr>
                <td><strong>Ngày đối soát:</strong> <?= !empty($rr['reconciled_at']) ? date('d/m/Y', strtotime($rr['reconciled_at'])) : 'Chưa đối soát' ?></td>
                <td><strong>Kết quả đối soát:</strong> <strong><?= htmlspecialchars($rr['result'] ?? 'Chưa xác nhận') ?></strong></td>
            </tr>
        </table>

        <h4>1. Phiếu đề nghị nhập (<?= htmlspecialchars($hd['request_code'] ?? '-') ?>)</h4>
        <table class="items-table">
            <thead><tr><th>STT</th><th>SKU</th><th>Hãng</th><th>Tên sản phẩm</th><th>Biến thể</th><th>SL đề nghị</th><th>Đơn giá</th></tr></thead>
            <tbody>
                <?php foreach ($reqItems as $i => $it): ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                    <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['color'] . ' - ' . $it['size']) ?></td>
                    <td class="text-center"><strong><?= (int)$it['quantity'] ?></strong></td>
                    <td class="text-right"><?= number_format((float)$it['unit_price'], 0, ',', '.') ?> đ</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h4>2. Đơn mua hàng (<?= htmlspecialchars($hd['order_code'] ?? '-') ?>)</h4>
        <table class="items-table">
            <thead><tr><th>STT</th><th>SKU</th><th>Hãng</th><th>Tên sản phẩm</th><th>Biến thể</th><th>SL đặt mua</th><th>Đơn giá</th></tr></thead>
            <tbody>
                <?php foreach ($reqItems as $i => $it): ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                    <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['color'] . ' - ' . $it['size']) ?></td>
                    <td class="text-center"><strong><?= (int)$it['quantity'] ?></strong></td>
                    <td class="text-right"><?= number_format((float)$it['unit_price'], 0, ',', '.') ?> đ</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h4>3. Biên bản nhập kho thực tế (<?= htmlspecialchars($hd['record_code'] ?? '-') ?>)</h4>
        <table class="items-table">
            <thead><tr><th>STT</th><th>SKU</th><th>Hãng</th><th>Tên sản phẩm</th><th>Biến thể</th><th>SL yêu cầu</th><th>SL thực nhập</th><th>Chênh lệch</th></tr></thead>
            <tbody>
                <?php foreach ($recItems as $i => $it): $diff = (int)$it['actual_qty'] - (int)$it['expected_qty']; ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                    <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['color'] . ' - ' . $it['size']) ?></td>
                    <td class="text-center"><?= (int)$it['expected_qty'] ?></td>
                    <td class="text-center"><strong><?= (int)$it['actual_qty'] ?></strong></td>
                    <td class="text-center"><strong><?= $diff === 0 ? 'Khớp' : ($diff > 0 ? '+' . $diff : $diff) ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="sign-grid">
            <tr>
                <td><strong>Kế toán đối soát</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($rr['reconciled_by_name'] ?? '') ?></strong></td>
                <td><strong>Chủ cửa hàng</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div></td>
            </tr>
        </table>
    </div>
    <script>
        function downloadReconPdf() {
            const el = document.getElementById('recon-pdf-content');
            const filename = <?= json_encode('Phiếu đối soát ' . ($rr['reconciliation_code'] ?? $hd['ticket_code']) . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            if (typeof html2pdf !== 'undefined') {
                html2pdf().set({ margin: 10, filename: filename, image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, useCORS: true }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } }).from(el).save();
            } else {
                window.print();
            }
        }
        window.addEventListener('load', () => setTimeout(downloadReconPdf, 200));
    </script>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Xuất PDF Biên bản nhập kho tự động tải xuống: "Biên bản nhập kho <record_code>.pdf"
     */
    public function exportWarehouseRecordPdf(): void
    {
        $this->requireRoles(['ACCOUNTANT', 'STAFF', 'MANAGER', 'OWNER']);
        $recordId = isset($_GET['record_id']) ? (int)$_GET['record_id'] : 0;
        if ($recordId <= 0) die('Thiếu mã biên bản.');
        $bundle = $this->model->getFullWarehouseRecordBundle($recordId);
        if (!$bundle) die('Không tìm thấy biên bản nhập kho.');

        $rec = $bundle['record'];
        $details = $bundle['details'] ?? [];
        $sumExp = 0;
        $sumAct = 0;
        foreach ($details as $it) {
            $sumExp += (int)$it['expected_qty'];
            $sumAct += (int)$it['actual_qty'];
        }
        if (ob_get_length()) ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Biên bản nhập kho <?= htmlspecialchars($rec['record_code']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4; margin: 14mm; }
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 20px; background: #fff; font-size: 14px; line-height: 1.5; }
        .no-print { text-align: right; margin-bottom: 14px; }
        .btn-dl { padding: 7px 14px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        h2 { text-align: center; margin: 0 0 4px 0; text-transform: uppercase; font-size: 20px; }
        .sub { text-align: center; font-style: italic; color: #444; margin-bottom: 16px; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items-table th, .items-table td { border: 1px solid #222; padding: 6px 8px; }
        .items-table th { background: #f2f2f2; text-align: center; }
        .text-center { text-align: center; }
        .sign-grid { width: 100%; margin-top: 34px; text-align: center; }
        .sign-grid td { width: 25%; vertical-align: top; padding: 6px; }
        .sign-space { height: 70px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button class="btn-dl" onclick="downloadRecPdf()">Tải lại PDF</button></div>
    <div id="rec-pdf-content">
        <?php $isExpRecPdf = strtoupper($rec['record_type'] ?? 'IMPORT') === 'EXPORT'; ?>
        <h2><?= $isExpRecPdf ? 'BIÊN BẢN XUẤT KHO' : 'BIÊN BẢN NHẬP KHO' ?></h2>
        <div class="sub">Mã biên bản: <strong><?= htmlspecialchars($rec['record_code']) ?></strong> &nbsp;|&nbsp; <?= $isExpRecPdf ? 'Phiếu xuất' : 'Phiếu nhập' ?>: <strong><?= htmlspecialchars($rec['ticket_code']) ?></strong></div>
        <table class="info-grid">
            <tr>
                <td style="width: 55%;"><strong><?= $isExpRecPdf ? 'Đơn vị xuất hàng:' : 'Đơn vị mua hàng:' ?></strong> <?= htmlspecialchars($rec['buyer_unit'] ?: 'Cửa hàng Giày') ?><br><strong>Địa chỉ:</strong> <?= htmlspecialchars($rec['buyer_address'] ?: '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM') ?></td>
                <td style="width: 45%;"><strong><?= $isExpRecPdf ? 'Ngày xuất hàng:' : 'Ngày nhận hàng:' ?></strong> <?= date('d/m/Y', strtotime($rec['confirmed_at'])) ?></td>
            </tr>
            <?php if (!$isExpRecPdf): ?>
            <tr>
                <td><strong>Đơn vị giao hàng (NCC):</strong> <?= htmlspecialchars($rec['supplier_name'] ?: '-') ?></td>
                <td><strong>Đơn mua hàng:</strong> <?= htmlspecialchars($rec['order_code'] ?: '-') ?></td>
            </tr>
            <?php endif; ?>
            <tr>
                <td><strong>Địa chỉ nhà cung cấp:</strong> <?= htmlspecialchars($rec['supplier_address'] ?: '-') ?></td>
                <td><strong>Người lập biên bản:</strong> <?= htmlspecialchars($rec['accountant_name'] ?: '-') ?></td>
            </tr>
        </table>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">STT</th>
                    <th style="width: 15%;">Mã SKU</th>
                    <th style="width: 10%;">Hãng</th>
                    <th>Tên sản phẩm</th>
                    <th style="width: 12%;">Màu / Size</th>
                    <th style="width: 8%;">SL YC</th>
                    <th style="width: 8%;">SL TT</th>
                    <th style="width: 12%;">Đơn giá</th>
                    <th style="width: 14%;">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php $grandTotal = 0; foreach ($details as $i => $it):
                    $unit = (float)($it['import_price'] ?? 0);
                    $act = (int)$it['actual_qty'];
                    $sub = $act * $unit;
                    $grandTotal += $sub;
                ?>
                    <tr>
                        <td class="text-center"><?= $i + 1 ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                        <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['color'] . ' - ' . $it['size']) ?></td>
                        <td class="text-center"><?= (int)$it['expected_qty'] ?></td>
                        <td class="text-center"><strong><?= $act ?></strong></td>
                        <td style="text-align:right;"><?= number_format($unit, 0, ',', '.') ?> đ</td>
                        <td style="text-align:right;"><strong><?= number_format($sub, 0, ',', '.') ?> đ</strong></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="5" style="text-align:right;"><strong>TỔNG CỘNG:</strong></td>
                    <td class="text-center"><strong><?= $sumExp ?></strong></td>
                    <td class="text-center"><strong><?= $sumAct ?></strong></td>
                    <td></td>
                    <td style="text-align:right;"><strong><?= number_format($grandTotal, 0, ',', '.') ?> đ</strong></td>
                </tr>
            </tbody>
        </table>
        <table class="sign-grid">
            <tr>
                <td><strong>Nhân viên kho</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($rec['staff_name'] ?: '') ?></strong></td>
                <td><strong>Kế toán kho</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($rec['accountant_name'] ?: '') ?></strong></td>
                <td><strong>Quản lý kho</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($rec['manager_name'] ?: '') ?></strong></td>
                <td><strong>Người giao hàng</strong><br><em>(Ký, họ tên)</em><div class="sign-space"></div></td>
            </tr>
        </table>
    </div>
    <script>
        function downloadRecPdf() {
            const el = document.getElementById('rec-pdf-content');
            const filename = <?= json_encode('Biên bản nhập kho ' . $rec['record_code'] . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            if (typeof html2pdf !== 'undefined') {
                html2pdf().set({ margin: 10, filename: filename, image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, useCORS: true }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } }).from(el).save();
            } else {
                window.print();
            }
        }
        window.addEventListener('load', () => setTimeout(downloadRecPdf, 200));
    </script>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Xuất PDF Phiếu nhập kho (không gồm ghi chú, có 3 khung chữ ký: Người tạo phiếu, Người phụ trách, Quản lý kho)
     */
    public function exportImportTicketPdf(): void
    {
        $this->requireRoles(['ACCOUNTANT', 'MANAGER', 'OWNER', 'STAFF']);
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;
        if ($ticketId <= 0) die('Thiếu mã phiếu nhập kho.');

        $bundle = $this->model->getFullTicketBundle($ticketId);
        if (!$bundle || empty($bundle['ticket'])) die('Không tìm thấy phiếu nhập kho.');

        $tk = $bundle['ticket'];
        $po = $bundle['purchase_order'] ?? [];
        $details = $bundle['details'] ?? [];
        $isNotImportedYet = in_array($tk['status'] ?? '', ['Chờ nhập hàng', 'Chờ xử lý', 'Đang xử lý', 'Tạm ngừng'], true);

        $sumExp = 0;
        $sumAct = 0;
        $grandTotal = 0;
        if (ob_get_length()) ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= (strtoupper($tk['ticket_type'] ?? 'IMPORT') === 'EXPORT' ? 'Phiếu xuất kho ' : 'Phiếu nhập kho ') . htmlspecialchars($tk['ticket_code']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4; margin: 14mm; }
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 20px; background: #fff; font-size: 14px; line-height: 1.5; }
        .no-print { text-align: right; margin-bottom: 14px; }
        .btn-dl { padding: 7px 14px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        h2 { text-align: center; margin: 0 0 4px 0; text-transform: uppercase; font-size: 20px; }
        .sub { text-align: center; font-style: italic; color: #444; margin-bottom: 16px; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items-table th, .items-table td { border: 1px solid #222; padding: 6px 8px; }
        .items-table th { background: #f2f2f2; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-grid { width: 100%; margin-top: 36px; text-align: center; }
        .sign-grid td { width: 33.33%; vertical-align: top; padding: 8px; }
        .sign-space { height: 70px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button class="btn-dl" onclick="downloadImpPdf()">Tải lại PDF</button></div>
    <div id="imp-pdf-content">
        <?php $isExpPdf = strtoupper($tk['ticket_type'] ?? 'IMPORT') === 'EXPORT'; ?>
        <h2><?= $isExpPdf ? 'PHIẾU XUẤT KHO' : 'PHIẾU NHẬP KHO' ?></h2>
        <table class="info-grid" style="font-size: 13px; margin-top: 10px;">
            <tr>
                <td style="width: 28%; vertical-align: top;">
                    <div><strong><?= $isExpPdf ? 'Mã phiếu xuất:' : 'Mã phiếu nhập:' ?></strong> <?= htmlspecialchars($tk['ticket_code']) ?></div>
                    <?php if (!$isExpPdf): ?>
                        <div><strong>Mã đơn hàng:</strong> <?= htmlspecialchars($po['order_code'] ?? $tk['order_code'] ?? '-') ?></div>
                    <?php endif; ?>
                    <div><strong>Trạng thái:</strong> <?= htmlspecialchars($tk['status'] ?? '-') ?></div>
                </td>
                <td style="width: 40%; vertical-align: top;">
                    <?php if ($isExpPdf): ?>
                        <div><strong>Loại xuất kho:</strong> <?= htmlspecialchars($tk['export_type'] ?? '-') ?></div>
                        <div><strong>Địa chỉ người nhận:</strong> <?= htmlspecialchars($tk['receiver_address'] ?? '-') ?></div>
                        <?php if (!empty($tk['supplier_name'])): ?>
                            <div><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($tk['supplier_name']) ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div><strong>Đơn vị mua hàng:</strong> <?= htmlspecialchars($po['buyer_unit'] ?? $tk['buyer_unit'] ?? 'Cửa hàng Giày') ?></div>
                        <div><strong>Địa chỉ:</strong> <?= htmlspecialchars($po['buyer_address'] ?? $tk['buyer_address'] ?? '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM') ?></div>
                        <div><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($po['supplier_name'] ?? $tk['supplier_name'] ?? '-') ?></div>
                        <div><strong>Địa chỉ:</strong> <?= htmlspecialchars($po['supplier_address'] ?? $tk['supplier_address'] ?? '-') ?></div>
                    <?php endif; ?>
                </td>
                <td style="width: 32%; vertical-align: top;">
                    <div><strong><?= $isExpPdf ? 'Người tạo phiếu xuất:' : 'Người tạo phiếu nhập:' ?></strong> <?= htmlspecialchars($tk['accountant_name'] ?? $tk['manager_name'] ?? '-') ?></div>
                    <div><strong><?= $isExpPdf ? 'Người phụ trách xuất:' : 'Người phụ trách nhập:' ?></strong> <?= htmlspecialchars($tk['staff_name'] ?? '-') ?></div>
                    <div><strong>Ngày tạo:</strong> <?= !empty($tk['created_at']) ? date('d/m/Y', strtotime($tk['created_at'])) : '-' ?></div>
                    <div><strong><?= $isExpPdf ? 'Ngày xuất:' : 'Ngày nhập:' ?></strong> <?= !empty($tk['completed_at']) ? date('d/m/Y', strtotime($tk['completed_at'])) : '-' ?></div>
                </td>
            </tr>
        </table>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">STT</th>
                    <th style="width: 14%;">Mã SKU</th>
                    <th style="width: 10%;">Hãng</th>
                    <th>Tên sản phẩm</th>
                    <th style="width: 13%;">Biến thể</th>
                    <th style="width: 8%;">SL YC</th>
                    <th style="width: 8%;">SL TT</th>
                    <th style="width: 12%;">Đơn giá</th>
                    <th style="width: 14%;">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($details as $i => $it):
                    $exp = (int)($it['quantity'] ?? 0);
                    $act = (int)($it['processed_qty'] ?? 0);
                    $unit = (float)($it['import_price'] ?? 0);
                    $lineQty = $isNotImportedYet ? $exp : $act;
                    $sub = $lineQty * $unit;
                    $sumExp += $exp;
                    $sumAct += $act;
                    $grandTotal += $sub;
                ?>
                    <tr>
                        <td class="text-center"><?= $i + 1 ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                        <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                        <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                        <td class="text-center"><?= htmlspecialchars(($it['color'] ?? '') . ' - ' . ($it['size'] ?? '')) ?></td>
                        <td class="text-center"><?= $exp ?></td>
                        <td class="text-center"><strong><?= $isNotImportedYet ? '-' : $act ?></strong></td>
                        <td class="text-right"><?= number_format($unit, 0, ',', '.') ?> đ</td>
                        <td class="text-right"><strong><?= number_format($sub, 0, ',', '.') ?> đ</strong></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="5" class="text-right"><strong>TỔNG CỘNG:</strong></td>
                    <td class="text-center"><strong><?= $sumExp ?></strong></td>
                    <td class="text-center"><strong><?= $isNotImportedYet ? '-' : $sumAct ?></strong></td>
                    <td></td>
                    <td class="text-right"><strong><?= number_format($grandTotal, 0, ',', '.') ?> đ</strong></td>
                </tr>
            </tbody>
        </table>
        <table class="sign-grid">
            <tr>
                <td><strong>Người tạo phiếu</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($tk['accountant_name'] ?? $tk['manager_name'] ?? '') ?></strong></td>
                <td><strong>Người phụ trách</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($tk['staff_name'] ?? '') ?></strong></td>
                <td><strong>Quản lý kho</strong><br><em>(Ký, ghi rõ họ tên)</em><div class="sign-space"></div><strong><?= htmlspecialchars($tk['manager_name'] ?? '') ?></strong></td>
            </tr>
        </table>
    </div>
    <script>
        function downloadImpPdf() {
            const el = document.getElementById('imp-pdf-content');
            const filename = <?= json_encode(($isExpPdf ? 'Phiếu xuất kho ' : 'Phiếu nhập kho ') . $tk['ticket_code'] . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            if (typeof html2pdf !== 'undefined') {
                html2pdf().set({ margin: 10, filename: filename, image: { type: 'jpeg', quality: 0.98 }, html2canvas: { scale: 2, useCORS: true }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } }).from(el).save();
            } else {
                window.print();
            }
        }
        window.addEventListener('load', () => setTimeout(downloadImpPdf, 200));
    </script>
</body>
</html>
        <?php
        exit;
    }

    /**
     * AJAX: Trả về toàn bộ hồ sơ của 1 phiếu nhập (chi tiết, hóa đơn, phiếu chi, biên bản, phiếu bù, đối soát)
     */
    public function getFullBundleAjax(): void
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        $role = strtoupper($_SESSION['role'] ?? '');
        if (!in_array($role, ['OWNER', 'ACCOUNTANT', 'MANAGER'], true)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Không có quyền truy cập.']);
            exit;
        }

        $orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
        $requestId = isset($_GET['request_id']) ? (int)$_GET['request_id'] : 0;
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;

        if ($orderId > 0) {
            $bundle = $this->model->getFullPurchaseOrderBundle($orderId);
        } elseif ($requestId > 0) {
            if ($role === 'OWNER') {
                if ($this->model->markRequestInReview($requestId)) {
                    $this->triggerWorkflowPusher('owner_reviewing', ['request_id' => $requestId, 'status' => 'Đang xử lý']);
                }
            }
            $bundle = $this->model->getFullRequestBundle($requestId);
        } elseif ($ticketId > 0) {
            $bundle = $this->model->getFullTicketBundle($ticketId);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Thiếu mã phiếu hoặc đơn hàng.']);
            exit;
        }

        if (!$bundle) {
            echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy dữ liệu.']);
            exit;
        }

        echo json_encode(['status' => 'success', 'data' => $bundle]);
        exit;
    }

    /**
     * POST: OWNER phê duyệt + đính kèm hóa đơn nhà cung cấp
     */
    public function handleOwnerApprove(): void
    {
        $this->requireRoles(['OWNER']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $accountantId = !empty($_POST['accountant_id']) ? (int)$_POST['accountant_id'] : null;
        $note = trim($_POST['note'] ?? '');
        $docCode = trim($_POST['document_code'] ?? '');

        $uploaded = $this->handleDocumentUpload('invoice_file', 'HD');
        if (isset($uploaded['error'])) {
            $_SESSION['error'] = $uploaded['error'];
            header('Location: index.php?page=owner_imports');
            exit;
        }
        if ($uploaded) {
            $uploaded['document_code'] = $docCode !== '' ? $docCode : ('HD-' . date('YmdHis'));
            $uploaded['note'] = $note;
        }

        $reqType = strtoupper(trim($_POST['req_type'] ?? 'IMPORT'));
        if (!in_array($reqType, ['IMPORT', 'EXPORT'], true)) $reqType = 'IMPORT';

        $ok = $this->model->approveTicket($ticketId, (int)$_SESSION['user_id'], $uploaded, $note, $accountantId);
        if (!$ok) {
            UploadHelper::deleteOrphanFile($uploaded);
        }
        if ($ok) {
            $this->triggerWorkflowPusher('owner_approved', ['ticket_id' => $ticketId, 'status' => 'Đã duyệt', 'req_type' => $reqType]);
        }
        $_SESSION[$ok ? 'success' : 'error'] = $ok
            ? 'Đã phê duyệt phiếu đề nghị thành công!'
            : 'Không thể phê duyệt phiếu đề nghị. Vui lòng kiểm tra trạng thái phiếu.';
        header('Location: index.php?page=owner_imports&req_type=' . $reqType);
        exit;
    }

    /**
     * POST: OWNER không phê duyệt phiếu nhập
     */
    public function handleOwnerReject(): void
    {
        $this->requireRoles(['OWNER']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        $reqType = strtoupper(trim($_POST['req_type'] ?? 'IMPORT'));
        if (!in_array($reqType, ['IMPORT', 'EXPORT'], true)) $reqType = 'IMPORT';

        $ok = $this->model->rejectTicket($ticketId, (int)$_SESSION['user_id'], $reason);
        if ($ok) {
            $this->triggerWorkflowPusher('owner_rejected', ['ticket_id' => $ticketId, 'status' => 'Từ chối duyệt', 'req_type' => $reqType]);
        }
        $_SESSION[$ok ? 'success' : 'error'] = $ok
            ? 'Đã ghi nhận không duyệt phiếu đề nghị.'
            : 'Không thể cập nhật trạng thái phiếu đề nghị.';
        header('Location: index.php?page=owner_imports&req_type=' . $reqType);
        exit;
    }

    /**
     * POST: MANAGER cập nhật phiếu đề nghị nhập (chỉ khi trạng thái Chờ duyệt)
     */
    public function handleUpdateImportRequest(): void
    {
        $this->requireRoles(['MANAGER']);
        $requestId = (int)($_POST['request_id'] ?? 0);
        $approvedId = !empty($_POST['approved_id']) ? (int)$_POST['approved_id'] : null;
        $note = trim($_POST['note'] ?? '');
        $variantIds = $_POST['variant_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];

        $details = [];
        if (is_array($variantIds) && is_array($quantities)) {
            foreach ($variantIds as $idx => $vid) {
                $v = (int)$vid;
                $q = (int)($quantities[$idx] ?? 0);
                if ($v > 0 && $q > 0) {
                    $details[] = ['variant_id' => $v, 'quantity' => $q];
                }
            }
        }

        if ($requestId <= 0) {
            $_SESSION['error'] = 'Thiếu mã phiếu đề nghị cần cập nhật.';
            header('Location: index.php?page=ticket_create&type=IMPORT&view=request');
            exit;
        }

        $buyerUnit = isset($_POST['buyer_unit']) ? trim($_POST['buyer_unit']) : null;
        $buyerAddress = isset($_POST['buyer_address']) ? trim($_POST['buyer_address']) : null;
        $res = $this->model->updateImportRequest($requestId, $approvedId, $note, $details, $buyerUnit, $buyerAddress);
        if ($res['status'] === 'success') {
            $this->triggerWorkflowPusher('import_created', ['request_id' => $requestId]);
            $_SESSION['success'] = $res['message'];
        } else {
            $_SESSION['error'] = $res['message'];
        }
        header('Location: index.php?page=ticket_create&type=IMPORT&view=request');
        exit;
    }

    /**
     * POST: ACCOUNTANT tạo lệnh chi (chỉ nhập số tiền & thông tin chung -> trạng thái 'Chờ duyệt' gửi OWNER)
     */
    public function handleCreatePayment(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
        $supplierName = trim($_POST['supplier_name'] ?? '');
        $amount = (float)($_POST['amount'] ?? 0);
        $note = trim($_POST['note'] ?? '');

        if ($ticketId <= 0 || $amount <= 0) {
            $_SESSION['error'] = 'Vui lòng nhập số tiền chi hợp lệ (> 0)!';
            header('Location: index.php?page=accountant_payments');
            exit;
        }

        $ok = $this->model->createPaymentRecord($ticketId, (int)$_SESSION['user_id'], [
            'payment_date'     => $paymentDate,
            'payer_unit'       => trim($_POST['payer_unit'] ?? ''),
            'payer_address'    => trim($_POST['payer_address'] ?? ''),
            'supplier_name'    => $supplierName,
            'receiver_address' => trim($_POST['receiver_address'] ?? ''),
            'payment_type'     => trim($_POST['payment_type'] ?? 'Thanh toán cho nhà cung cấp'),
            'amount'           => $amount,
            'note'             => $note,
        ], null);

        if ($ok) {
            $this->triggerWorkflowPusher('payment_created', ['ticket_id' => $ticketId, 'status' => 'Chờ duyệt chi']);
        }
        $_SESSION[$ok ? 'success' : 'error'] = $ok
            ? 'Đã tạo lệnh chi (Chờ duyệt) và chuyển đến Chủ cửa hàng phê duyệt!'
            : 'Không thể tạo lệnh chi. Vui lòng kiểm tra trạng thái phiếu.';
        header('Location: index.php?page=accountant_payments');
        exit;
    }

    /**
     * POST: OWNER duyệt / không duyệt phiếu chi tiền
     */
    public function handleOwnerReviewPayment(): void
    {
        $this->requireRoles(['OWNER']);
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';
        $note = trim($_POST['note'] ?? '');

        if ($paymentId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            $_SESSION['error'] = 'Thông tin duyệt phiếu chi không hợp lệ.';
            header('Location: index.php?page=owner_imports&doc_type=payment');
            exit;
        }

        $approve = ($decision === 'approve');
        $ok = $this->model->reviewPaymentRecord($paymentId, (int)$_SESSION['user_id'], $approve, $note);
        if ($ok) {
            $this->triggerWorkflowPusher('payment_reviewed', ['payment_id' => $paymentId, 'status' => $approve ? 'Chờ cập nhật chứng từ' : 'Từ chối chi']);
        }
        $_SESSION[$ok ? 'success' : 'error'] = $ok
            ? ($approve ? 'Đã duyệt phiếu chi! Chuyển Kế toán cập nhật chứng từ chuyển khoản.' : 'Đã không duyệt phiếu chi.')
            : 'Không thể cập nhật trạng thái phiếu chi.';
        header('Location: index.php?page=owner_imports&doc_type=payment');
        exit;
    }

    /**
     * POST: ACCOUNTANT cập nhật Mã giao dịch ngân hàng & Chứng từ chuyển khoản sau khi OWNER duyệt phiếu chi
     */
    public function handleUpdatePaymentProof(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $bankRef = trim($_POST['bank_reference'] ?? '');

        if ($paymentId <= 0 || $bankRef === '') {
            $_SESSION['error'] = 'Vui lòng nhập mã giao dịch ngân hàng!';
            header('Location: index.php?page=accountant_payments');
            exit;
        }

        $uploaded = $this->handleDocumentUpload('payment_file', 'CK');
        if (!$uploaded || isset($uploaded['error'])) {
            $_SESSION['error'] = $uploaded['error'] ?? 'Vui lòng tải lên chứng từ chuyển khoản!';
            header('Location: index.php?page=accountant_payments');
            exit;
        }

        $ok = $this->model->updatePaymentProof($paymentId, (int)$_SESSION['user_id'], $bankRef, $uploaded);
        if (!$ok) {
            UploadHelper::deleteOrphanFile($uploaded);
        }
        if ($ok) {
            $this->triggerWorkflowPusher('payment_proof_updated', ['payment_id' => $paymentId, 'status' => 'Đã thanh toán']);
        }
        $_SESSION[$ok ? 'success' : 'error'] = $ok
            ? 'Đã cập nhật chứng từ chuyển khoản và chuyển phiếu nhập sang Chờ nhập hàng!'
            : 'Không thể cập nhật chứng từ chuyển khoản.';
        header('Location: index.php?page=accountant_payments');
        exit;
    }

    /**
     * POST: ACCOUNTANT xác nhận đối soát chứng từ (Khớp / Có sai lệch)
     */
    public function handleReconcile(): void
    {
        $this->requireRoles(['ACCOUNTANT']);
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $result = trim($_POST['result'] ?? '');
        $note = trim($_POST['note'] ?? '');

        $res = $this->model->submitReconciliation($ticketId, (int)$_SESSION['user_id'], $result, $note);
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=accountant_reconcile');
        exit;
    }

    /**
     * POST: MANAGER hoặc ACCOUNTANT tạo phiếu nhập bù từ phiếu gốc đang Có sai lệch
     */
    public function handleCreateSupplementary(): void
    {
        $this->requireRoles(['MANAGER', 'ACCOUNTANT']);
        $parentTicketId = (int)($_POST['parent_ticket_id'] ?? 0);
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        $returnPage = $_POST['return_page'] ?? (strtoupper($_SESSION['role']) === 'ACCOUNTANT' ? 'accountant_reconcile' : 'ticket_create&type=IMPORT');

        if ($parentTicketId <= 0 || $staffId <= 0) {
            $_SESSION['error'] = 'Vui lòng chọn nhân viên nhận hàng cho phiếu nhập bù!';
            header('Location: index.php?page=' . $returnPage);
            exit;
        }

        $res = $this->model->createSupplementaryTicket($parentTicketId, (int)$_SESSION['user_id'], $staffId, $note);
        $_SESSION[$res['status'] === 'success' ? 'success' : 'error'] = $res['message'];
        header('Location: index.php?page=' . $returnPage);
        exit;
    }

    /**
     * Xuất trang in / lưu PDF thông tin phiếu đề nghị nhập hàng (chuẩn A4, tiếng Việt đầy đủ)
     */
    public function exportRequestPdf(): void
    {
        $this->requireRoles(['OWNER', 'MANAGER', 'ACCOUNTANT']);
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;
        if ($ticketId <= 0) {
            die('Thiếu mã phiếu.');
        }

        $bundle = $this->model->getFullRequestBundle($ticketId);
        if (!$bundle) {
            die('Không tìm thấy phiếu đề nghị nhập.');
        }

        $tk = $bundle['ticket'];
        $details = $bundle['details'] ?? [];
        $totalQty = 0;
        foreach ($details as $it) {
            $totalQty += (int)$it['quantity'];
        }

        if (ob_get_length()) ob_clean();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Phiếu đề nghị nhập <?= htmlspecialchars($tk['ticket_code']) ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 20px; background: #fff; font-size: 14px; line-height: 1.5; }
        .no-print { margin-bottom: 16px; text-align: right; }
        .btn-print { padding: 8px 18px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        h2 { text-align: center; margin: 0 0 4px 0; text-transform: uppercase; font-size: 20px; }
        .sub-title { text-align: center; margin-bottom: 18px; font-style: italic; color: #444; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .info-grid td { padding: 4px 8px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items-table th, .items-table td { border: 1px solid #222; padding: 7px 8px; }
        .items-table th { background: #f2f2f2; text-align: center; font-weight: bold; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-grid { width: 100%; margin-top: 36px; text-align: center; }
        .sign-grid td { width: 50%; vertical-align: top; padding: 8px; }
        .sign-space { height: 70px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn-print" onclick="downloadRequestPdf()">Tải lại file PDF</button>
    </div>

    <div id="pdf-content">
    <h2>PHIẾU ĐỀ NGHỊ NHẬP HÀNG</h2>
    <div class="sub-title">Mã phiếu: <strong><?= htmlspecialchars($tk['ticket_code']) ?></strong> &nbsp;|&nbsp; Trạng thái: <strong><?= htmlspecialchars($tk['status']) ?></strong></div>

    <table class="info-grid">
        <tr>
            <td style="width: 55%;"><strong>Đơn vị mua hàng:</strong> <?= htmlspecialchars($tk['buyer_unit'] ?: 'Cửa hàng Giày') ?></td>
            <td style="width: 45%;"><strong>Người tạo đề nghị:</strong> <?= htmlspecialchars($tk['manager_name'] ?: '-') ?></td>
        </tr>
        <tr>
            <td><strong>Địa chỉ:</strong> <?= htmlspecialchars($tk['buyer_address'] ?: '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM') ?></td>
            <td><strong>Người duyệt:</strong> <?= htmlspecialchars($tk['approved_by_name'] ?: '-') ?></td>
        </tr>
        <tr>
            <td><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($tk['supplier_name'] ?: '-') ?></td>
            <td><strong>Ngày tạo:</strong> <?= !empty($tk['created_at']) ? date('d/m/Y', strtotime($tk['created_at'])) : '-' ?></td>
        </tr>
        <tr>
            <td><strong>Địa chỉ:</strong> <?= htmlspecialchars($tk['supplier_address'] ?: '-') ?></td>
            <td><strong>Ngày duyệt:</strong> <?= !empty($tk['approved_at']) ? date('d/m/Y', strtotime($tk['approved_at'])) : '-' ?></td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 6%;">STT</th>
                <th style="width: 16%;">Mã SKU</th>
                <th style="width: 14%;">Hãng</th>
                <th>Tên sản phẩm</th>
                <th style="width: 14%;">Màu sắc</th>
                <th style="width: 8%;">Size</th>
                <th style="width: 12%;">Số lượng</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($details)): ?>
                <tr><td colspan="7" class="text-center">Không có sản phẩm nào.</td></tr>
            <?php else: foreach ($details as $idx => $it): ?>
                <tr>
                    <td class="text-center"><?= $idx + 1 ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['sku'] ?: 'N/A') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['brand'] ?: '') ?></td>
                    <td><?= htmlspecialchars($it['product_name'] ?: '') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['color'] ?: '') ?></td>
                    <td class="text-center"><?= htmlspecialchars($it['size'] ?: '') ?></td>
                    <td class="text-center"><strong><?= (int)$it['quantity'] ?></strong></td>
                </tr>
            <?php endforeach; endif; ?>
            <tr>
                <td colspan="6" class="text-right"><strong>Tổng số lượng đề nghị:</strong></td>
                <td class="text-center"><strong><?= number_format($totalQty) ?> đôi</strong></td>
            </tr>
        </tbody>
    </table>

    <table class="sign-grid">
        <tr>
            <td>
                <strong>Người đề nghị</strong><br>
                <em>(Ký, ghi rõ họ tên)</em>
                <div class="sign-space"></div>
                <strong><?= htmlspecialchars($tk['manager_name'] ?: '') ?></strong>
            </td>
            <td>
                <strong>Chủ cửa hàng phê duyệt</strong><br>
                <em>(Ký, ghi rõ họ tên)</em>
                <div class="sign-space"></div>
                <strong><?= htmlspecialchars($tk['approved_by_name'] ?: '') ?></strong>
            </td>
        </tr>
    </table>
    </div>

    <script>
        function downloadRequestPdf() {
            const element = document.getElementById('pdf-content');
            const fileName = <?= json_encode('Phiếu đề nghị nhập ' . $tk['ticket_code'] . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
            if (typeof html2pdf !== 'undefined') {
                html2pdf().set({
                    margin: [10, 10, 10, 10],
                    filename: fileName,
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: { scale: 2, useCORS: true },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                }).from(element).save();
            } else {
                window.print();
            }
        }
        window.addEventListener('load', function() {
            setTimeout(downloadRequestPdf, 200);
        });
    </script>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Xuất Phiếu chi tiền ra file PDF hoặc Word (.doc) kèm 3 khung chữ ký: Kế toán, Chủ cửa hàng, Người nhận
     */
    public function exportPaymentVoucher(): void
    {
        $this->requireRoles(['ACCOUNTANT', 'OWNER']);
        $ticketId = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : 0;
        $format = strtolower($_GET['format'] ?? 'pdf'); // 'pdf' hoặc 'word'
        if ($ticketId <= 0) die('Thiếu mã phiếu.');

        $bundle = $this->model->getFullTicketBundle($ticketId);
        if (!$bundle || empty($bundle['payments'])) {
            die('Phiếu này chưa có phiếu chi tiền để xuất.');
        }

        $tk = $bundle['ticket'];
        $pay = $bundle['payments'][0]; // Phiếu chi mới nhất
        if (!in_array($pay['status'] ?? '', ['Chờ cập nhật chứng từ', 'Đã thanh toán'], true)) {
            die('Chỉ có thể xuất lệnh chi sau khi Chủ cửa hàng đã duyệt phiếu chi.');
        }
        $payerUnit = $pay['payer_unit'] ?: 'Cửa hàng Giày';
        $payerAddress = $pay['payer_address'] ?: '12 Nguyễn Văn Bảo, phường Hạnh Thông, TP.HCM';
        $receiverName = $pay['supplier_name'] ?: ($tk['supplier_name'] ?: '-');
        $receiverAddress = $pay['receiver_address'] ?: '-';
        $invoiceDocs = array_values(array_filter($bundle['documents'] ?? [], fn($d) => ($d['document_type'] ?? '') === 'HOA_DON_NHAP_HANG'));
        $origDocText = !empty($invoiceDocs) ? implode(', ', array_map(fn($d) => $d['file_name'], $invoiceDocs)) : 'Hóa đơn kèm theo phiếu ' . $tk['ticket_code'];

        $fileBaseName = 'Phieu_chi_' . $pay['payment_code'];
        if (ob_get_length()) ob_clean();

        if ($format === 'word') {
            header('Content-Type: application/msword; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $fileBaseName . '.doc"');
        } else {
            header('Content-Type: text/html; charset=utf-8');
        }
        ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Phiếu chi <?= htmlspecialchars($pay['payment_code']) ?></title>
    <?php if ($format !== 'word'): ?>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <?php endif; ?>
    <style>
        body { font-family: "Times New Roman", Times, serif; color: #111; margin: 0; padding: 24px; background: #fff; font-size: 14px; line-height: 1.6; }
        .no-print { text-align: right; margin-bottom: 14px; }
        .btn-dl { padding: 7px 14px; background: #111; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .header-top { width: 100%; margin-bottom: 14px; }
        .header-top td { vertical-align: top; }
        h2 { text-align: center; margin: 8px 0 4px 0; text-transform: uppercase; font-size: 21px; }
        .sub { text-align: center; font-style: italic; margin-bottom: 18px; }
        .field-row { margin-bottom: 8px; }
        .sign-table { width: 100%; margin-top: 40px; text-align: center; border-collapse: collapse; }
        .sign-table td { width: 33.33%; vertical-align: top; padding: 8px; }
        .sign-space { height: 75px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
    <?php if ($format !== 'word'): ?>
        <div class="no-print">
            <button class="btn-dl" onclick="downloadPaymentPdf()">Tải lại PDF</button>
        </div>
    <?php endif; ?>

    <div id="payment-voucher-content">
        <table class="header-top">
            <tr>
                <td style="width: 65%;">
                    <strong>Đơn vị: <?= htmlspecialchars($payerUnit) ?></strong><br>
                    <span>Địa chỉ: <?= htmlspecialchars($payerAddress) ?></span>
                </td>
                <td style="width: 35%; text-align: right;">
                    <strong>Số phiếu: <?= htmlspecialchars($pay['payment_code']) ?></strong><br>
                    <span>Phiếu nhập: <?= htmlspecialchars($tk['ticket_code']) ?></span>
                </td>
            </tr>
        </table>

        <h2>PHIẾU CHI TIỀN</h2>
        <div class="sub">Ngày <?= date('d', strtotime($pay['payment_date'])) ?> tháng <?= date('m', strtotime($pay['payment_date'])) ?> năm <?= date('Y', strtotime($pay['payment_date'])) ?></div>

        <div class="field-row"><strong>Họ và tên người nhận tiền (Nhà cung cấp):</strong> <?= htmlspecialchars($receiverName) ?></div>
        <div class="field-row"><strong>Địa chỉ người nhận:</strong> <?= htmlspecialchars($receiverAddress) ?></div>
        <div class="field-row"><strong>Lý do chi:</strong> <?= htmlspecialchars($pay['payment_type'] ?: 'Thanh toán cho nhà cung cấp') ?><?= !empty($pay['note']) ? ' — ' . htmlspecialchars($pay['note']) : '' ?></div>
        <div class="field-row"><strong>Số tiền chi:</strong> <strong><?= number_format((float)$pay['amount'], 0, ',', '.') ?> VNĐ</strong></div>
        <div class="field-row"><strong>Mã giao dịch ngân hàng (Số tham chiếu):</strong> <?= htmlspecialchars($pay['bank_reference'] ?: '-') ?></div>
        <div class="field-row"><strong>Kèm theo chứng từ gốc:</strong> <?= htmlspecialchars($origDocText) ?></div>

        <table class="sign-table">
            <tr>
                <td>
                    <strong>Kế toán lập phiếu</strong><br>
                    <em>(Ký, ghi rõ họ tên)</em>
                    <div class="sign-space"></div>
                    <strong><?= htmlspecialchars($pay['created_by_name'] ?: '') ?></strong>
                </td>
                <td>
                    <strong>Chủ cửa hàng</strong><br>
                    <em>(Ký, ghi rõ họ tên)</em>
                    <div class="sign-space"></div>
                    <strong><?= htmlspecialchars($tk['approved_by_name'] ?: '') ?></strong>
                </td>
                <td>
                    <strong>Người nhận tiền</strong><br>
                    <em>(Ký, ghi rõ họ tên)</em>
                    <div class="sign-space"></div>
                    <strong><?= htmlspecialchars($receiverName) ?></strong>
                </td>
            </tr>
        </table>
    </div>

    <?php if ($format !== 'word'): ?>
        <script>
            function downloadPaymentPdf() {
                const el = document.getElementById('payment-voucher-content');
                const fn = <?= json_encode('Phiếu chi ' . $pay['payment_code'] . '.pdf', JSON_UNESCAPED_UNICODE) ?>;
                if (typeof html2pdf !== 'undefined') {
                    html2pdf().set({
                        margin: [12, 12, 12, 12],
                        filename: fn,
                        image: { type: 'jpeg', quality: 0.98 },
                        html2canvas: { scale: 2, useCORS: true },
                        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                    }).from(el).save();
                } else {
                    window.print();
                }
            }
            window.addEventListener('load', () => setTimeout(downloadPaymentPdf, 200));
        </script>
    <?php endif; ?>
</body>
</html>
        <?php
        exit;
    }
}
