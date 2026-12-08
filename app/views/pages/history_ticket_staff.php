<?php
// Khởi tạo giá trị mặc định để tránh lỗi Undefined variable khi mới vào trang
$filter_type = $filter_type ?? '';
$filter_status = $filter_status ?? '';
$start_date = $start_date ?? '';
$end_date = $end_date ?? '';
$tickets = $tickets ?? [];
?>
<?php include __DIR__ . '/../layouts/topbar.php'; ?>
<div class="container-fluid p-0">
    <div class="mb-3">
        <h1 class="page-title fw-bold text-dark mb-0">Lịch sử công việc của tôi</h1>
        <p class="text-muted small mb-0 mt-1">Quản lý và tra cứu các phiếu kho bạn đã và đang xử lý.</p>
    </div>

    <div class="mb-4">
        <form method="GET" action="index.php" class="d-inline-flex gap-2 align-items-center bg-white p-2 shadow-sm rounded border flex-wrap">
            <input type="hidden" name="page" value="staff_ticket_history">

            <select name="filter_type" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả loại phiếu</option>
                <option value="IMPORT" <?= $filter_type === 'IMPORT' ? 'selected' : '' ?>>Phiếu nhập</option>
                <option value="EXPORT" <?= $filter_type === 'EXPORT' ? 'selected' : '' ?>>Phiếu xuất</option>
            </select>

            <select name="filter_status" class="form-select form-select-sm" style="width: auto;">
                <option value="">Tất cả trạng thái</option>
                <option value="Chờ xử lý" <?= $filter_status === 'Chờ xử lý' ? 'selected' : '' ?>>Chờ xử lý</option>
                <option value="Đang xử lý" <?= $filter_status === 'Đang xử lý' ? 'selected' : '' ?>>Đang thực hiện</option>
                <option value="Tạm ngừng" <?= $filter_status === 'Tạm ngừng' ? 'selected' : '' ?>>Tạm dừng</option>
                <option value="Đã hoàn thành" <?= $filter_status === 'Đã hoàn thành' ? 'selected' : '' ?>>Đã hoàn tất</option>
            </select>

            <input type="date" name="start_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($start_date) ?>" title="Từ ngày">
            <input type="date" name="end_date" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($end_date) ?>" title="Đến ngày">

            <button type="submit" class="btn btn-outline-dark btn-sm px-3">Lọc</button>
        </form>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-muted" style="font-size: 0.85rem; letter-spacing: 0.5px;">
                        <tr>
                            <th class="ps-4 py-3">MÃ PHIẾU</th>
                            <th>LOẠI PHIẾU</th>
                            <th>LÔ HÀNG</th>
                            <th>TRẠNG THÁI</th>
                            <th>NGÀY GIAO</th>
                            <th>NGÀY HOÀN TẤT</th>
                            <th class="text-center pe-4">THAO TÁC</th>
                        </tr>
                    </thead>
                    <tbody class="border-top-0">
                        <?php if (!empty($tickets)): ?>
                            <?php foreach ($tickets as $t): ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-dark"><?= htmlspecialchars($t['ticket_code']) ?></td>
                                    <td>
                                        <?php if ($t['ticket_type'] === 'IMPORT'): ?>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary fw-bold">Nhập Kho</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger fw-bold">Xuất Kho</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted fw-bold"><?= htmlspecialchars($t['batch_code']) ?></td>
                                    <td>
                                        <?php
                                        $statusClass = [
                                            'Chờ xử lý' => 'bg-secondary',
                                            'Đang xử lý' => 'bg-warning text-dark',
                                            'Tạm ngừng' => 'bg-danger',
                                            'Đã hoàn thành' => 'bg-success'
                                        ];
                                        $statusText = [
                                            'Chờ xử lý' => 'Chờ xử lý',
                                            'Đang xử lý' => 'Đang làm',
                                            'Tạm ngừng' => 'Tạm dừng',
                                            'Đã hoàn thành' => 'Hoàn tất'
                                        ];
                                        $badgeClass = $statusClass[$t['status']] ?? 'bg-dark';
                                        $label = $statusText[$t['status']] ?? $t['status'];
                                        ?>
                                        <span class="badge <?= $badgeClass ?> rounded-pill px-3"><?= $label ?></span>
                                    </td>
                                    <td class="text-muted small"><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>
                                    <td class="text-muted small">
                                        <?= $t['completed_at'] ? date('d/m/Y H:i', strtotime($t['completed_at'])) : '--' ?>
                                    </td>
                                    <td class="text-center pe-4">
                                        <button class="btn btn-outline-dark btn-sm rounded-1 px-3 fw-bold"
                                            onclick="viewTicketDetails(<?= (int)$t['ticket_id'] ?>, <?= htmlspecialchars(json_encode($t['ticket_code']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($t['status'] ?? ''), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode(!empty($t['created_at']) ? date('d/m/Y H:i', strtotime($t['created_at'])) : '-'), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode(!empty($t['completed_at']) ? date('d/m/Y H:i', strtotime($t['completed_at'])) : '-'), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($t['note'] ?? '-'), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($t['ticket_type'] ?? 'IMPORT'), ENT_QUOTES) ?>)">
                                            Xem
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fas fa-box-open fa-3x mb-3 opacity-50"></i>
                                    <p class="mb-0">Bạn chưa có phiếu kho nào phù hợp với bộ lọc.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    #staffTicketDetailModal .custom-table {
        font-size: 0.85rem !important;
    }
    #staffTicketDetailModal .custom-table th,
    #staffTicketDetailModal .custom-table td {
        padding: 0.38rem 0.42rem !important;
        vertical-align: middle;
    }
    #staffTicketDetailModal .custom-table .fs-5 {
        font-size: 0.95rem !important;
    }
    #staffTicketDetailModal .custom-table img {
        width: 52px !important;
        height: 52px !important;
    }
</style>
<div class="modal fade" id="staffTicketDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl" style="max-width: 90%;">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-primary">
                    <i class="fas fa-file-invoice me-2"></i> Chi tiết phiếu: <span id="modalTicketCode" class="text-warning"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="staffTicketDetailHeaderInfo" class="p-3 small border-bottom" style="background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.15) !important;"></div>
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
                                <th id="th_staff_detail_qr_col" style="width: 6%" class="text-center">Mã QR</th>
                            </tr>
                        </thead>

                        <tbody id="ticketDetailBody">
                            <tr>
                                <td colspan="12" class="text-center py-4 text-muted">Đang tải dữ liệu...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer justify-content-end gap-2">
                <a id="btn_staff_export_pdf" href="#" target="_blank" class="btn btn-sm btn-outline-light fw-bold d-none">
                    <i class="fas fa-file-pdf me-1"></i>Xuất PDF
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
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


<script>
    if (window.location.search.includes('start_date=') || window.location.search.includes('end_date=') || window.location.search.includes('filter_type=') || window.location.search.includes('filter_status=')) {
        window.history.replaceState(null, '', window.location.pathname + '?page=staff_ticket_history');
    }
</script>
<script src="assets/js/staff_history.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/staff_history.js') ?>"></script>