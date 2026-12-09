<?php include __DIR__ . '/../layouts/topbar.php'; ?>
<?php
$type = $type ?? 'IMPORT';
$importView = $_GET['view'] ?? (($type === 'IMPORT') ? 'request' : 'warehouse');
$staffs = $staffs ?? [];
$owners = $owners ?? [];
$suppliers = $suppliers ?? [];
$approved_requests = $approved_requests ?? [];
$available_orders = $available_orders ?? [];
$available_export_requests = $available_export_requests ?? [];
$isAccRole = strtoupper($_SESSION['role'] ?? '') === 'ACCOUNTANT';
$brands = $brands ?? [];
$suggestions = $suggestions ?? [];
$auto_code = $auto_code ?? '';
$auto_batch = $auto_batch ?? '';
$tickets = $tickets ?? [];
$filter_status = $filter_status ?? '';
$start_date = $start_date ?? '';
$end_date = $end_date ?? '';
// Nhóm đề xuất theo Brand
$groupedSuggestions = [];
foreach ($suggestions as $s) {
    $groupedSuggestions[$s['brand']][] = $s;
}
?>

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

<?php if (isset($_GET['msg'])): ?>
    <?php
    $msgText = '';
    $msgType = 'info'; // Biến để biết là báo lỗi hay báo thành công

    if ($_GET['msg'] === 'create_success') {
        $msgText = 'Tạo phiếu thành công!';
        $msgType = 'success';
    }
    if ($_GET['msg'] === 'reassign_success') {
        $msgText = 'Đổi nhân viên thành công!';
        $msgType = 'success';
    }
    if ($_GET['msg'] === 'delete_success') {
        $msgText = 'Xóa phiếu thành công!';
        $msgType = 'success';
    }
    if ($_GET['msg'] === 'error') {
        $msgText = 'Có lỗi xảy ra, vui lòng kiểm tra lại!';
        $msgType = 'error';
    }

    // BỔ SUNG THÔNG BÁO LỖI HẾT HÀNG
    if ($_GET['msg'] === 'out_of_stock') {
        $msgText = 'LỖI: Số lượng xuất vượt quá số lượng hàng có sẵn (Tồn khả dụng) trong kho!';
        $msgType = 'error';
    }
    ?>
    <?php if ($msgText): ?>
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                setTimeout(function() {
                    // Cải tiến: Báo lỗi thì có icon cảnh báo, thành công thì bt
                    <?php if ($msgType === 'error'): ?>
                        alert("⚠️ " + "<?= $msgText ?>");
                    <?php else: ?>
                        alert("<?= $msgText ?>");
                    <?php endif; ?>

                    window.history.replaceState(null, null, window.location.pathname + "?page=ticket_create&type=<?= $type ?>&view=<?= htmlspecialchars($importView) ?>");
                }, 100);
            });
        </script>
    <?php endif; ?>
<?php endif; ?>

