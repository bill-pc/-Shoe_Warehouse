<?php
$page = $page ?? 'dashboard';
$currentRole = isset($_SESSION['role']) ? strtoupper($_SESSION['role']) : '';
$__accHasPendingPo = false;
$__accHasPendingImp = false;
$__accHasPendingExp = false;
$__accHasPendingRec = false;
$__accHasPendingRecExp = false;
$__ownerHasPendingImpReq = false;
$__ownerHasPendingExpReq = false;
if ($currentRole === 'OWNER' && function_exists('getConnection')) {
    $__c = @getConnection();
    if ($__c) {
        $__ro1 = @pg_query($__c, "SELECT COUNT(*) AS c FROM requests WHERE request_type = 'IMPORT' AND is_deleted = false AND status = 'Chờ duyệt'");
        $__ownerHasPendingImpReq = $__ro1 && ((int)pg_fetch_result($__ro1, 0, 'c') > 0);
        $__ro2 = @pg_query($__c, "SELECT COUNT(*) AS c FROM requests WHERE request_type = 'EXPORT' AND is_deleted = false AND status = 'Chờ duyệt'");
        $__ownerHasPendingExpReq = $__ro2 && ((int)pg_fetch_result($__ro2, 0, 'c') > 0);
    }
}
if ($currentRole === 'ACCOUNTANT' && function_exists('getConnection')) {
    $__c = @getConnection();
    if ($__c) {
        $__r = @pg_query($__c, "SELECT COUNT(*) AS c FROM requests ir LEFT JOIN purchase_orders po ON po.request_id = ir.request_id WHERE ir.request_type = 'IMPORT' AND ir.is_deleted = false AND ir.status = 'Đã duyệt' AND po.order_id IS NULL");
        $__accHasPendingPo = $__r && ((int)pg_fetch_result($__r, 0, 'c') > 0);
        $__r2 = @pg_query($__c, "SELECT COUNT(*) AS c FROM purchase_orders po LEFT JOIN tickets t ON t.order_id = po.order_id AND t.is_deleted = false WHERE t.ticket_id IS NULL AND po.status <> 'Đã tạo phiếu nhập'");
        $__accHasPendingImp = $__r2 && ((int)pg_fetch_result($__r2, 0, 'c') > 0);
        $__r2e = @pg_query($__c, "SELECT COUNT(*) AS c FROM requests ir LEFT JOIN tickets t ON t.request_id = ir.request_id AND t.ticket_type = 'EXPORT' AND t.is_deleted = false WHERE ir.request_type = 'EXPORT' AND ir.is_deleted = false AND ir.status = 'Đã duyệt' AND t.ticket_id IS NULL");
        $__accHasPendingExp = $__r2e && ((int)pg_fetch_result($__r2e, 0, 'c') > 0);
        $__r3 = @pg_query($__c, "SELECT COUNT(*) AS c FROM tickets WHERE ticket_type = 'IMPORT' AND is_deleted = false AND status = 'Chờ lập biên bản'");
        $__accHasPendingRec = $__r3 && ((int)pg_fetch_result($__r3, 0, 'c') > 0);
        $__r3e = @pg_query($__c, "SELECT COUNT(*) AS c FROM tickets WHERE ticket_type = 'EXPORT' AND is_deleted = false AND status = 'Chờ lập biên bản'");
        $__accHasPendingRecExp = $__r3e && ((int)pg_fetch_result($__r3e, 0, 'c') > 0);
    }
}
?>

