<?php
// app/controllers/ReportController.php

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../models/ReportModel.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

/**
 * Controller xử lý các yêu cầu liên quan đến báo cáo và thống kê
 * Chịu trách nhiệm điều phối dữ liệu từ Model sang View cho Dashboard và Report
 */
class ReportController
{
    private $reportModel;

    /**
     * Hàm khởi tạo: Kiểm tra quyền truy cập và khởi tạo Model
     */
    public function __construct()
    {
        if (!isset($_SESSION['user_id'])) {
            header("Location: index.php?page=login");
            exit;
        }
        $this->reportModel = new ReportModel();
    }

    /**
     * Chức năng: Xử lý dữ liệu cho trang Dashboard chính
     * Phân quyền: Manager xem được phân tích sâu, Staff xem số liệu tổng quát
     */
    public function index()
    {
        $role = strtoupper($_SESSION['role'] ?? '');

        // 1. Lấy dữ liệu KPIs tổng quát từ ReportModel (Đã bổ sung thương hiệu & hôm nay cho Dashboard)
        $data = [
            'stats'       => $this->reportModel->getGeneralStats(),
            'brand_dist'  => $this->reportModel->getBrandDistribution(), // Bổ sung thương hiệu
            'today_stats' => $this->reportModel->getTodayStats(),        // Bổ sung thống kê hôm nay
            'top_selling' => [] // Khởi tạo rỗng để tránh lỗi Undefined variable ở View
        ];


        // 2. Nếu là ADMIN, lấy thống kê tổng quan nhân sự
        if ($role === 'ADMIN') {
            $data['hr_stats'] = $this->reportModel->getHrSummaryStats();
        }

        // 2b. Nếu là STAFF, lấy thống kê phiếu hôm nay & biên bản sai lệch
        if ($role === 'STAFF') {
            $data['staff_dash_stats'] = $this->reportModel->getStaffDashboardStats((int)($_SESSION['user_id'] ?? 0));
        }

        // 2c. Nếu là ACCOUNTANT, lấy thống kê đơn hàng / phiếu / biên bản cần tạo
        if ($role === 'ACCOUNTANT') {
            $data['accountant_dash_stats'] = $this->reportModel->getAccountantDashboardStats();
        }

        // 2d. Nếu là ACCOUNTANT hoặc OWNER, lấy thống kê tài chính (tồn kho, tiền nhập, tiền xuất tháng này)
        if (in_array($role, ['ACCOUNTANT', 'OWNER'], true)) {
            $data['financial_stats'] = $this->reportModel->getFinancialStats(date('Y-m-01'), date('Y-m-d'));
        }

        // 2e. Nếu là OWNER, lấy số lượng phiếu đề nghị cần duyệt
        if ($role === 'OWNER') {
            $data['owner_pending_requests'] = $this->reportModel->getOwnerPendingRequestStats();
        }

        // 3. Nếu là Manager hoặc Owner, lấy thêm dữ liệu phân tích
        if (in_array($role, ['MANAGER', 'OWNER'], true)) {
            $data['top_selling']   = $this->reportModel->getTopSelling(4);
            $data['heatmap']       = $this->reportModel->getHeatmapData();
            $data['monthly_trend'] = $this->reportModel->getMonthlyTrend();
        }

        return $data;
    }

    /**
     * Chức năng: Xử lý dữ liệu cho trang "Báo Cáo Chi Tiết"
     * Bao gồm: Lọc theo Ngày/Tuần/Tháng và các bảng biểu phân tích
     */
    public function statistics()
    {
        // Ưu tiên lấy period từ URL
        $period = $_GET['period'] ?? 'day';
        $start_date = $_GET['start_date'] ?? null;
        $end_date = $_GET['end_date'] ?? date('Y-m-d');

        // Nếu không bấm nút Lọc thủ công -> mặc định từ ngày mùng 1 đầu tháng hiện tại đến ngày hiện tại
        if (!isset($_GET['start_date'])) {
            if ($period == 'week') {
                $start_date = date('Y-m-d', strtotime('-7 days'));
            } elseif ($period == 'month') {
                $start_date = date('Y-m-d', strtotime('-30 days'));
            } else {
                $start_date = date('Y-m-01');
            }
        }

        return [
            'all_stats'       => $this->reportModel->getGeneralStats($start_date, $end_date),
            'financial_stats' => $this->reportModel->getFinancialStats($start_date, $end_date),
            'shelf_stats'     => $this->reportModel->getShelfCapacityStats(),
            'supplier_stats'  => $this->reportModel->getSupplierImportStats($start_date, $end_date),
            'top_5_days'      => $this->reportModel->getTop5BusiestDays($start_date, $end_date),
            'product_flow'  => $this->reportModel->getTop5ProductFlow($start_date, $end_date),
            'variant_flow'  => $this->reportModel->getVariantFlowDetail($start_date, $end_date),
            'inventory'     => $this->reportModel->getDetailedInventory(),
            'brand_dist'    => $this->reportModel->getBrandDistribution(),
            'staff_perf'    => $this->reportModel->getStaffPerformance($start_date, $end_date),
            'summary_data'  => $this->reportModel->getActivitySummaryByRange($start_date, $end_date),
            'filter'        => ['start' => $start_date, 'end' => $end_date, 'period' => $period]
        ];
    }