<div class="container-fluid mt-4">
    <!-- KHU VỰC 1: CẢNH BÁO HẾT HÀNG -->
    <?php if ($type === 'IMPORT' && $importView === 'request' && !empty($groupedSuggestions)): ?>
        <div class="accordion mb-4 shadow-sm" id="suggestionAccordion">
            <div class="accordion-item border-warning">
                <h2 class="accordion-header">
                    <button class="accordion-button bg-light text-danger fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSuggestions">
                        <i class="fas fa-exclamation-triangle me-2"></i> CẢNH BÁO HẾT HÀNG - ĐỀ XUẤT NHẬP (Nhấn để xem chi tiết)
                    </button>
                </h2>
                <div id="collapseSuggestions" class="accordion-collapse collapse" data-bs-parent="#suggestionAccordion">
                    <div class="accordion-body p-2">
                        <div class="row g-2">
                            <?php foreach ($groupedSuggestions as $brandName => $items): ?>
                                <div class="col-md-4">
                                    <div class="dropdown">
                                        <button class="btn btn-outline-dark btn-sm dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown">
                                            <span>Hãng: <strong><?= $brandName ?></strong></span>
                                            <span class="badge bg-danger"><?= count($items) ?></span>
                                        </button>
                                        <ul class="dropdown-menu shadow w-100 p-2" style="max-height: 300px; overflow-y: auto;">
                                            <?php foreach ($items as $item): ?>
                                                <li class="d-flex align-items-center mb-2 border-bottom pb-1">
                                                    <img src="<?= htmlspecialchars(resolveAssetUrl($item['product_image'] ?? '', 'assets/img_product/', 'default_shoe.png')) ?>"
                                                        style="width: 40px; height: 40px; object-fit: cover;" class="rounded me-2">
                                                    <div style="font-size: 0.8rem;">
                                                        <div class="fw-bold"><?= htmlspecialchars($item['product_name']) ?></div>
                                                        <div class="text-muted">
                                                            <?= htmlspecialchars($item['color']) ?> | Size: <?= htmlspecialchars($item['size']) ?> |
                                                            Tồn: <span class="text-danger fw-bold"><?= (int)$item['stock'] ?></span> |
                                                            Xuất 30d: <span class="text-dark fw-bold"><?= (int)$item['total_export_30d'] ?></span>
                                                        </div>
                                                        <div>
                                                            <span class="badge <?= $item['badge_class'] ?? 'bg-warning text-dark' ?>"><?= $item['status_label'] ?? 'Sắp hết hàng' ?></span>
                                                            <?php if (isset($item['suggested_import']) && $item['suggested_import'] !== null): ?>
                                                                <span class="ms-1 text-primary fw-bold">Đề xuất nhập: <?= (int)$item['suggested_import'] ?> đôi</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- KHU VỰC 2A: FORM TẠO PHIẾU NHẬP KHO TỪ ĐƠN MUA HÀNG (KẾ TOÁN) -->
    <?php if ($type === 'IMPORT' && $importView === 'warehouse' && $isAccRole): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white fw-bold py-2">
            <i class="fas fa-plus-circle me-2 text-warning"></i>TẠO PHIẾU NHẬP KHO
        </div>
        <div class="card-body">
            <form method="POST" action="index.php?page=workflow_create_import_ticket_from_po" onsubmit="return confirm('Xác nhận tạo Phiếu nhập kho và giao cho nhân viên đã chọn?');">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                    <div class="d-flex flex-wrap align-items-end gap-3">
                        <div class="position-relative" style="width: 300px; max-width: 100%;" id="imp_combo_wrap">
                            <label class="form-label fw-bold small">Chọn Đơn mua hàng chưa có phiếu nhập <span class="text-danger">*</span></label>
                            <input type="hidden" name="order_id" id="imp_hidden_order_id" value="" required>
                            <div class="input-group input-group-sm">
                                <input type="text" id="imp_order_code_input" class="form-control" placeholder="Nhập hoặc chọn mã đơn (PO-...)" autocomplete="off" required onfocus="openImpCombo()" oninput="filterImpCombo(this.value)">
                                <button type="button" class="btn btn-outline-secondary" onclick="toggleImpCombo()" title="Mở danh sách">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div id="imp_combo_dropdown" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index: 1050; max-height: 220px; overflow-y: auto; top: 100%;">
                                <?php if (empty($available_orders)): ?>
                                    <div class="list-group-item small text-muted">Không có đơn mua hàng nào chờ tạo phiếu nhập.</div>
                                <?php else: foreach ($available_orders as $ao): ?>
                                    <button type="button" class="list-group-item list-group-item-action py-1 px-2 small imp-combo-item" data-id="<?= (int)$ao['order_id'] ?>" data-code="<?= htmlspecialchars($ao['order_code']) ?>" onclick="pickImpCombo(<?= (int)$ao['order_id'] ?>, <?= htmlspecialchars(json_encode($ao['order_code']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <?= htmlspecialchars($ao['order_code']) ?>
                                    </button>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <div style="width: 220px; max-width: 100%;">
                            <label class="form-label fw-bold small">Chỉ định nhân viên thực hiện <span class="text-danger">*</span></label>
                            <select name="staff_id" class="form-select form-select-sm" required>
                                <option value="">-- Chọn nhân viên kho --</option>
                                <?php foreach ($staffs as $st): ?>
                                    <option value="<?= (int)$st['user_id'] ?>"><?= htmlspecialchars($st['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="width: 280px; max-width: 100%;">
                            <label class="form-label fw-bold small">Ghi chú phiếu nhập</label>
                            <textarea name="note" class="form-control form-control-sm" rows="3" style="min-height: 72px;" placeholder="Nhập ghi chú (nếu có)..."></textarea>
                        </div>
                    </div>
                    <div>
                        <button type="submit" id="btn_submit_create_imp" class="btn btn-dark btn-sm fw-bold px-4" disabled>
                            <i class="fas fa-file-import me-1"></i>Tạo Phiếu nhập kho
                        </button>
                    </div>
                </div>
                <div id="imp_order_preview" class="d-none">
                    <div class="p-2 px-3 rounded bg-light border small mb-2 row g-2 mx-0">
                        <div class="col-md-3"><strong>Người lập đơn:</strong> <span id="imp_prev_creator">-</span></div>
                        <div class="col-md-3"><strong>Mã đơn hàng:</strong> <span id="imp_prev_req">-</span></div>
                        <div class="col-md-3"><strong>Ngày lập đơn hàng:</strong> <span id="imp_prev_date">-</span></div>
                        <div class="col-md-3"><strong>Ghi chú:</strong> <span id="imp_prev_note">-</span></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle text-center mb-0">
                            <thead class="table-secondary">
                                <tr>
                                    <th width="56">Ảnh</th>
                                    <th>Nhà cung cấp</th>
                                    <th>Mã SKU</th>
                                    <th>Hãng</th>
                                    <th class="text-start">Tên sản phẩm</th>
                                    <th>Biến thể</th>
                                    <th width="70">SL</th>
                                    <th class="text-end">Đơn giá</th>
                                    <th class="text-end">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="imp_prev_tbody"></tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script>
    const AVAILABLE_ORDER_MAP = <?= json_encode(array_column($available_orders, 'order_id', 'order_code')) ?>;
    window.openImpCombo = function() {
        const dd = document.getElementById('imp_combo_dropdown');
        if (dd) dd.classList.remove('d-none');
    };
    window.toggleImpCombo = function() {
        const dd = document.getElementById('imp_combo_dropdown');
        if (dd) dd.classList.toggle('d-none');
    };
    window.filterImpCombo = function(val) {
        openImpCombo();
        const q = String(val || '').trim().toLowerCase();
        document.querySelectorAll('#imp_combo_dropdown .imp-combo-item').forEach(btn => {
            const code = (btn.getAttribute('data-code') || '').toLowerCase();
            btn.classList.toggle('d-none', q !== '' && !code.includes(q));
        });
        const exactId = AVAILABLE_ORDER_MAP[String(val || '').trim()] || '';
        const hid = document.getElementById('imp_hidden_order_id');
        if (hid) hid.value = exactId;
        loadOrderForImportTicket(exactId);
    };
    window.pickImpCombo = function(orderId, code) {
        const inp = document.getElementById('imp_order_code_input');
        const hid = document.getElementById('imp_hidden_order_id');
        const dd = document.getElementById('imp_combo_dropdown');
        if (inp) inp.value = code;
        if (hid) hid.value = orderId;
        if (dd) dd.classList.add('d-none');
        loadOrderForImportTicket(orderId);
    };
    document.addEventListener('click', function(e) {
        const wrap = document.getElementById('imp_combo_wrap');
        const dd = document.getElementById('imp_combo_dropdown');
        if (wrap && dd && !wrap.contains(e.target)) dd.classList.add('d-none');
    });

    window.loadOrderForImportTicket = async function(orderId) {
        const area = document.getElementById('imp_order_preview');
        const tbody = document.getElementById('imp_prev_tbody');
        const btn = document.getElementById('btn_submit_create_imp');
        if (!area || !tbody || !btn) return;
        if (!orderId) {
            area.classList.add('d-none');
            tbody.innerHTML = '';
            btn.disabled = true;
            return;
        }
        btn.disabled = true;
        area.classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="9" class="py-3 text-muted">Đang tải chi tiết đơn mua hàng...</td></tr>';
        try {
            const res = await fetch(`index.php?page=workflow_bundle_ajax&order_id=${orderId}`);
            const json = await res.json();
            if (json.status !== 'success' || !json.data.purchase_order) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-danger">Không thể tải đơn mua hàng.</td></tr>';
                return;
            }
            const po = json.data.purchase_order;
            const details = json.data.details || [];
            const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            const fmtDt = raw => {
                if (!raw) return '-';
                const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
                return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
            };
            document.getElementById('imp_prev_creator').textContent = po.created_by_name || '-';
            document.getElementById('imp_prev_req').textContent = po.order_code || '-';
            document.getElementById('imp_prev_date').textContent = fmtDt(po.created_at);
            document.getElementById('imp_prev_note').textContent = po.note || '-';
            let grandTotal = 0;
            const rows = details.map(it => {
                const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
                const unit = Number(it.import_price || 0);
                const qty = Number(it.quantity || 0);
                const sub = unit * qty;
                grandTotal += sub;
                return `<tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded" style="width:40px;height:40px;object-fit:contain;"></td>
                    <td class="small fw-semibold text-primary">${esc(it.supplier_name || po.supplier_name || '-')}</td>
                    <td class="small fw-bold">${esc(it.sku || 'N/A')}</td>
                    <td class="small">${esc(it.brand)}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                    <td><span class="badge bg-light text-dark border">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold text-primary">${qty}</td>
                    <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold">${sub.toLocaleString('vi-VN')} đ</td>
                </tr>`;
            }).join('');
            tbody.innerHTML = rows + `<tr class="table-light fw-bold"><td colspan="8" class="text-end">TỔNG TIỀN:</td><td class="text-end text-danger">${grandTotal.toLocaleString('vi-VN')} đ</td></tr>`;
            btn.disabled = false;
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-danger">Lỗi kết nối máy chủ!</td></tr>';
        }
    };
    </script>
    <?php endif; ?>

    <!-- KHU VỰC 1B: KẾ TOÁN TẠO PHIẾU XUẤT KHO TỪ PHIẾU ĐỀ NGHỊ XUẤT ĐÃ DUYỆT -->
    <?php if ($type === 'EXPORT' && $importView === 'warehouse' && $isAccRole): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white fw-bold py-2">
            <i class="fas fa-plus-circle me-2 text-warning"></i>TẠO PHIẾU XUẤT KHO TỪ PHIẾU ĐỀ NGHỊ XUẤT ĐÃ DUYỆT
        </div>
        <div class="card-body">
            <form method="POST" action="index.php?page=workflow_create_export_ticket_from_req">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold small mb-1">Chọn Phiếu đề nghị xuất đã duyệt *</label>
                        <select name="request_id" id="exp_req_select" class="form-select form-select-sm" required onchange="loadExportRequestPreview(this.value)">
                            <option value="">-- Chọn phiếu đề nghị xuất (<?= count($available_export_requests) ?> chờ tạo) --</option>
                            <?php foreach ($available_export_requests as $er): ?>
                                <option value="<?= (int)$er['request_id'] ?>">
                                    <?= htmlspecialchars($er['request_code']) ?> — <?= htmlspecialchars($er['export_type'] ?: 'Xuất kho') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small mb-1">Nhân viên thực hiện xuất *</label>
                        <select name="staff_id" class="form-select form-select-sm" required>
                            <option value="">-- Chọn nhân viên --</option>
                            <?php foreach ($staffs as $st): ?>
                                <option value="<?= (int)$st['user_id'] ?>"><?= htmlspecialchars($st['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small mb-1">Ghi chú phiếu xuất</label>
                        <textarea name="note" class="form-control form-control-sm" rows="3" style="min-height: 72px;" placeholder="Ghi chú (nếu có)..."></textarea>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" id="btn_submit_create_exp" class="btn btn-dark btn-sm fw-bold w-100" disabled>
                            <i class="fas fa-check me-1"></i>Tạo phiếu xuất
                        </button>
                    </div>
                </div>
                <div id="exp_req_preview" class="d-none">
                    <div class="p-2 px-3 rounded bg-light border small mb-2 row g-2 mx-0">
                        <div class="col-md-3"><strong>Mã đề nghị:</strong> <span id="exp_prev_code">-</span></div>
                        <div class="col-md-3"><strong>Loại phiếu:</strong> <span id="exp_prev_type">-</span></div>
                        <div class="col-md-3"><strong>Địa chỉ nhận:</strong> <span id="exp_prev_addr">-</span></div>
                        <div class="col-md-3"><strong>Người duyệt:</strong> <span id="exp_prev_app">-</span></div>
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
                                    <th width="80">SL xuất</th>
                                </tr>
                            </thead>
                            <tbody id="exp_prev_tbody"></tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script>
    window.loadExportRequestPreview = async function(reqId) {
        const area = document.getElementById('exp_req_preview');
        const tbody = document.getElementById('exp_prev_tbody');
        const btn = document.getElementById('btn_submit_create_exp');
        if (!area || !tbody || !btn) return;
        if (!reqId) {
            area.classList.add('d-none');
            tbody.innerHTML = '';
            btn.disabled = true;
            return;
        }
        btn.disabled = true;
        area.classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="6" class="py-3 text-muted">Đang tải chi tiết phiếu đề nghị xuất...</td></tr>';
        try {
            const res = await fetch(`index.php?page=workflow_bundle_ajax&request_id=${reqId}`);
            const json = await res.json();
            if (json.status !== 'success' || !json.data.ticket) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-danger">Không thể tải phiếu đề nghị xuất.</td></tr>';
                return;
            }
            const tk = json.data.ticket;
            const details = json.data.details || [];
            const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            document.getElementById('exp_prev_code').textContent = tk.request_code || tk.ticket_code || '-';
            document.getElementById('exp_prev_type').textContent = tk.export_type || 'Xuất kho kiêm vận chuyển nội bộ';
            document.getElementById('exp_prev_addr').textContent = tk.receiver_address || '-';
            document.getElementById('exp_prev_app').textContent = tk.approved_by_name || '-';
            tbody.innerHTML = details.map(it => {
                const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
                return `<tr>
                    <td class="p-1"><img src="${esc(img)}" class="rounded" style="width:40px;height:40px;object-fit:contain;"></td>
                    <td class="small fw-bold">${esc(it.sku || 'N/A')}</td>
                    <td class="small">${esc(it.brand)}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name)}</td>
                    <td><span class="badge bg-light text-dark border">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td class="fw-bold text-primary">${Number(it.quantity || 0)}</td>
                </tr>`;
            }).join('');
            btn.disabled = false;
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-danger">Lỗi kết nối máy chủ!</td></tr>';
        }
    };
    </script>
    <?php endif; ?>

    <!-- KHU VỰC 2: FORM TẠO PHIẾU (Ẩn đối với màn hình Phiếu nhập/xuất kho vì đã tạo qua Kế toán, hoặc khi Chủ cửa hàng chỉ xem danh sách) -->
    <?php if ($importView !== 'warehouse' && strtoupper($_SESSION['role'] ?? '') !== 'OWNER'): ?>
    <div class="card shadow-sm border-0 mb-5">
        <div class="card-header bg-white border-bottom">
            <h4 class="mb-0 fw-bold">
                <?php
                if ($type === 'EXPORT' && $importView === 'request') {
                    echo 'TẠO PHIẾU ĐỀ NGHỊ XUẤT HÀNG';
                } elseif ($type === 'EXPORT') {
                    echo 'TẠO PHIẾU XUẤT KHO';
                } elseif ($importView === 'request') {
                    echo 'TẠO PHIẾU ĐỀ NGHỊ NHẬP HÀNG';
                } else {
                    echo 'TẠO PHIẾU NHẬP KHO';
                }
                ?>
            </h4>
        </div>
        <div class="card-body">
            <form id="ticketForm" method="POST" action="index.php?page=ticket_create">
                <input type="hidden" name="ticket_type" value="<?= $type ?>">
                <input type="hidden" name="import_view" value="<?= htmlspecialchars($importView) ?>">

                <?php if ($type === 'IMPORT' && $importView === 'request'): ?>
                    <!-- Giao diện 1: TẠO PHIẾU ĐỀ NGHỊ NHẬP (Chỉ gồm thông tin sản phẩm cần nhập, nhà cung cấp & người duyệt) -->
                    <input type="hidden" name="batch_code" value="<?= htmlspecialchars($auto_batch) ?>">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Mã Phiếu Đề Nghị (Tự sinh)</label>
                            <input type="text" name="ticket_code" class="form-control bg-light fw-bold" value="<?= $auto_code ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Người duyệt *</label>
                            <select name="approved_id" class="form-select" required>
                                <option value="">-- Chọn người duyệt --</option>
                                <?php foreach ($owners as $own): ?>
                                    <option value="<?= (int)$own['user_id'] ?>"><?= htmlspecialchars($own['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Nhà cung cấp *</label>
                            <select name="supplier_id" id="requestSupplierSelect" class="form-select" required onchange="filterBrandsBySupplier(this.value)">
                                <option value="">-- Chọn nhà cung cấp --</option>
                                <?php foreach ($suppliers as $sup): ?>
                                    <option value="<?= (int)$sup['supplier_id'] ?>"><?= htmlspecialchars($sup['supplier_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Đơn vị mua hàng *</label>
                            <input type="text" name="buyer_unit" class="form-control" value="Cửa hàng Giày" required placeholder="Nhập tên đơn vị mua hàng...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Địa chỉ *</label>
                            <textarea name="buyer_address" class="form-control" rows="3" style="min-height: 76px;" required placeholder="Nhập địa chỉ đơn vị mua hàng...">12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ghi chú đề nghị</label>
                            <textarea name="note" class="form-control" rows="3" style="min-height: 76px;" placeholder="Ghi chú thêm (nếu có)..."></textarea>
                        </div>
                    </div>
                <?php elseif ($type === 'IMPORT' && $importView === 'warehouse'): ?>
                    <!-- Giao diện 2: TẠO PHIẾU NHẬP KHO (Quy ước 3 ô/hàng: col-md-4) -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-primary">Phiếu đề nghị đã thanh toán *</label>
                            <select name="request_ticket_id" id="approvedRequestSelect" class="form-select border-primary" required>
                                <option value="">-- Chọn phiếu đề nghị --</option>
                                <?php foreach ($approved_requests as $req): ?>
                                    <option value="<?= (int)$req['ticket_id'] ?>">
                                        <?= htmlspecialchars($req['ticket_code']) ?> - <?= htmlspecialchars($req['supplier_name'] ?: '-') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Mã Phiếu Nhập (Tự sinh)</label>
                            <input type="text" name="ticket_code" class="form-control bg-light fw-bold" value="<?= $auto_code ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Mã Lô hàng (Tự sinh)</label>
                            <input type="text" name="batch_code" class="form-control bg-light fw-bold" value="<?= htmlspecialchars($auto_batch) ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Nhân viên thực hiện *</label>
                            <select name="staff_id" class="form-select" required>
                                <option value="">-- Chọn nhân viên --</option>
                                <?php foreach ($staffs as $staff): ?>
                                    <option value="<?= $staff['user_id'] ?>"><?= $staff['full_name'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-8">
                            <label class="form-label fw-bold">Ghi chú</label>
                            <textarea name="note" class="form-control" rows="3" style="min-height: 76px;" placeholder="Nhập ghi chú cho phiếu nhập kho (nếu có)..."></textarea>
                        </div>
                    </div>
                <?php elseif ($type === 'EXPORT' && $importView === 'request'): ?>
                    <!-- Giao diện 3A: TẠO PHIẾU ĐỀ NGHỊ XUẤT KHO -->
                    <input type="hidden" name="batch_code" value="<?= htmlspecialchars($auto_batch) ?>">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Mã Phiếu Đề Nghị Xuất (Tự sinh)</label>
                            <input type="text" name="ticket_code" class="form-control bg-light fw-bold" value="<?= $auto_code ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Người duyệt *</label>
                            <select name="approved_id" class="form-select" required>
                                <option value="">-- Chọn người duyệt --</option>
                                <?php foreach ($owners as $own): ?>
                                    <option value="<?= (int)$own['user_id'] ?>"><?= htmlspecialchars($own['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Loại phiếu *</label>
                            <select name="export_type" class="form-select" required>
                                <option value="Xuất kho kiêm vận chuyển nội bộ">Xuất kho kiêm vận chuyển nội bộ</option>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Nhà sản xuất / Nhà cung cấp *</label>
                            <select name="supplier_id" id="requestSupplierSelect" class="form-select" required onchange="filterBrandsBySupplier(this.value)">
                                <option value="">-- Chọn nhà sản xuất --</option>
                                <?php foreach ($suppliers as $sup): ?>
                                    <option value="<?= (int)$sup['supplier_id'] ?>"><?= htmlspecialchars($sup['supplier_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Địa chỉ nhận *</label>
                            <textarea name="receiver_address" class="form-control" rows="3" style="min-height: 76px;" required placeholder="Nhập địa chỉ nơi nhận hàng..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Ghi chú</label>
                            <textarea name="note" class="form-control" rows="3" style="min-height: 76px;" placeholder="Nhập ghi chú đề nghị xuất (nếu có)..."></textarea>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Giao diện 3: TẠO PHIẾU XUẤT KHO -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-bold ">Mã Phiếu (Tự sinh)</label>
                            <input type="text" name="ticket_code" class="form-control bg-light fw-bold " value="<?= $auto_code ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold ">Mã Lô hàng (Tự sinh)</label>
                            <input type="text" name="batch_code" class="form-control bg-light fw-bold " value="<?= htmlspecialchars($auto_batch) ?>" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Nhân viên thực hiện *</label>
                            <select name="staff_id" class="form-select" required>
                                <option value="">-- Chọn nhân viên --</option>
                                <?php foreach ($staffs as $staff): ?>
                                    <option value="<?= $staff['user_id'] ?>"><?= $staff['full_name'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <hr>
                <?php if ($type === 'IMPORT' && $importView === 'warehouse'): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">Chi tiết Hàng hóa (Tự động lấy từ Phiếu Đề Nghị đã duyệt)</h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle text-center">
                            <thead class="table-dark">
                                <tr>
                                    <th width="100">Ảnh</th>
                                    <th width="140">Hãng</th>
                                    <th>Mẫu Giày</th>
                                    <th width="220">Biến thể</th>
                                    <th width="120">Số lượng</th>
                                </tr>
                            </thead>
                            <tbody id="approvedRequestItemsBody">
                                <tr>
                                    <td colspan="5" class="text-muted fst-italic py-4">Vui lòng chọn Mã Phiếu Đề Nghị đã được duyệt ở trên để hệ thống tự động tải danh sách sản phẩm.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <script>
                        document.addEventListener('DOMContentLoaded', function() {
                            const reqSelect = document.getElementById('approvedRequestSelect');
                            const reqTbody = document.getElementById('approvedRequestItemsBody');
                            if (!reqSelect || !reqTbody) return;

                            reqSelect.addEventListener('change', async function() {
                                const tid = this.value;
                                if (!tid) {
                                    reqTbody.innerHTML = '<tr><td colspan="5" class="text-muted fst-italic py-4">Vui lòng chọn Mã Phiếu Đề Nghị đã được duyệt ở trên để hệ thống tự động tải danh sách sản phẩm.</td></tr>';
                                    return;
                                }
                                reqTbody.innerHTML = '<tr><td colspan="5" class="py-3 text-primary"><i class="fas fa-spinner fa-spin me-1"></i>Đang tải danh sách sản phẩm...</td></tr>';
                                try {
                                    const res = await fetch(`index.php?page=tickets&action=get_ticket_details&ticket_id=${tid}`);
                                    const items = await res.json();
                                    if (!Array.isArray(items) || items.length === 0) {
                                        reqTbody.innerHTML = '<tr><td colspan="5" class="text-muted py-3">Phiếu đề nghị này không có sản phẩm nào.</td></tr>';
                                        return;
                                    }
                                    reqTbody.innerHTML = items.map(it => {
                                        const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
                                        return `
                                            <tr>
                                                <td class="p-1"><img src="${img}" class="rounded border" style="width:60px;height:60px;object-fit:cover;"></td>
                                                <td class="fw-bold text-secondary">${it.brand || ''}</td>
                                                <td class="text-start fw-bold text-dark">${it.product_name || ''}</td>
                                                <td><span class="badge bg-light text-dark border">${it.color || ''} - Size ${it.size || ''}</span></td>
                                                <td class="fw-bold fs-5 text-primary">${it.quantity || 0}</td>
                                            </tr>
                                        `;
                                    }).join('');
                                } catch (e) {
                                    reqTbody.innerHTML = '<tr><td colspan="5" class="text-danger py-3">Lỗi tải chi tiết phiếu đề nghị!</td></tr>';
                                }
                            });
                        });
                    </script>
                <?php else: ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Chi tiết Hàng hóa</h5>
                    <button type="button" id="addRow" class="btn btn-outline-dark btn-sm">
                        <i class="fas fa-plus"></i> Thêm dòng mới
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle" id="detailTable">
                        <thead class="table-dark text-center">
                            <tr>
                                <th width="90">Ảnh</th>
                                <th width="140">Hãng (Brand)</th>
                                <th>Mẫu Giày (Model)</th>
                                <th width="220">Biến thể</th>
                                <th width="85">SL *</th>
                                <th width="105">Đơn giá</th>
                                <th width="115">Thành tiền</th>
                                <th width="45"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-center p-1">
                                    <img src="https://placehold.co/100x100?text=SP"
                                        class="img-preview rounded shadow-sm"
                                        style="width:80px; height:80px; object-fit:cover; border:1px solid #eee;">
                                </td>
                                <td>
                                    <select class="form-select brand-select" required>
                                        <option value="">Chọn Hãng</option>
                                        <?php foreach ($brands as $brand): ?>
                                            <option value="<?= $brand['category_id'] ?>" data-supplier-id="<?= (int)($brand['supplier_id'] ?? 0) ?>"><?= $brand['category_name'] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select class="form-select product-select" disabled required>
                                        <option value="">Chọn Hãng trước</option>
                                    </select>
                                </td>
                                <td>
                                    <select name="variant_id[]" class="form-select variant-select" disabled required>
                                        <option value="">Chọn Mẫu trước</option>
                                    </select>
                                    <div class="smart-stock-info small mt-1 text-muted"></div>
                                </td>
                                <td>
                                    <input type="number" name="quantity[]" class="form-control text-center fw-bold" min="1" placeholder="SL" required>
                                </td>
                                <td class="text-end fw-semibold text-secondary unit-price-cell">0 đ</td>
                                <td class="text-end fw-bold text-primary line-total-cell">0 đ</td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-link text-danger btn-remove p-0">
                                        <i class="fas fa-times-circle fa-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <td colspan="6" class="text-end fw-bold fs-6">TỔNG TIỀN:</td>
                                <td class="text-end fw-bold fs-6 text-danger" id="detailGrandTotal">0 đ</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>

                <div class="text-end mt-4">
                    <button type="submit" name="save_ticket" class="btn btn-outline-dark btn-sm">
                        <i class="fas fa-save me-2"></i>LƯU ĐỀ NGHỊ
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- KHU VỰC 3: LỊCH SỬ PHIẾU KHO KÈM BỘ LỌC -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 text-dark fw-bold">
            <?php
            if ($importView === 'request') {
                echo $type === 'EXPORT' ? 'DANH SÁCH PHIẾU ĐỀ NGHỊ XUẤT' : 'DANH SÁCH PHIẾU ĐỀ NGHỊ NHẬP';
            } elseif ($type === 'IMPORT') {
                echo 'DANH SÁCH PHIẾU NHẬP KHO';
            } else {
                echo 'DANH SÁCH PHIẾU XUẤT KHO';
            }
            ?>
        </h4>
    </div>

    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body py-2">
            <form method="GET" action="index.php" class="row g-2 align-items-center">
                <input type="hidden" name="page" value="ticket_create">
                <input type="hidden" name="type" value="<?= $type ?>">
                <?php if ($type === 'IMPORT'): ?>
                    <input type="hidden" name="view" value="<?= htmlspecialchars($importView) ?>">
                <?php endif; ?>
                <div class="col-auto">
                    <label class="small fw-bold">Trạng thái:</label>
                    <select name="filter_status" class="form-select form-select-sm">
                        <option value="">Tất cả</option>
                        <?php if ($importView === 'request'): ?>
                            <option value="Chờ duyệt" <?= $filter_status == 'Chờ duyệt' ? 'selected' : '' ?>>Chờ duyệt</option>
                            <option value="Đang xử lý" <?= $filter_status == 'Đang xử lý' ? 'selected' : '' ?>>Đang xử lý</option>
                            <option value="Từ chối duyệt" <?= $filter_status == 'Từ chối duyệt' ? 'selected' : '' ?>>Từ chối duyệt</option>
                            <option value="Đã duyệt" <?= $filter_status == 'Đã duyệt' ? 'selected' : '' ?>>Đã duyệt</option>
                        <?php elseif ($type === 'IMPORT'): ?>
                            <option value="Chờ nhập hàng" <?= $filter_status == 'Chờ nhập hàng' ? 'selected' : '' ?>>Chờ nhập hàng</option>
                            <option value="Đang xử lý" <?= $filter_status == 'Đang xử lý' ? 'selected' : '' ?>>Đang xử lý</option>
                            <option value="Tạm ngừng" <?= $filter_status == 'Tạm ngừng' ? 'selected' : '' ?>>Tạm ngừng</option>
                            <option value="Chờ lập biên bản" <?= $filter_status == 'Chờ lập biên bản' ? 'selected' : '' ?>>Đã nhập (Chờ lập biên bản)</option>
                            <option value="Đã hoàn thành" <?= $filter_status == 'Đã hoàn thành' ? 'selected' : '' ?>>Đã hoàn thành</option>
                        <?php else: ?>
                            <option value="Chờ xử lý" <?= $filter_status == 'Chờ xử lý' ? 'selected' : '' ?>>Đang chờ</option>
                            <option value="Đang xử lý" <?= $filter_status == 'Đang xử lý' ? 'selected' : '' ?>>Đang xử lý</option>
                            <option value="Tạm ngừng" <?= $filter_status == 'Tạm ngừng' ? 'selected' : '' ?>>Tạm ngừng</option>
                            <option value="Đã hoàn thành" <?= $filter_status == 'Đã hoàn thành' ? 'selected' : '' ?>>Hoàn thành</option>
                        <?php endif; ?>
                    </select>
                </div>
                <?php if ($type === 'IMPORT' && $importView === 'warehouse'):
                    $filter_diff = $_GET['filter_diff'] ?? '';
                    if ($filter_diff === 'diff') {
                        $tickets = array_values(array_filter($tickets, fn($t) => ($t['is_diff'] ?? false) === 't' || ($t['is_diff'] ?? false) === true));
                    } elseif ($filter_diff === 'match') {
                        $tickets = array_values(array_filter($tickets, fn($t) => !(($t['is_diff'] ?? false) === 't' || ($t['is_diff'] ?? false) === true)));
                    }
                ?>
                <div class="col-auto">
                    <label class="small fw-bold">Chênh lệch:</label>
                    <select name="filter_diff" class="form-select form-select-sm">
                        <option value="">Tất cả</option>
                        <option value="diff" <?= $filter_diff === 'diff' ? 'selected' : '' ?>>Có chênh lệch</option>
                        <option value="match" <?= $filter_diff === 'match' ? 'selected' : '' ?>>Không chênh lệch</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-auto">
                    <label class="small fw-bold">Từ ngày:</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= $start_date ?>">
                </div>
                <div class="col-auto">
                    <label class="small fw-bold">Đến ngày:</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= $end_date ?>">
                </div>
                <div class="col-auto mt-4">
                    <button type="submit" class="btn btn-secondary btn-sm"><i class="fas fa-filter"></i> Lọc</button>
                    <a href="index.php?page=ticket_create&type=<?= $type ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i> Xóa lọc</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-5">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="ps-3 text-start">Mã Phiếu</th>
                            <?php if ($importView === 'request'): ?>
                                <th>Người tạo</th>
                            <?php endif; ?>
                            <th>Trạng thái</th>
                            <th>Ngày tạo</th>
                            <th><?= $importView === 'request' ? 'Người duyệt' : 'Nhân viên phụ trách' ?></th>
                            <th><?= $importView === 'request' ? 'TG Duyệt' : 'TG Hoàn thành' ?></th>
                            <?php if ($importView === 'warehouse'): ?>
                                <th>Sai lệch</th>
                            <?php endif; ?>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Chưa có phiếu nào.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tickets as $t): ?>
                                <tr id="row-ticket-<?= $t['ticket_id'] ?>">
                                    <td class="ps-3 fw-bold text-primary text-start"><?= htmlspecialchars($t['ticket_code']) ?></td>
                                    <?php if ($importView === 'request'): ?>
                                        <td class="fw-semibold"><?= htmlspecialchars($t['manager_name'] ?: '-') ?></td>
                                    <?php endif; ?>

                                    <td class="ticket-status-cell">
                                        <?php
                                        if ($importView === 'request') {
                                            $dispStatus = in_array($t['status'], ['Chờ duyệt', 'Đang xử lý', 'Từ chối duyệt'], true) ? $t['status'] : 'Đã duyệt';
                                            $bgClass = $dispStatus === 'Chờ duyệt' ? 'bg-warning text-dark' : ($dispStatus === 'Đang xử lý' ? 'bg-info text-dark' : ($dispStatus === 'Từ chối duyệt' ? 'bg-danger text-white' : 'bg-success text-white'));
                                        } else {
                                            $dispStatus = $t['status'];
                                            $bgClass = 'bg-secondary';
                                            if (in_array($t['status'], ['Chờ xử lý', 'Chờ duyệt'], true)) $bgClass = 'bg-warning text-dark';
                                            if (in_array($t['status'], ['Đang xử lý', 'Chờ nhập hàng'], true)) $bgClass = 'bg-info text-dark';
                                            if (in_array($t['status'], ['Tạm ngừng', 'Từ chối duyệt', 'Có sai lệch'], true)) $bgClass = 'bg-danger text-white';
                                            if ($t['status'] === 'Chờ lập biên bản') {
                                                $dispStatus = 'Đã nhập — Chờ lập biên bản';
                                                $bgClass = 'bg-primary text-white';
                                            }
                                            if ($t['status'] === 'Đã nhập') $bgClass = 'bg-primary text-white';
                                            if ($t['status'] === 'Đã hoàn thành') $bgClass = 'bg-success text-white';
                                        }
                                        ?>
                                        <span class="badge <?= $bgClass ?>"><?= htmlspecialchars($dispStatus) ?></span>
                                    </td>

                                    <td><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>

                                    <?php if ($importView === 'request'): ?>
                                        <?php if (!empty($t['approved_by_name'])): ?>
                                            <td class="fw-bold"><i class="fas fa-user-shield text-primary"></i> <?= htmlspecialchars($t['approved_by_name']) ?></td>
                                        <?php else: ?>
                                            <td class="text-muted fst-italic">Trống</td>
                                        <?php endif; ?>

                                        <?php if (!empty($t['approved_at'])): ?>
                                            <td class="text-success fw-bold ticket-time-cell"><?= date('d/m/Y H:i', strtotime($t['approved_at'])) ?></td>
                                        <?php else: ?>
                                            <td class="text-muted fst-italic ticket-time-cell">-</td>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if (!empty($t['staff_name'])): ?>
                                            <td class="fw-bold"><i class="fas fa-user-check text-success"></i> <?= htmlspecialchars($t['staff_name']) ?></td>
                                        <?php else: ?>
                                            <td class="text-muted fst-italic">Trống</td>
                                        <?php endif; ?>

                                        <?php if (in_array($t['status'], ['Đã hoàn thành', 'Có sai lệch', 'Đã nhập', 'Chờ lập biên bản'], true) && !empty($t['completed_at'])): ?>
                                            <td class="text-success fw-bold ticket-time-cell"><?= date('d/m/Y H:i', strtotime($t['completed_at'])) ?></td>
                                        <?php else: ?>
                                            <td class="text-muted fst-italic ticket-time-cell">-</td>
                                        <?php endif; ?>
                                        <?php if ($importView === 'warehouse'): ?>
                                            <td>
                                                <?php if (($t['is_diff'] ?? false) === 't' || ($t['is_diff'] ?? false) === true): ?>
                                                    <i class="fas fa-check-square text-danger fs-5" title="Có sai lệch số lượng"></i>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <td>
                                        <?php if ($importView === 'request'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-info"
                                                onclick="openRequestDetailModal(<?= (int)$t['ticket_id'] ?>)"
                                                title="Xem chi tiết phiếu đề nghị">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <?php if ($t['status'] === 'Chờ duyệt'): ?>
                                                <button type="button" class="btn btn-sm btn-warning"
                                                    onclick="openEditRequestModal(<?= (int)$t['ticket_id'] ?>)"
                                                    title="Sửa phiếu đề nghị">
                                                    <i class="fas fa-edit"></i>
                                                </button>

                                                <form action="index.php?page=ticket_create" method="POST" class="d-inline form-delete-ticket" onsubmit="return confirm('Chắc chắn xóa phiếu đề nghị này?');">
                                                    <input type="hidden" name="ticket_id" value="<?= $t['ticket_id'] ?>">
                                                    <input type="hidden" name="return_type" value="<?= $type ?>">
                                                    <button type="submit" name="delete_ticket" class="btn btn-sm btn-outline-danger" title="Xóa phiếu">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted small ms-1 lock-span"><i class="fas fa-lock"></i> Khóa sửa</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-info btn-view-details"
                                                data-bs-toggle="modal" data-bs-target="#ticketDetailModal"
                                                data-ticket-id="<?= $t['ticket_id'] ?>"
                                                data-ticket-code="<?= htmlspecialchars($t['ticket_code'] ?? '') ?>"
                                                data-ticket-status="<?= htmlspecialchars($t['status'] ?? '') ?>"
                                                data-ticket-order="<?= htmlspecialchars($t['order_code'] ?? '') ?>"
                                                data-ticket-created="<?= !empty($t['created_at']) ? date('d/m/Y H:i', strtotime($t['created_at'])) : '-' ?>"
                                                data-ticket-completed="<?= !empty($t['completed_at']) ? date('d/m/Y H:i', strtotime($t['completed_at'])) : '-' ?>"
                                                data-ticket-creator="<?= htmlspecialchars($t['accountant_name'] ?? $t['manager_name'] ?? '-') ?>"
                                                data-ticket-staff="<?= htmlspecialchars($t['staff_name'] ?? '-') ?>"
                                                data-ticket-note="<?= htmlspecialchars($t['note'] ?? '-') ?>"
                                                title="Xem chi tiết">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <?php if ($type === 'IMPORT' && $t['status'] === 'Có sai lệch' && empty($t['parent_ticket_id'])): ?>
                                                <button type="button" class="btn btn-sm btn-danger fw-bold ms-1"
                                                    data-bs-toggle="modal" data-bs-target="#managerSuppModal"
                                                    onclick="document.getElementById('mgr_supp_parent_id').value='<?= $t['ticket_id'] ?>'; document.getElementById('mgr_supp_code').value='<?= htmlspecialchars($t['ticket_code']) ?>';"
                                                    title="Tạo phiếu nhập bù">
                                                    <i class="fas fa-plus-circle"></i> Nhập bù
                                                </button>
                                            <?php endif; ?>

                                            <?php
                                            $curRoleUp = strtoupper($_SESSION['role'] ?? '');
                                            $canEditWarehouseTicket = ($curRoleUp !== 'OWNER') && !($type === 'IMPORT' && $importView === 'warehouse' && $curRoleUp === 'MANAGER');
                                            if ($canEditWarehouseTicket && in_array($t['status'], ['Chờ xử lý', 'Tạm ngừng', 'Chờ nhập hàng'], true)):
                                            ?>

                                                <button type="button" class="btn btn-sm btn-warning btn-change-staff"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#changeStaffModal"
                                                    data-ticket-id="<?= $t['ticket_id'] ?>"
                                                    data-ticket-code="<?= $t['ticket_code'] ?>"
                                                    data-staff-id="<?= (int)($t['staff_id'] ?? 0) ?>"
                                                    data-staff-name="<?= htmlspecialchars($t['staff_name'] ?? 'Chưa chỉ định') ?>"
                                                    data-ticket-note="<?= htmlspecialchars($t['note'] ?? '') ?>"
                                                    title="Chỉnh sửa nhân viên & ghi chú">
                                                    <i class="fas fa-user-edit"></i>
                                                </button>

                                                <?php if ($t['status'] === 'Chờ xử lý'): ?>
                                                    <form action="index.php?page=ticket_create" method="POST" class="d-inline form-delete-ticket" onsubmit="return confirm('Chắc chắn xóa phiếu này?');">
                                                        <input type="hidden" name="ticket_id" value="<?= $t['ticket_id'] ?>">
                                                        <input type="hidden" name="return_type" value="<?= $type ?>">
                                                        <button type="submit" name="delete_ticket" class="btn btn-sm btn-outline-danger" title="Xóa phiếu">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                            <?php else: ?>
                                                <span class="text-muted small ms-1 lock-span"><i class="fas fa-lock"></i> Khóa sửa</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<!-- MODAL ĐỔI NHÂN VIÊN KHI PHIẾU BỊ PENDING / PAUSED -->
<div class="modal fade" id="changeStaffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><?= ($type === 'IMPORT' && $importView === 'request') ? 'Chỉ định lại Người duyệt' : 'Chỉ định lại Nhân viên' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="index.php?page=ticket_reassign" method="POST" onsubmit="return confirm('⚠️ Bạn có chắc chắn muốn lưu thay đổi này?');">
                <div class="modal-body">
                    <?php if ($type === 'IMPORT' && $importView === 'request'): ?>
                        <input type="hidden" name="is_request_approver" value="1">
                        <p class="small text-danger">Phiếu đề nghị chưa được duyệt. Bạn có thể chỉ định lại Chủ cửa hàng phê duyệt.</p>
                    <?php else: ?>
                        <p class="small text-danger">Phiếu này đang ở trạng thái <strong>Đang chờ</strong> hoặc <strong>Tạm ngừng</strong>. Bạn có thể chỉ định lại nhân viên thực hiện.</p>
                    <?php endif; ?>
                    <input type="hidden" name="ticket_id" id="modal_ticket_id">
                    <input type="hidden" name="return_type" value="<?= $type ?>">

                    <div class="mb-3">
                        <label class="form-label fw-bold">Mã Phiếu</label>
                        <input type="text" id="modal_ticket_code" class="form-control bg-light" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= ($type === 'IMPORT' && $importView === 'request') ? 'Người duyệt hiện tại' : 'Nhân viên hiện tại' ?></label>
                        <input type="text" id="modal_current_staff" class="form-control bg-light text-muted" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= ($type === 'IMPORT' && $importView === 'request') ? 'Chọn Người duyệt mới *' : 'Chọn Nhân viên thực hiện *' ?></label>
                        <select name="new_staff_id" id="modal_new_staff_id" class="form-select" required>
                            <option value="">-- Chọn thay thế --</option>
                            <?php $reassignList = ($type === 'IMPORT' && $importView === 'request') ? $owners : $staffs; ?>
                            <?php foreach ($reassignList as $person): ?>
                                <option value="<?= $person['user_id'] ?>"><?= htmlspecialchars($person['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Ghi chú phiếu</label>
                        <textarea name="note" id="modal_ticket_note" class="form-control" rows="3" style="min-height: 76px;" placeholder="Nhập ghi chú cho phiếu (nếu có)..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
</div>


<!-- MODAL XEM CHI TIẾT PHIẾU -->
<style>
    #ticketDetailModal .custom-table {
        font-size: 0.85rem !important;
    }
    #ticketDetailModal .custom-table th,
    #ticketDetailModal .custom-table td {
        padding: 0.38rem 0.42rem !important;
        vertical-align: middle;
    }
    #ticketDetailModal .custom-table .fs-5 {
        font-size: 0.95rem !important;
    }
    #ticketDetailModal .custom-table img {
        width: 52px !important;
        height: 52px !important;
    }
</style>
<div class="modal fade" id="ticketDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl" style="max-width: 90%;">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-primary">
                    <i class="fas fa-file-invoice me-2"></i> Chi tiết phiếu: <span id="view_ticket_code" class="text-dark"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="ticketDetailHeaderInfo" class="p-3 small border-bottom" style="background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.15) !important;"></div>
                <div class="table-responsive">
                    <table class="align-middle mb-0 text-center w-100 custom-table">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 6%">Hình ảnh</th>
                                <th style="width: 6%">Hãng</th>
                                <th style="width: 13%">Tên sản phẩm</th>
                                <th style="width: 9%">Phân loại</th>
                                <th style="width: 6%">SL yêu cầu</th>
                                <th style="width: 6%">SL thực tế</th>
                                <th style="width: 6%">Chênh lệch</th>
                                <th style="width: 9%" class="text-end">Đơn giá</th>
                                <th style="width: 9%" class="text-end">Thành tiền</th>
                                <th style="width: 10%">Vị trí</th>
                                <th style="width: 14%">Ghi chú</th>
                                <th id="th_detail_qr_col" style="width: 6%" class="text-center d-none">Mã QR</th>
                            </tr>
                        </thead>

                        <tbody id="detailModalBody">
                        </tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer justify-content-end gap-2">
                <?php if ($importView === 'warehouse'): ?>
                    <a id="btn_export_import_ticket_pdf" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold d-none">
                        <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                    </a>
                <?php endif; ?>
                <?php if (strtoupper($_SESSION['role'] ?? '') === 'ACCOUNTANT' && $importView === 'warehouse'): ?>
                    <form id="unlockImportForm" method="POST" action="index.php?page=<?= $type === 'EXPORT' ? 'workflow_unlock_export_ticket' : 'workflow_unlock_import_ticket' ?>" class="d-none m-0" onsubmit="return confirm('Mở khóa phiếu kho này để nhân viên chỉnh sửa lại số lượng/vị trí?');">
                        <input type="hidden" name="ticket_id" id="unlock_ticket_id" value="">
                        <button type="submit" class="btn btn-sm btn-outline-dark fw-bold">
                            <i class="fas fa-unlock me-1"></i>Mở khóa cho NV sửa
                        </button>
                    </form>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
            <!-- Modal Xem Tất Cả Vị Trí Lưu Kho (allLocationsModal) -->
            <div class="modal fade" id="allLocationsModal" tabindex="-1" data-bs-backdrop="false" style="background: rgba(0,0,0,0.45); z-index: 1065;">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content shadow-lg border-0">
                        <div class="modal-header bg-dark text-white py-2">
                            <h6 class="modal-title fw-bold mb-0">
                                <i class="fas fa-map-marker-alt text-danger me-2"></i>
                                <span id="allLocationsModalTitle">Tất cả vị trí lưu kho</span>
                            </h6>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body" id="allLocationsModalBody" style="max-height: 60vh; overflow-y: auto;"></div>
                        <div class="modal-footer py-2">
                            <span class="me-auto small text-muted fw-bold" id="allLocationsModalCount"></span>
                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Modal In Mã QR (simpleQRModal) -->
            <div class="modal fade" id="simpleQRModal" tabindex="-1" data-bs-backdrop="false" style="background: none; z-index: 1060;">
                <div class="modal-dialog modal-sm modal-dialog-centered" style="box-shadow: 0 10px 50px rgba(0,0,0,0.2);">
                    <div class="modal-content" style="border: 2px solid #000;">
                        <div class="modal-header p-2 border-0">
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body pt-0" id="qrContentArea">
                        </div>
                        <div class="modal-footer p-2 border-0">
                            <button type="button" class="btn btn-dark w-100 fw-bold" onclick="startPrint()">IN MÃ QR</button>
                        </div>
                    </div>
                </div>
            </div>

            <style>
                @media print {
                    body * {
                        visibility: hidden;
                    }

                    #qrContentArea,
                    #qrContentArea * {
                        visibility: visible;
                    }

                    #qrContentArea {
                        position: absolute;
                        left: 0;
                        top: 0;
                        width: 100%;
                        text-align: center;
                    }
                }
            </style>

        </div>
    </div>
</div>
<!-- MODAL TẠO PHIẾU NHẬP BÙ (MANAGER) -->
<div class="modal fade" id="managerSuppModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_create_supplementary">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-plus-circle me-2"></i>Tạo Phiếu Nhập Bù (0 đồng)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="parent_ticket_id" id="mgr_supp_parent_id">
                    <input type="hidden" name="return_page" value="ticket_create&type=IMPORT">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Phiếu nhập gốc</label>
                        <input type="text" id="mgr_supp_code" class="form-control bg-light fw-bold" readonly>
                    </div>
                    <div class="alert alert-info small py-2">
                        Hệ thống tự động tính số lượng còn thiếu theo từng biến thể. Giá trị thanh toán mặc định: <strong>0 đồng</strong> (kế thừa hóa đơn &amp; phiếu chi gốc).
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Chọn nhân viên nhận hàng đợt này *</label>
                        <select name="staff_id" class="form-select" required>
                            <option value="">-- Chọn nhân viên --</option>
                            <?php foreach ($staffs as $staff): ?>
                                <option value="<?= $staff['user_id'] ?>"><?= htmlspecialchars($staff['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold">Ghi chú</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Ghi chú đợt nhập bù..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-danger fw-bold">Xác nhận tạo phiếu nhập bù</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL XEM CHI TIẾT PHIẾU ĐỀ NGHỊ NHẬP (Chỉ gồm thông tin phiếu đề nghị, không có QR) -->
<style>
    #requestDetailModal thead th {
        color: #ffffff !important;
        background: rgba(0, 0, 0, 0.5) !important;
    }
    #requestDetailModal tbody td {
        color: #ffffff !important;
    }
</style>
<div class="modal fade" id="requestDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content" style="background: rgba(20,22,26,0.85); backdrop-filter: blur(16px); color: #fff; border: 1px solid rgba(255,255,255,0.2);">
            <div class="modal-header" style="background: rgba(0,0,0,0.35); border-bottom: 1px solid rgba(255,255,255,0.15);">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-file-alt me-2"></i>Chi tiết phiếu đề nghị: <span id="req_detail_code" class="text-warning">...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="req_detail_body">
                <div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>
            </div>
            <div class="modal-footer justify-content-end gap-2" style="border-top: 1px solid rgba(255,255,255,0.15);">
                <a id="req_detail_pdf_btn" href="#" target="_blank" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                </a>
                <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>
<script>
window.openRequestDetailModal = async function(ticketId) {
    const modalEl = document.getElementById('requestDetailModal');
    const bodyEl = document.getElementById('req_detail_body');
    const codeEl = document.getElementById('req_detail_code');
    if (!modalEl || !bodyEl) return;

    codeEl.textContent = '#' + ticketId;
    const pdfBtn = document.getElementById('req_detail_pdf_btn');
    if (pdfBtn) pdfBtn.href = `index.php?page=workflow_export_pdf&ticket_id=${ticketId}`;
    bodyEl.innerHTML = '<div class="text-center py-4 text-white-50"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải...</div>';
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
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        const fmtDt = raw => {
            if (!raw) return '-';
            const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
            return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
        };
        const reqDispStatus = (tk.status === 'Chờ duyệt' || tk.status === 'Đang xử lý' || tk.status === 'Từ chối duyệt') ? tk.status : 'Đã duyệt';
        const badgeMap = {
            'Chờ duyệt':     'bg-warning text-dark',
            'Đang xử lý':    'bg-info text-dark',
            'Từ chối duyệt': 'bg-danger',
            'Đã duyệt':      'bg-success'
        };
        const bCls = badgeMap[reqDispStatus] || 'bg-secondary';

        let html = `
            <div class="p-3 rounded mb-3 small" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Mã phiếu:</strong> ${esc(tk.request_code || tk.ticket_code)}</div>
                    <div class="col-md-4"><strong>Người duyệt:</strong> ${esc(tk.approved_by_name || '-')}</div>
                    <div class="col-md-4"><strong>Trạng thái:</strong> <span class="badge ${bCls}">${esc(reqDispStatus)}</span></div>
                    <div class="col-md-4"><strong>Ngày tạo:</strong> ${esc(fmtDt(tk.created_at))}</div>
                    <div class="col-md-4"><strong>Người tạo:</strong> ${esc(tk.manager_name || '-')}</div>
                    <div class="col-md-4"><strong>Ghi chú:</strong> ${esc(tk.note || '-')}</div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle text-center text-white mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                    <thead style="background: rgba(0,0,0,0.45);">
                        <tr>
                            <th>Ảnh</th>
                            <th>Mã SKU</th>
                            <th>Hãng</th>
                            <th class="text-start">Tên sản phẩm</th>
                            <th>Biến thể</th>
                            <th>SL</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${(() => {
                            let grandTotal = 0;
                            const rowsHtml = (d.details || []).map(it => {
                                const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
                                const unit = Number(it.import_price || 0);
                                const qty = Number(it.quantity || 0);
                                const sub = unit * qty;
                                grandTotal += sub;
                                return `
                                    <tr>
                                        <td class="p-1"><img src="${img}" class="rounded" style="width:48px;height:48px;object-fit:cover;"></td>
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
                                    <td colspan="7" class="text-end fw-bold">TỔNG TIỀN:</td>
                                    <td class="text-end fw-bold text-warning">${grandTotal.toLocaleString('vi-VN')} đ</td>
                                </tr>
                            `;
                        })()}
                    </tbody>
                </table>
            </div>
        `;

        // Hiển thị thông tin đơn mua hàng nếu đã được Kế toán khởi tạo
        if (d.purchase_order) {
            html += `
                <div class="mt-3 p-2 px-3 rounded d-flex justify-content-between align-items-center small" style="background: rgba(25, 135, 84, 0.2); border: 1px solid #198754;">
                    <span><i class="fas fa-check-circle text-success me-1"></i>Đã có Đơn mua hàng: <strong class="text-warning">${esc(d.purchase_order.order_code)}</strong></span>
                    <a href="index.php?page=purchase_orders" class="btn btn-sm btn-outline-light fw-bold">Xem Đơn mua hàng</a>
                </div>
            `;
        }

        bodyEl.innerHTML = html;
    } catch (e) {
        bodyEl.innerHTML = '<div class="alert alert-danger">Lỗi kết nối máy chủ!</div>';
    }
};
</script>

<!-- MODAL SỬA PHIẾU ĐỀ NGHỊ NHẬP (Chỉ khi Chờ duyệt: sửa người duyệt, ghi chú & sản phẩm bên trong) -->
<style>
    #editRequestModal .modal-content {
        background: rgba(20, 22, 26, 0.90) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #editRequestModal .modal-header,
    #editRequestModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #editRequestModal thead th {
        color: #ffffff !important;
        background: rgba(0, 0, 0, 0.5) !important;
    }
    #editRequestModal tbody td {
        color: #ffffff !important;
    }
</style>
<div class="modal fade" id="editRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <form id="editRequestForm" method="POST" action="index.php?page=<?= $type === 'EXPORT' ? 'workflow_update_export_request' : 'workflow_update_import_request' ?>">
                <input type="hidden" name="request_id" id="edit_req_id" value="">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-edit me-2 text-warning"></i>Sửa phiếu đề nghị: <span id="edit_req_code" class="text-warning">...</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="edit_req_loading" class="text-center py-4 text-white-50">
                        <i class="fas fa-spinner fa-spin fa-2x"></i><br>Đang tải dữ liệu...
                    </div>
                    <div id="edit_req_error" class="alert alert-danger d-none"></div>
                    <div id="edit_req_content" class="d-none">
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-white-50">Nhà cung cấp</label>
                                <input type="text" id="edit_req_supplier" class="form-control form-control-sm bg-dark text-warning fw-bold border-secondary" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-white-50">Người duyệt *</label>
                                <select name="approved_id" id="edit_req_approved_id" class="form-select form-select-sm bg-dark text-white border-secondary" required>
                                    <option value="">-- Chọn người duyệt --</option>
                                    <?php foreach ($owners as $own): ?>
                                        <option value="<?= (int)$own['user_id'] ?>"><?= htmlspecialchars($own['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($type === 'EXPORT'): ?>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-white-50">Đơn vị xuất *</label>
                                    <input type="text" name="buyer_unit" id="edit_req_buyer_unit" class="form-control form-control-sm bg-dark text-white border-secondary" value="Cửa hàng Giày" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-white-50">Loại xuất *</label>
                                    <select name="export_type" id="edit_req_export_type" class="form-select form-select-sm bg-dark text-white border-secondary" required>
                                        <option value="Xuất kho kiêm vận chuyển nội bộ">Xuất kho kiêm vận chuyển nội bộ</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-white-50">Địa chỉ nhận *</label>
                                    <textarea name="receiver_address" id="edit_req_buyer_address" class="form-control form-control-sm bg-dark text-white border-secondary" rows="3" style="min-height: 72px;" required></textarea>
                                </div>
                            <?php else: ?>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-white-50">Đơn vị mua hàng *</label>
                                    <input type="text" name="buyer_unit" id="edit_req_buyer_unit" class="form-control form-control-sm bg-dark text-white border-secondary" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-white-50">Địa chỉ *</label>
                                    <textarea name="buyer_address" id="edit_req_buyer_address" class="form-control form-control-sm bg-dark text-white border-secondary" rows="3" style="min-height: 72px;" required></textarea>
                                </div>
                            <?php endif; ?>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-white-50">Ghi chú</label>
                                <textarea name="note" id="edit_req_note" class="form-control form-control-sm bg-dark text-white border-secondary" rows="3" style="min-height: 72px;" placeholder="Ghi chú đề nghị..."></textarea>
                            </div>
                        </div>

                        <div class="p-2 rounded mb-3" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16);">
                            <div class="small fw-bold text-warning mb-2"><i class="fas fa-plus-circle me-1"></i>Thêm sản phẩm vào phiếu (nếu trùng sản phẩm đã có sẽ tự cộng dồn số lượng)</div>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small mb-1 text-white-50">Hãng giày</label>
                                    <select id="edit_add_brand" class="form-select form-select-sm bg-dark text-white border-secondary">
                                        <option value="">-- Chọn Hãng --</option>
                                        <?php foreach ($brands as $b): ?>
                                            <option value="<?= (int)$b['category_id'] ?>" data-supplier-id="<?= (int)($b['supplier_id'] ?? 0) ?>"><?= htmlspecialchars($b['category_name'] ?? $b['name'] ?? '') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1 text-white-50">Mẫu giày</label>
                                    <select id="edit_add_product" class="form-select form-select-sm bg-dark text-white border-secondary" disabled>
                                        <option value="">Chọn Hãng trước</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1 text-white-50">Biến thể (Màu - Size)</label>
                                    <select id="edit_add_variant" class="form-select form-select-sm bg-dark text-white border-secondary" disabled>
                                        <option value="">Chọn Mẫu trước</option>
                                    </select>
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label small mb-1 text-white-50">SL</label>
                                    <input type="number" id="edit_add_qty" class="form-control form-control-sm bg-dark text-white border-secondary text-center" min="1" placeholder="SL">
                                </div>
                                <div class="col-md-2">
                                    <button type="button" id="edit_btn_add_item" class="btn btn-sm btn-warning fw-bold w-100">
                                        <i class="fas fa-plus me-1"></i>Thêm
                                    </button>
                                </div>
                            </div>
                            <div id="edit_add_stock_info" class="small text-info mt-2 d-none"></div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle text-center text-white mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                                <thead>
                                    <tr>
                                        <th width="56">Ảnh</th>
                                        <th>SKU</th>
                                        <th>Hãng</th>
                                        <th class="text-start">Tên sản phẩm</th>
                                        <th>Biến thể</th>
                                        <th width="95">Số lượng</th>
                                        <th class="text-end">Đơn giá</th>
                                        <th class="text-end">Thành tiền</th>
                                        <th width="50">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody id="edit_req_items_tbody"></tbody>
                                <tfoot>
                                    <tr style="background: rgba(0,0,0,0.35);">
                                        <td colspan="7" class="text-end fw-bold">TỔNG TIỀN:</td>
                                        <td class="text-end fw-bold text-warning" id="edit_req_grand_total">0 đ</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" id="edit_req_submit_btn" class="btn btn-warning btn-sm fw-bold px-4">
                        <i class="fas fa-save me-1"></i>Lưu thay đổi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function() {
    let editItems = [];
    let currentSupplierId = 0;

    const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');

    function renderEditItems() {
        const tbody = document.getElementById('edit_req_items_tbody');
        const totalEl = document.getElementById('edit_req_grand_total');
        if (!tbody) return;
        if (editItems.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="py-3 text-white-50 fst-italic">Chưa có sản phẩm nào. Vui lòng thêm ít nhất 1 sản phẩm.</td></tr>';
            if (totalEl) totalEl.textContent = '0 đ';
            return;
        }
        let grandTotal = 0;
        tbody.innerHTML = editItems.map((it, idx) => {
            const img = resolveProductImg(it.product_image, 'assets/images/placeholder.png');
            const unit = Number(it.import_price || 0);
            const qty = Number(it.quantity || 1);
            const sub = unit * qty;
            grandTotal += sub;
            return `
                <tr>
                    <td class="p-1">
                        <input type="hidden" name="variant_id[]" value="${it.variant_id}">
                        <img src="${esc(img)}" class="rounded bg-white" style="width:42px;height:42px;object-fit:contain;">
                    </td>
                    <td class="small fw-bold text-warning">${esc(it.sku || 'N/A')}</td>
                    <td class="small fw-bold">${esc(it.brand || '')}</td>
                    <td class="text-start fw-semibold">${esc(it.product_name || '')}</td>
                    <td><span class="badge border" style="background:rgba(255,255,255,0.15);">${esc(it.color)} - Size ${esc(it.size)}</span></td>
                    <td>
                        <input type="number" name="quantity[]" class="form-control form-control-sm bg-dark text-white border-secondary text-center fw-bold edit-item-qty"
                               data-idx="${idx}" min="1" value="${qty}" required>
                    </td>
                    <td class="text-end small">${unit.toLocaleString('vi-VN')} đ</td>
                    <td class="text-end fw-bold text-warning">${sub.toLocaleString('vi-VN')} đ</td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-danger edit-item-remove" data-idx="${idx}" title="Xóa dòng">
                            <i class="fas fa-times"></i>
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
        if (totalEl) totalEl.textContent = grandTotal.toLocaleString('vi-VN') + ' đ';

        tbody.querySelectorAll('.edit-item-qty').forEach(inp => {
            inp.addEventListener('input', function() {
                const i = Number(this.dataset.idx);
                const val = Math.max(1, parseInt(this.value, 10) || 1);
                if (editItems[i]) {
                    editItems[i].quantity = val;
                    let gt = 0;
                    editItems.forEach(x => gt += Number(x.import_price || 0) * Number(x.quantity || 0));
                    const row = this.closest('tr');
                    const subCell = row ? row.children[7] : null;
                    if (subCell) subCell.textContent = (Number(editItems[i].import_price || 0) * val).toLocaleString('vi-VN') + ' đ';
                    if (totalEl) totalEl.textContent = gt.toLocaleString('vi-VN') + ' đ';
                }
            });
        });
        tbody.querySelectorAll('.edit-item-remove').forEach(btn => {
            btn.addEventListener('click', function() {
                const i = Number(this.dataset.idx);
                editItems.splice(i, 1);
                renderEditItems();
            });
        });
    }

    function filterEditBrands(supplierId) {
        const sid = String(supplierId || '');
        const sel = document.getElementById('edit_add_brand');
        if (!sel) return;
        sel.value = '';
        Array.from(sel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; opt.disabled = false; return; }
            const match = (sid === '' || sid === '0' || String(opt.getAttribute('data-supplier-id') || '') === sid);
            opt.hidden = !match;
            opt.disabled = !match;
        });
        const pSel = document.getElementById('edit_add_product');
        const vSel = document.getElementById('edit_add_variant');
        if (pSel) { pSel.innerHTML = '<option value="">Chọn Hãng trước</option>'; pSel.disabled = true; }
        if (vSel) { vSel.innerHTML = '<option value="">Chọn Mẫu trước</option>'; vSel.disabled = true; }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const bSel = document.getElementById('edit_add_brand');
        const pSel = document.getElementById('edit_add_product');
        const vSel = document.getElementById('edit_add_variant');
        const addBtn = document.getElementById('edit_btn_add_item');
        const editForm = document.getElementById('editRequestForm');

        if (bSel) {
            bSel.addEventListener('change', async function() {
                const bid = this.value;
                pSel.innerHTML = '<option value="">Đang tải...</option>';
                pSel.disabled = true;
                vSel.innerHTML = '<option value="">Chọn Mẫu trước</option>';
                vSel.disabled = true;
                if (!bid) { pSel.innerHTML = '<option value="">Chọn Hãng trước</option>'; return; }
                try {
                    const res = await fetch(`index.php?page=tickets&action=get_products&brand_id=${bid}`);
                    const data = await res.json();
                    pSel.innerHTML = '<option value="">-- Chọn Mẫu Giày --</option>' +
                        (Array.isArray(data) ? data.map(p => `<option value="${p.product_id}">${esc(p.product_name)}</option>`).join('') : '');
                    pSel.disabled = false;
                } catch (e) {
                    pSel.innerHTML = '<option value="">Lỗi tải mẫu giày</option>';
                }
            });
        }

        if (pSel) {
            pSel.addEventListener('change', async function() {
                const pid = this.value;
                vSel.innerHTML = '<option value="">Đang tải...</option>';
                vSel.disabled = true;
                if (!pid) { vSel.innerHTML = '<option value="">Chọn Mẫu trước</option>'; return; }
                try {
                    const editReqType = <?= json_encode($type) ?>;
                    const res = await fetch(`index.php?page=tickets&action=get_variants&product_id=${pid}&type=${editReqType}`);
                    const data = await res.json();
                    const variants = Array.isArray(data) ? data : (data.variants || []);
                    const prodImg = (!Array.isArray(data) && (data.product_image || data.image)) ? (data.product_image || data.image) : '';
                    const stockInfoEl = document.getElementById('edit_add_stock_info');
                    if (stockInfoEl) { stockInfoEl.classList.add('d-none'); stockInfoEl.innerHTML = ''; }
                    vSel.innerHTML = '<option value="">-- Chọn Biến thể --</option>' +
                        variants.map(v => {
                            const price = Number(v.import_price || 0);
                            const vImg = v.product_image || v.image || prodImg || '';
                            const avail = (v.available_stock !== undefined && v.available_stock !== null)
                                ? Number(v.available_stock)
                                : Math.max(0, Number(v.stock || 0) - Number(v.reserved_stock || 0));
                            return `<option value="${v.variant_id}" data-sku="${esc(v.sku || '')}" data-color="${esc(v.color || '')}" data-size="${esc(v.size || '')}" data-price="${price}" data-img="${esc(vImg)}" data-stock="${avail}">${esc(v.color)} - Size ${esc(v.size)} (Tồn: ${avail} đôi | ${price.toLocaleString('vi-VN')} đ)</option>`;
                        }).join('');
                    vSel.disabled = false;
                } catch (e) {
                    vSel.innerHTML = '<option value="">Lỗi tải biến thể</option>';
                }
            });
        }

        if (vSel) {
            vSel.addEventListener('change', function() {
                const stockInfoEl = document.getElementById('edit_add_stock_info');
                if (!stockInfoEl) return;
                if (!this.value) {
                    stockInfoEl.classList.add('d-none');
                    stockInfoEl.innerHTML = '';
                    return;
                }
                const opt = this.options[this.selectedIndex];
                const avail = Number(opt?.dataset?.stock || 0);
                const price = Number(opt?.dataset?.price || 0);
                stockInfoEl.innerHTML = `<i class="fas fa-boxes me-1"></i>Tồn kho khả dụng hiện tại: <strong class="text-warning">${avail} đôi</strong> &nbsp;|&nbsp; Đơn giá: <strong>${price.toLocaleString('vi-VN')} đ</strong>`;
                stockInfoEl.classList.remove('d-none');
            });
        }

        if (addBtn) {
            addBtn.addEventListener('click', function() {
                if (!vSel || !vSel.value) {
                    alert('Vui lòng chọn Hãng, Mẫu giày và Biến thể cần thêm!');
                    return;
                }
                const opt = vSel.options[vSel.selectedIndex];
                const vid = parseInt(vSel.value, 10);
                const price = Number(opt.dataset.price || 0);
                if (price <= 0) {
                    alert('⚠️ Sản phẩm này chưa được gán giá nhập (0 đ)! Vui lòng vào Quản lý giá sản phẩm để thiết lập giá trước.');
                    return;
                }
                const rawQty = parseInt(document.getElementById('edit_add_qty')?.value || '', 10);
                if (!rawQty || rawQty <= 0) {
                    alert('Vui lòng nhập số lượng hợp lệ (> 0)!');
                    document.getElementById('edit_add_qty')?.focus();
                    return;
                }
                const qty = rawQty;
                const existing = editItems.find(x => Number(x.variant_id) === vid);
                if (existing) {
                    existing.quantity = Number(existing.quantity || 0) + qty;
                } else {
                    editItems.push({
                        variant_id: vid,
                        sku: opt.dataset.sku || 'N/A',
                        brand: bSel.options[bSel.selectedIndex]?.textContent || '',
                        product_name: pSel.options[pSel.selectedIndex]?.textContent || '',
                        color: opt.dataset.color || '',
                        size: opt.dataset.size || '',
                        import_price: price,
                        product_image: opt.dataset.img || '',
                        quantity: qty
                    });
                }
                renderEditItems();
                document.getElementById('edit_add_qty').value = '';
            });
        }

        if (editForm) {
            editForm.addEventListener('submit', function(e) {
                if (editItems.length === 0) {
                    e.preventDefault();
                    alert('Phiếu đề nghị phải có ít nhất 1 sản phẩm!');
                    return false;
                }
                for (const it of editItems) {
                    if (Number(it.import_price || 0) <= 0) {
                        e.preventDefault();
                        alert('⚠️ Có sản phẩm chưa được gán giá nhập (0 đ)! Không thể lưu.');
                        return false;
                    }
                }
            });
        }
    });

    window.openEditRequestModal = async function(requestId) {
        const modalEl = document.getElementById('editRequestModal');
        const loadingEl = document.getElementById('edit_req_loading');
        const errEl = document.getElementById('edit_req_error');
        const contentEl = document.getElementById('edit_req_content');
        const submitBtn = document.getElementById('edit_req_submit_btn');
        if (!modalEl) return;

        document.getElementById('edit_req_id').value = requestId;
        document.getElementById('edit_req_code').textContent = '#' + requestId;
        loadingEl.classList.remove('d-none');
        errEl.classList.add('d-none');
        contentEl.classList.add('d-none');
        submitBtn.disabled = true;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        try {
            const res = await fetch(`index.php?page=workflow_bundle_ajax&request_id=${requestId}`);
            const json = await res.json();
            loadingEl.classList.add('d-none');
            if (json.status !== 'success') {
                errEl.textContent = json.message || 'Không thể tải dữ liệu phiếu đề nghị.';
                errEl.classList.remove('d-none');
                return;
            }
            const tk = json.data.ticket;
            document.getElementById('edit_req_code').textContent = tk.request_code || tk.ticket_code;
            if (tk.status !== 'Chờ duyệt') {
                errEl.textContent = `Phiếu đang ở trạng thái "${tk.status}", không thể chỉnh sửa (chỉ được sửa khi Chờ duyệt).`;
                errEl.classList.remove('d-none');
                return;
            }
            document.getElementById('edit_req_supplier').value = tk.supplier_name || '-';
            document.getElementById('edit_req_approved_id').value = tk.approved_id || '';
            const buEl = document.getElementById('edit_req_buyer_unit');
            if (buEl) buEl.value = tk.buyer_unit || 'Cửa hàng Giày';
            const expTypeEl = document.getElementById('edit_req_export_type');
            if (expTypeEl) expTypeEl.value = tk.export_type || 'Xuất kho kiêm vận chuyển nội bộ';
            const addrEl = document.getElementById('edit_req_buyer_address');
            if (addrEl) addrEl.value = (tk.request_type === 'EXPORT') ? (tk.receiver_address || '') : (tk.buyer_address || '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM');
            document.getElementById('edit_req_note').value = tk.note || '';
            currentSupplierId = Number(tk.supplier_id || 0);
            filterEditBrands(currentSupplierId);

            editItems = (json.data.details || []).map(it => ({
                variant_id: Number(it.variant_id),
                sku: it.sku || 'N/A',
                brand: it.brand || '',
                product_name: it.product_name || '',
                color: it.color || '',
                size: it.size || '',
                import_price: Number(it.import_price || 0),
                product_image: it.product_image || '',
                quantity: Number(it.quantity || 1)
            }));
            renderEditItems();
            contentEl.classList.remove('d-none');
            submitBtn.disabled = false;
        } catch (e) {
            loadingEl.classList.add('d-none');
            errEl.textContent = 'Lỗi kết nối máy chủ!';
            errEl.classList.remove('d-none');
        }
    };
})();
</script>

<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<script src="assets/js/ticket-create.js?v=<?= time() ?>"></script>
<script>
window.filterBrandsBySupplier = function(supplierId) {
    const sid = String(supplierId || '');
    document.querySelectorAll('#detailTable select.brand-select').forEach(sel => {
        let currentStillValid = false;
        Array.from(sel.options).forEach(opt => {
            if (!opt.value) {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }
            const optSup = String(opt.getAttribute('data-supplier-id') || '');
            const match = (sid === '' || optSup === sid);
            opt.hidden = !match;
            opt.disabled = !match;
            if (match && opt.value === sel.value) {
                currentStillValid = true;
            }
        });
        if (!currentStillValid && sel.value !== '') {
            sel.value = '';
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
};
document.addEventListener('DOMContentLoaded', function() {
    const supSel = document.getElementById('requestSupplierSelect');
    const addBtn = document.getElementById('addRow');
    if (supSel) {
        filterBrandsBySupplier(supSel.value);
        if (addBtn) {
            addBtn.addEventListener('click', () => setTimeout(() => filterBrandsBySupplier(supSel.value), 30));
        }
    }
    const ticketForm = document.getElementById('ticketForm');
    if (ticketForm && ticketForm.querySelector('input[name="import_view"]')?.value === 'request') {
        ticketForm.addEventListener('submit', function(e) {
            const priceCells = ticketForm.querySelectorAll('#detailTable tbody .unit-price-cell');
            for (const cell of priceCells) {
                const rawNum = Number((cell.textContent || '').replace(/[^\d]/g, ''));
                if (!rawNum || rawNum <= 0) {
                    e.preventDefault();
                    alert('⚠️ Có sản phẩm trong phiếu đề nghị chưa được gán giá nhập (0 đ)! Vui lòng vào Quản lý giá sản phẩm để thiết lập giá trước khi lưu.');
                    return false;
                }
            }
        });
    }
});
</script>