<style>
    /* Toàn hệ thống: giữ nút dropdown cha luôn 1 hàng, không rớt mũi tên khi hover */
    .sidebar .menu ul li a[data-bs-toggle="collapse"] {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        flex-wrap: nowrap !important;
        gap: 6px;
    }
    .sidebar .menu ul li a[data-bs-toggle="collapse"] > span {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .sidebar .menu ul li a[data-bs-toggle="collapse"]:hover {
        padding-left: 15px !important;
    }
    /* Chức năng con đang chọn trên toàn sidebar: chỉ đổi chữ sang màu vàng, không khung sáng */
    .sidebar .menu ul li a.ticket-link.ticket-active {
        background-color: transparent !important;
        color: #ffc107 !important;
        font-weight: 700 !important;
        border: 1px solid transparent !important;
        box-shadow: none !important;
    }
</style>
<aside class="sidebar">
    <div class="logo">
        SMART<br>WAREHOUSE
    </div>

    <div class="menu">
        <p class="menu-title">MENU CHÍNH</p>

        <ul>
            <li class="<?= $page === 'dashboard' ? 'active' : '' ?>">
                <a href="index.php?page=dashboard">Tổng quan</a>
            </li>

            <?php if ($currentRole === 'MANAGER'): ?>
                <li class="<?= $page === 'owner_suppliers' ? 'active' : '' ?>">
                    <a href="index.php?page=owner_suppliers">Quản lý nhà cung cấp</a>
                </li>
            <?php endif; ?>

            <?php if (in_array($currentRole, ['MANAGER', 'STAFF', 'OWNER'], true)): ?>
                <li class="<?= in_array($page, ['categories', 'products'], true) ? 'active' : '' ?>">
                    <a href="index.php?page=categories">
                        <?= ($currentRole === 'MANAGER') ? 'Quản lý danh mục' : (($currentRole === 'OWNER') ? 'Danh mục & Sản phẩm' : 'Quản lý sản phẩm') ?>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'MANAGER'): ?>
                <li class="<?= $page === 'owner_prices' ? 'active' : '' ?>">
                    <a href="index.php?page=owner_prices">Quản lý giá sản phẩm</a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'ADMIN'): ?>
                <li class="<?= $page === 'employees' ? 'active' : '' ?>">
                    <a href="index.php?page=employees">Quản lí Nhân viên</a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'OWNER'): ?>
                <?php
                $ownerReqType = strtoupper($_GET['req_type'] ?? 'IMPORT');
                $isOwnerApproveActive = ($page === 'owner_imports');
                ?>
                <li class="nav-item <?= $isOwnerApproveActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#ownerApproveMenu" aria-expanded="false">
                        <span>Duyệt đề nghị <span id="nav-badge-owner-imports" class="badge rounded-pill bg-danger ms-1 d-none">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isOwnerApproveActive ? 'show' : '' ?>" id="ownerApproveMenu">
                        <li class="mb-2">
                            <a href="index.php?page=owner_imports&req_type=IMPORT" class="ticket-link <?= ($isOwnerApproveActive && $ownerReqType !== 'EXPORT') ? 'ticket-active' : '' ?>">
                                + Duyệt đề nghị nhập <span id="nav-badge-owner-imp-req" class="badge rounded-pill bg-danger ms-1 <?= $__ownerHasPendingImpReq ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=owner_imports&req_type=EXPORT" class="ticket-link <?= ($isOwnerApproveActive && $ownerReqType === 'EXPORT') ? 'ticket-active' : '' ?>">
                                + Duyệt đề nghị xuất <span id="nav-badge-owner-exp-req" class="badge rounded-pill bg-danger ms-1 <?= $__ownerHasPendingExpReq ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php $isOwnerTicketListActive = ($page === 'ticket_create'); ?>
                <li class="nav-item <?= $isOwnerTicketListActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#ownerTicketMenu" aria-expanded="false">
                        <span>Danh sách phiếu</span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isOwnerTicketListActive ? 'show' : '' ?>" id="ownerTicketMenu">
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=IMPORT&view=warehouse" class="ticket-link <?= ($isOwnerTicketListActive && ($_GET['type'] ?? '') === 'IMPORT') ? 'ticket-active' : '' ?>">
                                + Phiếu nhập kho
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=EXPORT" class="ticket-link <?= ($isOwnerTicketListActive && ($_GET['type'] ?? '') === 'EXPORT') ? 'ticket-active' : '' ?>">
                                + Phiếu xuất kho
                            </a>
                        </li>
                    </ul>
                </li>
                <?php $isOwnerDocActive = in_array($page, ['accountant_requests', 'purchase_orders', 'warehouse_records', 'purchase_invoices', 'owner_reconciliations']); ?>
                <li class="nav-item <?= $isOwnerDocActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#ownerDocMenu" aria-expanded="false">
                        <span>Danh sách chứng từ <span id="nav-badge-owner-docs" class="badge rounded-pill bg-danger ms-1 d-none">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isOwnerDocActive ? 'show' : '' ?>" id="ownerDocMenu">
                        <li class="mb-2">
                            <a href="index.php?page=accountant_requests" class="ticket-link <?= $page === 'accountant_requests' ? 'ticket-active' : '' ?>">
                                + Phiếu đề nghị
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=purchase_orders" class="ticket-link <?= $page === 'purchase_orders' ? 'ticket-active' : '' ?>">
                                + Đơn mua hàng <span id="nav-badge-acc-po" class="badge rounded-pill bg-danger ms-1 <?= $__accHasPendingPo ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=warehouse_records&record_type=IMPORT" class="ticket-link <?= $page === 'warehouse_records' ? 'ticket-active' : '' ?>">
                                + Biên bản kho <span id="nav-badge-acc-rec" class="badge rounded-pill bg-danger ms-1 <?= ($__accHasPendingRec || $__accHasPendingRecExp) ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=purchase_invoices" class="ticket-link <?= $page === 'purchase_invoices' ? 'ticket-active' : '' ?>">
                                + Hóa đơn mua hàng
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="<?= $page === 'report' ? 'active' : '' ?>">
                    <a href="index.php?page=report">Xem thống kê</a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'ACCOUNTANT'): ?>
                <li class="nav-item <?= $page === 'ticket_create' ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#accTicketMenu" aria-expanded="false">
                        <span>Quản lí phiếu kho <span id="nav-badge-acc-tickets" class="badge rounded-pill bg-danger ms-1 <?= $__accHasPendingImp ? '' : 'd-none' ?>">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $page === 'ticket_create' ? 'show' : '' ?>" id="accTicketMenu">
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=IMPORT&view=warehouse" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'IMPORT') ? 'ticket-active' : '' ?>">
                                + Phiếu nhập kho <span id="nav-badge-acc-imp" class="badge rounded-pill bg-danger ms-1 <?= $__accHasPendingImp ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=EXPORT&view=warehouse" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'EXPORT') ? 'ticket-active' : '' ?>">
                                + Phiếu xuất kho <span id="nav-badge-acc-exp" class="badge rounded-pill bg-danger ms-1 <?= $__accHasPendingExp ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item <?= in_array($page, ['accountant_requests', 'purchase_orders', 'warehouse_records', 'purchase_invoices']) ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#accDocMenu" aria-expanded="false">
                        <span>Quản lý chứng từ <span id="nav-badge-acc-docs" class="badge rounded-pill bg-danger ms-1 <?= ($__accHasPendingPo || $__accHasPendingRec) ? '' : 'd-none' ?>">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= in_array($page, ['accountant_requests', 'purchase_orders', 'warehouse_records', 'purchase_invoices']) ? 'show' : '' ?>" id="accDocMenu">
                        <li class="mb-2">
                            <a href="index.php?page=accountant_requests" class="ticket-link <?= $page === 'accountant_requests' ? 'ticket-active' : '' ?>">
                                + Phiếu đề nghị
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=purchase_orders" class="ticket-link <?= $page === 'purchase_orders' ? 'ticket-active' : '' ?>">
                                + Đơn mua hàng <span id="nav-badge-acc-po" class="badge rounded-pill bg-danger ms-1 <?= $__accHasPendingPo ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=warehouse_records&record_type=IMPORT" class="ticket-link <?= $page === 'warehouse_records' ? 'ticket-active' : '' ?>">
                                + Biên bản kho <span id="nav-badge-acc-rec" class="badge rounded-pill bg-danger ms-1 <?= ($__accHasPendingRec || $__accHasPendingRecExp) ? '' : 'd-none' ?>">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=purchase_invoices" class="ticket-link <?= $page === 'purchase_invoices' ? 'ticket-active' : '' ?>">
                                + Hóa đơn mua hàng
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="<?= $page === 'report' ? 'active' : '' ?>">
                    <a href="index.php?page=report">Xem thống kê</a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'MANAGER'): ?>
                <!-- 3. QUẢN LÝ PHIẾU ĐỀ NGHỊ -->
                <?php $isReqMenuActive = ($page === 'ticket_create' && ($_GET['view'] ?? 'request') === 'request'); ?>
                <li class="nav-item <?= $isReqMenuActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#ticketMenu" aria-expanded="false">
                        <span>Quản lý phiếu đề nghị <span id="nav-badge-mgr-req" class="badge rounded-pill bg-danger ms-1 d-none">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isReqMenuActive ? 'show' : '' ?>" id="ticketMenu">
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=IMPORT&view=request" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'IMPORT' && ($_GET['view'] ?? 'request') === 'request') ? 'ticket-active' : '' ?>">
                                + Phiếu đề nghị nhập <span id="nav-badge-mgr-req-imp" class="badge rounded-pill bg-danger ms-1 d-none">!</span>
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=EXPORT&view=request" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'EXPORT' && ($_GET['view'] ?? 'request') === 'request') ? 'ticket-active' : '' ?>">
                                + Phiếu đề nghị xuất <span id="nav-badge-mgr-req-exp" class="badge rounded-pill bg-danger ms-1 d-none">!</span>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- 4. DANH SÁCH PHIẾU -->
                <?php $isListMenuActive = ($page === 'purchase_orders' || ($page === 'ticket_create' && ($_GET['view'] ?? '') === 'warehouse')); ?>
                <li class="nav-item <?= $isListMenuActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#mgrTicketListMenu" aria-expanded="false">
                        <span>Danh sách phiếu <span id="nav-badge-mgr-list" class="badge rounded-pill bg-danger ms-1 d-none">!</span></span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isListMenuActive ? 'show' : '' ?>" id="mgrTicketListMenu">
                        <li class="mb-2">
                            <a href="index.php?page=purchase_orders" class="ticket-link <?= $page === 'purchase_orders' ? 'ticket-active' : '' ?>">
                                + Danh sách đơn hàng
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=IMPORT&view=warehouse" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'IMPORT' && ($_GET['view'] ?? '') === 'warehouse') ? 'ticket-active' : '' ?>">
                                + Danh sách phiếu nhập
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=ticket_create&type=EXPORT&view=warehouse" class="ticket-link <?= ($page === 'ticket_create' && ($_GET['type'] ?? '') === 'EXPORT' && ($_GET['view'] ?? '') === 'warehouse') ? 'ticket-active' : '' ?>">
                                + Danh sách phiếu xuất
                            </a>
                        </li>
                    </ul>
                </li>

                <li class="<?= $page === 'report' ? 'active' : '' ?>">
                    <a href="index.php?page=report">Xem thống kê</a>
                </li>
                <li class="<?= $page === 'history' ? 'active' : '' ?>">
                    <a href="index.php?page=history">Lịch sử xuất nhập</a>
                </li>
            <?php endif; ?>

            <?php if (in_array($currentRole, ['MANAGER', 'STAFF', 'OWNER'], true)): ?>
                <li class="<?= $page === 'warehouse_map' ? 'active' : '' ?>">
                    <a href="index.php?page=warehouse_map">
                        <?= ($currentRole === 'MANAGER') ? 'Quản lý kệ' : 'Xem vị trí kệ hàng' ?>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($currentRole === 'STAFF'): ?>
                <?php $isStaffRecActive = ($page === 'warehouse_records'); ?>
                <li class="nav-item <?= $isStaffRecActive ? 'active' : '' ?>">
                    <a href="#" class="d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#staffRecMenu" aria-expanded="false">
                        <span>Danh sách biên bản</span>
                        <i class="fas fa-caret-down"></i>
                    </a>
                    <ul class="collapse list-unstyled ms-3 mt-2 <?= $isStaffRecActive ? 'show' : '' ?>" id="staffRecMenu">
                        <li class="mb-2">
                            <a href="index.php?page=warehouse_records&record_type=IMPORT" class="ticket-link <?= ($isStaffRecActive && strtoupper($_GET['record_type'] ?? 'IMPORT') === 'IMPORT') ? 'ticket-active' : '' ?>">
                                + Biên bản nhập
                            </a>
                        </li>
                        <li class="mb-2">
                            <a href="index.php?page=warehouse_records&record_type=EXPORT" class="ticket-link <?= ($isStaffRecActive && strtoupper($_GET['record_type'] ?? '') === 'EXPORT') ? 'ticket-active' : '' ?>">
                                + Biên bản xuất
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="<?= $page === 'staff_ticket_history' ? 'active' : '' ?>">
                    <a href="index.php?page=staff_ticket_history">
                        Lịch sử công việc
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </div>

    <form method="POST" action="index.php" class="mt-3" id="logout-form">
        <button type="submit" name="logout" class="logout w-100">Đăng xuất</button>
    </form>
