<?php
// app/views/pages/accountant_payments.php
include __DIR__ . '/../layouts/topbar.php';
$tickets = $tickets ?? [];
$filter_status = $filter_status ?? '';
$search = $search ?? '';

$badgeMap = [
    'Chờ lệnh chi'          => 'bg-info text-dark',
    'Chờ duyệt chi'         => 'bg-warning text-dark',
    'Từ chối chi'           => 'bg-danger',
    'Chờ cập nhật chứng từ' => 'bg-info text-dark',
    'Đã thanh toán'         => 'bg-primary',
    'Chờ nhập hàng'         => 'bg-primary',
    'Đã nhập'               => 'bg-secondary',
    'Có sai lệch'           => 'bg-danger',
    'Đã hoàn thành'         => 'bg-success',
];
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
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-money-check-alt me-2"></i>GHI NHẬN CÔNG NỢ &amp; LẬP PHIẾU CHI</h4>
            <small class="text-muted">Kế toán xem phiếu đã được Chủ cửa hàng phê duyệt, xem hóa đơn đính kèm và lập phiếu chi tiền.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 flex-wrap">
            <input type="hidden" name="page" value="accountant_payments">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 220px;" placeholder="Mã phiếu, nhà cung cấp..." value="<?= htmlspecialchars($search) ?>">
            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả trạng thái</option>
                <?php foreach (array_keys($badgeMap) as $st): ?>
                    <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
        </form>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã phiếu</th>
                            <th>Nhà cung cấp</th>
                            <th>Người duyệt</th>
                            <th>Ngày duyệt</th>
                            <th>Trạng thái</th>
                            <th>Tổng tiền đã chi</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tickets)): ?>
                            <tr><td colspan="7" class="py-4 text-muted">Chưa có phiếu nhập nào đã được duyệt.</td></tr>
                        <?php else: foreach ($tickets as $t): ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <?php if (in_array($t['status'], ['Chờ lệnh chi', 'Chờ cập nhật chứng từ'], true)): ?>
                                        <span class="badge rounded-pill bg-danger me-1" title="Cần xử lý">!</span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($t['ticket_code']) ?>
                                </td>
                                <td class="fw-semibold"><?= htmlspecialchars($t['supplier_name'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($t['approved_by_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= !empty($t['approved_at']) ? date('d/m/Y H:i', strtotime($t['approved_at'])) : '-' ?></td>
                                <td>
                                    <span class="badge <?= $badgeMap[$t['status']] ?? 'bg-secondary' ?>"><?= htmlspecialchars($t['status']) ?></span>
                                </td>
                                <?php $isPayApproved = in_array($t['latest_payment_status'] ?? '', ['Chờ cập nhật chứng từ', 'Đã thanh toán'], true); ?>
                                <td class="fw-bold text-success">
                                    <?= $isPayApproved ? number_format((float)$t['total_paid_amount'], 0, ',', '.') . ' đ' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3"
                                        onclick="openUnifiedPaymentModal(<?= (int)$t['ticket_id'] ?>)">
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

<!-- MODAL LẬP PHIẾU CHI TIỀN (GLASSMORPHISM ĐỒNG BỘ CHỦ CỬA HÀNG) -->
<style>
    #createPaymentModal .modal-content {
        background: rgba(20, 22, 26, 0.82) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.45);
    }
    #createPaymentModal .modal-header,
    #createPaymentModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #createPaymentModal .modal-body label {
        color: #f8f9fa !important;
    }
    #createPaymentModal .modal-body .form-control {
        background: rgba(0, 0, 0, 0.35) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.28) !important;
    }
    #createPaymentModal .modal-body .form-control::placeholder {
        color: rgba(255, 255, 255, 0.55) !important;
    }
