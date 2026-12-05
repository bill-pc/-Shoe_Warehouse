<?php
// app/views/pages/accountant_requests.php
include __DIR__ . '/../layouts/topbar.php';
$requests = $requests ?? [];
$search = $search ?? '';
$filter_status = $filter_status ?? '';
$filter_type = $filter_type ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
$badgeMap = [
    'Chờ duyệt'     => 'bg-warning text-dark',
    'Đang xử lý'    => 'bg-info text-dark',
    'Từ chối duyệt' => 'bg-danger',
    'Đã duyệt'      => 'bg-success',
];
?>
<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-file-alt me-2"></i>QUẢN LÝ CHỨNG TỪ — PHIẾU ĐỀ NGHỊ</h4>
            <small class="text-muted">Danh sách các phiếu đề nghị nhập hàng trong hệ thống.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="accountant_requests">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 210px;" placeholder="Mã phiếu, nhà cung cấp..." value="<?= htmlspecialchars($search) ?>">
            <select name="filter_type" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả loại phiếu</option>
                <option value="IMPORT" <?= $filter_type === 'IMPORT' ? 'selected' : '' ?>>Đề nghị nhập</option>
                <option value="EXPORT" <?= $filter_type === 'EXPORT' ? 'selected' : '' ?>>Đề nghị xuất</option>
            </select>
            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả trạng thái</option>
                <?php foreach (array_keys($badgeMap) as $st): ?>
                    <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=accountant_requests" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã phiếu đề nghị</th>
                            <th>Loại phiếu</th>
                            <th>Người tạo</th>
                            <th>Người duyệt</th>
                            <th>Ngày tạo</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($requests)): ?>
                            <tr><td colspan="7" class="py-4 text-muted">Chưa có phiếu đề nghị nào.</td></tr>
                        <?php else: foreach ($requests as $r):
                            $isExpReq = strtoupper($r['request_type'] ?? 'IMPORT') === 'EXPORT';
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($r['request_code']) ?></td>
                                <td>
                                    <span class="badge <?= $isExpReq ? 'bg-info text-dark' : 'bg-primary' ?>">
                                        <?= $isExpReq ? 'Đề nghị xuất' : 'Đề nghị nhập' ?>
                                    </span>
                                </td>
                                <td class="fw-semibold"><?= htmlspecialchars($r['manager_name'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($r['approved_by_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
                                <td><span class="badge <?= $badgeMap[$r['status']] ?? 'bg-secondary' ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openAccReqModal(<?= (int)$r['request_id'] ?>)">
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

<!-- POPUP XEM CHI TIẾT PHIẾU ĐỀ NGHỊ (GLASSMORPHISM) -->
<style>
    #accReqDetailModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #accReqDetailModal .modal-header,
    #accReqDetailModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #accReqDetailModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #accReqDetailModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="accReqDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-alt me-2 text-warning"></i>Chi tiết Phiếu đề nghị: <span id="acc_req_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="acc_req_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer justify-content-end gap-2">
                <a id="acc_req_pdf_btn" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;">
                    <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                </a>
                <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
window.openAccReqModal = async function(requestId) {
    const modalEl = document.getElementById('accReqDetailModal');
    const bodyEl = document.getElementById('acc_req_body');
    const codeEl = document.getElementById('acc_req_code');
    const pdfBtn = document.getElementById('acc_req_pdf_btn');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + requestId;
    if (pdfBtn) pdfBtn.href = `index.php?page=workflow_export_pdf&ticket_id=${requestId}`;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&request_id=${requestId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = '<div class="alert alert-danger">Không tìm thấy phiếu đề nghị.</div>';
            return;
        }
        const tk = json.data.ticket;
        const details = json.data.details || [];
        codeEl.textContent = tk.request_code || tk.ticket_code;
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDt = raw => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
        };
        const badgeMap = { 'Chờ duyệt': 'bg-warning text-dark', 'Đang xử lý': 'bg-info text-dark', 'Từ chối duyệt': 'bg-danger', 'Đã duyệt': 'bg-success' };

        let grandTotal = 0;
        const rowsHtml = details.map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const unit = Number(it.import_price || 0);
            const qty = Number(it.quantity || 0);
            const sub = unit * qty;
            grandTotal += sub;
            return `<tr>
                <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:46px;height:46px;object-fit:contain;"></td>
                <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                <td class="small fw-bold">${esc(it.brand)}</td>
                <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                <td class="fw-bold text-info">${qty}</td>
                <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
            </tr>`;
        }).join('');

        bodyEl.innerHTML = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Mã phiếu:</strong> <span class="text-warning fw-bold">${esc(tk.request_code || tk.ticket_code)}</span></div>
                    <div class="col-md-4"><strong>Ngày tạo:</strong> ${esc(fmtDt(tk.created_at))}</div>
                    <div class="col-md-4"><strong>Trạng thái:</strong> <span class="badge ${badgeMap[tk.status] || 'bg-secondary'}">${esc(tk.status)}</span></div>
                    <div class="col-md-4"><strong>Người tạo:</strong> ${esc(tk.manager_name || '-')}</div>
                    <div class="col-md-4"><strong>Người duyệt:</strong> ${esc(tk.approved_by_name || '-')}</div>
                    <div class="col-md-4"><strong>Ghi chú:</strong> ${esc(tk.note || '-')}</div>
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
                            <td colspan="7" class="text-end fw-bold">TỔNG TIỀN:</td>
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
