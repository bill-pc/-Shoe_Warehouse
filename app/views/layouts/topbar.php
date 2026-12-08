<?php require_once __DIR__ . '/../../helpers/ImageHelper.php'; ?>
<!-- Dòng này cực kỳ quan trọng để JS lấy được ID nhân viên -->
<div id="user-context" data-user-id="<?= $_SESSION['user_id'] ?? 0 ?>" class="d-none"></div>
<link rel="stylesheet" href="assets/css/topbar.css">
<link rel="stylesheet" href="assets/css/responsive.css">
<style>
    /* Đồng bộ giao diện kính mờ tối (Glassmorphism) cho toàn bộ popup hệ thống */
    .modal .modal-content {
        background: rgba(20, 22, 26, 0.82) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.45);
    }
    .modal .modal-header,
    .modal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
        color: #ffffff !important;
    }
    .modal .modal-footer {
        justify-content: flex-end !important;
        gap: 0.5rem;
    }
    .modal .modal-header .modal-title {
        color: #ffffff !important;
    }
    .modal .modal-header .btn-close {
        filter: invert(1) grayscale(100%) brightness(200%);
    }
    .modal .modal-body {
        color: #f8f9fa !important;
    }
    .modal .modal-body label,
    .modal .modal-body td {
        color: #f8f9fa !important;
    }
    .modal .modal-body .text-dark:not(.badge):not(.btn),
    .modal .modal-body .text-muted:not(.badge):not(.btn) {
        color: rgba(255, 255, 255, 0.8) !important;
    }
    .modal .modal-body .bg-light:not(.badge),
    .modal .modal-body .bg-white:not(.badge):not(.btn):not(img),
    .modal .modal-body .card,
    .modal .modal-body .card-header,
    .modal .modal-body .card-body {
        background: rgba(255, 255, 255, 0.08) !important;
        border-color: rgba(255, 255, 255, 0.18) !important;
        color: #f8f9fa !important;
    }
    .modal .modal-body .table {
        color: #ffffff !important;
        --bs-table-bg: transparent;
        --bs-table-color: #ffffff;
        --bs-table-hover-color: #ffffff;
        --bs-table-hover-bg: rgba(255, 255, 255, 0.08);
        --bs-table-border-color: rgba(255, 255, 255, 0.18);
    }
    .modal .modal-body thead th {
        background: rgba(0, 0, 0, 0.45) !important;
        color: #ffffff !important;
    }
    .modal .modal-body .badge.bg-light {
        background: rgba(255, 255, 255, 0.16) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.3) !important;
    }
    .modal .modal-body .badge.text-dark {
        color: #212529 !important;
    }
    .modal .modal-body .form-control,
    .modal .modal-body .form-select,
    .modal .modal-body .input-group-text {
        background-color: rgba(0, 0, 0, 0.38) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.28) !important;
    }
    .modal .modal-body .form-select option {
        background-color: #1b1e23;
        color: #ffffff;
    }
    .modal .modal-body .form-control::placeholder {
        color: rgba(255, 255, 255, 0.6) !important;
    }
    .modal .modal-body textarea.form-control {
        min-height: 62px;
    }
    .modal .modal-body .list-group-item {
        background: rgba(255, 255, 255, 0.06) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }

    /* Đồng bộ toàn bộ nút trong hệ thống theo kiểu btn btn-outline-dark btn-sm */
    .btn:not(.btn-close) {
        padding: 0.25rem 0.5rem !important;
        font-size: 0.875rem !important;
        border-radius: 0.25rem !important;
        color: #212529 !important;
        background-color: transparent !important;
        border: 1px solid #212529 !important;
        transition: color 0.15s ease-in-out, background-color 0.15s ease-in-out, border-color 0.15s ease-in-out;
    }
    .btn:not(.btn-close):hover,
    .btn:not(.btn-close):focus,
    .btn:not(.btn-close):active,
    .btn:not(.btn-close).active {
        color: #ffffff !important;
        background-color: #212529 !important;
        border-color: #212529 !important;
    }
    .btn:not(.btn-close):disabled,
    .btn:not(.btn-close).disabled {
        opacity: 0.55;
        pointer-events: none;
    }
    /* Giữ độ tương phản rõ ràng cho nút bên trong popup nền kính mờ tối */
    .modal .btn:not(.btn-close) {
        color: #ffffff !important;
        background-color: transparent !important;
        border: 1px solid rgba(255, 255, 255, 0.7) !important;
    }
    .modal .btn:not(.btn-close):hover,
    .modal .btn:not(.btn-close):focus,
    .modal .btn:not(.btn-close):active {
        color: #212529 !important;
        background-color: #ffffff !important;
        border-color: #ffffff !important;
    }
    /* Đồng bộ các tab bên trong popup (nhập kho / xuất kho / toàn hệ thống) theo kiểu outline-sm */
    .modal .nav-tabs,
    .modal .nav-pills {
        border-bottom-color: rgba(255, 255, 255, 0.18) !important;
        gap: 0.35rem;
    }
    .modal .nav-tabs .nav-link,
    .modal .nav-pills .nav-link {
        padding: 0.25rem 0.6rem !important;
        font-size: 0.875rem !important;
        border-radius: 0.25rem !important;
        color: #ffffff !important;
        background-color: transparent !important;
        border: 1px solid rgba(255, 255, 255, 0.7) !important;
        transition: color 0.15s ease-in-out, background-color 0.15s ease-in-out, border-color 0.15s ease-in-out;
    }
    .modal .nav-tabs .nav-link:hover,
    .modal .nav-tabs .nav-link.active,
    .modal .nav-pills .nav-link:hover,
    .modal .nav-pills .nav-link.active {
        color: #212529 !important;
        background-color: #ffffff !important;
        border-color: #ffffff !important;
    }
