<?php include __DIR__ . '/../layouts/topbar.php'; ?>
<?php
// Tự động khai báo dự phòng để IDE hết báo đỏ/báo lỗi Undefined Variable
$filter = $filter ?? ['start' => date('Y-m-d'), 'end' => date('Y-m-d'), 'period' => 'day'];
$all_stats = $all_stats ?? ['total_stock' => 0, 'period_imports' => 0, 'period_exports' => 0, 'shortage_count' => 0];
$financial_stats = $financial_stats ?? ['total_stock_value' => 0, 'period_import_value' => 0, 'period_export_value' => 0, 'total_records' => 0, 'diff_records' => 0];
$shelf_stats = $shelf_stats ?? ['total_shelves' => 0, 'active_shelves' => 0, 'total_capacity' => 0, 'total_used' => 0, 'total_available' => 0, 'occupancy_rate' => 0, 'shelves' => []];
$supplier_stats = $supplier_stats ?? [];
$staff_perf = $staff_perf ?? [];
$variant_flow = $variant_flow ?? [];
$top_5_days = $top_5_days ?? [];
$brand_dist = $brand_dist ?? [];
$product_flow = $product_flow ?? [];
$inventory = $inventory ?? [];
$summary_data = $summary_data ?? [];
?>

<link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" href="assets/css/report.css">

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start mb-4 no-print flex-wrap gap-3">
        <div>
            <h4 class="fw-bold m-0" style="color: #2c3e50;">Báo Cáo Phân Tích Kho Chi Tiết</h4>
            <p class="text-muted small mb-0">Dữ liệu từ <?= date('d/m/Y', strtotime($filter['start'])) ?> đến <?= date('d/m/Y', strtotime($filter['end'])) ?></p>
        </div>

        <div class="d-flex gap-2 align-items-center">
            <form method="GET" action="index.php" class="d-flex gap-2 bg-white p-2 shadow-sm rounded border">
                <input type="hidden" name="page" value="report">
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= $filter['start'] ?>">
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= $filter['end'] ?>">
                <button type="submit" class="btn btn-outline-dark btn-sm px-3">Lọc</button>
            </form>
            <a href="index.php?page=report-export-excel&start_date=<?= urlencode($filter['start']) ?>&end_date=<?= urlencode($filter['end']) ?>" 
               class="btn btn-sm px-3 shadow-sm d-flex align-items-center gap-1 text-decoration-none btn-export-excel"
               style="background-color: #ffffff !important; color: #198754 !important; border: 1px solid #198754 !important;"
               title="Xuất báo cáo Excel theo ngày đã chọn">
                <i class="fas fa-file-excel" style="color: #198754 !important;"></i>
                <span class="fw-semibold" style="color: #198754 !important;">Xuất Excel</span>
            </a>
            <!-- <button class="btn btn-sm btn-white border shadow-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i> In báo cáo
            </button> -->
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card-custom border-left-primary h-100 mb-0">
                <div class="stat-label">Tổng tồn thực tế</div>
                <div class="stat-value text-dark"><?= number_format($all_stats['total_stock']) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-success h-100 mb-0">
                <div class="stat-label">Nhập kho (Giai đoạn)</div>
                <div class="stat-value text-primary"><?= number_format($all_stats['period_imports']) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-danger h-100 mb-0">
                <div class="stat-label">Xuất kho (Giai đoạn)</div>
                <div class="stat-value text-danger"><?= number_format($all_stats['period_exports']) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-warning h-100 mb-0">
                <div class="stat-label">Cảnh báo nhập hàng</div>
                <div class="stat-value text-danger"><?= $all_stats['shortage_count'] ?></div>
            </div>
        </div>
    </div>

    <!-- HÀNG KPI TÀI CHÍNH & BIÊN BẢN NHẬP -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card-custom border-left-primary h-100 mb-0">
                <div class="stat-label">Giá trị tồn kho hiện tại</div>
                <div class="stat-value text-dark fs-4"><?= number_format((float)$financial_stats['total_stock_value'], 0, ',', '.') ?> đ</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-success h-100 mb-0">
                <div class="stat-label">Giá trị nhập kho (Giai đoạn)</div>
                <div class="stat-value text-success fs-4"><?= number_format((float)$financial_stats['period_import_value'], 0, ',', '.') ?> đ</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-danger h-100 mb-0">
                <div class="stat-label">Giá trị xuất kho (Giá vốn)</div>
                <div class="stat-value text-danger fs-4"><?= number_format((float)$financial_stats['period_export_value'], 0, ',', '.') ?> đ</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-warning h-100 mb-0">
                <div class="stat-label">Biên bản nhập (Tổng / Lệch)</div>
                <div class="stat-value text-dark fs-4">
                    <?= (int)$financial_stats['total_records'] ?> / <span class="text-danger"><?= (int)$financial_stats['diff_records'] ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- HÀNG KPI KỆ HÀNG & SỨC CHỨA TỔNG KHO -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card-custom border-left-primary h-100 mb-0">
                <div class="stat-label">Tổng số kệ hàng (Đang bật)</div>
                <div class="stat-value text-dark fs-4">
                    <?= number_format((int)$shelf_stats['total_shelves']) ?>
                    <span class="fs-6 text-muted fw-normal">(<?= number_format((int)$shelf_stats['active_shelves']) ?> hoạt động)</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-success h-100 mb-0">
                <div class="stat-label">Sức chứa tổng kho</div>
                <div class="stat-value text-primary fs-4"><?= number_format((int)$shelf_stats['total_capacity']) ?> <span class="fs-6 fw-normal text-muted">đôi</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-warning h-100 mb-0">
                <div class="stat-label">Đang chứa trên kệ (Lấp đầy)</div>
                <div class="stat-value text-dark fs-4">
                    <?= number_format((int)$shelf_stats['total_used']) ?>
                    <span class="fs-6 text-warning fw-semibold">(<?= number_format((float)$shelf_stats['occupancy_rate'], 1) ?>%)</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-custom border-left-danger h-100 mb-0">
                <div class="stat-label">Sức chứa còn trống</div>
                <div class="stat-value text-success fs-4"><?= number_format((int)$shelf_stats['total_available']) ?> <span class="fs-6 fw-normal text-muted">đôi</span></div>
            </div>
        </div>
    </div>

    <!-- BẢNG THỐNG KÊ SỨC CHỨA TỪNG KỆ HÀNG -->
    <div class="card-custom mb-4">
        <h6 class="section-title">Thống Kê Sức Chứa Từng Kệ Hàng</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Tên kệ</th>
                        <th>Cấu trúc (Tầng × Ô × Đôi/ô)</th>
                        <th>Sức chứa tối đa</th>
                        <th>Đang chứa</th>
                        <th>Còn trống</th>
                        <th style="min-width: 180px;">Tỷ lệ lấp đầy</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($shelf_stats['shelves'])): ?>
                        <tr>
                            <td colspan="7" class="text-muted py-3">Chưa có dữ liệu kệ hàng.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($shelf_stats['shelves'] as $sh):
                            $rate = (float)$sh['occupancy_rate'];
                            $barClass = $rate >= 90 ? 'bg-danger' : ($rate >= 70 ? 'bg-warning' : 'bg-success');
                        ?>
                            <tr>
                                <td class="text-start fw-bold"><?= htmlspecialchars($sh['shelf_name']) ?></td>
                                <td><?= (int)$sh['total_tiers'] ?> tầng × <?= (int)$sh['slots_per_tier'] ?> ô × <?= (int)$sh['max_capacity_per_slot'] ?> đôi</td>
                                <td class="fw-semibold"><?= number_format((int)$sh['capacity']) ?></td>
                                <td class="text-primary fw-semibold"><?= number_format((int)$sh['used']) ?></td>
                                <td class="text-success fw-semibold"><?= number_format((int)$sh['available']) ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 8px;">
                                            <div class="progress-bar <?= $barClass ?>" role="progressbar" style="width: <?= min(100, $rate) ?>%"></div>
                                        </div>
                                        <span class="small fw-semibold" style="min-width: 44px;"><?= number_format($rate, 1) ?>%</span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($sh['status']): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Hoạt động</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Tạm khóa</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BẢNG THỐNG KÊ GIÁ TRỊ NHẬP HÀNG THEO NHÀ CUNG CẤP -->
    <div class="card-custom mb-4">
        <h6 class="section-title">Thống Kê Giá Trị Nhập Hàng Theo Nhà Cung Cấp</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Nhà cung cấp</th>
                        <th>Số biên bản nhập</th>
                        <th>SL yêu cầu</th>
                        <th>SL thực nhập</th>
                        <th>Chênh lệch</th>
                        <th class="text-end">Tổng giá trị nhập</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($supplier_stats)): ?>
                        <tr><td colspan="6" class="py-3 text-muted">Chưa có biên bản nhập kho nào trong giai đoạn này.</td></tr>
                    <?php else:
                        $totSupExp = 0; $totSupAct = 0; $totSupVal = 0;
                        foreach ($supplier_stats as $sup):
                            $exp = (int)$sup['total_expected'];
                            $act = (int)$sup['total_actual'];
                            $diff = $act - $exp;
                            $val = (float)$sup['total_value'];
                            $totSupExp += $exp; $totSupAct += $act; $totSupVal += $val;
                    ?>
                        <tr>
                            <td class="text-start fw-bold"><?= htmlspecialchars($sup['supplier_name']) ?></td>
                            <td><?= (int)$sup['record_count'] ?></td>
                            <td><?= number_format($exp) ?></td>
                            <td class="fw-bold text-primary"><?= number_format($act) ?></td>
                            <td>
                                <?php if ($diff === 0): ?>
                                    <span class="badge bg-success">Khớp</span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><?= $diff > 0 ? '+' . $diff : $diff ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold text-danger"><?= number_format($val, 0, ',', '.') ?> đ</td>
                        </tr>
                    <?php endforeach; ?>
                        <tr class="table-light fw-bold">
                            <td colspan="2" class="text-end">TỔNG CỘNG:</td>
                            <td><?= number_format($totSupExp) ?></td>
                            <td class="text-primary"><?= number_format($totSupAct) ?></td>
                            <td></td>
                            <td class="text-end text-danger"><?= number_format($totSupVal, 0, ',', '.') ?> đ</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-custom mb-4">
        <h6 class="section-title">Lưu Lượng Giao Dịch Chi Tiết Theo Ngày</h6>
        <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light position-sticky top-0 shadow-sm" style="z-index: 10;">
                    <tr>
                        <th>Ngày hoạt động</th>
                        <th class="text-center">Tổng Nhập</th>
                        <th class="text-center">Tổng Xuất</th>
                        <th class="text-center">Số giao dịch</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary_data)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-4">Không có dữ liệu</td>
                        </tr>
                        <?php else: foreach ($summary_data as $row): ?>
                            <tr>
                                <td class="fw-bold"><?= date('d/m/Y', strtotime($row['work_date'])) ?></td>
                                <td class="text-center text-primary fw-bold">+ <?= number_format($row['total_import']) ?></td>
                                <td class="text-center text-danger fw-bold">- <?= number_format($row['total_export']) ?></td>
                                <td class="text-center text-muted"><?= $row['total_transactions'] ?> lượt</td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-outline-dark rounded-pill px-3 btn-open-report-detail"
                                        data-date="<?= $row['work_date'] ?>">
                                        <i class="fas fa-eye me-1"></i> Xem chi tiết ngày
                                    </button>
                                </td>
                            </tr>
                    <?php endforeach;
                    endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="card-custom h-100">
                <h6 class="section-title">Top 5 Ngày Hoạt Động Cao Điểm</h6>
                <div class="chart-container"><canvas id="daysChart"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card-custom h-100 position-relative">
                <h6 class="section-title">Cơ Cấu Thương Hiệu</h6>
                <div class="chart-container" style="padding-bottom: 40px;"><canvas id="brandChart"></canvas></div>
                <!-- NÚT XEM THÊM Ở GÓC DƯỚI BÊN PHẢI -->
                <div class="position-absolute" style="bottom: 15px; right: 20px; z-index: 5;">
                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm fw-bold" id="btnShowBrandDetailCharts">
                        Xem thêm <i class="fas fa-arrow-right ms-1"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- DÒNG BIỂU ĐỒ CHI TIẾT SẢN PHẨM THEO THƯƠNG HIỆU (ẨN MẶC ĐỊNH) -->
    <div class="row d-none" id="brandDetailChartsRow">
        <div class="col-lg-8 mb-4">
            <div class="card-custom h-100">
                <h6 class="section-title" id="brandDetailChartTitle">Sản Phẩm Theo Thương Hiệu</h6>
                <div class="chart-container"><canvas id="brandProductsChart"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card-custom h-100">
                <h6 class="section-title">Lọc Chi Tiết Thương Hiệu</h6>
                <div class="p-3">
                    <label for="brandDetailSelect" class="form-label text-muted small fw-bold mb-2">Chọn Thương Hiệu:</label>
                    <select id="brandDetailSelect" class="form-select form-select-lg shadow-sm mb-3" style="border-radius: 8px; cursor: pointer;">
                        <!-- JS sẽ tự động đổ danh sách thương hiệu vào đây -->
                    </select>
                    <p class="text-white-50 small mt-2">Chọn một thương hiệu để xem biểu đồ chi tiết số lượng tồn kho của các dòng sản phẩm mẹ tương ứng (được tự động tổng hợp từ tất cả các kích cỡ và màu sắc biến thể).</p>
                </div>
            </div>
        </div>
    </div>


    <div class="row">
        <div class="col-lg-7 mb-4">
            <div class="card-custom h-100">
                <h6 class="section-title">Sản Phẩm Giao Dịch Nhiều Nhất</h6>
                <div class="chart-container"><canvas id="productFlowChart"></canvas></div>
            </div>
        </div>
        <div class="col-lg-5 mb-4">
            <div class="card-custom h-100">
                <h6 class="section-title">Top 3 Nhân Viên Giao Dịch</h6>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th width="60">Hạng</th>
                                <th>Nhân viên</th>
                                <th class="text-center">Số giao dịch</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($staff_perf as $idx => $s): ?>
                                <tr>
                                    <td><span class="badge bg-primary rounded-pill px-2 py-1"><?= $idx + 1 ?></span></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($s['full_name']) ?></td>
                                    <td class="text-center fw-bold text-primary"><?= number_format($s['total_tx']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card-custom mb-4">
        <h6 class="section-title">Chi Tiết Biến Thể Giao Dịch Nhiều Nhất</h6>
        <?php
        $groupedFlow = [];
        foreach ($variant_flow as $row) {
            $groupedFlow[$row['product_name']]['total_vol'] = $row['total_vol'] ?? ($row['imp'] + $row['exp']);
            $groupedFlow[$row['product_name']]['variants'][] = $row;
        }
        ?>
        <div class="top-product-grid">
            <?php foreach ($groupedFlow as $pName => $pData): ?>
                <div class="top-p-card shadow-sm">
                    <div class="top-p-header">
                        <span class="text-truncate" style="max-width: 70%;" title="<?= htmlspecialchars($pName) ?>">
                            <?= htmlspecialchars($pName) ?>
                        </span>
                        <span class="badge-vol">Tổng: <?= number_format($pData['total_vol']) ?></span>
                    </div>
                    <div class="top-p-body">
                        <?php foreach ($pData['variants'] as $v):
                            $total_v = $v['imp'] + $v['exp'];
                            $pct_imp = $total_v > 0 ? ($v['imp'] / $total_v) * 100 : 0;
                            $pct_exp = $total_v > 0 ? ($v['exp'] / $total_v) * 100 : 0;
                        ?>
                            <div class="v-item">
                                <div class="v-item-title">
                                    <span>Size: <?= $v['size'] ?> | <?= htmlspecialchars($v['color']) ?></span>
                                    <span class="text-muted small">Số lượng: <?= number_format($total_v) ?></span>
                                </div>
                                <div class="progress-stacked"
                                     style="cursor: pointer;"
                                     data-bs-toggle="tooltip"
                                     data-bs-placement="top"
                                     data-bs-html="true"
                                     title="Nhập: <b><?= number_format($v['imp']) ?> đôi</b><br>Xuất: <b><?= number_format($v['exp']) ?> đôi</b>">
                                    <div class="progress-imp" style="width: <?= $pct_imp ?>%;"></div>
                                    <div class="progress-exp" style="width: <?= $pct_exp ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>


    <!-- Phân Tích Tồn Kho & Cảnh Báo Thông Minh -->
    <div class="card-custom">
        <?php
        $uniqueBrands = [];
        $statusCounts = [
            'ALL'               => count($inventory),
            'OUT_OF_STOCK'      => 0,
            'LOW_STOCK'         => 0,
            'RECOMMEND_IMPORT'  => 0,
            'NORMAL'            => 0,
            'TARGET_MET'        => 0,
            'HIGH_STOCK'        => 0,
            'INSUFFICIENT_DATA' => 0,
        ];
        foreach ($inventory as $item) {
            $brand = $item['category_name'];
            if (!in_array($brand, $uniqueBrands)) $uniqueBrands[] = $brand;
            $st = $item['status_code'] ?? 'INSUFFICIENT_DATA';
            if (isset($statusCounts[$st])) $statusCounts[$st]++;
        }
        sort($uniqueBrands);
        ?>
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h6 class="section-title m-0" id="inventoryTitle" style="border: none;">Phân Tích Tồn Kho & Đề Xuất Nhập Hàng (30 Ngày)</h6>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <label for="statusFilter" class="form-label mb-0 text-muted small fw-bold">Trạng thái:</label>
                <select id="statusFilter" class="form-select form-select-sm shadow-sm" style="width: auto;">
                    <option value="ALL">Tất cả (<?= $statusCounts['ALL'] ?>)</option>
                    <option value="OUT_OF_STOCK">Hết hàng (<?= $statusCounts['OUT_OF_STOCK'] ?>)</option>
                    <option value="LOW_STOCK">Sắp hết hàng (<?= $statusCounts['LOW_STOCK'] ?>)</option>
                    <option value="RECOMMEND_IMPORT">Khuyến khích nhập thêm (<?= $statusCounts['RECOMMEND_IMPORT'] ?>)</option>
                    <option value="NORMAL">Bình thường (<?= $statusCounts['NORMAL'] ?>)</option>
                    <option value="TARGET_MET">Đạt mục tiêu (<?= $statusCounts['TARGET_MET'] ?>)</option>
                    <option value="HIGH_STOCK">Tồn kho cao (<?= $statusCounts['HIGH_STOCK'] ?>)</option>
                    <option value="INSUFFICIENT_DATA">Chưa đủ dữ liệu (<?= $statusCounts['INSUFFICIENT_DATA'] ?>)</option>
                </select>

                <label for="brandFilter" class="form-label mb-0 ms-2 text-muted small fw-bold">Hãng:</label>
                <select id="brandFilter" class="form-select form-select-sm shadow-sm" style="width: auto;">
                    <option value="ALL">Tất cả thương hiệu</option>
                    <?php foreach ($uniqueBrands as $b): ?>
                        <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Thẻ tổng hợp số biến thể theo trạng thái -->
        <div class="row g-2 mb-3">
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Hết hàng</div>
                    <div class="fw-bold text-danger fs-5" id="countOutOfStock"><?= $statusCounts['OUT_OF_STOCK'] ?></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Sắp hết hàng</div>
                    <div class="fw-bold text-warning fs-5" id="countLowStock"><?= $statusCounts['LOW_STOCK'] ?></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Khuyến khích nhập</div>
                    <div class="fw-bold text-primary fs-5" id="countRecommendImport"><?= $statusCounts['RECOMMEND_IMPORT'] ?></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Bình thường</div>
                    <div class="fw-bold text-success fs-5" id="countNormal"><?= $statusCounts['NORMAL'] ?></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Đạt mục tiêu</div>
                    <div class="fw-bold text-dark fs-5" id="countTargetMet"><?= $statusCounts['TARGET_MET'] ?></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Tồn kho cao</div>
                    <div class="fw-bold text-info fs-5" id="countHighStock"><?= $statusCounts['HIGH_STOCK'] ?></div>
                </div>
            </div>
            <div class="col-12 col-md">
                <div class="p-2 rounded border bg-light text-center">
                    <div class="small text-muted">Chưa đủ dữ liệu</div>
                    <div class="fw-bold text-secondary fs-5" id="countInsufficient"><?= $statusCounts['INSUFFICIENT_DATA'] ?></div>
                </div>
            </div>
        </div>

        <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
            <table class="table table-hover table-bordered align-middle mb-0 small" id="smartInventoryTable">
                <thead class="table-dark position-sticky top-0 text-center" style="z-index: 5;">
                    <tr>
                        <th>Hình ảnh</th>
                        <th>Mã SP (SKU)</th>
                        <th>Tên sản phẩm</th>
                        <th>Màu sắc</th>
                        <th>Kích thước</th>
                        <th>Tồn hiện tại</th>
                        <th>Xuất 30 ngày</th>
                        <th>Ngưỡng thấp</th>
                        <th>Bình thường</th>
                        <th>Mục tiêu</th>
                        <th>Đề xuất nhập</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inventory)): ?>
                        <tr>
                            <td colspan="12" class="text-center py-4 text-muted">Chưa có dữ liệu biến thể trong kho.</td>
                        </tr>
                    <?php else: foreach ($inventory as $var): ?>
                        <tr class="inv-variant-row"
                            data-brand="<?= htmlspecialchars($var['category_name']) ?>"
                            data-status="<?= htmlspecialchars($var['status_code'] ?? 'INSUFFICIENT_DATA') ?>"
                            data-stock="<?= (int)$var['stock'] ?>">
                            <td class="text-center">
                                <?php
                                $rawImg = trim((string)($var['product_image'] ?? ''));
                                $imgFile = $rawImg !== '' ? basename(str_replace('\\', '/', $rawImg)) : 'default_shoe.png';
                                ?>
                                <img src="assets/img_product/<?= htmlspecialchars(rawurlencode($imgFile)) ?>"
                                     alt="<?= htmlspecialchars($var['product_name']) ?>"
                                     class="rounded border bg-white"
                                     style="width: 48px; height: 48px; object-fit: contain;"
                                     onerror="this.onerror=null; this.src='assets/img_product/default_shoe.png';">
                            </td>
                            <td class="text-center fw-bold text-secondary"><?= htmlspecialchars($var['sku'] ?? 'N/A') ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($var['product_name']) ?></div>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($var['category_name']) ?></span>
                            </td>
                            <td class="text-center"><?= htmlspecialchars($var['color']) ?></td>
                            <td class="text-center fw-bold"><?= htmlspecialchars($var['size']) ?></td>
                            <td class="text-center fw-bold variant-stock"><?= (int)$var['stock'] ?></td>
                            <td class="text-center"><?= (int)($var['total_export_30d'] ?? 0) ?></td>
                            <td class="text-center"><?= $var['min_stock'] !== null ? (int)$var['min_stock'] : '-' ?></td>
                            <td class="text-center"><?= isset($var['normal_stock']) && $var['normal_stock'] !== null ? (int)$var['normal_stock'] : '-' ?></td>
                            <td class="text-center"><?= $var['target_stock'] !== null ? (int)$var['target_stock'] : '-' ?></td>
                            <td class="text-center fw-bold <?= ($var['suggested_import'] ?? 0) > 0 ? 'text-primary' : 'text-muted' ?>">
                                <?= $var['suggested_import'] !== null ? (int)$var['suggested_import'] : '-' ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= htmlspecialchars($var['badge_class'] ?? 'bg-secondary') ?>">
                                    <?= htmlspecialchars($var['status_label'] ?? 'Chưa đủ dữ liệu') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<div class="modal fade" id="modalReportDetail" tabindex="-1" aria-hidden="true">

    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-primary">
                    <i class="fas fa-history me-2"></i> Chi tiết giao dịch ngày: <span id="reportDetailDate" class="text-dark"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                    <table class="align-middle mb-0 text-center w-100 custom-table">
                        <thead class="table-dark sticky-top">
                            <tr>
                                <th style="width: 10%">THỜI GIAN</th>
                                <th style="width: 10%">LOẠI</th>
                                <th style="width: 10%">HÃNG</th>
                                <th style="width: 30%">SẢN PHẨM</th>
                                <th style="width: 15%">BIẾN THỂ</th>
                                <th style="width: 10%">SỐ LƯỢNG</th>
                                <th style="width: 15%">NHÂN VIÊN</th>
                            </tr>
                        </thead>
                        <tbody id="reportDetailBody">
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">Đang tải dữ liệu...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light d-flex justify-content-between align-items-center">
                <span class="fw-bold text-primary" id="totalItemsCount" style="font-size: 0.95rem;"></span>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>


<script>
    // Xóa tham số start_date/end_date trên URL sau khi đã render kết quả lọc
    // để mỗi lần tải lại trang (F5) bộ lọc ngày tự động quay về ngày hiện tại
    if (window.location.search.includes('start_date=') || window.location.search.includes('end_date=')) {
        window.history.replaceState(null, '', window.location.pathname + '?page=report');
    }

    window.dayData = <?= json_encode($top_5_days) ?>;
    window.brandData = <?= json_encode($brand_dist) ?>;
    window.flowData = <?= json_encode($product_flow) ?>;
    window.inventoryData = <?= json_encode($inventory) ?>; // NẠP THÊM BIẾN NÀY ĐỂ JS XỬ LÝ GOM NHÓM
</script>

<script src="assets/js/report.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/report.js') ?>"></script>