</style>
<div class="modal fade" id="createPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_create_payment" enctype="multipart/form-data">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-money-bill-wave me-2"></i>Lập Phiếu Chi Tiền</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="ticket_id" id="pay_ticket_id">

                    <!-- Hàng 1: 3 component -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Mã phiếu nhập</label>
                            <input type="text" id="pay_ticket_code" class="form-control fw-bold" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ngày chuyển tiền *</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-white-50">Mã giao dịch ngân hàng (Khóa)</label>
                            <input type="text" class="form-control" placeholder="Mở sau khi Chủ cửa hàng duyệt" disabled>
                        </div>
                    </div>

                    <!-- Hàng 2: 3 component -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Đơn vị chuyển tiền</label>
                            <input type="text" name="payer_unit" class="form-control" placeholder="Cửa hàng Giày">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Địa chỉ đơn vị chuyển</label>
                            <input type="text" name="payer_address" class="form-control" placeholder="12 Nguyễn Văn Bảo, phường Hạnh Thông, TP.HCM">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Lý do chi</label>
                            <input type="text" name="payment_type" class="form-control fw-semibold" placeholder="Thanh toán cho nhà cung cấp">
                        </div>
                    </div>

                    <!-- Hàng 3: 3 component -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Người nhận (NCC) *</label>
                            <input type="text" name="supplier_name" id="pay_supplier_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Địa chỉ người nhận</label>
                            <textarea name="receiver_address" id="pay_receiver_address" class="form-control" rows="1" placeholder="Địa chỉ nhà cung cấp..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Số tiền chi thực tế (VNĐ) *</label>
                            <input type="number" name="amount" class="form-control fw-bold text-warning" min="1" step="1" required>
                        </div>
                    </div>

                    <!-- Hàng 4: 3 component -->
                    <div class="row g-3 mb-2">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Chứng từ gốc (Hóa đơn đã duyệt)</label>
                            <div class="p-2 rounded border" style="background: rgba(255,255,255,0.08); min-height: 38px;">
                                <div id="pay_orig_invoice" class="small text-white-50">Chưa có hóa đơn đính kèm</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-white-50">Chứng từ chuyển khoản (Khóa)</label>
                            <input type="file" class="form-control" disabled>
                            <div class="form-text text-warning small">Mở khóa sau khi Chủ cửa hàng duyệt lệnh chi.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ghi chú chứng từ</label>
                            <textarea name="note" class="form-control" rows="2" placeholder="Nhập mã đơn đặt hàng hoặc ngày chốt đơn..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <div>
                        <button type="button" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;" onclick="exportPaymentFromModal('pdf')">
                            <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                        </button>
                    </div>
                    <div>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-outline-success fw-bold" style="background: transparent;">Tạo lệnh chi</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL CẬP NHẬT CHỨNG TỪ CHUYỂN KHOẢN (Mở 2 ô sau khi Chủ cửa hàng duyệt phiếu chi) -->