</style>

<?php
$cModel = new CategoryModel();
// Lấy tất cả các hãng đang kinh doanh (status = true)
$allCategories = $cModel->getAll();
?>

<script>
    // Chuyển mảng PHP sang JSON để JavaScript sử dụng
    const categoriesList = <?= json_encode($allCategories) ?>;
    window.QR_BASE_URL = "<?= (require __DIR__ . '/../../../config/QRconfig.php')['BASE_URL'] ?>";
    const QR_BASE_URL = window.QR_BASE_URL;
    <?php $__pCfg = require __DIR__ . '/../../../config/pusherconfig.php'; ?>
    const PUSHER_CONFIG = <?= json_encode(['key' => $__pCfg['key'] ?? '', 'cluster' => $__pCfg['cluster'] ?? 'ap1']) ?>;
    const STOCK_CONFIG = <?= json_encode(require __DIR__ . '/../../../config/stockconfig.php') ?>;
    window.resolveProductImg = function (val, fallback) {
        const v = String(val || '').trim();
        if (!v) return fallback || 'assets/img_product/default_shoe.png';
        if (/^https?:\/\//i.test(v)) return v;
        return 'assets/img_product/' + v;
    };
    window.toggleMobileSidebar = function (forceState) {
        const sb = document.querySelector('aside.sidebar');
        const bd = document.getElementById('mobileSidebarBackdrop');
        if (!sb) return;
        const willOpen = (typeof forceState === 'boolean') ? forceState : !sb.classList.contains('mobile-open');
        sb.classList.toggle('mobile-open', willOpen);
        if (bd) bd.classList.toggle('show', willOpen);
        document.body.style.overflow = willOpen ? 'hidden' : '';
    };
</script>


<div id="mobileSidebarBackdrop" class="mobile-sidebar-backdrop" onclick="toggleMobileSidebar(false)"></div>

<?php
$__mbRole = strtoupper($_SESSION['role'] ?? '');
$__mbPage = $_GET['page'] ?? 'dashboard';
?>
<nav class="mobile-bottom-nav" aria-label="Điều hướng nhanh trên điện thoại">
    <a href="index.php?page=dashboard" class="<?= $__mbPage === 'dashboard' ? 'active' : '' ?>">
        <i class="fas fa-th-large"></i>
        <span>Tổng quan</span>
    </a>
    <?php if (in_array($__mbRole, ['MANAGER', 'STAFF', 'OWNER'], true)): ?>
        <a href="index.php?page=categories" class="<?= in_array($__mbPage, ['categories', 'products'], true) ? 'active' : '' ?>">
            <i class="fas fa-boxes"></i>
            <span>Sản phẩm</span>
        </a>
        <a href="index.php?page=warehouse_map" class="<?= $__mbPage === 'warehouse_map' ? 'active' : '' ?>">
            <i class="fas fa-map-marked-alt"></i>
            <span>Kệ hàng</span>
        </a>
    <?php elseif ($__mbRole === 'ACCOUNTANT'): ?>
        <a href="index.php?page=warehouse_records&record_type=IMPORT" class="<?= $__mbPage === 'warehouse_records' ? 'active' : '' ?>">
            <i class="fas fa-file-signature"></i>
            <span>Biên bản</span>
        </a>
        <a href="index.php?page=purchase_orders" class="<?= $__mbPage === 'purchase_orders' ? 'active' : '' ?>">
            <i class="fas fa-file-invoice"></i>
            <span>Đơn mua</span>
        </a>
    <?php elseif ($__mbRole === 'ADMIN'): ?>
        <a href="index.php?page=employees" class="<?= $__mbPage === 'employees' ? 'active' : '' ?>">
            <i class="fas fa-users"></i>
            <span>Nhân viên</span>
        </a>
    <?php endif; ?>
    <?php if ($__mbRole === 'STAFF'): ?>
        <a href="index.php?page=staff_ticket_history" class="<?= $__mbPage === 'staff_ticket_history' ? 'active' : '' ?>">
            <i class="fas fa-history"></i>
            <span>Công việc</span>
        </a>
    <?php elseif (in_array($__mbRole, ['MANAGER', 'OWNER', 'ACCOUNTANT'], true)): ?>
        <a href="index.php?page=report" class="<?= $__mbPage === 'report' ? 'active' : '' ?>">
            <i class="fas fa-chart-bar"></i>
            <span>Báo cáo</span>
        </a>
    <?php endif; ?>
    <button type="button" onclick="toggleMobileSidebar()">
        <i class="fas fa-bars"></i>
        <span>Menu</span>
    </button>
</nav>

<div class="topbar mb-4 d-flex justify-content-between align-items-center p-3 rounded shadow-sm ">

    <button type="button" id="mobileSidebarToggle" class="mobile-sidebar-toggle me-2" onclick="toggleMobileSidebar()" aria-label="Mở menu">
        <i class="fas fa-bars"></i>
    </button>

    <div class="search-box flex-grow-1 me-4 position-relative">
        <input type="text" id="mainSearch" class="form-control " placeholder="Tìm tên giày, size, mã SKU, màu sắc..." style="max-width: 400px;" autocomplete="off">

        <div id="searchResults" class="list-group position-absolute w-100 shadow mt-1 d-none"
            style="z-index: 1050; max-width: 400px; max-height: 400px; overflow-y: auto; border-radius: 4px;">
        </div>
    </div>

    <div class="user-info d-flex align-items-center">
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'STAFF'): ?>
            <button class="btn me-3 fw-bold position-relative" data-bs-toggle="modal" data-bs-target="#addProductModal" style="border-radius: 7px; border: 1px solid #000000;">
                Nhập Kho (AI)
                <!-- Badge Nhập -->
                <span id="badge-import" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
            </button>

            <button class="btn me-3 fw-bold position-relative" data-bs-toggle="modal" data-bs-target="#exportAIModal" style="border-radius: 7px; border: 1px solid #000000;">
                Xuất Kho
                <!-- Badge Xuất -->
                <span id="badge-export" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
            </button>
        <?php endif; ?>

        <div class="dropdown">
            <div class="d-flex align-items-center  px-3 py-2  rounded cursor-pointer dropdown-toggle"
                id="userMenu" data-bs-toggle="dropdown" aria-expanded="false" style="cursor: pointer;">
                <span class="fw-bold "><?= $_SESSION['full_name'] ?? 'Người dùng hệ thống' ?></span>
            </div>

            <ul class="dropdown-menu dropdown-menu-end shadow-sm boder mt-1" aria-labelledby="userMenu" style="border-radius: 4px;">
                <li>
                    <a class="dropdown-item py-2 " href="#" data-bs-toggle="modal" data-bs-target="#profileModal">
                        Thông tin tài khoản
                    </a>
                </li>
                <li>
                    <a class="dropdown-item py-2 " href="#" data-bs-toggle="modal" data-bs-target="#updateProfileModal">
                        Cập nhật bảo mật
                    </a>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- modal nhập kho -->
