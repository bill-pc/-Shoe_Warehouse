<?php
// app/views/pages/accountant_reconcile.php
include __DIR__ . '/../layouts/topbar.php';
$tickets = $tickets ?? [];
$search = $search ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
?>
<div class="container-fluid mt-4 mb-5">
    <?php if (!empty($_SESSION['success'])): ?>
        <script>window.addEventListener('load', () => setTimeout(() => alert(<?= json_encode($_SESSION['success']) ?>), 150));</script>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
        <script>window.addEventListener('load', () => setTimeout(() => alert(<?= json_encode($_SESSION['error']) ?>), 150));</script>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- TIÊU ĐỀ + BỘ LỌC THEO NGÀY, MÃ PHIẾU NHẬP HOẶC ĐƠN HÀNG -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-balance-scale me-2"></i>ĐỐI SOÁT CHỨNG TỪ NHẬP KHO</h4>
            <small class="text-muted">Danh sách các phiếu đối soát chứng từ nhập kho (Phiếu đề nghị — Đơn mua hàng — Biên bản nhập kho).</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="accountant_reconcile">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;" placeholder="Mã phiếu nhập, đơn mua hàng..." value="<?= htmlspecialchars($search) ?>">
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>" title="Từ ngày">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>" title="Đến ngày">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=accountant_reconcile" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <?php
    $pendingTickets = array_values(array_filter($tickets, fn($t) => empty($t['reconciliation_id'])));
    $doneTickets = array_values(array_filter($tickets, fn($t) => !empty($t['reconciliation_id'])));
    ?>

    <!-- KHU VỰC 1: DANH SÁCH PHIẾU CẦN ĐỐI SOÁT -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white fw-bold small py-2">
            <i class="fas fa-hourglass-half me-1 text-warning"></i>PHIẾU CẦN ĐỐI SOÁT (<?= count($pendingTickets) ?>)
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-light">
                        <tr>
                            <th class="text-start ps-3">Phiếu nhập</th>
                            <th>Phiếu đề nghị</th>
                            <th>Đơn mua hàng</th>
                            <th>Biên bản nhập</th>
                            <th>Nhà cung cấp</th>
                            <th>Ngày xác nhận</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pendingTickets)): ?>
                            <tr><td colspan="8" class="py-4 text-muted">Không có phiếu nào đang chờ đối soát.</td></tr>
                        <?php else: foreach ($pendingTickets as $t):
                            $dtShow = !empty($t['confirmed_at']) ? date('d/m/Y H:i', strtotime($t['confirmed_at'])) : (!empty($t['completed_at']) ? date('d/m/Y H:i', strtotime($t['completed_at'])) : '-');
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($t['ticket_code']) ?></td>
                                <td class="small"><?= htmlspecialchars($t['request_code'] ?: '-') ?></td>
                                <td class="small fw-semibold"><?= htmlspecialchars($t['order_code'] ?: '-') ?></td>
                                <td class="small fw-semibold"><?= htmlspecialchars($t['record_code'] ?: '-') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($t['supplier_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= $dtShow ?></td>
                                <td><span class="badge bg-warning text-dark">Chờ đối soát</span></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openAccReconcileModal(<?= (int)$t['ticket_id'] ?>)">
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

    <!-- KHU VỰC 2: DANH SÁCH PHIẾU ĐÃ ĐỐI SOÁT -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-success text-white fw-bold small py-2">
            <i class="fas fa-check-circle me-1"></i>PHIẾU ĐÃ ĐỐI SOÁT (<?= count($doneTickets) ?>)
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-light">
                        <tr>
                            <th class="text-start ps-3">Mã phiếu đối soát</th>
                            <th>Phiếu nhập</th>
                            <th>Đơn mua hàng</th>
                            <th>Biên bản nhập</th>
                            <th>Nhà cung cấp</th>
                            <th>Ngày đối soát</th>
                            <th>Kết quả</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($doneTickets)): ?>
                            <tr><td colspan="9" class="py-4 text-muted">Chưa có phiếu nào đã đối soát.</td></tr>
                        <?php else: foreach ($doneTickets as $t):
                            $rrCls = $t['reconcile_result'] === 'Khớp dữ liệu' ? 'bg-success' : 'bg-danger';
                            $dtDone = !empty($t['reconciled_at']) ? date('d/m/Y H:i', strtotime($t['reconciled_at'])) : '-';
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($t['reconciliation_code'] ?: ('#' . $t['reconciliation_id'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($t['ticket_code']) ?></td>
                                <td class="small"><?= htmlspecialchars($t['order_code'] ?: '-') ?></td>
                                <td class="small"><?= htmlspecialchars($t['record_code'] ?: '-') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($t['supplier_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= $dtDone ?></td>
                                <td><span class="badge <?= $rrCls ?>"><?= htmlspecialchars($t['reconcile_result']) ?></span></td>
                                <td><span class="badge bg-success">Hoàn thành</span></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openAccReconcileModal(<?= (int)$t['ticket_id'] ?>)">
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

<!-- POPUP ĐỐI SOÁT CHỨNG TỪ CỦA KẾ TOÁN (GLASSMORPHISM) -->
<style>
    #accReconcileModal .modal-content {
        background: rgba(20, 22, 26, 0.88) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #accReconcileModal .modal-header,
    #accReconcileModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #accReconcileModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #accReconcileModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="accReconcileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-balance-scale me-2 text-warning"></i>Đối soát chứng từ: <span id="acc_rec_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="accReconcileForm" method="POST" action="index.php?page=workflow_save_reconciliation" enctype="multipart/form-data" onsubmit="return validateAccReconcileSubmit(this);">
                <input type="hidden" name="ticket_id" id="acc_rec_ticket_id" value="">
                <div class="modal-body" id="acc_rec_body" style="max-height: 74vh; overflow-y: auto;">
                    <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <a id="acc_rec_pdf_btn" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;">
                        <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                    </a>
                    <div class="d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-success fw-bold px-4" style="background: transparent;">
                            <i class="fas fa-check me-1"></i>Xác nhận
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.openAccReconcileModal = async function(ticketId) {
    const modalEl = document.getElementById('accReconcileModal');
    const bodyEl = document.getElementById('acc_rec_body');
    const codeEl = document.getElementById('acc_rec_code');
    const tidInput = document.getElementById('acc_rec_ticket_id');
    const pdfBtn = document.getElementById('acc_rec_pdf_btn');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + ticketId;
    if (tidInput) tidInput.value = ticketId;
    if (pdfBtn) pdfBtn.href = `index.php?page=workflow_export_reconciliation_pdf&ticket_id=${ticketId}`;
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
        const inv = d.invoice || null;
        codeEl.textContent = hd.ticket_code || ('#' + ticketId);
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');

        const renderReqOrdRows = (items) => {
            let sumQty = 0, sumAmt = 0;
            const rows = (items || []).map(it => {
                const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
                const q = Number(it.quantity || 0), p = Number(it.unit_price || 0), sub = q * p;
                sumQty += q; sumAmt += sub;
                return `<tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:40px;height:40px;object-fit:contain;"></td>
                    <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                    <td class="small">${esc(it.brand)}</td>
                    <td class="text-start">${esc(it.product_name)}</td>
                    <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold text-info">${q}</td>
                    <td class="text-end small">${p.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
                </tr>`;
            }).join('');
            return rows + `<tr style="background:rgba(0,0,0,0.35);"><td colspan="5" class="text-end fw-bold">TỔNG:</td><td class="fw-bold text-info">${sumQty}</td><td></td><td class="text-end fw-bold text-warning">${sumAmt.toLocaleString('vi-VN')} đ</td></tr>`;
        };

        const renderRecRows = (items) => {
            let sumExp = 0, sumAct = 0;
            const rows = (items || []).map(it => {
                const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
                const exp = Number(it.expected_qty || 0), act = Number(it.actual_qty || 0), diff = act - exp;
                sumExp += exp; sumAct += act;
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
            return rows + `<tr style="background:rgba(0,0,0,0.35);"><td colspan="5" class="text-end fw-bold">TỔNG:</td><td class="fw-bold">${sumExp}</td><td class="fw-bold text-warning">${sumAct}</td><td>${sumAct === sumExp ? '<span class="badge bg-success">Khớp</span>' : `<span class="badge bg-danger">${sumAct - sumExp}</span>`}</td></tr>`;
        };

        const renderAccCheckRows = (items) => {
            let sumExp = 0;
            const rows = (items || []).map((it, idx) => {
                const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
                const exp = Number(it.expected_qty ?? it.quantity ?? 0);
                const empAct = Number(it.actual_qty ?? exp);
                sumExp += exp;
                return `<tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:40px;height:40px;object-fit:contain;"></td>
                    <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                    <td class="small">${esc(it.brand)}</td>
                    <td class="text-start">${esc(it.product_name)}</td>
                    <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold">${exp}</td>
                    <td>
                        <input type="number" min="0" step="1" name="acc_actual_qty[${it.variant_id}]"
                            class="form-control form-control-sm bg-dark text-white text-center fw-bold border-secondary acc-check-input"
                            data-expected="${exp}" data-emp-actual="${empAct}" data-idx="${idx}"
                            placeholder="Nhập SL" required oninput="recalcAccCheck()">
                    </td>
                    <td id="acc_diff_cell_${idx}"><span class="badge bg-secondary">Chưa nhập</span></td>
                </tr>`;
            }).join('');
            return rows + `<tr style="background:rgba(0,0,0,0.35);"><td colspan="5" class="text-end fw-bold">TỔNG:</td><td class="fw-bold">${sumExp}</td><td class="fw-bold text-warning" id="acc_sum_actual">0</td><td id="acc_sum_diff"><span class="badge bg-secondary">-</span></td></tr>`;
        };

        window.__accReconHasDiff = (d.record_items || []).some(it => Number(it.actual_qty || 0) !== Number(it.expected_qty || 0));
        const isMatch = rr.result === 'Khớp dữ liệu';
        const isMismatch = rr.result === 'Không khớp dữ liệu';
        const checkSourceItems = (d.record_items && d.record_items.length > 0) ? d.record_items : (d.order_items || []);

        bodyEl.innerHTML = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Phiếu nhập:</strong> <span class="text-warning fw-bold">${esc(hd.ticket_code)}</span></div>
                    <div class="col-md-4"><strong>Đơn mua hàng:</strong> ${esc(hd.order_code || '-')}</div>
                    <div class="col-md-4"><strong>Phiếu đề nghị:</strong> ${esc(hd.request_code || '-')}</div>
                    <div class="col-md-4"><strong>Biên bản nhập:</strong> ${esc(hd.record_code || '-')}</div>
                    <div class="col-md-8"><strong>NV kiểm nhập:</strong> ${esc(hd.staff_name || '-')}</div>
                </div>
            </div>

            <h6 class="fw-bold text-success mt-2 mb-2">1. Đơn mua hàng (${esc(hd.order_code || '-')})</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="54">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th>SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
                    <tbody>${renderReqOrdRows(d.order_items)}</tbody>
                </table>
            </div>

            <h6 class="fw-bold text-warning mt-2 mb-2">2. Biên bản nhập kho của nhân viên (${esc(hd.record_code || '-')})</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="54">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th>SL yêu cầu</th><th>SL thực nhập</th><th>Chênh lệch</th></tr></thead>
                    <tbody>${renderRecRows(d.record_items)}</tbody>
                </table>
            </div>

            <h6 class="fw-bold text-info mt-2 mb-2">3. Kiểm tra lại của Kế toán tại kho</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead><tr><th width="54">Ảnh</th><th>SKU</th><th>Hãng</th><th class="text-start">Tên SP</th><th>Biến thể</th><th width="95">SL yêu cầu</th><th width="120">SL thực tế tại kho</th><th width="95">Chênh lệch</th></tr></thead>
                    <tbody>${renderAccCheckRows(checkSourceItems)}</tbody>
                </table>
            </div>

            <div class="p-3 rounded mb-3" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.2);">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-warning small mb-1">
                            <i class="fas fa-upload me-1"></i>4. Tải lên Hóa đơn mua hàng (Ảnh / Word / PDF / Excel)
                        </label>
                        <input type="file" name="invoice_file" class="form-control form-control-sm bg-dark text-white border-secondary" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx" ${inv ? '' : 'required'}>
                        ${inv ? `<div class="small mt-1">Đã tải lên: <a href="${esc(inv.file_path)}" target="_blank" class="text-info fw-bold text-decoration-none"><i class="fas fa-paperclip me-1"></i>${esc(inv.file_name)}</a></div>` : '<div class="small text-white-50 mt-1">Hóa đơn sẽ được tự động lưu vào Quản lý chứng từ → Hóa đơn mua hàng.</div>'}
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-white small mb-1">5. Kết quả đối chiếu dữ liệu <span class="text-danger">*</span></label>
                        <div class="pt-1">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="result" id="pop_res_match" value="Khớp dữ liệu" ${isMatch ? 'checked' : ''} required>
                                <label class="form-check-label fw-bold text-success" for="pop_res_match">Khớp dữ liệu</label>
                            </div>
                            <div class="form-check form-check-inline ms-3">
                                <input class="form-check-input" type="radio" name="result" id="pop_res_mismatch" value="Không khớp dữ liệu" ${isMismatch ? 'checked' : ''} required>
                                <label class="form-check-label fw-bold text-danger" for="pop_res_mismatch">Không khớp dữ liệu</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-bold text-white small mb-1">6. Ghi chú đối chiếu</label>
                        <textarea name="note" class="form-control form-control-sm bg-dark text-white border-secondary" rows="2" placeholder="Nhập ghi chú đối chiếu chứng từ...">${esc(rr.note || '')}</textarea>
                    </div>
                </div>
            </div>
        `;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ!</div>';
    }
};

window.recalcAccCheck = function() {
    const inputs = document.querySelectorAll('#accReconcileModal .acc-check-input');
    if (!inputs.length) return;
    let allFilled = true;
    let hasDiff = false;
    let sumExp = 0;
    let sumAct = 0;

    inputs.forEach(inp => {
        const exp = Number(inp.dataset.expected || 0);
        const empAct = Number(inp.dataset.empActual || 0);
        const idx = inp.dataset.idx;
        const cell = document.getElementById('acc_diff_cell_' + idx);
        sumExp += exp;

        if (inp.value === '') {
            allFilled = false;
            if (cell) cell.innerHTML = '<span class="badge bg-secondary">Chưa nhập</span>';
            return;
        }
        const act = Number(inp.value);
        sumAct += act;
        const diff = act - exp;
        if (diff !== 0 || act !== empAct) {
            hasDiff = true;
        }
        if (cell) {
            cell.innerHTML = (diff === 0 && act === empAct)
                ? '<span class="badge bg-success">Khớp</span>'
                : `<span class="badge bg-danger">${diff === 0 ? 'Lệch BB' : (diff > 0 ? '+' + diff : diff)}</span>`;
        }
    });

    const sumActEl = document.getElementById('acc_sum_actual');
    const sumDiffEl = document.getElementById('acc_sum_diff');
    if (sumActEl) sumActEl.textContent = sumAct;
    if (sumDiffEl) {
        if (!allFilled) {
            sumDiffEl.innerHTML = '<span class="badge bg-secondary">-</span>';
        } else {
            sumDiffEl.innerHTML = !hasDiff
                ? '<span class="badge bg-success">Khớp</span>'
                : `<span class="badge bg-danger">${sumAct - sumExp}</span>`;
        }
    }

    if (allFilled) {
        window.__accReconHasDiff = hasDiff;
        const radioMatch = document.getElementById('pop_res_match');
        const radioMismatch = document.getElementById('pop_res_mismatch');
        if (hasDiff && radioMismatch) {
            radioMismatch.checked = true;
        } else if (!hasDiff && radioMatch) {
            radioMatch.checked = true;
        }
    }
};

window.validateAccReconcileSubmit = function(form) {
    const checked = form.querySelector('input[name="result"]:checked');
    if (!checked) return true;
    if (window.__accReconHasDiff && checked.value === 'Khớp dữ liệu') {
        alert('⚠️ Cảnh báo: Hệ thống ghi nhận Biên bản nhập kho CÓ CHÊNH LỆCH số lượng so với yêu cầu! Vui lòng kiểm tra lại và chọn "Không khớp dữ liệu".');
        return false;
    }
    if (!window.__accReconHasDiff && checked.value === 'Không khớp dữ liệu') {
        return confirm('Hệ thống ghi nhận số lượng thực nhập đang KHỚP hoàn toàn. Bạn vẫn chắc chắn muốn chọn "Không khớp dữ liệu"?');
    }
    return true;
};
</script>
