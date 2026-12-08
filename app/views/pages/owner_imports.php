<?php
// app/views/pages/owner_imports.php
include __DIR__ . '/../layouts/topbar.php';
$tickets = $tickets ?? [];
$pending_counts = $pending_counts ?? ['import' => 0];
$filter_status = $filter_status ?? '';
$search = $search ?? '';
$from_date = $from_date ?? date('Y-m-01');
$to_date = $to_date ?? date('Y-m-d');
$req_type = strtoupper($req_type ?? ($_GET['req_type'] ?? 'IMPORT'));
$isExportApprove = ($req_type === 'EXPORT');

// Phiếu đề nghị hiển thị 4 trạng thái: Chờ duyệt, Đang xử lý, Từ chối duyệt, Đã duyệt
$reqBadgeMap = [
    'Chờ duyệt'     => 'bg-warning text-dark',
    'Đang xử lý'    => 'bg-info text-dark',
    'Từ chối duyệt' => 'bg-danger',
    'Đã duyệt'      => 'bg-success',
];
// Chuẩn hóa trạng thái hiển thị cho Phiếu đề nghị
$tickets = array_values(array_filter($tickets, function ($t) use ($filter_status) {
    if (!empty($t['parent_ticket_id'])) return false;
    $dispStatus = in_array($t['status'], ['Chờ duyệt', 'Đang xử lý', 'Từ chối duyệt'], true) ? $t['status'] : 'Đã duyệt';
    return $filter_status === '' || $dispStatus === $filter_status;
}));
$badgeMap = $reqBadgeMap;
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
                <i class="fas fa-clipboard-check me-2"></i><?= $isExportApprove ? 'DUYỆT PHIẾU ĐỀ NGHỊ XUẤT' : 'DUYỆT PHIẾU ĐỀ NGHỊ NHẬP' ?>
                <?php if (!$isExportApprove): ?>
                    <span id="badge-tab-import" class="badge rounded-pill bg-danger ms-1 <?= ($pending_counts['import'] ?? 0) > 0 ? '' : 'd-none' ?>" title="Có phiếu đề nghị chờ duyệt">!</span>
                <?php endif; ?>
            </h4>
            <small class="text-muted"><?= $isExportApprove ? 'Chủ cửa hàng xem và phê duyệt các Phiếu đề nghị xuất hàng.' : 'Chủ cửa hàng xem và phê duyệt các Phiếu đề nghị nhập hàng.' ?></small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="owner_imports">
            <input type="hidden" name="req_type" value="<?= htmlspecialchars($req_type) ?>">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 200px;" placeholder="Mã phiếu, nhà cung cấp..." value="<?= htmlspecialchars($search) ?>">
            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả trạng thái</option>
                <?php foreach (array_keys($badgeMap) as $st): ?>
                    <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>" title="Từ ngày">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>" title="Đến ngày">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=owner_imports" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã phiếu</th>
                            <th>Người tạo</th>
                            <th>Ngày tạo</th>
                            <th>Ngày duyệt</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tickets)): ?>
                            <tr><td colspan="6" class="py-4 text-muted">Chưa có phiếu nhập nào.</td></tr>
                        <?php else: foreach ($tickets as $t):
                            $reqDisplayStatus = in_array($t['status'], ['Chờ duyệt', 'Đang xử lý', 'Từ chối duyệt'], true) ? $t['status'] : 'Đã duyệt';
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <?php if ($reqDisplayStatus === 'Chờ duyệt'): ?>
                                        <span class="badge rounded-pill bg-danger me-1" title="Chờ duyệt">!</span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($t['request_code'] ?: $t['ticket_code']) ?>
                                </td>
                                <td class="fw-semibold"><?= htmlspecialchars($t['manager_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>
                                <td class="small text-muted"><?= !empty($t['approved_at']) ? date('d/m/Y H:i', strtotime($t['approved_at'])) : '-' ?></td>
                                <td><span class="badge <?= $reqBadgeMap[$reqDisplayStatus] ?? 'bg-secondary' ?>"><?= htmlspecialchars($reqDisplayStatus) ?></span></td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openOwnerReviewModal(<?= (int)$t['ticket_id'] ?>)">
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

<!-- POPUP DUYỆT PHIẾU ĐỀ NGHỊ CỦA CHỦ CỬA HÀNG (GLASSMORPHISM TRONG SUỐT) -->
<style>
    #ownerReviewModal .modal-content {
        background: rgba(20, 22, 26, 0.82) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.45);
    }
    #ownerReviewModal .modal-header {
        background: rgba(0, 0, 0, 0.35) !important;
        border-bottom: 1px solid rgba(255, 255, 255, 0.15) !important;
    }
    #ownerReviewModal .modal-body,
    #ownerReviewModal .modal-body td,
    #ownerReviewModal .modal-body div,
    #ownerReviewModal .modal-body label,
    #ownerReviewModal .modal-body a {
        color: #f8f9fa !important;
    }
    #ownerReviewModal .modal-body .bg-light {
        background: rgba(255, 255, 255, 0.08) !important;
        border-color: rgba(255, 255, 255, 0.18) !important;
    }
    #ownerReviewModal .modal-body .table {
        color: #ffffff !important;
        --bs-table-bg: transparent;
        --bs-table-border-color: rgba(255, 255, 255, 0.18);
    }
    #ownerReviewModal .modal-body thead th {
        background: rgba(0, 0, 0, 0.45) !important;
        color: #ffffff !important;
    }
    #ownerReviewModal .modal-body .badge.bg-light {
        background: rgba(255, 255, 255, 0.16) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.3) !important;
    }
    #ownerReviewModal .modal-body .badge.text-dark {
        color: #212529 !important;
    }
    #ownerReviewModal .modal-body .form-control {
        background: rgba(0, 0, 0, 0.35) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.28) !important;
    }
    #ownerReviewModal .modal-body .form-control::placeholder {
        color: rgba(255, 255, 255, 0.6) !important;
    }
