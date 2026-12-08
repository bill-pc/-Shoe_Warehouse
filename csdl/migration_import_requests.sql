-- =====================================================================
-- MIGRATION: TÁCH BẢNG PHIẾU ĐỀ NGHỊ (requests & request_details)
-- Dùng chung cho cả Đề nghị nhập (IMPORT) và Đề nghị xuất (EXPORT)
-- Luồng chuẩn hóa:
--   requests (Chờ duyệt | Đã duyệt | Từ chối duyệt)
--     -> purchase_orders (Đã khởi tạo | Đã tạo phiếu nhập)
--       -> tickets (Chờ nhập hàng | Đang xử lý | Tạm ngừng | Đã nhập | Đã hoàn thành)
-- =====================================================================

-- 1. Bảng Phiếu đề nghị (Nhập / Xuất)
CREATE TABLE IF NOT EXISTS requests (
    request_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    request_code VARCHAR(50) UNIQUE NOT NULL,
    request_type VARCHAR(20) NOT NULL DEFAULT 'IMPORT' CHECK (request_type IN ('IMPORT', 'EXPORT')),
    supplier_id INTEGER REFERENCES suppliers(supplier_id),
    supplier_name VARCHAR(255),
    manager_id INTEGER REFERENCES users(user_id),
    approved_id INTEGER REFERENCES users(user_id),
    approved_at TIMESTAMP,
    status VARCHAR(50) NOT NULL DEFAULT 'Chờ duyệt',
    note TEXT,
    is_deleted BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2. Bảng Chi tiết Phiếu đề nghị
CREATE TABLE IF NOT EXISTS request_details (
    detail_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    request_id INTEGER NOT NULL REFERENCES requests(request_id) ON DELETE CASCADE,
    variant_id INTEGER NOT NULL REFERENCES product_variants(variant_id),
    supplier_id INTEGER REFERENCES suppliers(supplier_id),
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    unit_price NUMERIC(14, 2) NOT NULL DEFAULT 0
);

ALTER TABLE public.request_details
    ADD COLUMN IF NOT EXISTS supplier_id INTEGER REFERENCES public.suppliers(supplier_id);

-- 3. Cập nhật bảng purchase_orders: liên kết request_id, lưu staff_id, cho phép ticket_id NULL khi chưa tạo phiếu nhập
ALTER TABLE purchase_orders
    ADD COLUMN IF NOT EXISTS request_id INTEGER REFERENCES requests(request_id),
    ADD COLUMN IF NOT EXISTS staff_id INTEGER REFERENCES users(user_id);

ALTER TABLE purchase_orders
    ALTER COLUMN ticket_id DROP NOT NULL;

-- 4. Cập nhật bảng tickets: liên kết order_id (tạo từ Đơn mua hàng nào)
ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS order_id INTEGER REFERENCES purchase_orders(order_id);

-- 5. Index tối ưu truy vấn
CREATE INDEX IF NOT EXISTS idx_requests_type_status ON requests(request_type, status);
CREATE INDEX IF NOT EXISTS idx_request_details_req ON request_details(request_id);
CREATE INDEX IF NOT EXISTS idx_purchase_orders_request ON purchase_orders(request_id);
CREATE INDEX IF NOT EXISTS idx_tickets_order ON tickets(order_id);
