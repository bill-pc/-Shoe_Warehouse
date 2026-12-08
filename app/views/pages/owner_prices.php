<?php
// app/views/pages/owner_prices.php
include __DIR__ . '/../layouts/topbar.php';
$categories = $categories ?? [];
$products = $products ?? [];
$category_id = $category_id ?? 0;
$current_category = $current_category ?? null;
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

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0">
                <i class="fas fa-tags me-2"></i>QUẢN LÝ GIÁ SẢN PHẨM
                <?php if ($current_category): ?>
                    <span class="text-primary">/ <?= htmlspecialchars($current_category['category_name']) ?></span>
                <?php endif; ?>
            </h4>
            <small class="text-muted">Chọn danh mục hãng → chọn sản phẩm → nhập hoặc chỉnh sửa giá nhập cho từng biến thể.</small>
        </div>
        <?php if ($category_id > 0): ?>
            <a href="index.php?page=owner_prices" class="btn btn-sm fw-bold bg-white text-dark border border-dark px-3">
                <i class="fas fa-arrow-left me-1"></i>Quay lại danh mục
            </a>
        <?php endif; ?>
    </div>

    <?php if ($category_id <= 0): ?>
        <!-- CẤP 1: DANH SÁCH DANH MỤC (HÃNG) - GIAO DIỆN ĐỒNG BỘ categories.php -->
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-4">
            <?php if (empty($categories)): ?>
                <div class="col-12 text-center py-5 text-muted">Chưa có danh mục nào.</div>
            <?php else: foreach ($categories as $cat):
                $logoFileName = !empty($cat['logo']) ? $cat['logo'] : 'default_brand.jpg';
                $logoPath = 'assets/img_logo/' . $logoFileName;
            ?>
                <div class="col">
                    <div class="card brand-card h-100 border-0 shadow-sm text-center">
                        <div class="brand-logo-wrapper py-4 d-flex align-items-center justify-content-center position-relative" style="height: 160px; border-radius: 12px 12px 0 0;">
                            <span class="position-absolute top-0 start-0 m-2 badge rounded-pill shadow-sm"
                                style="background-color: #ffffff; color: #000000; border: 1px solid #000000; z-index: 5;">
                                <?= (int)$cat['product_count'] ?> sản phẩm
                            </span>
                            <img src="<?= htmlspecialchars($logoPath) ?>"
                                alt="<?= htmlspecialchars($cat['category_name']) ?>"
                                style="max-height: 120px; max-width: 80%; object-fit: contain;"
                                onerror="this.src='assets/img_logo/default_brand.jpg'">
                        </div>
                        <div class="card-body p-4">
                            <h5 class="fw-bold text-uppercase mb-3 text-dark"><?= htmlspecialchars($cat['category_name']) ?></h5>
                            <a href="index.php?page=owner_prices&category_id=<?= (int)$cat['category_id'] ?>" class="btn btn-sm fw-bold bg-white text-dark border border-dark w-100 py-2">
                                Xem sản phẩm
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    <?php else: ?>
        <!-- CẤP 2: DANH SÁCH SẢN PHẨM CỦA DANH MỤC ĐANG CHỌN -->
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-4">
            <?php if (empty($products)): ?>
                <div class="col-12 text-center py-5 text-muted">Danh mục này chưa có sản phẩm nào.</div>
            <?php else: foreach ($products as $prod):
                require_once __DIR__ . '/../../helpers/ImageHelper.php';
