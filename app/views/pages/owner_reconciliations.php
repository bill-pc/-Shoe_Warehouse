<?php
// app/views/pages/owner_reconciliations.php
include __DIR__ . '/../layouts/topbar.php';
$reconciliations = $reconciliations ?? [];
$search = $search ?? '';
$result_filter = $result_filter ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
?>
<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-balance-scale me-2"></i>ĐỐI SOÁT CHỨNG TỪ</h4>
            <small class="text-muted">Danh sách các phiếu đối soát chứng từ do Kế toán lập và gửi lên Chủ cửa hàng.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="owner_reconciliations">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 210px;" placeholder="Mã đối soát, mã phiếu, NCC..." value="<?= htmlspecialchars($search) ?>">
            <select name="result" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả kết quả</option>
                <option value="Khớp dữ liệu" <?= $result_filter === 'Khớp dữ liệu' ? 'selected' : '' ?>>Khớp dữ liệu</option>
                <option value="Không khớp dữ liệu" <?= $result_filter === 'Không khớp dữ liệu' ? 'selected' : '' ?>>Không khớp dữ liệu</option>
            </select>
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=owner_reconciliations" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã đối soát</th>
                            <th>Phiếu nhập</th>
                            <th>Đơn mua hàng</th>
                            <th>Biên bản nhập</th>
                            <th>Nhà cung cấp</th>
                            <th>Kế toán đối soát</th>
                            <th>Ngày đối soát</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reconciliations)): ?>
                            <tr><td colspan="9" class="py-4 text-muted">Chưa có phiếu đối soát chứng từ nào.</td></tr>
                        <?php else: foreach ($reconciliations as $rr):
                            $isOk = ($rr['result'] === 'Khớp dữ liệu');
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($rr['reconciliation_code'] ?: ('#' . $rr['reconciliation_id'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($rr['ticket_code']) ?></td>
                                <td class="small"><?= htmlspecialchars($rr['order_code'] ?: '-') ?></td>
                                <td class="small"><?= htmlspecialchars($rr['record_code'] ?: '-') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($rr['supplier_name'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($rr['reconciled_by_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($rr['reconciled_at'])) ?></td>
                                <td><span class="badge <?= $isOk ? 'bg-success' : 'bg-danger' ?>"><?= htmlspecialchars($rr['result']) ?></span></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openOwnerReconcileModal(<?= (int)$rr['ticket_id'] ?>)">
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

<!-- POPUP XEM CHI TIẾT PHIẾU ĐỐI SOÁT (GLASSMORPHISM) -->
<style>
    #ownerReconcileModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #ownerReconcileModal .modal-header,
    #ownerReconcileModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #ownerReconcileModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #ownerReconcileModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="ownerReconcileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-balance-scale me-2 text-warning"></i>Chi tiết Đối soát chứng từ: <span id="orr_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="orr_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
window.openOwnerReconcileModal = async function(ticketId) {
    const modalEl = document.getElementById('ownerReconcileModal');
    const bodyEl = document.getElementById('orr_body');
    const codeEl = document.getElementById('orr_code');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + ticketId;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_reconcile_compare_ajax&ticket_id=${ticketId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = '<div class="alert alert-danger">Không tìm thấy dữ liệu đối soát.</div>';
            return;
        }
        const d = json.data;
        const hd = d.header || {};
        const rr = d.reconciliation || {};
        codeEl.textContent = rr.reconciliation_code || hd.ticket_code;
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const bCls = rr.result === 'Khớp dữ liệu' ? 'bg-success' : 'bg-danger';

        const renderReqOrdRows = (items) => (items || []).map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const q = Number(it.quantity || 0), p = Number(it.unit_price || 0);
            return `<tr>
                <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:40px;height:40px;object-fit:contain;"></td>
                <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                <td class="small">${esc(it.brand)}</td>
                <td class="text-start">${esc(it.product_name)}</td>
                <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                <td class="fw-bold text-info">${q}</td>
                <td class="text-end small">${p.toLocaleString('vi-VN')} đ</td>
                <td class="text-end fw-bold text-warning">${(q * p).toLocaleString('vi-VN')} đ</td>
            </tr>`;
        }).join('');

        const renderRecRows = (items) => (items || []).map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const exp = Number(it.expected_qty || 0), act = Number(it.actual_qty || 0), diff = act - exp;
            return `<tr>
                <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:40px;height:40px;object-fit:contain;"></td>
                <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                <td class="small">${esc(it.brand)}</td>
                <td class="text-start">${esc(it.product_name)}</td>
                <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                <td class="fw-bold">${exp}</td>
                <td class="fw-bold ${diff !== 0 ? 'text-danger' : 'text-info'}">${act}</td>
                <td>${diff === 0 ? '<span class="badge bg-success">Khớp</span>' : `<span class="badge bg-danger">${diff > 0 ? '+' + diff : diff}</span>`}</td>
            </tr>`;
        }).join('');

        bodyEl.innerHTML = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Mã đối soát:</strong> <span class="text-warning fw-bold">${esc(rr.reconciliation_code || '-')}</span></div>
                    <div class="col-md-4"><strong>Phiếu nhập:</strong> ${esc(hd.ticket_code)}</div>
                    <div class="col-md-4"><strong>Kết quả:</strong> <span class="badge ${bCls}">${esc(rr.result || '-')}</span></div>
                    <div class="col-md-4"><strong>Phiếu đề nghị:</strong> ${esc(hd.request_code || '-')}</div>
                    <div class="col-md-4"><strong>Đơn mua hàng:</strong> ${esc(hd.order_code || '-')}</div>
                    <div class="col-md-4"><strong>Biên bản nhập:</strong> ${esc(hd.record_code || '-')}</div>
                    <div class="col-md-4"><strong>Kế toán đối soát:</strong> ${esc(rr.reconciled_by_name || '-')}</div>
                    <div class="col-md-8"><strong>Ghi chú:</strong> ${esc(rr.note || '-')}</div>
                </div>
            </div>

            <h6 class="fw-bold text-info mt-3 mb-2">1. Phiếu đề nghị nhập (${esc(hd.request_code || '-')})</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="56">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th>SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
                    <tbody>${renderReqOrdRows(d.request_items)}</tbody>
                </table>
            </div>

            <h6 class="fw-bold text-success mt-3 mb-2">2. Đơn mua hàng (${esc(hd.order_code || '-')})</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="56">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th>SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
                    <tbody>${renderReqOrdRows(d.order_items)}</tbody>
                </table>
            </div>

            <h6 class="fw-bold text-warning mt-3 mb-2">3. Biên bản nhập kho (${esc(hd.record_code || '-')})</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="56">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th>SL yêu cầu</th><th>SL thực nhập</th><th>Chênh lệch</th></tr></thead>
                    <tbody>${renderRecRows(d.record_items)}</tbody>
                </table>
            </div>
        `;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ!</div>';
    }
};
</script>