</style>
<div class="modal fade" id="ownerReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-signature me-2"></i>Chi tiết phiếu đề nghị: <span id="owner_rv_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="owner_rv_body">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải dữ liệu...</div>
            </div>
        </div>
    </div>
</div>

<script>
window.openOwnerReviewModal = async function(ticketId) {
    const modalEl = document.getElementById('ownerReviewModal');
    const bodyEl = document.getElementById('owner_rv_body');
    const codeEl = document.getElementById('owner_rv_code');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + ticketId;
    bodyEl.innerHTML = '<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải dữ liệu...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&request_id=${ticketId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = `<div class="alert alert-danger">${json.message || 'Không thể tải dữ liệu.'}</div>`;
            return;
        }

        const d = json.data;
        const tk = d.ticket;
        codeEl.textContent = tk.ticket_code;
        const expBtn = document.getElementById('owner_rv_export_btn');
        if (expBtn) expBtn.href = `index.php?page=workflow_export_pdf&ticket_id=${tk.ticket_id}`;
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDt = raw => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
        };
        const canReview = !tk.parent_ticket_id && (tk.status === 'Chờ duyệt' || tk.status === 'Đang xử lý');
        const reqDispStatus = (tk.status === 'Chờ duyệt' || tk.status === 'Đang xử lý' || tk.status === 'Từ chối duyệt') ? tk.status : 'Đã duyệt';
        const statusBadgeMap = {
            'Chờ duyệt':     'bg-warning text-dark',
            'Đang xử lý':    'bg-info text-dark',
            'Từ chối duyệt': 'bg-danger',
            'Đã duyệt':      'bg-success'
        };
        const statusBadgeClass = statusBadgeMap[reqDispStatus] || 'bg-secondary';

        // Khu vực 1: Thông tin chi tiết phiếu đề nghị
        let html = `
            <div class="p-3 rounded border bg-light mb-3 small">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Mã phiếu đề nghị:</strong> ${esc(tk.request_code || tk.ticket_code)}</div>
                    <div class="col-md-4"><strong>Người duyệt:</strong> ${esc(tk.approved_by_name || '-')}</div>
                    <div class="col-md-4"><strong>Trạng thái:</strong> <span class="badge ${statusBadgeClass}">${esc(reqDispStatus)}</span></div>
                    <div class="col-md-4"><strong>Ngày tạo:</strong> ${esc(fmtDt(tk.created_at))}</div>
                    <div class="col-md-4"><strong>Người tạo:</strong> ${esc(tk.manager_name || '-')}</div>
                    <div class="col-md-4"><strong>Ghi chú:</strong> ${esc(tk.note || '-')}</div>
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle text-center mb-0">
                    <thead class="table-dark">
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
                        ${(() => {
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
                                        <td><span class="badge bg-light border">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                                        <td class="fw-bold text-info">${qty}</td>
                                        <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                                        <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
                                    </tr>
                                `;
                            }).join('');
                            return rowsHtml + `
                                <tr style="background: rgba(0,0,0,0.35);">
                                    <td colspan="7" class="text-end fw-bold">TỔNG TIỀN:</td>
                                    <td class="text-end fw-bold text-warning">${grandTotal.toLocaleString('vi-VN')} đ</td>
                                </tr>
                            `;
                        })()}
                    </tbody>
                </table>
            </div>
        `;

        // Chỉ hiển thị khung Hóa đơn nhà cung cấp khi đã có file đính kèm
        const invoiceDocs = (d.documents || []).filter(doc => doc.document_type === 'HOA_DON_NHAP_HANG');
        if (invoiceDocs.length > 0) {
            html += `
                <div class="p-2 px-3 rounded border bg-light mb-3 small">
                    <strong class="text-info d-block mb-1"><i class="fas fa-file-invoice me-1"></i>Hóa đơn nhà cung cấp:</strong>
                    ${invoiceDocs.map(doc => `
                        <div class="mt-1">
                            <a href="${esc(doc.file_path)}" target="_blank" class="fw-bold text-warning text-decoration-none">
                                <i class="fas fa-paperclip me-1"></i>${esc(doc.file_name)}
                            </a>
                        </div>
                    `).join('')}
                </div>
            `;
        }

        // Khu vực 2: Ghi chú / Lý do + Nút Xuất PDF / Không duyệt / Duyệt
        const exportPdfUrl = `index.php?page=workflow_export_pdf&ticket_id=${tk.ticket_id}`;
        window.__ownerInsufficientStockMsg = '';
        window.__ownerAutoRejectNote = '';
        if (canReview && String(tk.request_type || '').toUpperCase() === 'EXPORT') {
            const badItem = (d.details || []).find(it => Number(it.quantity || 0) > Number(it.available_stock || 0));
            if (badItem) {
                window.__ownerInsufficientStockMsg = `Tồn kho sản phẩm ${badItem.product_name || ''} (${badItem.sku || 'N/A'}) không đủ, không thể duyệt phiếu này, vui lòng từ chối phiếu đề nghị này`;
                window.__ownerAutoRejectNote = 'Tồn kho không đủ';
            }
        } else if (canReview && String(tk.request_type || 'IMPORT').toUpperCase() === 'IMPORT') {
            const totalReqQty = (d.details || []).reduce((sum, it) => sum + Number(it.quantity || 0), 0);
            const cap = d.warehouse_capacity || {};
            if (Number(cap.total_capacity || 0) > 0 && totalReqQty > Number(cap.remaining_capacity || 0)) {
                window.__ownerInsufficientStockMsg = 'Số lượng đề nghị nhập vượt sức chứa kho, vui lòng từ chối phiếu đề nghị này';
                window.__ownerAutoRejectNote = 'Số lượng đề nghị nhập vượt sức chứa kho';
            }
        }
        const isApproveBlocked = !!window.__ownerInsufficientStockMsg;
        if (canReview) {
            html += `
                ${isApproveBlocked ? `<div class="alert py-2 small fw-bold mb-3" style="background:#dc3545 !important; color:#ffffff !important; border:none;"><i class="fas fa-exclamation-triangle me-1"></i>${esc(window.__ownerInsufficientStockMsg)}</div>` : ''}
                <form id="ownerDecisionForm" method="POST" action="index.php?page=workflow_owner_approve" class="p-3 rounded border border-primary bg-light">
                    <input type="hidden" name="ticket_id" value="${tk.ticket_id}">
                    <input type="hidden" name="req_type" value="${esc(tk.request_type || <?= json_encode($req_type) ?>)}">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark">Ghi chú / Lý do (nếu không duyệt)</label>
                        <textarea name="note" id="owner_decision_note" class="form-control" rows="2" placeholder="Nhập ghi chú phê duyệt hoặc lý do không duyệt...">${isApproveBlocked ? esc(window.__ownerAutoRejectNote) : ''}</textarea>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="${exportPdfUrl}" target="_blank" class="btn btn-outline-light fw-bold px-3" style="background: transparent;">
                            <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                        </a>
                        <button type="button" class="btn btn-outline-danger fw-bold px-4" onclick="submitOwnerDecision('reject')">
                            <i class="fas fa-times me-1"></i>Không duyệt
                        </button>
                        <button type="button" id="btn_owner_approve" class="btn btn-success fw-bold px-4 ${isApproveBlocked ? 'opacity-50' : ''}" ${isApproveBlocked ? 'aria-disabled="true" style="cursor:not-allowed;"' : ''} onclick="submitOwnerDecision('approve')">
                            <i class="fas fa-check me-1"></i>Duyệt
                        </button>
                    </div>
                </form>
            `;
        } else {
            html += `
                <div class="d-flex justify-content-end mt-2">
                    <a href="${exportPdfUrl}" target="_blank" class="btn btn-outline-light fw-bold px-3" style="background: transparent;">
                        <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                    </a>
                </div>
            `;
        }

        bodyEl.innerHTML = html;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ khi tải chi tiết phiếu.</div>';
    }
};

window.submitOwnerDecision = function(action) {
    const form = document.getElementById('ownerDecisionForm');
    const fileInput = document.getElementById('owner_invoice_file');
    const noteEl = document.getElementById('owner_decision_note');
    if (!form) return;

    if (action === 'approve') {
        if (window.__ownerInsufficientStockMsg) {
            alert(window.__ownerInsufficientStockMsg);
            return;
        }
        form.action = 'index.php?page=workflow_owner_approve';
        form.submit();
    } else {
        if (!confirm('Bạn có chắc chắn KHÔNG DUYỆT phiếu đề nghị này?')) return;
        // Chuyển tên field note -> reason cho endpoint reject
        if (noteEl) {
            if (window.__ownerAutoRejectNote && noteEl.value.trim() === '') {
                noteEl.value = window.__ownerAutoRejectNote;
            }
            noteEl.name = 'reason';
        }
        form.action = 'index.php?page=workflow_owner_reject';
        form.submit();
    }
};

// Đồng bộ trạng thái real-time qua Pusher không cần F5
document.addEventListener('DOMContentLoaded', function() {
    if (typeof Pusher !== 'undefined' && typeof PUSHER_CONFIG !== 'undefined' && PUSHER_CONFIG.key) {
        const p = new Pusher(PUSHER_CONFIG.key, { cluster: PUSHER_CONFIG.cluster || 'ap1', forceTLS: true });
        const ch = p.subscribe('warehouse-channel');
        ch.bind('workflow-updated', function(data) {
            if (data && data.action === 'owner_reviewing') return;
            const curReqType = <?= json_encode($req_type) ?>;
            if (data && data.action === 'import_created') {
                const incomingType = (data.req_type || 'IMPORT').toUpperCase();
                if (incomingType !== curReqType) return;
                const b = document.getElementById('badge-tab-import');
                if (b) b.classList.remove('d-none');
            }
            // Nếu không đang mở modal thì tự động làm mới danh sách
            if (!document.querySelector('.modal.show')) {
                window.location.reload();
            }
        });
    }
});
</script>