$imgSrc = resolveAssetUrl($prod['product_image'] ?? '', 'assets/img_product/', 'default_shoe.png');
                $minP = (float)$prod['min_price'];
                $maxP = (float)$prod['max_price'];
                $priceText = ($minP <= 0 && $maxP <= 0)
                    ? '<span class="text-danger">Chưa thiết lập giá</span>'
                    : ($minP === $maxP
                        ? number_format($minP, 0, ',', '.') . ' đ'
                        : number_format($minP, 0, ',', '.') . ' - ' . number_format($maxP, 0, ',', '.') . ' đ');
            ?>
                <div class="col">
                    <div class="card brand-card h-100 border-0 shadow-sm text-center">
                        <div class="brand-logo-wrapper py-4 d-flex align-items-center justify-content-center position-relative" style="height: 160px; border-radius: 12px 12px 0 0;">
                            <span class="position-absolute top-0 start-0 m-2 badge rounded-pill shadow-sm"
                                style="background-color: #ffffff; color: #000000; border: 1px solid #000000; z-index: 5;">
                                <?= (int)$prod['variant_count'] ?> biến thể
                            </span>
                            <img src="<?= htmlspecialchars($imgSrc) ?>"
                                alt="<?= htmlspecialchars($prod['product_name']) ?>"
                                style="max-height: 125px; max-width: 85%; object-fit: contain;">
                        </div>
                        <div class="card-body p-4 d-flex flex-column justify-content-between">
                            <div>
                                <h6 class="fw-bold text-dark mb-2"><?= htmlspecialchars($prod['product_name']) ?></h6>
                                <div class="small fw-bold text-success mb-3"><?= $priceText ?></div>
                            </div>
                            <button type="button" class="btn btn-sm fw-bold bg-white text-dark border border-dark w-100 py-2"
                                onclick="openVariantPriceModal(<?= (int)$prod['product_id'] ?>, <?= htmlspecialchars(json_encode($prod['product_name']), ENT_QUOTES, 'UTF-8') ?>)">
                                Thiết lập / Sửa giá
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- CẤP 3: POPUP BẢNG BIẾN THỂ NHẬP & CHỈNH SỬA GIÁ (GLASSMORPHISM) -->
<style>
    #variantPriceModal .modal-content {
        background: rgba(20, 22, 26, 0.85) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.22) !important;
        color: #ffffff !important;
    }
    #variantPriceModal .modal-header,
    #variantPriceModal .modal-footer {
        background: rgba(0, 0, 0, 0.35) !important;
        border-color: rgba(255, 255, 255, 0.15) !important;
    }
    #variantPriceModal thead th {
        background: rgba(0, 0, 0, 0.45) !important;
        color: #ffffff !important;
    }
    #variantPriceModal tbody td {
        color: #ffffff !important;
    }
