<?php
// app/views/pages/purchase_orders.php
include __DIR__ . '/../layouts/topbar.php';
$orders = $orders ?? [];
$approved_requests = $approved_requests ?? [];
$search = $search ?? '';
$filter_status = $filter_status ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
$isAccountant = strtoupper($_SESSION['role'] ?? '') === 'ACCOUNTANT';
?>
<div class="container-fluid mt-4">
    <?php if (!empty($_SESSION['success'])): ?>
        <script>window.addEventListener('load', () => setTimeout(() => alert(<?= json_encode($_SESSION['success']) ?>), 150));</script>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
        <script>window.addEventListener('load', () => setTimeout(() => alert(<?= json_encode($_SESSION['error']) ?>), 150));</script>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0">
                <i class="fas fa-file-contract me-2"></i><?= $isAccountant ? 'QUẢN LÝ CHỨNG TỪ — ĐƠN MUA HÀNG' : 'QUẢN LÝ ĐƠN HÀNG' ?>
            </h4>
            <small class="text-muted">Danh sách các đơn mua hàng được khởi tạo từ phiếu đề nghị nhập đã duyệt.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="purchase_orders">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 200px;" placeholder="Mã đơn, mã phiếu, NCC..." value="<?= htmlspecialchars($search) ?>">
            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả trạng thái</option>
                <option value="Đã khởi tạo" <?= $filter_status === 'Đã khởi tạo' ? 'selected' : '' ?>>Đã khởi tạo</option>
                <option value="Đã tạo phiếu nhập" <?= $filter_status === 'Đã tạo phiếu nhập' ? 'selected' : '' ?>>Đã tạo phiếu nhập</option>
                <option value="Hoàn thành" <?= $filter_status === 'Hoàn thành' ? 'selected' : '' ?>>Hoàn thành</option>
            </select>
            <?php
                $filter_diff = $_GET['filter_diff'] ?? '';
                if ($filter_diff === 'diff') {
                    $orders = array_values(array_filter($orders, fn($o) => ($o['is_diff'] ?? false) === 't' || ($o['is_diff'] ?? false) === true));
                } elseif ($filter_diff === 'match') {
                    $orders = array_values(array_filter($orders, fn($o) => !(($o['is_diff'] ?? false) === 't' || ($o['is_diff'] ?? false) === true)));
                }
            ?>
            <select name="filter_diff" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả (Sai lệch)</option>
                <option value="diff" <?= $filter_diff === 'diff' ? 'selected' : '' ?>>Có sai lệch</option>
                <option value="match" <?= $filter_diff === 'match' ? 'selected' : '' ?>>Không sai lệch</option>
            </select>
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>" title="Từ ngày">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>" title="Đến ngày">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=purchase_orders" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <?php if ($isAccountant): ?>
    <!-- KHU VỰC 1: TẠO ĐƠN MUA HÀNG TỪ PHIẾU ĐỀ NGHỊ ĐÃ DUYỆT -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white fw-bold py-2">
            <i class="fas fa-plus-circle me-2 text-warning"></i>TẠO ĐƠN MUA HÀNG
        </div>
        <div class="card-body">
            <form method="POST" action="index.php?page=workflow_create_po" onsubmit="return confirm('Xác nhận tạo Đơn mua hàng từ phiếu đề nghị này?');">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                    <div class="d-flex flex-wrap align-items-end gap-3 flex-grow-1">
                        <div class="position-relative" style="width: 300px; max-width: 100%;" id="po_combo_wrap">
                            <label class="form-label fw-bold small">Chọn Phiếu đề nghị nhập đã duyệt <span class="text-danger">*</span></label>
                            <input type="hidden" name="request_id" id="po_hidden_request_id" value="" required>
                            <div class="input-group input-group-sm">
                                <input type="text" id="po_request_code_input" class="form-control" placeholder="Nhập hoặc chọn mã phiếu (DNPN-...)" autocomplete="off" required onfocus="openPoCombo()" oninput="filterPoCombo(this.value)">
                                <button type="button" class="btn btn-outline-secondary" onclick="togglePoCombo()" title="Mở danh sách">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div id="po_combo_dropdown" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index: 1050; max-height: 220px; overflow-y: auto; top: 100%;">
                                <?php if (empty($approved_requests)): ?>
                                    <div class="list-group-item small text-muted">Không có phiếu đề nghị đã duyệt nào.</div>
                                <?php else: foreach ($approved_requests as $ar): ?>
                                    <button type="button" class="list-group-item list-group-item-action py-1 px-2 small po-combo-item" data-id="<?= (int)$ar['request_id'] ?>" data-code="<?= htmlspecialchars($ar['request_code']) ?>" onclick="pickPoCombo(<?= (int)$ar['request_id'] ?>, <?= htmlspecialchars(json_encode($ar['request_code']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <?= htmlspecialchars($ar['request_code']) ?>
                                    </button>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <div style="width: 320px; max-width: 100%;">
                            <label class="form-label fw-bold small">Ghi chú đơn mua hàng</label>
                            <textarea name="note" class="form-control form-control-sm" rows="1" placeholder="Nhập ghi chú (nếu có)..."></textarea>
                        </div>
                    </div>
                    <div>
                        <button type="submit" id="btn_submit_create_po" class="btn btn-dark btn-sm fw-bold px-4" disabled>
                            <i class="fas fa-file-contract me-1"></i>Tạo Đơn mua hàng
                        </button>
                    </div>
                </div>
                <div id="po_preview_area" class="d-none">
                    <div class="p-2 px-3 rounded bg-light border small mb-2 row g-2 mx-0">
                        <div class="col-md-3"><strong>Người tạo phiếu đề nghị:</strong> <span id="po_prev_creator">-</span></div>
                        <div class="col-md-3"><strong>Người duyệt:</strong> <span id="po_prev_approver">-</span></div>
                        <div class="col-md-3"><strong>Ngày duyệt:</strong> <span id="po_prev_approved_at">-</span></div>
                        <div class="col-md-3"><strong>Ghi chú:</strong> <span id="po_prev_note">-</span></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle text-center mb-0">
                            <thead class="table-secondary">
                                <tr>
                                    <th width="56">Ảnh</th>
                                    <th>Mã SKU</th>
                                    <th>Hãng</th>
                                    <th class="text-start">Tên sản phẩm</th>
                                    <th>Biến thể</th>
                                    <th width="70">SL</th>
                                    <th class="text-end">Đơn giá</th>
                                    <th class="text-end">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="po_prev_tbody"></tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- KHU VỰC 2: DANH SÁCH ĐƠN MUA HÀNG -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã đơn hàng</th>
                            <th>Phiếu đề nghị</th>
                            <th>Nhà cung cấp</th>
                            <th>Ngày khởi tạo</th>
                            <th>Người lập đơn</th>
                            <th class="text-end">Tổng tiền</th>
                            <th>Trạng thái</th>
                            <th>Sai lệch</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="9" class="py-4 text-muted">Chưa có đơn mua hàng nào.</td></tr>
                        <?php else: foreach ($orders as $o):
                            $poIsDiff = (($o['is_diff'] ?? false) === 't' || ($o['is_diff'] ?? false) === true);
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($o['order_code']) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($o['request_code']) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($o['supplier_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></td>
                                <td><?= htmlspecialchars($o['created_by_name'] ?: '-') ?></td>
                                <td class="text-end fw-bold text-danger"><?= number_format((float)$o['total_amount'], 0, ',', '.') ?> đ</td>
                                <?php
                                    $poBadge = 'bg-info text-dark';
                                    if ($o['status'] === 'Đã tạo phiếu nhập') $poBadge = 'bg-primary';
                                    elseif ($o['status'] === 'Hoàn thành') $poBadge = 'bg-success';
                                ?>
                                <td><span class="badge <?= $poBadge ?>"><?= htmlspecialchars($o['status']) ?></span></td>
                                <td>
                                    <?php if ($poIsDiff): ?>
                                        <i class="fas fa-check-square text-danger fs-5" title="Có sai lệch số lượng"></i>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openPoDetailModal(<?= (int)$o['order_id'] ?>)">
                                        Xem
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- POPUP XEM CHI TIẾT ĐƠN MUA HÀNG (GLASSMORPHISM) -->
<style>
    #poDetailModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #poDetailModal .modal-header,
    #poDetailModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #poDetailModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #poDetailModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="poDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-contract me-2 text-warning"></i>Chi tiết Đơn mua hàng: <span id="po_modal_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="po_modal_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer justify-content-end gap-2">
                <a id="po_modal_export_btn" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;">
                    <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                </a>
                <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
const APPROVED_REQUEST_MAP = <?= json_encode(array_column($approved_requests, 'request_id', 'request_code')) ?>;
window.openPoCombo = function() {
    const dd = document.getElementById('po_combo_dropdown');
    if (dd) dd.classList.remove('d-none');
};
window.togglePoCombo = function() {
    const dd = document.getElementById('po_combo_dropdown');
    if (dd) dd.classList.toggle('d-none');
};
window.filterPoCombo = function(val) {
    openPoCombo();
    const q = String(val || '').trim().toLowerCase();
    document.querySelectorAll('#po_combo_dropdown .po-combo-item').forEach(btn => {
        const code = (btn.getAttribute('data-code') || '').toLowerCase();
        btn.classList.toggle('d-none', q !== '' && !code.includes(q));
    });
    const exactId = APPROVED_REQUEST_MAP[String(val || '').trim()] || '';
    const hid = document.getElementById('po_hidden_request_id');
    if (hid) hid.value = exactId;
    loadRequestForPo(exactId);
};
window.pickPoCombo = function(reqId, code) {
    const inp = document.getElementById('po_request_code_input');
    const hid = document.getElementById('po_hidden_request_id');
    const dd = document.getElementById('po_combo_dropdown');
    if (inp) inp.value = code;
    if (hid) hid.value = reqId;
    if (dd) dd.classList.add('d-none');
    loadRequestForPo(reqId);
};
document.addEventListener('click', function(e) {
    const wrap = document.getElementById('po_combo_wrap');
    const dd = document.getElementById('po_combo_dropdown');
    if (wrap && dd && !wrap.contains(e.target)) dd.classList.add('d-none');
});

window.loadRequestForPo = async function(requestId) {
    const area = document.getElementById('po_preview_area');
    const tbody = document.getElementById('po_prev_tbody');
    const btn = document.getElementById('btn_submit_create_po');
    if (!area || !tbody || !btn) return;
    if (!requestId) {
        area.classList.add('d-none');
        tbody.innerHTML = '';
        btn.disabled = true;
        return;
    }
    btn.disabled = true;
    area.classList.remove('d-none');
    tbody.innerHTML = '<tr><td colspan="8" class="py-3 text-muted">Đang tải thông tin phiếu đề nghị...</td></tr>';
    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&request_id=${requestId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            tbody.innerHTML = '<tr><td colspan="8" class="text-danger">Không thể tải phiếu đề nghị.</td></tr>';
            return;
        }
        const tk = json.data.ticket || {};
        const details = json.data.details || [];
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDtShort = raw => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
        };
        document.getElementById('po_prev_creator').textContent = tk.manager_name || '-';
        document.getElementById('po_prev_approver').textContent = tk.approved_by_name || '-';
        document.getElementById('po_prev_approved_at').textContent = fmtDtShort(tk.approved_at);
        document.getElementById('po_prev_note').textContent = tk.note || '-';
        let grandTotal = 0;
        const rows = details.map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const unit = Number(it.import_price || 0);
            const qty = Number(it.quantity || 0);
            const sub = unit * qty;
            grandTotal += sub;
            return `<tr>
                <td class="p-1"><img src="${esc(img)}" class="rounded" style="width:40px;height:40px;object-fit:contain;"></td>
                <td class="small fw-bold">${esc(it.sku || 'N/A')}</td>
                <td class="small">${esc(it.brand)}</td>
                <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                <td><span class="badge bg-light text-dark border">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                <td class="fw-bold text-primary">${qty}</td>
                <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                <td class="text-end fw-bold">${sub.toLocaleString('vi-VN')} đ</td>
            </tr>`;
        }).join('');
        tbody.innerHTML = rows + `<tr class="table-light fw-bold"><td colspan="7" class="text-end">TỔNG TIỀN ĐƠN HÀNG:</td><td class="text-end text-danger">${grandTotal.toLocaleString('vi-VN')} đ</td></tr>`;
        btn.disabled = false;
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-danger">Lỗi kết nối máy chủ!</td></tr>';
    }
};