<div class="modal fade" id="addProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow rounded-1">
            <div class="modal-header border-bottom flex-column align-items-start">
                <div class="d-flex w-100 justify-content-between align-items-center mb-2">
                    <h5 class="modal-title fw-bold text-white text-uppercase">QUY TRÌNH NHẬP KHO</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>

            <div class="modal-body p-0">
                <div class="row g-0 d-flex" style="min-height: 550px;">

                    <div class="col-md-5 p-4 border-end-glass" style="background: rgba(0,0,0,0.2); max-height: 650px; overflow-y: auto;">

                        <div id="import_step_1">
                            <h6 class="fw-bold text-white pb-2 mb-3 border-bottom-glass">
                                <i class="fas fa-clipboard-list me-2"></i>PHIẾU NHẬP ĐANG CHỜ
                            </h6>
                            <div id="import_ticket_list" class="list-group gap-2"></div>
                        </div>

                        <div id="import_step_2" class="d-none">
                            <div class="d-flex justify-content-between align-items-center mb-3 border-bottom-glass pb-2">
                                <h6 class="fw-bold text-info mb-0" id="import_current_ticket_code">MÃ PHIẾU: ...</h6>
                                <button class="btn btn-sm btn-outline-light py-0" onclick="backToImportTickets()">
                                    <i class="fas fa-arrow-left me-1"></i>Đổi phiếu
                                </button>
                            </div>
                            <p class="text-white-50 small mb-2">Hệ thống sẽ highlight dòng tương ứng khi AI nhận diện thành công:</p>
                            <div id="import_ticket_items" class="d-flex flex-column gap-2 mb-3"></div>

                            <button id="btn_complete_import" class="btn btn-success fw-bold w-100 py-2 d-none" onclick="completeImportTicket()">
                                XÁC NHẬN HOÀN TẤT PHIẾU NÀY
                            </button>
                        </div>
                    </div>

                    <div class="col-md-7 p-4 d-flex flex-column position-relative">
                        <!-- NAV TABS: NHẬP AI VS NHẬP THỦ CÔNG -->
                        <ul class="nav nav-pills mb-3 border-bottom-glass pb-2 d-none" id="import_tabs_header">
                            <li class="nav-item">
                                <button class="btn btn-sm btn-outline-info active fw-bold me-2 px-3" id="tab_import_ai_btn" type="button" onclick="switchImportTab('ai')">
                                    <i class="fas fa-robot me-1"></i>NHẬP KHO AI
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="btn btn-sm btn-outline-light fw-bold px-3" id="tab_import_manual_btn" type="button" onclick="switchImportTab('manual')">
                                    <i class="fas fa-keyboard me-1"></i>NHẬP KHO THỦ CÔNG
                                </button>
                            </li>
                        </ul>

                        <!-- TAB CONTENT 1: NHẬP AI -->
                        <div id="tab_import_ai_pane" class="d-flex flex-column flex-grow-1">
                            <div id="import_ai_upload_zone" class="mb-3 d-none">
                                <h6 class="fw-bold text-white pb-2 mb-2 border-bottom-glass">1. TẢI ẢNH ĐẠI DIỆN THÙNG HÀNG</h6>
                                <div class="d-flex gap-2">
                                    <input type="file" id="ai_import_files" class="d-none" multiple accept="image/*" onchange="previewImportImages(this)">
                                    <button type="button" class="btn btn-outline-info fw-bold btn-sm" onclick="document.getElementById('ai_import_files').click()">
                                        <i class="fas fa-upload me-1"></i>CHỌN ẢNH (CTRL ĐỂ CHỌN NHIỀU)
                                    </button>
                                    <button type="button" id="btn-scan-import" class="btn btn-info text-dark fw-bold btn-sm d-none" onclick="executeImportScan()">
                                        <i class="fas fa-magic me-1"></i>QUÉT AI
                                    </button>
                                </div>
                                <div id="import_pre_scan_preview" class="d-flex flex-wrap gap-2 mt-2"></div>
                                <div id="import_post_scan_area" class="d-flex flex-wrap gap-2 mt-2"></div>
                            </div>

                            <div id="import_form_zone" class="d-none flex-grow-1 flex-column p-3 rounded bg-dark border border-secondary">
                                <h6 class="fw-bold text-warning pb-2 mb-3 border-bottom border-secondary text-uppercase">2. KẾT QUẢ SO KHỚP & NHẬP LIỆU</h6>
                                <form id="form_temp_import" onsubmit="saveTempImport(event)">
                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="small text-white-50 fw-bold">HÃNG (AI NHẬN DIỆN)</label>
                                            <input type="text" id="import_brand" class="form-control form-control-sm bg-black text-white" readonly>
                                        </div>
                                        <div class="col-6">
                                            <label class="small text-white-50 fw-bold">MẪU GIÀY (AI NHẬN DIỆN)</label>
                                            <input type="text" id="import_name" class="form-control form-control-sm bg-black text-white fw-bold" readonly>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="small text-info fw-bold">CHỌN MÀU (THEO PHIẾU)</label>
                                            <select id="import_color" class="form-select form-select-sm fw-bold border-info" onchange="updateImportSizeDropdown()" required></select>
                                        </div>
                                        <div class="col-6">
                                            <label class="small text-info fw-bold">CHỌN SIZE (THEO PHIẾU)</label>
                                            <select id="import_size" class="form-select form-select-sm fw-bold border-info" onchange="autoFillImportQty()" required disabled>
                                                <option value="">-- Chọn màu trước --</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="p-2 bg-black rounded mb-3 border border-secondary">
                                        <div class="row align-items-center">
                                            <div class="col-4">
                                                <label class="small text-white-50 fw-bold mb-1">SỐ LƯỢNG YÊU CẦU</label>
                                                <input type="number" id="import_expected_qty" class="form-control form-control-sm bg-dark text-warning fw-bold text-center" readonly>
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-white fw-bold mb-1">THỰC TẾ ĐẾM ĐƯỢC</label>
                                                <input type="number" id="import_actual_qty" name="actual_qty" class="form-control form-control-sm text-center fw-bold" required min="0" oninput="checkImportDiscrepancy()">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-white-50 fw-bold mb-1">TÌNH TRẠNG LÔ HÀNG</label>
                                                <div id="import_status_badge" class="badge bg-secondary w-100 p-2">CHƯA NHẬP DỮ LIỆU</div>
                                                <input type="hidden" id="import_discrepancy_type" name="discrepancy_type" value="MATCH">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="small text-white-50 fw-bold">GHI CHÚ (NẾU CÓ SAI LỆCH)</label>
                                        <textarea name="note" id="import_note" class="form-control form-control-sm bg-dark text-white" rows="2" placeholder="Ví dụ: Rách hộp, thiếu hàng do NSX..."></textarea>
                                    </div>

                                    <input type="hidden" id="import_variant_id" name="variant_id">
                                    <input type="hidden" id="import_detail_id" name="detail_id">
                                    <input type="hidden" id="import_temp_image" name="scanned_image">

                                    <button type="submit" id="btn_save_temp" class="btn btn-info text-dark fw-bold w-100 py-2">LƯU BIẾN THỂ NÀY</button>
                                </form>
                            </div>
                        </div>

                        <!-- TAB CONTENT 2: NHẬP THỦ CÔNG -->
                        <div id="tab_import_manual_pane" class="d-none flex-column flex-grow-1">
                            <div class="p-3 rounded bg-dark border border-secondary flex-grow-1 d-flex flex-column">
                                <h6 class="fw-bold text-info pb-2 mb-3 border-bottom border-secondary text-uppercase">
                                    <i class="fas fa-edit me-1"></i>NHẬP LIỆU THỦ CÔNG THEO PHIẾU
                                </h6>
                                <form id="form_temp_import_manual" onsubmit="saveTempImportManual(event)">
                                    <div class="row g-2 mb-2">
                                        <div class="col-6 position-relative">
                                            <label class="small text-white-50 fw-bold">HÃNG (CHỌN HOẶC GÕ TÌM)</label>
                                            <input type="text" id="manual_brand_input" class="form-control form-control-sm bg-black text-white fw-bold" placeholder="Gõ tên hãng..." autocomplete="off">
                                            <div id="manual_brand_suggestions" class="list-group position-absolute w-100 shadow mt-1 d-none" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>
                                        </div>
                                        <div class="col-6 position-relative">
                                            <label class="small text-white-50 fw-bold">MẪU GIÀY (CHỌN HOẶC GÕ TÌM)</label>
                                            <input type="text" id="manual_name_input" class="form-control form-control-sm bg-black text-white fw-bold" placeholder="Gõ mẫu giày..." autocomplete="off">
                                            <div id="manual_name_suggestions" class="list-group position-absolute w-100 shadow mt-1 d-none" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="small text-info fw-bold">CHỌN MÀU</label>
                                            <select id="manual_import_color" class="form-select form-select-sm fw-bold border-info" onchange="onManualColorChange()" required disabled>
                                                <option value="">-- Chọn mẫu trước --</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="small text-info fw-bold">CHỌN SIZE</label>
                                            <select id="manual_import_size" class="form-select form-select-sm fw-bold border-info" onchange="onManualSizeChange()" required disabled>
                                                <option value="">-- Chọn màu trước --</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="p-2 bg-black rounded mb-3 border border-secondary">
                                        <div class="row align-items-center">
                                            <div class="col-4">
                                                <label class="small text-white-50 fw-bold mb-1">SỐ LƯỢNG YÊU CẦU</label>
                                                <input type="number" id="manual_import_expected_qty" class="form-control form-control-sm bg-dark text-warning fw-bold text-center" readonly>
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-white fw-bold mb-1">THỰC TẾ ĐẾM ĐƯỢC</label>
                                                <input type="number" id="manual_import_actual_qty" name="actual_qty" class="form-control form-control-sm text-center fw-bold" required min="0" oninput="checkManualImportDiscrepancy()">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-white-50 fw-bold mb-1">TÌNH TRẠNG LÔ HÀNG</label>
                                                <div id="manual_import_status_badge" class="badge bg-secondary w-100 p-2">CHƯA CHỌN SẢN PHẨM</div>
                                                <input type="hidden" id="manual_import_discrepancy_type" name="discrepancy_type" value="MATCH">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="small text-white-50 fw-bold">GHI CHÚ (NẾU CÓ SAI LỆCH)</label>
                                        <textarea name="note" id="manual_import_note" class="form-control form-control-sm bg-dark text-white" rows="2" placeholder="Ví dụ: Rách hộp, thiếu hàng do NSX..."></textarea>
                                    </div>

                                    <input type="hidden" id="manual_import_variant_id" name="variant_id">
                                    <input type="hidden" id="manual_import_detail_id" name="detail_id">
                                    <input type="hidden" id="manual_import_temp_image" name="scanned_image" value="">

                                    <div id="manual_putaway_locations_container" class="mb-3"></div>

                                    <button type="submit" id="btn_manual_save_temp" class="btn btn-info text-dark fw-bold w-100 py-2" disabled>LƯU BIẾN THỂ NÀY</button>
                                </form>
                            </div>
                        </div>

                        <div id="import_right_default" class="text-center text-white-50 m-auto">
                            <i class="fas fa-boxes fa-3x mb-3 opacity-25"></i>
                            <p>Chọn phiếu nhập để bắt đầu quy trình</p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- modal xuất kho -->
