<?php
// app/views/pages/purchase_invoices.php
include __DIR__ . '/../layouts/topbar.php';
$invoices = $invoices ?? [];
$search = $search ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
?>
<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-file-invoice-dollar me-2"></i>QUẢN LÝ CHỨNG TỪ — HÓA ĐƠN MUA HÀNG</h4>
            <small class="text-muted">Danh sách hóa đơn mua hàng được đính kèm khi lập biên bản nhập kho.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="purchase_invoices">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;" placeholder="Mã hóa đơn, phiếu nhập, đơn hàng..." value="<?= htmlspecialchars($search) ?>">
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>" title="Từ ngày">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>" title="Đến ngày">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=purchase_invoices" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã hóa đơn</th>
                            <th>Phiếu nhập</th>
                            <th>Đơn mua hàng</th>
                            <th>Nhà cung cấp</th>
                            <th class="text-start">Tệp hóa đơn</th>
                            <th>Người tải lên</th>
                            <th>Ngày tải lên</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invoices)): ?>
                            <tr><td colspan="8" class="py-4 text-muted">Chưa có hóa đơn mua hàng nào.</td></tr>
                        <?php else: foreach ($invoices as $inv): ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($inv['document_code'] ?: ('HD-' . $inv['document_id'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($inv['ticket_code']) ?></td>
                                <td class="small fw-semibold"><?= htmlspecialchars($inv['order_code'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($inv['supplier_name'] ?: '-') ?></td>
                                <td class="text-start small"><?= htmlspecialchars($inv['file_name']) ?></td>
                                <td><?= htmlspecialchars($inv['uploaded_by_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($inv['uploaded_at'])) ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3"
                                        onclick='openInvoiceModal(<?= htmlspecialchars(json_encode($inv), ENT_QUOTES, "UTF-8") ?>)'>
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

<!-- POPUP XEM CHI TIẾT HÓA ĐƠN MUA HÀNG (GLASSMORPHISM) -->
<style>
    #invoiceDetailModal .modal-content {
        background: rgba(20, 22, 26, 0.88) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #invoiceDetailModal .modal-header,
    #invoiceDetailModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #invoiceDetailModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #invoiceDetailModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="invoiceDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-invoice-dollar me-2 text-warning"></i>Chi tiết Hóa đơn mua hàng: <span id="inv_modal_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="inv_modal_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer justify-content-end flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <a id="inv_modal_file_chip" href="#" target="_blank" class="btn btn-sm btn-outline-info fw-bold text-decoration-none" style="background: rgba(255,255,255,0.08);">
                        <i class="fas fa-paperclip me-1"></i><span id="inv_modal_file_name">Tệp hóa đơn</span>
                    </a>
                    <!-- <a id="inv_modal_export_btn" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;">
                        <i class="fas fa-eye me-1"></i>Xem hóa đơn NCC
                    </a> -->
                </div>
                <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
window.openInvoiceModal = async function(inv) {
    const modalEl = document.getElementById('invoiceDetailModal');
    const bodyEl = document.getElementById('inv_modal_body');
    const codeEl = document.getElementById('inv_modal_code');
    const expBtn = document.getElementById('inv_modal_export_btn');
    const fileChip = document.getElementById('inv_modal_file_chip');
    const fileNameEl = document.getElementById('inv_modal_file_name');
    if (!modalEl || !bodyEl) return;

    const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    const fmtDt = raw => {
        if (!raw) return '-';
        const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
        return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
    };

    const code = inv.document_code || ('HD-' + inv.document_id);
    codeEl.textContent = code;
    if (fileChip) fileChip.href = inv.file_path || '#';
    if (fileNameEl) fileNameEl.textContent = inv.file_name || 'Tệp hóa đơn';
    if (expBtn) {
        expBtn.href = inv.file_path || '#';
        expBtn.setAttribute('download', inv.file_name || (code + '.file'));
    }

    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải chi tiết sản phẩm...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&ticket_id=${inv.ticket_id}`);
        const json = await res.json();
        const details = (json.status === 'success' && json.data && json.data.details) ? json.data.details : [];

        let grandTotal = 0;
        const rowsHtml = details.map(it => {
            const img = it.product_image ? `assets/img_product/${it.product_image}` : 'assets/images/placeholder.png';
            const unit = Number(it.import_price || 0);
            const qty = Number(it.processed_qty || it.quantity || 0);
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
                        <div><strong>Mã hóa đơn:</strong> <span class="text-warning fw-bold">${esc(code)}</span></div>
                        <div><strong>Mã đơn mua:</strong> ${esc(inv.order_code || '-')}</div>
                        <div><strong>Mã phiếu nhập:</strong> ${esc(inv.ticket_code || '-')}</div>
                        <div><strong>Ngày nhận:</strong> ${esc(fmtDt(inv.received_at || inv.uploaded_at))}</div>
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Người mua:</strong> ${esc(inv.buyer_unit || 'Cửa hàng Giày')}</div>
                        <div><strong>Địa chỉ:</strong> ${esc(inv.buyer_address || '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM')}</div>
                        <div><strong>Người nhận:</strong> ${esc(inv.staff_name || '-')}</div>
                        <div><strong>Người lập:</strong> ${esc(inv.uploaded_by_name || '-')}</div>
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Người giao:</strong> ${esc(inv.supplier_name || '-')}</div>
                        <div><strong>Địa chỉ:</strong> ${esc(inv.supplier_address || '-')}</div>
                        <div><strong>Ghi chú:</strong> ${esc(inv.note || '-')}</div>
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
                        ${rowsHtml || '<tr><td colspan="8" class="py-3 text-white-50">Không có chi tiết sản phẩm.</td></tr>'}
                        <tr style="background: rgba(0,0,0,0.35);">
                            <td colspan="7" class="text-end fw-bold">TỔNG TIỀN HÓA ĐƠN:</td>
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