window.openPoDetailModal = async function(orderId) {
    const modalEl = document.getElementById('poDetailModal');
    const bodyEl = document.getElementById('po_modal_body');
    const codeEl = document.getElementById('po_modal_code');
    const expBtn = document.getElementById('po_modal_export_btn');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + orderId;
    if (expBtn) expBtn.href = `index.php?page=workflow_export_po_pdf&order_id=${orderId}`;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&order_id=${orderId}`);
        const json = await res.json();
        if (json.status !== 'success' || !json.data.purchase_order) {
            bodyEl.innerHTML = '<div class="alert alert-danger">Không tìm thấy thông tin đơn mua hàng.</div>';
            return;
        }
        const d = json.data;
        const po = d.purchase_order;
        const tk = d.ticket;
        codeEl.textContent = po.order_code;

        const createImportForm = document.getElementById('po_create_import_form');
        const createImportOrderInput = document.getElementById('po_create_import_order_id');
        const createdBadge = document.getElementById('po_import_created_badge');
        if (createImportForm && createImportOrderInput && createdBadge) {
            const alreadyCreated = Boolean(po.ticket_id) || (po.status === 'Đã tạo phiếu nhập');
            if (alreadyCreated) {
                createImportForm.classList.add('d-none');
                createdBadge.classList.remove('d-none');
            } else {
                createImportOrderInput.value = po.order_id;
                createImportForm.classList.remove('d-none');
                createdBadge.classList.add('d-none');
            }
        }
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDateTime = (raw) => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            if (m) return `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}`;
            return String(raw).slice(0, 16);
        };

        let grandTotal = 0;
        const rowsHtml = (d.details || []).map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const unit = Number(it.import_price || 0);
            const qty = Number(it.quantity || 0);
            const sub = unit * qty;
            grandTotal += sub;
            return `
                <tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:46px;height:46px;object-fit:contain;"></td>
                    <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                    <td class="small fw-bold">${esc(it.brand)}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                    <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold text-info">${qty}</td>
                    <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
                </tr>
            `;
        }).join('');

        bodyEl.innerHTML = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-3">
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Mã đơn hàng:</strong> <span class="text-warning fw-bold">${esc(po.order_code)}</span></div>
                        <div><strong>Mã phiếu đề nghị:</strong> ${esc(tk.request_code || tk.ticket_code)}</div>
                        <div><strong>Ngày lập đơn hàng:</strong> ${esc(fmtDateTime(po.created_at))}</div>
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Người lập đơn hàng:</strong> ${esc(po.created_by_name || '-')}</div>
                        <div><strong>Người lập đề nghị:</strong> ${esc(po.manager_name || tk.manager_name || '-')}</div>
                        <div><strong>Người duyệt:</strong> ${esc(po.approved_by_name || tk.approved_by_name || '-')}</div>
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Trạng thái:</strong> <span class="badge ${po.status === 'Hoàn thành' ? 'bg-success' : (po.status === 'Đã tạo phiếu nhập' ? 'bg-primary' : 'bg-info text-dark')}">${esc(po.status)}</span></div>
                        <div><strong>Ghi chú:</strong> ${esc(po.note || '-')}</div>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead>
                        <tr>
                            <th width="62">Ảnh</th>
                            <th>Mã SKU</th>
                            <th>Hãng</th>
                            <th class="text-start">Tên sản phẩm</th>
                            <th>Biến thể</th>
                            <th width="65">SL</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rowsHtml}
                        <tr style="background: rgba(0,0,0,0.35);">
                            <td colspan="7" class="text-end fw-bold">TỔNG TIỀN ĐƠN HÀNG:</td>
                            <td class="text-end fw-bold text-warning">${grandTotal.toLocaleString('vi-VN')} đ</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        `;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ!</div>';
    }
};
</script>