<div class="modal fade" id="exportAIModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow rounded-1">
            <div class="modal-header border-bottom flex-column align-items-start">
                <div class="d-flex w-100 justify-content-between align-items-center mb-2">
                    <h5 class="modal-title fw-bold text-white text-uppercase">XUẤT KHO THEO PHIẾU CHỈ ĐỊNH</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="row g-0 d-flex" style="min-height: 550px;">

                    <!-- CỘT TRÁI: ĐIỀU HƯỚNG (DANH SÁCH PHIẾU -> DANH SÁCH GIÀY) -->
                    <div class="col-md-5 p-4 border-end-glass" style="background: rgba(0,0,0,0.2); max-height: 650px; overflow-y: auto;">

                        <!-- Màn hình 1: Danh sách phiếu -->
                        <div id="export_step_1">
                            <h6 class="fw-bold text-white pb-2 mb-3 border-bottom-glass">
                                <i class="fas fa-clipboard-list me-2"></i>PHIẾU CHỜ XỬ LÝ
                            </h6>
                            <div id="export_ticket_list" class="list-group gap-2">
                                <!-- Trống -->
                            </div>
                        </div>

                        <!-- Màn hình 2: Danh sách giày trong phiếu -->
                        <div id="export_step_2" class="d-none">
                            <div class="d-flex justify-content-between align-items-center mb-3 border-bottom-glass pb-2">
                                <h6 class="fw-bold text-info mb-0" id="export_current_ticket_code">MÃ PHIẾU: ...</h6>
                                <button class="btn btn-sm btn-outline-light py-0" onclick="backToExportTickets()">
                                    <i class="fas fa-arrow-left me-1"></i>Đổi phiếu
                                </button>
                            </div>
                            <p class="text-white-50 small mb-2">Vui lòng nhấn vào biến thể để xem vị trí và xuất kho:</p>
                            <div id="export_ticket_items" class="d-flex flex-column gap-2 mb-3">
                                <!-- Trống -->
                            </div>
                            <button id="btn_complete_export" class="btn btn-success fw-bold w-100 py-2 d-none" onclick="completeExportTicket()">
                                XÁC NHẬN HOÀN TẤT PHIẾU NÀY
                            </button>
                        </div>
                    </div>

                    <!-- CỘT PHẢI: FORM XUẤT KHO AUTO-FILL -->
                    <div class="col-md-7 p-4 d-flex flex-column border-start border-secondary border-opacity-25 position-relative">
                        <h6 class="fw-bold text-white pb-2 mb-3 text-uppercase border-bottom-glass">Biểu mẫu chi tiết</h6>

                        <div id="export_right_default" class="text-center text-white-50 m-auto">
                            <i class="fas fa-file-invoice fa-3x mb-3 opacity-25"></i>
                            <p>Chọn sản phẩm để điền dữ liệu tự động</p>
                        </div>

                        <div id="export_right_action" class="d-none flex-grow-1 flex-column">
                            <div class="row g-3">
                                <div class="col-md-4 text-center">
                                    <label class="small text-white-50 fw-bold d-block mb-2 text-start">ẢNH MINH HỌA</label>
                                    <img id="autofill_image" src="" class="img-fluid rounded border border-secondary p-1 bg-white" style="max-height: 120px;">
                                </div>
                                <div class="col-md-8">
                                    <div class="mb-2">
                                        <label class="small text-white-50 fw-bold">MÃ PHIẾU</label>
                                        <input type="text" id="autofill_ticket_code" class="form-control form-control-sm bg-dark text-info fw-bold" readonly>
                                    </div>
                                    <div class="mb-2">
                                        <label class="small text-white-50 fw-bold">MÃ SẢN PHẨM (SKU)</label>
                                        <input type="text" id="autofill_sku" class="form-control form-control-sm bg-dark text-warning fw-bold" readonly>
                                    </div>
                                    <div class="mb-2">
                                        <label class="small text-white-50 fw-bold">HÃNG SẢN XUẤT</label>
                                        <input type="text" id="autofill_brand" class="form-control form-control-sm bg-dark text-white" readonly>
                                    </div>
                                    <div class="mb-2">
                                        <label class="small text-white-50 fw-bold">TÊN SẢN PHẨM</label>
                                        <input type="text" id="autofill_name" class="form-control form-control-sm bg-dark text-white fw-bold" readonly>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="small text-white-50 fw-bold">MÀU SẮC</label>
                                    <input type="text" id="autofill_color" class="form-control form-control-sm bg-dark text-white" readonly>
                                </div>
                                <div class="col-md-6">
                                    <label class="small text-white-50 fw-bold">KÍCH THƯỚC (SIZE)</label>
                                    <input type="text" id="autofill_size" class="form-control form-control-sm bg-dark text-white text-center" readonly>
                                </div>
                            </div>

                            <div id="other_variants_area" class="mt-3 p-2 rounded bg-black bg-opacity-25 border border-secondary d-none">
                                <label class="small text-info fw-bold mb-1"><i class="fas fa-layer-group me-1"></i>SẢN PHẨM CÙNG MẪU TRONG PHIẾU:</label>
                                <div id="other_variants_list" class="small text-white-50"></div>
                            </div>

                            <div class="mt-3 p-3 rounded bg-dark border border-warning shadow-sm">
                                <h6 class="fw-bold text-warning mb-2 small"><i class="fas fa-map-marker-alt me-1"></i>VỊ TRÍ LẤY HÀNG:</h6>
                                <div id="pick_locations_container" class="d-flex flex-wrap gap-2"></div>
                            </div>

                            <div class="mt-auto pt-3 border-top border-secondary">
                                <label class="fw-bold small text-white-50 mb-1">XÁC NHẬN SỐ LƯỢNG LẤY:</label>
                                <div class="input-group">
                                    <input type="number" id="pick_qty_input" class="form-control form-control-lg bg-dark text-white text-center fw-bold border-info" value="1" min="1">
                                    <span class="input-group-text bg-info text-dark fw-bold" id="pick_qty_max">/ 0</span>
                                </div>
                                <input type="hidden" id="pick_detail_id">
                                <input type="hidden" id="pick_variant_id">

                                <button class="btn btn-glass-confirm w-100 fw-bold py-2 mt-3" onclick="confirmPickItem()">XÁC NHẬN LẤY HÀNG</button>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>


