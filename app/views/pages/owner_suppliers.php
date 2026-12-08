<?php
// app/views/pages/owner_suppliers.php
include __DIR__ . '/../layouts/topbar.php';
$suppliers = $suppliers ?? [];
$search = $search ?? '';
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
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-truck me-2"></i>QUẢN LÝ NHÀ CUNG CẤP</h4>
            <small class="text-muted">Chủ cửa hàng thêm, chỉnh sửa và quản lý danh sách nhà cung cấp.</small>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <form method="GET" action="index.php" class="d-flex gap-2">
                <input type="hidden" name="page" value="owner_suppliers">
                <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;" placeholder="Tìm mã, tên, địa chỉ NCC..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-outline-dark btn-sm px-3">Tìm</button>
            </form>
            <button type="button" class="btn btn-dark btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                <i class="fas fa-plus me-1"></i>Thêm nhà cung cấp
            </button>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th class="ps-3" style="width: 8%">Mã (ID)</th>
                            <th style="width: 19%">Tên nhà cung cấp</th>
                            <th style="width: 12%">Số điện thoại</th>
                            <th style="width: 22%">Địa chỉ</th>
                            <th style="width: 14%">Hãng cung cấp</th>
                            <th class="text-center" style="width: 10%">Trạng thái</th>
                            <th class="text-center" style="width: 15%">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($suppliers)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">Chưa có nhà cung cấp nào.</td></tr>
                        <?php else: foreach ($suppliers as $sup):
                            $isSupActive = !isset($sup['status']) || $sup['status'] === 't' || $sup['status'] === true;
                        ?>
                            <tr class="<?= !$isSupActive ? 'table-light text-muted' : '' ?>">
                                <td class="ps-3 fw-bold text-primary">#<?= (int)$sup['supplier_id'] ?></td>
                                <td class="fw-bold <?= $isSupActive ? 'text-dark' : 'text-muted' ?>"><?= htmlspecialchars($sup['supplier_name']) ?></td>
                                <td class="small fw-semibold"><?= htmlspecialchars($sup['phone'] ?: '-') ?></td>
                                <td class="text-muted small"><?= htmlspecialchars($sup['address'] ?: '-') ?></td>
                                <td class="small">
                                    <?php if (!empty($sup['brands_list'])): ?>
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($sup['brands_list']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">Chưa gắn hãng</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $isSupActive ? 'bg-success' : 'bg-secondary' ?>"><?= $isSupActive ? 'Hoạt động' : 'Tạm ngưng' ?></span>
                                </td>
                                <td class="text-center text-nowrap">
                                    <form method="POST" action="index.php?page=workflow_supplier_toggle" class="d-inline" onsubmit="return confirm('<?= $isSupActive ? 'Tạm ngưng nhà cung cấp này? (Không thể chọn trong nghiệp vụ mới, giữ nguyên dữ liệu cũ)' : 'Kích hoạt lại nhà cung cấp này?' ?>');">
                                        <input type="hidden" name="supplier_id" value="<?= (int)$sup['supplier_id'] ?>">
                                        <button type="submit" class="btn btn-sm <?= $isSupActive ? 'btn-outline-warning text-dark' : 'btn-outline-success' ?>" title="<?= $isSupActive ? 'Tạm ngưng' : 'Kích hoạt' ?>">
                                            <i class="fas <?= $isSupActive ? 'fa-pause' : 'fa-play' ?>"></i>
                                        </button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#editSupplierModal"
                                        onclick="document.getElementById('edit_sup_id').value='<?= (int)$sup['supplier_id'] ?>'; document.getElementById('edit_sup_name').value=<?= htmlspecialchars(json_encode($sup['supplier_name']), ENT_QUOTES, 'UTF-8') ?>; document.getElementById('edit_sup_phone').value=<?= htmlspecialchars(json_encode($sup['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>; document.getElementById('edit_sup_address').value=<?= htmlspecialchars(json_encode($sup['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>;" title="Sửa">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form method="POST" action="index.php?page=workflow_supplier_delete" class="d-inline" onsubmit="return confirm('Bạn có chắc chắn muốn xóa nhà cung cấp này?');">
                                        <input type="hidden" name="supplier_id" value="<?= (int)$sup['supplier_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>
window.validateSupplierForm = function(form) {
    const name = (form.querySelector('[name="supplier_name"]')?.value || '').trim();
    const phone = (form.querySelector('[name="phone"]')?.value || '').trim();
    const address = (form.querySelector('[name="address"]')?.value || '').trim();

    if (!name) {
        alert('Vui lòng nhập Tên nhà cung cấp!');
        return false;
    }
    if (!/^(03|05|07|08|09)\d{8}$/.test(phone)) {
        alert('Số điện thoại không hợp lệ! Phải gồm đúng 10 chữ số và bắt đầu bằng đầu số di động Việt Nam (03, 05, 07, 08, 09).');
        return false;
    }
    if (address.length < 5 || address.length > 255) {
        alert('Địa chỉ phải có độ dài từ 5 đến 255 ký tự!');
        return false;
    }
    if (!/^[\p{L}\p{N}\s,\.\/-]+$/u.test(address) || !/[\p{L}\p{N}]/u.test(address)) {
        alert('Địa chỉ chỉ được chứa chữ tiếng Việt, số, khoảng trắng và các ký tự , . / - (không chỉ gồm khoảng trắng hoặc ký tự đặc biệt).');
        return false;
    }
    return true;
};
</script>

<!-- MODAL THÊM NHÀ CUNG CẤP -->
<div class="modal fade" id="addSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_supplier_add" onsubmit="return validateSupplierForm(this);">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-plus-circle me-2"></i>Thêm Nhà Cung Cấp</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên nhà cung cấp *</label>
                        <input type="text" name="supplier_name" class="form-control" placeholder="Nhập tên nhà cung cấp..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Số điện thoại *</label>
                        <input type="text" name="phone" class="form-control" placeholder="Nhập số điện thoại liên hệ..." required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold">Địa chỉ *</label>
                        <textarea name="address" class="form-control" rows="2" placeholder="Nhập địa chỉ nhà cung cấp..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-dark fw-bold">Lưu nhà cung cấp</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.validateSupplierForm = function(form) {
    const name = (form.querySelector('[name="supplier_name"]')?.value || '').trim();
    const phone = (form.querySelector('[name="phone"]')?.value || '').trim();
    const address = (form.querySelector('[name="address"]')?.value || '').trim();

    if (!name) {
        alert('Vui lòng nhập Tên nhà cung cấp!');
        return false;
    }
    if (!/^(03|05|07|08|09)\d{8}$/.test(phone)) {
        alert('Số điện thoại không hợp lệ! Phải gồm đúng 10 chữ số và bắt đầu bằng đầu số di động Việt Nam (03, 05, 07, 08, 09).');
        return false;
    }
    if (address.length < 5 || address.length > 255) {
        alert('Địa chỉ phải có độ dài từ 5 đến 255 ký tự!');
        return false;
    }
    if (!/^[\p{L}\p{N}\s,\.\/-]+$/u.test(address) || !/[\p{L}\p{N}]/u.test(address)) {
        alert('Địa chỉ chỉ được chứa chữ tiếng Việt, số, khoảng trắng và các ký tự , . / - (không chỉ gồm khoảng trắng hoặc ký tự đặc biệt).');
        return false;
    }
    return true;
};
</script>

<!-- MODAL SỬA NHÀ CUNG CẤP -->
<div class="modal fade" id="editSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_supplier_update" onsubmit="return validateSupplierForm(this);">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-edit me-2"></i>Cập Nhật Nhà Cung Cấp</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="supplier_id" id="edit_sup_id">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên nhà cung cấp *</label>
                        <input type="text" name="supplier_name" id="edit_sup_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Số điện thoại *</label>
                        <input type="text" name="phone" id="edit_sup_phone" class="form-control" placeholder="Nhập số điện thoại liên hệ..." required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold">Địa chỉ *</label>
                        <textarea name="address" id="edit_sup_address" class="form-control" rows="2" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary fw-bold">Cập nhật</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.validateSupplierForm = function(form) {
    const name = (form.querySelector('[name="supplier_name"]')?.value || '').trim();
    const phone = (form.querySelector('[name="phone"]')?.value || '').trim();
    const address = (form.querySelector('[name="address"]')?.value || '').trim();

    if (!name) {
        alert('Vui lòng nhập Tên nhà cung cấp!');
        return false;
    }
    if (!/^(03|05|07|08|09)\d{8}$/.test(phone)) {
        alert('Số điện thoại không hợp lệ! Phải gồm đúng 10 chữ số và bắt đầu bằng đầu số di động Việt Nam (03, 05, 07, 08, 09).');
        return false;
    }
    if (address.length < 5 || address.length > 255) {
        alert('Địa chỉ phải có độ dài từ 5 đến 255 ký tự!');
        return false;
    }
    if (!/^[\p{L}\p{N}\s,\.\/-]+$/u.test(address) || !/[\p{L}\p{N}]/u.test(address)) {
        alert('Địa chỉ chỉ được chứa chữ tiếng Việt, số, khoảng trắng và các ký tự , . / - (không chỉ gồm khoảng trắng hoặc ký tự đặc biệt).');
        return false;
    }
    return true;
};
</script>
