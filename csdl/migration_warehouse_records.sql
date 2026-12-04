-- =====================================================================
-- MIGRATION: BẢNG BIÊN BẢN KHO CHUNG (NHẬP / XUẤT) & CẬP NHẬT ĐỐI SOÁT
-- =====================================================================

-- 1. Xóa 2 bảng biên bản cũ (chưa có dữ liệu) để tạo bảng chung cho cả Nhập & Xuất
DROP TABLE IF EXISTS public.receipt_details CASCADE;
DROP TABLE IF EXISTS public.receipt_records CASCADE;

-- 2. Bảng Biên bản kho (dùng chung cho Biên bản nhập kho & Biên bản xuất kho)
CREATE TABLE IF NOT EXISTS public.warehouse_records (
    record_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    record_code VARCHAR(50) UNIQUE NOT NULL,
    record_type VARCHAR(20) NOT NULL DEFAULT 'IMPORT' CHECK (record_type IN ('IMPORT', 'EXPORT')),
    ticket_id INTEGER NOT NULL REFERENCES public.tickets(ticket_id) ON DELETE CASCADE,
    staff_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'Đã nhập',
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note TEXT
);

-- 3. Bảng Chi tiết Biên bản kho
CREATE TABLE IF NOT EXISTS public.warehouse_record_details (
    record_detail_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    record_id INTEGER NOT NULL REFERENCES public.warehouse_records(record_id) ON DELETE CASCADE,
    variant_id INTEGER NOT NULL REFERENCES public.product_variants(variant_id),
    expected_qty INTEGER NOT NULL DEFAULT 0 CHECK (expected_qty >= 0),
    actual_qty INTEGER NOT NULL DEFAULT 0 CHECK (actual_qty >= 0),
    note TEXT
);

-- 4. Cập nhật bảng reconciliation_records: thêm mã phiếu đối soát & chuẩn hóa kết quả
ALTER TABLE public.reconciliation_records
    ADD COLUMN IF NOT EXISTS reconciliation_code VARCHAR(50) UNIQUE;

ALTER TABLE public.reconciliation_records
    DROP CONSTRAINT IF EXISTS reconciliation_result_check;

ALTER TABLE public.reconciliation_records
    ADD CONSTRAINT reconciliation_result_check CHECK (
        result IN ('Khớp dữ liệu', 'Không khớp dữ liệu')
    );

-- 5. Index tối ưu truy vấn
CREATE INDEX IF NOT EXISTS idx_warehouse_records_type ON public.warehouse_records(record_type);
CREATE INDEX IF NOT EXISTS idx_warehouse_records_ticket ON public.warehouse_records(ticket_id);
CREATE INDEX IF NOT EXISTS idx_warehouse_records_staff ON public.warehouse_records(staff_id);
CREATE INDEX IF NOT EXISTS idx_warehouse_record_details_rec ON public.warehouse_record_details(record_id);
