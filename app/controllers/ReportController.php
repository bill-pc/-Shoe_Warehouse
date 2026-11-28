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


        // 2. Nếu là Manager, lấy thêm dữ liệu phân tích
        if ($role === 'MANAGER') {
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
            'all_stats'     => $this->reportModel->getGeneralStats($start_date, $end_date),
            'top_5_days'    => $this->reportModel->getTop5BusiestDays($start_date, $end_date),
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
        $brandSummary    = $this->reportModel->getExcelBrandSummary();
        $inventory       = $this->reportModel->getExcelInventory();
        $importData      = $this->reportModel->getExcelTransactionReport('IMPORT', $startDate, $endDate);
        $exportData      = $this->reportModel->getExcelTransactionReport('EXPORT', $startDate, $endDate);
        $variantFlowData = $this->reportModel->getVariantFlowDetail($startDate, $endDate);
        $weekCompare     = $this->reportModel->getExcelPeriodComparison('week');
        $monthCompare    = $this->reportModel->getExcelPeriodComparison('month');
        $employeesData   = $this->reportModel->getExcelEmployees();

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
        // SHEET 1: Danh sách các hãng có trong kho
        // ==========================================
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Danh sách hãng');

        // Tiêu đề bảng
        $sheet1->setCellValue('A1', 'Tên hãng');
        $sheet1->setCellValue('B1', 'Số lượng sản phẩm mỗi hãng');
        $sheet1->setCellValue('C1', 'Tổng số lượng tất cả sản phẩm có trong hãng');

        $rowIdx = 2;
        $totalBrandCount = count($brandSummary);

        foreach ($brandSummary as $b) {
            $sheet1->setCellValue('A' . $rowIdx, $b['brand']);
            $sheet1->setCellValue('B' . $rowIdx, (int)$b['total_products']);
            $sheet1->setCellValue('C' . $rowIdx, (int)$b['total_quantity']);
            $rowIdx++;
        }

        // Hàng tổng kết nếu có dữ liệu
        if ($rowIdx > 2) {
            $sheet1->setCellValue('A' . $rowIdx, 'Tổng cộng (' . $totalBrandCount . ' hãng)');
            $sheet1->setCellValue('B' . $rowIdx, "=SUM(B2:B" . ($rowIdx - 1) . ")");
            $sheet1->setCellValue('C' . $rowIdx, "=SUM(C2:C" . ($rowIdx - 1) . ")");

            $totalRowStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F5E9']],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'B0BEC5']],
                ],
            ];
            $sheet1->getStyle("A{$rowIdx}:C{$rowIdx}")->applyFromArray($totalRowStyle);
            $sheet1->getStyle("A2:C" . ($rowIdx - 1))->applyFromArray($borderStyle);
        }

        $sheet1->getStyle('A1:C1')->applyFromArray($headerStyle);
        $sheet1->getRowDimension(1)->setRowHeight(28);

        // Canh giữa số lượng
        if ($rowIdx > 2) {
            $sheet1->getStyle("B2:C{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // Tự động căn chỉnh độ rộng cột
        foreach (range('A', 'C') as $col) {
            $sheet1->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 2: Tồn kho gom nhóm theo hãng (Filter)
        // ==========================================
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Tồn kho theo hãng');

        $sheet2->setCellValue('A1', 'Mã SKU');
        $sheet2->setCellValue('B1', 'Tên hãng');
        $sheet2->setCellValue('C1', 'Tên sản phẩm');
        $sheet2->setCellValue('D1', 'Màu');
        $sheet2->setCellValue('E1', 'Size');
        $sheet2->setCellValue('F1', 'Tổng số lượng');
        $sheet2->setCellValue('G1', 'Trạng thái');

        // Bảng màu highlight cho từng trạng thái tồn kho
        $statusStyles = [
            'OUT_OF_STOCK' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8D7DA']],
                'font' => ['bold' => true, 'color' => ['rgb' => '842029']],
            ],
            'LOW_STOCK' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF3CD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '664D03']],
            ],
            'NORMAL' => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1E7DD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '0F5132']],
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
            $sheet2->setCellValue('F' . $rowIdx, (int)$item['total_quantity']);
            $sheet2->setCellValue('G' . $rowIdx, $statusLabel);

            if (isset($statusStyles[$statusCode])) {
                $sheet2->getStyle('G' . $rowIdx)->applyFromArray($statusStyles[$statusCode]);
            }
            $rowIdx++;
        }

        $sheet2->getStyle('A1:G1')->applyFromArray($headerStyle);
        $sheet2->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet2->getStyle("A2:G" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet2->getStyle("A2:A" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle("D2:E" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle("F2:F" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet2->getStyle("G2:G" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            // Bật bộ lọc AutoFilter
            $sheet2->setAutoFilter("A1:G" . ($rowIdx - 1));
        } else {
            $sheet2->setAutoFilter("A1:G1");
        }

        foreach (range('A', 'G') as $col) {
            $sheet2->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 3: Thông tin nhập kho (Filter)
        // ==========================================
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Thông tin nhập kho');

        $sheet3->setCellValue('A1', 'Mã phiếu');
        $sheet3->setCellValue('B1', 'Mã lô hàng');
        $sheet3->setCellValue('C1', 'Mã SKU');
        $sheet3->setCellValue('D1', 'Tên hãng');
        $sheet3->setCellValue('E1', 'Tên sản phẩm');
        $sheet3->setCellValue('F1', 'Màu');
        $sheet3->setCellValue('G1', 'Size');
        $sheet3->setCellValue('H1', 'Tổng số lượng');

        $rowIdx = 2;
        foreach ($importData as $item) {
            $sheet3->setCellValue('A' . $rowIdx, $item['ticket_code']);
            $sheet3->setCellValue('B' . $rowIdx, $item['batch_code']);
            $sheet3->setCellValue('C' . $rowIdx, $item['sku']);
            $sheet3->setCellValue('D' . $rowIdx, $item['brand']);
            $sheet3->setCellValue('E' . $rowIdx, $item['product_name']);
            $sheet3->setCellValue('F' . $rowIdx, $item['color']);
            $sheet3->setCellValue('G' . $rowIdx, $item['size']);
            $sheet3->setCellValue('H' . $rowIdx, (int)$item['total_quantity']);
            $rowIdx++;
        }

        $sheet3->getStyle('A1:H1')->applyFromArray($headerStyle);
        $sheet3->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet3->getStyle("A2:H" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet3->getStyle("A2:C" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet3->getStyle("F2:G" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet3->getStyle("H2:H" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            // Bật bộ lọc AutoFilter
            $sheet3->setAutoFilter("A1:H" . ($rowIdx - 1));
        } else {
            $sheet3->setAutoFilter("A1:H1");
        }

        foreach (range('A', 'H') as $col) {
            $sheet3->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 4: Thông tin xuất kho (Filter)
        // ==========================================
        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('Thông tin xuất kho');

        $sheet4->setCellValue('A1', 'Mã phiếu');
        $sheet4->setCellValue('B1', 'Mã lô hàng');
        $sheet4->setCellValue('C1', 'Mã SKU');
        $sheet4->setCellValue('D1', 'Tên hãng');
        $sheet4->setCellValue('E1', 'Tên sản phẩm');
        $sheet4->setCellValue('F1', 'Màu');
        $sheet4->setCellValue('G1', 'Size');
        $sheet4->setCellValue('H1', 'Tổng số lượng');

        $rowIdx = 2;
        foreach ($exportData as $item) {
            $sheet4->setCellValue('A' . $rowIdx, $item['ticket_code']);
            $sheet4->setCellValue('B' . $rowIdx, $item['batch_code']);
            $sheet4->setCellValue('C' . $rowIdx, $item['sku']);
            $sheet4->setCellValue('D' . $rowIdx, $item['brand']);
            $sheet4->setCellValue('E' . $rowIdx, $item['product_name']);
            $sheet4->setCellValue('F' . $rowIdx, $item['color']);
            $sheet4->setCellValue('G' . $rowIdx, $item['size']);
            $sheet4->setCellValue('H' . $rowIdx, (int)$item['total_quantity']);
            $rowIdx++;
        }

        $sheet4->getStyle('A1:H1')->applyFromArray($headerStyle);
        $sheet4->getRowDimension(1)->setRowHeight(28);

        if ($rowIdx > 2) {
            $sheet4->getStyle("A2:H" . ($rowIdx - 1))->applyFromArray($borderStyle);
            $sheet4->getStyle("A2:C" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet4->getStyle("F2:G" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet4->getStyle("H2:H" . ($rowIdx - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            // Bật bộ lọc AutoFilter
            $sheet4->setAutoFilter("A1:H" . ($rowIdx - 1));
        } else {
            $sheet4->setAutoFilter("A1:H1");
        }

        foreach (range('A', 'H') as $col) {
            $sheet4->getColumnDimension($col)->setAutoSize(true);
        }

        // ==========================================
        // SHEET 5: Biểu đồ thống kê (Tương tác động theo bảng dữ liệu)
        // ==========================================
        $sheet5 = $spreadsheet->createSheet();
        $sheet5->setTitle('Biểu đồ thống kê');
        $sheet5->setCellValue('A1', 'BIỂU ĐỒ THỐNG KÊ KHO HÀNG (TƯƠNG TÁC ĐỘNG)');
        $sheet5->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '198754']],
        ]);

        // --- BẢNG 1: Top sản phẩm & biến thể giao dịch nhiều nhất ---
        $sheet5->setCellValue('A3', 'Sản phẩm - Biến thể');
        $sheet5->setCellValue('B3', 'Nhập kho');
        $sheet5->setCellValue('C3', 'Xuất kho');
        $sheet5->setCellValue('D3', 'Tổng lưu chuyển');
        $sheet5->getStyle('A3:D3')->applyFromArray($headerStyle);

        $r = 4;
        foreach ($variantFlowData as $vf) {
            $label = $vf['product_name'] . ' (' . $vf['color'] . ' - Sz ' . $vf['size'] . ')';
            $imp = (int)($vf['imp'] ?? 0);
            $exp = (int)($vf['exp'] ?? 0);
            $sheet5->setCellValue('A' . $r, $label);
            $sheet5->setCellValue('B' . $r, $imp);
            $sheet5->setCellValue('C' . $r, $exp);
            $sheet5->setCellValue('D' . $r, $imp + $exp);
            $r++;
        }
        $vfEndRow = max(4, $r - 1);
        if ($r > 4) {
            $sheet5->getStyle("A4:D{$vfEndRow}")->applyFromArray($borderStyle);
            $sheet5->setAutoFilter("A3:D{$vfEndRow}");
        }

        // --- BẢNG 2: So sánh Xuất/Nhập Tuần này vs Tuần trước ---
        $weekStartHeader = $vfEndRow + 3;
        $sheet5->setCellValue('A' . $weekStartHeader, 'Sản phẩm (Tuần)');
        $sheet5->setCellValue('B' . $weekStartHeader, 'Nhập tuần này');
        $sheet5->setCellValue('C' . $weekStartHeader, 'Xuất tuần này');
        $sheet5->setCellValue('D' . $weekStartHeader, 'Nhập tuần trước');
        $sheet5->setCellValue('E' . $weekStartHeader, 'Xuất tuần trước');
        $sheet5->getStyle("A{$weekStartHeader}:E{$weekStartHeader}")->applyFromArray($headerStyle);

        $wr = $weekStartHeader + 1;
        foreach ($weekCompare as $wc) {
            $sheet5->setCellValue('A' . $wr, $wc['product_name']);
            $sheet5->setCellValue('B' . $wr, (int)$wc['current_import']);
            $sheet5->setCellValue('C' . $wr, (int)$wc['current_export']);
            $sheet5->setCellValue('D' . $wr, (int)$wc['prev_import']);
            $sheet5->setCellValue('E' . $wr, (int)$wc['prev_export']);
            $wr++;
        }
        $weekEndRow = max($weekStartHeader + 1, $wr - 1);
        if ($wr > $weekStartHeader + 1) {
            $sheet5->getStyle("A" . ($weekStartHeader + 1) . ":E{$weekEndRow}")->applyFromArray($borderStyle);
        }

        // --- BẢNG 3: So sánh Xuất/Nhập Tháng này vs Tháng trước ---
        $monthStartHeader = $weekEndRow + 3;
        $sheet5->setCellValue('A' . $monthStartHeader, 'Sản phẩm (Tháng)');
        $sheet5->setCellValue('B' . $monthStartHeader, 'Nhập tháng này');
        $sheet5->setCellValue('C' . $monthStartHeader, 'Xuất tháng này');
        $sheet5->setCellValue('D' . $monthStartHeader, 'Nhập tháng trước');
        $sheet5->setCellValue('E' . $monthStartHeader, 'Xuất tháng trước');
        $sheet5->getStyle("A{$monthStartHeader}:E{$monthStartHeader}")->applyFromArray($headerStyle);

        $mr = $monthStartHeader + 1;
        foreach ($monthCompare as $mc) {
            $sheet5->setCellValue('A' . $mr, $mc['product_name']);
            $sheet5->setCellValue('B' . $mr, (int)$mc['current_import']);
            $sheet5->setCellValue('C' . $mr, (int)$mc['current_export']);
            $sheet5->setCellValue('D' . $mr, (int)$mc['prev_import']);
            $sheet5->setCellValue('E' . $mr, (int)$mc['prev_export']);
            $mr++;
        }
        $monthEndRow = max($monthStartHeader + 1, $mr - 1);
        if ($mr > $monthStartHeader + 1) {
            $sheet5->getStyle("A" . ($monthStartHeader + 1) . ":E{$monthEndRow}")->applyFromArray($borderStyle);
        }

        foreach (range('A', 'E') as $col) {
            $sheet5->getColumnDimension($col)->setAutoSize(true);
        }

        // --- TẠO CÁC BIỂU ĐỒ EXCEL NATIVE TRÊN SHEET 5 ---
        $brandLastRow = max(2, count($brandSummary) + 1);

        // 1. Biểu đồ Cơ Cấu Thương Hiệu (Doughnut Chart)
        if (count($brandSummary) > 0) {
            $catBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Danh sách hãng'!\$A\$2:\$A\${$brandLastRow}", null, count($brandSummary))];
            $valBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Danh sách hãng'!\$C\$2:\$C\${$brandLastRow}", null, count($brandSummary))];
            $lblBrand = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Danh sách hãng'!\$C\$1", null, 1)];

            $series1 = new DataSeries(DataSeries::TYPE_DOUGHNUTCHART, null, range(0, count($valBrand) - 1), $lblBrand, $catBrand, $valBrand);
            $chart1 = new Chart('chart_brand_structure', new Title('1. Cơ Cấu Thương Hiệu'), new Legend(Legend::POSITION_RIGHT, null, false), new PlotArea(null, [$series1]), true, DataSeries::EMPTY_AS_GAP);
            $chart1->setTopLeftPosition('G3');
            $chart1->setBottomRightPosition('N18');
            $sheet5->addChart($chart1);

            // 3. Biểu đồ Tồn Kho Theo Hãng (Column Chart)
            $series3 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valBrand) - 1), $lblBrand, $catBrand, $valBrand);
            $series3->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart3 = new Chart('chart_brand_stock', new Title('3. Tồn Kho Theo Hãng'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series3]), true, DataSeries::EMPTY_AS_GAP);
            $chart3->setTopLeftPosition('O3');
            $chart3->setBottomRightPosition('V18');
            $sheet5->addChart($chart3);
        }

        // 2. Biểu đồ Sản Phẩm Giao Dịch Nhiều Nhất (Chi tiết biến thể Xuất/Nhập)
        if (count($variantFlowData) > 0) {
            $vfCount = count($variantFlowData);
            $catVf = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$A\$4:\$A\${$vfEndRow}", null, $vfCount)];
            $lblVf = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\$3", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\$3", null, 1),
            ];
            $valVf = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$B\$4:\$B\${$vfEndRow}", null, $vfCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\$4:\$C\${$vfEndRow}", null, $vfCount),
            ];
            $series2 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valVf) - 1), $lblVf, $catVf, $valVf);
            $series2->setPlotDirection(DataSeries::DIRECTION_BAR);
            $chart2 = new Chart('chart_top_variants', new Title('2. Sản Phẩm Giao Dịch Nhiều Nhất (Chi Tiết Biến Thể)'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series2]), true, DataSeries::EMPTY_AS_GAP);
            $chart2->setTopLeftPosition('G20');
            $chart2->setBottomRightPosition('V37');
            $sheet5->addChart($chart2);
        }

        // 4a. Biểu đồ So Sánh Xuất Nhập Tuần Này vs Tuần Trước
        if (count($weekCompare) > 0) {
            $wStartData = $weekStartHeader + 1;
            $wCount = count($weekCompare);
            $catW = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$A\${$wStartData}:\$A\${$weekEndRow}", null, $wCount)];
            $lblW = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$D\${$weekStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$E\${$weekStartHeader}", null, 1),
            ];
            $valW = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$B\${$wStartData}:\$B\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\${$wStartData}:\$C\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$D\${$wStartData}:\$D\${$weekEndRow}", null, $wCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$E\${$wStartData}:\$E\${$weekEndRow}", null, $wCount),
            ];
            $series4a = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valW) - 1), $lblW, $catW, $valW);
            $series4a->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart4a = new Chart('chart_week_compare', new Title('4a. So Sánh Xuất Nhập: Tuần Này vs Tuần Trước'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series4a]), true, DataSeries::EMPTY_AS_GAP);
            $chart4a->setTopLeftPosition('G39');
            $chart4a->setBottomRightPosition('N55');
            $sheet5->addChart($chart4a);
        }

        // 4b. Biểu đồ So Sánh Xuất Nhập Tháng Này vs Tháng Trước
        if (count($monthCompare) > 0) {
            $mStartData = $monthStartHeader + 1;
            $mCount = count($monthCompare);
            $catM = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$A\${$mStartData}:\$A\${$monthEndRow}", null, $mCount)];
            $lblM = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$B\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$C\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$D\${$monthStartHeader}", null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Biểu đồ thống kê'!\$E\${$monthStartHeader}", null, 1),
            ];
            $valM = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$B\${$mStartData}:\$B\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$C\${$mStartData}:\$C\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$D\${$mStartData}:\$D\${$monthEndRow}", null, $mCount),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Biểu đồ thống kê'!\$E\${$mStartData}:\$E\${$monthEndRow}", null, $mCount),
            ];
            $series4b = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($valM) - 1), $lblM, $catM, $valM);
            $series4b->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart4b = new Chart('chart_month_compare', new Title('4b. So Sánh Xuất Nhập: Tháng Này vs Tháng Trước'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series4b]), true, DataSeries::EMPTY_AS_GAP);
            $chart4b->setTopLeftPosition('O39');
            $chart4b->setBottomRightPosition('V55');
            $sheet5->addChart($chart4b);
        }

        // ==========================================
        // SHEET 6: Danh sách nhân viên (Lọc theo Chức vụ và Mã nhân viên)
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
            $empRow++;
        }

        $sheet6->getStyle('A1:G1')->applyFromArray($headerStyle);
        $sheet6->getRowDimension(1)->setRowHeight(28);

        if ($empRow > 2) {
            $sheet6->getStyle("A2:G" . ($empRow - 1))->applyFromArray($borderStyle);
            $sheet6->getStyle("A2:A" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet6->getStyle("C2:D" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet6->getStyle("F2:G" . ($empRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            // Bật AutoFilter để lọc theo Chức vụ và Mã nhân viên
            $sheet6->setAutoFilter("A1:G" . ($empRow - 1));
        } else {
            $sheet6->setAutoFilter("A1:G1");
        }

        foreach (range('A', 'G') as $col) {
            $sheet6->getColumnDimension($col)->setAutoSize(true);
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