<div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header ">
                <h5 class="modal-title fw-bold" id="profileModalLabel">Thông Tin Tài Khoản</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <?php
                $uModel = new UserModel();
                $uData = $uModel->getUserById($_SESSION['user_id']);
                ?>
                <div class="table-responsive  rounded">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <tbody>
                            <tr>
                                <th style="width: 35%;" class="ps-3">Mã nhân viên (ID)</th>
                                <td class="fw-bold"><?= $uData['user_id'] ?></td>
                            </tr>

                            <tr>
                                <th class="ps-3">Họ và tên</th>
                                <td><?= $uData['full_name'] ?></td>
                            </tr>
                            <tr>
                                <th class="ps-3">Quyền hạn</th>
                                <td><span class="badge bg-dark"><?php
                                    $roleLabels = [
                                        'ADMIN' => 'QUẢN TRỊ VIÊN',
                                        'OWNER' => 'CHỦ CỬA HÀNG',
                                        'ACCOUNTANT' => 'KẾ TOÁN',
                                        'MANAGER' => 'QUẢN LÝ KHO',
                                        'STAFF' => 'NHÂN VIÊN KHO',
                                    ];
                                    echo $roleLabels[strtoupper($uData['role'] ?? '')] ?? htmlspecialchars($uData['role'] ?? '');
                                ?></span></td>
                            </tr>
                            <tr>
                                <th class="ps-3">Số điện thoại liên hệ</th>
                                <td><?= !empty($uData['phone_number']) ? $uData['phone_number'] : '<span class="text-muted">Chưa cập nhật</span>' ?></td>
                            </tr>
                            <tr>
                                <th class="ps-3">Địa chỉ thường trú</th>
                                <td class="small"><?= !empty($uData['address']) ? $uData['address'] : '<span class="text-muted">Chưa cập nhật</span>' ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer  ">
                <button type="button" class="btn btn-outline-secondary fw-bold rounded-1 px-4" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="updateProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow">
            <form id="formUpdateProfile" action="index.php?page=<?= $_GET['page'] ?? 'dashboard' ?>" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Cập Nhật Thông Tin Bảo Mật</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">

                    <div id="profile-msg-container"></div>

                    <div class="row">
                        <div class="col-md-5">
                            <h6 class="mb-3 fw-bold text-dark pb-2">Thông tin lưu trữ hiện tại</h6>
                            <div class="t p-3 rounded">
                                <table class="table">
                                    <tbody>
                                        <tr>
                                            <td class="text-secondary fw-bold">SĐT:</td>
                                            <td class="text-end"><?= !empty($uData['phone_number']) ? htmlspecialchars($uData['phone_number']) : '<span class="text-muted fw-normal">Trống</span>' ?></td>
                                        </tr>
                                        <tr>
                                            <td class="text-secondary fw-bold">Địa chỉ:</td>
                                            <td class="text-end"><?= !empty($uData['address']) ? htmlspecialchars($uData['address']) : '<span class="text-muted fw-normal">Trống</span>' ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-7 ps-4">
                            <h6 class="fw-bold mb-3 text-dark pb-2">Biểu mẫu thay đổi dữ liệu</h6>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary">Họ và tên mới</label>
                                <input type="text" name="full_name" class="form-control rounded-1" value="<?= htmlspecialchars($uData['full_name']) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary">Số điện thoại mới</label>
                                <input type="text" name="phone_number" class="form-control rounded-1">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary">Địa chỉ mới</label>
                                <textarea name="address" class="form-control rounded-1" rows="2"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary">Mật khẩu mới (Bỏ trống nếu không đổi)</label>
                                <input type="password" name="new_password" class="form-control rounded-1">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold text-danger mb-2">XÁC THỰC QUYỀN TRUY CẬP</label>
                                <input type="password" name="old_password" class="form-control rounded-1" required placeholder="Nhập mật khẩu hiện tại để lưu">
                                <small class="text-muted mt-1 d-block">Đây là bước bắt buộc để đảm bảo an toàn dữ liệu kho.</small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary fw-bold rounded-1 px-4" data-bs-dismiss="modal">Hủy bỏ</button>
                    <button type="submit" name="btn_update_profile" class=" btn btn-outline-secondary fw-bold rounded-1 px-4">Lưu Dữ Liệu</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    /* CSS Tinh gọn, rõ nét, chuẩn form nghiệp vụ */
    #searchResults .list-group-item {
        border: none;
        border-bottom: 1px solid #dee2e6;
        transition: background 0.1s;
    }

    #searchResults .list-group-item:hover {
        background-color: #f8f9fa;
        padding-left: 18px;
    }

    .upload-zone {
        transition: border-color 0.2s;
    }

    .upload-zone:hover {
        border-color: #ffffff !important;
    }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // --- GIỮ NGUYÊN LOGIC TÌM KIẾM ---
        const searchInput = document.getElementById('mainSearch');
        const resultsBox = document.getElementById('searchResults');

        searchInput.addEventListener('input', function() {
            let keyword = this.value.trim();
            if (keyword.length > 0) {
                fetch(`index.php?page=search_ajax&keyword=${encodeURIComponent(keyword)}`)
                    .then(response => response.json())
                    .then(data => {
                        resultsBox.innerHTML = '';
                        if (data.length > 0) {
                            data.forEach(item => {
                                resultsBox.innerHTML += `<a href="index.php?page=products&category_id=${item.category_id}#product_${item.product_id}" class="list-group-item list-group-item-action d-flex align-items-center"><img src="assets/img_product/${item.product_image || 'default_shoe.png'}" style="width: 50px; height: 40px; object-fit: contain;" class="rounded-1  me-3"><div><div class="fw-bold text-dark mb-0">${item.product_name}</div><span class="text-secondary small">Xem chi tiết tồn kho</span></div></a>`;
                            });
                            resultsBox.classList.remove('d-none');
                        } else {
                            resultsBox.innerHTML = '<div class="list-group-item text-secondary text-center py-3 fw-bold">Không tìm thấy thông tin sản phẩm khớp.</div>';
                            resultsBox.classList.remove('d-none');
                        }
                    });
            } else {
                resultsBox.classList.add('d-none');
            }
        });

        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !resultsBox.contains(e.target)) resultsBox.classList.add('d-none');
        });
    });
</script>
<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<?php 
$__matchCfgPath = __DIR__ . '/../../../config/PercentMatching.php';
$__matchCfg = file_exists($__matchCfgPath) ? require $__matchCfgPath : [];
$__rawMin = isset($__matchCfg['min_similarity']) ? (float)$__matchCfg['min_similarity'] : 0.80;
$__rawHigh = isset($__matchCfg['high_similarity']) ? (float)$__matchCfg['high_similarity'] : 0.95;
$__minPct = $__rawMin > 1 ? $__rawMin : $__rawMin * 100;
$__highPct = $__rawHigh > 1 ? $__rawHigh : $__rawHigh * 100;
?>
<script>
    window.AI_MATCHING = {
        min_similarity: <?= $__minPct ?>,
        high_similarity: <?= $__highPct ?>
    };
</script>
<script src="assets/js/import.js?v=<?= time() ?>"></script>
<script src="assets/js/export.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/export.js') ?>"></script>
<script src="assets/js/profile.js"></script>
<script src="assets/js/topbar.js"></script>
