-- =====================================================================
-- MIGRATION: ĐỒNG BỘ TOÀN BỘ TRẠNG THÁI QUY TRÌNH NHẬP & XUẤT (TIẾNG VIỆT)
-- =====================================================================

BEGIN;

-- 1. Mở rộng cột status và tạm gỡ constraint cũ
ALTER TABLE public.tickets
    ALTER COLUMN status TYPE VARCHAR(50);

ALTER TABLE public.tickets DROP CONSTRAINT IF EXISTS tickets_status_check;

-- 2. Chuẩn hóa dữ liệu cũ (nếu còn) sang đúng tên trạng thái mới
UPDATE public.tickets SET status = 'Chờ xử lý'              WHERE status = 'PENDING';
UPDATE public.tickets SET status = 'Đang xử lý'             WHERE status = 'PROCESSING';
UPDATE public.tickets SET status = 'Tạm ngừng'              WHERE status = 'PAUSED';
UPDATE public.tickets SET status = 'Đã hoàn thành'          WHERE status = 'COMPLETED';
UPDATE public.tickets SET status = 'Có sai lệch'            WHERE status = 'COMPLETE_DIFF';
UPDATE public.tickets SET status = 'Chờ duyệt'              WHERE status = 'Đề nghị nhập';
UPDATE public.tickets SET status = 'Từ chối duyệt'          WHERE status = 'Không duyệt';
UPDATE public.tickets SET status = 'Chờ lệnh chi'           WHERE status = 'Đã duyệt';
UPDATE public.tickets SET status = 'Chờ cập nhật chứng từ'  WHERE status = 'Cập nhật chứng từ';

-- 3. Áp dụng CHECK constraint đầy đủ cho tickets.status
ALTER TABLE public.tickets
    ADD CONSTRAINT tickets_status_check CHECK (
        status IN (
            'Chờ xử lý',
            'Chờ duyệt',
            'Từ chối duyệt',
            'Chờ lệnh chi',
            'Chờ duyệt chi',
            'Từ chối chi',
            'Chờ cập nhật chứng từ',
            'Đã thanh toán',
            'Chờ nhập hàng',
            'Đang xử lý',
            'Tạm ngừng',
            'Đã nhập',
            'Có sai lệch',
            'Đã hoàn thành'
        )
    );

-- 4. Đồng bộ cột và dữ liệu trạng thái của payment_records
ALTER TABLE public.payment_records
    ALTER COLUMN bank_reference DROP NOT NULL;

ALTER TABLE public.payment_records
    ADD COLUMN IF NOT EXISTS payer_unit VARCHAR(255),
    ADD COLUMN IF NOT EXISTS payer_address TEXT,
    ADD COLUMN IF NOT EXISTS receiver_address TEXT,
    ADD COLUMN IF NOT EXISTS status VARCHAR(50) NOT NULL DEFAULT 'Chờ duyệt chi',
    ADD COLUMN IF NOT EXISTS approved_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS approved_at TIMESTAMP WITHOUT TIME ZONE;

UPDATE public.payment_records SET status = 'Chờ duyệt chi' WHERE status = 'Chờ duyệt';
UPDATE public.payment_records SET status = 'Từ chối chi'   WHERE status = 'Không duyệt';

COMMIT;