</aside>

<?php if (in_array($currentRole, ['MANAGER', 'STAFF'], true)): ?>
    <!-- Giao diện AI Chatbot -->
    <div id="ai-chat-container" class="ai-chat-minimized">
        <div class="ai-chat-header d-flex justify-content-between align-items-center px-3 py-2 bg-dark text-white">
            <div class="d-flex align-items-center">
                <div class="bg-success rounded-circle me-2 animate-pulse" style="width: 8px; height: 8px;"></div>
                <span class="fw-bold" style="font-size: 13px; letter-spacing: 0.5px;">SMART AI ASSISTANT</span>
            </div>
            <button id="ai-chat-minimize" class="btn btn-sm text-white p-0 border-0">
                <i class="fas fa-minus"></i>
            </button>
        </div>

        <div id="ai-chat-body" class="p-3 bg-white">
            <div class="bot-msg shadow-sm">Chào bạn Tôi là trợ lý AI. Bạn cần hỏi gì về hàng hóa hay tồn kho không?</div>
        </div>

        <div class="ai-chat-footer p-2 bg-light border-top">
            <div class="input-group">
                <input type="text" id="ai-chat-input" class="form-control form-control-sm border-0 bg-transparent" placeholder="Hỏi về kho (VD: Nike size 40 còn mấy đôi?)..." autocomplete="off">
                <button id="ai-chat-send" class="btn btn-link text-primary p-0 px-2">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Load script riêng của AI Chatbot -->