</style>
<div class="modal fade" id="variantPriceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?page=workflow_update_variant_prices">
                <input type="hidden" name="category_id" value="<?= (int)$category_id ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-tag me-2 text-warning"></i>Bảng giá biến thể: <span id="vp_product_name" class="text-warning">...</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <!-- Áp dụng nhanh giá chung cho các biến thể đã tích chọn -->
                    <div class="d-flex gap-2 align-items-center mb-3 p-2 rounded" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18);">
                        <span class="small fw-bold text-info text-nowrap">Áp dụng cho mục đã chọn:</span>
                        <input type="text" inputmode="numeric" id="vp_bulk_price" class="form-control form-control-sm bg-dark text-warning fw-bold border-secondary" placeholder="Nhập giá chung (VD: 500.000)..." oninput="formatVndInput(this)">
                        <button type="button" class="btn btn-sm btn-outline-light fw-bold text-nowrap" style="background: transparent;" onclick="applyBulkVariantPrice()">Áp dụng</button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle text-center mb-0" style="--bs-table-bg: transparent; --bs-table-border-color: rgba(255,255,255,0.2);">
                            <thead>
                                <tr>
                                    <th style="width: 40px;">
                                        <input type="checkbox" id="vp_check_all" class="form-check-input" title="Chọn tất cả" onchange="toggleAllVariantChecks(this.checked)">
                                    </th>
                                    <th style="width: 68px;">Ảnh</th>
                                    <th>Mã SKU</th>
                                    <th>Màu sắc</th>
                                    <th>Size</th>
                                    <th>Tồn kho</th>
                                    <th style="width: 190px;">Giá nhập (VNĐ)</th>
                                </tr>
                            </thead>
                            <tbody id="vp_table_body">
                                <tr><td colspan="7" class="py-4 text-white-50">Đang tải dữ liệu...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-outline-success fw-bold px-4" style="background: transparent;">Lưu bảng giá</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.openVariantPriceModal = async function(productId, productName) {
    const modalEl = document.getElementById('variantPriceModal');
    const tbody = document.getElementById('vp_table_body');
    const nameEl = document.getElementById('vp_product_name');
    const bulkEl = document.getElementById('vp_bulk_price');
    const checkAllEl = document.getElementById('vp_check_all');
    if (bulkEl) bulkEl.value = '';
    if (checkAllEl) checkAllEl.checked = false;
    if (nameEl) nameEl.textContent = productName;
    tbody.innerHTML = '<tr><td colspan="7" class="py-4 text-white-50"><i class="fas fa-spinner fa-spin me-1"></i>Đang tải biến thể...</td></tr>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const res = await fetch(`index.php?page=workflow_product_variants_ajax&product_id=${productId}`);
        const json = await res.json();
        if (json.status !== 'success' || !Array.isArray(json.data) || json.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-4 text-white-50">Sản phẩm này chưa có biến thể nào.</td></tr>';
            return;
        }
        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        tbody.innerHTML = json.data.map(v => {
            const imgSrc = resolveProductImg(v.product_image, 'assets/images/placeholder.png');
            return `
                <tr>
                    <td>
                        <input type="checkbox" class="form-check-input vp-row-check" value="${v.variant_id}">
                    </td>
                    <td class="p-1">
                        <img src="${esc(imgSrc)}" class="rounded border bg-white" style="width: 48px; height: 48px; object-fit: contain;">
                    </td>
                    <td class="small fw-bold text-warning">${esc(v.sku || 'N/A')}</td>
                    <td>${esc(v.color)}</td>
                    <td class="fw-bold">${esc(v.size)}</td>
                    <td><span class="badge bg-secondary">${v.stock}</span></td>
                    <td>
                        <input type="text" inputmode="numeric" name="prices[${v.variant_id}]" class="form-control form-control-sm bg-dark text-warning fw-bold text-end border-secondary vp-price-input"
                               placeholder="VD: 500.000" value="${Number(v.import_price || 0) > 0 ? Math.round(Number(v.import_price)).toLocaleString('vi-VN') : ''}" oninput="formatVndInput(this)">
                    </td>
                </tr>
            `;
        }).join('');
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="7" class="py-4 text-danger">Lỗi kết nối máy chủ!</td></tr>';
    }
};

window.formatVndInput = function(el) {
    if (!el) return;
    const digits = String(el.value || '').replace(/[^\d]/g, '').replace(/^0+/, '');
    el.value = digits ? Number(digits).toLocaleString('vi-VN') : '';
};

window.toggleAllVariantChecks = function(checked) {
    document.querySelectorAll('.vp-row-check').forEach(cb => { cb.checked = checked; });
};

window.applyBulkVariantPrice = function() {
    const raw = String(document.getElementById('vp_bulk_price')?.value || '').replace(/[^\d]/g, '');
    if (!raw || Number(raw) <= 0) {
        alert('Vui lòng nhập mức giá hợp lệ (> 0)!');
        return;
    }
    const formatted = Number(raw).toLocaleString('vi-VN');
    const checkedRows = document.querySelectorAll('.vp-row-check:checked');
    if (checkedRows.length === 0) {
        alert('Vui lòng tích chọn ít nhất 1 biến thể cần áp dụng giá!');
        return;
    }
    checkedRows.forEach(cb => {
        const inp = cb.closest('tr')?.querySelector('.vp-price-input');
        if (inp) inp.value = formatted;
    });
};
</script>
