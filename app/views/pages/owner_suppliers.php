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
                            <th class="ps-3" style="width: 12%">Mã (ID)</th>
                            <th style="width: 32%">Tên nhà cung cấp</th>
                            <th style="width: 40%">Địa chỉ</th>
                            <th class="text-center" style="width: 16%">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($suppliers)): ?>
                            <tr><td colspan="4" class="text-center py-4 text-muted">Chưa có nhà cung cấp nào.</td></tr>
                        <?php else: foreach ($suppliers as $sup): ?>
                            <tr>
                                <td class="ps-3 fw-bold text-primary">#<?= (int)$sup['supplier_id'] ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($sup['supplier_name']) ?></td>
                                <td class="text-muted"><?= htmlspecialchars($sup['address'] ?: '-') ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#editSupplierModal"
                                        onclick="document.getElementById('edit_sup_id').value='<?= (int)$sup['supplier_id'] ?>'; document.getElementById('edit_sup_name').value=<?= htmlspecialchars(json_encode($sup['supplier_name']), ENT_QUOTES, 'UTF-8') ?>; document.getElementById('edit_sup_address').value=<?= htmlspecialchars(json_encode($sup['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>;">
                                        <i class="fas fa-edit"></i> Sửa
                                    </button>
                                    <form method="POST" action="index.php?page=workflow_supplier_delete" class="d-inline" onsubmit="return confirm('Bạn có chắc chắn muốn xóa nhà cung cấp này?');">
                                        <input type="hidden" name="supplier_id" value="<?= (int)$sup['supplier_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="fas fa-trash"></i> Xóa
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

<!-- MODAL THÊM NHÀ CUNG CẤP -->
<div class="modal fade" id="addSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_supplier_add">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-plus-circle me-2"></i>Thêm Nhà Cung Cấp</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên nhà cung cấp *</label>
                        <input type="text" name="supplier_name" class="form-control" placeholder="Nhập tên nhà cung cấp..." required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold">Địa chỉ</label>
                        <textarea name="address" class="form-control" rows="3" placeholder="Nhập địa chỉ nhà cung cấp..."></textarea>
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

<!-- MODAL SỬA NHÀ CUNG CẤP -->
<div class="modal fade" id="editSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_supplier_update">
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
                    <div class="mb-2">
                        <label class="form-label fw-bold">Địa chỉ</label>
                        <textarea name="address" id="edit_sup_address" class="form-control" rows="3"></textarea>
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