<script src="assets/js/sidebar.js"></script>

<!-- PUSHER REAL-TIME: BẬT DẤU ! ĐỎ CHI TIẾT TRÊN SIDEBAR & TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI (KHÔNG CẦN F5) -->
<?php
$__pusherCfg = file_exists(__DIR__ . '/../../../config/pusherconfig.php') ? require __DIR__ . '/../../../config/pusherconfig.php' : [];
$__curPage = $page ?? 'dashboard';
$__curUserId = (int)($_SESSION['user_id'] ?? 0);
?>
<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<script>
(function() {
    const key = <?= json_encode($__pusherCfg['key'] ?? '') ?>;
    const cluster = <?= json_encode($__pusherCfg['cluster'] ?? 'ap1') ?>;
    const curPage = <?= json_encode($__curPage) ?>;
    const curUserId = <?= json_encode($__curUserId) ?>;
    if (!key || typeof Pusher === 'undefined') return;

    const syncDropdownBadges = () => {
        document.querySelectorAll('.sidebar li.nav-item').forEach(li => {
            const collapseEl = li.querySelector('ul.collapse');
            const parentLink = li.querySelector(':scope > a[data-bs-toggle="collapse"]');
            if (!collapseEl || !parentLink) return;
            const parentBadge = parentLink.querySelector('.badge');
            const childBadges = Array.from(collapseEl.querySelectorAll('.badge'));
            if (!parentBadge || childBadges.length === 0) return;

            const hasAnyChildAlert = childBadges.some(b => b.dataset.hasAlert === '1' || !b.classList.contains('d-none'));
            const isOpen = collapseEl.classList.contains('show');

            if (isOpen) {
                parentBadge.classList.add('d-none');
                childBadges.forEach(b => {
                    if (b.dataset.hasAlert === '1') b.classList.remove('d-none');
                });
            } else {
                childBadges.forEach(b => b.classList.add('d-none'));
                if (hasAnyChildAlert || parentBadge.dataset.hasAlert === '1') {
                    parentBadge.classList.remove('d-none');
                }
            }
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.sidebar ul.collapse .badge:not(.d-none)').forEach(b => {
            b.dataset.hasAlert = '1';
        });
        document.querySelectorAll('.sidebar ul.collapse').forEach(col => {
            col.addEventListener('shown.bs.collapse', syncDropdownBadges);
            col.addEventListener('hidden.bs.collapse', syncDropdownBadges);
        });
        syncDropdownBadges();
    });

    const showBadge = (id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.dataset.hasAlert = '1';
        el.classList.remove('d-none');
        syncDropdownBadges();
    };
    const isUserBusy = () => {
        if (document.querySelector('.modal.show')) return true;
        const active = document.activeElement;
        if (active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) return true;
        return false;
    };
    document.addEventListener('submit', function() { window.__formSubmitting = true; }, true);

    const softReloadIfOn = (pages) => {
        if (window.__formSubmitting) return;
        if (document.querySelector('.alert-success, .alert-danger')) return;
        if (pages.includes(curPage) && !isUserBusy()) {
            setTimeout(() => {
                if (!window.__formSubmitting && !document.querySelector('.alert-success, .alert-danger')) {
                    window.location.reload();
                }
            }, 400);
        }
    };

    try {
        window.__warehousePusher = window.__warehousePusher || new Pusher(key, { cluster: cluster, forceTLS: true });
        const ch = window.__warehousePusher.channel('warehouse-channel') || window.__warehousePusher.subscribe('warehouse-channel');

        ch.bind('workflow-updated', function(data) {
            const act = data && data.action ? data.action : '';
            if (act === 'import_created') {
                if (data && data.req_type === 'EXPORT') {
                    showBadge('nav-badge-owner-exp-req');
                } else {
                    showBadge('nav-badge-owner-imp-req');
                }
                softReloadIfOn(['accountant_requests']);
            } else if (act === 'owner_reviewing') {
                if (data && data.request_id) {
                    const row = document.getElementById('row-ticket-' + data.request_id);
                    if (row) {
                        const statusCell = row.querySelector('.ticket-status-cell');
                        if (statusCell) {
                            statusCell.innerHTML = '<span class="badge bg-info text-dark">Đang xử lý</span>';
                        }
                        const editBtn = row.querySelector('button[onclick*="openEditRequestModal"]');
                        if (editBtn) editBtn.remove();
                        const delForm = row.querySelector('.form-delete-ticket');
                        if (delForm) delForm.remove();
                        const actionCell = row.lastElementChild;
                        if (actionCell && !actionCell.querySelector('.lock-span')) {
                            actionCell.insertAdjacentHTML('beforeend', ' <span class="text-muted small ms-1 lock-span"><i class="fas fa-lock"></i> Khóa sửa</span>');
                        }
                    }
                }
                softReloadIfOn(['ticket_create', 'accountant_requests']);
            } else if (act === 'owner_approved' || act === 'owner_rejected' || act === 'import_approved' || act === 'import_rejected') {
                showBadge('nav-badge-acc-docs');
                if (data && data.req_type === 'EXPORT') {
                    showBadge('nav-badge-mgr-req-exp');
                     showBadge('nav-badge-acc-exp');
                } else {
                    showBadge('nav-badge-mgr-req-imp');
                    showBadge('nav-badge-acc-po');
                }
                softReloadIfOn(['ticket_create', 'purchase_orders', 'accountant_requests']);
            } else if (act === 'po_created') {
                showBadge('nav-badge-acc-tickets');
                showBadge('nav-badge-acc-imp');
                showBadge('nav-badge-mgr-list');
                softReloadIfOn(['purchase_orders', 'ticket_create']);
            } else if (act === 'import_ticket_created') {
                showBadge('nav-badge-mgr-list');
                softReloadIfOn(['ticket_create', 'purchase_orders', 'staff_ticket_history']);
            } else if (act === 'import_confirmed') {
                showBadge('nav-badge-acc-rec');
                showBadge('tab-badge-rec-import');
                showBadge('nav-badge-mgr-list');
                softReloadIfOn(['warehouse_records', 'ticket_create', 'staff_ticket_history']);
            } else if (act === 'export_confirmed') {
                showBadge('nav-badge-acc-rec');
                showBadge('tab-badge-rec-export');
                showBadge('nav-badge-mgr-list');
                softReloadIfOn(['warehouse_records', 'ticket_create', 'staff_ticket_history']);
            } else if (act === 'import_unlocked') {
                if (typeof window.loadMyImportTickets === 'function') {
                    window.loadMyImportTickets();
                }
                if (typeof window.updateNotificationBadges === 'function') {
                    window.updateNotificationBadges();
                }
                softReloadIfOn(['ticket_create', 'warehouse_records', 'staff_ticket_history']);
            } else if (act === 'record_created') {
                showBadge('nav-badge-owner-docs');
                if (typeof window.updateNotificationBadges === 'function') {
                    window.updateNotificationBadges();
                }
                if (typeof window.loadMyImports === 'function') {
                    window.loadMyImports();
                }
                if (typeof window.loadMyImportTickets === 'function') {
                    window.loadMyImportTickets();
                }
                if (typeof window.loadMyExportTickets === 'function') {
                    window.loadMyExportTickets();
                }
                softReloadIfOn(['dashboard', 'products', 'warehouse_map', 'report', 'purchase_orders', 'warehouse_records', 'purchase_invoices', 'ticket_create', 'staff_ticket_history']);
            }
        });

        ch.bind('ticket-status-changed', function(data) {
            showBadge('nav-badge-mgr-list');
            showBadge('nav-badge-acc-tickets');
            if (data && data.ticket_id && data.status) {
                const row = document.getElementById('row-ticket-' + data.ticket_id);
                if (row) {
                    const statusCell = row.querySelector('.ticket-status-cell');
                    if (statusCell) {
                        let cls = 'bg-secondary';
                        let label = data.status;
                        if (data.status === 'Đang xử lý' || data.status === 'Chờ nhập hàng') cls = 'bg-info text-dark';
                        else if (data.status === 'Chờ xử lý' || data.status === 'Chờ duyệt') cls = 'bg-warning text-dark';
                        else if (data.status === 'Tạm ngừng' || data.status === 'Có sai lệch') cls = 'bg-danger text-white';
                        else if (data.status === 'Chờ lập biên bản') { cls = 'bg-primary text-white'; label = 'Đã nhập — Chờ lập biên bản'; }
                        else if (data.status === 'Đã hoàn thành') cls = 'bg-success text-white';
                        statusCell.innerHTML = '<span class="badge ' + cls + '">' + label + '</span>';
                    }
                    if (data.status === 'Đang xử lý') {
                        const btnEdit = row.querySelector('.btn-change-staff');
                        if (btnEdit) btnEdit.remove();
                        const delForm = row.querySelector('.form-delete-ticket');
                        if (delForm) delForm.remove();
                    }
                }
            }
            softReloadIfOn(['ticket_create', 'staff_ticket_history']);
        });

        if (curUserId > 0) {
            ch.bind('refresh-badge-' + curUserId, function() {
                if (typeof window.updateNotificationBadges === 'function') {
                    window.updateNotificationBadges();
                }
            });
        }
    } catch (e) {}
})();
</script>