<?php
// app/views/pages/partials/workflow_detail_modal.php
?>
<style>
    #workflowDetailModal .modal-content {
        background: rgba(20, 22, 26, 0.82) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.45);
    }
    #workflowDetailModal .modal-header,
    #workflowDetailModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #workflowDetailModal .modal-body,
    #workflowDetailModal .modal-body td,
    #workflowDetailModal .modal-body div,
    #workflowDetailModal .modal-body label,
    #workflowDetailModal .modal-body h6,
    #workflowDetailModal .modal-body a {
        color: #f8f9fa !important;
    }
    #workflowDetailModal .modal-body .bg-light,
    #workflowDetailModal .modal-body .bg-white {
        background: rgba(255, 255, 255, 0.08) !important;
        border-color: rgba(255, 255, 255, 0.18) !important;
    }
    #workflowDetailModal .modal-body .table {
        color: #ffffff !important;
        --bs-table-bg: transparent;
        --bs-table-border-color: rgba(255, 255, 255, 0.18);
    }
    #workflowDetailModal .modal-body thead th {
        background: rgba(0, 0, 0, 0.45) !important;
        color: #ffffff !important;
    }
    #workflowDetailModal .modal-body .badge.bg-light,
    #workflowDetailModal .modal-body .badge.bg-white {
        background: rgba(255, 255, 255, 0.16) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.3) !important;
    }
    #workflowDetailModal .modal-body .badge.text-dark {
        color: #212529 !important;
    }
    #workflowDetailModal .modal-body .form-control,
    #workflowDetailModal .modal-body .form-select {
        background: rgba(0, 0, 0, 0.35) !important;
        color: #ffffff !important;
        border-color: rgba(255, 255, 255, 0.28) !important;
    }
    #workflowDetailModal .modal-body .form-select option {
        background: #1f232a;
        color: #ffffff;
    }