    public function getReportDetailsAjax()
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        $date = $_GET['date'] ?? null;
        // Nếu bồ muốn xem toàn bộ ngày, productId sẽ null
        $productId = $_GET['product_id'] ?? null;
        $details = $this->reportModel->getDetailsByDate($date, $productId);
        echo json_encode($details ?: []);
        exit;
    }

    /**
     * Chức năng: Điều hướng bộ lọc ngày
     */
    public function filterByDate($start, $end)
    {
        header("Location: index.php?page=report&start_date=$start&end_date=$end");
        exit;
    }



    /**
     * AJAX Cấp 1: Lấy tổng hợp theo từng Brand dựa trên loại thẻ (stock, import, export, shortage)
     */
    public function getBrandDataAjax()
    {
        $this->cleanBuffer();
        $type = $_GET['type'] ?? 'stock';
        $data = $this->reportModel->getBrandDetail($type);
        echo json_encode($data ?: []);
        exit;
    }

    /**
     * AJAX Cấp 2: Lấy danh sách sản phẩm thuộc một Brand
     */
    public function getProductDataAjax()
    {
        $this->cleanBuffer();
        $brandId = $_GET['brand_id'] ?? null;
        $type = $_GET['type'] ?? 'stock';

        if (!$brandId) {
            echo json_encode([]);
            exit;
        }

        $data = $this->reportModel->getProductsByBrand($brandId, $type);
        echo json_encode($data ?: []);
        exit;
    }

    /**
     * AJAX Cấp 3: Lấy chi tiết biến thể (Size/Color) của một sản phẩm
     */
    public function getVariantDataAjax()
    {
        $this->cleanBuffer();
        $productId = $_GET['product_id'] ?? null;
        $type = $_GET['type'] ?? 'stock';

        if (!$productId) {
            echo json_encode([]);
            exit;
        }

        $data = $this->reportModel->getVariantsByProduct($productId, $type);
        echo json_encode($data ?: []);
        exit;
    }

    /**
     * Hàm bổ trợ: Làm sạch bộ đệm và set Header JSON để tránh lỗi hiển thị
     */
    private function cleanBuffer()
    {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
    }

    /**
     * Chức năng: Xuất báo cáo Excel đa Sheet theo ngày đã chọn
     */
    public function exportExcel()
    {
        // 1. Lấy khoảng ngày lọc
        $startDate = $_GET['start_date'] ?? null;
        $endDate   = $_GET['end_date'] ?? null;

        if (!$startDate) {
            $startDate = date('Y-m-01');
        }
        if (!$endDate) {
            $endDate = date('Y-m-d');
        }

        // Định dạng tên file: "Báo cáo xx-xxxx.xlsx" (theo tháng-năm của ngày kết thúc lọc)
        $monthYear = date('m-Y', strtotime($endDate));
        $filename = "Báo cáo {$monthYear}.xlsx";

        // 2. Lấy dữ liệu từ Model
        $brandSummary      = $this->reportModel->getExcelBrandSummary();
        $inventory         = $this->reportModel->getExcelInventory($startDate, $endDate);
        $importData        = $this->reportModel->getExcelTransactionReport('IMPORT', $startDate, $endDate);
        $exportData        = $this->reportModel->getExcelTransactionReport('EXPORT', $startDate, $endDate);
        $variantFlowData   = $this->reportModel->getVariantFlowDetail($startDate, $endDate);
        $weekCompare       = $this->reportModel->getExcelPeriodComparison('week');
        $monthCompare      = $this->reportModel->getExcelPeriodComparison('month');
        $warehouseCapacity = $this->reportModel->getExcelWarehouseCapacity();
        $employeesData     = $this->reportModel->getExcelEmployees();

        $ticketStatusMap = [
            'Chờ xử lý'       => 'Đang chờ',
            'Đang xử lý'    => 'Đang xử lý',
            'Tạm ngừng'        => 'Tạm dừng',
            'Đã hoàn thành'     => 'Hoàn thành',
            'Có sai lệch' => 'Hoàn thành (Có lệch)',
        ];

        // 3. Khởi tạo đối tượng Spreadsheet
        $spreadsheet = new Spreadsheet();

        // Định dạng style dùng chung
        $headerStyle = [
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size'  => 11,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '198754'], // Màu xanh lá/xanh thương hiệu
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CCCCCC'],
                ],
            ],
        ];

        $borderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'E0E0E0'],
                ],
            ],
        ];

        // ==========================================
        // SHEET 1: Danh sách hãng (6 cột)
        // ==========================================
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Danh sách hãng');

        $sheet1->setCellValue('A1', 'Tên hãng');
        $sheet1->setCellValue('B1', 'Số lượng sản phẩm');
        $sheet1->setCellValue('C1', 'Tổng số lượng sản phẩm theo hãng');
        $sheet1->setCellValue('D1', 'Sản phẩm sắp hết hàng');
        $sheet1->setCellValue('E1', 'Sản phẩm tồn kho cao');
        $sheet1->setCellValue('F1', 'Sản phẩm SKU hết hàng');

        $rowIdx = 2;
        $totalBrandCount = count($brandSummary);

        foreach ($brandSummary as $b) {
            $sheet1->setCellValue('A' . $rowIdx, $b['brand']);
            $sheet1->setCellValue('B' . $rowIdx, (int)$b['total_products']);
            $sheet1->setCellValue('C' . $rowIdx, (int)$b['total_quantity']);
            $sheet1->setCellValue('D' . $rowIdx, (int)$b['low_stock_cnt']);
            $sheet1->setCellValue('E' . $rowIdx, (int)$b['high_stock_cnt']);
            $sheet1->setCellValue('F' . $rowIdx, (int)$b['out_stock_cnt']);
            $rowIdx++;
        }

        if ($rowIdx > 2) {
            $sheet1->setCellValue('A' . $rowIdx, 'Tổng cộng (' . $totalBrandCount . ' hãng)');
            $sheet1->setCellValue('B' . $rowIdx, "=SUM(B2:B" . ($rowIdx - 1) . ")");
            $sheet1->setCellValue('C' . $rowIdx, "=SUM(C2:C" . ($rowIdx - 1) . ")");
            $sheet1->setCellValue('D' . $rowIdx, "=SUM(D2:D" . ($rowIdx - 1) . ")");
            $sheet1->setCellValue('E' . $rowIdx, "=SUM(E2:E" . ($rowIdx - 1) . ")");
            $sheet1->setCellValue('F' . $rowIdx, "=SUM(F2:F" . ($rowIdx - 1) . ")");

            $totalRowStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F5E9']],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'B0BEC5']],
                ],
            ];
            $sheet1->getStyle("A{$rowIdx}:F{$rowIdx}")->applyFromArray($totalRowStyle);
            $sheet1->getStyle("A2:F" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet1->getStyle("B2:F{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        $sheet1->getStyle('A1:F1')->applyFromArray($headerStyle);
        $sheet1->getRowDimension(1)->setRowHeight(28);
        foreach (range('A', 'F') as $col) {
            $sheet1->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 2: Tồn kho theo hãng (11 cột)
        // ==========================================
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Tồn kho theo hãng');

        $sheet2->setCellValue('A1', 'Mã SKU');
        $sheet2->setCellValue('B1', 'Tên hãng');
        $sheet2->setCellValue('C1', 'Tên sản phẩm');
        $sheet2->setCellValue('D1', 'Màu');
        $sheet2->setCellValue('E1', 'Size');
        $sheet2->setCellValue('F1', 'Tồn tháng trước');
        $sheet2->setCellValue('G1', 'Tổng nhập trong tháng');
        $sheet2->setCellValue('H1', 'Tổng xuất trong tháng');
        $sheet2->setCellValue('I1', 'Tồn hiện tại');
        $sheet2->setCellValue('J1', 'Vị trí lưu trữ');
        $sheet2->setCellValue('K1', 'Trạng thái');

        $statusStyles = [
            'OUT_OF_STOCK' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8D7DA']],
                'font' => ['bold' => true, 'color' => ['rgb' => '842029']],
            ],
            'LOW_STOCK' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF3CD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '664D03']],
            ],
            'RECOMMEND_IMPORT' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CFE2FF']],
                'font' => ['bold' => true, 'color' => ['rgb' => '084298']],
            ],
            'NORMAL' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1E7DD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '0F5132']],
            ],
            'TARGET_MET' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D3D3D4']],
                'font' => ['bold' => true, 'color' => ['rgb' => '141619']],
            ],
            'HIGH_STOCK' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CFF4FC']],
                'font' => ['bold' => true, 'color' => ['rgb' => '055160']],
            ],
            'INSUFFICIENT_DATA' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E3E5']],
                'font' => ['bold' => false, 'color' => ['rgb' => '41464B']],
            ],
        ];

        $rowIdx = 2;
        foreach ($inventory as $item) {
            $statusCode = $item['status_code'] ?? 'INSUFFICIENT_DATA';
            $statusLabel = $item['status_label'] ?? 'Chưa đủ dữ liệu';

            $sheet2->setCellValue('A' . $rowIdx, $item['sku']);
            $sheet2->setCellValue('B' . $rowIdx, $item['brand']);
            $sheet2->setCellValue('C' . $rowIdx, $item['product_name']);
            $sheet2->setCellValue('D' . $rowIdx, $item['color']);
            $sheet2->setCellValue('E' . $rowIdx, $item['size']);
            $sheet2->setCellValue('F' . $rowIdx, (int)$item['prev_month_stock']);
            $sheet2->setCellValue('G' . $rowIdx, (int)$item['month_import']);
            $sheet2->setCellValue('H' . $rowIdx, (int)$item['month_export']);
            $sheet2->setCellValue('I' . $rowIdx, (int)$item['total_quantity']);
            // Gom tối đa 5 vị trí trên 1 hàng, nhiều hơn 5 sẽ tự xuống hàng
            $rawLocs = trim((string)($item['storage_locations'] ?? ''));
            $formattedLocs = $rawLocs;
            $locLines = 1;
            if ($rawLocs !== '' && $rawLocs !== 'Chưa xếp kệ') {
                $parts = array_values(array_filter(array_map('trim', explode(',', $rawLocs)), fn($v) => $v !== ''));
                if (count($parts) > 5) {
                    $chunks = array_chunk($parts, 5);
                    $formattedLocs = implode("\n", array_map(fn($ch) => implode(', ', $ch), $chunks));
                    $locLines = count($chunks);
                }
            }
            $sheet2->setCellValue('J' . $rowIdx, $formattedLocs);
            $sheet2->getStyle('J' . $rowIdx)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            if ($locLines > 1) {
                $sheet2->getRowDimension($rowIdx)->setRowHeight(max(22, $locLines * 18));
            }
            $sheet2->setCellValue('K' . $rowIdx, $statusLabel);

            if (isset($statusStyles[$statusCode])) {
                $sheet2->getStyle('K' . $rowIdx)->applyFromArray($statusStyles[$statusCode]);
            }
            $rowIdx++;
        }

        $sheet2->getStyle('A1:K1')->applyFromArray($headerStyle);
        $sheet2->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet2->getStyle("A2:K" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet2->getStyle("A2:A" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle("D2:E" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle("F2:I" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet2->getStyle("K2:K" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet2->setAutoFilter("A1:K" . ($rowIdx - 1));
        } else {
            $sheet2->setAutoFilter("A1:K1");
        }

        foreach (range('A', 'K') as $col) {
            if ($col === 'J') {
                $sheet2->getColumnDimension('J')->setAutoSize(false);
                $sheet2->getColumnDimension('J')->setWidth(48);
            } else {
                $sheet2->getColumnDimension($col)->setAutoSize(true);
            }
        }

        // ==========================================
        // SHEET 3: Thông tin nhập kho (13 cột)
        // ==========================================
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Thông tin nhập kho');

        $sheet3->setCellValue('A1', 'Mã phiếu');
        $sheet3->setCellValue('B1', 'Mã lô hàng');
        $sheet3->setCellValue('C1', 'Ngày nhập kho');
        $sheet3->setCellValue('D1', 'Mã SKU');
        $sheet3->setCellValue('E1', 'Tên hãng');
        $sheet3->setCellValue('F1', 'Tên sản phẩm');
        $sheet3->setCellValue('G1', 'Màu');
        $sheet3->setCellValue('H1', 'Size');
        $sheet3->setCellValue('I1', 'Tồn trước nhập');
        $sheet3->setCellValue('J1', 'Tổng số lượng');
        $sheet3->setCellValue('K1', 'Tồn sau nhập');
        $sheet3->setCellValue('L1', 'Nhân viên thực hiện');
        $sheet3->setCellValue('M1', 'Trạng thái phiếu');

        $rowIdx = 2;
        foreach ($importData as $item) {
            $txDate = !empty($item['tx_date']) ? date('d/m/Y H:i', strtotime($item['tx_date'])) : 'N/A';
            $stText = $ticketStatusMap[strtoupper($item['ticket_status'] ?? '')] ?? ($item['ticket_status'] ?? 'Hoàn thành');

            $sheet3->setCellValue('A' . $rowIdx, $item['ticket_code']);
            $sheet3->setCellValue('B' . $rowIdx, $item['batch_code']);
            $sheet3->setCellValue('C' . $rowIdx, $txDate);
            $sheet3->setCellValue('D' . $rowIdx, $item['sku']);
            $sheet3->setCellValue('E' . $rowIdx, $item['brand']);
            $sheet3->setCellValue('F' . $rowIdx, $item['product_name']);
            $sheet3->setCellValue('G' . $rowIdx, $item['color']);
            $sheet3->setCellValue('H' . $rowIdx, $item['size']);
            $sheet3->setCellValue('I' . $rowIdx, (int)$item['stock_before']);
            $sheet3->setCellValue('J' . $rowIdx, (int)$item['total_quantity']);
            $sheet3->setCellValue('K' . $rowIdx, (int)$item['stock_after']);
            $sheet3->setCellValue('L' . $rowIdx, $item['staff_name']);
            $sheet3->setCellValue('M' . $rowIdx, $stText);
            $rowIdx++;
        }

        $sheet3->getStyle('A1:M1')->applyFromArray($headerStyle);
        $sheet3->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet3->getStyle("A2:M" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet3->getStyle("A2:D" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet3->getStyle("G2:H" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet3->getStyle("I2:K" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet3->getStyle("M2:M" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet3->setAutoFilter("A1:M" . ($rowIdx - 1));
        } else {
            $sheet3->setAutoFilter("A1:M1");
        }

        foreach (range('A', 'M') as $col) {
            $sheet3->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 4: Thông tin xuất kho (13 cột)
        // ==========================================
        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('Thông tin xuất kho');

        $sheet4->setCellValue('A1', 'Mã phiếu');
        $sheet4->setCellValue('B1', 'Mã lô hàng');
        $sheet4->setCellValue('C1', 'Ngày xuất kho');
        $sheet4->setCellValue('D1', 'Mã SKU');
        $sheet4->setCellValue('E1', 'Tên hãng');
        $sheet4->setCellValue('F1', 'Tên sản phẩm');
        $sheet4->setCellValue('G1', 'Màu');
        $sheet4->setCellValue('H1', 'Size');
        $sheet4->setCellValue('I1', 'Tồn trước xuất');
        $sheet4->setCellValue('J1', 'Tổng số lượng');
        $sheet4->setCellValue('K1', 'Tồn sau xuất');
        $sheet4->setCellValue('L1', 'Nhân viên thực hiện');
        $sheet4->setCellValue('M1', 'Trạng thái phiếu');

        $rowIdx = 2;
        foreach ($exportData as $item) {
            $txDate = !empty($item['tx_date']) ? date('d/m/Y H:i', strtotime($item['tx_date'])) : 'N/A';
            $stText = $ticketStatusMap[strtoupper($item['ticket_status'] ?? '')] ?? ($item['ticket_status'] ?? 'Hoàn thành');

            $sheet4->setCellValue('A' . $rowIdx, $item['ticket_code']);
            $sheet4->setCellValue('B' . $rowIdx, $item['batch_code']);
            $sheet4->setCellValue('C' . $rowIdx, $txDate);
            $sheet4->setCellValue('D' . $rowIdx, $item['sku']);
            $sheet4->setCellValue('E' . $rowIdx, $item['brand']);
            $sheet4->setCellValue('F' . $rowIdx, $item['product_name']);
            $sheet4->setCellValue('G' . $rowIdx, $item['color']);
            $sheet4->setCellValue('H' . $rowIdx, $item['size']);
            $sheet4->setCellValue('I' . $rowIdx, (int)$item['stock_before']);
            $sheet4->setCellValue('J' . $rowIdx, (int)$item['total_quantity']);
            $sheet4->setCellValue('K' . $rowIdx, (int)$item['stock_after']);
            $sheet4->setCellValue('L' . $rowIdx, $item['staff_name']);
            $sheet4->setCellValue('M' . $rowIdx, $stText);
            $rowIdx++;
        }

        $sheet4->getStyle('A1:M1')->applyFromArray($headerStyle);
        $sheet4->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet4->getStyle("A2:M" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet4->getStyle("A2:D" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet4->getStyle("G2:H" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet4->getStyle("I2:K" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet4->getStyle("M2:M" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet4->setAutoFilter("A1:M" . ($rowIdx - 1));
        } else {
            $sheet4->setAutoFilter("A1:M1");
        }

        foreach (range('A', 'M') as $col) {
            $sheet4->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 5: Biểu đồ thống kê (KPI Tổng quan + Sức chứa + Xếp hạng/Cảnh báo + Biểu đồ động)
        // ==========================================
        $sheet5 = $spreadsheet->createSheet();
        $sheet5->setTitle('Biểu đồ thống kê');
        $sheet5->mergeCells('A1:E1');
        $sheet5->setCellValue('A1', 'BÁO CÁO TỔNG QUAN & BIỂU ĐỒ THỐNG KÊ KHO HÀNG');
        $sheet5->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '198754']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet5->getRowDimension(1)->setRowHeight(26);

        // --- A. BẢNG TỔNG QUAN KHO (KPI) ---
        $totalProductsCount = 0;
        $totalStockSum = 0;
        $totalLowSku = 0;
        $totalHighSku = 0;
        $totalOutSku = 0;
        foreach ($brandSummary as $b) {
            $totalProductsCount += (int)$b['total_products'];
            $totalStockSum += (int)$b['total_quantity'];
            $totalLowSku += (int)$b['low_stock_cnt'];
            $totalHighSku += (int)$b['high_stock_cnt'];
            $totalOutSku += (int)$b['out_stock_cnt'];
        }
        $totalImportQty = array_sum(array_map(fn($x) => (int)$x['total_quantity'], $importData));
        $totalExportQty = array_sum(array_map(fn($x) => (int)$x['total_quantity'], $exportData));

        $sheet5->mergeCells('A3:C3');
        $sheet5->setCellValue('A3', 'A. TỔNG QUAN KHO');
        $sheet5->getStyle('A3')->getFont()->setBold(true);
        $sheet5->setCellValue('A4', 'STT');
        $sheet5->setCellValue('B4', 'Tên chỉ số');
        $sheet5->setCellValue('C4', 'Giá trị');
        $sheet5->getStyle('A4:C4')->applyFromArray($headerStyle);

        $kpiRows = [
            [1, 'Tổng số hãng', count($brandSummary)],
            [2, 'Tổng số sản phẩm', $totalProductsCount],
            [3, 'Tổng số SKU', count($inventory)],
            [4, 'Tổng số lượng tồn kho', $totalStockSum],
            [5, 'Tổng số lượng nhập', $totalImportQty],
            [6, 'Tổng số lượng xuất', $totalExportQty],
            [7, 'Số SKU sắp hết hàng', $totalLowSku],
            [8, 'Số SKU tồn kho cao', $totalHighSku],
            [9, 'Số SKU hết hàng', $totalOutSku],
        ];
        $kr = 5;
        foreach ($kpiRows as $kpi) {
            $sheet5->setCellValue('A' . $kr, $kpi[0]);
            $sheet5->setCellValue('B' . $kr, $kpi[1]);
            $sheet5->setCellValue('C' . $kr, $kpi[2]);
            $kr++;
        }
        $sheet5->getStyle('A5:C13')->applyFromArray($borderStyle);
        $sheet5->getStyle('A5:A13')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet5->getStyle('C5:C13')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // --- B. THỐNG KÊ SỨC CHỨA KHO ---
        $sheet5->mergeCells('A15:C15');
        $sheet5->setCellValue('A15', 'B. THỐNG KÊ SỨC CHỨA KHO');
        $sheet5->getStyle('A15')->getFont()->setBold(true);
        $sheet5->setCellValue('A16', 'STT');
        $sheet5->setCellValue('B16', 'Chỉ số');
        $sheet5->setCellValue('C16', 'Giá trị');
        $sheet5->getStyle('A16:C16')->applyFromArray($headerStyle);

        $capRows = [
            [1, 'Tổng số kệ', $warehouseCapacity['total_shelves']],
            [2, 'Tổng số ô chứa', $warehouseCapacity['total_slots']],
            [3, 'Sức chứa', $warehouseCapacity['total_capacity']],
            [4, 'Số ô đang sử dụng', $warehouseCapacity['used_slots']],
            [5, 'Số ô còn trống', $warehouseCapacity['empty_slots']],
            [6, 'Tỷ lệ sử dụng sức chứa', $warehouseCapacity['usage_rate_pct'] . '%'],
        ];
        $cr = 17;
        foreach ($capRows as $cap) {
            $sheet5->setCellValue('A' . $cr, $cap[0]);
            $sheet5->setCellValue('B' . $cr, $cap[1]);
            $sheet5->setCellValue('C' . $cr, $cap[2]);
            $cr++;
        }
        $sheet5->getStyle('A17:C22')->applyFromArray($borderStyle);
        $sheet5->getStyle('A17:A22')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet5->getStyle('C17:C22')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // --- C. BẢNG XẾP HẠNG VÀ CẢNH BÁO ---
        $fmtSku = fn($x) => "• {$x['product_name']} ({$x['color']} - Size {$x['size']})";

        $byExport = $inventory;
        usort($byExport, fn($a, $b) => (int)$b['month_export'] <=> (int)$a['month_export']);
        $top10Export = array_slice(array_filter($byExport, fn($x) => (int)$x['month_export'] > 0), 0, 10);

        $byImport = $inventory;
        usort($byImport, fn($a, $b) => (int)$b['month_import'] <=> (int)$a['month_import']);
        $top10Import = array_slice(array_filter($byImport, fn($x) => (int)$x['month_import'] > 0), 0, 10);

        $byStock = $inventory;
        usort($byStock, fn($a, $b) => (int)$b['total_quantity'] <=> (int)$a['total_quantity']);
        $top10Stock = array_slice(array_filter($byStock, fn($x) => (int)$x['total_quantity'] > 0), 0, 10);

        $noExportList    = array_values(array_filter($inventory, fn($x) => (int)$x['total_export_30d'] === 0 && (int)$x['total_quantity'] > 0));
        $lowStockList    = array_values(array_filter($inventory, fn($x) => ($x['status_code'] ?? '') === 'LOW_STOCK'));
        $highStockList   = array_values(array_filter($inventory, fn($x) => ($x['status_code'] ?? '') === 'HIGH_STOCK'));
        $suggestImpList  = array_values(array_filter($inventory, fn($x) => ($x['suggested_import'] ?? 0) > 0));

        $sheet5->mergeCells('A24:D24');
        $sheet5->setCellValue('A24', 'C. BẢNG XẾP HẠNG VÀ CẢNH BÁO');
        $sheet5->getStyle('A24')->getFont()->setBold(true);
        $sheet5->setCellValue('A25', 'STT');
        $sheet5->setCellValue('B25', 'Nhóm thống kê');
        $sheet5->setCellValue('C25', 'Số lượng SKU');
        $sheet5->setCellValue('D25', 'Chi tiết sản phẩm');
        $sheet5->getStyle('A25:D25')->applyFromArray($headerStyle);

        $rankingRows = [
            [1, 'Top 10 sản phẩm xuất nhiều nhất', count($top10Export), implode("\n", array_map(fn($x) => $fmtSku($x) . " [Xuất: {$x['month_export']}]", $top10Export)) ?: '-'],
            [2, 'Top 10 sản phẩm nhập nhiều nhất', count($top10Import), implode("\n", array_map(fn($x) => $fmtSku($x) . " [Nhập: {$x['month_import']}]", $top10Import)) ?: '-'],
            [3, 'Top 10 sản phẩm tồn kho nhiều nhất', count($top10Stock), implode("\n", array_map(fn($x) => $fmtSku($x) . " [Tồn: {$x['total_quantity']}]", $top10Stock)) ?: '-'],
            [4, 'Sản phẩm không phát sinh xuất kho', count($noExportList), implode("\n", array_slice(array_map(fn($x) => $fmtSku($x) . " [Tồn: {$x['total_quantity']}]", $noExportList), 0, 15)) ?: '-'],
            [5, 'Sản phẩm sắp hết hàng', count($lowStockList), implode("\n", array_slice(array_map(fn($x) => $fmtSku($x) . " [Tồn: {$x['total_quantity']}]", $lowStockList), 0, 15)) ?: '-'],
            [6, 'Sản phẩm tồn kho cao', count($highStockList), implode("\n", array_slice(array_map(fn($x) => $fmtSku($x) . " [Tồn: {$x['total_quantity']}]", $highStockList), 0, 15)) ?: '-'],
            [7, 'Sản phẩm cần đề xuất nhập thêm', count($suggestImpList), implode("\n", array_slice(array_map(fn($x) => $fmtSku($x) . " [Đề xuất: +{$x['suggested_import']}]", $suggestImpList), 0, 15)) ?: '-'],
        ];
        $rr = 26;
        foreach ($rankingRows as $rk) {
            $sheet5->setCellValue('A' . $rr, $rk[0]);
            $sheet5->setCellValue('B' . $rr, $rk[1]);
            $sheet5->setCellValue('C' . $rr, $rk[2]);
            $sheet5->setCellValue('D' . $rr, $rk[3]);
            $lineCount = substr_count((string)$rk[3], "\n") + 1;
            $sheet5->getRowDimension($rr)->setRowHeight(max(20, $lineCount * 16));
            $rr++;
        }
        $sheet5->getStyle('A26:D32')->applyFromArray($borderStyle);
        $sheet5->getStyle('A26:D32')->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $sheet5->getStyle('A26:A32')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet5->getStyle('C26:C32')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet5->getStyle('D26:D32')->getAlignment()->setWrapText(true);

        // --- D. SẢN PHẨM - BIẾN THỂ GIAO DỊCH NHIỀU NHẤT ---
        $vfTitleRow = 34;
        $sheet5->mergeCells("A{$vfTitleRow}:E{$vfTitleRow}");
        $sheet5->setCellValue('A' . $vfTitleRow, 'D. SẢN PHẨM - BIẾN THỂ GIAO DỊCH NHIỀU NHẤT');
        $sheet5->getStyle('A' . $vfTitleRow)->getFont()->setBold(true);

        $vfHeaderRow = $vfTitleRow + 1;
        $sheet5->setCellValue('A' . $vfHeaderRow, 'STT');
        $sheet5->setCellValue('B' . $vfHeaderRow, 'Sản phẩm - Biến thể');
        $sheet5->setCellValue('C' . $vfHeaderRow, 'Nhập kho');
        $sheet5->setCellValue('D' . $vfHeaderRow, 'Xuất kho');
        $sheet5->setCellValue('E' . $vfHeaderRow, 'Tổng lưu chuyển');
        $sheet5->getStyle("A{$vfHeaderRow}:E{$vfHeaderRow}")->applyFromArray($headerStyle);

        $r = $vfHeaderRow + 1;
        $vfStt = 1;
        foreach ($variantFlowData as $vf) {
            $label = $vf['product_name'] . ' (' . $vf['color'] . ' - Size ' . $vf['size'] . ')';
            $imp = (int)($vf['imp'] ?? 0);
            $exp = (int)($vf['exp'] ?? 0);
            $sheet5->setCellValue('A' . $r, $vfStt++);
            $sheet5->setCellValue('B' . $r, $label);
            $sheet5->setCellValue('C' . $r, $imp);
            $sheet5->setCellValue('D' . $r, $exp);
            $sheet5->setCellValue('E' . $r, $imp + $exp);
            $r++;
        }
        $vfStartData = $vfHeaderRow + 1;
        $vfEndRow = max($vfStartData, $r - 1);
        if ($r > $vfStartData) {
            $sheet5->getStyle("A{$vfStartData}:E{$vfEndRow}")->applyFromArray($borderStyle);
            $sheet5->getStyle("A{$vfStartData}:A{$vfEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet5->setAutoFilter("A{$vfHeaderRow}:E{$vfEndRow}");
        }

        // --- E. SO SÁNH XUẤT NHẬP THEO TUẦN (CHI TIẾT BIẾN THỂ) ---
        $weekTitleRow = $vfEndRow + 2;
        $sheet5->mergeCells("A{$weekTitleRow}:F{$weekTitleRow}");
        $sheet5->setCellValue('A' . $weekTitleRow, 'E. SO SÁNH XUẤT NHẬP THEO TUẦN (TUẦN NÀY VS TUẦN TRƯỚC)');
        $sheet5->getStyle('A' . $weekTitleRow)->getFont()->setBold(true);

        $weekStartHeader = $weekTitleRow + 1;
        $sheet5->setCellValue('A' . $weekStartHeader, 'STT');
        $sheet5->setCellValue('B' . $weekStartHeader, 'Sản phẩm - Biến thể');
        $sheet5->setCellValue('C' . $weekStartHeader, 'Nhập tuần này');
        $sheet5->setCellValue('D' . $weekStartHeader, 'Xuất tuần này');
        $sheet5->setCellValue('E' . $weekStartHeader, 'Nhập tuần trước');
        $sheet5->setCellValue('F' . $weekStartHeader, 'Xuất tuần trước');
        $sheet5->getStyle("A{$weekStartHeader}:F{$weekStartHeader}")->applyFromArray($headerStyle);

        $wr = $weekStartHeader + 1;
        $wStt = 1;
        foreach ($weekCompare as $wc) {
            $wLabel = $wc['product_name'] . ' (' . $wc['color'] . ' - Size ' . $wc['size'] . ')';
            $sheet5->setCellValue('A' . $wr, $wStt++);
            $sheet5->setCellValue('B' . $wr, $wLabel);
            $sheet5->setCellValue('C' . $wr, (int)$wc['current_import']);
            $sheet5->setCellValue('D' . $wr, (int)$wc['current_export']);
            $sheet5->setCellValue('E' . $wr, (int)$wc['prev_import']);
            $sheet5->setCellValue('F' . $wr, (int)$wc['prev_export']);
            $wr++;
        }
        $weekEndRow = max($weekStartHeader + 1, $wr - 1);
        if ($wr > $weekStartHeader + 1) {
            $sheet5->getStyle("A" . ($weekStartHeader + 1) . ":F{$weekEndRow}")->applyFromArray($borderStyle);
            $sheet5->getStyle("A" . ($weekStartHeader + 1) . ":A{$weekEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // --- F. SO SÁNH XUẤT NHẬP THEO THÁNG (CHI TIẾT BIẾN THỂ) ---
        $monthTitleRow = $weekEndRow + 2;
        $sheet5->mergeCells("A{$monthTitleRow}:F{$monthTitleRow}");
        $sheet5->setCellValue('A' . $monthTitleRow, 'F. SO SÁNH XUẤT NHẬP THEO THÁNG (THÁNG NÀY VS THÁNG TRƯỚC)');
        $sheet5->getStyle('A' . $monthTitleRow)->getFont()->setBold(true);

        $monthStartHeader = $monthTitleRow + 1;
        $sheet5->setCellValue('A' . $monthStartHeader, 'STT');
        $sheet5->setCellValue('B' . $monthStartHeader, 'Sản phẩm - Biến thể');
        $sheet5->setCellValue('C' . $monthStartHeader, 'Nhập tháng này');
        $sheet5->setCellValue('D' . $monthStartHeader, 'Xuất tháng này');
        $sheet5->setCellValue('E' . $monthStartHeader, 'Nhập tháng trước');
        $sheet5->setCellValue('F' . $monthStartHeader, 'Xuất tháng trước');
        $sheet5->getStyle("A{$monthStartHeader}:F{$monthStartHeader}")->applyFromArray($headerStyle);

        $mr = $monthStartHeader + 1;
        $mStt = 1;
        foreach ($monthCompare as $mc) {
            $mLabel = $mc['product_name'] . ' (' . $mc['color'] . ' - Size ' . $mc['size'] . ')';
            $sheet5->setCellValue('A' . $mr, $mStt++);
            $sheet5->setCellValue('B' . $mr, $mLabel);
            $sheet5->setCellValue('C' . $mr, (int)$mc['current_import']);
            $sheet5->setCellValue('D' . $mr, (int)$mc['current_export']);
            $sheet5->setCellValue('E' . $mr, (int)$mc['prev_import']);
            $sheet5->setCellValue('F' . $mr, (int)$mc['prev_export']);
            $mr++;
        }
        $monthEndRow = max($monthStartHeader + 1, $mr - 1);
        if ($mr > $monthStartHeader + 1) {
            $sheet5->getStyle("A" . ($monthStartHeader + 1) . ":F{$monthEndRow}")->applyFromArray($borderStyle);
            $sheet5->getStyle("A" . ($monthStartHeader + 1) . ":A{$monthEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $sheet5->getColumnDimension('A')->setAutoSize(true);
        $sheet5->getColumnDimension('B')->setAutoSize(true);
        $sheet5->getColumnDimension('C')->setAutoSize(true);
        $sheet5->getColumnDimension('D')->setAutoSize(false);
        $sheet5->getColumnDimension('D')->setWidth(52);
        $sheet5->getColumnDimension('E')->setAutoSize(true);
        $sheet5->getColumnDimension('F')->setAutoSize(true);

        // --- TẠO CÁC BIỂU ĐỒ EXCEL NATIVE TRÊN SHEET 5 ---
        $brandLastRow = max(2, count($brandSummary) + 1);

        if (count($brandSummary) > 0) {
            $catBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Danh sách hãng'!\$A\$2:\$A\${$brandLastRow}", null, count($brandSummary))];
            $valBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Danh sách hãng'!\$C\$2:\$C\${$brandLastRow}", null, count($brandSummary))];
            $lblBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Danh sách hãng'!\$C\$1", null, 1)];

            $series1 = new DataSeries(DataSeries::TYPE_DOUGHNUTCHART, null, range(0, count($valBrand) - 1), $lblBrand, $catBrand, $valBrand);
            $chart1 = new Chart('chart_brand_structure', new Title('1. Cơ Cấu Thương Hiệu'), new Legend(Legend::POSITION_RIGHT, null, false), new PlotArea(null, [$series1]), true, DataSeries::EMPTY_AS_GAP);
            $chart1->setTopLeftPosition('H3');
            $chart1->setBottomRightPosition('O18');
            $sheet5->addChart($chart1);

            $series3 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valBrand) - 1), $lblBrand, $catBrand, $valBrand);
            $series3->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart3 = new Chart('chart_brand_stock', new Title('3. Tồn Kho Theo Hãng'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series3]), true, DataSeries::EMPTY_AS_GAP);
            $chart3->setTopLeftPosition('P3');
            $chart3->setBottomRightPosition('W18');
            $sheet5->addChart($chart3);
        }

        $nextChartTopRow = 20;

        if (count($variantFlowData) > 0) {
            $vfCount = count($variantFlowData);
            $vfHeight = max(18, $vfCount * 2 + 6);
            $vfBottomRow = $nextChartTopRow + $vfHeight;

            $catVf = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\${$vfStartData}:\$B\${$vfEndRow}", null, $vfCount)];
            $lblVf = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\${$vfHeaderRow}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$D\${$vfHeaderRow}", null, 1),
            ];
            $valVf = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\${$vfStartData}:\$C\${$vfEndRow}", null, $vfCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$D\${$vfStartData}:\$D\${$vfEndRow}", null, $vfCount),
            ];
            $series2 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valVf) - 1), $lblVf, $catVf, $valVf);
            $series2->setPlotDirection(DataSeries::DIRECTION_BAR);
            $chart2 = new Chart('chart_top_variants', new Title('2. Sản Phẩm Giao Dịch Nhiều Nhất'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series2]), true, DataSeries::EMPTY_AS_GAP);
            $chart2->setTopLeftPosition("H{$nextChartTopRow}");
            $chart2->setBottomRightPosition("W{$vfBottomRow}");
            $sheet5->addChart($chart2);

            $nextChartTopRow = $vfBottomRow + 2;
        }

        if (count($weekCompare) > 0) {
            $wStartData = $weekStartHeader + 1;
            $wCount = count($weekCompare);
            // Tự động giãn chiều cao theo số lượng biến thể + hiển thị thanh ngang full-width để tên sản phẩm không bị chồng lên nhau
            $wHeight = max(18, $wCount * 3 + 6);
            $wBottomRow = $nextChartTopRow + $wHeight;

            $catW = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\${$wStartData}:\$B\${$weekEndRow}", null, $wCount)];
            $lblW = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$D\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$E\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$F\${$weekStartHeader}", null, 1),
            ];
            $valW = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\${$wStartData}:\$C\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$D\${$wStartData}:\$D\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$E\${$wStartData}:\$E\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$F\${$wStartData}:\$F\${$weekEndRow}", null, $wCount),
            ];
            $series4a = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valW) - 1), $lblW, $catW, $valW);
            $series4a->setPlotDirection(DataSeries::DIRECTION_BAR);
            $chart4a = new Chart('chart_week_compare', new Title('4a. So Sánh Xuất Nhập: Tuần Này vs Tuần Trước'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series4a]), true, DataSeries::EMPTY_AS_GAP);
            $chart4a->setTopLeftPosition("H{$nextChartTopRow}");
            $chart4a->setBottomRightPosition("W{$wBottomRow}");
            $sheet5->addChart($chart4a);

            $nextChartTopRow = $wBottomRow + 2;
        }

        if (count($monthCompare) > 0) {
            $mStartData = $monthStartHeader + 1;
            $mCount = count($monthCompare);
            $mHeight = max(18, $mCount * 3 + 6);
            $mBottomRow = $nextChartTopRow + $mHeight;

            $catM = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\${$mStartData}:\$B\${$monthEndRow}", null, $mCount)];
            $lblM = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$D\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$E\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$F\${$monthStartHeader}", null, 1),
            ];
            $valM = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\${$mStartData}:\$C\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$D\${$mStartData}:\$D\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$E\${$mStartData}:\$E\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$F\${$mStartData}:\$F\${$monthEndRow}", null, $mCount),
            ];
            $series4b = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valM) - 1), $lblM, $catM, $valM);
            $series4b->setPlotDirection(DataSeries::DIRECTION_BAR);
            $chart4b = new Chart('chart_month_compare', new Title('4b. So Sánh Xuất Nhập: Tháng Này vs Tháng Trước'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series4b]), true, DataSeries::EMPTY_AS_GAP);
            $chart4b->setTopLeftPosition("H{$nextChartTopRow}");
            $chart4b->setBottomRightPosition("W{$mBottomRow}");
            $sheet5->addChart($chart4b);
        }

        // ==========================================
        // SHEET 6: Danh sách nhân viên (11 cột)
        // ==========================================
        $sheet6 = $spreadsheet->createSheet();
        $sheet6->setTitle('Danh sách nhân viên');

        $sheet6->setCellValue('A1', 'Mã nhân viên');
        $sheet6->setCellValue('B1', 'Họ và tên');
        $sheet6->setCellValue('C1', 'Chức vụ');
        $sheet6->setCellValue('D1', 'Số điện thoại');
        $sheet6->setCellValue('E1', 'Địa chỉ');
        $sheet6->setCellValue('F1', 'Trạng thái');
        $sheet6->setCellValue('G1', 'Ngày tạo tài khoản');
        $sheet6->setCellValue('H1', 'Số phiếu nhập đã thực hiện');
        $sheet6->setCellValue('I1', 'Số phiếu xuất đã thực hiện');
        $sheet6->setCellValue('J1', 'Tổng số lượng nhập');
        $sheet6->setCellValue('K1', 'Tổng số lượng xuất');

        $roleLabels = [
            'ADMIN'   => 'Quản trị viên',
            'MANAGER' => 'Quản lý',
            'STAFF'   => 'Nhân viên',
        ];

        $empRow = 2;
        foreach ($employeesData as $emp) {
            $roleCode = strtoupper($emp['role'] ?? '');
            $roleText = $roleLabels[$roleCode] ?? $roleCode;
            $isActive = ($emp['status'] === 't' || $emp['status'] === true || $emp['status'] === 1 || $emp['status'] === '1');
            $createdAt = !empty($emp['created_at']) ? date('d/m/Y H:i', strtotime($emp['created_at'])) : 'N/A';

            $sheet6->setCellValue('A' . $empRow, 'NV-' . str_pad((string)$emp['user_id'], 4, '0', STR_PAD_LEFT));
            $sheet6->setCellValue('B' . $empRow, $emp['full_name'] ?? '');
            $sheet6->setCellValue('C' . $empRow, $roleText);
            $sheet6->setCellValue('D' . $empRow, $emp['phone_number'] ?? '');
            $sheet6->setCellValue('E' . $empRow, $emp['address'] ?? '');
            $sheet6->setCellValue('F' . $empRow, $isActive ? 'Đang hoạt động' : 'Đã khóa');
            $sheet6->setCellValue('G' . $empRow, $createdAt);
            $sheet6->setCellValue('H' . $empRow, (int)($emp['import_tickets'] ?? 0));
            $sheet6->setCellValue('I' . $empRow, (int)($emp['export_tickets'] ?? 0));
            $sheet6->setCellValue('J' . $empRow, (int)($emp['total_import_qty'] ?? 0));
            $sheet6->setCellValue('K' . $empRow, (int)($emp['total_export_qty'] ?? 0));
            $empRow++;
        }

        $sheet6->getStyle('A1:K1')->applyFromArray($headerStyle);
        $sheet6->getRowDimension(1)->setRowHeight(28);

        if ($empRow > 2) {
            $sheet6->getStyle("A2:K" . ($empRow - 1))->applyFromArray($borderStyle);
            $sheet6->getStyle("A2:A" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet6->getStyle("C2:D" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet6->getStyle("F2:G" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet6->getStyle("H2:K" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet6->setAutoFilter("A1:K" . ($empRow - 1));
        } else {
            $sheet6->setAutoFilter("A1:K1");
        }

        foreach (range('A', 'K') as $col) {
            $sheet6->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================================
        // SHEET 7: TÀI CHÍNH KHO & THỐNG KÊ NHÀ CUNG CẤP
        // ==========================================================
        $finStart = !empty($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
        $finEnd = !empty($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
        $finStats = $this->reportModel->getFinancialStats($finStart, $finEnd);
        $supStats = $this->reportModel->getSupplierImportStats($finStart, $finEnd);

        $rankingStats = $this->reportModel->getValueRankingStats($finStart, $finEnd);

        $sheet7 = $spreadsheet->createSheet();
        $sheet7->setTitle('Tai_chinh_NCC');
        $sheet7->setCellValue('A1', 'BÁO CÁO TÀI CHÍNH KHO & NHẬP HÀNG THEO NHÀ CUNG CẤP');
        $sheet7->mergeCells('A1:F1');
        $sheet7->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet7->setCellValue('A2', 'Kỳ báo cáo: ' . date('d/m/Y', strtotime($finStart)) . ' - ' . date('d/m/Y', strtotime($finEnd)));
        $sheet7->mergeCells('A2:F2');

        // Merge A:C cho nhãn chỉ tiêu để không kéo giãn cột A (STT) của bảng bên dưới
        $sheet7->setCellValue('A4', 'Chỉ tiêu tài chính & Nhà cung cấp');
        $sheet7->mergeCells('A4:C4');
        $sheet7->setCellValue('D4', 'Giá trị');
        $sheet7->mergeCells('D4:F4');
        $sheet7->getStyle('A4:F4')->applyFromArray($headerStyle);

        $kpi7Rows = [
            ['Tổng số nhà cung cấp hiện tại', $rankingStats['total_suppliers'] . ' NCC (' . $rankingStats['active_suppliers'] . ' đang hoạt động)', null],
            ['Tổng giá trị tồn kho hiện tại (VNĐ)', (float)$finStats['total_stock_value'], '#,##0'],
            ['Tổng giá trị nhập kho trong kỳ (VNĐ)', (float)$finStats['period_import_value'], '#,##0'],
            ['Tổng giá trị xuất kho (giá vốn) trong kỳ (VNĐ)', (float)$finStats['period_export_value'], '#,##0'],
        ];
        $kRow = 5;
        foreach ($kpi7Rows as [$lbl, $val, $fmt]) {
            $sheet7->setCellValue('A' . $kRow, $lbl);
            $sheet7->mergeCells("A{$kRow}:C{$kRow}");
            $sheet7->setCellValue('D' . $kRow, $val);
            $sheet7->mergeCells("D{$kRow}:F{$kRow}");
            if ($fmt) {
                $sheet7->getStyle("D{$kRow}")->getNumberFormat()->setFormatCode($fmt);
            }
            $sheet7->getStyle("D{$kRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $kRow++;
        }
        $sheet7->getStyle('A5:F8')->applyFromArray($borderStyle);

        $sheet7->setCellValue('A10', 'STT');
        $sheet7->setCellValue('B10', 'Nhà cung cấp');
        $sheet7->setCellValue('C10', 'Số biên bản nhập');
        $sheet7->setCellValue('D10', 'SL yêu cầu');
        $sheet7->setCellValue('E10', 'SL thực nhập');
        $sheet7->setCellValue('F10', 'Tổng giá trị nhập (VNĐ)');
        $sheet7->getStyle('A10:F10')->applyFromArray($headerStyle);

        $sRow = 11;
        $sumExp = 0; $sumAct = 0; $sumVal = 0;
        foreach ($supStats as $idx => $s) {
            $sumExp += (int)$s['total_expected'];
            $sumAct += (int)$s['total_actual'];
            $sumVal += (float)$s['total_value'];
            $sheet7->setCellValue('A' . $sRow, $idx + 1);
            $sheet7->setCellValue('B' . $sRow, $s['supplier_name']);
            $sheet7->setCellValue('C' . $sRow, (int)$s['record_count']);
            $sheet7->setCellValue('D' . $sRow, (int)$s['total_expected']);
            $sheet7->setCellValue('E' . $sRow, (int)$s['total_actual']);
            $sheet7->setCellValue('F' . $sRow, (float)$s['total_value']);
            $sRow++;
        }
        $sheet7->setCellValue('B' . $sRow, 'TỔNG CỘNG');
        $sheet7->setCellValue('D' . $sRow, $sumExp);
        $sheet7->setCellValue('E' . $sRow, $sumAct);
        $sheet7->setCellValue('F' . $sRow, $sumVal);
        $sheet7->getStyle('A' . $sRow . ':F' . $sRow)->getFont()->setBold(true);
        $sheet7->getStyle('A11:F' . $sRow)->applyFromArray($borderStyle);
        $sheet7->getStyle('A11:A' . $sRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet7->getStyle('C11:F' . $sRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet7->getStyle('F11:F' . $sRow)->getNumberFormat()->setFormatCode('#,##0');

        // Cố định cột STT gọn gàng, các cột còn lại fit theo nội dung
        $sheet7->getColumnDimension('A')->setAutoSize(false)->setWidth(8);
        $sheet7->getColumnDimension('B')->setAutoSize(false)->setWidth(32);
        foreach (['C', 'D', 'E', 'F'] as $col) {
            $sheet7->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 8: Xếp hạng giá trị Nhập / Xuất (Lớn -> Bé)
        // ==========================================
        $sheet8 = $spreadsheet->createSheet();
        $sheet8->setTitle('Xếp hạng giá trị');
        $sheet8->setCellValue('A1', 'XẾP HẠNG GIÁ TRỊ NHẬP / XUẤT TỪ LỚN ĐẾN BÉ (NCC - HÃNG - SẢN PHẨM - BIẾN THỂ)');
        $sheet8->mergeCells('A1:H1');
        $sheet8->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet8->setCellValue('A2', 'Kỳ báo cáo: ' . date('d/m/Y', strtotime($finStart)) . ' - ' . date('d/m/Y', strtotime($finEnd))
            . '  |  Tổng NCC hiện tại: ' . $rankingStats['total_suppliers'] . ' (' . $rankingStats['active_suppliers'] . ' hoạt động)');
        $sheet8->mergeCells('A2:H2');

        $r8 = 4;
        $renderRankBlock = function (string $title, array $headers, array $rows, callable $mapper) use ($sheet8, &$r8, $headerStyle, $borderStyle) {
            $colCount = count($headers);
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);
            $sheet8->setCellValue('A' . $r8, $title);
            $sheet8->mergeCells("A{$r8}:{$lastCol}{$r8}");
            $sheet8->getStyle("A{$r8}")->getFont()->setBold(true)->setSize(11);
            $r8++;

            foreach ($headers as $ci => $h) {
                $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci + 1);
                $sheet8->setCellValue($colL . $r8, $h);
            }
            $sheet8->getStyle("A{$r8}:{$lastCol}{$r8}")->applyFromArray($headerStyle);
            $sheet8->getRowDimension($r8)->setRowHeight(24);
            $r8++;

            $dataStart = $r8;
            if (empty($rows)) {
                $sheet8->setCellValue('A' . $r8, 'Không có dữ liệu phát sinh trong kỳ.');
                $sheet8->mergeCells("A{$r8}:{$lastCol}{$r8}");
                $sheet8->getStyle("A{$r8}:{$lastCol}{$r8}")->applyFromArray($borderStyle);
                $r8 += 2;
                return;
            }
            foreach ($rows as $idx => $row) {
                $vals = $mapper($idx + 1, $row);
                foreach ($vals as $ci => $v) {
                    $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci + 1);
                    $sheet8->setCellValue($colL . $r8, $v);
                }
                $r8++;
            }
            $dataEnd = $r8 - 1;
            $sheet8->getStyle("A{$dataStart}:{$lastCol}{$dataEnd}")->applyFromArray($borderStyle);
            $sheet8->getStyle("A{$dataStart}:A{$dataEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            // 5 cột cuối luôn là: SL Nhập, Giá trị Nhập, SL Xuất, Giá trị Xuất, Tổng giá trị
            for ($k = $colCount - 4; $k <= $colCount; $k++) {
                $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($k);
                $sheet8->getStyle("{$colL}{$dataStart}:{$colL}{$dataEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet8->getStyle("{$colL}{$dataStart}:{$colL}{$dataEnd}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $r8 += 2;
        };

        $renderRankBlock(
            '1. XẾP HẠNG NHÀ CUNG CẤP THEO GIÁ TRỊ NHẬP / XUẤT',
            ['STT', 'Nhà cung cấp', 'SL nhập', 'Giá trị nhập (VNĐ)', 'SL xuất', 'Giá trị xuất (VNĐ)', 'Tổng giá trị (VNĐ)'],
            $rankingStats['by_supplier'],
            fn($stt, $x) => [$stt, $x['name'], (int)$x['import_qty'], (float)$x['import_value'], (int)$x['export_qty'], (float)$x['export_value'], (float)$x['total_value']]
        );

        $renderRankBlock(
            '2. XẾP HẠNG HÃNG (DANH MỤC) THEO GIÁ TRỊ NHẬP / XUẤT',
            ['STT', 'Hãng / Danh mục', 'SL nhập', 'Giá trị nhập (VNĐ)', 'SL xuất', 'Giá trị xuất (VNĐ)', 'Tổng giá trị (VNĐ)'],
            $rankingStats['by_brand'],
            fn($stt, $x) => [$stt, $x['name'], (int)$x['import_qty'], (float)$x['import_value'], (int)$x['export_qty'], (float)$x['export_value'], (float)$x['total_value']]
        );

        $renderRankBlock(
            '3. XẾP HẠNG SẢN PHẨM THEO GIÁ TRỊ NHẬP / XUẤT',
            ['STT', 'Tên sản phẩm', 'Hãng', 'SL nhập', 'Giá trị nhập (VNĐ)', 'SL xuất', 'Giá trị xuất (VNĐ)', 'Tổng giá trị (VNĐ)'],
            $rankingStats['by_product'],
            fn($stt, $x) => [$stt, $x['name'], $x['brand'], (int)$x['import_qty'], (float)$x['import_value'], (int)$x['export_qty'], (float)$x['export_value'], (float)$x['total_value']]
        );

        $renderRankBlock(
            '4. XẾP HẠNG BIẾN THỂ THEO GIÁ TRỊ NHẬP / XUẤT',
            ['STT', 'SKU - Biến thể (Màu / Size)', 'Sản phẩm (Hãng)', 'SL nhập', 'Giá trị nhập (VNĐ)', 'SL xuất', 'Giá trị xuất (VNĐ)', 'Tổng giá trị (VNĐ)'],
            $rankingStats['by_variant'],
            fn($stt, $x) => [$stt, $x['sku'] . ' (' . $x['color'] . ' - Sz ' . $x['size'] . ')', $x['product_name'] . ' (' . $x['brand'] . ')', (int)$x['import_qty'], (float)$x['import_value'], (int)$x['export_qty'], (float)$x['export_value'], (float)$x['total_value']]
        );

        // Fit độ rộng cột gọn gàng (cột A = STT luôn nhỏ gọn)
        $sheet8Widths = ['A' => 8, 'B' => 34, 'C' => 28, 'D' => 14, 'E' => 20, 'F' => 14, 'G' => 20, 'H' => 22];
        foreach ($sheet8Widths as $col => $w) {
            $sheet8->getColumnDimension($col)->setAutoSize(false)->setWidth($w);
        }

        // Đặt active sheet về sheet 1 khi mở file
        $spreadsheet->setActiveSheetIndex(0);

        // 4. Thiết lập header tải file về trình duyệt
        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Cache-Control: max-age=0');
        header('Pragma: public');

        $writer = new Xlsx($spreadsheet);
        $writer->setIncludeCharts(true);
        $writer->save('php://output');
        exit;
    }
}
