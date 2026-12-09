<?php
// app/views/pages/warehouse_records.php
include __DIR__ . '/../layouts/topbar.php';
$records = $records ?? [];
$pending_tickets = $pending_tickets ?? [];
$search = $search ?? '';
$filter_status = $filter_status ?? '';
$from_date = $from_date ?? '';
$to_date = $to_date ?? '';
$record_type = strtoupper($record_type ?? 'IMPORT');
$isExportRec = ($record_type === 'EXPORT');
$isStaff = strtoupper($_SESSION['role'] ?? '') === 'STAFF';
$isAccountant = strtoupper($_SESSION['role'] ?? '') === 'ACCOUNTANT';
?>
<div class="container-fluid mt-4">
    <?php if (!empty($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 mb-3" role="alert">
            <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($_SESSION['success']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
        <script>document.addEventListener('DOMContentLoaded', () => alert(<?= json_encode($_SESSION['success']) ?>));</script>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-3" role="alert">
            <i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($_SESSION['error']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
        <script>document.addEventListener('DOMContentLoaded', () => alert(<?= json_encode($_SESSION['error']) ?>));</script>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0">
                <i class="fas fa-clipboard-list me-2"></i><?= $isExportRec ? ($isStaff ? 'DANH SÁCH BIÊN BẢN XUẤT KHO CỦA TÔI' : 'QUẢN LÝ CHỨNG TỪ — BIÊN BẢN XUẤT KHO') : ($isStaff ? 'DANH SÁCH BIÊN BẢN NHẬP KHO CỦA TÔI' : 'QUẢN LÝ CHỨNG TỪ — BIÊN BẢN NHẬP KHO') ?>
            </h4>
            <small class="text-muted">Biên bản xác nhận số lượng thực nhập được tạo tự động khi nhân viên lưu phiếu nhập kho.</small>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center bg-white p-2 rounded border shadow-sm flex-wrap">
            <input type="hidden" name="page" value="warehouse_records">
            <input type="hidden" name="record_type" value="<?= htmlspecialchars($record_type) ?>">
            <input type="text" name="search" class="form-control form-control-sm" style="width: 200px;" placeholder="Mã biên bản, mã phiếu, NCC..." value="<?= htmlspecialchars($search) ?>">
            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả (Chênh lệch)</option>
                <option value="diff" <?= $filter_status === 'diff' ? 'selected' : '' ?>>Có chênh lệch</option>
                <option value="match" <?= $filter_status === 'match' ? 'selected' : '' ?>>Không chênh lệch</option>
            </select>
            <input type="date" name="from_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($from_date) ?>" title="Từ ngày">
            <input type="date" name="to_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($to_date) ?>" title="Đến ngày">
            <button type="submit" class="btn btn-dark btn-sm px-3">Lọc</button>
            <a href="index.php?page=warehouse_records&record_type=<?= htmlspecialchars($record_type) ?>" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
        </form>
    </div>

    <?php if ($isAccountant || strtoupper($_SESSION['role'] ?? '') === 'OWNER'):
        $__tabImpPending = false;
        $__tabExpPending = false;
        if (function_exists('getConnection') && ($__cw = @getConnection())) {
            $__ri = @pg_query($__cw, "SELECT COUNT(*) AS c FROM tickets WHERE ticket_type = 'IMPORT' AND is_deleted = false AND status = 'Chờ lập biên bản'");
            $__tabImpPending = $__ri && ((int)pg_fetch_result($__ri, 0, 'c') > 0);
            $__re = @pg_query($__cw, "SELECT COUNT(*) AS c FROM tickets WHERE ticket_type = 'EXPORT' AND is_deleted = false AND status = 'Chờ lập biên bản'");
            $__tabExpPending = $__re && ((int)pg_fetch_result($__re, 0, 'c') > 0);
        }
    ?>
    <div class="d-flex gap-2 mb-3">
        <a href="index.php?page=warehouse_records&record_type=IMPORT"
           class="btn btn-sm fw-bold px-3 <?= !$isExportRec ? 'active' : '' ?>"
           style="<?= !$isExportRec ? 'background-color:#212529 !important; color:#ffffff !important; border-color:#212529 !important;' : '' ?>">
            <i class="fas fa-arrow-down me-1"></i>Biên bản nhập kho
            <span id="tab-badge-rec-import" class="badge rounded-pill bg-danger ms-1 <?= $__tabImpPending ? '' : 'd-none' ?>">!</span>
        </a>
        <a href="index.php?page=warehouse_records&record_type=EXPORT"
           class="btn btn-sm fw-bold px-3 <?= $isExportRec ? 'active' : '' ?>"
           style="<?= $isExportRec ? 'background-color:#212529 !important; color:#ffffff !important; border-color:#212529 !important;' : '' ?>">
            <i class="fas fa-arrow-up me-1"></i>Biên bản xuất kho
            <span id="tab-badge-rec-export" class="badge rounded-pill bg-danger ms-1 <?= $__tabExpPending ? '' : 'd-none' ?>">!</span>
        </a>
    </div>
    <?php endif; ?>

    <?php if ($isAccountant): ?>
    <!-- KHU VỰC 1: LẬP BIÊN BẢN NHẬP KHO + ĐÍNH KÈM HÓA ĐƠN MUA HÀNG -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white fw-bold py-2">
            <i class="fas fa-plus-circle me-2 text-warning"></i><?= $isExportRec ? 'LẬP BIÊN BẢN XUẤT KHO' : 'LẬP BIÊN BẢN NHẬP KHO' ?>
        </div>
        <div class="card-body">
            <form method="POST" action="index.php?page=workflow_create_warehouse_record" enctype="multipart/form-data" onsubmit="return confirm(<?= json_encode($isExportRec ? 'Xác nhận lập Biên bản xuất kho và cập nhật tồn kho?' : 'Xác nhận lập Biên bản nhập kho và lưu hóa đơn mua hàng?') ?>);">
                <input type="hidden" name="record_type" value="<?= htmlspecialchars($record_type) ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                    <div class="d-flex flex-wrap align-items-end gap-3 flex-grow-1">
                        <div class="position-relative" style="width: 260px; max-width: 100%;" id="rec_combo_wrap">
                            <label class="form-label fw-bold small"><?= $isExportRec ? 'Chọn Phiếu xuất (Chờ lập biên bản)' : 'Chọn Phiếu nhập (Chờ lập biên bản)' ?> <span class="text-danger">*</span></label>
                            <input type="hidden" name="ticket_id" id="rec_hidden_ticket_id" value="" required>
                            <div class="input-group input-group-sm">
                                <input type="text" id="rec_ticket_code_input" class="form-control" placeholder="<?= $isExportRec ? 'Nhập hoặc chọn mã phiếu (PX-...)' : 'Nhập hoặc chọn mã phiếu (PN-...)' ?>" autocomplete="off" required onfocus="openRecCombo()" oninput="filterRecCombo(this.value)">
                                <button type="button" class="btn btn-outline-secondary" onclick="toggleRecCombo()" title="Mở danh sách">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div id="rec_combo_dropdown" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index: 1050; max-height: 220px; overflow-y: auto; top: 100%;">
                                <?php if (empty($pending_tickets)): ?>
                                    <div class="list-group-item small text-muted">Không có phiếu nào chờ lập biên bản.</div>
                                <?php else: foreach ($pending_tickets as $pt): ?>
                                    <button type="button" class="list-group-item list-group-item-action py-1 px-2 small rec-combo-item" data-id="<?= (int)$pt['ticket_id'] ?>" data-code="<?= htmlspecialchars($pt['ticket_code']) ?>" onclick="pickRecCombo(<?= (int)$pt['ticket_id'] ?>, <?= htmlspecialchars(json_encode($pt['ticket_code']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <?= htmlspecialchars($pt['ticket_code']) ?>
                                    </button>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <?php if (!$isExportRec): ?>
                        <div style="width: 260px; max-width: 100%;">
                            <label class="form-label fw-bold small">Đính kèm Hóa đơn mua hàng <span class="text-danger">*</span></label>
                            <input type="file" name="invoice_file" class="form-control form-control-sm" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx" required>
                        </div>
                        <?php endif; ?>
                        <div style="width: 250px; max-width: 100%;">
                            <label class="form-label fw-bold small">Ghi chú biên bản</label>
                            <textarea name="note" class="form-control form-control-sm" rows="1" placeholder="Nhập ghi chú (nếu có)..."></textarea>
                        </div>
                    </div>
                    <div>
                        <button type="submit" id="btn_submit_create_rec" class="btn btn-dark btn-sm fw-bold px-4" disabled>
                            <i class="fas fa-clipboard-check me-1"></i><?= $isExportRec ? 'Lập Biên bản xuất kho' : 'Lập Biên bản nhập kho' ?>
                        </button>
                    </div>
                </div>

                <div id="rec_preview_area" class="d-none">
                    <div class="p-2 px-3 rounded bg-light border small mb-2 row g-2 mx-0">
                        <div class="col-md-4"><strong>Nhân viên kiểm nhập:</strong> <span id="rec_prev_staff">-</span></div>
                        <div class="col-md-4"><strong>Ngày nhập kho:</strong> <span id="rec_prev_date">-</span></div>
                        <div class="col-md-4"><strong>Ghi chú phiếu:</strong> <span id="rec_prev_note">-</span></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle text-center mb-0">
                            <thead class="table-secondary">
                                <tr>
                                    <th width="52">Ảnh</th>
                                    <th>Mã SKU</th>
                                    <th>Hãng</th>
                                    <th class="text-start">Tên sản phẩm</th>
                                    <th>Biến thể</th>
                                    <th width="75">SL yêu cầu</th>
                                    <th width="75">SL NV nhập</th>
                                    <th width="105">SL thực tế (KT) *</th>
                                    <th class="text-end" width="105">Đơn giá</th>
                                    <th class="text-end" width="120">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="rec_prev_tbody"></tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script>
    const PENDING_TICKET_MAP = <?= json_encode(array_column($pending_tickets, 'ticket_id', 'ticket_code')) ?>;
    window.openRecCombo = function() {
        const dd = document.getElementById('rec_combo_dropdown');
        if (dd) dd.classList.remove('d-none');
    };
    window.toggleRecCombo = function() {
        const dd = document.getElementById('rec_combo_dropdown');
        if (dd) dd.classList.toggle('d-none');
    };
    window.filterRecCombo = function(val) {
        openRecCombo();
        const q = String(val || '').trim().toLowerCase();
        document.querySelectorAll('#rec_combo_dropdown .rec-combo-item').forEach(btn => {
            const code = (btn.getAttribute('data-code') || '').toLowerCase();
            btn.classList.toggle('d-none', q !== '' && !code.includes(q));
        });
        const exactId = PENDING_TICKET_MAP[String(val || '').trim()] || '';
        const hid = document.getElementById('rec_hidden_ticket_id');
        if (hid) hid.value = exactId;
        loadTicketForRecord(exactId);
    };
    window.pickRecCombo = function(ticketId, code) {
        const inp = document.getElementById('rec_ticket_code_input');
        const hid = document.getElementById('rec_hidden_ticket_id');
        const dd = document.getElementById('rec_combo_dropdown');
        if (inp) inp.value = code;
        if (hid) hid.value = ticketId;
        if (dd) dd.classList.add('d-none');
        loadTicketForRecord(ticketId);
    };
    document.addEventListener('click', function(e) {
        const wrap = document.getElementById('rec_combo_wrap');
        const dd = document.getElementById('rec_combo_dropdown');
        if (wrap && dd && !wrap.contains(e.target)) dd.classList.add('d-none');
    });

    window.loadTicketForRecord = async function(ticketId) {
        const area = document.getElementById('rec_preview_area');
        const tbody = document.getElementById('rec_prev_tbody');
        const btn = document.getElementById('btn_submit_create_rec');
        if (!area || !tbody || !btn) return;
        if (!ticketId) {
            area.classList.add('d-none');
            tbody.innerHTML = '';
            btn.disabled = true;
            return;
        }
        btn.disabled = true;
        area.classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="8" class="py-3 text-muted">Đang tải chi tiết phiếu nhập kho...</td></tr>';
        try {
            const res = await fetch(`index.php?page=workflow_bundle_ajax&ticket_id=${ticketId}`);
            const json = await res.json();
            if (json.status !== 'success' || !json.data.ticket) {
                tbody.innerHTML = '<tr><td colspan="8" class="text-danger">Không thể tải phiếu nhập kho.</td></tr>';
                return;
            }
            const tk = json.data.ticket;
            const details = json.data.details || [];
            const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            const fmtDt = raw => {
                if (!raw) return '-';
                const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
                return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
            };
            document.getElementById('rec_prev_staff').textContent = tk.staff_name || '-';
            document.getElementById('rec_prev_date').textContent = fmtDt(tk.completed_at || tk.created_at);
            document.getElementById('rec_prev_note').textContent = tk.note || '-';
            let sumExp = 0, sumEmp = 0, sumAct = 0, grandTotal = 0;
            const rows = details.map((it, idx) => {
                const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
                const exp = Number(it.quantity || 0);
                const emp = Number(it.processed_qty || 0);
                const unit = Number(it.import_price || 0);
                const sub = emp * unit;
                const diff = emp - exp;
                sumExp += exp; sumEmp += emp; sumAct += emp; grandTotal += sub;
                return `<tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded" style="width:40px;height:40px;object-fit:contain;"></td>
                    <td class="small fw-bold">${esc(it.sku || 'N/A')}</td>
                    <td class="small">${esc(it.brand)}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                    <td><span class="badge bg-light text-dark border">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold">${exp}</td>
                    <td class="fw-bold ${diff !== 0 ? 'text-danger' : 'text-primary'}">${emp}</td>
                    <td>
                        <input type="number" min="0" step="1" name="acc_actual_qty[${it.variant_id}]" value="${emp}"
                            class="form-control form-control-sm text-center fw-bold rec-acc-qty-input"
                            data-unit="${unit}" data-idx="${idx}" data-emp="${emp}" required oninput="recalcRecPreviewTotals()">
                    </td>
                    <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold" id="rec_prev_sub_${idx}">${sub.toLocaleString('vi-VN')} đ</td>
                </tr>`;
            }).join('');
            tbody.innerHTML = rows + `<tr class="table-light fw-bold"><td colspan="5" class="text-end">TỔNG CỘNG:</td><td>${sumExp}</td><td class="text-primary">${sumEmp}</td><td class="text-success" id="rec_prev_sum_act">${sumAct}</td><td></td><td class="text-end text-danger" id="rec_prev_grand">${grandTotal.toLocaleString('vi-VN')} đ</td></tr>`;
            btn.disabled = false;
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-danger">Lỗi kết nối máy chủ!</td></tr>';
        }
    };

    window.recalcRecPreviewTotals = function() {
        let sumAct = 0, grandTotal = 0;
        document.querySelectorAll('.rec-acc-qty-input').forEach(inp => {
            const qty = Math.max(0, Number(inp.value || 0));
            const unit = Number(inp.dataset.unit || 0);
            const sub = qty * unit;
            sumAct += qty;
            grandTotal += sub;
            const subEl = document.getElementById('rec_prev_sub_' + inp.dataset.idx);
            if (subEl) subEl.textContent = sub.toLocaleString('vi-VN') + ' đ';
        });
        const sumActEl = document.getElementById('rec_prev_sum_act');
        const grandEl = document.getElementById('rec_prev_grand');
        if (sumActEl) sumActEl.textContent = sumAct;
        if (grandEl) grandEl.textContent = grandTotal.toLocaleString('vi-VN') + ' đ';
    };

    document.addEventListener('DOMContentLoaded', function() {
        const recForm = document.querySelector('form[action="index.php?page=workflow_create_warehouse_record"]');
        if (recForm) {
            recForm.addEventListener('submit', function(e) {
                const inputs = recForm.querySelectorAll('.rec-acc-qty-input');
                for (const inp of inputs) {
                    const accQty = Number(inp.value);
                    const empQty = Number(inp.dataset.emp);
                    if (accQty !== empQty) {
                        e.preventDefault();
                        alert(<?= json_encode($isExportRec ? 'Số lượng có chênh lệch với Nhân viên xuất kho, vui lòng kiểm tra lại' : 'Số lượng có chênh lệch với Nhân viên nhập kho, vui lòng kiểm tra lại') ?>);
                        inp.focus();
                        return false;
                    }
                }
            });
        }
    });
    </script>
    <?php endif; ?>

    <!-- KHU VỰC 2: DANH SÁCH BIÊN BẢN NHẬP KHO -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-start ps-3">Mã biên bản</th>
                            <th><?= $isExportRec ? 'Phiếu xuất' : 'Phiếu nhập' ?></th>
                            <?php if (!$isExportRec): ?>
                                <th>Đơn mua hàng</th>
                            <?php endif; ?>
                            <th><?= $isExportRec ? 'Loại phiếu xuất' : 'Nhà cung cấp' ?></th>
                            <th><?= $isExportRec ? 'Nhân viên xuất kho' : 'Nhân viên kiểm nhập' ?></th>
                            <th>Ngày xác nhận</th>
                            <th><?= $isExportRec ? 'SL yêu cầu / Thực xuất' : 'SL yêu cầu / Thực nhập' ?></th>
                            <th>Trạng thái</th>
                            <th>Chênh lệch</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr><td colspan="<?= $isExportRec ? 9 : 10 ?>" class="py-4 text-muted">Chưa có biên bản nào.</td></tr>
                        <?php else: foreach ($records as $r):
                            $hasDiffFlag = (($r['has_diff'] ?? false) === 't' || ($r['has_diff'] ?? false) === true);
                            $isDiff = $hasDiffFlag || ($r['status'] === 'Có sai lệch') || ((int)$r['total_expected'] !== (int)$r['total_actual']);
                        ?>
                            <tr>
                                <td class="text-start ps-3 fw-bold text-primary"><?= htmlspecialchars($r['record_code']) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($r['ticket_code']) ?></td>
                                <?php if (!$isExportRec): ?>
                                    <td class="small text-muted"><?= htmlspecialchars($r['order_code'] ?: '-') ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($r['supplier_name'] ?: '-') ?></td>
                                <?php else: ?>
                                    <td class="fw-semibold"><?= htmlspecialchars($r['export_type'] ?: 'Xuất kho kiêm vận chuyển nội bộ') ?></td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($r['staff_name'] ?: '-') ?></td>
                                <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($r['confirmed_at'])) ?></td>
                                <td class="fw-bold">
                                    <span><?= (int)$r['total_expected'] ?></span> /
                                    <span class="<?= $isDiff ? 'text-danger' : 'text-success' ?>"><?= (int)$r['total_actual'] ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-success">Hoàn thành</span>
                                </td>
                                <td>
                                    <?php if ($isDiff): ?>
                                        <i class="fas fa-check-square text-danger fs-5" title="Có chênh lệch số lượng"></i>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3" onclick="openRecordDetailModal(<?= (int)$r['record_id'] ?>)">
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

<!-- POPUP XEM CHI TIẾT BIÊN BẢN NHẬP KHO (GLASSMORPHISM) -->
<style>
    #recordDetailModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #recordDetailModal .modal-header,
    #recordDetailModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #recordDetailModal thead th { background: rgba(0, 0, 0, 0.45) !important; color: #ffffff !important; }
    #recordDetailModal tbody td { color: #ffffff !important; }
</style>
<div class="modal fade" id="recordDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-clipboard-check me-2 text-warning"></i><span id="rec_detail_title_text">Chi tiết Biên bản nhập kho:</span> <span id="rec_modal_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="rec_modal_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer justify-content-end gap-2">
                <a id="rec_modal_export_btn" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold" style="background: transparent;">
                    <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                </a>
                <button type="button" class="btn btn-sm btn-outline-light" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<script>
window.openRecordDetailModal = async function(recordId) {
    const modalEl = document.getElementById('recordDetailModal');
    const bodyEl = document.getElementById('rec_modal_body');
    const codeEl = document.getElementById('rec_modal_code');
    const expBtn = document.getElementById('rec_modal_export_btn');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + recordId;
    if (expBtn) expBtn.href = `index.php?page=workflow_export_record_pdf&record_id=${recordId}`;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_record_ajax&record_id=${recordId}`);
        const json = await res.json();
        if (json.status !== 'success') {
            bodyEl.innerHTML = '<div class="alert alert-danger">Không tìm thấy biên bản nhập kho.</div>';
            return;
        }
        const r = json.data.record;
        const details = json.data.details || [];
        codeEl.textContent = r.record_code;
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDt = raw => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
        };

        let sumExp = 0, sumAct = 0, grandTotal = 0;
        const rowsHtml = details.map(it => {
            const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
            const exp = Number(it.expected_qty || 0);
            const act = Number(it.actual_qty || 0);
            const unit = Number(it.import_price || 0);
            const sub = act * unit;
            const diff = act - exp;
            sumExp += exp;
            sumAct += act;
            grandTotal += sub;
            return `
                <tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded bg-white" style="width:46px;height:46px;object-fit:contain;"></td>
                    <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                    <td class="small fw-bold">${esc(it.brand)}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                    <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold">${exp}</td>
                    <td class="fw-bold ${diff !== 0 ? 'text-danger' : 'text-info'}">${act}</td>
                    <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
                </tr>
            `;
        }).join('');

        const isExpModal = String(r.record_type || '').toUpperCase() === 'EXPORT';
        const titleEl = document.getElementById('rec_detail_title_text');
        if (titleEl) titleEl.textContent = isExpModal ? 'Chi tiết Biên bản xuất kho:' : 'Chi tiết Biên bản nhập kho:';
        const bCls = r.status === 'Có sai lệch' ? 'bg-danger' : 'bg-success';
        bodyEl.innerHTML = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-2">
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Mã biên bản:</strong> <span class="text-warning fw-bold">${esc(r.record_code)}</span></div>
                        <div><strong>${isExpModal ? 'Mã phiếu xuất:' : 'Mã phiếu nhập:'}</strong> ${esc(r.ticket_code)}</div>
                        ${isExpModal
                            ? `<div><strong>Loại phiếu xuất:</strong> ${esc(r.export_type || 'Xuất kho kiêm vận chuyển nội bộ')}</div>`
                            : `<div><strong>Mã đơn hàng:</strong> ${esc(r.order_code || '-')}</div>`}
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Ngày lập biên bản:</strong> ${esc(fmtDt(r.confirmed_at))}</div>
                        <div><strong>${isExpModal ? 'Nhân viên xuất:' : 'Nhân viên nhập:'}</strong> ${esc(r.staff_name || '-')}</div>
                        <div><strong>Người lập biên bản:</strong> ${esc(r.accountant_name || '-')}</div>
                    </div>
                    <div class="col-md-4 d-flex flex-column gap-1">
                        <div><strong>Trạng thái:</strong> <span class="badge ${bCls}">${esc(r.status)}</span></div>
                        <div><strong>Ghi chú:</strong> ${esc(r.note || '-')}</div>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead>
                        <tr>
                            <th width="58">Ảnh</th>
                            <th>Mã SKU</th>
                            <th>Hãng</th>
                            <th class="text-start">Tên sản phẩm</th>
                            <th>Biến thể</th>
                            <th width="85">SL yêu cầu</th>
                            <th width="85">SL thực tế</th>
                            <th class="text-end" width="110">Đơn giá</th>
                            <th class="text-end" width="125">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rowsHtml}
                        <tr style="background: rgba(0,0,0,0.35);">
                            <td colspan="5" class="text-end fw-bold">TỔNG CỘNG:</td>
                            <td class="fw-bold">${sumExp}</td>
                            <td class="fw-bold ${sumAct !== sumExp ? 'text-danger' : 'text-info'}">${sumAct}</td>
                            <td></td>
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