</style>
<div class="modal fade" id="workflowDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-folder-open me-2"></i>Hồ sơ phiếu nhập: <span id="wf_modal_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="wf_modal_body">
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải hồ sơ phiếu...
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
window.openWorkflowDetailModal = async function(ticketId, enableReconcile = false) {
    const modalEl = document.getElementById('workflowDetailModal');
    const bodyEl = document.getElementById('wf_modal_body');
    const codeEl = document.getElementById('wf_modal_code');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + ticketId;
    bodyEl.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải hồ sơ phiếu...</div>';
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    try {
        const res = await fetch(`index.php?page=workflow_bundle_ajax&ticket_id=${ticketId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = `<div class="alert alert-danger">${json.message || 'Không thể tải dữ liệu.'}</div>`;
            return;
        }

        const d = json.data;
        const tk = d.ticket;
        codeEl.textContent = tk.ticket_code + (tk.parent_ticket_code ? ` (Nhập bù của ${tk.parent_ticket_code})` : '');

        const fmtMoney = v => Number(v || 0).toLocaleString('vi-VN') + ' đ';
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');

        // 1. Thông tin chung
        let html = `
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="p-3 rounded border bg-light h-100 small">
                        <div class="fw-bold text-uppercase text-primary mb-2">1. Thông tin phiếu nhập</div>
                        <div><strong>Mã phiếu:</strong> ${esc(tk.ticket_code)}</div>
                        ${tk.request_code && tk.request_code !== tk.ticket_code ? `<div><strong>Mã phiếu đề nghị gốc:</strong> <span class="text-warning fw-bold">${esc(tk.request_code)}</span></div>` : ''}
                        <div><strong>Nhà cung cấp:</strong> ${esc(tk.supplier_name || '-')}</div>
                        <div><strong>Người lập (Quản lý):</strong> ${esc(tk.manager_name || '-')}</div>
                        <div><strong>Người duyệt (Chủ cửa hàng):</strong> ${esc(tk.approved_by_name || '-')} ${tk.approved_at ? `(${esc(tk.approved_at)})` : ''}</div>
                        <div><strong>Nhân viên kho được giao:</strong> ${esc(tk.staff_name || '-')}</div>
                        <div><strong>Trạng thái hiện tại:</strong> <span class="badge bg-dark">${esc(tk.status)}</span></div>
                        ${tk.note ? `<div class="mt-1"><strong>Ghi chú:</strong> <span class="text-muted">${esc(tk.note)}</span></div>` : ''}
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 rounded border bg-light h-100 small">
                        <div class="fw-bold text-uppercase text-success mb-2">2. Chứng từ đính kèm &amp; Phiếu chi</div>
                        <div class="mb-2">
                            <strong>Chứng từ (Hóa đơn / Chuyển khoản):</strong>
                            ${d.documents.length === 0 ? '<div class="text-muted">Chưa có chứng từ đính kèm.</div>' : d.documents.map(doc => `
                                <div class="mt-1">
                                    <span class="badge bg-secondary">${esc(doc.document_type)}</span>
                                    <a href="${esc(doc.file_path)}" target="_blank" class="fw-bold text-decoration-none ms-1">
                                        <i class="fas fa-paperclip"></i> ${esc(doc.file_name)}
                                    </a>
                                    <span class="text-muted">(${esc(doc.uploaded_by_name || '')})</span>
                                </div>
                            `).join('')}
                        </div>
                        <hr class="my-2">
                        <div>
                            <strong>Phiếu chi tiền (Công nợ):</strong>
                            ${d.payments.length === 0 ? '<div class="text-muted">Chưa lập phiếu chi.</div>' : d.payments.map(p => `
                                <div class="mt-1 p-2 rounded bg-white border">
                                    <div><strong>${esc(p.payment_code)}</strong> | Ngày: ${esc(p.payment_date)} | <span class="text-danger fw-bold">${fmtMoney(p.amount)}</span></div>
                                    <div class="text-muted">Mã GD NH: <strong>${esc(p.bank_reference)}</strong> | Loại: ${esc(p.payment_type)}</div>
                                    ${p.note ? `<div class="text-muted">Ghi chú: ${esc(p.note)}</div>` : ''}
                                </div>
                            `).join('')}
                        </div>
                    </div>
                </div>
            </div>
        `;

        // 2. Bảng đối chiếu tổng hợp theo từng mẫu mã/biến thể
        html += `
            <div class="mb-3">
                <h6 class="fw-bold text-dark"><i class="fas fa-table me-1"></i>3. So sánh Hóa đơn gốc &amp; Tổng thực nhận các đợt (theo từng biến thể)</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle text-center mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Hãng</th>
                                <th class="text-start">Sản phẩm</th>
                                <th>Biến thể</th>
                                <th>SL Hóa đơn gốc</th>
                                <th>Tổng thực nhận</th>
                                <th>Còn thiếu</th>
                                <th>Chênh lệch</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${d.reconciliation_summary.map(r => `
                                <tr>
                                    <td class="small fw-bold text-secondary">${esc(r.brand)}</td>
                                    <td class="text-start fw-semibold">${esc(r.product_name)}</td>
                                    <td><span class="badge bg-light text-dark border">${esc(r.color)} - Size ${esc(r.size)}</span></td>
                                    <td class="fw-bold">${r.expected_qty}</td>
                                    <td class="fw-bold ${r.diff_qty === 0 ? 'text-success' : 'text-danger'}">${r.received_qty}</td>
                                    <td class="fw-bold ${r.missing_qty > 0 ? 'text-danger' : 'text-muted'}">${r.missing_qty}</td>
                                    <td>${r.diff_qty === 0 ? '<span class="badge bg-success">Khớp</span>' : `<span class="badge bg-danger">${r.diff_qty > 0 ? '+' : ''}${r.diff_qty}</span>`}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        // 3. Lịch sử các đợt nhận hàng (Biên bản nhận hàng kho)
        html += `
            <div class="mb-3">
                <h6 class="fw-bold text-dark"><i class="fas fa-clipboard-list me-1"></i>4. Biên bản nhận hàng kho (${d.receipts.length} đợt)</h6>
                ${d.receipts.length === 0 ? '<div class="text-muted small">Chưa có biên bản nhận hàng nào được xác nhận.</div>' : d.receipts.map((rc, idx) => `
                    <div class="p-2 mb-2 rounded border bg-light small">
                        <div class="d-flex justify-content-between flex-wrap">
                            <div><strong>Đợt ${idx + 1} - ${esc(rc.receipt_code)}</strong> (Phiếu: <strong>${esc(rc.ticket_code)}</strong>)</div>
                            <div>NV trực tiếp nhận: <strong class="text-primary">${esc(rc.staff_name || '-')}</strong> | Ngày nhận: ${esc(rc.receipt_date)}</div>
                        </div>
                        <div class="mt-1">
                            ${(rc.items || []).map(it => `<span class="badge bg-white text-dark border me-1 mb-1">${esc(it.product_name)} (${esc(it.color)} - Sz ${esc(it.size)}): <strong>${it.actual_qty}</strong> đôi</span>`).join('')}
                        </div>
                    </div>
                `).join('')}
            </div>
        `;

        // 4. Lịch sử đối soát
        if (d.reconciliations && d.reconciliations.length > 0) {
            html += `
                <div class="mb-3">
                    <h6 class="fw-bold text-dark"><i class="fas fa-history me-1"></i>5. Lịch sử đối soát</h6>
                    ${d.reconciliations.map(rec => `
                        <div class="small border-bottom py-1">
                            <span class="badge ${rec.result === 'Khớp' ? 'bg-success' : 'bg-danger'}">${esc(rec.result)}</span>
                            <strong class="ms-1">${esc(rec.reconciled_by_name || '')}</strong>
                            <span class="text-muted">(${esc(rec.reconciled_at)})</span>
                            ${rec.note ? ` — ${esc(rec.note)}` : ''}
                        </div>
                    `).join('')}
                </div>
            `;
        }

        // 5. Form xác nhận đối soát dành cho Kế toán
        if (enableReconcile && tk.status !== 'Đã hoàn thành') {
            html += `
                <div class="p-3 rounded border border-primary bg-light mt-3">
                    <h6 class="fw-bold text-primary mb-2"><i class="fas fa-check-double me-1"></i>Xác nhận kết quả đối soát</h6>
                    <form method="POST" action="index.php?page=workflow_reconcile">
                        <input type="hidden" name="ticket_id" value="${d.root_ticket_id}">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Kết quả đối soát *</label>
                                <select name="result" class="form-select form-select-sm" required>
                                    <option value="Khớp" ${d.all_matched ? 'selected' : ''}>Khớp (Hoàn thành phiếu gốc &amp; phiếu bù)</option>
                                    <option value="Có sai lệch" ${!d.all_matched ? 'selected' : ''}>Có sai lệch (Chuyển về Chủ cửa hàng)</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Ghi chú đối soát</label>
                                <input type="text" name="note" class="form-control form-control-sm" placeholder="Ghi chú chi tiết sai lệch hoặc xác nhận...">
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-primary btn-sm fw-bold w-100">Xác nhận đối soát</button>
                            </div>
                        </div>
                    </form>
                </div>
            `;
        }

        bodyEl.innerHTML = html;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ khi tải hồ sơ phiếu.</div>';
    }
};
</script>