<div class="modal fade" id="updateProofModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background: rgba(20,22,26,0.85); backdrop-filter: blur(16px); color: #fff; border: 1px solid rgba(255,255,255,0.22);">
            <form method="POST" action="index.php?page=workflow_update_payment_proof" enctype="multipart/form-data">
                <div class="modal-header" style="background: rgba(0,0,0,0.35); border-bottom: 1px solid rgba(255,255,255,0.15);">
                    <h5 class="modal-title fw-bold"><i class="fas fa-upload me-2 text-warning"></i>Cập Nhật Chứng Từ Chuyển Khoản</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="proof_payment_id">
                    <div class="mb-3 small p-2 rounded" style="background: rgba(255,255,255,0.08);">
                        <div><strong>Mã phiếu chi:</strong> <span id="proof_payment_code" class="text-warning fw-bold"></span></div>
                        <div><strong>Số tiền đã duyệt chi:</strong> <span id="proof_payment_amount" class="text-info fw-bold"></span></div>
                    </div>
                    <div class="mb-3 p-3 rounded" style="background: rgba(255, 193, 7, 0.12); border: 1.5px solid #ffc107;">
                        <label class="form-label fw-bold text-warning d-flex justify-content-between align-items-center">
                            <span>Mã giao dịch ngân hàng *</span>
                            <span class="badge bg-warning text-dark">Cần cập nhật</span>
                        </label>
                        <input type="text" name="bank_reference" class="form-control bg-dark text-white border-warning fw-bold" placeholder="Nhập số tham chiếu / FT..." required>
                    </div>
                    <div class="mb-2 p-3 rounded" style="background: rgba(255, 193, 7, 0.12); border: 1.5px solid #ffc107;">
                        <label class="form-label fw-bold text-warning d-flex justify-content-between align-items-center">
                            <span>Chứng từ chuyển khoản (Ảnh / Word / PDF) *</span>
                            <span class="badge bg-warning text-dark">Cần cập nhật</span>
                        </label>
                        <input type="file" name="payment_file" class="form-control bg-dark text-white border-warning" accept="image/*,.pdf,.doc,.docx" required>
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid rgba(255,255,255,0.15);">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-success fw-bold">Xác nhận đã chi &amp; Chuyển kho</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL XEM HỒ SƠ PHIẾU ĐỀ NGHỊ (CHỈ GỒM: CHI TIẾT PHIẾU, SẢN PHẨM, CHỨNG TỪ HÓA ĐƠN) -->
<style>
    #paymentProfileModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.45);
    }
    #paymentProfileModal .modal-header,
    #paymentProfileModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #paymentProfileModal .modal-body,
    #paymentProfileModal .modal-body td,
    #paymentProfileModal .modal-body div {
        color: #f8f9fa !important;
    }
    #paymentProfileModal .modal-body thead th {
        background: rgba(0, 0, 0, 0.45) !important;
        color: #ffffff !important;
    }
</style>
<div class="modal fade" id="paymentProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content" style="background: rgba(20,22,26,0.85); backdrop-filter: blur(16px); color: #fff; border: 1px solid rgba(255,255,255,0.22);">
            <div class="modal-header" style="background: rgba(0,0,0,0.35); border-bottom: 1px solid rgba(255,255,255,0.15);">
                <h5 class="modal-title fw-bold"><i class="fas fa-file-invoice me-2 text-warning"></i>Hồ sơ phiếu đề nghị: <span id="pp_code" class="text-warning">...</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="pp_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer" style="border-top: 1px solid rgba(255,255,255,0.15);">
                <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
let currentPayTicketId = 0;
let currentPayCount = 0;

window.openCreatePaymentModal = function(ticketId, ticketCode, supplierName, supplierAddress, invName, invPath, paymentCount) {
    currentPayTicketId = ticketId;
    currentPayCount = parseInt(paymentCount || 0, 10);
    document.getElementById('pay_ticket_id').value = ticketId;
    document.getElementById('pay_ticket_code').value = ticketCode;
    document.getElementById('pay_supplier_name').value = supplierName || '';
    document.getElementById('pay_receiver_address').value = supplierAddress || '';
    const invEl = document.getElementById('pay_orig_invoice');
    if (invEl) {
        invEl.innerHTML = invPath
            ? `<a href="${invPath}" target="_blank" class="text-warning fw-bold text-decoration-none"><i class="fas fa-paperclip me-1"></i>${invName || 'Xem hóa đơn gốc'}</a>`
            : 'Chưa có hóa đơn đính kèm';
    }
};

window.exportPaymentFromModal = function(format) {
    if (!currentPayTicketId || currentPayCount <= 0) {
        alert('Chưa tạo lệnh chi! Vui lòng lưu lệnh chi trước khi xuất file.');
        return;
    }
    const url = `index.php?page=workflow_export_payment&ticket_id=${currentPayTicketId}&format=${format}`;
    if (format === 'pdf') {
        window.open(url, '_blank');
    } else {
        window.location.href = url;
    }
};

