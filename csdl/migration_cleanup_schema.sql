-- =====================================================================
-- MIGRATION DỌN DẸP CSDL (SAU KHI TÁCH BẢNG requests & BỎ LỆNH CHI)
-- =====================================================================

-- 1. Sửa khóa ngoại purchase_orders.request_id trỏ sang bảng requests (thay vì import_requests)
ALTER TABLE public.purchase_orders
    DROP CONSTRAINT IF EXISTS purchase_orders_request_id_fkey;

ALTER TABLE public.purchase_orders
    ADD CONSTRAINT purchase_orders_request_id_fkey
    FOREIGN KEY (request_id) REFERENCES public.requests(request_id) ON DELETE SET NULL;

-- 2. Xóa các bảng không còn sử dụng
DROP TABLE IF EXISTS public.import_requests CASCADE;
DROP TABLE IF EXISTS public.payment_records CASCADE;

-- 3. Xóa các sequence mồ côi không còn sử dụng
DROP SEQUENCE IF EXISTS public.ai_forecasts_forecast_id_seq;
DROP SEQUENCE IF EXISTS public.inventory_inventory_id_seq;
DROP SEQUENCE IF EXISTS public.pending_imports_approval_id_seq;
DROP SEQUENCE IF EXISTS public.system_logs_log_id_seq;

-- 4. Dọn các cột trùng/thừa trên bảng tickets (thông tin duyệt & mã đề nghị đã nằm ở bảng requests)
ALTER TABLE public.tickets
    DROP COLUMN IF EXISTS approved_by,
    DROP COLUMN IF EXISTS approved_id,
    DROP COLUMN IF EXISTS approved_at,
    DROP COLUMN IF EXISTS request_code;

-- 5. Chuẩn hóa CHECK constraint trạng thái của bảng tickets (chỉ còn trạng thái vận hành kho)
ALTER TABLE public.tickets
    DROP CONSTRAINT IF EXISTS tickets_status_check;

ALTER TABLE public.tickets
    ADD CONSTRAINT tickets_status_check CHECK (
        status IN (
            'Chờ xử lý',
            'Chờ nhập hàng',
            'Đang xử lý',
            'Tạm ngừng',
            'Chờ lập biên bản',
            'Đã nhập',
            'Có sai lệch',
            'Đã hoàn thành'
        )
    );
