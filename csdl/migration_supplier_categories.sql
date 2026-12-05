-- =====================================================================
-- MIGRATION: RÀNG BUỘC NHÀ CUNG CẤP (suppliers) <-> DANH MỤC HÃNG (categories)
-- 1 Nhà cung cấp có thể cung cấp nhiều Hãng giày (1-N)
-- =====================================================================

-- 1. Thêm cột Số điện thoại và Trạng thái hoạt động vào bảng suppliers
ALTER TABLE public.suppliers
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30),
    ADD COLUMN IF NOT EXISTS status BOOLEAN NOT NULL DEFAULT TRUE;

-- 2. Thêm cột supplier_id vào bảng categories liên kết tới suppliers
ALTER TABLE public.categories
    ADD COLUMN IF NOT EXISTS supplier_id INTEGER REFERENCES public.suppliers(supplier_id) ON DELETE SET NULL;

-- 3. Index tối ưu truy vấn lọc hãng theo nhà cung cấp
CREATE INDEX IF NOT EXISTS idx_categories_supplier_id ON public.categories(supplier_id);