window.openUpdateProofModal = function(paymentId, paymentCode, amount) {
    document.getElementById('proof_payment_id').value = paymentId;
    document.getElementById('proof_payment_code').textContent = paymentCode;
    document.getElementById('proof_payment_amount').textContent = Number(amount || 0).toLocaleString('vi-VN') + ' VNĐ';
};

window.openUnifiedPaymentModal = async function(ticketId) {
    const modalEl = document.getElementById('paymentProfileModal');
    const bodyEl = document.getElementById('pp_body');
    const codeEl = document.getElementById('pp_code');
    if (!modalEl || !bodyEl) return;

    // Mở rộng modal lên modal-xl cho thoải mái
    const dlg = modalEl.querySelector('.modal-dialog');
    if (dlg) {
        dlg.classList.remove('modal-lg');
        dlg.classList.add('modal-xl');
    }

    codeEl.textContent = '#' + ticketId;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&ticket_id=${ticketId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = `<div class="alert alert-danger">${json.message || 'Không thể tải dữ liệu.'}</div>`;
            return;
        }
        const d = json.data;
        const tk = d.ticket;
        codeEl.textContent = tk.request_code || tk.ticket_code;
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const badgeMap = {
            'Chờ lệnh chi':          'bg-info text-dark',
            'Chờ duyệt chi':         'bg-warning text-dark',
            'Từ chối chi':           'bg-danger',
            'Chờ cập nhật chứng từ': 'bg-primary',
            'Đã thanh toán':         'bg-success',
            'Chờ nhập hàng':         'bg-primary',
            'Đã nhập':               'bg-secondary',
            'Có sai lệch':           'bg-danger',
            'Đã hoàn thành':         'bg-success'
        };
        const bCls = badgeMap[tk.status] || 'bg-secondary';
        const latestPay = (d.payments && d.payments.length > 0) ? d.payments[0] : null;
        const invDoc = (d.documents || []).find(doc => doc.document_type === 'HOA_DON_NHAP_HANG');
        const canCreatePay = (tk.status === 'Chờ lệnh chi' || tk.status === 'Từ chối chi');
        const canUpdateProof = (tk.status === 'Chờ cập nhật chứng từ' && latestPay);
        const isPayApproved = latestPay && (latestPay.status === 'Chờ cập nhật chứng từ' || latestPay.status === 'Đã thanh toán');
        currentPayTicketId = tk.ticket_id;
        currentPayCount = (d.payments || []).length;

        let html = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="fw-bold text-info text-uppercase mb-2">1. Chi tiết phiếu đề nghị</div>
                <div class="row g-2">
                    <div class="col-md-4"><strong>Mã phiếu:</strong> ${esc(tk.request_code || tk.ticket_code)}</div>
                    <div class="col-md-4"><strong>Trạng thái:</strong> <span class="badge ${bCls}">${esc(tk.status)}</span></div>
                    <div class="col-md-4"><strong>Nhà cung cấp:</strong> ${esc(tk.supplier_name || '-')}</div>
                    <div class="col-md-4"><strong>Người đề nghị:</strong> ${esc(tk.manager_name || '-')}</div>
                    <div class="col-md-4"><strong>Người duyệt:</strong> ${esc(tk.approved_by_name || '-')}</div>
                    <div class="col-md-4"><strong>Ngày tạo:</strong> ${esc(tk.created_at || '-')}</div>
                    <div class="col-md-12"><strong>Ghi chú:</strong> ${esc(tk.note || '-')}</div>
                </div>
            </div>

            <div class="mb-3">
                <div class="fw-bold text-info text-uppercase small mb-2">2. Danh sách sản phẩm đề nghị</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle text-center text-white mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                        <thead style="background: rgba(0,0,0,0.45);">
                            <tr>
                                <th class="text-white">Mã SKU</th>
                                <th class="text-white">Hãng</th>
                                <th class="text-start text-white">Tên sản phẩm</th>
                                <th class="text-white">Biến thể</th>
                                <th class="text-white" width="70">SL</th>
                                <th class="text-end text-white">Đơn giá</th>
                                <th class="text-end text-white">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${(() => {
                                let grandTotal = 0;
                                const rowsHtml = (d.details || []).map(it => {
                                    const unit = Number(it.import_price || 0);
                                    const qty = Number(it.quantity || 0);
                                    const sub = unit * qty;
                                    grandTotal += sub;
                                    return `
                                        <tr>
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
                                return rowsHtml + `
                                    <tr style="background: rgba(0,0,0,0.35);">
                                        <td colspan="6" class="text-end fw-bold">TỔNG TIỀN:</td>
                                        <td class="text-end fw-bold text-warning">${grandTotal.toLocaleString('vi-VN')} đ</td>
                                    </tr>
                                `;
                            })()}
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="p-3 rounded small mb-3" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="fw-bold text-info text-uppercase mb-2">3. Chứng từ hóa đơn</div>
                ${(d.documents && d.documents.length > 0) ? d.documents.map(doc => `
                    <div class="mb-1">
                        <span class="badge bg-secondary me-1">${esc(doc.document_type)}</span>
                        <a href="${esc(doc.file_path)}" target="_blank" class="text-warning fw-bold text-decoration-none">
                            <i class="fas fa-paperclip me-1"></i>${esc(doc.file_name)}
                        </a>
                    </div>
                `).join('') : '<div class="text-white-50">Chưa có chứng từ hóa đơn đính kèm.</div>'}
            </div>
        `;

        // Khu vực 4: Tạo lệnh chi / Cập nhật chứng từ / Chi tiết lệnh chi
        if (canCreatePay) {
            html += `
                <form method="POST" action="index.php?page=workflow_create_payment" class="p-3 rounded small" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.22);">
                    <div class="fw-bold text-success text-uppercase mb-3">4. Tạo lệnh chi tiền</div>
                    <input type="hidden" name="ticket_id" value="${tk.ticket_id}">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ngày chuyển tiền *</label>
                            <input type="date" name="payment_date" class="form-control bg-dark text-white border-secondary" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Đơn vị chuyển tiền</label>
                            <input type="text" name="payer_unit" class="form-control bg-dark text-white border-secondary" placeholder="Cửa hàng Giày">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Địa chỉ đơn vị chuyển</label>
                            <input type="text" name="payer_address" class="form-control bg-dark text-white border-secondary" placeholder="12 Nguyễn Văn Bảo, phường Hạnh Thông, TP.HCM">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Người nhận (NCC) *</label>
                            <input type="text" name="supplier_name" class="form-control bg-dark text-white border-secondary" value="${esc(tk.supplier_name || '')}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Số tiền chi thực tế (VNĐ) *</label>
                            <input type="number" name="amount" class="form-control bg-dark text-warning fw-bold border-secondary" min="1" step="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Lý do chi</label>
                            <input type="text" name="payment_type" class="form-control bg-dark text-white border-secondary" placeholder="Thanh toán cho nhà cung cấp">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-white-50">Mã giao dịch NH (Khóa)</label>
                            <input type="text" class="form-control bg-dark text-white-50 border-secondary" placeholder="Mở sau khi Chủ cửa hàng duyệt" disabled>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-white-50">Chứng từ chuyển khoản (Khóa)</label>
                            <input type="file" class="form-control bg-dark text-white-50 border-secondary" disabled>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ghi chú</label>
                            <textarea name="note" class="form-control bg-dark text-white border-secondary" rows="1" placeholder="Mã đơn đặt hàng / ngày chốt đơn..."></textarea>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-light fw-bold" style="background:transparent;" onclick="exportPaymentFromModal('pdf')">
                            <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                        </button>
                        <button type="submit" class="btn btn-outline-success fw-bold px-4" style="background:transparent;">Tạo lệnh chi</button>
                    </div>
                </form>
            `;
        } else if (canUpdateProof) {
            html += `
                <form method="POST" action="index.php?page=workflow_update_payment_proof" enctype="multipart/form-data" class="p-3 rounded small" style="background: rgba(255,193,7,0.1); border: 1.5px solid #ffc107;">
                    <div class="fw-bold text-warning text-uppercase mb-2">4. Cập nhật chứng từ chuyển khoản (${esc(latestPay.payment_code)} — ${Number(latestPay.amount || 0).toLocaleString('vi-VN')} VNĐ)</div>
                    <input type="hidden" name="payment_id" value="${latestPay.payment_id}">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-warning">Mã giao dịch ngân hàng * <span class="badge bg-warning text-dark ms-1">Cần cập nhật</span></label>
                            <input type="text" name="bank_reference" class="form-control bg-dark text-white border-warning fw-bold" placeholder="Nhập số tham chiếu / FT..." required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-warning">Chứng từ chuyển khoản (Ảnh/Word/PDF) * <span class="badge bg-warning text-dark ms-1">Cần cập nhật</span></label>
                            <input type="file" name="payment_file" class="form-control bg-dark text-white border-warning" accept="image/*,.pdf,.doc,.docx" required>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <a href="index.php?page=workflow_export_payment&ticket_id=${tk.ticket_id}&format=pdf" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background:transparent;">
                            <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                        </a>
                        <button type="submit" class="btn btn-outline-success fw-bold px-4" style="background:transparent;">Xác nhận đã chi &amp; Cập nhật chứng từ</button>
                    </div>
                </form>
            `;
        } else if (latestPay) {
            html += `
                <div class="p-3 rounded small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-warning text-uppercase">4. Thông tin chi tiết lệnh chi</span>
                        ${isPayApproved ? `<a href="index.php?page=workflow_export_payment&ticket_id=${tk.ticket_id}&format=pdf" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background:transparent;"><i class="fas fa-file-pdf me-1"></i>Xuất PDF</a>` : ''}
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4"><strong>Mã lệnh chi:</strong> ${esc(latestPay.payment_code)}</div>
                        <div class="col-md-4"><strong>Trạng thái chi:</strong> <span class="badge ${badgeMap[latestPay.status] || 'bg-secondary'}">${esc(latestPay.status)}</span></div>
                        <div class="col-md-4"><strong>Số tiền chi:</strong> <span class="text-warning fw-bold">${Number(latestPay.amount || 0).toLocaleString('vi-VN')} VNĐ</span></div>
                        <div class="col-md-4"><strong>Ngày chuyển:</strong> ${esc(latestPay.payment_date || '-')}</div>
                        <div class="col-md-4"><strong>Mã GD NH:</strong> ${esc(latestPay.bank_reference || 'Chưa cập nhật')}</div>
                        <div class="col-md-4"><strong>Lý do chi:</strong> ${esc(latestPay.payment_type || 'Thanh toán cho nhà cung cấp')}</div>
                    </div>
                </div>
            `;
        }

        bodyEl.innerHTML = html;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ!</div>';
    }
};

window.openPaymentProfileModal = window.openUnifiedPaymentModal;

// Đồng bộ trạng thái real-time qua Pusher không cần F5
document.addEventListener('DOMContentLoaded', function() {
    if (typeof Pusher !== 'undefined' && typeof PUSHER_CONFIG !== 'undefined' && PUSHER_CONFIG.key) {
        const p = new Pusher(PUSHER_CONFIG.key, { cluster: PUSHER_CONFIG.cluster || 'ap1', forceTLS: true });
        const ch = p.subscribe('warehouse-channel');
        ch.bind('workflow-updated', function() {
            if (!document.querySelector('.modal.show')) {
                window.location.reload();
            }
        });
    }
});
</script>
